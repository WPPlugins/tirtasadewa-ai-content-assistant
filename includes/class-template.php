<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Template custom TirtaSadewa AI Content Assistant, utuh satu tampilan: lima gaya
 * (Portal Berita, Wikipedia, Blog Personal, Majalah, Dokumentasi)
 * berlaku di beranda, kategori, arsip, pencarian, dan single post —
 * bukan bawaan theme. Gaya Klasik khusus single post.
 * Warna aksen/header diatur di Pengaturan. Schema Article/FAQ/meta
 * sosial tetap keluar lewat wp_head (TACA_Pro).
 */
class TACA_Template {

	public static function init() {
		add_filter( 'template_include', array( __CLASS__, 'include_template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function style() {
		$s = TACA_Settings::get();
		$styles = array( 'klasik', 'portal', 'wiki', 'blog', 'majalah', 'docs' );
		return isset( $s['tpl_style'] ) && in_array( $s['tpl_style'], $styles, true ) ? $s['tpl_style'] : 'klasik';
	}

	public static function latest( $exclude_id, $limit = 5 ) {
		$q = new WP_Query( array(
			'post_type' => 'post', 'post_status' => 'publish',
			'posts_per_page' => $limit, 'post__not_in' => array( $exclude_id ),
			'ignore_sticky_posts' => true, 'no_found_rows' => true,
		) );
		return $q->posts;
	}

	/** Tautan eksternal di isi = daftar referensi (gaya ensiklopedia). */
	public static function references( $content ) {
		$refs = array(); $seen = array();
		if ( preg_match_all( '/<a\s[^>]*href=["\'](https?:\/\/[^"\']+)["\'][^>]*>(.*?)<\/a>/is', (string) $content, $m, PREG_SET_ORDER ) ) {
			$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			foreach ( $m as $a ) {
				$host = wp_parse_url( $a[1], PHP_URL_HOST );
				if ( ! $host || $host === $home || isset( $seen[ $a[1] ] ) ) { continue; }
				$seen[ $a[1] ] = true;
				$text = trim( wp_strip_all_tags( $a[2] ) );
				$refs[] = array( 'url' => $a[1], 'text' => '' !== $text ? $text : $host, 'host' => $host );
				if ( count( $refs ) >= 12 ) { break; }
			}
		}
		return $refs;
	}

	public static function enabled() {
		$s = TACA_Settings::get();
		return ! isset( $s['template'] ) || ! empty( $s['template'] );
	}

	private static function is_custom_post() {
		return self::enabled() && is_singular( 'post' );
	}

	/** Beranda/kategori/arsip/pencarian untuk lima gaya utuh. */
	public static function is_custom_archive() {
		if ( ! self::enabled() || 'klasik' === self::style() ) { return false; }
		if ( is_feed() || is_embed() || is_404() || is_admin() ) { return false; }
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) { return false; }
		if ( is_front_page() && is_page() ) { return false; } // beranda statis milik pengguna
		return is_home() || is_search() || is_category() || is_tag()
			|| is_author() || is_date();
	}

	public static function is_custom_view() {
		return self::is_custom_post() || self::is_custom_archive();
	}

	public static function include_template( $template ) {
		if ( self::is_custom_post() ) {
			$custom = TACA_DIR . 'templates/single-post.php';
			if ( file_exists( $custom ) ) { return $custom; }
		}
		if ( self::is_custom_archive() ) {
			$custom = TACA_DIR . 'templates/archive.php';
			if ( file_exists( $custom ) ) { return $custom; }
		}
		return $template;
	}

	public static function assets() {
		if ( ! self::is_custom_view() ) { return; }
		$css_file = TACA_DIR . 'assets/template.css';
		wp_enqueue_style( 'taca-template', TACA_URL . 'assets/template.css', array(), TACA_VERSION . '.' . ( file_exists( $css_file ) ? filemtime( $css_file ) : '0' ) );
		$s      = TACA_Settings::get();
		$accent = isset( $s['tpl_accent'] ) ? sanitize_hex_color( $s['tpl_accent'] ) : '';
		$header = isset( $s['tpl_header'] ) ? sanitize_hex_color( $s['tpl_header'] ) : '';
		$css    = ':root{--taca-accent:' . ( $accent ? $accent : '#2563eb' ) . ';--taca-header:' . ( $header ? $header : '#0f2a5c' ) . ';}';
		wp_add_inline_style( 'taca-template', $css );
	}

	/** Isi post dengan id anchor pada H2/H3 + daftar isi dari heading itu. */
	public static function content_with_toc( $post ) {
		$html = apply_filters( 'the_content', $post->post_content );
		$toc  = array();
		$used = array();
		$html = preg_replace_callback(
			'/<h([23])([^>]*)>(.*?)<\/h\1>/is',
			static function ( $m ) use ( &$toc, &$used ) {
				$text = trim( wp_strip_all_tags( $m[3] ) );
				if ( '' === $text ) { return $m[0]; }
				if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $m[2], $idm ) ) {
					$id = $idm[1];
				} else {
					$id = sanitize_title( $text );
					if ( '' === $id ) { $id = 'bagian'; }
					$base = $id; $n = 2;
					while ( isset( $used[ $id ] ) ) { $id = $base . '-' . $n; $n++; }
					$m[2] .= ' id="' . esc_attr( $id ) . '"';
				}
				$used[ $id ] = true;
				$toc[] = array( 'level' => (int) $m[1], 'id' => $id, 'text' => $text );
				return '<h' . $m[1] . $m[2] . '>' . $m[3] . '</h' . $m[1] . '>';
			},
			$html
		);
		return array( $html, $toc );
	}

	public static function reading_minutes( $post ) {
		$words = str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
		return max( 1, (int) ceil( $words / 200 ) );
	}


	/** Judul + kicker + deskripsi halaman arsip/beranda/pencarian. */
	public static function archive_heading() {
		$style = self::style();
		if ( is_search() ) {
			$q = get_search_query();
			return array(
				'kicker' => __( 'Pencarian', 'tirtasadewa-ai-content-assistant' ),
				'title'  => '' !== trim( (string) $q )
					/* translators: %s: kata kunci pencarian. */
					? sprintf( __( 'Hasil untuk “%s”', 'tirtasadewa-ai-content-assistant' ), $q )
					: __( 'Cari artikel', 'tirtasadewa-ai-content-assistant' ),
				'desc'   => __( 'Artikel yang cocok dengan kata kunci Anda, terbaru lebih dulu.', 'tirtasadewa-ai-content-assistant' ),
			);
		}
		if ( is_category() || is_tag() ) {
			$term = get_queried_object();
			$desc = $term && ! empty( $term->description ) ? wp_strip_all_tags( $term->description ) : '';
			if ( '' === $desc && $term ) {
				/* translators: 1: nama kategori/topik, 2: nama situs. */
				$desc = sprintf( __( 'Artikel %1$s terbaru di %2$s: panduan, kabar, dan bacaan pilihan untuk Anda.', 'tirtasadewa-ai-content-assistant' ), $term->name, get_bloginfo( 'name' ) );
			}
			return array(
				'kicker' => is_category() ? __( 'Kategori', 'tirtasadewa-ai-content-assistant' ) : __( 'Topik', 'tirtasadewa-ai-content-assistant' ),
				'title'  => $term ? $term->name : get_the_archive_title(),
				'desc'   => $desc,
			);
		}
		if ( is_author() ) {
			$author = get_queried_object();
			return array(
				'kicker' => __( 'Penulis', 'tirtasadewa-ai-content-assistant' ),
				'title'  => $author ? $author->display_name : get_the_archive_title(),
				'desc'   => $author && '' !== trim( (string) get_the_author_meta( 'description', $author->ID ) )
					? (string) get_the_author_meta( 'description', $author->ID )
					/* translators: 1: nama penulis, 2: nama situs. */
					: ( $author ? sprintf( __( 'Semua artikel tulisan %1$s di %2$s.', 'tirtasadewa-ai-content-assistant' ), $author->display_name, get_bloginfo( 'name' ) ) : '' ),
			);
		}
		if ( is_date() ) {
			$y = (int) get_query_var( 'year' ); $m = (int) get_query_var( 'monthnum' ); $d = (int) get_query_var( 'day' );
			if ( $y && $m && $d ) { $date_title = wp_date( 'j F Y', mktime( 0, 0, 0, $m, $d, $y ) ); }
			elseif ( $y && $m ) { $date_title = wp_date( 'F Y', mktime( 0, 0, 0, $m, 1, $y ) ); }
			elseif ( $y ) { $date_title = (string) $y; }
			else { $date_title = wp_strip_all_tags( get_the_archive_title() ); }
			return array(
				'kicker' => __( 'Arsip', 'tirtasadewa-ai-content-assistant' ),
				'title'  => $date_title,
				'desc'   => __( 'Artikel yang terbit pada periode ini.', 'tirtasadewa-ai-content-assistant' ),
			);
		}
		$titles = array(
			'portal'  => __( 'Kabar Terbaru', 'tirtasadewa-ai-content-assistant' ),
			'wiki'    => get_bloginfo( 'name' ),
			'blog'    => __( 'Cerita & Catatan Terbaru', 'tirtasadewa-ai-content-assistant' ),
			'majalah' => __( 'Edisi Terbaru', 'tirtasadewa-ai-content-assistant' ),
			'docs'    => __( 'Panduan & Tutorial', 'tirtasadewa-ai-content-assistant' ),
		);
		$tagline = get_bloginfo( 'description' );
		return array(
			'kicker' => __( 'Beranda', 'tirtasadewa-ai-content-assistant' ),
			'title'  => isset( $titles[ $style ] ) ? $titles[ $style ] : __( 'Artikel Terbaru', 'tirtasadewa-ai-content-assistant' ),
			'desc'   => $tagline ? $tagline : __( 'Artikel terbaru pilihan redaksi untuk Anda.', 'tirtasadewa-ai-content-assistant' ),
		);
	}

	/** Cuplikan bersih untuk kartu arsip. */
	public static function excerpt( $post, $words = 24 ) {
		$text = '' !== trim( (string) $post->post_excerpt )
			? $post->post_excerpt
			: wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		return wp_trim_words( preg_replace( '/\s+/', ' ', trim( $text ) ), $words, '…' );
	}

	public static function related( $post, $limit = 3 ) {
		$cats = wp_get_post_categories( $post->ID );
		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $limit,
			'post__not_in'        => array( $post->ID ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( $cats ) { $args['category__in'] = $cats; }
		$q = new WP_Query( $args );
		if ( ! $q->posts && $cats ) {
			unset( $args['category__in'] );
			$q = new WP_Query( $args );
		}
		return $q->posts;
	}
}
