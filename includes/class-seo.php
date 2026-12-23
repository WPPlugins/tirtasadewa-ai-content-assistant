<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Local SEO engine: titles, meta, slug, image text, analysis,
 * long-tail ideas and table of contents. Everything runs on-site;
 * scores are transparent heuristics, never search-volume data.
 */
class TACA_SEO {

	public static function plain( $html ) {
		$html = preg_replace( '/<nav[^>]*class="[^"]*taca-toc[^"]*"[^>]*>.*?<\/nav>/is', ' ', (string) $html );
		return TACA_Local_Engine::plain( $html );
	}

	public static function words( $text ) {
		$t = self::plain( $text );
		return '' === $t ? array() : preg_split( '/\s+/u', $t );
	}

	/** Focus keyword: user input wins, else most frequent meaningful phrase. */
	public static function focus_keyword( $keyword, $title, $content ) {
		$keyword = trim( self::plain( $keyword ) );
		if ( '' !== $keyword ) { return mb_strtolower( $keyword ); }
		$stop = array_flip( array( 'yang','dan','di','ke','dari','untuk','dengan','pada','adalah','ini','itu','atau','juga','akan','tidak','dalam','anda','kita','saya','the','and','for','with','that','this','from','your','you','are','how','what','why','a','an','of','to','in','on','is','it' ) );
		$freq = array();
		foreach ( self::words( mb_strtolower( self::plain( $title . ' ' . $content ) ) ) as $w ) {
			$w = trim( $w, ".,;:!?()[]{}\"'“”" );
			if ( mb_strlen( $w ) < 4 || isset( $stop[ $w ] ) || is_numeric( $w ) ) { continue; }
			$freq[ $w ] = isset( $freq[ $w ] ) ? $freq[ $w ] + 1 : 1;
		}
		if ( ! $freq ) { return ''; }
		arsort( $freq );
		return (string) array_key_first( $freq );
	}

	private static function clamp_chars( $text, $max ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( mb_strlen( $text ) <= $max ) { return $text; }
		$cut = mb_substr( $text, 0, $max );
		$sp = mb_strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > $max * 0.6 ) { $cut = mb_substr( $cut, 0, $sp ); }
		return rtrim( $cut, " .,;:—-" );
	}

	private static function title_score( $title, $keyword ) {
		$score = 40; $len = mb_strlen( $title );
		if ( $len >= 30 && $len <= 50 ) { $score += 30; } elseif ( $len > 20 && $len <= 60 ) { $score += 18; }
		if ( '' !== $keyword && false !== mb_stripos( $title, $keyword ) ) {
			$score += 20;
			if ( mb_stripos( $title, $keyword ) < 15 ) { $score += 5; }
		}
		if ( preg_match( '/\d/u', $title ) ) { $score += 5; }
		return min( 100, $score );
	}

	/** Title ideas, each at most 50 characters, with a heuristic score. */
	public static function titles( $title, $content, $keyword ) {
		$kw = self::focus_keyword( $keyword, $title, $content );
		$base = self::plain( $title );
		if ( '' === $base ) { $base = ucwords( $kw ); }
		if ( '' === $base ) { return array(); }
		$subject = '' !== $kw ? ucwords( $kw ) : $base;
		$year = gmdate( 'Y' );
		$candidates = array(
			$base,
			/* translators: %s: topic. */
			sprintf( __( 'Panduan Lengkap %s', 'tirtasadewa-ai-content-assistant' ), $subject ),
			/* translators: %s: topic. */
			sprintf( __( 'Cara Memilih %s yang Tepat', 'tirtasadewa-ai-content-assistant' ), $subject ),
			/* translators: 1: topic, 2: year. */
			sprintf( __( '%1$s Terbaik %2$s: Panduan Praktis', 'tirtasadewa-ai-content-assistant' ), $subject, $year ),
			/* translators: %s: topic. */
			sprintf( __( '7 Tips %s untuk Pemula', 'tirtasadewa-ai-content-assistant' ), $subject ),
			/* translators: %s: topic. */
			sprintf( __( '%s: Manfaat, Cara, dan Tips', 'tirtasadewa-ai-content-assistant' ), $subject ),
		);
		$out = array(); $seen = array();
		foreach ( $candidates as $c ) {
			$c = self::clamp_chars( $c, 50 );
			$key = mb_strtolower( $c );
			if ( '' === $c || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$out[] = array( 'text' => $c, 'chars' => mb_strlen( $c ), 'score' => self::title_score( $c, $kw ) );
		}
		usort( $out, static function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
		return array_slice( $out, 0, 5 );
	}

	/** Meta description targeting 150 characters, keyword woven in naturally. */
	public static function meta( $title, $content, $keyword ) {
		$kw = self::focus_keyword( $keyword, $title, $content );
		$body = self::plain( $content );
		if ( '' === $body ) { $body = self::plain( $title ); }
		if ( '' === $body ) { return ''; }
		// Prefer a sentence that already mentions the keyword.
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $body );
		$picked = '';
		foreach ( (array) $sentences as $s ) {
			if ( '' !== $kw && false !== mb_stripos( $s, $kw ) && mb_strlen( $s ) >= 60 ) { $picked = $s; break; }
		}
		if ( '' === $picked ) { $picked = $body; }
		// Grow with following sentences until the meta reaches the ideal band.
		if ( mb_strlen( $picked ) < 135 ) {
			foreach ( (array) $sentences as $s ) {
				if ( false !== mb_stripos( $picked, trim( $s ) ) ) { continue; }
				$candidate = rtrim( $picked, '.' ) . '. ' . trim( $s );
				if ( mb_strlen( $candidate ) > 150 ) { $picked = self::clamp_chars( $candidate, 147 ); break; }
				$picked = $candidate;
				if ( mb_strlen( $picked ) >= 135 ) { break; }
			}
		}
		$meta = self::clamp_chars( $picked, 147 );
		if ( '' !== $kw && false === mb_stripos( $meta, $kw ) ) {
			/* translators: %s: focus keyword. */
			$lead = sprintf( __( 'Pelajari %s: ', 'tirtasadewa-ai-content-assistant' ), $kw );
			$meta = $lead . lcfirst( self::clamp_chars( $picked, 147 - mb_strlen( $lead ) ) );
		}
		// Pad short metas with a helpful call to action, staying within 150.
		if ( mb_strlen( $meta ) < 135 ) {
			$cta = __( ' Baca panduan lengkapnya di sini.', 'tirtasadewa-ai-content-assistant' );
			if ( mb_strlen( $meta ) + mb_strlen( $cta ) <= 150 ) { $meta = rtrim( $meta, '.' ) . '.' . $cta; }
		}
		return self::clamp_chars( $meta, 150 );
	}

	public static function slug( $title, $keyword ) {
		$source = '' !== trim( (string) $keyword ) ? $keyword : $title;
		$slug = sanitize_title( self::plain( $source ) );
		$stop = array( 'yang','dan','di','ke','dari','untuk','dengan','pada','the','and','for','with','a','an','of','to','in' );
		$parts = array_values( array_diff( explode( '-', $slug ), $stop ) );
		$slug = implode( '-', array_slice( $parts, 0, 6 ) );
		return mb_substr( $slug, 0, 60 );
	}

	/** Alt text, caption and a suggested file name — keyword once, naturally. */
	public static function image_text( $title, $content, $keyword, $filename = '' ) {
		$kw = self::focus_keyword( $keyword, $title, $content );
		$subject = self::plain( $title );
		if ( '' === $subject && '' !== $filename ) {
			$subject = ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $filename, PATHINFO_FILENAME ) ) );
		}
		if ( '' === $subject ) { $subject = ucwords( $kw ); }
		$alt = $subject;
		if ( '' !== $kw && false === mb_stripos( $alt, $kw ) ) {
			/* translators: 1: subject, 2: focus keyword. */
			$alt = sprintf( __( '%1$s — ilustrasi %2$s', 'tirtasadewa-ai-content-assistant' ), $subject, $kw );
		}
		$alt = self::clamp_chars( $alt, 125 );
		/* translators: 1: subject, 2: focus keyword. */
		$caption = '' !== $kw ? sprintf( __( '%1$s. Pelajari selengkapnya tentang %2$s pada artikel ini.', 'tirtasadewa-ai-content-assistant' ), $subject, $kw ) : $subject;
		$name = self::slug( $subject, $kw );
		$ext = '' !== $filename ? strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) : 'jpg';
		return array(
			'alt'      => $alt,
			'caption'  => self::clamp_chars( $caption, 200 ),
			'filename' => ( '' !== $name ? $name : 'gambar-artikel' ) . '.' . ( $ext ? $ext : 'jpg' ),
		);
	}

	/** Long-tail keyword ideas. Opportunity score is a labelled heuristic. */
	public static function longtail( $seed, $title, $content ) {
		$kw = self::focus_keyword( $seed, $title, $content );
		if ( '' === $kw ) { return array(); }
		$year = gmdate( 'Y' );
		$patterns = array(
			array( 'cara memilih %s yang bagus untuk pemula', 'informational', 88 ),
			array( '%s terbaik harga terjangkau %s', 'commercial', 84 ),
			array( 'kelebihan dan kekurangan %s', 'informational', 82 ),
			array( 'tips merawat %s agar awet', 'informational', 80 ),
			array( '%s untuk kebutuhan harian di rumah', 'transactional', 78 ),
			array( 'perbedaan %s dan alternatifnya', 'comparison', 76 ),
			array( 'rekomendasi %s untuk usaha kecil', 'commercial', 79 ),
			array( 'berapa harga %s terbaru', 'transactional', 74 ),
			array( 'panduan lengkap %s langkah demi langkah', 'informational', 81 ),
			array( 'kesalahan umum saat membeli %s', 'informational', 83 ),
		);
		$out = array();
		foreach ( $patterns as $p ) {
			$text = false !== strpos( $p[0], '%s terbaik' ) ? sprintf( $p[0], $kw, $year ) : sprintf( $p[0], $kw );
			$words = count( self::words( $text ) );
			$score = $p[2] + min( 8, max( 0, ( $words - 4 ) * 2 ) );
			$out[] = array( 'text' => $text, 'intent' => $p[1], 'words' => $words, 'score' => min( 97, $score ) );
		}
		usort( $out, static function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
		return $out;
	}

	/** Headings with levels and anchor ids, parsed from post content. */
	public static function headings( $content ) {
		$out = array();
		if ( preg_match_all( '/<h([23])[^>]*>(.*?)<\/h\1>/is', (string) $content, $m, PREG_SET_ORDER ) ) {
			$used = array();
			foreach ( $m as $h ) {
				$text = self::plain( $h[2] );
				if ( '' === $text ) { continue; }
				$id = sanitize_title( $text );
				if ( '' === $id ) { $id = 'bagian'; }
				$base = $id; $i = 2;
				while ( isset( $used[ $id ] ) ) { $id = $base . '-' . $i; $i++; }
				$used[ $id ] = true;
				$out[] = array( 'level' => (int) $h[1], 'text' => $text, 'id' => $id );
			}
		}
		return $out;
	}

	/** Responsive table-of-contents block built from the headings. */
	public static function toc_html( $content ) {
		$headings = self::headings( $content );
		if ( count( $headings ) < 2 ) { return ''; }
		$html = '<nav class="taca-toc" aria-label="' . esc_attr__( 'Daftar isi', 'tirtasadewa-ai-content-assistant' ) . '" style="border:1px solid #f0ddc9;border-radius:14px;background:#fff8f0;padding:18px 22px;margin:0 0 24px">'
			. '<strong style="display:block;margin-bottom:10px;font-size:1.05em">' . esc_html__( 'Daftar Isi', 'tirtasadewa-ai-content-assistant' ) . '</strong>'
			. '<ol style="margin:0;padding-left:20px;line-height:1.9">';
		foreach ( $headings as $h ) {
			$indent = 3 === $h['level'] ? ' style="margin-left:18px;list-style:circle"' : '';
			$html .= '<li' . $indent . '><a href="#' . esc_attr( $h['id'] ) . '">' . esc_html( $h['text'] ) . '</a></li>';
		}
		return $html . '</ol></nav>';
	}

	/** Add anchor ids to H2/H3 headings so TOC links land correctly. */
	public static function add_heading_ids( $content ) {
		$headings = self::headings( $content );
		$index = 0;
		return preg_replace_callback( '/<h([23])([^>]*)>(.*?)<\/h\1>/is', static function ( $m ) use ( $headings, &$index ) {
			if ( preg_match( '/\sid\s*=/i', $m[2] ) ) { $index++; return $m[0]; }
			$id = isset( $headings[ $index ] ) ? $headings[ $index ]['id'] : sanitize_title( wp_strip_all_tags( $m[3] ) );
			$index++;
			return '<h' . $m[1] . $m[2] . ' id="' . esc_attr( $id ) . '">' . $m[3] . '</h' . $m[1] . '>';
		}, (string) $content );
	}

	/**
	 * Smart SEO foundation analysis. Returns score, checks and
	 * natural keyword-placement suggestions (preview only).
	 */
	public static function analyze( $title, $content, $keyword, $post_id = 0 ) {
		$kw = self::focus_keyword( $keyword, $title, $content );
		$plain = self::plain( $content );
		$word_count = count( self::words( $plain ) );
		$headings = self::headings( $content );
		$meta = $post_id ? (string) get_post_meta( $post_id, '_taca_meta_description', true ) : '';
		$slug = $post_id ? (string) get_post_field( 'post_name', $post_id ) : self::slug( $title, $kw );
		$thumb = $post_id ? get_post_thumbnail_id( $post_id ) : 0;
		$alt = $thumb ? (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) : '';
		$kw_count = '' !== $kw ? mb_substr_count( mb_strtolower( $plain ), $kw ) : 0;
		$density = $word_count > 0 && '' !== $kw ? round( $kw_count * max( 1, count( self::words( $kw ) ) ) / $word_count * 100, 2 ) : 0;
		$internal = preg_match_all( '/<a\s[^>]*href=["\']' . preg_quote( home_url(), '/' ) . '/i', (string) $content );
		$sentences = max( 1, count( preg_split( '/[.!?]+/u', $plain ) ) );
		$avg_sentence = $word_count ? round( $word_count / $sentences, 1 ) : 0;
		$first_para = mb_substr( $plain, 0, 300 );

		$checks = array();
		$add = static function ( $ok, $label, $fix ) use ( &$checks ) {
			$checks[] = array( 'ok' => (bool) $ok, 'label' => $label, 'fix' => $ok ? '' : $fix );
		};
		/* translators: %s: focus keyword. */
		$add( '' !== $kw, sprintf( __( 'Kata kunci fokus: %s', 'tirtasadewa-ai-content-assistant' ), '' !== $kw ? $kw : '—' ), __( 'Isi kata kunci fokus di panel.', 'tirtasadewa-ai-content-assistant' ) );
		$add( '' !== $kw && false !== mb_stripos( (string) $title, $kw ), __( 'Kata kunci ada di judul', 'tirtasadewa-ai-content-assistant' ), __( 'Pakai salah satu ide judul dari panel.', 'tirtasadewa-ai-content-assistant' ) );
		$add( mb_strlen( self::plain( $title ) ) <= 50 && '' !== self::plain( $title ), __( 'Judul maksimal 50 karakter', 'tirtasadewa-ai-content-assistant' ), __( 'Persingkat judul agar tidak terpotong di Google.', 'tirtasadewa-ai-content-assistant' ) );
		$add( '' !== $meta && mb_strlen( $meta ) >= 120 && mb_strlen( $meta ) <= 155, __( 'Meta description 120–155 karakter', 'tirtasadewa-ai-content-assistant' ), __( 'Buat meta description 150 karakter dari panel.', 'tirtasadewa-ai-content-assistant' ) );
		$add( '' !== $kw && false !== strpos( $slug, sanitize_title( $kw ) ), __( 'Slug mengandung kata kunci', 'tirtasadewa-ai-content-assistant' ), __( 'Terapkan slug SEO dari panel.', 'tirtasadewa-ai-content-assistant' ) );
		$add( $word_count >= 300, sprintf( /* translators: %d: word count. */ __( 'Panjang artikel %d kata (target 300+)', 'tirtasadewa-ai-content-assistant' ), $word_count ), __( 'Tambah pembahasan, contoh, dan FAQ.', 'tirtasadewa-ai-content-assistant' ) );
		$add( count( $headings ) >= 2, sprintf( /* translators: %d: heading count. */ __( 'Subjudul H2/H3: %d (target 2+)', 'tirtasadewa-ai-content-assistant' ), count( $headings ) ), __( 'Pecah artikel dengan subjudul H2/H3.', 'tirtasadewa-ai-content-assistant' ) );
		$add( $density >= 0.5 && $density <= 2.5, sprintf( /* translators: %s: density percent. */ __( 'Kepadatan kata kunci %s%% (ideal 0,5–2,5%%)', 'tirtasadewa-ai-content-assistant' ), $density ), __( 'Sebut kata kunci secara alami, jangan berlebihan.', 'tirtasadewa-ai-content-assistant' ) );
		$add( '' !== $kw && false !== mb_stripos( $first_para, $kw ), __( 'Kata kunci di paragraf pertama', 'tirtasadewa-ai-content-assistant' ), __( 'Sebut kata kunci di 100 kata pertama.', 'tirtasadewa-ai-content-assistant' ) );
		$add( '' !== $alt, __( 'Alt gambar unggulan terisi', 'tirtasadewa-ai-content-assistant' ), __( 'Buat alt gambar dari panel.', 'tirtasadewa-ai-content-assistant' ) );
		$add( $internal >= 1, sprintf( /* translators: %d: internal link count. */ __( 'Internal link: %d (target 1+)', 'tirtasadewa-ai-content-assistant' ), $internal ), __( 'Tautkan ke artikel terkait di situs Anda.', 'tirtasadewa-ai-content-assistant' ) );
		$add( $avg_sentence > 0 && $avg_sentence <= 22, sprintf( /* translators: %s: average words. */ __( 'Rata-rata kalimat %s kata (mudah dibaca ≤22)', 'tirtasadewa-ai-content-assistant' ), $avg_sentence ), __( 'Pecah kalimat panjang jadi lebih pendek.', 'tirtasadewa-ai-content-assistant' ) );

		$passed = count( array_filter( $checks, static function ( $c ) { return $c['ok']; } ) );
		$score = $checks ? (int) round( $passed / count( $checks ) * 100 ) : 0;

		$placements = array();
		if ( '' !== $kw ) {
			$placements = array(
				/* translators: %s: focus keyword. */
				sprintf( __( 'Judul: mulai dengan “%s” bila wajar.', 'tirtasadewa-ai-content-assistant' ), ucwords( $kw ) ),
				/* translators: %s: focus keyword. */
				sprintf( __( 'Paragraf pertama: sebut “%s” sekali di 100 kata pertama.', 'tirtasadewa-ai-content-assistant' ), $kw ),
				/* translators: %s: focus keyword. */
				sprintf( __( 'Satu subjudul H2 memuat “%s” atau variasinya.', 'tirtasadewa-ai-content-assistant' ), $kw ),
				/* translators: %s: focus keyword. */
				sprintf( __( 'Alt gambar unggulan memuat “%s” sekali, deskriptif.', 'tirtasadewa-ai-content-assistant' ), $kw ),
				/* translators: %s: slug. */
				sprintf( __( 'Slug: %s', 'tirtasadewa-ai-content-assistant' ), self::slug( $title, $kw ) ),
			);
		}
		return array(
			'score' => $score, 'keyword' => $kw, 'words' => $word_count,
			'density' => $density, 'headings' => count( $headings ),
			'checks' => $checks, 'placements' => $placements,
		);
	}
}
