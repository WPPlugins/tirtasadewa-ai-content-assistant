<?php
/**
 * Admin UI TirtaSadewa Agent Foundation: token, webhook, approvals, tasks, audit.
 * Semua form nonce + capability manage_options (configurable), semua output
 * di-escape, layout sederhana responsif tanpa dependensi JS/CSS eksternal.
 *
 * @package TirtaSadewa\AgentFoundation
 */

namespace TirtaSadewa\AgentFoundation;

trait AdminUi
{
    public function register_menu()
    {
        $slug = $this->config['plugin_slug'] . '-agent';
        $title = $this->config['plugin_name'] . ' — Agent';
        if (!empty($this->config['menu_parent'])) {
            add_submenu_page($this->config['menu_parent'], $title, 'AI Agent', $this->config['capability'], $slug, array($this, 'render_admin_page'));
        } else {
            add_menu_page($title, 'AI Agent', $this->config['capability'], $slug, array($this, 'render_admin_page'), 'dashicons-rest-api', 81);
        }
    }

    /** Halaman admin utuh (dipakai menu bawaan pondasi). */
    public function render_admin_page()
    {
        echo '<div class="wrap">';
        echo '<h1>' . esc_html($this->config['plugin_name']) . ' — Jembatan AI Agent</h1>';
        $this->render_admin_section();
        echo '</div>';
    }

    /**
     * Bagian admin yang bisa ditanam di halaman pengaturan plugin induk.
     * Memproses POST-nya sendiri (nonce + capability) lalu menampilkan UI.
     */
    public function render_admin_section()
    {
        if (!current_user_can($this->config['capability'])) {
            echo '<p>' . esc_html__('Anda tidak punya izin mengelola jembatan agent.', 'tirtasadewa-agent-foundation') . '</p>';
            return;
        }
        $notice = $this->handle_admin_post();
        $base = rest_url(trim($this->config['rest_namespace'], '/') . '/agent');
        ?>
        <style>
        .taf-box{border:1px solid #c3c4c7;background:#fff;border-radius:6px;padding:16px;margin:16px 0;max-width:960px;box-sizing:border-box}
        .taf-box h2{margin-top:0;font-size:16px}
        .taf-box table{width:100%;border-collapse:collapse;font-size:13px}
        .taf-box th,.taf-box td{text-align:left;padding:6px 8px;border-bottom:1px solid #eee;vertical-align:top;word-break:break-word}
        .taf-scroll{overflow-x:auto}
        .taf-token-once{background:#fff8e5;border:1px solid #dba617;padding:12px;border-radius:6px;word-break:break-all}
        .taf-box code{background:#f0f0f1;padding:1px 5px;border-radius:3px}
        .taf-box pre{background:#1d2327;color:#f0f0f1;padding:12px;border-radius:6px;overflow-x:auto;font-size:12px}
        .taf-badge{display:inline-block;padding:1px 8px;border-radius:10px;background:#f0f0f1;font-size:11px}
        .taf-badge.pending{background:#fcf0c8}.taf-badge.executed,.taf-badge.done{background:#d5e8d4}
        .taf-badge.rejected,.taf-badge.failed{background:#f8d7da}.taf-badge.running{background:#dbeafe}
        @media (max-width:600px){.taf-box{padding:12px}.taf-box input[type=text],.taf-box input[type=url]{width:100%}}
        </style>
        <?php
        if ($notice) {
            echo $notice; // Sudah di-escape saat dibangun di handle_admin_post().
        }
        $this->render_tokens_box();
        $this->render_approvals_box();
        $this->render_webhook_box();
        $this->render_tasks_audit_box();
        $this->render_docs_box($base);
    }

    /** Proses POST admin. Mengembalikan HTML notice (sudah ter-escape). */
    protected function handle_admin_post()
    {
        if (empty($_POST['taf_action'])) {
            return '';
        }
        check_admin_referer('taf_admin_' . $this->config['plugin_slug']);
        $action = sanitize_text_field(wp_unslash($_POST['taf_action']));

        if ($action === 'create_token') {
            $name = isset($_POST['taf_name']) ? sanitize_text_field(wp_unslash($_POST['taf_name'])) : 'agent';
            $scopes = isset($_POST['taf_scopes']) && is_array($_POST['taf_scopes'])
                ? array_map('sanitize_text_field', wp_unslash($_POST['taf_scopes'])) : array('read');
            $rate = isset($_POST['taf_rate']) && $_POST['taf_rate'] !== '' ? (int) $_POST['taf_rate'] : null;
            $created = $this->create_token($name !== '' ? $name : 'agent', $scopes, $rate);
            return '<div class="taf-token-once"><strong>Token baru (tampil SEKALI, salin sekarang):</strong><br><code>'
                . esc_html($created['token']) . '</code><br>Scope: ' . esc_html(implode(', ', $created['scopes']))
                . '. Yang tersimpan di server hanya hash SHA-256.</div>';
        }
        if ($action === 'revoke_token') {
            $this->revoke_token(isset($_POST['taf_id']) ? (int) $_POST['taf_id'] : 0);
            return '<div class="notice notice-success"><p>Token dicabut dan langsung tidak bisa dipakai.</p></div>';
        }
        if ($action === 'save_webhook') {
            $url = isset($_POST['taf_webhook_url']) ? esc_url_raw(wp_unslash($_POST['taf_webhook_url'])) : '';
            $secret = isset($_POST['taf_webhook_secret']) ? sanitize_text_field(wp_unslash($_POST['taf_webhook_secret'])) : '';
            $this->set_webhook($url, $secret !== '' ? $secret : null);
            $this->audit(null, $this->adminActor(), 'webhook_settings', $url);
            return '<div class="notice notice-success"><p>Pengaturan webhook tersimpan.</p></div>';
        }
        if ($action === 'test_webhook') {
            $sent = $this->fire_event('agent.test', array('message' => 'Tes webhook ' . $this->config['plugin_name']));
            return $sent
                ? '<div class="notice notice-success"><p>Event tes <code>agent.test</code> dikirim ke webhook.</p></div>'
                : '<div class="notice notice-warning"><p>Webhook belum diatur (URL + secret wajib), event tes tidak dikirim.</p></div>';
        }
        if ($action === 'approve' || $action === 'reject') {
            $id = isset($_POST['taf_id']) ? (int) $_POST['taf_id'] : 0;
            $result = $action === 'approve'
                ? $this->approve_approval($id, $this->adminActor())
                : $this->reject_approval($id, $this->adminActor());
            if (!$result) {
                return '<div class="notice notice-warning"><p>Approval #' . esc_html($id) . ' sudah diputuskan sebelumnya.</p></div>';
            }
            return '<div class="notice notice-success"><p>Approval #' . esc_html($id) . ' kini berstatus <strong>'
                . esc_html($result['status']) . '</strong>.</p></div>';
        }
        return '';
    }

    protected function nonceField()
    {
        return wp_nonce_field('taf_admin_' . $this->config['plugin_slug'], '_wpnonce', true, false);
    }

    protected function render_tokens_box()
    {
        $tokens = $this->list_tokens();
        ?>
        <div class="taf-box">
            <h2>Token Agent</h2>
            <p>Token dibuat oleh Anda untuk asisten/agent milik Anda sendiri, tampil sekali, tersimpan hanya hash SHA-256.
               Scope <code>read</code> = baca, <code>write</code> = tulis/task, <code>approve</code> = menyetujui aksi outbound.
               Berikan scope sesempit mungkin; token approve sebaiknya dipegang manusia, bukan agent otonom.</p>
            <form method="post">
                <?php echo $this->nonceField(); ?>
                <input type="hidden" name="taf_action" value="create_token">
                <p>
                    <label>Nama <input type="text" name="taf_name" placeholder="mis. asisten-saya" required></label>
                    <?php foreach (Foundation::SCOPES as $scope) : ?>
                        <label><input type="checkbox" name="taf_scopes[]" value="<?php echo esc_attr($scope); ?>"
                            <?php checked($scope === 'read'); ?>> <?php echo esc_html($scope); ?></label>
                    <?php endforeach; ?>
                    <label>Rate limit/menit <input type="number" name="taf_rate" min="1" max="6000"
                        placeholder="<?php echo esc_attr($this->config['rate_limit_per_minute']); ?>" style="width:90px"></label>
                    <button type="submit" class="button button-primary">Buat Token</button>
                </p>
            </form>
            <?php if ($tokens) : ?>
            <div class="taf-scroll"><table>
                <tr><th>Nama</th><th>Awalan</th><th>Scope</th><th>Terakhir dipakai</th><th>Status</th><th></th></tr>
                <?php foreach ($tokens as $token) : ?>
                <tr>
                    <td><?php echo esc_html($token['name']); ?></td>
                    <td><code><?php echo esc_html($token['token_prefix']); ?>…</code></td>
                    <td><?php echo esc_html(implode(', ', $token['scopes'])); ?></td>
                    <td><?php echo esc_html($token['last_used_at'] ? $token['last_used_at'] . ' UTC' : '—'); ?></td>
                    <td><span class="taf-badge <?php echo $token['active'] ? 'done' : 'rejected'; ?>"><?php echo $token['active'] ? 'aktif' : 'dicabut/kedaluwarsa'; ?></span></td>
                    <td>
                        <?php if ($token['active']) : ?>
                        <form method="post" onsubmit="return confirm('Cabut token ini? Agent yang memakainya langsung terputus.');">
                            <?php echo $this->nonceField(); ?>
                            <input type="hidden" name="taf_action" value="revoke_token">
                            <input type="hidden" name="taf_id" value="<?php echo esc_attr($token['id']); ?>">
                            <button type="submit" class="button button-small">Cabut</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <?php else : ?>
                <p><em>Belum ada token. Buat satu untuk menghubungkan agent Anda.</em></p>
            <?php endif; ?>
        </div>
        <?php
    }

    protected function render_approvals_box()
    {
        $pending = $this->list_approvals('pending', 20);
        $recent = $this->list_approvals(null, 10);
        ?>
        <div class="taf-box">
            <h2>Persetujuan Aksi Keluar (<?php echo esc_html(count($pending)); ?> menunggu)</h2>
            <p>Aksi outbound yang diminta agent berhenti di sini. Tidak ada yang terkirim/terlaksana sebelum Anda menyetujui.</p>
            <?php if ($pending) : ?>
            <div class="taf-scroll"><table>
                <tr><th>#</th><th>Aksi</th><th>Isi permintaan</th><th>Diminta</th><th>Keputusan</th></tr>
                <?php foreach ($pending as $approval) : ?>
                <tr>
                    <td><?php echo esc_html($approval['id']); ?></td>
                    <td><code><?php echo esc_html($approval['action']); ?></code></td>
                    <td><code><?php echo esc_html(wp_json_encode($approval['payload'])); ?></code></td>
                    <td><?php echo esc_html($approval['created_at']); ?></td>
                    <td>
                        <form method="post" style="display:inline">
                            <?php echo $this->nonceField(); ?>
                            <input type="hidden" name="taf_action" value="approve">
                            <input type="hidden" name="taf_id" value="<?php echo esc_attr($approval['id']); ?>">
                            <button type="submit" class="button button-primary button-small">Setujui &amp; Jalankan</button>
                        </form>
                        <form method="post" style="display:inline">
                            <?php echo $this->nonceField(); ?>
                            <input type="hidden" name="taf_action" value="reject">
                            <input type="hidden" name="taf_id" value="<?php echo esc_attr($approval['id']); ?>">
                            <button type="submit" class="button button-small">Tolak</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <?php else : ?>
                <p><em>Tidak ada permintaan menunggu persetujuan.</em></p>
            <?php endif; ?>
            <?php if ($recent) : ?>
            <p><strong>Terbaru:</strong>
                <?php foreach ($recent as $approval) : ?>
                    #<?php echo esc_html($approval['id']); ?> <code><?php echo esc_html($approval['action']); ?></code>
                    <span class="taf-badge <?php echo esc_attr($approval['status']); ?>"><?php echo esc_html($approval['status']); ?></span>
                <?php endforeach; ?>
            </p>
            <?php endif; ?>
        </div>
        <?php
    }

    protected function render_webhook_box()
    {
        $url = $this->webhook_url();
        $hasSecret = (string) get_option($this->optionName('webhook_secret'), '') !== '';
        ?>
        <div class="taf-box">
            <h2>Webhook ke Agent Anda</h2>
            <p>Event (task/approval) dikirim POST JSON ke URL agent Anda dengan header
               <code>X-TAF-Event</code>, <code>X-TAF-Delivery</code>, dan
               <code>X-TAF-Signature: sha256=HMAC-SHA256(body, secret)</code>. Verifikasi tanda tangan sebelum percaya isinya.</p>
            <form method="post">
                <?php echo $this->nonceField(); ?>
                <input type="hidden" name="taf_action" value="save_webhook">
                <p><label>URL webhook (HTTPS)<br>
                    <input type="url" name="taf_webhook_url" value="<?php echo esc_attr($url); ?>" placeholder="https://agent-anda.example/webhook" style="width:100%;max-width:560px"></label></p>
                <p><label>Secret <?php echo $hasSecret ? '(sudah tersimpan; kosongkan bila tidak diganti)' : '' ?><br>
                    <input type="text" name="taf_webhook_secret" autocomplete="off" placeholder="rahasia pilihan Anda" style="width:100%;max-width:560px"></label></p>
                <button type="submit" class="button button-primary">Simpan Webhook</button>
            </form>
            <form method="post" style="margin-top:8px">
                <?php echo $this->nonceField(); ?>
                <input type="hidden" name="taf_action" value="test_webhook">
                <button type="submit" class="button">Kirim Event Tes</button>
            </form>
        </div>
        <?php
    }

    protected function render_tasks_audit_box()
    {
        $tasks = $this->list_tasks(null, 10);
        $audit = $this->list_audit(20);
        ?>
        <div class="taf-box">
            <h2>Task Terbaru</h2>
            <?php if ($tasks) : ?>
            <div class="taf-scroll"><table>
                <tr><th>#</th><th>Tipe</th><th>Status</th><th>Percobaan</th><th>Dibuat</th></tr>
                <?php foreach ($tasks as $task) : ?>
                <tr>
                    <td><?php echo esc_html($task['id']); ?></td>
                    <td><code><?php echo esc_html($task['type']); ?></code></td>
                    <td><span class="taf-badge <?php echo esc_attr($task['status']); ?>"><?php echo esc_html($task['status']); ?></span></td>
                    <td><?php echo esc_html($task['attempts'] . '/' . $task['max_attempts']); ?></td>
                    <td><?php echo esc_html($task['created_at']); ?></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <?php else : ?><p><em>Belum ada task.</em></p><?php endif; ?>

            <h2 style="margin-top:20px">Audit Log (20 terakhir)</h2>
            <?php if ($audit) : ?>
            <div class="taf-scroll"><table>
                <tr><th>Waktu (UTC)</th><th>Aktor</th><th>Aksi</th><th>Detail</th><th>IP</th></tr>
                <?php foreach ($audit as $row) : ?>
                <tr>
                    <td><?php echo esc_html($row['created_at']); ?></td>
                    <td><?php echo esc_html($row['actor']); ?></td>
                    <td><code><?php echo esc_html($row['action']); ?></code></td>
                    <td><?php echo esc_html($row['detail']); ?></td>
                    <td><?php echo esc_html($row['ip']); ?></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <?php else : ?><p><em>Belum ada aktivitas tercatat.</em></p><?php endif; ?>
        </div>
        <?php
    }

    protected function render_docs_box($base)
    {
        $firstAction = '';
        foreach ($this->actions as $action) {
            $firstAction = $action['name'];
            break;
        }
        ?>
        <div class="taf-box">
            <h2>Cara Agent Terhubung</h2>
            <p>Base URL: <code><?php echo esc_html($base); ?></code> — mulai dari <code>GET /manifest</code>
               untuk membaca daftar aksi + skemanya, lalu panggil aksi/task sesuai protokol.</p>
            <pre><?php echo esc_html(
                "TOKEN=taf_xxxxxxxxxxxx\n"
                . 'curl -H "Authorization: Bearer $TOKEN" ' . $base . "/manifest\n"
                . 'curl -H "Authorization: Bearer $TOKEN" ' . $base . "/ping\n"
                . ($firstAction !== ''
                    ? 'curl -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d \'{}\' '
                        . $base . '/actions/' . $firstAction . "\n"
                    : '')
                . 'curl -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" '
                . '-d \'{"type":"contoh.kerja","payload":{},"idempotency_key":"unik-1"}\' ' . $base . '/tasks'
            ); ?></pre>
            <p>Aksi terdaftar:
            <?php foreach ($this->actions as $action) : ?>
                <code><?php echo esc_html($action['name']); ?></code>
                <span class="taf-badge"><?php echo esc_html($action['scope']); ?><?php echo $action['outbound'] ? ' · outbound · wajib approval' : ''; ?></span>
            <?php endforeach; ?>
            </p>
        </div>
        <?php
    }
}
