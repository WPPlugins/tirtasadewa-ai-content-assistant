<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Kecerdasan SEO (2.6.0): lima fitur pembeda.
 * 1. Mesin Klaster Otoritas Topik — pilar/klaster, kanibalisasi, celah.
 * 2. Konten Menyembuhkan Diri — audit berkala/manual + perbaikan AI
 *    dengan pratinjau sebelum diterapkan (tidak mengubah diam-diam).
 * 3. Penjaga Fakta AI — klaim penting ditandai, sumber diminta,
 *    peringatan sebelum terbit/jadwal. Tanpa verifikasi internet
 *    plugin tidak mengklaim sudah memeriksa kebenaran di internet.
 * 4. Excel Jadi Halaman SEO — CSV/XLSX jadi draft unik anti-duplikat.
 * 5. DNA Gaya Penulis — profil gaya dari artikel lama, dipakai
 *    Buat Artikel SEO, bisa dimatikan/dihapus.
 * Semua full AI endpoint pengguna; fallback lokal selalu berlabel.
 */
class TACA_Intelligence {

	const SLUG = 'tirtasadewa-ai-content-assistant-intelligence';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 10 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_taca_cluster', array( __CLASS__, 'ajax_cluster' ) );
		add_action( 'wp_ajax_taca_heal_scan', array( __CLASS__, 'ajax_heal_scan' ) );
		add_action( 'wp_ajax_taca_heal_propose', array( __CLASS__, 'ajax_heal_propose' ) );
		add_action( 'wp_ajax_taca_heal_apply', array( __CLASS__, 'ajax_heal_apply' ) );
		add_action( 'wp_ajax_taca_fact_check', array( __CLASS__, 'ajax_fact_check' ) );
		add_action( 'wp_ajax_taca_excel_upload', array( __CLASS__, 'ajax_excel_upload' ) );
		add_action( 'wp_ajax_taca_excel_preview', array( __CLASS__, 'ajax_excel_preview' ) );
		add_action( 'wp_ajax_taca_excel_create', array( __CLASS__, 'ajax_excel_create' ) );
		add_action( 'wp_ajax_taca_style_analyze', array( __CLASS__, 'ajax_style_analyze' ) );
		add_action( 'wp_ajax_taca_style_toggle', array( __CLASS__, 'ajax_style_toggle' ) );
		add_action( 'taca_heal_weekly_scan', array( __CLASS__, 'weekly_scan' ) );
		if ( ! wp_next_scheduled( 'taca_heal_weekly_scan' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'taca_heal_weekly_scan' );
		}
	}

	public static function menu() {
		add_submenu_page(
			TACA_Audit::SLUG,
			__( 'Kecerdasan SEO', 'tirtasadewa-ai-content-assistant' ),
			__( 'Kecerdasan SEO', 'tirtasadewa-ai-content-assistant' ),
			'edit_posts',
			self::SLUG,
			array( __CLASS__, 'page' )
		);
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) { return; }
		$css = TACA_DIR . 'assets/editor.css';
		wp_enqueue_style( 'taca-editor', TACA_URL . 'assets/editor.css', array(), TACA_VERSION . '.' . ( file_exists( $css ) ? filemtime( $css ) : '0' ) );
		$js = TACA_DIR . 'assets/intelligence.js';
		wp_enqueue_script( 'taca-intel', TACA_URL . 'assets/intelligence.js', array( 'jquery' ), TACA_VERSION . '.' . ( file_exists( $js ) ? filemtime( $js ) : '0' ), true );
		wp_localize_script( 'taca-intel', 'TACA_INTEL', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'taca_intel' ),
		) );
	}

	private static function guard( $cap = 'edit_posts' ) {
		check_ajax_referer( 'taca_intel', 'nonce' );
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tirtasadewa-ai-content-assistant' ) ), 403 );
		}
	}

	/** Panggil AI pengguna; kembalikan string atau WP_Error. */
	private static function ai( $system, $user, $max_tokens = 900 ) {
		if ( ! TACA_AI_Client::configured() ) {
			return new WP_Error( 'taca_no_ai', __( 'AI belum diatur.', 'tirtasadewa-ai-content-assistant' ) );
		}
		return TACA_AI_Client::complete( $system, $user, array(), array(
			'timeout' => 120, 'max_tokens' => $max_tokens, 'temperature' => 0.6,
		) );
	}

	/** Objek JSON pertama dari keluaran AI (toleran ekor teks). */
	private static function extract_json( $text ) {
		$start = strpos( (string) $text, '{' );
		if ( false === $start ) { return null; }
		$depth = 0; $in_str = false; $esc = false; $len = strlen( $text );
		for ( $i = $start; $i < $len; $i++ ) {
			$c = $text[ $i ];
			if ( $in_str ) {
				if ( $esc ) { $esc = false; }
				elseif ( '\\' === $c ) { $esc = true; }
				elseif ( '"' === $c ) { $in_str = false; }
				continue;
			}
			if ( '"' === $c ) { $in_str = true; }
			elseif ( '{' === $c ) { $depth++; }
			elseif ( '}' === $c ) {
				$depth--;
				if ( 0 === $depth ) {
					$data = json_decode( substr( $text, $start, $i - $start + 1 ), true );
					return is_array( $data ) ? $data : null;
				}
			}
		}
		return null;
	}

	/* ================= Halaman ================= */

	public static function page() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'Permission denied.', 'tirtasadewa-ai-content-assistant' ) ); }
		$ai = TACA_AI_Client::configured();
		$recent = get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'draft', 'future' ), 'posts_per_page' => 30, 'orderby' => 'date', 'order' => 'DESC' ) );
		$published = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 30, 'orderby' => 'date', 'order' => 'DESC' ) );
		$dna = get_option( 'taca_style_dna', array() );
		$heal = get_option( 'taca_heal_queue', array() );
		?>
		<div class="wrap taca-wrap taca-settings taca-intel">
			<div class="taca-hero">
				<h1><?php esc_html_e( 'Kecerdasan SEO', 'tirtasadewa-ai-content-assistant' ); ?></h1>
				<p><?php esc_html_e( 'Lima fitur pembeda: peta klaster otoritas topik, konten yang menyembuhkan diri, penjaga fakta, Excel jadi halaman SEO, dan DNA gaya penulis. Full AI memakai endpoint Anda sendiri; fallback lokal selalu diberi label jujur.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<span class="taca-mode <?php echo $ai ? 'taca-mode--ai' : 'taca-mode--local'; ?>"><?php echo $ai ? esc_html__( 'Full AI — endpoint Anda aktif', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'AI belum diatur — fitur berjalan mode lokal berlabel', 'tirtasadewa-ai-content-assistant' ); ?></span>
			</div>

			<nav class="taca-intel-nav" aria-label="<?php esc_attr_e( 'Fitur Kecerdasan SEO', 'tirtasadewa-ai-content-assistant' ); ?>">
				<a href="#taca-cluster"><?php esc_html_e( 'Klaster Topik', 'tirtasadewa-ai-content-assistant' ); ?></a>
				<a href="#taca-heal"><?php esc_html_e( 'Menyembuhkan Diri', 'tirtasadewa-ai-content-assistant' ); ?></a>
				<a href="#taca-fact"><?php esc_html_e( 'Penjaga Fakta', 'tirtasadewa-ai-content-assistant' ); ?></a>
				<a href="#taca-excel"><?php esc_html_e( 'Excel Jadi SEO', 'tirtasadewa-ai-content-assistant' ); ?></a>
				<a href="#taca-style"><?php esc_html_e( 'DNA Gaya', 'tirtasadewa-ai-content-assistant' ); ?></a>
			</nav>

			<section class="taca-panel taca-intel-panel" id="taca-cluster">
				<h2><?php esc_html_e( '1. Mesin Klaster Otoritas Topik', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Memetakan artikel terbit jadi pilar dan klaster dari kategori, tag, dan kata kunci fokus; mendeteksi artikel yang saling berebut kata kunci (kanibalisasi); menunjukkan celah topik; dan menyarankan artikel berikutnya lengkap internal link-nya.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<p><button type="button" class="button button-primary" id="taca-cluster-btn"><?php esc_html_e( 'Petakan Klaster Situs Saya', 'tirtasadewa-ai-content-assistant' ); ?></button></p>
				<div id="taca-cluster-result" class="taca-intel-result" role="status"></div>
			</section>

			<section class="taca-panel taca-intel-panel" id="taca-heal">
				<h2><?php esc_html_e( '2. Konten Menyembuhkan Diri', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Audit artikel lama: meta, alt gambar, tautan internal rusak, isi tipis/basi, dan skor SEO. Berjalan otomatis seminggu sekali dan bisa dipindai manual. Perbaikan AI selalu ditampilkan sebagai pratinjau dulu — tidak ada yang diubah diam-diam.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<?php if ( ! empty( $heal['scanned'] ) ) : ?>
					<p class="taca-note"><?php printf( esc_html__( 'Pindaian terakhir: %1$s — %2$d artikel masuk antrean perbaikan.', 'tirtasadewa-ai-content-assistant' ), esc_html( wp_date( 'd M Y H:i', (int) $heal['scanned'] ) ), (int) count( isset( $heal['items'] ) ? $heal['items'] : array() ) ); ?></p>
				<?php endif; ?>
				<p><button type="button" class="button button-primary" id="taca-heal-btn"><?php esc_html_e( 'Pindai Artikel Lama Sekarang', 'tirtasadewa-ai-content-assistant' ); ?></button></p>
				<div id="taca-heal-result" class="taca-intel-result" role="status"></div>
			</section>

			<section class="taca-panel taca-intel-panel" id="taca-fact">
				<h2><?php esc_html_e( '3. Penjaga Fakta AI', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Menandai klaim penting, angka, tanggal, dan kata superlatif di artikel, lalu meminta sumbernya. Klaim berisiko tinggi tanpa sumber akan menghalangi penjadwalan lewat gerbang SEO. Plugin tidak memeriksa kebenaran ke internet — penilaian bersandar pada sumber yang Anda masukkan.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<div class="taca-gen-grid">
					<p><label for="taca-fact-post"><strong><?php esc_html_e( 'Artikel yang diperiksa', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
					<select id="taca-fact-post">
						<?php foreach ( $recent as $p ) : ?>
							<option value="<?php echo esc_attr( $p->ID ); ?>"><?php echo esc_html( get_the_title( $p ) . ' (' . $p->post_status . ')' ); ?></option>
						<?php endforeach; ?>
					</select></p>
					<p><label for="taca-fact-sources"><strong><?php esc_html_e( 'Sumber Anda (satu per baris: URL atau catatan)', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
					<textarea id="taca-fact-sources" rows="3" placeholder="https://sumber-resmi.example/data"></textarea></p>
				</div>
				<p><button type="button" class="button button-primary" id="taca-fact-btn"><?php esc_html_e( 'Periksa Klaim Artikel', 'tirtasadewa-ai-content-assistant' ); ?></button></p>
				<div id="taca-fact-result" class="taca-intel-result" role="status"></div>
			</section>

			<section class="taca-panel taca-intel-panel" id="taca-excel">
				<h2><?php esc_html_e( '4. Excel Jadi Halaman SEO', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Unggah CSV/XLSX data produk, layanan, atau kota (maks 2 MB, 100 baris). Petakan kolomnya, lihat pratinjau pengantar AI yang berbeda tiap baris, lalu buat draft SEO unik — duplikat otomatis dilewati. Maksimal 20 draft per batch agar aman.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<p>
					<label for="taca-excel-file"><strong><?php esc_html_e( 'Berkas CSV/XLSX', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
					<input type="file" id="taca-excel-file" accept=".csv,.xlsx">
					<button type="button" class="button button-primary" id="taca-excel-upload-btn"><?php esc_html_e( 'Unggah & Baca Kolom', 'tirtasadewa-ai-content-assistant' ); ?></button>
				</p>
				<div id="taca-excel-result" class="taca-intel-result" role="status"></div>
			</section>

			<section class="taca-panel taca-intel-panel" id="taca-style">
				<h2><?php esc_html_e( '5. DNA Gaya Penulis', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Pelajari gaya dari artikel lama pilihan Anda — panjang kalimat, nada, sapaan, dan struktur — lalu Buat Artikel SEO menulis mengikuti gaya itu. Profil bisa dimatikan atau dihapus kapan pun.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<?php if ( ! empty( $dna['profile'] ) ) : ?>
					<div class="taca-card">
						<div class="taca-card__label"><?php esc_html_e( 'Profil gaya tersimpan', 'tirtasadewa-ai-content-assistant' ); ?>
						<span class="taca-card__count"><?php echo ! empty( $dna['enabled'] ) ? esc_html__( 'Aktif dipakai Buat Artikel SEO', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Nonaktif', 'tirtasadewa-ai-content-assistant' ); ?></span></div>
						<pre><?php echo esc_html( $dna['profile'] ); ?></pre>
						<div class="taca-actions">
							<button type="button" class="button" id="taca-style-toggle"><?php echo ! empty( $dna['enabled'] ) ? esc_html__( 'Matikan DNA Gaya', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Aktifkan DNA Gaya', 'tirtasadewa-ai-content-assistant' ); ?></button>
							<button type="button" class="button" id="taca-style-delete"><?php esc_html_e( 'Hapus Profil Gaya', 'tirtasadewa-ai-content-assistant' ); ?></button>
						</div>
					</div>
				<?php endif; ?>
				<fieldset class="taca-toggles">
					<legend><?php esc_html_e( 'Pilih 2–5 artikel contoh gaya Anda', 'tirtasadewa-ai-content-assistant' ); ?></legend>
					<?php foreach ( $published as $p ) : ?>
						<label><input type="checkbox" class="taca-style-post" value="<?php echo esc_attr( $p->ID ); ?>"> <?php echo esc_html( get_the_title( $p ) ); ?></label>
					<?php endforeach; ?>
					<?php if ( ! $published ) : ?><p class="taca-note"><?php esc_html_e( 'Belum ada artikel terbit untuk dipelajari gayanya.', 'tirtasadewa-ai-content-assistant' ); ?></p><?php endif; ?>
				</fieldset>
				<p><button type="button" class="button button-primary" id="taca-style-btn"><?php esc_html_e( 'Pelajari Gaya Saya', 'tirtasadewa-ai-content-assistant' ); ?></button></p>
				<div id="taca-style-result" class="taca-intel-result" role="status"></div>
			</section>
		</div>
		<?php
	}

	/* ================= 1. Klaster Otoritas Topik ================= */

	private static function published_data( $limit = 300 ) {
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $limit, 'orderby' => 'date', 'order' => 'DESC' ) );
		$out = array();
		foreach ( $posts as $p ) {
			$kw = (string) get_post_meta( $p->ID, '_taca_focus_keyword', true );
			if ( '' === trim( $kw ) ) { $kw = TACA_SEO::focus_keyword( '', $p->post_title, $p->post_content ); }
			$cats = wp_get_post_categories( $p->ID, array( 'fields' => 'names' ) );
			$tags = wp_get_post_tags( $p->ID, array( 'fields' => 'names' ) );
			$out[] = array(
				'id' => $p->ID, 'title' => get_the_title( $p ), 'url' => get_permalink( $p ),
				'edit' => get_edit_post_link( $p, 'raw' ), 'keyword' => mb_strtolower( trim( $kw ) ),
				'cats' => is_array( $cats ) ? $cats : array(), 'tags' => is_array( $tags ) ? $tags : array(),
				'words' => count( TACA_SEO::words( $p->post_content ) ),
				'content' => $p->post_content,
			);
		}
		return $out;
	}

	public static function ajax_cluster() {
		self::guard();
		@set_time_limit( 180 ); // phpcs:ignore -- saran AI bisa lambat.
		$data = self::published_data();
		if ( count( $data ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Butuh minimal 2 artikel terbit untuk memetakan klaster. Terbitkan artikel dulu, lalu petakan lagi.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		// Kelompokkan per kategori utama; tanpa kategori masuk klaster kata kunci.
		$groups = array();
		foreach ( $data as $d ) {
			$key = $d['cats'] ? $d['cats'][0] : ( $d['keyword'] ? ucwords( $d['keyword'] ) : __( 'Tanpa kategori', 'tirtasadewa-ai-content-assistant' ) );
			$groups[ $key ][] = $d;
		}
		$clusters = array();
		foreach ( $groups as $name => $items ) {
			usort( $items, static function ( $a, $b ) { return $b['words'] <=> $a['words']; } );
			$pillar = $items[0];
			$members = array();
			foreach ( array_slice( $items, 1 ) as $m ) {
				$members[] = array(
					'title' => $m['title'], 'url' => $m['url'], 'edit' => $m['edit'],
					'keyword' => $m['keyword'], 'words' => $m['words'],
					'links_pillar' => false !== strpos( $m['content'], $pillar['url'] ),
				);
			}
			$clusters[] = array(
				'name' => $name, 'count' => count( $items ),
				'pillar' => array( 'title' => $pillar['title'], 'url' => $pillar['url'], 'edit' => $pillar['edit'], 'keyword' => $pillar['keyword'], 'words' => $pillar['words'] ),
				'members' => $members,
			);
		}
		usort( $clusters, static function ( $a, $b ) { return $b['count'] <=> $a['count']; } );

		// Kanibalisasi: kata kunci fokus sama persis, atau judul sangat mirip.
		$by_kw = array();
		foreach ( $data as $d ) { if ( '' !== $d['keyword'] ) { $by_kw[ $d['keyword'] ][] = $d; } }
		$cannibal = array();
		foreach ( $by_kw as $kw => $items ) {
			if ( count( $items ) > 1 ) {
				$cannibal[] = array(
					'keyword' => $kw,
					'posts' => array_map( static function ( $d ) { return array( 'title' => $d['title'], 'edit' => $d['edit'], 'words' => $d['words'] ); }, $items ),
					'advice' => __( 'Satu kata kunci fokus dipakai beberapa artikel: jadikan yang terkuat pilar, ubah fokus artikel lain ke variasi long-tail, dan tautkan semuanya ke pilar.', 'tirtasadewa-ai-content-assistant' ),
				);
			}
		}

		// Celah + saran artikel berikutnya: AI bila ada, lokal berlabel bila tidak.
		$source = 'local';
		$suggestions = array();
		$titles = array_map( static function ( $d ) { return '- ' . $d['title'] . ' [' . implode( ', ', $d['cats'] ) . '] kw: ' . $d['keyword']; }, array_slice( $data, 0, 60 ) );
		$ai = self::ai(
			'You are an SEO topical-authority strategist. Reply with ONE JSON object only. Never invent search-volume numbers.',
			"Published articles on this site:\n" . implode( "\n", $titles ) . "\n\n"
			. 'Find topic gaps in the existing clusters and suggest the next articles. Reply JSON: '
			. '{"gaps":["gap topic"],"suggestions":[{"keyword":"focus keyword","title":"article title max 50 chars","cluster":"cluster name","why":"why this strengthens topical authority","link_to":"exact existing article title to internally link"}]}'
			. "\nRules: 4-6 suggestions in Bahasa Indonesia, each a distinct search intent not already covered, link_to must be an exact title from the list.",
			1100
		);
		if ( ! is_wp_error( $ai ) ) {
			$json = self::extract_json( $ai );
			if ( $json && ! empty( $json['suggestions'] ) ) {
				$source = 'ai';
				foreach ( array_slice( (array) $json['suggestions'], 0, 6 ) as $s ) {
					if ( ! is_array( $s ) || empty( $s['keyword'] ) ) { continue; }
					$suggestions[] = array(
						'keyword' => sanitize_text_field( $s['keyword'] ),
						'title' => sanitize_text_field( $s['title'] ?? '' ),
						'cluster' => sanitize_text_field( $s['cluster'] ?? '' ),
						'why' => sanitize_text_field( $s['why'] ?? '' ),
						'link_to' => sanitize_text_field( $s['link_to'] ?? '' ),
					);
				}
				$gaps = array_map( 'sanitize_text_field', array_slice( (array) ( $json['gaps'] ?? array() ), 0, 6 ) );
			}
		}
		if ( 'ai' !== $source ) {
			$gaps = array();
			foreach ( array_slice( $clusters, 0, 4 ) as $c ) {
				if ( $c['count'] < 3 ) { $gaps[] = sprintf( /* translators: 1: cluster, 2: count. */ __( 'Klaster “%1$s” baru %2$d artikel — perlu penguat.', 'tirtasadewa-ai-content-assistant' ), $c['name'], $c['count'] ); }
				$seed = $c['pillar']['keyword'] ? $c['pillar']['keyword'] : $c['name'];
				foreach ( array_slice( TACA_SEO::longtail( $seed, $c['pillar']['title'], '' ), 0, 2 ) as $lt ) {
					$suggestions[] = array(
						'keyword' => $lt['text'], 'title' => ucwords( $lt['text'] ), 'cluster' => $c['name'],
						'why' => __( 'Saran lokal dari pola long-tail (bukan data volume pencarian).', 'tirtasadewa-ai-content-assistant' ),
						'link_to' => $c['pillar']['title'],
					);
				}
			}
			$suggestions = array_slice( $suggestions, 0, 6 );
		}
		$article_url = admin_url( 'admin.php?page=' . TACA_Article::SLUG );
		foreach ( $suggestions as &$s ) {
			$s['create_url'] = add_query_arg( 'kw', $s['keyword'], $article_url );
		}
		unset( $s );
		wp_send_json_success( array(
			'source' => $source,
			'total' => count( $data ),
			'clusters' => $clusters,
			'cannibal' => $cannibal,
			'gaps' => isset( $gaps ) ? $gaps : array(),
			'suggestions' => $suggestions,
		) );
	}

	/* ================= 2. Konten Menyembuhkan Diri ================= */

	/** Tautan internal rusak: href situs sendiri yang tidak menunjuk post/halaman. */
	private static function broken_internal_links( $content ) {
		$broken = array();
		if ( ! preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1/is', (string) $content, $m ) ) { return $broken; }
		$home = home_url();
		foreach ( array_unique( $m[2] ) as $href ) {
			$url = html_entity_decode( $href, ENT_QUOTES );
			if ( '' === $url || '#' === $url[0] ) { continue; }
			if ( 0 !== strpos( $url, $home ) && ! ( '/' === $url[0] && '/' !== ( $url[1] ?? '' ) ) ) { continue; }
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( preg_match( '/\.(jpg|jpeg|png|gif|webp|svg|pdf|zip|css|js)$/i', $path ) ) { continue; }
			if ( preg_match( '#^/(wp-admin|wp-login|wp-content|wp-includes|feed|category|tag|author)/#', $path ) ) { continue; }
			if ( '/' === $path || '' === $path ) { continue; }
			if ( ! url_to_postid( $url ) ) { $broken[] = $url; }
		}
		return array_slice( $broken, 0, 10 );
	}

	private static function heal_issues( $post ) {
		$issues = array();
		$meta = (string) get_post_meta( $post->ID, '_taca_meta_description', true );
		if ( '' === trim( $meta ) ) { $issues[] = 'meta_kosong'; }
		elseif ( mb_strlen( $meta ) < 110 ) { $issues[] = 'meta_pendek'; }
		if ( '' === trim( (string) $post->post_excerpt ) ) { $issues[] = 'excerpt_kosong'; }
		$thumb = get_post_thumbnail_id( $post );
		if ( ! $thumb ) { $issues[] = 'tanpa_gambar'; }
		elseif ( '' === trim( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ) ) { $issues[] = 'alt_kosong'; }
		$words = count( TACA_SEO::words( $post->post_content ) );
		if ( $words < 300 ) { $issues[] = 'isi_tipis'; }
		$age_days = ( time() - get_post_time( 'U', true, $post ) ) / DAY_IN_SECONDS;
		$kw = (string) get_post_meta( $post->ID, '_taca_focus_keyword', true );
		$analysis = TACA_SEO::analyze( $post->post_title, $post->post_content, $kw, $post->ID );
		if ( $age_days > 180 && $analysis['score'] < 70 ) { $issues[] = 'basi'; }
		$broken = self::broken_internal_links( $post->post_content );
		if ( $broken ) { $issues[] = 'tautan_rusak'; }
		if ( false === strpos( $post->post_content, home_url( '/' ) ) && ! preg_match( '/href=["\']\/(?!\/)/', $post->post_content ) ) { $issues[] = 'tanpa_internal_link'; }
		return array( 'issues' => $issues, 'score' => $analysis['score'], 'words' => $words, 'broken' => $broken, 'keyword' => $analysis['keyword'] );
	}

	public static function heal_scan() {
		$posts = get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'date', 'order' => 'ASC' ) );
		$items = array();
		foreach ( $posts as $p ) {
			$h = self::heal_issues( $p );
			if ( ! $h['issues'] ) { continue; }
			$items[] = array(
				'id' => $p->ID, 'title' => get_the_title( $p ), 'edit' => get_edit_post_link( $p, 'raw' ),
				'issues' => $h['issues'], 'score' => $h['score'], 'words' => $h['words'], 'broken' => $h['broken'],
			);
		}
		usort( $items, static function ( $a, $b ) { return $a['score'] <=> $b['score']; } );
		$queue = array( 'scanned' => time(), 'total' => count( $posts ), 'items' => array_slice( $items, 0, 100 ) );
		update_option( 'taca_heal_queue', $queue, false );
		return $queue;
	}

	public static function weekly_scan() { self::heal_scan(); }

	public static function ajax_heal_scan() {
		self::guard();
		$queue = self::heal_scan();
		$labels = array(
			'meta_kosong' => __( 'Meta kosong', 'tirtasadewa-ai-content-assistant' ), 'meta_pendek' => __( 'Meta terlalu pendek', 'tirtasadewa-ai-content-assistant' ),
			'excerpt_kosong' => __( 'Excerpt kosong', 'tirtasadewa-ai-content-assistant' ), 'tanpa_gambar' => __( 'Tanpa gambar utama', 'tirtasadewa-ai-content-assistant' ),
			'alt_kosong' => __( 'Alt gambar kosong', 'tirtasadewa-ai-content-assistant' ), 'isi_tipis' => __( 'Isi < 300 kata', 'tirtasadewa-ai-content-assistant' ),
			'basi' => __( 'Basi (>180 hari, skor rendah)', 'tirtasadewa-ai-content-assistant' ), 'tautan_rusak' => __( 'Tautan internal rusak', 'tirtasadewa-ai-content-assistant' ),
			'tanpa_internal_link' => __( 'Tanpa internal link', 'tirtasadewa-ai-content-assistant' ),
		);
		foreach ( $queue['items'] as &$it ) {
			$it['issue_labels'] = array_map( static function ( $i ) use ( $labels ) { return $labels[ $i ] ?? $i; }, $it['issues'] );
		}
		unset( $it );
		wp_send_json_success( $queue );
	}

	public static function ajax_heal_propose() {
		self::guard();
		@set_time_limit( 180 ); // phpcs:ignore -- perbaikan AI bisa lambat.
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Artikel tidak ditemukan / tidak boleh diedit.', 'tirtasadewa-ai-content-assistant' ) ), 403 );
		}
		$h = self::heal_issues( $post );
		$kw = $h['keyword'];
		$old = array(
			'meta' => (string) get_post_meta( $post_id, '_taca_meta_description', true ),
			'excerpt' => (string) $post->post_excerpt,
			'alt' => get_post_thumbnail_id( $post ) ? (string) get_post_meta( get_post_thumbnail_id( $post ), '_wp_attachment_image_alt', true ) : '',
		);
		$related = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 5, 'post__not_in' => array( $post_id ), 's' => $kw ) );
		$related_txt = array();
		foreach ( $related as $r ) { $related_txt[] = '- "' . get_the_title( $r ) . '" => ' . get_permalink( $r ); }
		$source = 'local';
		$proposal = array( 'meta' => '', 'excerpt' => '', 'alt' => '', 'addition' => '', 'link_url' => '', 'link_title' => '' );
		$ai = self::ai(
			'You repair old WordPress articles for SEO. Reply with ONE JSON object only. Never invent statistics, prices, dates, or sources.',
			'Article title: "' . $post->post_title . '" focus keyword: "' . $kw . '" issues: ' . implode( ', ', $h['issues'] ) . "\n"
			. "Current content (plain, truncated):\n" . mb_substr( TACA_SEO::plain( $post->post_content ), 0, 3500 ) . "\n"
			. ( $related_txt ? "Internal link candidates (exact URLs):\n" . implode( "\n", $related_txt ) . "\n" : '' )
			. 'Reply JSON: {"meta":"140-150 chars","excerpt":"about 30 words","alt":"featured image alt max 125 chars","addition_html":"<h2>...</h2><p>fresh useful section 150-220 words</p>","link_url":"exact candidate url or empty","link_title":"its title or empty"}'
			. "\nWrite in the article language. Addition must add genuinely new value, not repeat.",
			1100
		);
		if ( ! is_wp_error( $ai ) ) {
			$json = self::extract_json( $ai );
			if ( $json ) {
				$source = 'ai';
				$proposal['meta'] = mb_substr( sanitize_text_field( $json['meta'] ?? '' ), 0, 155 );
				$proposal['excerpt'] = sanitize_text_field( $json['excerpt'] ?? '' );
				$proposal['alt'] = mb_substr( sanitize_text_field( $json['alt'] ?? '' ), 0, 125 );
				$proposal['addition'] = wp_kses_post( (string) ( $json['addition_html'] ?? '' ) );
				$link = esc_url_raw( (string) ( $json['link_url'] ?? '' ) );
				// Hanya tautan internal nyata yang diterima.
				if ( $link && 0 === strpos( $link, home_url() ) && url_to_postid( $link ) ) {
					$proposal['link_url'] = $link;
					$proposal['link_title'] = sanitize_text_field( $json['link_title'] ?? '' );
				}
			}
		}
		if ( 'ai' !== $source ) {
			$proposal['meta'] = TACA_SEO::meta( $post->post_title, $post->post_content, $kw );
			$proposal['excerpt'] = wp_trim_words( TACA_SEO::plain( $post->post_content ), 30, '…' );
			$img = TACA_SEO::image_text( $post->post_title, $post->post_content, $kw );
			$proposal['alt'] = $img['alt'];
			if ( $related ) { $proposal['link_url'] = get_permalink( $related[0] ); $proposal['link_title'] = get_the_title( $related[0] ); }
		}
		set_transient( 'taca_heal_prop_' . get_current_user_id() . '_' . $post_id, array(
			'proposal' => $proposal, 'broken' => $h['broken'], 'source' => $source,
		), HOUR_IN_SECONDS );
		wp_send_json_success( array(
			'post_id' => $post_id, 'title' => $post->post_title, 'source' => $source,
			'issues' => $h['issues'], 'score' => $h['score'], 'old' => $old,
			'proposal' => $proposal, 'broken' => $h['broken'],
		) );
	}

	public static function ajax_heal_apply() {
		self::guard();
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Artikel tidak ditemukan / tidak boleh diedit.', 'tirtasadewa-ai-content-assistant' ) ), 403 );
		}
		$stored = get_transient( 'taca_heal_prop_' . get_current_user_id() . '_' . $post_id );
		if ( ! is_array( $stored ) ) {
			wp_send_json_error( array( 'message' => __( 'Pratinjau perbaikan kedaluwarsa. Buat pratinjau lagi.', 'tirtasadewa-ai-content-assistant' ) ), 404 );
		}
		$fields = isset( $_POST['fields'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ) : array();
		$proposal = $stored['proposal'];
		$applied = array();
		$content = $post->post_content;
		if ( in_array( 'meta', $fields, true ) && '' !== $proposal['meta'] ) {
			update_post_meta( $post_id, '_taca_meta_description', $proposal['meta'] );
			$applied[] = 'meta';
		}
		if ( in_array( 'alt', $fields, true ) && '' !== $proposal['alt'] && get_post_thumbnail_id( $post ) ) {
			update_post_meta( get_post_thumbnail_id( $post ), '_wp_attachment_image_alt', $proposal['alt'] );
			$applied[] = 'alt';
		}
		$upd = array( 'ID' => $post_id );
		if ( in_array( 'excerpt', $fields, true ) && '' !== $proposal['excerpt'] ) {
			$upd['post_excerpt'] = $proposal['excerpt'];
			$applied[] = 'excerpt';
		}
		if ( in_array( 'addition', $fields, true ) && '' !== trim( wp_strip_all_tags( $proposal['addition'] ) ) ) {
			$content .= "\n\n" . $proposal['addition'];
			$applied[] = 'addition';
		}
		if ( in_array( 'link', $fields, true ) && '' !== $proposal['link_url'] && false === strpos( $content, $proposal['link_url'] ) ) {
			$content .= "\n<p>" . esc_html__( 'Baca juga: ', 'tirtasadewa-ai-content-assistant' ) . '<a href="' . esc_url( $proposal['link_url'] ) . '">' . esc_html( $proposal['link_title'] ? $proposal['link_title'] : $proposal['link_url'] ) . '</a></p>';
			$applied[] = 'link';
		}
		if ( in_array( 'broken', $fields, true ) && ! empty( $stored['broken'] ) ) {
			foreach ( $stored['broken'] as $bad ) {
				// Ganti href rusak dengan tautan terkait bila ada, else lepas tautannya.
				if ( '' !== $proposal['link_url'] ) {
					$content = str_replace( array( 'href="' . $bad . '"', "href='" . $bad . "'" ), 'href="' . esc_url( $proposal['link_url'] ) . '"', $content );
				} else {
					$content = preg_replace( '/<a\s[^>]*href=(["\'])' . preg_quote( $bad, '/' ) . '\1[^>]*>(.*?)<\/a>/is', '$2', $content );
				}
			}
			$applied[] = 'broken';
		}
		if ( $content !== $post->post_content ) { $upd['post_content'] = $content; }
		if ( count( $upd ) > 1 ) {
			$r = wp_update_post( $upd, true ); // revisi WordPress tersimpan otomatis.
			if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ), 500 ); }
		}
		delete_transient( 'taca_heal_prop_' . get_current_user_id() . '_' . $post_id );
		$after = self::heal_issues( get_post( $post_id ) );
		wp_send_json_success( array(
			'applied' => $applied, 'score' => $after['score'], 'issues' => $after['issues'],
			'message' => sprintf( /* translators: 1: fields, 2: score. */ __( 'Perbaikan diterapkan (%1$s). Skor SEO sekarang %2$d/100. Revisi lama tersimpan di WordPress.', 'tirtasadewa-ai-content-assistant' ), implode( ', ', $applied ), $after['score'] ),
		) );
	}

	/* ================= 3. Penjaga Fakta AI ================= */

	/** Ekstrak kalimat berklaim: angka, persen, tanggal, superlatif/janji. */
	public static function extract_claims( $content ) {
		$plain = TACA_SEO::plain( $content );
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $plain );
		$claims = array();
		$super = '/\b(terbaik|tercepat|termurah|terbesar|pertama|nomor satu|no\.?\s*1|dijamin|garansi|100\s?%|pasti|selalu|tidak pernah|best|fastest|cheapest|largest|guaranteed|number one)\b/iu';
		foreach ( (array) $sentences as $s ) {
			$s = trim( $s );
			if ( mb_strlen( $s ) < 25 ) { continue; }
			$kind = '';
			$risk = 'rendah';
			if ( preg_match( $super, $s ) ) { $kind = 'superlatif'; $risk = 'tinggi'; }
			elseif ( preg_match( '/\d+(?:[.,]\d+)?\s*(%|persen|percent)/iu', $s ) ) { $kind = 'persentase'; $risk = 'sedang'; }
			elseif ( preg_match( '/\b(19|20)\d{2}\b|\b\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}\b/u', $s ) ) { $kind = 'tanggal'; $risk = 'sedang'; }
			elseif ( preg_match( '/\b\d{2,}([.,]\d+)?\b/u', $s ) ) { $kind = 'angka'; $risk = 'sedang'; }
			if ( '' === $kind ) { continue; }
			$claims[] = array( 'text' => mb_substr( $s, 0, 300 ), 'kind' => $kind, 'risk' => $risk, 'verdict' => '', 'note' => '' );
			if ( count( $claims ) >= 30 ) { break; }
		}
		return $claims;
	}

	/** Risiko tinggi belum bersumber — dipakai gerbang jadwal. */
	public static function fact_gate_fix( $post_id ) {
		$meta = $post_id ? get_post_meta( $post_id, '_taca_fact_guard', true ) : null;
		if ( is_array( $meta ) && ! empty( $meta['checked'] ) ) {
			return ! empty( $meta['high_unresolved'] )
				? __( 'Penjaga Fakta: masih ada klaim berisiko tinggi tanpa sumber. Periksa di menu Kecerdasan SEO, tambahkan sumber, atau lunakkan klaimnya.', 'tirtasadewa-ai-content-assistant' )
				: '';
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) { return ''; }
		foreach ( self::extract_claims( $post->post_content ) as $c ) {
			if ( 'tinggi' === $c['risk'] ) {
				return __( 'Penjaga Fakta: ada klaim superlatif/janji yang belum diperiksa sumbernya. Periksa di menu Kecerdasan SEO sebelum menjadwalkan.', 'tirtasadewa-ai-content-assistant' );
			}
		}
		return '';
	}

	public static function ajax_fact_check() {
		self::guard();
		@set_time_limit( 180 ); // phpcs:ignore -- penilaian AI bisa lambat.
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Artikel tidak ditemukan / tidak boleh diedit.', 'tirtasadewa-ai-content-assistant' ) ), 403 );
		}
		$sources_raw = isset( $_POST['sources'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sources'] ) ) : '';
		$sources = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $sources_raw ) ) ) );
		$claims = self::extract_claims( $post->post_content );
		$source = 'local';
		if ( $claims ) {
			$list = array();
			foreach ( $claims as $i => $c ) { $list[] = ( $i + 1 ) . '. [' . $c['kind'] . '] ' . $c['text']; }
			$ai = self::ai(
				'You are a fact-check assistant. You cannot browse the internet. Judge claims ONLY against the sources the user provided. Reply with ONE JSON object only.',
				"Claims from the article \"{$post->post_title}\":\n" . implode( "\n", $list ) . "\n\nUser-provided sources:\n"
				. ( $sources ? implode( "\n", $sources ) : '(none provided)' )
				. "\n\nReply JSON: {\"verdicts\":[{\"i\":1,\"verdict\":\"didukung|tidak_didukung|perlu_sumber\",\"note\":\"short reason in Bahasa Indonesia\"}]}"
				. "\nRules: verdict didukung only when a provided source plausibly supports the claim; superlatives/guarantees without a strong source = perlu_sumber; never claim you verified anything online.",
				1100
			);
			if ( ! is_wp_error( $ai ) ) {
				$json = self::extract_json( $ai );
				if ( $json && ! empty( $json['verdicts'] ) ) {
					$source = 'ai';
					foreach ( (array) $json['verdicts'] as $v ) {
						$i = isset( $v['i'] ) ? (int) $v['i'] - 1 : -1;
						if ( ! isset( $claims[ $i ] ) ) { continue; }
						$verdict = sanitize_key( $v['verdict'] ?? '' );
						if ( ! in_array( $verdict, array( 'didukung', 'tidak_didukung', 'perlu_sumber' ), true ) ) { $verdict = 'perlu_sumber'; }
						$claims[ $i ]['verdict'] = $verdict;
						$claims[ $i ]['note'] = sanitize_text_field( $v['note'] ?? '' );
					}
				}
			}
		}
		if ( 'ai' !== $source ) {
			foreach ( $claims as &$c ) {
				$c['verdict'] = $sources ? 'perlu_sumber' : 'perlu_sumber';
				$c['note'] = __( 'Penilaian lokal: klaim jenis ini wajib punya sumber yang bisa ditunjuk pembaca.', 'tirtasadewa-ai-content-assistant' );
			}
			unset( $c );
		}
		$high_unresolved = 0;
		foreach ( $claims as $c ) {
			if ( 'tinggi' === $c['risk'] && 'didukung' !== $c['verdict'] ) { $high_unresolved++; }
		}
		update_post_meta( $post_id, '_taca_fact_guard', array(
			'checked' => time(), 'source' => $source, 'sources' => $sources,
			'claims' => $claims, 'high_unresolved' => $high_unresolved,
		) );
		wp_send_json_success( array(
			'post_id' => $post_id, 'title' => $post->post_title, 'source' => $source,
			'claims' => $claims, 'sources' => $sources, 'high_unresolved' => $high_unresolved,
			'honest' => __( 'Penilaian bersandar pada sumber yang Anda masukkan; plugin tidak memeriksa kebenaran ke internet.', 'tirtasadewa-ai-content-assistant' ),
		) );
	}

	/* ================= 4. Excel Jadi Halaman SEO ================= */

	private static function excel_key() {
		return 'taca_excel_' . get_current_user_id();
	}

	/** Baca CSV (delimiter , atau ; terdeteksi) jadi baris array. */
	private static function parse_csv( $path ) {
		$raw = file_get_contents( $path ); // phpcs:ignore -- berkas unggahan pengguna, ukuran dibatasi pemanggil.
		if ( false === $raw ) { return new WP_Error( 'taca_excel', __( 'Berkas tidak bisa dibaca.', 'tirtasadewa-ai-content-assistant' ) ); }
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
		$first = strtok( $raw, "\r\n" );
		$delim = substr_count( (string) $first, ';' ) > substr_count( (string) $first, ',' ) ? ';' : ',';
		$rows = array();
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore
		fwrite( $fh, $raw ); // phpcs:ignore
		rewind( $fh );
		while ( false !== ( $r = fgetcsv( $fh, 0, $delim ) ) ) { // phpcs:ignore
			$rows[] = array_map( static function ( $v ) { return trim( (string) $v ); }, $r );
			if ( count( $rows ) > 101 ) { break; }
		}
		fclose( $fh ); // phpcs:ignore
		return $rows;
	}

	/** Baca XLSX tanpa library: ZipArchive + XML sheet pertama. */
	private static function parse_xlsx( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'taca_excel', __( 'Server tidak punya ZipArchive untuk membaca XLSX — simpan sebagai CSV lalu unggah lagi.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'taca_excel', __( 'Berkas XLSX tidak bisa dibuka.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$shared = array();
		$ss = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( false !== $ss ) {
			$xml = simplexml_load_string( $ss );
			if ( $xml ) {
				foreach ( $xml->si as $si ) {
					$text = '';
					if ( isset( $si->t ) ) { $text = (string) $si->t; }
					else { foreach ( $si->r as $r ) { $text .= (string) $r->t; } }
					$shared[] = $text;
				}
			}
		}
		// Sheet pertama menurut workbook.xml + rels (nama berkas sheet bisa
		// sheet2.xml dst. sesudah sheet asli dihapus/diurut ulang di Excel).
		$sheet_path = 'xl/worksheets/sheet1.xml';
		$wb_xml = $zip->getFromName( 'xl/workbook.xml' );
		$rels_xml = $zip->getFromName( 'xl/_rels/workbook.xml.rels' );
		if ( false !== $wb_xml && false !== $rels_xml ) {
			$wb = simplexml_load_string( $wb_xml );
			$rels = simplexml_load_string( $rels_xml );
			if ( $wb && $rels && isset( $wb->sheets->sheet ) ) {
				$rid = (string) $wb->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )['id'];
				foreach ( $rels->Relationship as $rel ) {
					if ( $rid === (string) $rel['Id'] ) {
						$target = ltrim( (string) $rel['Target'], '/' );
						$sheet_path = ( 0 === strpos( $target, 'xl/' ) ) ? $target : 'xl/' . $target;
						break;
					}
				}
			}
		}
		$sheet = $zip->getFromName( $sheet_path );
		$zip->close();
		if ( false === $sheet ) {
			return new WP_Error( 'taca_excel', __( 'Sheet pertama XLSX tidak ditemukan.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$xml = simplexml_load_string( $sheet );
		if ( ! $xml || ! isset( $xml->sheetData ) ) {
			return new WP_Error( 'taca_excel', __( 'Isi XLSX tidak terbaca.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$rows = array();
		foreach ( $xml->sheetData->row as $row ) {
			$cells = array();
			foreach ( $row->c as $c ) {
				$ref = (string) $c['r'];
				$col = 0;
				if ( preg_match( '/^([A-Z]+)/', $ref, $m ) ) {
					foreach ( str_split( $m[1] ) as $ch ) { $col = $col * 26 + ( ord( $ch ) - 64 ); }
					$col--;
				}
				$type = (string) $c['t'];
				if ( 's' === $type ) { $val = $shared[ (int) $c->v ] ?? ''; }
				elseif ( 'inlineStr' === $type ) {
					$val = '';
					if ( isset( $c->is->t ) ) { $val = (string) $c->is->t; }
					elseif ( isset( $c->is->r ) ) { foreach ( $c->is->r as $r ) { $val .= (string) $r->t; } }
				}
				else { $val = isset( $c->v ) ? (string) $c->v : ''; }
				$cells[ $col ] = trim( $val );
			}
			if ( $cells ) {
				ksort( $cells );
				$max = max( array_keys( $cells ) );
				$line = array();
				for ( $i = 0; $i <= $max; $i++ ) { $line[] = $cells[ $i ] ?? ''; }
				$rows[] = $line;
			}
			if ( count( $rows ) > 101 ) { break; }
		}
		return $rows;
	}

	public static function ajax_excel_upload() {
		self::guard();
		if ( empty( $_FILES['file'] ) || ! isset( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- divalidasi di bawah.
			wp_send_json_error( array( 'message' => __( 'Pilih berkas CSV/XLSX dulu.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$file = $_FILES['file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( $size <= 0 || $size > 2 * MB_IN_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'Ukuran berkas harus 1 byte – 2 MB.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		if ( ! in_array( $ext, array( 'csv', 'xlsx' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Hanya berkas .csv atau .xlsx yang diterima.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$tmp = $file['tmp_name']; // phpcs:ignore
		if ( ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'message' => __( 'Unggahan tidak valid.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$rows = 'xlsx' === $ext ? self::parse_xlsx( $tmp ) : self::parse_csv( $tmp );
		if ( is_wp_error( $rows ) ) { wp_send_json_error( array( 'message' => $rows->get_error_message() ), 400 ); }
		$rows = array_values( array_filter( (array) $rows, static function ( $r ) {
			return '' !== trim( implode( '', (array) $r ) );
		} ) );
		if ( count( $rows ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Berkas butuh baris judul kolom + minimal 1 baris data.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$headers = array_map( static function ( $h, $i ) {
			$h = sanitize_text_field( (string) $h );
			return '' !== $h ? $h : 'Kolom ' . ( $i + 1 );
		}, $rows[0], array_keys( $rows[0] ) );
		$data = array_slice( $rows, 1, 100 );
		// Tebak pemetaan kolom dari nama header.
		$guess = array( 'title' => -1, 'keyword' => -1, 'city' => -1, 'desc' => -1, 'price' => -1, 'category' => -1 );
		$patterns = array(
			'title' => '/nama|judul|produk|layanan|title|name/i',
			'keyword' => '/kata kunci|keyword|seo/i',
			'city' => '/kota|city|wilayah|lokasi/i',
			'desc' => '/deskripsi|keterangan|description|detail/i',
			'price' => '/harga|price|tarif/i',
			'category' => '/kategori|category/i',
		);
		foreach ( $headers as $i => $h ) {
			foreach ( $patterns as $field => $re ) {
				if ( -1 === $guess[ $field ] && preg_match( $re, $h ) ) { $guess[ $field ] = $i; }
			}
		}
		if ( -1 === $guess['title'] ) { $guess['title'] = 0; }
		set_transient( self::excel_key(), array( 'headers' => $headers, 'rows' => $data, 'file' => $name ), HOUR_IN_SECONDS );
		wp_send_json_success( array(
			'headers' => $headers, 'total' => count( $data ), 'guess' => $guess,
			'sample' => array_slice( $data, 0, 5 ),
			'message' => sprintf( /* translators: 1: rows, 2: file. */ __( '%1$d baris data terbaca dari %2$s. Petakan kolomnya, lalu buat pratinjau.', 'tirtasadewa-ai-content-assistant' ), count( $data ), $name ),
		) );
	}

	private static function excel_row_data( $stored, $index, $map ) {
		$row = $stored['rows'][ $index ] ?? null;
		if ( ! is_array( $row ) ) { return null; }
		$get = static function ( $field ) use ( $row, $map ) {
			$i = isset( $map[ $field ] ) ? (int) $map[ $field ] : -1;
			return $i >= 0 && isset( $row[ $i ] ) ? sanitize_text_field( (string) $row[ $i ] ) : '';
		};
		$title = $get( 'title' );
		$city = $get( 'city' );
		$keyword = $get( 'keyword' );
		if ( '' === $keyword ) { $keyword = trim( $title . ( $city ? ' ' . $city : '' ) ); }
		$full_title = $title . ( $city && false === mb_stripos( $title, $city ) ? ' di ' . $city : '' );
		$hash = md5( mb_strtolower( $full_title . '|' . $keyword ) );
		$dup = get_posts( array(
			'post_type' => array( 'post', 'page' ), 'post_status' => array( 'publish', 'draft', 'future', 'pending' ),
			'posts_per_page' => 1, 'fields' => 'ids',
			'meta_query' => array( array( 'key' => '_taca_excel_hash', 'value' => $hash ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		if ( ! $dup ) {
			$by_slug = get_page_by_path( sanitize_title( $full_title ), OBJECT, array( 'post', 'page' ) );
			$dup = $by_slug ? array( $by_slug->ID ) : array();
		}
		return array(
			'index' => $index, 'title' => $full_title, 'keyword' => $keyword, 'city' => $city,
			'desc' => $get( 'desc' ), 'price' => $get( 'price' ), 'category' => $get( 'category' ),
			'hash' => $hash, 'duplicate' => ! empty( $dup ),
		);
	}

	private static function excel_map_from_post() {
		$map = array();
		foreach ( array( 'title', 'keyword', 'city', 'desc', 'price', 'category' ) as $f ) {
			$map[ $f ] = isset( $_POST[ 'map_' . $f ] ) ? (int) $_POST[ 'map_' . $f ] : -1; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cast int.
		}
		return $map;
	}

	public static function ajax_excel_preview() {
		self::guard();
		@set_time_limit( 180 ); // phpcs:ignore -- pengantar AI bisa lambat.
		$stored = get_transient( self::excel_key() );
		if ( ! is_array( $stored ) ) {
			wp_send_json_error( array( 'message' => __( 'Sesi Excel kedaluwarsa. Unggah lagi berkasnya.', 'tirtasadewa-ai-content-assistant' ) ), 404 );
		}
		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
		$d = self::excel_row_data( $stored, $index, self::excel_map_from_post() );
		if ( ! $d || '' === trim( $d['title'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Baris ini judulnya kosong, dilewati.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$dna = self::style_instruction();
		$source = 'local';
		$intro = '';
		$ai = self::ai(
			'You write unique SEO page introductions in Bahasa Indonesia. Never invent prices, statistics, or claims not in the data. Output HTML paragraphs only.' . $dna,
			'Write a unique 90-130 word introduction for a page titled "' . $d['title'] . '" focus keyword "' . $d['keyword'] . '".'
			. ( $d['desc'] ? ' Data description: ' . $d['desc'] . '.' : '' )
			. ( $d['price'] ? ' Price data: ' . $d['price'] . ' (mention only as given).' : '' )
			. ( $d['city'] ? ' City: ' . $d['city'] . '.' : '' )
			. ' Keyword in the first sentence naturally. No heading, no links, <p> only.',
			500
		);
		if ( ! is_wp_error( $ai ) ) {
			$intro = wp_kses_post( preg_replace( '/^```(?:html)?\s*|\s*```$/m', '', $ai ) );
			if ( count( TACA_SEO::words( $intro ) ) >= 40 ) { $source = 'ai'; } else { $intro = ''; }
		}
		if ( '' === $intro ) {
			$intro = '<p>' . esc_html( sprintf(
				/* translators: 1: keyword, 2: description. */
				__( '%1$s adalah pilihan yang banyak dicari pembaca yang membutuhkan informasi jelas dan terpercaya. %2$s Halaman ini merangkum hal penting yang perlu Anda ketahui sebelum menghubungi penyedia, termasuk keunggulan, area layanan, dan cara pemesanan yang mudah.', 'tirtasadewa-ai-content-assistant' ),
				ucfirst( $d['keyword'] ),
				$d['desc'] ? $d['desc'] . '.' : ''
			) ) . '</p>';
		}
		$d['intro'] = $intro;
		$d['source'] = $source;
		$d['meta'] = TACA_SEO::meta( $d['title'], $intro . ' ' . $d['desc'], $d['keyword'] );
		$previews = get_transient( self::excel_key() . '_prev' );
		if ( ! is_array( $previews ) ) { $previews = array(); }
		$previews[ $index ] = $d;
		set_transient( self::excel_key() . '_prev', $previews, HOUR_IN_SECONDS );
		$d['intro_text'] = TACA_SEO::plain( $intro );
		unset( $d['intro'] );
		wp_send_json_success( $d );
	}

	public static function ajax_excel_create() {
		self::guard();
		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
		$previews = get_transient( self::excel_key() . '_prev' );
		$d = is_array( $previews ) && isset( $previews[ $index ] ) ? $previews[ $index ] : null;
		if ( ! $d ) {
			wp_send_json_error( array( 'message' => __( 'Pratinjau baris ini tidak ditemukan. Buat pratinjau dulu.', 'tirtasadewa-ai-content-assistant' ) ), 404 );
		}
		if ( ! empty( $d['duplicate'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Duplikat — draft tidak dibuat ulang.', 'tirtasadewa-ai-content-assistant' ), 'duplicate' => true ), 409 );
		}
		$rows_html = '';
		$facts = array_filter( array(
			__( 'Nama', 'tirtasadewa-ai-content-assistant' ) => $d['title'],
			__( 'Kota / area', 'tirtasadewa-ai-content-assistant' ) => $d['city'],
			__( 'Kategori', 'tirtasadewa-ai-content-assistant' ) => $d['category'],
			__( 'Harga / tarif', 'tirtasadewa-ai-content-assistant' ) => $d['price'],
			__( 'Keterangan', 'tirtasadewa-ai-content-assistant' ) => $d['desc'],
		) );
		foreach ( $facts as $k => $v ) {
			$rows_html .= '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		$content = $d['intro']
			. "\n<h2>" . esc_html( sprintf( /* translators: %s: title. */ __( 'Detail %s', 'tirtasadewa-ai-content-assistant' ), $d['title'] ) ) . '</h2>'
			. '<table>' . $rows_html . '</table>'
			. "\n<h2>" . esc_html__( 'Cara Memesan / Menghubungi', 'tirtasadewa-ai-content-assistant' ) . '</h2>'
			. '<p>' . esc_html__( 'Hubungi penyedia untuk memastikan ketersediaan, harga terbaru, dan area layanan. Sampaikan kebutuhan Anda secara jelas agar mendapat penawaran yang tepat.', 'tirtasadewa-ai-content-assistant' ) . '</p>';
		$cat_ids = array();
		if ( '' !== $d['category'] ) {
			$term = term_exists( $d['category'], 'category' );
			if ( ! $term ) { $term = wp_insert_term( $d['category'], 'category' ); }
			if ( ! is_wp_error( $term ) ) { $cat_ids[] = (int) ( is_array( $term ) ? $term['term_id'] : $term ); }
		}
		$post_id = wp_insert_post( array(
			'post_type' => 'post', 'post_status' => 'draft',
			'post_title' => $d['title'], 'post_name' => sanitize_title( $d['title'] ),
			'post_content' => $content, 'post_excerpt' => wp_trim_words( TACA_SEO::plain( $d['intro'] ), 30, '…' ),
			'post_category' => $cat_ids,
		), true );
		if ( is_wp_error( $post_id ) ) { wp_send_json_error( array( 'message' => $post_id->get_error_message() ), 500 ); }
		update_post_meta( $post_id, '_taca_focus_keyword', $d['keyword'] );
		update_post_meta( $post_id, '_taca_meta_description', $d['meta'] );
		update_post_meta( $post_id, '_taca_excel_hash', $d['hash'] );
		update_post_meta( $post_id, '_taca_excel_source', $d['source'] );
		wp_send_json_success( array(
			'post_id' => $post_id, 'title' => $d['title'],
			'edit' => get_edit_post_link( $post_id, 'raw' ),
			'message' => __( 'Draft SEO dibuat.', 'tirtasadewa-ai-content-assistant' ),
		) );
	}

	/* ================= 5. DNA Gaya Penulis ================= */

	/** Instruksi gaya untuk prompt artikel (kosong bila nonaktif). */
	public static function style_instruction() {
		$dna = get_option( 'taca_style_dna', array() );
		if ( empty( $dna['enabled'] ) || empty( $dna['profile'] ) ) { return ''; }
		return "\nAuthor style DNA (follow this voice): " . mb_substr( (string) $dna['profile'], 0, 1200 );
	}

	private static function style_metrics( $posts ) {
		$sentences = 0; $words = 0; $paras = 0; $para_words = 0;
		$sapaan = array( 'anda' => 0, 'kamu' => 0, 'saya' => 0, 'kami' => 0, 'kita' => 0, 'bro' => 0 );
		$questions = 0; $lists = 0; $headings = 0;
		foreach ( $posts as $p ) {
			$plain = TACA_SEO::plain( $p->post_content );
			$w = count( TACA_SEO::words( $plain ) );
			$words += $w;
			$sentences += max( 1, count( preg_split( '/[.!?]+/u', $plain ) ) );
			$questions += substr_count( $plain, '?' );
			$lists += substr_count( $p->post_content, '<li' );
			$headings += count( TACA_SEO::headings( $p->post_content ) );
			foreach ( preg_split( '/\n\s*\n/', wp_strip_all_tags( $p->post_content ) ) as $para ) {
				if ( '' !== trim( $para ) ) { $paras++; $para_words += count( TACA_SEO::words( $para ) ); }
			}
			$lower = mb_strtolower( $plain );
			foreach ( array_keys( $sapaan ) as $word ) {
				$sapaan[ $word ] += preg_match_all( '/\b' . $word . '\b/u', $lower );
			}
		}
		arsort( $sapaan );
		return array(
			'posts' => count( $posts ), 'words' => $words,
			'avg_sentence' => $sentences ? round( $words / $sentences, 1 ) : 0,
			'avg_paragraph' => $paras ? round( $para_words / $paras, 1 ) : 0,
			'sapaan' => array_key_first( $sapaan ), 'sapaan_counts' => $sapaan,
			'questions_per_post' => count( $posts ) ? round( $questions / count( $posts ), 1 ) : 0,
			'list_items' => $lists, 'headings' => $headings,
		);
	}

	public static function ajax_style_analyze() {
		self::guard( 'manage_options' );
		@set_time_limit( 180 ); // phpcs:ignore -- profil AI bisa lambat.
		$ids = isset( $_POST['post_ids'] ) ? array_slice( array_map( 'absint', (array) wp_unslash( $_POST['post_ids'] ) ), 0, 5 ) : array();
		if ( count( $ids ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Pilih minimal 2 artikel contoh gaya.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$posts = array();
		foreach ( $ids as $id ) {
			$p = get_post( $id );
			if ( $p && 'publish' === $p->post_status ) { $posts[] = $p; }
		}
		if ( count( $posts ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Artikel contoh tidak ditemukan / belum terbit.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$metrics = self::style_metrics( $posts );
		$source = 'local';
		$profile = '';
		$samples = array();
		foreach ( $posts as $p ) {
			$samples[] = "TITLE: {$p->post_title}\n" . mb_substr( TACA_SEO::plain( $p->post_content ), 0, 1800 );
		}
		$ai = self::ai(
			'You analyze an author writing style so future articles sound like the same person. Reply with the style profile only, in Bahasa Indonesia, max 180 words.',
			"Metrics: avg sentence {$metrics['avg_sentence']} words, avg paragraph {$metrics['avg_paragraph']} words, dominant pronoun/sapaan: {$metrics['sapaan']}, questions per post {$metrics['questions_per_post']}, list items {$metrics['list_items']}, headings {$metrics['headings']}.\n\nSamples:\n"
			. implode( "\n---\n", $samples )
			. "\n\nWrite a compact style DNA profile: tone, sapaan, sentence rhythm, paragraph length, structure habits, opening/closing habits, words to prefer/avoid. Concrete instructions a writer can follow.",
			700
		);
		if ( ! is_wp_error( $ai ) && mb_strlen( trim( $ai ) ) >= 80 ) {
			$source = 'ai';
			$profile = sanitize_textarea_field( $ai );
		} else {
			$profile = sprintf(
				/* translators: 1: sentence, 2: paragraph, 3: sapaan, 4: questions. */
				__( 'Profil lokal (tanpa AI): kalimat rata-rata %1$s kata, paragraf rata-rata %2$s kata, sapaan dominan “%3$s”, sekitar %4$s pertanyaan per artikel. Tulis dengan ritme serupa, paragraf pendek, dan struktur subjudul yang sama seperti artikel contoh.', 'tirtasadewa-ai-content-assistant' ),
				$metrics['avg_sentence'], $metrics['avg_paragraph'], $metrics['sapaan'], $metrics['questions_per_post']
			);
		}
		update_option( 'taca_style_dna', array(
			'enabled' => 1, 'profile' => $profile, 'metrics' => $metrics,
			'posts' => wp_list_pluck( $posts, 'ID' ), 'source' => $source, 'updated' => time(),
		), false );
		wp_send_json_success( array(
			'source' => $source, 'profile' => $profile, 'metrics' => $metrics,
			'message' => __( 'DNA gaya tersimpan dan aktif dipakai Buat Artikel SEO.', 'tirtasadewa-ai-content-assistant' ),
		) );
	}

	public static function ajax_style_toggle() {
		self::guard( 'manage_options' );
		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'delete' === $action ) {
			delete_option( 'taca_style_dna' );
			wp_send_json_success( array( 'message' => __( 'Profil DNA gaya dihapus.', 'tirtasadewa-ai-content-assistant' ) ) );
		}
		$dna = get_option( 'taca_style_dna', array() );
		if ( empty( $dna['profile'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Belum ada profil gaya tersimpan.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$dna['enabled'] = empty( $dna['enabled'] ) ? 1 : 0;
		update_option( 'taca_style_dna', $dna, false );
		wp_send_json_success( array(
			'enabled' => (bool) $dna['enabled'],
			'message' => $dna['enabled'] ? __( 'DNA gaya diaktifkan.', 'tirtasadewa-ai-content-assistant' ) : __( 'DNA gaya dimatikan.', 'tirtasadewa-ai-content-assistant' ),
		) );
	}
}
