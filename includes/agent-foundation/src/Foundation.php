<?php
/**
 * TirtaSadewa Agent Foundation — pondasi jembatan AI Agent untuk plugin WordPress.
 *
 * Pola keamanan (dari jembatan Client Hunter 1.3.0, digeneralisasi):
 * - Token agent dibuat pengguna, tampil SEKALI, tersimpan hanya hash SHA-256.
 * - Scope terpisah read / write / approve. Cabut token berlaku seketika.
 * - Rate limit per token per menit, audit log semua panggilan.
 * - Aksi "outbound" TIDAK pernah dieksekusi langsung oleh agent: masuk antrean
 *   approval dan hanya jalan sesudah disetujui scope approve / admin manusia.
 * - Webhook keluar ditandatangani HMAC-SHA256 (X-TAF-Signature).
 * - Tidak ada kredensial pembuat plugin / penyedia AI yang tertanam.
 *
 * PHP >= 7.4, WordPress >= 6.0, tanpa dependensi eksternal.
 *
 * @package TirtaSadewa\AgentFoundation
 */

namespace TirtaSadewa\AgentFoundation;

if (!defined('ABSPATH') && !defined('TAF_ALLOW_STANDALONE')) {
    // Izinkan dimuat di luar WordPress hanya untuk unit test (sign/verify,
    // manifest, validasi skema). Semua jalur DB/REST tetap butuh WordPress.
    if (php_sapi_name() !== 'cli') {
        exit;
    }
}

class Foundation
{
    use AdminUi;

    const PROTOCOL = 'tirtasadewa-agent-foundation';
    const PROTOCOL_VERSION = '1.0';
    const FOUNDATION_VERSION = '1.0.0';
    const SCOPES = array('read', 'write', 'approve');
    const TASK_STATUSES = array('pending', 'running', 'done', 'failed');
    const APPROVAL_STATUSES = array('pending', 'approved', 'rejected', 'executed', 'failed');
    const AUDIT_KEEP = 2000;

    /** @var array Konfigurasi ternormalisasi. */
    protected $config;

    /** @var array<string,array> Aksi terdaftar: name => definisi. */
    protected $actions = array();

    /** @var array|null Token yang lolos autentikasi request berjalan. */
    protected $currentToken = null;

    /**
     * @param array $config {
     *   @type string $plugin_slug            Slug plugin induk (wajib).
     *   @type string $plugin_name            Nama tampil plugin (wajib).
     *   @type string $version                Versi plugin induk.
     *   @type string $rest_namespace         Mis. 'myplugin/v1' (wajib).
     *   @type string $table_prefix           Awalan tabel sendiri, mis. 'myplugin_agent_'.
     *   @type string $option_prefix          Awalan option, mis. 'myplugin_agent_'.
     *   @type string $menu_parent            Opsional: slug menu induk admin.
     *   @type bool   $register_menu          Daftarkan menu admin (default true).
     *   @type int    $rate_limit_per_minute  Default 60.
     *   @type int    $lease_seconds          Masa sewa claim task, default 300.
     *   @type int    $max_attempts           Default percobaan task, default 3.
     *   @type string $capability             Capability admin UI, default manage_options.
     * }
     */
    public function __construct(array $config)
    {
        $slug = isset($config['plugin_slug']) ? self::sanitizeKey($config['plugin_slug']) : 'plugin';
        $this->config = array_merge(array(
            'plugin_slug' => $slug,
            'plugin_name' => $slug,
            'version' => '1.0.0',
            'rest_namespace' => $slug . '/v1',
            'table_prefix' => str_replace('-', '_', $slug) . '_agent_',
            'option_prefix' => str_replace('-', '_', $slug) . '_agent_',
            'menu_parent' => '',
            'register_menu' => true,
            'rate_limit_per_minute' => 60,
            'lease_seconds' => 300,
            'max_attempts' => 3,
            'capability' => 'manage_options',
        ), $config);
        $this->config['rate_limit_per_minute'] = max(1, min(6000, (int) $this->config['rate_limit_per_minute']));
        $this->config['lease_seconds'] = max(10, (int) $this->config['lease_seconds']);
        $this->config['max_attempts'] = max(1, (int) $this->config['max_attempts']);
    }

    public function config($key = null)
    {
        if ($key === null) {
            return $this->config;
        }
        return isset($this->config[$key]) ? $this->config[$key] : null;
    }

    /* ------------------------------------------------------------------ */
    /* Registrasi aksi                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Daftarkan satu aksi yang bisa dipanggil agent.
     *
     * @param string $name       Nama aksi, mis. 'status.read' (huruf kecil, angka, . _ -).
     * @param array  $definition {
     *   @type string   $scope         read|write|approve (default read).
     *   @type string   $description   Penjelasan untuk agent/manusia.
     *   @type array    $input_schema  JSON Schema ringan (object/properties/required).
     *   @type array    $output_schema JSON Schema ringan hasil handler.
     *   @type bool     $outbound      true = wajib approval manusia sebelum jalan.
     *   @type callable $handler       function(array $input, array $context): mixed
     * }
     */
    public function register_action($name, array $definition)
    {
        $name = strtolower(trim((string) $name));
        if (!preg_match('/^[a-z0-9][a-z0-9_.\-]*$/', $name)) {
            throw new \InvalidArgumentException('Nama aksi tidak valid: ' . $name);
        }
        if (empty($definition['handler']) || !is_callable($definition['handler'])) {
            throw new \InvalidArgumentException('Aksi ' . $name . ' wajib punya handler callable.');
        }
        $scope = isset($definition['scope']) ? $definition['scope'] : 'read';
        if (!in_array($scope, self::SCOPES, true)) {
            throw new \InvalidArgumentException('Scope tidak valid untuk aksi ' . $name . ': ' . $scope);
        }
        $this->actions[$name] = array(
            'name' => $name,
            'scope' => $scope,
            'description' => isset($definition['description']) ? (string) $definition['description'] : '',
            'input_schema' => isset($definition['input_schema']) && is_array($definition['input_schema'])
                ? $definition['input_schema'] : array('type' => 'object', 'properties' => array()),
            'output_schema' => isset($definition['output_schema']) && is_array($definition['output_schema'])
                ? $definition['output_schema'] : array('type' => 'object'),
            'outbound' => !empty($definition['outbound']),
            'handler' => $definition['handler'],
        );
        return $this;
    }

    public function actions()
    {
        return $this->actions;
    }

    /* ------------------------------------------------------------------ */
    /* Siklus hidup WordPress                                              */
    /* ------------------------------------------------------------------ */

    /** Pasang hook REST + menu admin. Panggil sekali saat plugin dimuat. */
    public function init()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
        if (!empty($this->config['register_menu'])) {
            add_action('admin_menu', array($this, 'register_menu'));
        }
        // Self-heal: tabel dibuat/diperbarui bila versi pondasi berubah,
        // supaya plugin induk tidak wajib mengingat memanggil install().
        if (get_option($this->optionName('db_version')) !== self::FOUNDATION_VERSION) {
            $this->install();
        }
    }

    /** Buat/perbarui tabel sendiri via dbDelta. Aman dipanggil berulang. */
    public function install()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $t = $this->table('tokens');
        $tasks = $this->table('tasks');
        $approvals = $this->table('approvals');
        $audit = $this->table('audit');
        $rate = $this->table('rate');

        dbDelta("CREATE TABLE {$t} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL DEFAULT '',
            token_prefix VARCHAR(16) NOT NULL DEFAULT '',
            token_hash CHAR(64) NOT NULL,
            scopes VARCHAR(64) NOT NULL DEFAULT 'read',
            rate_limit INT UNSIGNED NULL,
            last_used_at DATETIME NULL,
            expires_at DATETIME NULL,
            revoked_at DATETIME NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash)
        ) {$charset};");

        dbDelta("CREATE TABLE {$tasks} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            type VARCHAR(120) NOT NULL,
            payload LONGTEXT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            idempotency_key VARCHAR(191) NULL,
            attempts INT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
            available_at DATETIME NOT NULL,
            claimed_by BIGINT UNSIGNED NULL,
            claimed_at DATETIME NULL,
            lease_expires_at DATETIME NULL,
            result LONGTEXT NULL,
            error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            completed_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY status_available (status, available_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$approvals} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(120) NOT NULL,
            payload LONGTEXT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            requested_by BIGINT UNSIGNED NULL,
            decided_by VARCHAR(64) NOT NULL DEFAULT '',
            result LONGTEXT NULL,
            error TEXT NULL,
            created_at DATETIME NOT NULL,
            decided_at DATETIME NULL,
            executed_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY status (status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$audit} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_id BIGINT UNSIGNED NULL,
            actor VARCHAR(64) NOT NULL DEFAULT '',
            action VARCHAR(80) NOT NULL,
            detail TEXT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$rate} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_id BIGINT UNSIGNED NOT NULL,
            window_start BIGINT NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY token_window (token_id, window_start)
        ) {$charset};");

        update_option($this->optionName('db_version'), self::FOUNDATION_VERSION, false);
    }

    protected function table($suffix)
    {
        global $wpdb;
        return $wpdb->prefix . $this->config['table_prefix'] . $suffix;
    }

    protected function optionName($suffix)
    {
        return $this->config['option_prefix'] . $suffix;
    }

    /* ------------------------------------------------------------------ */
    /* Manifest                                                            */
    /* ------------------------------------------------------------------ */

    /** Deskripsi mesin-terbaca seluruh permukaan agent. Tanpa rahasia. */
    public function manifest()
    {
        $actions = array();
        foreach ($this->actions as $action) {
            $actions[] = array(
                'name' => $action['name'],
                'scope' => $action['scope'],
                'description' => $action['description'],
                'outbound' => $action['outbound'],
                'requires_approval' => $action['outbound'],
                'input_schema' => $action['input_schema'],
                'output_schema' => $action['output_schema'],
                'invoke' => 'POST /agent/actions/' . $action['name'],
            );
        }
        return array(
            'protocol' => self::PROTOCOL,
            'protocol_version' => self::PROTOCOL_VERSION,
            'foundation_version' => self::FOUNDATION_VERSION,
            'plugin' => array(
                'slug' => $this->config['plugin_slug'],
                'name' => $this->config['plugin_name'],
                'version' => $this->config['version'],
            ),
            'rest_namespace' => $this->config['rest_namespace'],
            'base_path' => '/wp-json/' . trim($this->config['rest_namespace'], '/') . '/agent',
            'auth' => array(
                'type' => 'bearer',
                'header' => 'Authorization: Bearer <token>',
                'alternative_header' => 'X-TAF-Token: <token>',
                'scopes' => self::SCOPES,
            ),
            'rate_limit' => array('per_token_per_minute' => $this->config['rate_limit_per_minute']),
            'actions' => $actions,
            'endpoints' => array(
                array('method' => 'GET', 'path' => '/agent/manifest', 'scope' => 'read'),
                array('method' => 'GET', 'path' => '/agent/ping', 'scope' => 'read'),
                array('method' => 'POST', 'path' => '/agent/actions/{name}', 'scope' => 'per-action'),
                array('method' => 'POST', 'path' => '/agent/tasks', 'scope' => 'write'),
                array('method' => 'GET', 'path' => '/agent/tasks', 'scope' => 'read'),
                array('method' => 'GET', 'path' => '/agent/tasks/{id}', 'scope' => 'read'),
                array('method' => 'POST', 'path' => '/agent/tasks/{id}/claim', 'scope' => 'write'),
                array('method' => 'POST', 'path' => '/agent/tasks/{id}/complete', 'scope' => 'write'),
                array('method' => 'POST', 'path' => '/agent/tasks/{id}/fail', 'scope' => 'write'),
                array('method' => 'GET', 'path' => '/agent/approvals', 'scope' => 'read'),
                array('method' => 'POST', 'path' => '/agent/approvals/{id}/approve', 'scope' => 'approve'),
                array('method' => 'POST', 'path' => '/agent/approvals/{id}/reject', 'scope' => 'approve'),
            ),
            'tasks' => array(
                'statuses' => self::TASK_STATUSES,
                'idempotency' => 'idempotency_key unik; POST ulang key sama mengembalikan task yang sama',
                'lease_seconds' => $this->config['lease_seconds'],
                'default_max_attempts' => $this->config['max_attempts'],
            ),
            'approvals' => array(
                'statuses' => self::APPROVAL_STATUSES,
                'rule' => 'Aksi outbound tidak dieksekusi saat invoke; wajib approve scope approve atau admin manusia.',
            ),
            'webhook' => array(
                'signature_header' => 'X-TAF-Signature: sha256=<hmac-sha256(body, secret)>',
                'event_header' => 'X-TAF-Event',
                'delivery_header' => 'X-TAF-Delivery',
                'events' => array(
                    'task.created', 'task.completed', 'task.failed',
                    'approval.created', 'approval.approved', 'approval.rejected', 'approval.executed',
                    'agent.test',
                ),
            ),
        );
    }

    /* ------------------------------------------------------------------ */
    /* Token                                                               */
    /* ------------------------------------------------------------------ */

    /** Token mentah baru. Hanya boleh ditampilkan sekali ke pengguna. */
    public static function generate_token()
    {
        return 'taf_' . bin2hex(random_bytes(24));
    }

    public static function hash_token($token)
    {
        return hash('sha256', (string) $token);
    }

    /**
     * Buat token agent. Mengembalikan token mentah SEKALI ini saja;
     * yang tersimpan di DB hanya hash SHA-256 + awalan untuk identifikasi.
     *
     * @return array{id:int,token:string,token_prefix:string,scopes:array}
     */
    public function create_token($name, array $scopes = array('read'), $rateLimit = null, $expiresAt = null)
    {
        global $wpdb;
        $scopes = array_values(array_intersect(self::SCOPES, $scopes));
        if (!$scopes) {
            $scopes = array('read');
        }
        $plain = self::generate_token();
        $wpdb->insert($this->table('tokens'), array(
            'name' => substr((string) $name, 0, 120),
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => self::hash_token($plain),
            'scopes' => implode(',', $scopes),
            'rate_limit' => $rateLimit === null ? null : max(1, min(6000, (int) $rateLimit)),
            'expires_at' => $expiresAt ? gmdate('Y-m-d H:i:s', strtotime($expiresAt)) : null,
            'created_by' => function_exists('get_current_user_id') ? get_current_user_id() : 0,
            'created_at' => self::now(),
        ));
        $id = (int) $wpdb->insert_id;
        $this->audit(null, $this->adminActor(), 'token_create', 'token #' . $id . ' scopes=' . implode(',', $scopes));
        return array(
            'id' => $id,
            'token' => $plain,
            'token_prefix' => substr($plain, 0, 12),
            'scopes' => $scopes,
        );
    }

    /** Cabut token; berlaku seketika untuk request berikutnya. */
    public function revoke_token($id)
    {
        global $wpdb;
        $updated = $wpdb->update(
            $this->table('tokens'),
            array('revoked_at' => self::now()),
            array('id' => (int) $id)
        );
        if ($updated) {
            $this->audit(null, $this->adminActor(), 'token_revoke', 'token #' . (int) $id);
        }
        return (bool) $updated;
    }

    /** Daftar token tanpa hash/token mentah. */
    public function list_tokens()
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            'SELECT id, name, token_prefix, scopes, rate_limit, last_used_at, expires_at, revoked_at, created_at FROM '
            . $this->table('tokens') . ' ORDER BY id DESC',
            ARRAY_A
        );
        return array_map(array($this, 'presentToken'), $rows ? $rows : array());
    }

    protected function presentToken(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'token_prefix' => $row['token_prefix'],
            'scopes' => array_values(array_filter(explode(',', (string) $row['scopes']))),
            'rate_limit' => $row['rate_limit'] === null ? null : (int) $row['rate_limit'],
            'last_used_at' => $row['last_used_at'],
            'expires_at' => $row['expires_at'],
            'revoked_at' => $row['revoked_at'],
            'active' => empty($row['revoked_at'])
                && (empty($row['expires_at']) || strtotime($row['expires_at'] . ' UTC') > time()),
            'created_at' => $row['created_at'],
        );
    }

    /* ------------------------------------------------------------------ */
    /* Autentikasi + rate limit + audit                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Verifikasi token dari header + scope + rate limit.
     *
     * @return true|\WP_Error
     */
    public function authenticate($request, $requiredScope)
    {
        global $wpdb;
        $plain = '';
        $auth = $request->get_header('authorization');
        if ($auth && preg_match('/^Bearer\s+(.+)$/i', trim($auth), $m)) {
            $plain = trim($m[1]);
        }
        if ($plain === '') {
            $plain = trim((string) $request->get_header('x-taf-token'));
        }
        if ($plain === '') {
            $this->audit(null, 'anonymous', 'auth_fail', 'tanpa token');
            return new \WP_Error('taf_unauthorized', 'Token agent wajib dikirim (Authorization: Bearer <token>).', array('status' => 401));
        }
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . $this->table('tokens') . ' WHERE token_hash = %s',
            self::hash_token($plain)
        ), ARRAY_A);
        if (!$row || !empty($row['revoked_at'])
            || (!empty($row['expires_at']) && strtotime($row['expires_at'] . ' UTC') <= time())) {
            $this->audit($row ? (int) $row['id'] : null, 'anonymous', 'auth_fail', 'token tidak dikenal/dicabut/kedaluwarsa');
            return new \WP_Error('taf_unauthorized', 'Token agent tidak valid, sudah dicabut, atau kedaluwarsa.', array('status' => 401));
        }
        $scopes = array_values(array_filter(explode(',', (string) $row['scopes'])));
        if (!in_array($requiredScope, $scopes, true)) {
            $this->audit((int) $row['id'], 'token:' . $row['id'], 'auth_scope', 'butuh scope ' . $requiredScope);
            return new \WP_Error('taf_forbidden_scope', 'Token tidak punya scope "' . $requiredScope . '".', array('status' => 403));
        }
        $limit = $row['rate_limit'] === null ? $this->config['rate_limit_per_minute'] : (int) $row['rate_limit'];
        if (!$this->hitRateLimit((int) $row['id'], $limit)) {
            $this->audit((int) $row['id'], 'token:' . $row['id'], 'rate_limited', 'limit ' . $limit . '/menit');
            return new \WP_Error('taf_rate_limited', 'Rate limit tercapai (' . $limit . ' request/menit per token).', array('status' => 429));
        }
        $row['scopes'] = $scopes;
        $this->currentToken = $row;
        $wpdb->update($this->table('tokens'), array('last_used_at' => self::now()), array('id' => (int) $row['id']));
        return true;
    }

    protected function hitRateLimit($tokenId, $limit)
    {
        global $wpdb;
        $window = (int) floor(time() / 60);
        $table = $this->table('rate');
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (token_id, window_start, hits) VALUES (%d, %d, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1",
            $tokenId,
            $window
        ));
        $hits = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT hits FROM {$table} WHERE token_id = %d AND window_start = %d",
            $tokenId,
            $window
        ));
        if ($hits === 1) {
            // Bersihkan jendela lama token ini sekalian (murah, sekali per menit).
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE token_id = %d AND window_start < %d",
                $tokenId,
                $window - 1
            ));
        }
        return $hits <= $limit;
    }

    public function audit($tokenId, $actor, $action, $detail = '')
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) {
            return;
        }
        $wpdb->insert($this->table('audit'), array(
            'token_id' => $tokenId === null ? null : (int) $tokenId,
            'actor' => substr((string) $actor, 0, 64),
            'action' => substr((string) $action, 0, 80),
            'detail' => substr((string) $detail, 0, 1000),
            'ip' => isset($_SERVER['REMOTE_ADDR']) ? substr(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])), 0, 45) : '',
            'created_at' => self::now(),
        ));
        $id = (int) $wpdb->insert_id;
        if ($id > 0 && $id % 100 === 0) {
            $threshold = $wpdb->get_var(
                'SELECT id FROM ' . $this->table('audit') . ' ORDER BY id DESC LIMIT 1 OFFSET ' . self::AUDIT_KEEP
            );
            if ($threshold) {
                $wpdb->query($wpdb->prepare('DELETE FROM ' . $this->table('audit') . ' WHERE id <= %d', (int) $threshold));
            }
        }
    }

    public function list_audit($limit = 50)
    {
        global $wpdb;
        $limit = max(1, min(500, (int) $limit));
        $rows = $wpdb->get_results(
            'SELECT id, token_id, actor, action, detail, ip, created_at FROM ' . $this->table('audit')
            . ' ORDER BY id DESC LIMIT ' . $limit,
            ARRAY_A
        );
        return $rows ? $rows : array();
    }

    protected function adminActor()
    {
        $uid = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        return $uid ? 'admin:' . $uid : 'system';
    }

    protected function tokenActor()
    {
        return $this->currentToken ? 'token:' . $this->currentToken['id'] : 'anonymous';
    }

    /* ------------------------------------------------------------------ */
    /* Webhook keluar (HMAC)                                               */
    /* ------------------------------------------------------------------ */

    /** Tanda tangan webhook: 'sha256=' . HMAC-SHA256(body mentah, secret). */
    public static function sign_payload($body, $secret)
    {
        return 'sha256=' . hash_hmac('sha256', (string) $body, (string) $secret);
    }

    /** Verifikasi tanda tangan webhook (perbandingan konstan-waktu). */
    public static function verify_signature($body, $secret, $signature)
    {
        if (!is_string($signature) || $signature === '' || (string) $secret === '') {
            return false;
        }
        return hash_equals(self::sign_payload($body, $secret), trim($signature));
    }

    public function webhook_url()
    {
        return (string) get_option($this->optionName('webhook_url'), '');
    }

    public function set_webhook($url, $secret)
    {
        update_option($this->optionName('webhook_url'), esc_url_raw((string) $url), false);
        if ($secret !== null && $secret !== '') {
            update_option($this->optionName('webhook_secret'), (string) $secret, false);
        }
    }

    /**
     * Kirim event ke URL webhook pengguna (bila diatur). Non-blocking:
     * kegagalan webhook tidak pernah menggagalkan operasi utama.
     *
     * @return bool true bila terkirim/dijadwalkan, false bila tak ada URL/secret.
     */
    public function fire_event($event, array $data = array())
    {
        $url = $this->webhook_url();
        $secret = (string) get_option($this->optionName('webhook_secret'), '');
        if ($url === '' || $secret === '') {
            return false;
        }
        $deliveryId = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : bin2hex(random_bytes(16));
        $body = wp_json_encode(array(
            'event' => (string) $event,
            'delivery_id' => $deliveryId,
            'timestamp' => gmdate('c'),
            'plugin' => $this->config['plugin_slug'],
            'data' => $data,
        ));
        $response = wp_remote_post($url, array(
            'timeout' => 5,
            'blocking' => false,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-TAF-Event' => (string) $event,
                'X-TAF-Delivery' => $deliveryId,
                'X-TAF-Signature' => self::sign_payload($body, $secret),
            ),
            'body' => $body,
        ));
        $ok = !is_wp_error($response);
        $this->audit(null, 'system', $ok ? 'webhook_sent' : 'webhook_failed', $event . ' -> ' . $url);
        return $ok;
    }

    /* ------------------------------------------------------------------ */
    /* Validasi skema ringan                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Validasi data terhadap JSON Schema ringan.
     * Mendukung: type (object/array/string/number/integer/boolean),
     * required, properties, items, enum.
     *
     * @return string[] Daftar error; kosong = valid.
     */
    public static function validate_against_schema($data, array $schema, $path = '$')
    {
        $errors = array();
        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($data, $schema['enum'], true)) {
            $errors[] = $path . ' harus salah satu dari: ' . implode(', ', array_map('strval', $schema['enum']));
            return $errors;
        }
        $type = isset($schema['type']) ? $schema['type'] : null;
        if ($type === 'object') {
            if (!is_array($data)) {
                return array($path . ' harus object');
            }
            foreach ((isset($schema['required']) ? (array) $schema['required'] : array()) as $key) {
                if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                    $errors[] = $path . '.' . $key . ' wajib diisi';
                }
            }
            $props = isset($schema['properties']) && is_array($schema['properties']) ? $schema['properties'] : array();
            foreach ($props as $key => $propSchema) {
                if (array_key_exists($key, $data) && $data[$key] !== null && is_array($propSchema)) {
                    $errors = array_merge($errors, self::validate_against_schema($data[$key], $propSchema, $path . '.' . $key));
                }
            }
        } elseif ($type === 'array') {
            if (!is_array($data)) {
                return array($path . ' harus array');
            }
            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($data as $i => $item) {
                    $errors = array_merge($errors, self::validate_against_schema($item, $schema['items'], $path . '[' . $i . ']'));
                }
            }
        } elseif ($type === 'string' && !is_string($data)) {
            $errors[] = $path . ' harus string';
        } elseif ($type === 'integer' && !is_int($data) && !(is_string($data) && preg_match('/^-?\d+$/', $data))) {
            $errors[] = $path . ' harus integer';
        } elseif ($type === 'number' && !is_numeric($data)) {
            $errors[] = $path . ' harus number';
        } elseif ($type === 'boolean' && !is_bool($data)) {
            $errors[] = $path . ' harus boolean';
        }
        return $errors;
    }

    protected static function now()
    {
        return gmdate('Y-m-d H:i:s');
    }

    protected static function sanitizeKey($value)
    {
        $value = strtolower(trim((string) $value));
        return preg_replace('/[^a-z0-9_\-]/', '-', $value);
    }

    /* ------------------------------------------------------------------ */
    /* Task queue                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Buat task. Bila idempotency_key sudah ada, task lama dikembalikan
     * apa adanya (created=false) — POST ulang tidak menggandakan kerja.
     *
     * @return array{task:array,created:bool}
     */
    public function create_task($type, $payload = array(), $idempotencyKey = null, $maxAttempts = null)
    {
        global $wpdb;
        $type = substr(trim((string) $type), 0, 120);
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = $this->get_task_by_key($idempotencyKey);
            if ($existing) {
                return array('task' => $existing, 'created' => false);
            }
        } else {
            $idempotencyKey = null;
        }
        $now = self::now();
        $inserted = $wpdb->insert($this->table('tasks'), array(
            'type' => $type,
            'payload' => wp_json_encode($payload),
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey === null ? null : substr((string) $idempotencyKey, 0, 191),
            'attempts' => 0,
            'max_attempts' => $maxAttempts === null ? $this->config['max_attempts'] : max(1, (int) $maxAttempts),
            'available_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ));
        if (!$inserted && $idempotencyKey !== null) {
            // Balapan dua POST bersamaan: unique key menang, kembalikan yang ada.
            $existing = $this->get_task_by_key($idempotencyKey);
            if ($existing) {
                return array('task' => $existing, 'created' => false);
            }
        }
        $task = $this->get_task((int) $wpdb->insert_id);
        $this->audit($this->currentToken ? (int) $this->currentToken['id'] : null, $this->tokenActor(), 'task_create', 'task #' . $task['id'] . ' ' . $type);
        $this->fire_event('task.created', array('task' => $task));
        return array('task' => $task, 'created' => true);
    }

    public function get_task($id)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('tasks') . ' WHERE id = %d', (int) $id), ARRAY_A);
        return $row ? $this->presentTask($row) : null;
    }

    public function get_task_by_key($key)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . $this->table('tasks') . ' WHERE idempotency_key = %s',
            substr((string) $key, 0, 191)
        ), ARRAY_A);
        return $row ? $this->presentTask($row) : null;
    }

    public function list_tasks($status = null, $limit = 50, $offset = 0)
    {
        global $wpdb;
        $limit = max(1, min(100, (int) $limit));
        $offset = max(0, (int) $offset);
        $sql = 'SELECT * FROM ' . $this->table('tasks');
        if ($status !== null && in_array($status, self::TASK_STATUSES, true)) {
            $sql .= $wpdb->prepare(' WHERE status = %s', $status);
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $rows = $wpdb->get_results($sql, ARRAY_A);
        return array_map(array($this, 'presentTask'), $rows ? $rows : array());
    }

    protected function presentTask(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'payload' => $row['payload'] === null ? null : json_decode($row['payload'], true),
            'status' => $row['status'],
            'idempotency_key' => $row['idempotency_key'],
            'attempts' => (int) $row['attempts'],
            'max_attempts' => (int) $row['max_attempts'],
            'available_at' => $row['available_at'] . ' UTC',
            'claimed_by' => $row['claimed_by'] === null ? null : (int) $row['claimed_by'],
            'claimed_at' => $row['claimed_at'],
            'lease_expires_at' => $row['lease_expires_at'] ? $row['lease_expires_at'] . ' UTC' : null,
            'result' => $row['result'] === null ? null : json_decode($row['result'], true),
            'error' => $row['error'],
            'created_at' => $row['created_at'] . ' UTC',
            'updated_at' => $row['updated_at'] . ' UTC',
            'completed_at' => $row['completed_at'],
        );
    }

    /**
     * Ambil task untuk dikerjakan: hanya bila pending & sudah available,
     * atau running tetapi lease-nya kedaluwarsa (worker lama dianggap mati).
     *
     * @return array|null Task sesudah claim, null bila tidak bisa diambil.
     */
    public function claim_task($id, $tokenId)
    {
        global $wpdb;
        $now = self::now();
        $lease = gmdate('Y-m-d H:i:s', time() + $this->config['lease_seconds']);
        // UPDATE bersyarat = claim atomik; dua worker balapan, satu yang menang.
        $updated = $wpdb->query($wpdb->prepare(
            'UPDATE ' . $this->table('tasks') . '
             SET status = %s, claimed_by = %d, claimed_at = %s, lease_expires_at = %s,
                 attempts = attempts + 1, updated_at = %s
             WHERE id = %d AND attempts < max_attempts AND (
                 (status = %s AND available_at <= %s)
                 OR (status = %s AND lease_expires_at IS NOT NULL AND lease_expires_at <= %s)
             )',
            'running', (int) $tokenId, $now, $lease, $now, (int) $id,
            'pending', $now, 'running', $now
        ));
        if (!$updated) {
            return null;
        }
        $this->audit((int) $tokenId, 'token:' . $tokenId, 'task_claim', 'task #' . (int) $id);
        return $this->get_task($id);
    }

    /** Selesaikan task; hanya token pengklaim yang boleh. */
    public function complete_task($id, $tokenId, $result = array())
    {
        global $wpdb;
        $now = self::now();
        $updated = $wpdb->query($wpdb->prepare(
            'UPDATE ' . $this->table('tasks') . '
             SET status = %s, result = %s, error = NULL, completed_at = %s, updated_at = %s
             WHERE id = %d AND status = %s AND claimed_by = %d',
            'done', wp_json_encode($result), $now, $now, (int) $id, 'running', (int) $tokenId
        ));
        if (!$updated) {
            return null;
        }
        $task = $this->get_task($id);
        $this->audit((int) $tokenId, 'token:' . $tokenId, 'task_complete', 'task #' . (int) $id);
        $this->fire_event('task.completed', array('task' => $task));
        return $task;
    }

    /**
     * Gagalkan task. Bila attempts masih di bawah max_attempts (dan $retry),
     * task kembali pending dengan backoff eksponensial di available_at;
     * selain itu status failed permanen.
     */
    public function fail_task($id, $tokenId, $error, $retry = true)
    {
        global $wpdb;
        $task = $this->get_task($id);
        if (!$task || $task['status'] !== 'running' || $task['claimed_by'] !== (int) $tokenId) {
            return null;
        }
        $now = self::now();
        if ($retry && $task['attempts'] < $task['max_attempts']) {
            $backoff = min(3600, 30 * (int) pow(2, max(0, $task['attempts'] - 1)));
            $wpdb->update($this->table('tasks'), array(
                'status' => 'pending',
                'error' => substr((string) $error, 0, 2000),
                'available_at' => gmdate('Y-m-d H:i:s', time() + $backoff),
                'claimed_by' => null,
                'claimed_at' => null,
                'lease_expires_at' => null,
                'updated_at' => $now,
            ), array('id' => (int) $id));
        } else {
            $wpdb->update($this->table('tasks'), array(
                'status' => 'failed',
                'error' => substr((string) $error, 0, 2000),
                'completed_at' => $now,
                'updated_at' => $now,
            ), array('id' => (int) $id));
        }
        $task = $this->get_task($id);
        $this->audit((int) $tokenId, 'token:' . $tokenId, 'task_fail', 'task #' . (int) $id . ' -> ' . $task['status']);
        if ($task['status'] === 'failed') {
            $this->fire_event('task.failed', array('task' => $task));
        }
        return $task;
    }

    /* ------------------------------------------------------------------ */
    /* Approval queue (gerbang aksi outbound)                              */
    /* ------------------------------------------------------------------ */

    /** Buat permintaan approval untuk aksi outbound. Handler TIDAK jalan. */
    public function request_approval($actionName, array $input, $requestedByTokenId = null)
    {
        global $wpdb;
        $wpdb->insert($this->table('approvals'), array(
            'action' => $actionName,
            'payload' => wp_json_encode($input),
            'status' => 'pending',
            'requested_by' => $requestedByTokenId === null ? null : (int) $requestedByTokenId,
            'created_at' => self::now(),
        ));
        $approval = $this->get_approval((int) $wpdb->insert_id);
        $this->audit($requestedByTokenId, $requestedByTokenId ? 'token:' . $requestedByTokenId : $this->adminActor(), 'approval_create', $actionName . ' #' . $approval['id']);
        $this->fire_event('approval.created', array('approval' => $approval));
        return $approval;
    }

    public function get_approval($id)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $this->table('approvals') . ' WHERE id = %d', (int) $id), ARRAY_A);
        return $row ? $this->presentApproval($row) : null;
    }

    public function list_approvals($status = null, $limit = 50, $offset = 0)
    {
        global $wpdb;
        $limit = max(1, min(100, (int) $limit));
        $offset = max(0, (int) $offset);
        $sql = 'SELECT * FROM ' . $this->table('approvals');
        if ($status !== null && in_array($status, self::APPROVAL_STATUSES, true)) {
            $sql .= $wpdb->prepare(' WHERE status = %s', $status);
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $rows = $wpdb->get_results($sql, ARRAY_A);
        return array_map(array($this, 'presentApproval'), $rows ? $rows : array());
    }

    protected function presentApproval(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'action' => $row['action'],
            'payload' => $row['payload'] === null ? null : json_decode($row['payload'], true),
            'status' => $row['status'],
            'requested_by' => $row['requested_by'] === null ? null : (int) $row['requested_by'],
            'decided_by' => $row['decided_by'],
            'result' => $row['result'] === null ? null : json_decode($row['result'], true),
            'error' => $row['error'],
            'created_at' => $row['created_at'] . ' UTC',
            'decided_at' => $row['decided_at'],
            'executed_at' => $row['executed_at'],
        );
    }

    /**
     * Setujui approval lalu eksekusi handler outbound SEKALI.
     * Transisi pending->approved bersyarat mencegah eksekusi ganda.
     *
     * @param string $decidedBy 'admin:{uid}' atau 'token:{id}' (scope approve).
     * @return array|null Approval akhir (executed/failed), null bila bukan pending.
     */
    public function approve_approval($id, $decidedBy)
    {
        global $wpdb;
        $now = self::now();
        $updated = $wpdb->query($wpdb->prepare(
            'UPDATE ' . $this->table('approvals') . '
             SET status = %s, decided_by = %s, decided_at = %s
             WHERE id = %d AND status = %s',
            'approved', substr((string) $decidedBy, 0, 64), $now, (int) $id, 'pending'
        ));
        if (!$updated) {
            return null;
        }
        $approval = $this->get_approval($id);
        $this->audit(null, $decidedBy, 'approval_approve', $approval['action'] . ' #' . $id);
        $this->fire_event('approval.approved', array('approval' => $approval));

        $action = isset($this->actions[$approval['action']]) ? $this->actions[$approval['action']] : null;
        try {
            if (!$action) {
                throw new \RuntimeException('Aksi tidak lagi terdaftar: ' . $approval['action']);
            }
            $result = call_user_func($action['handler'], is_array($approval['payload']) ? $approval['payload'] : array(), array(
                'approval_id' => (int) $id,
                'decided_by' => $decidedBy,
                'requested_by' => $approval['requested_by'],
                'foundation' => $this,
            ));
            if (is_wp_error($result)) {
                throw new \RuntimeException($result->get_error_message());
            }
            $wpdb->update($this->table('approvals'), array(
                'status' => 'executed',
                'result' => wp_json_encode(is_array($result) ? $result : array('value' => $result)),
                'executed_at' => self::now(),
            ), array('id' => (int) $id));
        } catch (\Throwable $e) {
            $wpdb->update($this->table('approvals'), array(
                'status' => 'failed',
                'error' => substr($e->getMessage(), 0, 2000),
                'executed_at' => self::now(),
            ), array('id' => (int) $id));
        }
        $approval = $this->get_approval($id);
        $this->audit(null, $decidedBy, 'approval_' . $approval['status'], $approval['action'] . ' #' . $id);
        $this->fire_event('approval.executed', array('approval' => $approval));
        return $approval;
    }

    public function reject_approval($id, $decidedBy, $reason = '')
    {
        global $wpdb;
        $updated = $wpdb->query($wpdb->prepare(
            'UPDATE ' . $this->table('approvals') . '
             SET status = %s, decided_by = %s, decided_at = %s, error = %s
             WHERE id = %d AND status = %s',
            'rejected', substr((string) $decidedBy, 0, 64), self::now(),
            $reason === '' ? null : substr((string) $reason, 0, 2000),
            (int) $id, 'pending'
        ));
        if (!$updated) {
            return null;
        }
        $approval = $this->get_approval($id);
        $this->audit(null, $decidedBy, 'approval_reject', $approval['action'] . ' #' . $id);
        $this->fire_event('approval.rejected', array('approval' => $approval));
        return $approval;
    }

    /* ------------------------------------------------------------------ */
    /* REST API                                                            */
    /* ------------------------------------------------------------------ */

    public function register_routes()
    {
        $ns = trim($this->config['rest_namespace'], '/');
        $routes = array(
            array('GET', '/agent/manifest', 'rest_manifest', 'read'),
            array('GET', '/agent/ping', 'rest_ping', 'read'),
            array('POST', '/agent/tasks', 'rest_create_task', 'write'),
            array('GET', '/agent/tasks', 'rest_list_tasks', 'read'),
            array('GET', '/agent/tasks/(?P<id>\d+)', 'rest_get_task', 'read'),
            array('POST', '/agent/tasks/(?P<id>\d+)/claim', 'rest_claim_task', 'write'),
            array('POST', '/agent/tasks/(?P<id>\d+)/complete', 'rest_complete_task', 'write'),
            array('POST', '/agent/tasks/(?P<id>\d+)/fail', 'rest_fail_task', 'write'),
            array('GET', '/agent/approvals', 'rest_list_approvals', 'read'),
            array('POST', '/agent/approvals/(?P<id>\d+)/approve', 'rest_approve', 'approve'),
            array('POST', '/agent/approvals/(?P<id>\d+)/reject', 'rest_reject', 'approve'),
        );
        foreach ($routes as $route) {
            register_rest_route($ns, $route[1], array(
                'methods' => $route[0],
                'callback' => array($this, $route[2]),
                'permission_callback' => $this->permission($route[3]),
            ));
        }
        // Invoke aksi: scope mengikuti definisi aksi, dicek di callback
        // sesudah autentikasi dasar (scope aksi bisa read/write/approve).
        register_rest_route($ns, '/agent/actions/(?P<name>[a-z0-9_.\-]+)', array(
            'methods' => 'POST',
            'callback' => array($this, 'rest_invoke'),
            'permission_callback' => array($this, 'permission_invoke'),
        ));
    }

    /** Param URL rute (bukan body JSON — field body 'name'/'id' tidak boleh menimpa). */
    protected function urlParam($request, $key)
    {
        $url = $request->get_url_params();
        return is_array($url) && isset($url[$key]) ? $url[$key] : $request->get_param($key);
    }

    protected function permission($scope)
    {
        $self = $this;
        return function ($request) use ($self, $scope) {
            return $self->authenticate($request, $scope);
        };
    }

    /** Autentikasi invoke: token valid dulu, scope aksi dicek berikutnya. */
    public function permission_invoke($request)
    {
        $name = strtolower((string) $this->urlParam($request, 'name'));
        if (!isset($this->actions[$name])) {
            // Tetap wajib token valid supaya daftar aksi tidak bocor ke anonim.
            $auth = $this->authenticate($request, 'read');
            if (is_wp_error($auth)) {
                return $auth;
            }
            return new \WP_Error('taf_unknown_action', 'Aksi tidak dikenal: ' . $name, array('status' => 404));
        }
        return $this->authenticate($request, $this->actions[$name]['scope']);
    }

    public function rest_manifest($request)
    {
        $this->audit((int) $this->currentToken['id'], $this->tokenActor(), 'api_get', 'manifest');
        return rest_ensure_response($this->manifest());
    }

    public function rest_ping($request)
    {
        $this->audit((int) $this->currentToken['id'], $this->tokenActor(), 'api_get', 'ping');
        return rest_ensure_response(array(
            'ok' => true,
            'plugin' => $this->config['plugin_slug'],
            'version' => $this->config['version'],
            'protocol_version' => self::PROTOCOL_VERSION,
            'token_id' => (int) $this->currentToken['id'],
            'scopes' => $this->currentToken['scopes'],
            'time' => gmdate('c'),
        ));
    }

    public function rest_invoke($request)
    {
        $name = strtolower((string) $this->urlParam($request, 'name'));
        $action = $this->actions[$name];
        $input = $request->get_json_params();
        if (!is_array($input)) {
            $input = array();
        }
        $errors = self::validate_against_schema($input, $action['input_schema']);
        if ($errors) {
            return new \WP_Error('taf_invalid_input', implode('; ', $errors), array('status' => 400, 'errors' => $errors));
        }
        $tokenId = (int) $this->currentToken['id'];

        if ($action['outbound']) {
            // Gerbang manusia: handler TIDAK dijalankan di sini.
            $approval = $this->request_approval($name, $input, $tokenId);
            $this->audit($tokenId, $this->tokenActor(), 'api_invoke_outbound', $name . ' -> approval #' . $approval['id']);
            $response = rest_ensure_response(array(
                'ok' => true,
                'action' => $name,
                'status' => 'pending_approval',
                'approval' => $approval,
                'message' => 'Aksi outbound menunggu persetujuan manusia (scope approve / admin). Belum dieksekusi.',
            ));
            $response->set_status(202);
            return $response;
        }

        try {
            $result = call_user_func($action['handler'], $input, array(
                'token_id' => $tokenId,
                'scopes' => $this->currentToken['scopes'],
                'foundation' => $this,
            ));
        } catch (\Throwable $e) {
            $this->audit($tokenId, $this->tokenActor(), 'api_invoke_error', $name . ': ' . $e->getMessage());
            return new \WP_Error('taf_action_failed', $e->getMessage(), array('status' => 500));
        }
        if (is_wp_error($result)) {
            return $result;
        }
        $this->audit($tokenId, $this->tokenActor(), 'api_invoke', $name);
        return rest_ensure_response(array(
            'ok' => true,
            'action' => $name,
            'result' => is_array($result) ? $result : array('value' => $result),
        ));
    }

    public function rest_create_task($request)
    {
        $body = $request->get_json_params();
        if (!is_array($body) || empty($body['type'])) {
            return new \WP_Error('taf_invalid_input', 'Field "type" wajib diisi.', array('status' => 400));
        }
        $created = $this->create_task(
            $body['type'],
            isset($body['payload']) ? $body['payload'] : array(),
            isset($body['idempotency_key']) ? $body['idempotency_key'] : null,
            isset($body['max_attempts']) ? $body['max_attempts'] : null
        );
        $response = rest_ensure_response(array(
            'ok' => true,
            'created' => $created['created'],
            'task' => $created['task'],
        ));
        $response->set_status($created['created'] ? 201 : 200);
        return $response;
    }

    public function rest_list_tasks($request)
    {
        return rest_ensure_response(array(
            'ok' => true,
            'tasks' => $this->list_tasks($request->get_param('status'), $request->get_param('limit') ?: 50, $request->get_param('offset') ?: 0),
        ));
    }

    public function rest_get_task($request)
    {
        $task = $this->get_task((int) $this->urlParam($request, 'id'));
        if (!$task) {
            return new \WP_Error('taf_not_found', 'Task tidak ditemukan.', array('status' => 404));
        }
        return rest_ensure_response(array('ok' => true, 'task' => $task));
    }

    public function rest_claim_task($request)
    {
        $id = (int) $this->urlParam($request, 'id');
        if (!$this->get_task($id)) {
            return new \WP_Error('taf_not_found', 'Task tidak ditemukan.', array('status' => 404));
        }
        $task = $this->claim_task($id, (int) $this->currentToken['id']);
        if (!$task) {
            return new \WP_Error('taf_not_claimable', 'Task belum available, sedang dipegang worker lain (lease aktif), atau attempts habis.', array('status' => 409));
        }
        return rest_ensure_response(array('ok' => true, 'task' => $task));
    }

    public function rest_complete_task($request)
    {
        $id = (int) $this->urlParam($request, 'id');
        $body = $request->get_json_params();
        $result = is_array($body) && array_key_exists('result', $body) ? $body['result'] : array();
        $task = $this->complete_task($id, (int) $this->currentToken['id'], $result);
        if (!$task) {
            return new \WP_Error('taf_not_completable', 'Task tidak ada, tidak running, atau bukan klaim token ini.', array('status' => 409));
        }
        return rest_ensure_response(array('ok' => true, 'task' => $task));
    }

    public function rest_fail_task($request)
    {
        $id = (int) $this->urlParam($request, 'id');
        $body = $request->get_json_params();
        $error = is_array($body) && isset($body['error']) ? (string) $body['error'] : 'failed';
        $retry = !(is_array($body) && isset($body['retry']) && $body['retry'] === false);
        $task = $this->fail_task($id, (int) $this->currentToken['id'], $error, $retry);
        if (!$task) {
            return new \WP_Error('taf_not_failable', 'Task tidak ada, tidak running, atau bukan klaim token ini.', array('status' => 409));
        }
        return rest_ensure_response(array('ok' => true, 'task' => $task));
    }

    public function rest_list_approvals($request)
    {
        return rest_ensure_response(array(
            'ok' => true,
            'approvals' => $this->list_approvals($request->get_param('status'), $request->get_param('limit') ?: 50, $request->get_param('offset') ?: 0),
        ));
    }

    public function rest_approve($request)
    {
        $id = (int) $this->urlParam($request, 'id');
        if (!$this->get_approval($id)) {
            return new \WP_Error('taf_not_found', 'Approval tidak ditemukan.', array('status' => 404));
        }
        $approval = $this->approve_approval($id, $this->tokenActor());
        if (!$approval) {
            return new \WP_Error('taf_not_pending', 'Approval sudah diputuskan sebelumnya.', array('status' => 409));
        }
        return rest_ensure_response(array('ok' => true, 'approval' => $approval));
    }

    public function rest_reject($request)
    {
        $id = (int) $this->urlParam($request, 'id');
        if (!$this->get_approval($id)) {
            return new \WP_Error('taf_not_found', 'Approval tidak ditemukan.', array('status' => 404));
        }
        $body = $request->get_json_params();
        $reason = is_array($body) && isset($body['reason']) ? (string) $body['reason'] : '';
        $approval = $this->reject_approval($id, $this->tokenActor(), $reason);
        if (!$approval) {
            return new \WP_Error('taf_not_pending', 'Approval sudah diputuskan sebelumnya.', array('status' => 409));
        }
        return rest_ensure_response(array('ok' => true, 'approval' => $approval));
    }
}
