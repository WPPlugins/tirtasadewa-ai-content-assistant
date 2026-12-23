<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Jadwal postingan standar SEO: artikel hanya dijadwalkan bila lolos
 * gerbang SEO (judul, meta, slug, internal link, alt gambar utama).
 * Antrean terjadwal terlihat di halaman Audit, dengan peringatan bila
 * ada yang turun di bawah standar; cek ulang berkala membatalkan
 * jadwal yang tidak lagi lolos (kembali draft + tanda peringatan).
 */
class TACA_Schedule {

	public static function init() {
		add_action( 'wp_ajax_taca_schedule', array( __CLASS__, 'ajax_schedule' ) );
		add_action( 'taca_recheck_scheduled', array( __CLASS__, 'recheck' ) );
		if ( ! wp_next_scheduled( 'taca_recheck_scheduled' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'taca_recheck_scheduled' );
		}
	}

	/**
	 * Gerbang SEO. Mengembalikan array( 'ok'=>bool, 'score'=>int,
	 * 'fixes'=>string[] ) — fixes kosong bila lolos.
	 */
	public static function gate( $post_id, $title = '', $content = '', $keyword = '' ) {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( '' === trim( (string) $title ) && $post ) { $title = $post->post_title; }
		if ( '' === trim( (string) $content ) && $post ) { $content = $post->post_content; }
		if ( '' === trim( (string) $keyword ) && $post_id ) { $keyword = (string) get_post_meta( $post_id, '_taca_focus_keyword', true ); }
		$fixes = array();

		$tlen = mb_strlen( trim( (string) $title ) );
		if ( $tlen < 15 || $tlen > 60 ) {
			/* translators: %d: title length. */
			$fixes[] = sprintf( __( 'Judul %d karakter — standar 15–60 karakter (ide judul AI maks 50).', 'tirtasadewa-ai-content-assistant' ), $tlen );
		}
		$meta = $post_id ? (string) get_post_meta( $post_id, '_taca_meta_description', true ) : '';
		$mlen = mb_strlen( trim( $meta ) );
		if ( $mlen < 110 || $mlen > 160 ) {
			/* translators: %d: meta length. */
			$fixes[] = sprintf( __( 'Meta description %d karakter — standar 110–160 (target 150). Buat dengan tombol Meta description lalu Terapkan.', 'tirtasadewa-ai-content-assistant' ), $mlen );
		}
		$slug = $post ? (string) $post->post_name : '';
		if ( '' === $slug || preg_match( '/^\d+$/', $slug ) || mb_strlen( $slug ) > 60 ) {
			$fixes[] = __( 'Slug belum SEO — buat slug pendek berisi kata kunci dengan tombol Slug SEO lalu Terapkan.', 'tirtasadewa-ai-content-assistant' );
		}
		$home = home_url( '/' );
		if ( false === strpos( (string) $content, $home ) && ! preg_match( '/href=["\']\/(?!\/)/', (string) $content ) ) {
			$fixes[] = __( 'Belum ada internal link — sisipkan minimal satu tautan ke artikel terkait (tombol Internal link).', 'tirtasadewa-ai-content-assistant' );
		}
		$thumb = $post_id ? get_post_thumbnail_id( $post_id ) : 0;
		if ( ! $thumb ) {
			$fixes[] = __( 'Gambar utama belum ada — pasang featured image.', 'tirtasadewa-ai-content-assistant' );
		} elseif ( '' === trim( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ) ) {
			$fixes[] = __( 'Alt gambar utama kosong — buat dengan tombol Teks SEO gambar lalu Terapkan.', 'tirtasadewa-ai-content-assistant' );
		}
		$words = str_word_count( wp_strip_all_tags( (string) $content ) );
		if ( $words < 300 ) {
			/* translators: %d: word count. */
			$fixes[] = sprintf( __( 'Isi baru %d kata — standar minimal 300 kata agar layak terbit.', 'tirtasadewa-ai-content-assistant' ), $words );
		}
		$fact_fix = TACA_Intelligence::fact_gate_fix( $post_id );
		if ( '' !== $fact_fix ) { $fixes[] = $fact_fix; }
		$analysis = TACA_SEO::analyze( $title, $content, $keyword, $post_id );
		$score = isset( $analysis['score'] ) ? (int) $analysis['score'] : 0;
		return array( 'ok' => empty( $fixes ), 'score' => $score, 'fixes' => $fixes );
	}

	public static function ajax_schedule() {
		check_ajax_referer( 'taca_generate', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Simpan post sebagai draft dulu, lalu jadwalkan.', 'tirtasadewa-ai-content-assistant' ) ), 403 );
		}
		$at = isset( $_POST['at'] ) ? sanitize_text_field( wp_unslash( $_POST['at'] ) ) : '';
		$tz = wp_timezone();
		$when = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $at, $tz );
		if ( ! $when ) { $when = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s', $at, $tz ); }
		if ( ! $when || $when->getTimestamp() <= time() + 60 ) {
			wp_send_json_error( array( 'message' => __( 'Pilih waktu terbit di masa depan (minimal 1 menit dari sekarang).', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		if ( '' !== $keyword ) { update_post_meta( $post_id, '_taca_focus_keyword', $keyword ); }

		$gate = self::gate( $post_id, $title, $content, $keyword );
		update_post_meta( $post_id, '_taca_seo_gate', array( 'ok' => $gate['ok'], 'score' => $gate['score'], 'fixes' => $gate['fixes'], 'checked' => time() ) );
		if ( ! $gate['ok'] ) {
			wp_send_json_error( array(
				'message' => __( 'Belum lolos standar SEO — belum dijadwalkan. Perbaiki dulu:', 'tirtasadewa-ai-content-assistant' ),
				'fixes'   => $gate['fixes'],
				'score'   => $gate['score'],
			), 422 );
		}
		$local = $when->format( 'Y-m-d H:i:s' );
		$gmt   = $when->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$upd = wp_update_post( array(
			'ID'            => $post_id,
			'post_status'   => 'future',
			'post_date'     => $local,
			'post_date_gmt' => $gmt,
			'edit_date'     => true,
		), true );
		if ( is_wp_error( $upd ) ) {
			wp_send_json_error( array( 'message' => $upd->get_error_message() ), 500 );
		}
		/* translators: 1: date/time, 2: SEO score. */
		wp_send_json_success( array( 'message' => sprintf( __( 'Lolos standar SEO (skor %2$d/100). Terjadwal terbit %1$s. Lihat antrean di menu Audit.', 'tirtasadewa-ai-content-assistant' ), $when->format( 'd M Y H:i' ), $gate['score'] ) ) );
	}

	/** Cek ulang antrean: yang tidak lagi lolos dibatalkan ke draft. */
	public static function recheck() {
		$posts = get_posts( array( 'post_status' => 'future', 'posts_per_page' => 50, 'fields' => 'ids' ) );
		foreach ( $posts as $id ) {
			if ( ! get_post_meta( $id, '_taca_seo_gate', true ) ) { continue; } // hanya yang dijadwalkan lewat plugin
			$gate = self::gate( $id );
			update_post_meta( $id, '_taca_seo_gate', array( 'ok' => $gate['ok'], 'score' => $gate['score'], 'fixes' => $gate['fixes'], 'checked' => time() ) );
			if ( ! $gate['ok'] ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
				update_post_meta( $id, '_taca_schedule_warning', implode( ' ', $gate['fixes'] ) );
			}
		}
	}

	/** Baris antrean terjadwal untuk halaman Audit. */
	public static function queue_rows() {
		$posts = get_posts( array( 'post_status' => array( 'future', 'draft' ), 'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'ASC' ) );
		$rows = array();
		foreach ( $posts as $post ) {
			$gate = get_post_meta( $post->ID, '_taca_seo_gate', true );
			$warn = (string) get_post_meta( $post->ID, '_taca_schedule_warning', true );
			if ( 'future' !== $post->post_status && '' === $warn ) { continue; }
			$rows[] = array(
				'post'    => $post,
				'when'    => get_post_time( 'd M Y H:i', false, $post ),
				'status'  => $post->post_status,
				'score'   => is_array( $gate ) ? (int) ( $gate['score'] ?? 0 ) : 0,
				'ok'      => is_array( $gate ) ? ! empty( $gate['ok'] ) : false,
				'warning' => $warn,
			);
		}
		return $rows;
	}
}
