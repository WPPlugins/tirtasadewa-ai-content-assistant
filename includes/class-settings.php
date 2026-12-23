<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Pengaturan TirtaSadewa AI Content Assistant: mode lokal (tanpa API key),
 * WordPress core AI Client, atau endpoint + kunci milik pengguna sendiri.
 * Semua fitur terbuka penuh untuk semua pengguna.
 */
class TACA_Settings {

	const SLUG = 'tirtasadewa-ai-content-assistant-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 11 ); // sesudah menu induk Audit (prioritas 9)
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_taca_test_ai', array( __CLASS__, 'ajax_test' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) { return; }
		$css_file = TACA_DIR . 'assets/editor.css';
		wp_enqueue_style( 'taca-editor', TACA_URL . 'assets/editor.css', array(), TACA_VERSION . '.' . ( file_exists( $css_file ) ? filemtime( $css_file ) : '0' ) );
		wp_enqueue_script( 'jquery' );
		wp_add_inline_script( 'jquery', <<<'JS'
jQuery(function($){$('#taca-test-ai').on('click',function(){var b=$(this),o=$('#taca-test-result');b.prop('disabled',true);o.text('Menguji koneksi…');$.post(ajaxurl,{action:'taca_test_ai',nonce:b.data('nonce'),base_url:$('#taca-base').val(),model:$('#taca-model').val(),api_key:$('#taca-key').val()}).done(function(r){o.text(r&&r.data&&r.data.message?r.data.message:'Selesai.');}).fail(function(x){o.text((x.responseJSON&&x.responseJSON.data&&x.responseJSON.data.message)||'Tes gagal.');}).always(function(){b.prop('disabled',false);});});});
JS );
	}

	public static function get() {
		$d = array( 'base_url' => 'https://api.openai.com/v1', 'api_key' => '', 'model' => 'gpt-4o-mini', 'social' => 1, 'article' => 1, 'template' => 0, 'tpl_style' => 'klasik', 'tpl_accent' => '#2563eb', 'tpl_header' => '#0f2a5c' );
		$v = get_option( 'taca_settings', array() );
		$out = wp_parse_args( is_array( $v ) ? $v : array(), $d );
		$out['api_key'] = self::decrypt_key( (string) $out['api_key'] );
		return $out;
	}
	/** API key pengguna dienkripsi AES-256-CBC dengan garam situs sebelum disimpan. */
	private static function key_material() { return hash( 'sha256', wp_salt( 'auth' ) . '|taca-api-key', true ); }
	public static function encrypt_key( $plain ) {
		if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) { return $plain; }
		$iv = random_bytes( 16 );
		$enc = openssl_encrypt( $plain, 'aes-256-cbc', self::key_material(), OPENSSL_RAW_DATA, $iv );
		return false === $enc ? $plain : 'enc1:' . base64_encode( $iv . $enc );
	}
	public static function decrypt_key( $stored ) {
		if ( 0 !== strpos( (string) $stored, 'enc1:' ) ) { return (string) $stored; } // warisan teks polos
		$raw = base64_decode( substr( $stored, 5 ), true );
		if ( false === $raw || strlen( $raw ) <= 16 || ! function_exists( 'openssl_decrypt' ) ) { return ''; }
		$plain = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::key_material(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $plain ? '' : $plain;
	}
	public static function ajax_test() {
		check_ajax_referer( 'taca_test_ai', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tirtasadewa-ai-content-assistant' ) ), 403 ); }
		$override = array(
			'base_url' => isset( $_POST['base_url'] ) ? esc_url_raw( wp_unslash( $_POST['base_url'] ) ) : '',
			'model'    => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
			'api_key'  => isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '',
		);
		$r = TACA_AI_Client::test( $override );
		if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); }
		wp_send_json_success( array( 'message' => __( 'Koneksi AI berhasil. Endpoint, model, dan API key Anda valid.', 'tirtasadewa-ai-content-assistant' ) ) );
	}

	public static function menu() {
		add_submenu_page(
			TACA_Audit::SLUG,
			__( 'Pengaturan TirtaSadewa AI Content Assistant', 'tirtasadewa-ai-content-assistant' ),
			__( 'Pengaturan', 'tirtasadewa-ai-content-assistant' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'page' )
		);
	}

	public static function register() {
		register_setting( 'taca_group', 'taca_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$old = self::get();
		$out = array();
		$out['base_url'] = isset( $in['base_url'] ) ? esc_url_raw( trim( (string) $in['base_url'] ) ) : $old['base_url'];
		$out['model']    = isset( $in['model'] ) ? sanitize_text_field( $in['model'] ) : $old['model'];
		$key             = isset( $in['api_key'] ) ? trim( sanitize_text_field( $in['api_key'] ) ) : '';
		$out['api_key']  = self::encrypt_key( '' !== $key ? $key : $old['api_key'] );
		if ( ! empty( $in['clear_key'] ) ) { $out['api_key'] = ''; }
		if ( '' !== $out['base_url'] && ! TACA_AI_Client::endpoint_ok( $out['base_url'] ) ) { $out['base_url'] = $old['base_url']; add_settings_error( 'taca_settings', 'taca_endpoint', __( 'Endpoint harus URL HTTPS yang valid (http hanya localhost); nilai lama dipertahankan.', 'tirtasadewa-ai-content-assistant' ) ); }
		$out['social']  = empty( $in['social'] ) ? 0 : 1;
		$out['article'] = empty( $in['article'] ) ? 0 : 1;
		$out['template'] = empty( $in['template'] ) ? 0 : 1;
		$styles = array( 'klasik', 'portal', 'wiki', 'blog', 'majalah', 'docs' );
		$out['tpl_style'] = isset( $in['tpl_style'] ) && in_array( $in['tpl_style'], $styles, true ) ? $in['tpl_style'] : 'klasik';
		$accent = isset( $in['tpl_accent'] ) ? sanitize_hex_color( $in['tpl_accent'] ) : '';
		$header = isset( $in['tpl_header'] ) ? sanitize_hex_color( $in['tpl_header'] ) : '';
		$out['tpl_accent'] = $accent ? $accent : '#2563eb';
		$out['tpl_header'] = $header ? $header : '#0f2a5c';
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s  = self::get();
		$ai = TACA_AI_Client::configured();
		$features = array(
			array( 'dashicons-editor-textcolor', __( 'Judul berskor', 'tirtasadewa-ai-content-assistant' ), __( '5 ide judul maks 50 karakter dengan skor, klik untuk memakai.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-search', __( 'Meta 150 karakter', 'tirtasadewa-ai-content-assistant' ), __( 'Meta description target 150 karakter, tersimpan dan tampil di head.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-chart-bar', __( 'Analisis SEO 12 cek', 'tirtasadewa-ai-content-assistant' ), __( 'Skor, daftar perbaikan, dan penempatan kata kunci alami.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-editor-help', __( 'FAQ schema', 'tirtasadewa-ai-content-assistant' ), __( 'Heading tanya-jawab jadi JSON-LD FAQPage, diaktifkan per post.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-admin-links', __( 'Saran internal link', 'tirtasadewa-ai-content-assistant' ), __( 'Post terkait berdasarkan kata kunci, sisipkan satu klik.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-book-alt', __( 'Skor keterbacaan', 'tirtasadewa-ai-content-assistant' ), __( 'Skor 0–100 plus daftar kalimat panjang yang perlu dipecah.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-share', __( 'Meta sosial + schema', 'tirtasadewa-ai-content-assistant' ), __( 'Open Graph, Twitter Card, dan JSON-LD Article otomatis.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-layout', __( '5 template utuh satu tampilan', 'tirtasadewa-ai-content-assistant' ), __( 'Portal Berita, Wikipedia, Blog Personal, Majalah, atau Dokumentasi — dipilih di bawah; beranda, kategori, arsip, pencarian, dan postingan mengikuti satu gaya. SEO lengkap dan fast loading.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-list-view', __( 'Audit bulk', 'tirtasadewa-ai-content-assistant' ), __( 'Semua post: meta/excerpt/alt kosong dan skor, tautan edit.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-networking', __( 'Klaster otoritas topik', 'tirtasadewa-ai-content-assistant' ), __( 'Peta pilar/klaster, kanibalisasi, celah topik, saran artikel berikutnya.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-heart', __( 'Konten menyembuhkan diri', 'tirtasadewa-ai-content-assistant' ), __( 'Audit artikel lama + perbaikan AI dengan pratinjau persetujuan.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-shield', __( 'Penjaga fakta AI', 'tirtasadewa-ai-content-assistant' ), __( 'Klaim penting ditandai, sumber diminta, gerbang jadwal menahan risiko.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-media-spreadsheet', __( 'Excel jadi halaman SEO', 'tirtasadewa-ai-content-assistant' ), __( 'CSV/XLSX jadi draft SEO unik anti-duplikat dengan pratinjau.', 'tirtasadewa-ai-content-assistant' ) ),
			array( 'dashicons-admin-users', __( 'DNA gaya penulis', 'tirtasadewa-ai-content-assistant' ), __( 'Artikel AI mengikuti gaya tulisan Anda dari artikel lama.', 'tirtasadewa-ai-content-assistant' ) ),
		);
		?>
		<div class="wrap taca-settings">
			<div class="taca-hero">
				<h1><?php esc_html_e( 'TirtaSadewa AI Content Assistant 2.0.0', 'tirtasadewa-ai-content-assistant' ); ?></h1>
				<p><?php esc_html_e( 'Semua fitur terbuka penuh untuk semua pengguna. AI memakai WordPress core AI Client (bila diatur di Settings > Connectors) atau endpoint + API key Anda sendiri; mode lokal statis hanya fallback berlabel bila AI belum diatur/gagal.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<span class="taca-mode <?php echo $ai ? 'taca-mode--ai' : 'taca-mode--local'; ?>"><?php echo $ai ? esc_html__( 'Mode AI — kunci Anda tersimpan', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Mode lokal — tanpa API key', 'tirtasadewa-ai-content-assistant' ); ?></span>
			</div>

			<div class="taca-features">
			<?php foreach ( $features as $f ) : ?>
				<div class="taca-feature"><span class="dashicons <?php echo esc_attr( $f[0] ); ?>" aria-hidden="true"></span><h3><?php echo esc_html( $f[1] ); ?></h3><p><?php echo esc_html( $f[2] ); ?></p></div>
			<?php endforeach; ?>
			</div>

			<div class="taca-panel">
				<form method="post" action="options.php"><?php settings_fields( 'taca_group' ); ?>
				<h2><?php esc_html_e( 'Output otomatis di head', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Bisa dimatikan per post dari panel editor. Bila plugin SEO besar aktif, meta sosial dan schema Article diserahkan ke plugin itu agar tidak dobel; FAQ schema tetap bisa diaktifkan per post.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Meta sosial', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<td><label><input type="checkbox" name="taca_settings[social]" value="1" <?php checked( ! empty( $s['social'] ) ); ?>> <?php esc_html_e( 'Output Open Graph + Twitter Card dari meta tersimpan', 'tirtasadewa-ai-content-assistant' ); ?></label></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Schema Article', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<td><label><input type="checkbox" name="taca_settings[article]" value="1" <?php checked( ! empty( $s['article'] ) ); ?>> <?php esc_html_e( 'Output JSON-LD Article/BlogPosting untuk post terbit', 'tirtasadewa-ai-content-assistant' ); ?></label></td></tr>
				</table>

				<h2><?php esc_html_e( 'Template custom utuh satu tampilan', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Lima gaya tampil utuh satu tampilan, bukan bawaan theme: beranda, kategori, arsip, pencarian, dan semua single post mengikuti gaya pilihan — header, pencarian, hero, daftar artikel, isi rapi, daftar isi, FAQ, artikel terkait, tombol bagikan, dan footer. Gaya Klasik khusus halaman postingan. Schema tetap keluar.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Template custom', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<td><label><input type="checkbox" name="taca_settings[template]" value="1" <?php checked( ! empty( $s['template'] ) ); ?>> <?php esc_html_e( 'Pakai template plugin (lima gaya utuh; Klasik khusus postingan). Mati secara bawaan — nyalakan hanya bila Anda memang ingin tampilan situs diganti template plugin.', 'tirtasadewa-ai-content-assistant' ); ?></label></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Gaya template', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<td>
						<?php $taca_styles = array(
							'portal'  => array( __( 'Portal Berita', 'tirtasadewa-ai-content-assistant' ), __( 'Header tegas, kabar terbaru, terpopuler bernomor, sidebar berita. Schema NewsArticle.', 'tirtasadewa-ai-content-assistant' ) ),
							'wiki'    => array( __( 'Wikipedia / Ensiklopedia', 'tirtasadewa-ai-content-assistant' ), __( 'Daftar isi samping, kotak fakta, referensi. Schema Article.', 'tirtasadewa-ai-content-assistant' ) ),
							'blog'    => array( __( 'Blog Personal', 'tirtasadewa-ai-content-assistant' ), __( 'Hangat, serif besar, kartu penulis, fokus cerita. Schema BlogPosting.', 'tirtasadewa-ai-content-assistant' ) ),
							'majalah' => array( __( 'Majalah', 'tirtasadewa-ai-content-assistant' ), __( 'Hero visual penuh, grid kartu warna-warni. Schema Article.', 'tirtasadewa-ai-content-assistant' ) ),
							'docs'    => array( __( 'Dokumentasi / Tutorial', 'tirtasadewa-ai-content-assistant' ), __( 'Navigasi bab samping, langkah bernomor, kode rapi. Schema TechArticle.', 'tirtasadewa-ai-content-assistant' ) ),
							'klasik'  => array( __( 'Klasik', 'tirtasadewa-ai-content-assistant' ), __( 'Template artikel bawaan versi sebelumnya.', 'tirtasadewa-ai-content-assistant' ) ),
						); $taca_cur = isset( $s['tpl_style'] ) ? $s['tpl_style'] : 'klasik'; ?>
						<div class="taca-style-grid">
						<?php foreach ( $taca_styles as $taca_val => $taca_lab ) : ?>
							<label class="taca-style-card<?php echo $taca_cur === $taca_val ? ' is-selected' : ''; ?>">
							<input type="radio" name="taca_settings[tpl_style]" value="<?php echo esc_attr( $taca_val ); ?>" <?php checked( $taca_cur, $taca_val ); ?>> <strong><?php echo esc_html( $taca_lab[0] ); ?></strong>
							<span class="taca-style-desc"><?php echo esc_html( $taca_lab[1] ); ?></span></label>
						<?php endforeach; ?>
						</div>
						<p class="description"><?php esc_html_e( 'Semua gaya responsive, pondasi SEO lengkap (schema sesuai jenis, Open Graph/Twitter, breadcrumb, canonical, daftar isi, FAQ), dan fast loading tanpa library berat.', 'tirtasadewa-ai-content-assistant' ); ?></p>
						</td></tr>
					<tr><th scope="row"><label for="taca-tpl-accent"><?php esc_html_e( 'Warna aksen', 'tirtasadewa-ai-content-assistant' ); ?></label></th>
						<td><input id="taca-tpl-accent" type="color" name="taca_settings[tpl_accent]" value="<?php echo esc_attr( isset( $s['tpl_accent'] ) && $s['tpl_accent'] ? $s['tpl_accent'] : '#2563eb' ); ?>"></td></tr>
					<tr><th scope="row"><label for="taca-tpl-header"><?php esc_html_e( 'Warna header & footer', 'tirtasadewa-ai-content-assistant' ); ?></label></th>
						<td><input id="taca-tpl-header" type="color" name="taca_settings[tpl_header]" value="<?php echo esc_attr( isset( $s['tpl_header'] ) && $s['tpl_header'] ? $s['tpl_header'] : '#0f2a5c' ); ?>"></td></tr>
				</table>

				<h2><?php esc_html_e( 'Full AI — endpoint + API key Anda sendiri', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Isi endpoint OpenAI-compatible dari penyedia pilihan Anda (mis. berakhiran /v1), nama model, dan API key Anda. Semua fitur dihasilkan AI lewat endpoint itu. Bila kosong/gagal, saran lokal statis dipakai dan diberi label jujur.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="taca-base"><?php esc_html_e( 'URL endpoint API', 'tirtasadewa-ai-content-assistant' ); ?></label></th>
						<td><input id="taca-base" type="url" name="taca_settings[base_url]" value="<?php echo esc_attr( $s['base_url'] ); ?>" placeholder="https://…/v1" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Alamat dasar API penyedia Anda, misalnya berakhiran /v1.', 'tirtasadewa-ai-content-assistant' ); ?></p></td></tr>
					<tr><th scope="row"><label for="taca-model"><?php esc_html_e( 'Model', 'tirtasadewa-ai-content-assistant' ); ?></label></th>
						<td><input id="taca-model" type="text" name="taca_settings[model]" value="<?php echo esc_attr( $s['model'] ); ?>" placeholder="<?php esc_attr_e( 'Nama model dari penyedia Anda', 'tirtasadewa-ai-content-assistant' ); ?>" autocomplete="off"></td></tr>
					<tr><th scope="row"><label for="taca-key"><?php esc_html_e( 'API key (milik Anda)', 'tirtasadewa-ai-content-assistant' ); ?></label></th>
						<td><input id="taca-key" type="password" name="taca_settings[api_key]" value="" placeholder="<?php echo esc_attr( '' !== trim( (string) $s['api_key'] ) ? __( 'Tersimpan — kosongkan untuk mempertahankan', 'tirtasadewa-ai-content-assistant' ) : __( 'Opsional — mode lokal tidak membutuhkannya', 'tirtasadewa-ai-content-assistant' ) ); ?>" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Disimpan terenkripsi hanya di situs Anda, dikirim hanya ke endpoint yang Anda isi, tidak ke server pembuat plugin, tidak tampil lagi dan tidak masuk log.', 'tirtasadewa-ai-content-assistant' ); ?></p>
						<?php if ( '' !== trim( (string) $s['api_key'] ) ) : ?><label><input type="checkbox" name="taca_settings[clear_key]" value="1"> <?php esc_html_e( 'Hapus kunci tersimpan (kembali ke fallback lokal)', 'tirtasadewa-ai-content-assistant' ); ?></label><?php endif; ?></td></tr>
				</table>
				<p><button type="button" class="button" id="taca-test-ai" data-nonce="<?php echo esc_attr( wp_create_nonce( 'taca_test_ai' ) ); ?>"><?php esc_html_e( 'Tes koneksi AI', 'tirtasadewa-ai-content-assistant' ); ?></button> <span id="taca-test-result" role="status"></span></p>
				<?php submit_button( __( 'Simpan pengaturan', 'tirtasadewa-ai-content-assistant' ) ); ?>
				</form>
			</div>

			<p class="taca-privacy"><?php esc_html_e( 'Privasi: tidak ada pelacakan dan tidak ada data yang pergi ke pembuat plugin. Konten hanya dikirim ke penyedia AI yang Anda atur (WordPress core AI Client atau endpoint Anda sendiri) saat Anda mengklik tombol fitur AI. Webhook Pondasi Agent hanya dikirim ke URL yang Anda isi sendiri di menu Pondasi Agent.', 'tirtasadewa-ai-content-assistant' ); ?></p>

			<p class="taca-credit"><?php /* translators: %s: author name link. */ printf( esc_html__( 'Dibuat oleh %s — pengembang WordPress custom.', 'tirtasadewa-ai-content-assistant' ), '<a href="https://tirtasadewa.cv">Rahman Tirta Anugrah</a>' ); ?></p>
		</div>
		<?php
	}
}
