<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Panel editor TirtaSadewa AI Content Assistant: semua helper satu klik + sakelar
 * schema/meta sosial per post. Meta description tampil di head.
 */
class TACA_Editor {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_head', array( __CLASS__, 'meta_description' ), 1 );
	}

	public static function meta_description() {
		if ( ! is_singular() ) { return; }
		if ( TACA_Pro::seo_plugin_active() ) { return; }
		$desc = get_post_meta( get_the_ID(), '_taca_meta_description', true );
		if ( $desc ) { echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n"; }
	}

	public static function box() {
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) { continue; }
			add_meta_box( 'taca-box', __( 'TirtaSadewa AI Content Assistant', 'tirtasadewa-ai-content-assistant' ), array( __CLASS__, 'render' ), $type, 'side', 'default' );
		}
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) { return; }
		wp_enqueue_style( 'taca-editor', TACA_URL . 'assets/editor.css', array(), TACA_VERSION );
		wp_enqueue_script( 'taca-editor', TACA_URL . 'assets/editor.js', array( 'jquery' ), TACA_VERSION, true );
		wp_localize_script( 'taca-editor', 'tacaData', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'taca_generate' ),
			'postId'  => get_the_ID() ? get_the_ID() : 0,
			'i18n'    => array(
				'working'   => __( 'Memproses…', 'tirtasadewa-ai-content-assistant' ),
				'apply'     => __( 'Terapkan', 'tirtasadewa-ai-content-assistant' ),
				'copy'      => __( 'Salin', 'tirtasadewa-ai-content-assistant' ),
				'copied'    => __( 'Tersalin', 'tirtasadewa-ai-content-assistant' ),
				'pickTitle' => __( 'Klik judul untuk memakainya', 'tirtasadewa-ai-content-assistant' ),
				'failed'    => __( 'Permintaan gagal. Coba lagi.', 'tirtasadewa-ai-content-assistant' ),
				'chars'     => __( 'karakter', 'tirtasadewa-ai-content-assistant' ),
				'local'     => __( 'Saran lokal', 'tirtasadewa-ai-content-assistant' ),
				'ai'        => __( 'Saran AI', 'tirtasadewa-ai-content-assistant' ),
			),
		) );
	}

	public static function render( $post ) {
		$ai = TACA_AI_Client::configured();
		$tasks = array(
			'titles'      => array( 'dashicons-editor-textcolor', __( 'Ide judul', 'tirtasadewa-ai-content-assistant' ), __( 'Berskor, maks 50 karakter', 'tirtasadewa-ai-content-assistant' ) ),
			'meta'        => array( 'dashicons-search', __( 'Meta description', 'tirtasadewa-ai-content-assistant' ), __( 'Cuplikan SEO 150 karakter', 'tirtasadewa-ai-content-assistant' ) ),
			'slug'        => array( 'dashicons-admin-links', __( 'Slug SEO / URL', 'tirtasadewa-ai-content-assistant' ), __( 'URL pendek berisi kata kunci', 'tirtasadewa-ai-content-assistant' ) ),
			'analysis'    => array( 'dashicons-chart-bar', __( 'Analisis SEO', 'tirtasadewa-ai-content-assistant' ), __( 'Skor + 12 cek + perbaikan', 'tirtasadewa-ai-content-assistant' ) ),
			'longtail'    => array( 'dashicons-tag', __( 'Kata kunci long-tail', 'tirtasadewa-ai-content-assistant' ), __( 'Ide persaingan rendah', 'tirtasadewa-ai-content-assistant' ) ),
			'toc'         => array( 'dashicons-list-view', __( 'Daftar isi', 'tirtasadewa-ai-content-assistant' ), __( 'Otomatis dari subjudul', 'tirtasadewa-ai-content-assistant' ) ),
			'excerpt'     => array( 'dashicons-excerpt-view', __( 'Excerpt', 'tirtasadewa-ai-content-assistant' ), __( 'Ringkasan untuk daftar artikel', 'tirtasadewa-ai-content-assistant' ) ),
			'alt'         => array( 'dashicons-format-image', __( 'Teks SEO gambar', 'tirtasadewa-ai-content-assistant' ), __( 'Alt, caption, nama file', 'tirtasadewa-ai-content-assistant' ) ),
			'faq'         => array( 'dashicons-editor-help', __( 'FAQ schema', 'tirtasadewa-ai-content-assistant' ), __( 'Dari heading tanya-jawab', 'tirtasadewa-ai-content-assistant' ) ),
			'links'       => array( 'dashicons-networking', __( 'Internal link', 'tirtasadewa-ai-content-assistant' ), __( 'Saran post terkait', 'tirtasadewa-ai-content-assistant' ) ),
			'readability' => array( 'dashicons-book-alt', __( 'Keterbacaan', 'tirtasadewa-ai-content-assistant' ), __( 'Skor + kalimat panjang', 'tirtasadewa-ai-content-assistant' ) ),
			'social'      => array( 'dashicons-share', __( 'Meta sosial AI', 'tirtasadewa-ai-content-assistant' ), __( 'Judul + deskripsi OG/Twitter', 'tirtasadewa-ai-content-assistant' ) ),
		);
		?>
		<div class="taca-wrap">
			<div class="taca-head">
				<span class="taca-logo" aria-hidden="true">AI</span>
				<p><?php esc_html_e( 'Helper satu klik untuk post ini. Tidak ada yang dikirim sampai Anda mengklik tombol.', 'tirtasadewa-ai-content-assistant' ); ?></p>
			</div>
			<span class="taca-mode <?php echo $ai ? 'taca-mode--ai' : 'taca-mode--local'; ?>">
				<?php echo $ai ? esc_html__( 'Full AI — endpoint Anda aktif', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Fallback lokal — AI belum diatur', 'tirtasadewa-ai-content-assistant' ); ?>
			</span>
			<label class="taca-kw"><span><?php esc_html_e( 'Kata kunci fokus', 'tirtasadewa-ai-content-assistant' ); ?></span><input type="text" class="taca-keyword" value="<?php echo esc_attr( get_post_meta( $post->ID, '_taca_focus_keyword', true ) ); ?>" placeholder="<?php esc_attr_e( 'mis. timbangan digital', 'tirtasadewa-ai-content-assistant' ); ?>"></label>
			<div class="taca-grid" role="group" aria-label="<?php esc_attr_e( 'Helper konten', 'tirtasadewa-ai-content-assistant' ); ?>">
			<?php foreach ( $tasks as $k => $t ) : ?>
				<button type="button" class="button taca-btn" data-task="<?php echo esc_attr( $k ); ?>">
					<span class="dashicons <?php echo esc_attr( $t[0] ); ?>" aria-hidden="true"></span>
					<?php echo esc_html( $t[1] ); ?>
					<small><?php echo esc_html( $t[2] ); ?></small>
				</button>
			<?php endforeach; ?>
			</div>
			<div class="taca-result" aria-live="polite"></div>
			<fieldset class="taca-schedule">
				<legend><?php esc_html_e( 'Jadwal postingan standar SEO', 'tirtasadewa-ai-content-assistant' ); ?></legend>
				<p class="taca-note"><?php esc_html_e( 'Artikel hanya dijadwalkan bila lolos gerbang SEO: judul, meta, slug, internal link, dan alt gambar utama. Bila belum lolos, daftar perbaikannya ditampilkan.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<label><span><?php esc_html_e( 'Waktu terbit', 'tirtasadewa-ai-content-assistant' ); ?></span>
				<input type="datetime-local" class="taca-schedule-at"></label>
				<button type="button" class="button button-primary taca-schedule-btn"><?php esc_html_e( 'Cek SEO & jadwalkan', 'tirtasadewa-ai-content-assistant' ); ?></button>
				<div class="taca-schedule-result" aria-live="polite"></div>
			</fieldset>

			<fieldset class="taca-toggles">
				<legend><?php esc_html_e( 'Output di head untuk post ini', 'tirtasadewa-ai-content-assistant' ); ?></legend>
				<?php wp_nonce_field( 'taca_schema_toggles', 'taca_schema_nonce' ); ?>
				<label><input type="checkbox" name="taca_faq_schema" value="1" <?php checked( TACA_Pro::faq_enabled( $post->ID ) ); ?>> <?php esc_html_e( 'FAQ schema (JSON-LD FAQPage)', 'tirtasadewa-ai-content-assistant' ); ?></label>
				<label><input type="checkbox" name="taca_article_schema" value="1" <?php checked( TACA_Pro::article_enabled( $post->ID ) ); ?>> <?php esc_html_e( 'Schema Article (JSON-LD)', 'tirtasadewa-ai-content-assistant' ); ?></label>
				<label><input type="checkbox" name="taca_social_meta" value="1" <?php checked( TACA_Pro::social_enabled( $post->ID ) ); ?>> <?php esc_html_e( 'Meta sosial Open Graph + Twitter', 'tirtasadewa-ai-content-assistant' ); ?></label>
				<p class="taca-note"><?php esc_html_e( 'Tersimpan saat post disimpan/diperbarui. FAQ schema hanya tampil bila ada heading berbentuk pertanyaan dengan jawaban di bawahnya.', 'tirtasadewa-ai-content-assistant' ); ?></p>
			</fieldset>
		</div>
		<?php
	}
}
