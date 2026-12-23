<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Fitur Pro TirtaSadewa AI Content Assistant 2.0.0 — semuanya lokal di situs Anda:
 * FAQ schema dari heading tanya-jawab, saran internal link, skor
 * keterbacaan, meta sosial Open Graph/Twitter, dan schema Article.
 */
class TACA_Pro {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head_output' ), 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'save_post', array( __CLASS__, 'save_toggles' ), 10, 2 );
	}


	/** Robots lewat filter inti (satu meta saja, tidak dobel). */
	public static function robots( $robots ) {
		if ( self::seo_plugin_active() ) { return $robots; }
		$is_archive = class_exists( 'TACA_Template' ) && TACA_Template::is_custom_archive();
		if ( ! is_singular() && ! $is_archive ) { return $robots; }
		if ( is_search() ) { $robots['noindex'] = true; $robots['follow'] = true; }
		else { $robots['index'] = true; $robots['follow'] = true; }
		$robots['max-image-preview'] = 'large';
		$robots['max-snippet'] = '-1';
		$robots['max-video-preview'] = '-1';
		return $robots;
	}

	/** Plugin SEO besar sudah mengurus meta/schema sendiri — jangan dobel. */
	public static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' );
	}

	/* ---------------- Sakelar per post ---------------- */

	public static function faq_enabled( $post_id ) {
		return '1' === (string) get_post_meta( $post_id, '_taca_faq_schema', true );
	}

	public static function article_enabled( $post_id ) {
		$v = (string) get_post_meta( $post_id, '_taca_article_schema', true );
		if ( '' === $v ) { $s = TACA_Settings::get(); return ! empty( $s['article'] ); }
		return '1' === $v;
	}

	public static function social_enabled( $post_id ) {
		$v = (string) get_post_meta( $post_id, '_taca_social_meta', true );
		if ( '' === $v ) { $s = TACA_Settings::get(); return ! empty( $s['social'] ); }
		return '1' === $v;
	}

	public static function save_toggles( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) { return; }
		if ( ! isset( $_POST['taca_schema_nonce'] ) ) { return; }
		$nonce = sanitize_text_field( wp_unslash( $_POST['taca_schema_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'taca_schema_toggles' ) ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		$map = array(
			'taca_faq_schema'     => '_taca_faq_schema',
			'taca_article_schema' => '_taca_article_schema',
			'taca_social_meta'    => '_taca_social_meta',
		);
		foreach ( $map as $field => $meta_key ) {
			update_post_meta( $post_id, $meta_key, isset( $_POST[ $field ] ) ? '1' : '0' );
		}
	}

	/* ---------------- FAQ schema ---------------- */

	private static function is_question( $text ) {
		$t = trim( (string) $text );
		if ( '' === $t ) { return false; }
		if ( '?' === mb_substr( $t, -1 ) ) { return true; }
		$starters = array( 'apa', 'apakah', 'bagaimana', 'kenapa', 'mengapa', 'kapan', 'di mana', 'dimana', 'siapa', 'berapa', 'bisakah', 'dapatkah', 'haruskah', 'what', 'how', 'why', 'when', 'where', 'who', 'which', 'can', 'should', 'does', 'do', 'is', 'are' );
		$lower = mb_strtolower( $t );
		foreach ( $starters as $s ) {
			if ( 0 === mb_strpos( $lower, $s . ' ' ) ) { return true; }
		}
		return false;
	}

	/**
	 * Pasangan tanya-jawab dari heading H2/H3 berbentuk pertanyaan;
	 * jawabannya paragraf sesudah heading sampai heading berikutnya.
	 */
	public static function faq_items( $content ) {
		$content = (string) $content;
		if ( ! preg_match_all( '/<h([23])[^>]*>(.*?)<\/h\1>/is', $content, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$items = array();
		$count = count( $m[0] );
		for ( $i = 0; $i < $count && count( $items ) < 10; $i++ ) {
			$question = TACA_SEO::plain( $m[2][ $i ][0] );
			if ( ! self::is_question( $question ) ) { continue; }
			$start = $m[0][ $i ][1] + strlen( $m[0][ $i ][0] );
			$end   = ( $i + 1 < $count ) ? $m[0][ $i + 1 ][1] : strlen( $content );
			$answer_html = substr( $content, $start, max( 0, $end - $start ) );
			// Buang blok daftar isi / shortcode, ambil teks bersih saja.
			$answer = TACA_SEO::plain( strip_shortcodes( $answer_html ) );
			if ( mb_strlen( $answer ) < 20 ) { continue; }
			if ( mb_strlen( $answer ) > 600 ) {
				$cut = mb_substr( $answer, 0, 597 );
				$sp  = mb_strrpos( $cut, ' ' );
				if ( false !== $sp && $sp > 300 ) { $cut = mb_substr( $cut, 0, $sp ); }
				$answer = rtrim( $cut, ' .,;:' ) . '…';
			}
			if ( '?' !== mb_substr( $question, -1 ) ) { $question .= '?'; }
			$items[] = array( 'question' => $question, 'answer' => $answer );
		}
		return $items;
	}

	public static function faq_schema( $content ) {
		$items = self::faq_items( $content );
		if ( ! $items ) { return null; }
		$entities = array();
		foreach ( $items as $it ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $it['question'],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $it['answer'] ),
			);
		}
		return array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		);
	}

	/* ---------------- Saran internal link ---------------- */

	/**
	 * Post terkait berdasarkan kata kunci fokus, judul, isi, kategori
	 * dan tag bersama. Post yang sudah ditautkan di isi dilewati.
	 */
	public static function internal_links( $post_id, $title, $content, $keyword ) {
		$kw    = TACA_SEO::focus_keyword( $keyword, $title, $content );
		$types = array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) );
		$base  = array(
			'post_type'           => $types ? $types : array( 'post' ),
			'post_status'         => 'publish',
			'posts_per_page'      => 60,
			'post__not_in'        => $post_id ? array( $post_id ) : array(),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		$candidates = array();
		if ( '' !== $kw ) {
			$q = new WP_Query( array_merge( $base, array( 's' => $kw ) ) );
			$candidates = $q->posts;
		}
		if ( count( $candidates ) < 5 ) {
			$q = new WP_Query( array_merge( $base, array( 'orderby' => 'date', 'order' => 'DESC' ) ) );
			$seen = array();
			foreach ( $candidates as $p ) { $seen[ $p->ID ] = true; }
			foreach ( $q->posts as $p ) {
				if ( ! isset( $seen[ $p->ID ] ) ) { $candidates[] = $p; }
			}
		}
		if ( ! $candidates ) { return array(); }

		$terms = array();
		foreach ( TACA_SEO::words( $kw . ' ' . $title ) as $w ) {
			$w = mb_strtolower( trim( $w, ".,;:!?()[]{}\"'“”" ) );
			if ( mb_strlen( $w ) >= 4 ) { $terms[ $w ] = true; }
		}
		$terms = array_keys( $terms );

		$my_cats = $post_id ? wp_get_post_categories( $post_id ) : array();
		$my_tags = $post_id ? wp_get_post_tags( $post_id, array( 'fields' => 'ids' ) ) : array();
		$content_html = (string) $content;

		$out = array();
		foreach ( $candidates as $p ) {
			$url = get_permalink( $p );
			if ( $url && false !== strpos( $content_html, $url ) ) { continue; }
			$score   = 0;
			$reasons = array();
			$p_title = TACA_SEO::plain( $p->post_title );
			if ( '' !== $kw && false !== mb_stripos( $p_title, $kw ) ) {
				$score += 40;
				/* translators: %s: focus keyword. */
				$reasons[] = sprintf( __( 'judul memuat “%s”', 'tirtasadewa-ai-content-assistant' ), $kw );
			}
			$term_hits = 0;
			foreach ( $terms as $t ) {
				if ( false !== mb_stripos( $p_title, $t ) ) { $term_hits++; }
			}
			if ( $term_hits ) {
				$score += min( 30, $term_hits * 10 );
				/* translators: %d: matching word count. */
				$reasons[] = sprintf( __( '%d kata judul cocok', 'tirtasadewa-ai-content-assistant' ), $term_hits );
			}
			if ( '' !== $kw ) {
				$occ = mb_substr_count( mb_strtolower( TACA_SEO::plain( $p->post_content ) ), $kw );
				if ( $occ > 0 ) {
					$score += min( 20, $occ * 4 );
					/* translators: %d: keyword occurrences. */
					$reasons[] = sprintf( __( 'kata kunci muncul %dx di isi', 'tirtasadewa-ai-content-assistant' ), $occ );
				}
			}
			$shared_cats = array_intersect( $my_cats, wp_get_post_categories( $p->ID ) );
			if ( $shared_cats ) {
				$score += min( 16, count( $shared_cats ) * 8 );
				$reasons[] = __( 'kategori sama', 'tirtasadewa-ai-content-assistant' );
			}
			$shared_tags = array_intersect( $my_tags, wp_get_post_tags( $p->ID, array( 'fields' => 'ids' ) ) );
			if ( $shared_tags ) {
				$score += min( 18, count( $shared_tags ) * 6 );
				$reasons[] = __( 'tag sama', 'tirtasadewa-ai-content-assistant' );
			}
			if ( $score <= 0 ) { continue; }
			$out[] = array(
				'id'     => (int) $p->ID,
				'title'  => $p_title,
				'url'    => $url,
				'anchor' => ( '' !== $kw && false !== mb_stripos( $p_title, $kw ) ) ? $kw : $p_title,
				'score'  => min( 100, $score ),
				'reason' => implode( ' · ', $reasons ),
				'date'   => get_the_date( 'Y-m-d', $p ),
			);
		}
		usort( $out, static function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
		return array_slice( $out, 0, 5 );
	}

	/* ---------------- Keterbacaan ---------------- */

	private static function syllables( $word ) {
		$n = preg_match_all( '/[aiueo]+/u', mb_strtolower( $word ) );
		return max( 1, (int) $n );
	}

	/**
	 * Skor keterbacaan 0–100 (heuristik transparan untuk Bahasa
	 * Indonesia/Inggris): panjang kalimat, kalimat panjang, suku
	 * kata per kata, dan paragraf terlalu panjang.
	 */
	public static function readability( $content ) {
		$plain = TACA_SEO::plain( strip_shortcodes( (string) $content ) );
		$words = TACA_SEO::words( $plain );
		$word_count = count( $words );
		if ( $word_count < 10 ) { return null; }

		$sentences = array_values( array_filter( array_map( 'trim', preg_split( '/(?<=[.!?…])\s+/u', $plain ) ) ) );
		if ( ! $sentences ) { $sentences = array( $plain ); }
		$sentence_count = count( $sentences );
		$avg_sentence = $word_count / $sentence_count;

		$syll = 0;
		foreach ( $words as $w ) { $syll += self::syllables( $w ); }
		$avg_syll = $syll / $word_count;

		$long = array();
		foreach ( $sentences as $s ) {
			$n = count( TACA_SEO::words( $s ) );
			if ( $n > 22 ) {
				$long[] = array(
					'text'  => mb_strlen( $s ) > 220 ? mb_substr( $s, 0, 217 ) . '…' : $s,
					'words' => $n,
				);
			}
		}
		usort( $long, static function ( $a, $b ) { return $b['words'] <=> $a['words']; } );
		$long_ratio = count( $long ) / $sentence_count;

		$paragraphs = array_filter( array_map( static function ( $p ) {
			return TACA_SEO::plain( $p );
		}, preg_split( '/<\/p\s*>|\n\s*\n/i', (string) $content ) ) );
		$long_paragraphs = 0;
		foreach ( $paragraphs as $p ) {
			if ( count( TACA_SEO::words( $p ) ) > 150 ) { $long_paragraphs++; }
		}

		$score = 100;
		if ( $avg_sentence > 18 ) { $score -= min( 30, ( $avg_sentence - 18 ) * 2.2 ); }
		$score -= min( 35, $long_ratio * 55 );
		if ( $avg_syll > 1.9 ) { $score -= min( 15, ( $avg_syll - 1.9 ) * 30 ); }
		$score -= min( 15, $long_paragraphs * 5 );
		$score = (int) round( max( 5, min( 100, $score ) ) );

		if ( $score >= 80 ) { $label = __( 'Sangat mudah dibaca', 'tirtasadewa-ai-content-assistant' ); }
		elseif ( $score >= 65 ) { $label = __( 'Mudah dibaca', 'tirtasadewa-ai-content-assistant' ); }
		elseif ( $score >= 50 ) { $label = __( 'Cukup — perlu dirapikan', 'tirtasadewa-ai-content-assistant' ); }
		else { $label = __( 'Berat dibaca — pecah kalimatnya', 'tirtasadewa-ai-content-assistant' ); }

		$suggestions = array();
		if ( $long ) {
			/* translators: %d: long sentence count. */
			$suggestions[] = sprintf( __( 'Ada %d kalimat di atas 22 kata. Pecah jadi dua kalimat pendek, satu ide per kalimat.', 'tirtasadewa-ai-content-assistant' ), count( $long ) );
		}
		if ( $avg_sentence > 20 ) {
			$suggestions[] = __( 'Rata-rata kalimat masih panjang; targetkan 15–20 kata per kalimat.', 'tirtasadewa-ai-content-assistant' );
		}
		if ( $long_paragraphs ) {
			/* translators: %d: long paragraph count. */
			$suggestions[] = sprintf( __( 'Ada %d paragraf di atas 150 kata. Pisahkan dengan baris kosong atau subjudul.', 'tirtasadewa-ai-content-assistant' ), $long_paragraphs );
		}
		if ( ! $suggestions ) {
			$suggestions[] = __( 'Keterbacaan sudah bagus. Pertahankan kalimat pendek dan paragraf ringkas.', 'tirtasadewa-ai-content-assistant' );
		}

		return array(
			'score'           => $score,
			'label'           => $label,
			'words'           => $word_count,
			'sentences'       => $sentence_count,
			'avg_sentence'    => round( $avg_sentence, 1 ),
			'avg_syllables'   => round( $avg_syll, 2 ),
			'long_sentences'  => array_slice( $long, 0, 8 ),
			'long_count'      => count( $long ),
			'long_paragraphs' => $long_paragraphs,
			'suggestions'     => $suggestions,
		);
	}

	/* ---------------- Output di <head> ---------------- */

	private static function description_for( $post ) {
		$desc = (string) get_post_meta( $post->ID, '_taca_meta_description', true );
		if ( '' === trim( $desc ) ) {
			$desc = '' !== trim( (string) $post->post_excerpt )
				? TACA_SEO::plain( $post->post_excerpt )
				: TACA_Local_Engine::excerpt( $post->post_content, 28 );
		}
		return mb_substr( trim( $desc ), 0, 300 );
	}

	private static function print_json_ld( $data ) {
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) { return; }
		// Cegah penutup script bocor dari isi konten.
		$json = str_replace( '</', '<\/', $json );
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON terenkode aman.
	}

	public static function head_output() {
		if ( ! is_singular() ) {
			if ( class_exists( 'TACA_Template' ) && TACA_Template::is_custom_archive() ) {
				self::archive_head_output();
			}
			return;
		}
		$post = get_post();
		if ( ! $post || 'publish' !== $post->post_status ) { return; }

		$seo_plugin = self::seo_plugin_active();
		$title      = TACA_SEO::plain( get_the_title( $post ) );
		$desc       = self::description_for( $post );
		$url        = get_permalink( $post );
		$image      = get_the_post_thumbnail_url( $post, 'full' );

		if ( ! $seo_plugin && '' !== trim( $desc ) ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}

		// Meta sosial Open Graph + Twitter Card dari meta tersimpan.
		if ( ! $seo_plugin && self::social_enabled( $post->ID ) ) {
			$tags = array(
				array( 'property', 'og:type', 'article' ),
				array( 'property', 'og:title', $title ),
				array( 'property', 'og:description', $desc ),
				array( 'property', 'og:url', $url ),
				array( 'property', 'og:site_name', get_bloginfo( 'name' ) ),
				array( 'property', 'article:published_time', get_the_date( 'c', $post ) ),
				array( 'property', 'article:modified_time', get_the_modified_date( 'c', $post ) ),
			array( 'property', 'og:locale', get_locale() ),
				array( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' ),
				array( 'name', 'twitter:title', $title ),
				array( 'name', 'twitter:description', $desc ),
			);
			if ( $image ) {
				$tags[] = array( 'property', 'og:image', $image );
				$tags[] = array( 'name', 'twitter:image', $image );
				$alt = (string) get_post_meta( get_post_thumbnail_id( $post ), '_wp_attachment_image_alt', true );
				if ( '' !== $alt ) { $tags[] = array( 'property', 'og:image:alt', $alt ); }
				$img_meta = wp_get_attachment_metadata( get_post_thumbnail_id( $post ) );
				if ( is_array( $img_meta ) && ! empty( $img_meta['width'] ) ) {
					$tags[] = array( 'property', 'og:image:width', (string) (int) $img_meta['width'] );
					$tags[] = array( 'property', 'og:image:height', (string) (int) $img_meta['height'] );
				}
			}
			$cats = get_the_category( $post->ID );
			if ( $cats ) { $tags[] = array( 'property', 'article:section', $cats[0]->name ); }
			$tag_list = get_the_tags( $post->ID );
			if ( $tag_list ) { foreach ( $tag_list as $tg ) { $tags[] = array( 'property', 'article:tag', $tg->name ); } }
			foreach ( $tags as $t ) {
				if ( '' === trim( (string) $t[2] ) ) { continue; }
				echo '<meta ' . esc_attr( $t[0] ) . '="' . esc_attr( $t[1] ) . '" content="' . esc_attr( $t[2] ) . '">' . "\n";
			}
		}

		// Schema Article / BlogPosting.
		if ( ! $seo_plugin && self::article_enabled( $post->ID ) ) {
			$author = get_userdata( $post->post_author );
			$style_types = array( 'portal' => 'NewsArticle', 'wiki' => 'Article', 'blog' => 'BlogPosting', 'majalah' => 'Article', 'docs' => 'TechArticle', 'klasik' => 'BlogPosting' );
			$tpl_style = class_exists( 'TACA_Template' ) ? TACA_Template::style() : 'klasik';
			$schema = array(
				'@context'         => 'https://schema.org',
				'@type'            => 'post' === $post->post_type ? ( isset( $style_types[ $tpl_style ] ) ? $style_types[ $tpl_style ] : 'BlogPosting' ) : 'Article',
				'inLanguage'       => get_bloginfo( 'language' ),
				'wordCount'        => str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ),
				'headline'         => mb_substr( $title, 0, 110 ),
				'description'      => $desc,
				'datePublished'    => get_the_date( 'c', $post ),
				'dateModified'     => get_the_modified_date( 'c', $post ),
				'mainEntityOfPage' => array( '@type' => 'WebPage', '@id' => $url ),
				'author'           => array(
					'@type' => 'Person',
					'name'  => $author ? $author->display_name : get_bloginfo( 'name' ),
				),
				'publisher'        => array(
					'@type' => 'Organization',
					'name'  => get_bloginfo( 'name' ),
					'url'   => home_url( '/' ),
				),
			);
			if ( $image ) { $schema['image'] = array( $image ); }
			$cats = get_the_category( $post->ID );
			if ( $cats ) { $schema['articleSection'] = $cats[0]->name; }
			$tag_list = get_the_tags( $post->ID );
			if ( $tag_list ) { $schema['keywords'] = implode( ', ', wp_list_pluck( $tag_list, 'name' ) ); }
			if ( $author && $author->user_url ) { $schema['author']['url'] = $author->user_url; }
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id ) {
				$logo = wp_get_attachment_image_url( $logo_id, 'full' );
				if ( $logo ) {
					$schema['publisher']['logo'] = array( '@type' => 'ImageObject', 'url' => $logo );
				}
			}
			self::print_json_ld( $schema );

			$crumbs = array( array( '@type' => 'ListItem', 'position' => 1, 'name' => __( 'Beranda', 'tirtasadewa-ai-content-assistant' ), 'item' => home_url( '/' ) ) );
			$cats = get_the_category( $post->ID );
			if ( $cats ) { $crumbs[] = array( '@type' => 'ListItem', 'position' => 2, 'name' => $cats[0]->name, 'item' => get_category_link( $cats[0] ) ); }
			$crumbs[] = array( '@type' => 'ListItem', 'position' => count( $crumbs ) + 1, 'name' => $title, 'item' => $url );
			self::print_json_ld( array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs ) );
		}

		// Schema FAQPage — hanya bila diaktifkan per post.
		if ( self::faq_enabled( $post->ID ) ) {
			$faq = self::faq_schema( $post->post_content );
			if ( $faq ) { self::print_json_ld( $faq ); }
		}
	}

	/** SEO beranda/kategori/arsip/pencarian template utuh. */
	private static function archive_head_output() {
		if ( self::seo_plugin_active() ) { return; }
		$heading = TACA_Template::archive_heading();
		$title   = is_home() ? get_bloginfo( 'name' ) : $heading['title'] . ' — ' . get_bloginfo( 'name' );
		$desc    = '' !== trim( (string) $heading['desc'] ) ? $heading['desc'] : get_bloginfo( 'description' );
		$desc    = mb_substr( trim( wp_strip_all_tags( (string) $desc ) ), 0, 300 );
		if ( is_category() ) { $url = get_category_link( get_queried_object_id() ); }
		elseif ( is_tag() ) { $url = get_tag_link( get_queried_object_id() ); }
		elseif ( is_author() ) { $url = get_author_posts_url( get_queried_object_id() ); }
		elseif ( is_search() ) { $url = get_search_link(); }
		elseif ( is_date() ) { $url = get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) ); }
		else { $url = home_url( '/' ); }
		$posts = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query']->posts : array();
		$image = '';
		foreach ( $posts as $p ) {
			$image = (string) get_the_post_thumbnail_url( $p, 'large' );
			if ( '' !== $image ) { break; }
		}
		if ( '' === $image ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			$image = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'full' ) : (string) get_site_icon_url( 512 );
		}
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$canonical = $paged > 1 && ! is_search() ? get_pagenum_link( $paged ) : $url;
		echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		$tags = array(
			array( 'property', 'og:type', 'website' ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:description', $desc ),
			array( 'property', 'og:url', $url ),
			array( 'property', 'og:site_name', get_bloginfo( 'name' ) ),
			array( 'property', 'og:locale', get_locale() ),
			array( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' ),
			array( 'name', 'twitter:title', $title ),
			array( 'name', 'twitter:description', $desc ),
		);
		if ( $image ) {
			$tags[] = array( 'property', 'og:image', $image );
			$tags[] = array( 'name', 'twitter:image', $image );
		}
		foreach ( $tags as $tg ) {
			if ( '' === trim( (string) $tg[2] ) ) { continue; }
			echo '<meta ' . esc_attr( $tg[0] ) . '="' . esc_attr( $tg[1] ) . '" content="' . esc_attr( $tg[2] ) . '">' . "\n";
		}
		if ( is_home() ) {
			self::print_json_ld( array(
				'@context' => 'https://schema.org', '@type' => 'WebSite',
				'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ),
				'description' => $desc, 'inLanguage' => get_bloginfo( 'language' ),
				'potentialAction' => array(
					'@type' => 'SearchAction',
					'target' => array( '@type' => 'EntryPoint', 'urlTemplate' => home_url( '/?s={search_term_string}' ) ),
					'query-input' => 'required name=search_term_string',
				),
			) );
		}
		$items = array();
		foreach ( array_slice( $posts, 0, 20 ) as $i => $p ) {
			$items[] = array(
				'@type' => 'ListItem', 'position' => $i + 1,
				'url' => get_permalink( $p ), 'name' => get_the_title( $p ),
			);
		}
		self::print_json_ld( array(
			'@context' => 'https://schema.org', '@type' => 'CollectionPage',
			'name' => $title, 'description' => $desc, 'url' => $url,
			'inLanguage' => get_bloginfo( 'language' ),
			'isPartOf' => array( '@type' => 'WebSite', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
			'mainEntity' => array( '@type' => 'ItemList', 'itemListElement' => $items ),
		) );
		if ( ! is_home() ) {
			self::print_json_ld( array(
				'@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
				'itemListElement' => array(
					array( '@type' => 'ListItem', 'position' => 1, 'name' => __( 'Beranda', 'tirtasadewa-ai-content-assistant' ), 'item' => home_url( '/' ) ),
					array( '@type' => 'ListItem', 'position' => 2, 'name' => $heading['title'], 'item' => $url ),
				),
			) );
		}
	}
}
