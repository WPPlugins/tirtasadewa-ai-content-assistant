<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Pondasi AI Agent (TirtaSadewa Agent Foundation) untuk TirtaSadewa AI Content Assistant.
 *
 * Agent milik pengguna sendiri terhubung lewat token berscope
 * read/write/approve di taca/v1/agent: manifest kemampuan, baca
 * status/artikel, buat draf artikel (selalu draft), antrean tugas
 * idempotent, dan pengajuan publish yang WAJIB persetujuan manusia
 * (aksi keluar) + tetap lolos gerbang SEO. Webhook HMAC, audit log,
 * rate limit, cabut token langsung. Endpoint/model/API key AI
 * pengguna TIDAK pernah diekspos ke agent. Tidak ada kredensial
 * pembuat plugin / layanan AI tertentu yang tertanam.
 */
class TACA_Agent_Foundation {

	private static $foundation = null;

	public static function foundation() {
		if ( null !== self::$foundation ) { return self::$foundation; }
		require_once TACA_DIR . 'includes/agent-foundation/agent-foundation.php';
		$f = new \TirtaSadewa\AgentFoundation\Foundation( array(
			'plugin_slug'    => 'tirtasadewa-ai-content-assistant',
			'plugin_name'    => 'TirtaSadewa AI Content Assistant',
			'version'        => TACA_VERSION,
			'rest_namespace' => 'taca/v1',
			'table_prefix'   => 'taca_agentf_',
			'option_prefix'  => 'taca_agentf_',
			'menu_parent'    => TACA_Audit::SLUG,
			'rate_limit_per_minute' => 60,
			'lease_seconds'  => 300,
			'max_attempts'   => 3,
		) );

		$f->register_action( 'status.read', array(
			'scope' => 'read',
			'description' => 'Baca status plugin: AI terkonfigurasi (bool), hitungan artikel per status, antrean terjadwal. Tanpa endpoint/model/key.',
			'input_schema' => array( 'type' => 'object', 'properties' => new stdClass() ),
			'output_schema' => array( 'type' => 'object' ),
			'handler' => static function ( array $input, array $context ) {
				$counts = wp_count_posts( 'post' );
				return array(
					'plugin' => 'tirtasadewa-ai-content-assistant',
					'version' => TACA_VERSION,
					'ai_configured' => (bool) TACA_AI_Client::configured(),
					'posts' => array(
						'publish' => (int) ( $counts->publish ?? 0 ),
						'draft' => (int) ( $counts->draft ?? 0 ),
						'future' => (int) ( $counts->future ?? 0 ),
						'pending' => (int) ( $counts->pending ?? 0 ),
					),
					'scheduled_queue' => count( (array) TACA_Schedule::queue_rows() ),
				);
			},
		) );

		$f->register_action( 'articles.list', array(
			'scope' => 'read',
			'description' => 'Daftar artikel (tanpa isi): id, judul, status, tanggal, slug, kata kunci fokus.',
			'input_schema' => array(
				'type' => 'object',
				'properties' => array(
					'status' => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'future', 'pending' ) ),
					'limit' => array( 'type' => 'integer' ),
				),
			),
			'output_schema' => array( 'type' => 'object' ),
			'handler' => static function ( array $input, array $context ) {
				$status = sanitize_key( (string) ( $input['status'] ?? 'draft' ) );
				if ( ! in_array( $status, array( 'publish', 'draft', 'future', 'pending' ), true ) ) { $status = 'draft'; }
				$posts = get_posts( array(
					'post_type' => 'post', 'post_status' => $status,
					'posts_per_page' => max( 1, min( 50, (int) ( $input['limit'] ?? 20 ) ) ),
					'orderby' => 'date', 'order' => 'DESC',
				) );
				$out = array();
				foreach ( $posts as $p ) {
					$out[] = array(
						'id' => (int) $p->ID, 'title' => (string) $p->post_title,
						'status' => (string) $p->post_status, 'date' => (string) $p->post_date,
						'slug' => (string) $p->post_name,
						'focus_keyword' => (string) get_post_meta( $p->ID, '_taca_focus_keyword', true ),
						'agent_source' => (string) get_post_meta( $p->ID, '_taca_agent_source', true ),
					);
				}
				return array( 'articles' => $out );
			},
		) );

		$f->register_action( 'article.draft.create', array(
			'scope' => 'write',
			'description' => 'Buat draf artikel dari agent. Selalu status draft; publish wajib pengajuan article.publish + persetujuan manusia.',
			'input_schema' => array(
				'type' => 'object',
				'required' => array( 'title', 'content' ),
				'properties' => array(
					'title' => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
					'focus_keyword' => array( 'type' => 'string' ),
					'meta_description' => array( 'type' => 'string' ),
					'category_id' => array( 'type' => 'integer' ),
				),
			),
			'output_schema' => array( 'type' => 'object' ),
			'handler' => static function ( array $input, array $context ) {
				$title = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
				$content = wp_kses_post( (string) ( $input['content'] ?? '' ) );
				if ( '' === $title || '' === trim( wp_strip_all_tags( $content ) ) ) {
					return new WP_Error( 'taca_agentf_empty', 'title dan content wajib.', array( 'status' => 400 ) );
				}
				$owner = isset( $context['token_owner_id'] ) ? (int) $context['token_owner_id'] : 0;
				$post_id = wp_insert_post( array(
					'post_type' => 'post',
					'post_status' => 'draft',
					'post_title' => $title,
					'post_content' => $content,
					'post_author' => $owner > 0 ? $owner : self::default_author(),
					'post_category' => ! empty( $input['category_id'] ) ? array( (int) $input['category_id'] ) : array(),
				), true );
				if ( is_wp_error( $post_id ) ) { return $post_id; }
				$kw = sanitize_text_field( (string) ( $input['focus_keyword'] ?? '' ) );
				if ( '' !== $kw ) { update_post_meta( $post_id, '_taca_focus_keyword', $kw ); }
				$meta = sanitize_text_field( (string) ( $input['meta_description'] ?? '' ) );
				if ( '' !== $meta ) { update_post_meta( $post_id, '_taca_meta_description', $meta ); }
				update_post_meta( $post_id, '_taca_agent_source', 'agent-foundation ' . gmdate( 'c' ) );
				$gate = TACA_Schedule::gate( $post_id );
				return array(
					'id' => (int) $post_id, 'status' => 'draft',
					'edit_url' => admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ),
					'seo_gate' => array( 'ok' => ! empty( $gate['ok'] ), 'score' => (int) ( $gate['score'] ?? 0 ), 'fixes' => array_values( (array) ( $gate['fixes'] ?? array() ) ) ),
				);
			},
		) );

		$f->register_action( 'article.publish', array(
			'scope' => 'write',
			'outbound' => true,
			'description' => 'Terbitkan artikel. AKSI KELUAR: wajib persetujuan manusia (atau token scope approve tepercaya) dan tetap lolos gerbang SEO saat dieksekusi.',
			'input_schema' => array(
				'type' => 'object',
				'required' => array( 'post_id' ),
				'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
			),
			'output_schema' => array( 'type' => 'object' ),
			'handler' => static function ( array $input, array $context ) {
				// Hanya jalan SEKALI sesudah approval disetujui.
				$post_id = (int) ( $input['post_id'] ?? 0 );
				$post = get_post( $post_id );
				if ( ! $post || 'post' !== $post->post_type ) {
					return new WP_Error( 'taca_agentf_post', 'Artikel tidak ditemukan.', array( 'status' => 404 ) );
				}
				if ( 'publish' === $post->post_status ) {
					return array( 'id' => $post_id, 'status' => 'publish', 'url' => get_permalink( $post_id ), 'note' => 'Sudah terbit sebelumnya.' );
				}
				$gate = TACA_Schedule::gate( $post_id );
				if ( empty( $gate['ok'] ) ) {
					return new WP_Error( 'taca_agentf_gate', 'Belum lolos gerbang SEO: ' . implode( ' ', array_values( (array) ( $gate['fixes'] ?? array() ) ) ), array( 'status' => 422 ) );
				}
				$r = wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ), true );
				if ( is_wp_error( $r ) ) { return $r; }
				update_post_meta( $post_id, '_taca_agent_published', gmdate( 'c' ) );
				return array( 'id' => $post_id, 'status' => 'publish', 'url' => get_permalink( $post_id ) );
			},
		) );

		self::$foundation = $f;
		return $f;
	}

	private static function default_author() {
		$uid = get_current_user_id();
		if ( $uid > 0 ) { return $uid; }
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		return $admins ? (int) $admins[0] : 1;
	}

	public static function init() {
		self::foundation()->init();
	}
}
