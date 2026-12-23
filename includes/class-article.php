<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Buat Artikel SEO utuh: dari kata kunci/topik, AI endpoint pengguna
 * menulis artikel lengkap 1.200–2.500 kata secara BERTAHAP (outline →
 * pembuka → tiap bagian H2/H3 → FAQ → penutup → rakit & simpan), satu
 * panggilan AI per request AJAX agar tidak timeout dan progres terlihat.
 * Hasil: judul, meta, slug, excerpt, alt/caption gambar, internal link
 * ke artikel nyata di situs, FAQ schema, skor SEO, lalu simpan draft
 * atau jadwal lewat gerbang SEO yang sama dengan fitur jadwal.
 * Tanpa AI terkonfigurasi fitur ini menolak jujur — tidak ada artikel
 * statis karangan.
 */
class TACA_Article {

	const SLUG = 'tirtasadewa-ai-content-assistant-article';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 10 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_taca_article_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_taca_article_step', array( __CLASS__, 'ajax_step' ) );
	}

	public static function menu() {
		add_submenu_page(
			TACA_Audit::SLUG,
			__( 'Buat Artikel SEO', 'tirtasadewa-ai-content-assistant' ),
			__( 'Buat Artikel SEO', 'tirtasadewa-ai-content-assistant' ),
			'edit_posts',
			self::SLUG,
			array( __CLASS__, 'page' )
		);
	}

	public static function assets( $hook ) {
		if ( 'ai-content_page_' . self::SLUG !== $hook && false === strpos( (string) $hook, self::SLUG ) ) { return; }
		$css = TACA_DIR . 'assets/editor.css';
		wp_enqueue_style( 'taca-editor', TACA_URL . 'assets/editor.css', array(), TACA_VERSION . '.' . ( file_exists( $css ) ? filemtime( $css ) : '0' ) );
		$js = TACA_DIR . 'assets/article.js';
		wp_enqueue_script( 'taca-article', TACA_URL . 'assets/article.js', array( 'jquery' ), TACA_VERSION . '.' . ( file_exists( $js ) ? filemtime( $js ) : '0' ), true );
		wp_localize_script( 'taca-article', 'TACA_ARTICLE', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'taca_article' ),
		) );
	}

	public static function page() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'Permission denied.', 'tirtasadewa-ai-content-assistant' ) ); }
		$ai = TACA_AI_Client::configured();
		$cats = get_categories( array( 'hide_empty' => false ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- saran klaster, hanya mengisi kolom.
		$prefill_kw = isset( $_GET['kw'] ) ? sanitize_text_field( wp_unslash( $_GET['kw'] ) ) : '';
		$dna_active = '' !== TACA_Intelligence::style_instruction();
		?>
		<div class="wrap taca-wrap taca-settings">
			<div class="taca-hero">
				<h1><?php esc_html_e( 'Buat Artikel SEO Utuh', 'tirtasadewa-ai-content-assistant' ); ?></h1>
				<p><?php esc_html_e( 'Tulis kata kunci atau topik, AI menulis artikel lengkap 1.200–2.500 kata: outline H2/H3, isi, FAQ, internal link, judul, meta, slug, dan alt gambar — bertahap dengan progres terlihat, lalu simpan draft atau jadwal berstandar SEO.', 'tirtasadewa-ai-content-assistant' ); ?></p>
				<span class="taca-mode <?php echo $ai ? 'taca-mode--ai' : 'taca-mode--local'; ?>"><?php echo $ai ? esc_html__( 'Full AI — endpoint Anda aktif', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'AI belum diatur — isi endpoint + API key di Pengaturan dulu', 'tirtasadewa-ai-content-assistant' ); ?></span>
				<?php if ( $dna_active ) : ?><span class="taca-mode taca-mode--ai"><?php esc_html_e( 'DNA Gaya Penulis aktif', 'tirtasadewa-ai-content-assistant' ); ?></span><?php endif; ?>
			</div>
			<div class="taca-panel taca-gen">
				<form id="taca-gen-form">
					<p>
						<label for="taca-gen-kw"><strong><?php esc_html_e( 'Kata kunci / topik artikel', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
						<input type="text" id="taca-gen-kw" maxlength="120" required value="<?php echo esc_attr( $prefill_kw ); ?>" placeholder="<?php esc_attr_e( 'mis. cara merawat tanaman hias di dalam rumah', 'tirtasadewa-ai-content-assistant' ); ?>">
					</p>
					<div class="taca-gen-grid">
						<p>
							<label for="taca-gen-len"><strong><?php esc_html_e( 'Panjang artikel', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<select id="taca-gen-len">
								<option value="1200"><?php esc_html_e( '±1.200 kata (ringkas)', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="1500" selected><?php esc_html_e( '±1.500 kata (standar)', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="1800"><?php esc_html_e( '±1.800 kata (mendalam)', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="2500"><?php esc_html_e( '±2.500 kata (pillar)', 'tirtasadewa-ai-content-assistant' ); ?></option>
							</select>
						</p>
						<p>
							<label for="taca-gen-lang"><strong><?php esc_html_e( 'Bahasa', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<select id="taca-gen-lang">
								<option value="id" selected>Bahasa Indonesia</option>
								<option value="en">English</option>
							</select>
						</p>
						<p>
							<label for="taca-gen-tone"><strong><?php esc_html_e( 'Nada tulisan', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<select id="taca-gen-tone">
								<option value="informatif" selected><?php esc_html_e( 'Informatif & jelas', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="santai"><?php esc_html_e( 'Santai & ramah', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="profesional"><?php esc_html_e( 'Profesional', 'tirtasadewa-ai-content-assistant' ); ?></option>
							</select>
						</p>
						<p>
							<label for="taca-gen-cat"><strong><?php esc_html_e( 'Kategori', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<select id="taca-gen-cat">
								<option value="0"><?php esc_html_e( '— tanpa kategori —', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<?php foreach ( $cats as $cat ) : ?>
									<option value="<?php echo esc_attr( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p>
							<label for="taca-gen-save"><strong><?php esc_html_e( 'Sesudah jadi', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<select id="taca-gen-save">
								<option value="draft" selected><?php esc_html_e( 'Simpan sebagai draft', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="schedule"><?php esc_html_e( 'Jadwalkan terbit (gerbang SEO)', 'tirtasadewa-ai-content-assistant' ); ?></option>
							</select>
						</p>
						<p id="taca-gen-when-wrap" hidden>
							<label for="taca-gen-when"><strong><?php esc_html_e( 'Waktu terbit', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<input type="datetime-local" id="taca-gen-when">
						</p>
						<p>
							<label for="taca-gen-img"><strong><?php esc_html_e( 'Gambar utama', 'tirtasadewa-ai-content-assistant' ); ?></strong></label>
							<select id="taca-gen-img">
								<option value="auto" selected><?php esc_html_e( 'Otomatis dari media library + alt AI', 'tirtasadewa-ai-content-assistant' ); ?></option>
								<option value="none"><?php esc_html_e( 'Tanpa gambar (alt disiapkan)', 'tirtasadewa-ai-content-assistant' ); ?></option>
							</select>
						</p>
					</div>
					<p class="taca-note"><?php esc_html_e( 'Proses bertahap ±8–12 panggilan AI ke endpoint Anda sendiri. Jangan tutup halaman ini sampai selesai. Jadwal hanya berjalan bila artikel lolos gerbang SEO (termasuk gambar utama ber-alt dan internal link); bila belum lolos, artikel tetap draft beserta daftar perbaikannya.', 'tirtasadewa-ai-content-assistant' ); ?></p>
					<p>
						<button type="submit" class="button button-primary" id="taca-gen-btn" <?php disabled( ! $ai ); ?>>
							<?php esc_html_e( 'Buat Artikel Sekarang', 'tirtasadewa-ai-content-assistant' ); ?>
						</button>
					</p>
				</form>
				<div id="taca-gen-progress" hidden>
					<div class="taca-gen-bar"><span id="taca-gen-bar-fill"></span></div>
					<p id="taca-gen-status" class="taca-note" role="status"></p>
					<ol id="taca-gen-log"></ol>
				</div>
				<div id="taca-gen-result"></div>
			</div>
		</div>
		<?php
	}

	/* ---------- AJAX: mulai ---------- */

	private static function guard() {
		check_ajax_referer( 'taca_article', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tirtasadewa-ai-content-assistant' ) ), 403 );
		}
		if ( ! TACA_AI_Client::configured() ) {
			wp_send_json_error( array( 'message' => __( 'AI belum diatur. Isi endpoint + API key Anda di menu Pengaturan, lalu coba lagi.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
	}

	private static function job_key( $job ) {
		return 'taca_art_' . get_current_user_id() . '_' . $job;
	}

	public static function ajax_start() {
		self::guard();
		$kw = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		if ( mb_strlen( $kw ) < 3 ) {
			wp_send_json_error( array( 'message' => __( 'Isi kata kunci/topik minimal 3 karakter.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$len = isset( $_POST['length'] ) ? absint( $_POST['length'] ) : 1500;
		if ( ! in_array( $len, array( 1200, 1500, 1800, 2500 ), true ) ) { $len = 1500; }
		$lang = isset( $_POST['lang'] ) && 'en' === sanitize_key( wp_unslash( $_POST['lang'] ) ) ? 'en' : 'id';
		$tone = isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : 'informatif';
		if ( ! in_array( $tone, array( 'informatif', 'santai', 'profesional' ), true ) ) { $tone = 'informatif'; }
		$save = isset( $_POST['save'] ) && 'schedule' === sanitize_key( wp_unslash( $_POST['save'] ) ) ? 'schedule' : 'draft';
		$when = isset( $_POST['when'] ) ? sanitize_text_field( wp_unslash( $_POST['when'] ) ) : '';
		if ( 'schedule' === $save ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $when, wp_timezone() );
			if ( ! $dt || $dt->getTimestamp() <= time() + 60 ) {
				wp_send_json_error( array( 'message' => __( 'Pilih waktu terbit di masa depan (minimal 1 menit dari sekarang).', 'tirtasadewa-ai-content-assistant' ) ), 400 );
			}
		}
		$job = wp_generate_password( 16, false, false );
		$state = array(
			'keyword' => $kw, 'length' => $len, 'lang' => $lang, 'tone' => $tone,
			'cat' => isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0,
			'save' => $save, 'when' => $when,
			'img' => isset( $_POST['img'] ) && 'none' === sanitize_key( wp_unslash( $_POST['img'] ) ) ? 'none' : 'auto',
			'stage' => 'outline', 'outline' => null, 'parts' => array(), 'section' => 0,
			'links' => self::link_candidates( $kw ), 'expanded' => false,
		);
		set_transient( self::job_key( $job ), $state, HOUR_IN_SECONDS );
		wp_send_json_success( array(
			'job' => $job,
			'message' => __( 'Mulai: menyusun outline, judul, meta, dan slug…', 'tirtasadewa-ai-content-assistant' ),
		) );
	}

	/** Artikel terbit nyata untuk internal link (relevan dulu, lalu terbaru). */
	private static function link_candidates( $kw ) {
		$found = get_posts( array(
			'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 6,
			's' => $kw, 'orderby' => 'relevance',
		) );
		if ( count( $found ) < 4 ) {
			$recent = get_posts( array(
				'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 8,
				'post__not_in' => wp_list_pluck( $found, 'ID' ),
			) );
			$found = array_merge( $found, $recent );
		}
		$out = array();
		foreach ( array_slice( $found, 0, 8 ) as $p ) {
			$out[] = array( 'title' => get_the_title( $p ), 'url' => get_permalink( $p ) );
		}
		return $out;
	}

	/* ---------- AJAX: satu tahap per request ---------- */

	public static function ajax_step() {
		self::guard();
		$job = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
		$state = $job ? get_transient( self::job_key( $job ) ) : false;
		if ( ! is_array( $state ) ) {
			wp_send_json_error( array( 'message' => __( 'Sesi pembuatan tidak ditemukan/kedaluwarsa. Mulai lagi.', 'tirtasadewa-ai-content-assistant' ) ), 404 );
		}
		@set_time_limit( 180 ); // phpcs:ignore -- tahap AI bisa >30 detik di endpoint lambat.

		switch ( $state['stage'] ) {
			case 'outline':
				$r = self::stage_outline( $state );
				break;
			case 'intro':
				$r = self::stage_intro( $state );
				break;
			case 'section':
				$r = self::stage_section( $state );
				break;
			case 'faq':
				$r = self::stage_faq( $state );
				break;
			case 'conclusion':
				$r = self::stage_conclusion( $state );
				break;
			case 'expand':
				$r = self::stage_expand( $state );
				break;
			case 'finish':
				$r = self::stage_finish( $state );
				break;
			default:
				$r = new WP_Error( 'taca_art_stage', __( 'Tahap tidak dikenal.', 'tirtasadewa-ai-content-assistant' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message(), 'retry' => true ), 502 );
		}
		if ( 'done' === $state['stage'] ) {
			delete_transient( self::job_key( $job ) );
		} else {
			set_transient( self::job_key( $job ), $state, HOUR_IN_SECONDS );
		}
		wp_send_json_success( $r );
	}

	private static function lang_name( $state ) {
		return 'en' === $state['lang'] ? 'English' : 'Bahasa Indonesia';
	}

	private static function system( $state ) {
		return 'You are an expert SEO article writer. Write in ' . self::lang_name( $state )
			. ', tone: ' . $state['tone'] . '. Write naturally for humans first, search engines second. '
			. 'Never invent statistics, prices, dates, quotes, or sources. Short paragraphs, short sentences. '
			. 'Output only what is asked, no explanations, no markdown fences.'
			. TACA_Intelligence::style_instruction();
	}

	private static function ai( $state, $user, $max_tokens = 1100 ) {
		return TACA_AI_Client::complete( self::system( $state ), $user, array(), array(
			'timeout' => 120, 'max_tokens' => $max_tokens, 'temperature' => 0.7,
		) );
	}

	/** Ambil objek JSON pertama dari keluaran AI (toleran ekor teks). */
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

	private static function stage_outline( &$state ) {
		$kw = $state['keyword'];
		$target = (int) $state['length'];
		$nsec = $target >= 2500 ? 8 : ( $target >= 1800 ? 7 : 6 );
		$per = (int) round( ( $target - 450 ) / $nsec * 1.35 ); // AI cenderung menulis lebih pendek dari permintaan; sisa untuk pembuka+FAQ+penutup.
		$prompt = "Plan a complete SEO article about the focus keyword/topic: \"{$kw}\".\n"
			. "Target total length: about {$target} words.\n"
			. "Reply with ONE JSON object only, exactly this shape:\n"
			. '{"title":"SEO title max 50 chars, keyword near start","meta":"meta description 140-150 chars with keyword","slug":"short-slug-with-keyword","excerpt":"about 30 words","alt":"featured image alt max 125 chars with keyword once","caption":"short image caption","filename":"image-file-name.jpg","sections":[{"h2":"section heading","h3":["sub heading","sub heading"],"brief":"what this section must cover, 1 sentence"}]}' . "\n"
			. "Rules: exactly {$nsec} sections; each h2 distinct and useful; 1-2 h3 per section; one h2 contains the keyword or a close variation; slug max 6 words lowercase hyphens; no clickbait; no invented data.";
		$ai = self::ai( $state, $prompt, 1100 );
		if ( is_wp_error( $ai ) ) { return $ai; }
		$data = self::extract_json( $ai );
		if ( ! $data || empty( $data['sections'] ) || ! is_array( $data['sections'] ) ) {
			return new WP_Error( 'taca_art_outline', __( 'AI mengembalikan outline tidak valid. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$title = sanitize_text_field( $data['title'] ?? ucwords( $kw ) );
		if ( mb_strlen( $title ) > 60 ) { $title = rtrim( mb_substr( $title, 0, 57 ) ) . '…'; }
		$meta = sanitize_text_field( $data['meta'] ?? '' );
		if ( mb_strlen( $meta ) > 155 ) { $meta = rtrim( mb_substr( $meta, 0, 152 ) ) . '…'; }
		if ( mb_strlen( $meta ) < 110 || substr_count( mb_strtolower( $meta ), mb_strtolower( $kw ) ) >= 2 ) {
			// Meta AI yang mengulang frasa kata kunci diganti meta lokal rapi.
			$meta = TACA_SEO::meta( $title, $kw . '. ' . $title . '. ' . $meta, $kw );
		}
		$slug = sanitize_title( $data['slug'] ?? $kw );
		if ( '' === $slug ) { $slug = TACA_SEO::slug( $title, $kw ); }
		$sections = array();
		foreach ( array_slice( $data['sections'], 0, 9 ) as $s ) {
			if ( ! is_array( $s ) || empty( $s['h2'] ) ) { continue; }
			$h3 = array();
			foreach ( (array) ( $s['h3'] ?? array() ) as $h ) {
				$h = sanitize_text_field( $h );
				if ( '' !== $h ) { $h3[] = $h; }
			}
			$sections[] = array(
				'h2' => sanitize_text_field( $s['h2'] ),
				'h3' => array_slice( $h3, 0, 3 ),
				'brief' => sanitize_text_field( $s['brief'] ?? '' ),
				'words' => $per,
			);
		}
		if ( count( $sections ) < 4 ) {
			return new WP_Error( 'taca_art_outline', __( 'Outline AI terlalu sedikit. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['outline'] = array(
			'title' => $title, 'meta' => $meta, 'slug' => mb_substr( $slug, 0, 60 ),
			'excerpt' => sanitize_text_field( $data['excerpt'] ?? '' ),
			'alt' => mb_substr( sanitize_text_field( $data['alt'] ?? $title ), 0, 125 ),
			'caption' => sanitize_text_field( $data['caption'] ?? '' ),
			'filename' => sanitize_file_name( $data['filename'] ?? ( $slug . '.jpg' ) ),
			'sections' => $sections,
		);
		$state['stage'] = 'intro';
		$total = 2 + count( $sections ) + 3; // outline+intro+bagian+faq+penutup+simpan.
		$state['total_steps'] = $total;
		$state['done_steps'] = 1;
		return array(
			'stage' => 'intro', 'done' => 1, 'total' => $total,
			'log' => sprintf( /* translators: 1: title, 2: section count. */ __( 'Outline jadi: “%1$s” — %2$d bagian H2.', 'tirtasadewa-ai-content-assistant' ), $title, count( $sections ) ),
			'message' => __( 'Menulis pembuka…', 'tirtasadewa-ai-content-assistant' ),
		);
	}

	private static function clean_html( $html ) {
		$html = preg_replace( '/^```(?:html)?\s*|\s*```$/m', '', (string) $html );
		$html = preg_replace( '/<h1[^>]*>.*?<\/h1>/is', '', $html );
		$html = wp_kses_post( $html );
		// Buang tautan ke luar situs yang dikarang AI: hanya internal yang dipertahankan.
		$home = home_url();
		$html = preg_replace_callback( '/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', static function ( $m ) use ( $home ) {
			$url = html_entity_decode( $m[2], ENT_QUOTES );
			if ( 0 === strpos( $url, $home ) || ( isset( $url[0] ) && '/' === $url[0] && '/' !== ( $url[1] ?? '' ) ) ) {
				return '<a href="' . esc_url( $url ) . '">' . $m[3] . '</a>';
			}
			return $m[3];
		}, $html );
		return trim( $html );
	}

	private static function words( $html ) {
		return count( TACA_SEO::words( $html ) );
	}

	private static function progress( $state, $log, $message ) {
		return array(
			'stage' => $state['stage'],
			'done' => (int) ( $state['done_steps'] ?? 0 ),
			'total' => (int) ( $state['total_steps'] ?? 0 ),
			'log' => $log, 'message' => $message,
		);
	}

	private static function stage_intro( &$state ) {
		$o = $state['outline'];
		$heads = implode( '; ', wp_list_pluck( $o['sections'], 'h2' ) );
		$prompt = "Write the introduction of an SEO article titled \"{$o['title']}\" about \"{$state['keyword']}\".\n"
			. "Sections that follow: {$heads}.\n"
			. "Rules: 130-180 words; the FIRST sentence must contain the exact focus keyword phrase \"" . $state['keyword'] . "\" naturally; hook with the reader's problem; "
			. "promise what the article covers; output HTML paragraphs only (<p>...</p>), no heading, no links, no lists.";
		$ai = self::ai( $state, $prompt, 500 );
		if ( is_wp_error( $ai ) ) { return $ai; }
		$html = self::clean_html( $ai );
		if ( self::words( $html ) < 60 ) {
			return new WP_Error( 'taca_art_intro', __( 'Pembuka AI terlalu pendek. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['parts']['intro'] = $html;
		$state['stage'] = 'section';
		$state['done_steps']++;
		return self::progress( $state,
			sprintf( /* translators: %d: words. */ __( 'Pembuka jadi (%d kata).', 'tirtasadewa-ai-content-assistant' ), self::words( $html ) ),
			sprintf( /* translators: 1: current, 2: total sections. */ __( 'Menulis bagian 1 dari %2$d…', 'tirtasadewa-ai-content-assistant' ), 1, count( $o['sections'] ) ) );
	}

	private static function stage_section( &$state ) {
		$o = $state['outline'];
		$i = (int) $state['section'];
		$sec = $o['sections'][ $i ] ?? null;
		if ( ! $sec ) { $state['stage'] = 'faq'; return self::stage_faq( $state ); }
		$links_txt = '';
		if ( ! empty( $state['links'] ) ) {
			$lines = array();
			foreach ( $state['links'] as $l ) { $lines[] = '- "' . $l['title'] . '" => ' . $l['url']; }
			$links_txt = "\nInternal link candidates (real articles on this site). If one fits naturally in THIS section, link it once with descriptive anchor text using the EXACT url. Never invent other URLs:\n" . implode( "\n", $lines );
		}
		$h3 = $sec['h3'] ? implode( '", "', $sec['h3'] ) : '';
		$prompt = "Write ONE section of an SEO article titled \"{$o['title']}\" about \"{$state['keyword']}\".\n"
			. "Section H2: \"{$sec['h2']}\"" . ( $h3 ? "\nSub-headings H3 to use: \"{$h3}\"" : '' )
			. "\nMust cover: {$sec['brief']}\n"
			. "Rules: about {$sec['words']} words; start with <h2>{$sec['h2']}</h2>; use the H3s as <h3>; "
			. "short paragraphs; one short list (<ul><li>) if it helps; concrete practical detail, examples; "
			. "mention the focus keyword or a natural variation at most twice; no conclusion of the whole article; "
			. "HTML only (h2,h3,p,ul,ol,li,strong,em,a)." . $links_txt;
		$ai = self::ai( $state, $prompt, 1100 );
		if ( is_wp_error( $ai ) ) { return $ai; }
		$html = self::clean_html( $ai );
		if ( false === stripos( $html, '<h2' ) ) {
			$html = '<h2>' . esc_html( $sec['h2'] ) . '</h2>' . "\n" . $html;
		}
		if ( self::words( $html ) < 80 ) {
			return new WP_Error( 'taca_art_section', __( 'Bagian AI terlalu pendek. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['parts'][ 'section_' . $i ] = $html;
		$state['section'] = $i + 1;
		$state['done_steps']++;
		$next = $i + 2;
		if ( $state['section'] >= count( $o['sections'] ) ) {
			$state['stage'] = 'faq';
			$msg = __( 'Menulis FAQ…', 'tirtasadewa-ai-content-assistant' );
		} else {
			$msg = sprintf( /* translators: 1: current, 2: total. */ __( 'Menulis bagian %1$d dari %2$d…', 'tirtasadewa-ai-content-assistant' ), $next, count( $o['sections'] ) );
		}
		return self::progress( $state,
			sprintf( /* translators: 1: heading, 2: words. */ __( 'Bagian “%1$s” jadi (%2$d kata).', 'tirtasadewa-ai-content-assistant' ), $sec['h2'], self::words( $html ) ),
			$msg );
	}

	private static function stage_faq( &$state ) {
		$o = $state['outline'];
		$heads = implode( '; ', wp_list_pluck( $o['sections'], 'h2' ) );
		$faq_h2 = 'en' === $state['lang'] ? 'Frequently Asked Questions' : 'Pertanyaan yang Sering Diajukan';
		$prompt = "Write an FAQ block for an SEO article titled \"{$o['title']}\" about \"{$state['keyword']}\" (sections: {$heads}).\n"
			. "Rules: start with <h2>{$faq_h2}</h2>; exactly 5 questions people really ask, each as <h3>Question?</h3> followed by <p>answer 40-60 words</p>; "
			. "answers consistent with the article, no invented data, no links. HTML only.";
		$ai = self::ai( $state, $prompt, 900 );
		if ( is_wp_error( $ai ) ) { return $ai; }
		$html = self::clean_html( $ai );
		if ( false === stripos( $html, '<h2' ) ) { $html = '<h2>' . esc_html( $faq_h2 ) . '</h2>' . "\n" . $html; }
		if ( count( TACA_Pro::faq_items( $html ) ) < 3 ) {
			return new WP_Error( 'taca_art_faq', __( 'FAQ AI tidak terbaca sebagai tanya-jawab. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['parts']['faq'] = $html;
		$state['stage'] = 'conclusion';
		$state['done_steps']++;
		return self::progress( $state,
			sprintf( /* translators: %d: FAQ count. */ __( 'FAQ jadi (%d tanya-jawab).', 'tirtasadewa-ai-content-assistant' ), count( TACA_Pro::faq_items( $html ) ) ),
			__( 'Menulis penutup…', 'tirtasadewa-ai-content-assistant' ) );
	}

	private static function stage_conclusion( &$state ) {
		$o = $state['outline'];
		$h2 = 'en' === $state['lang'] ? 'Conclusion' : 'Kesimpulan';
		$prompt = "Write the conclusion of an SEO article titled \"{$o['title']}\" about \"{$state['keyword']}\".\n"
			. "Rules: start with <h2>{$h2}</h2>; 110-150 words; recap the key points; end with a helpful next step for the reader; "
			. "focus keyword once naturally; no links. HTML only.";
		$ai = self::ai( $state, $prompt, 500 );
		if ( is_wp_error( $ai ) ) { return $ai; }
		$html = self::clean_html( $ai );
		if ( false === stripos( $html, '<h2' ) ) { $html = '<h2>' . esc_html( $h2 ) . '</h2>' . "\n" . $html; }
		if ( self::words( $html ) < 50 ) {
			return new WP_Error( 'taca_art_conc', __( 'Penutup AI terlalu pendek. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['parts']['conclusion'] = $html;
		$state['done_steps']++;
		$words = self::total_words( $state );
		if ( $words < (int) $state['length'] * 0.92 && empty( $state['expanded'] ) ) {
			$state['stage'] = 'expand';
			$state['total_steps']++;
			return self::progress( $state,
				sprintf( /* translators: 1: words, 2: target. */ __( 'Penutup jadi. Total sementara %1$d kata dari target ±%2$d — menambah satu bagian pendalaman…', 'tirtasadewa-ai-content-assistant' ), $words, (int) $state['length'] ),
				__( 'Menambah bagian pendalaman…', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['stage'] = 'finish';
		return self::progress( $state,
			sprintf( /* translators: %d: words. */ __( 'Penutup jadi. Total %d kata — merakit & menyimpan…', 'tirtasadewa-ai-content-assistant' ), $words ),
			__( 'Merakit artikel, internal link, skor SEO, dan menyimpan…', 'tirtasadewa-ai-content-assistant' ) );
	}

	private static function total_words( $state ) {
		$all = implode( "\n", (array) $state['parts'] );
		return self::words( $all );
	}

	private static function stage_expand( &$state ) {
		$o = $state['outline'];
		$deficit = (int) round( max( 180, (int) $state['length'] - self::total_words( $state ) ) * 1.3 );
		$heads = implode( '; ', wp_list_pluck( $o['sections'], 'h2' ) );
		$prompt = "Write ONE extra in-depth section for an SEO article titled \"{$o['title']}\" about \"{$state['keyword']}\" (existing sections: {$heads}).\n"
			. "Pick a valuable angle not covered yet (common mistakes, practical tips, or step-by-step). "
			. "Rules: about {$deficit} words; start with a new <h2> heading; short paragraphs; a short list if helpful; "
			. "no links; HTML only (h2,h3,p,ul,ol,li,strong,em).";
		$ai = self::ai( $state, $prompt, 1100 );
		if ( is_wp_error( $ai ) ) { return $ai; }
		$html = self::clean_html( $ai );
		if ( self::words( $html ) < 80 ) {
			return new WP_Error( 'taca_art_expand', __( 'Bagian pendalaman AI terlalu pendek. Klik coba lagi tahap ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$state['parts']['expand'] = $html;
		$state['expanded'] = true;
		$state['stage'] = 'finish';
		$state['done_steps']++;
		return self::progress( $state,
			sprintf( /* translators: %d: words. */ __( 'Bagian pendalaman jadi. Total %d kata — merakit & menyimpan…', 'tirtasadewa-ai-content-assistant' ), self::total_words( $state ) ),
			__( 'Merakit artikel, internal link, skor SEO, dan menyimpan…', 'tirtasadewa-ai-content-assistant' ) );
	}

	private static function stage_finish( &$state ) {
		$o = $state['outline'];
		$parts = array();
		$parts[] = $state['parts']['intro'] ?? '';
		foreach ( $o['sections'] as $i => $sec ) {
			if ( ! empty( $state['parts'][ 'section_' . $i ] ) ) { $parts[] = $state['parts'][ 'section_' . $i ]; }
		}
		if ( ! empty( $state['parts']['expand'] ) ) { $parts[] = $state['parts']['expand']; }
		$parts[] = $state['parts']['faq'] ?? '';
		$parts[] = $state['parts']['conclusion'] ?? '';
		$content = implode( "\n\n", array_filter( $parts ) );

		// Internal link wajib ada: bila AI tidak menyisipkan, tambahkan
		// "Baca juga" ke artikel terkait nyata (atau arsip kategori).
		$internal = preg_match_all( '/<a\s[^>]*href=["\']' . preg_quote( home_url(), '/' ) . '/i', $content );
		if ( ! $internal ) {
			$target = $state['links'][0] ?? null;
			if ( ! $target && $state['cat'] ) {
				$link = get_category_link( (int) $state['cat'] );
				$cat = get_category( (int) $state['cat'] );
				if ( $link && $cat ) { $target = array( 'title' => $cat->name, 'url' => $link ); }
			}
			if ( $target ) {
				$label = 'en' === $state['lang'] ? 'Read also: ' : 'Baca juga: ';
				$content .= "\n<p>" . esc_html( $label ) . '<a href="' . esc_url( $target['url'] ) . '">' . esc_html( $target['title'] ) . '</a></p>';
				$internal = 1;
			}
		}
		// Daftar isi otomatis di atas isi.
		$content = TACA_SEO::add_heading_ids( $content );
		$toc = TACA_SEO::toc_html( $content );
		if ( '' !== $toc ) { $content = $toc . "\n" . $content; }

		$post_id = wp_insert_post( array(
			'post_type' => 'post',
			'post_status' => 'draft',
			'post_title' => $o['title'],
			'post_name' => $o['slug'],
			'post_content' => $content,
			'post_excerpt' => $o['excerpt'],
			'post_category' => $state['cat'] ? array( (int) $state['cat'] ) : array(),
		), true );
		if ( is_wp_error( $post_id ) ) { return $post_id; }

		update_post_meta( $post_id, '_taca_focus_keyword', $state['keyword'] );
		update_post_meta( $post_id, '_taca_meta_description', $o['meta'] );
		update_post_meta( $post_id, '_taca_faq_schema', '1' );
		update_post_meta( $post_id, '_taca_social_meta', '1' );
		update_post_meta( $post_id, '_taca_image_alt_suggestion', $o['alt'] );
		update_post_meta( $post_id, '_taca_image_caption_suggestion', $o['caption'] );
		update_post_meta( $post_id, '_taca_image_filename_suggestion', $o['filename'] );
		update_post_meta( $post_id, '_taca_generated_article', array(
			'keyword' => $state['keyword'], 'target' => (int) $state['length'],
			'words' => self::words( $content ), 'created' => time(),
		) );

		// Gambar utama otomatis dari media library (bila ada) + alt AI.
		$thumb_note = '';
		if ( 'auto' === $state['img'] ) {
			$imgs = get_posts( array(
				'post_type' => 'attachment', 'post_mime_type' => 'image',
				'post_status' => 'inherit', 'posts_per_page' => 1,
				'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids',
			) );
			if ( $imgs ) {
				set_post_thumbnail( $post_id, (int) $imgs[0] );
				update_post_meta( (int) $imgs[0], '_wp_attachment_image_alt', $o['alt'] );
				if ( '' !== $o['caption'] ) {
					wp_update_post( array( 'ID' => (int) $imgs[0], 'post_excerpt' => $o['caption'] ) );
				}
				$thumb_note = __( 'Gambar utama dipasang dari media library dengan alt AI — ganti bila kurang cocok.', 'tirtasadewa-ai-content-assistant' );
			} else {
				$thumb_note = __( 'Media library kosong — pasang gambar utama manual, alt AI sudah disiapkan di meta artikel.', 'tirtasadewa-ai-content-assistant' );
			}
		} else {
			$thumb_note = __( 'Tanpa gambar utama — alt/caption/nama file AI disiapkan di meta artikel.', 'tirtasadewa-ai-content-assistant' );
		}

		$analysis = TACA_SEO::analyze( $o['title'], $content, $state['keyword'], $post_id );
		$gate = TACA_Schedule::gate( $post_id );
		$status = 'draft';
		$schedule_note = '';
		if ( 'schedule' === $state['save'] ) {
			if ( $gate['ok'] ) {
				$when = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $state['when'], wp_timezone() );
				$upd = wp_update_post( array(
					'ID' => $post_id, 'post_status' => 'future',
					'post_date' => $when->format( 'Y-m-d H:i:s' ),
					'post_date_gmt' => $when->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
					'edit_date' => true,
				), true );
				if ( ! is_wp_error( $upd ) ) {
					$status = 'future';
					update_post_meta( $post_id, '_taca_seo_gate', array( 'ok' => true, 'score' => $gate['score'], 'fixes' => array(), 'checked' => time() ) );
					/* translators: %s: date/time. */
					$schedule_note = sprintf( __( 'Lolos gerbang SEO — terjadwal terbit %s.', 'tirtasadewa-ai-content-assistant' ), $when->format( 'd M Y H:i' ) );
				}
			}
			if ( 'future' !== $status ) {
				$schedule_note = __( 'Belum lolos gerbang SEO, jadi tetap draft. Perbaiki:', 'tirtasadewa-ai-content-assistant' ) . ' ' . implode( ' ', $gate['fixes'] );
				update_post_meta( $post_id, '_taca_schedule_warning', implode( ' ', $gate['fixes'] ) );
			}
		}

		$state['stage'] = 'done';
		$state['done_steps'] = $state['total_steps'];
		return array(
			'stage' => 'done',
			'done' => (int) $state['total_steps'],
			'total' => (int) $state['total_steps'],
			'log' => __( 'Artikel tersimpan.', 'tirtasadewa-ai-content-assistant' ),
			'result' => array(
				'post_id' => $post_id,
				'title' => $o['title'],
				'status' => $status,
				'words' => self::words( $content ),
				'target' => (int) $state['length'],
				'score' => (int) $analysis['score'],
				'checks' => $analysis['checks'],
				'faq' => count( TACA_Pro::faq_items( $content ) ),
				'internal_links' => (int) $internal,
				'meta' => $o['meta'],
				'slug' => get_post_field( 'post_name', $post_id ),
				'alt' => $o['alt'],
				'edit_url' => get_edit_post_link( $post_id, 'raw' ),
				'view_url' => get_preview_post_link( $post_id ),
				'thumb_note' => $thumb_note,
				'schedule_note' => $schedule_note,
				'gate_ok' => (bool) $gate['ok'],
				'gate_fixes' => $gate['fixes'],
			),
		);
	}
}
