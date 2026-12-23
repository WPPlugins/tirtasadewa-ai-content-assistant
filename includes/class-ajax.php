<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class TACA_Ajax {
	public static function init() {
		add_action( 'wp_ajax_taca_generate', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_taca_apply', array( __CLASS__, 'apply' ) );
	}
	private static function guard( $post_id ) {
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) { wp_send_json_error( array( 'message' => __( 'You cannot edit this post.', 'tirtasadewa-ai-content-assistant' ) ), 403 ); }
		if ( ! $post_id && ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tirtasadewa-ai-content-assistant' ) ), 403 ); }
	}
	private static function tasks() {
		return array( 'titles', 'meta', 'excerpt', 'alt', 'slug', 'analysis', 'longtail', 'toc', 'faq', 'links', 'readability', 'social' );
	}
	public static function handle() {
		check_ajax_referer( 'taca_generate', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		self::guard( $post_id );
		if ( ! in_array( $task, self::tasks(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown task.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		$local = self::local( $task, $title, $content, $keyword, $post_id );
		$empty = '' === trim( (string) $local['result'] ) && empty( $local['data'] );
		if ( $empty ) {
			wp_send_json_error( array( 'message' => __( 'Add a title or some content first, then try again.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		// Full AI: SEMUA tugas dihasilkan AI endpoint pengguna bila diatur.
		// Lokal statis hanya fallback jujur berlabel.
		if ( ! TACA_AI_Client::configured() ) {
			wp_send_json_success( array( 'source' => 'local', 'task' => $task, 'result' => $local['result'], 'data' => $local['data'], 'note' => __( 'Fallback lokal statis — AI belum diatur. Isi endpoint + API key Anda di Pengaturan untuk hasil full AI.', 'tirtasadewa-ai-content-assistant' ) ) );
		}
		$ai = TACA_AI_Client::complete( 'You are an expert SEO copywriter. Reply with the requested text only, no markdown. Respect every character limit strictly.', self::prompt( $task, $title, $content, $keyword ) );
		if ( is_wp_error( $ai ) ) {
			wp_send_json_success( array( 'source' => 'local', 'task' => $task, 'result' => $local['result'], 'data' => $local['data'], 'note' => __( 'Fallback lokal statis — AI gagal: ', 'tirtasadewa-ai-content-assistant' ) . $ai->get_error_message() ) );
		}
		// Enforce limits on AI output too.
		$data = $local['data'];
		if ( 'meta' === $task ) { $ai = mb_substr( $ai, 0, 150 ); $data = array( 'chars' => mb_strlen( $ai ), 'target' => 150 ); }
		if ( 'slug' === $task ) { $ai = sanitize_title( strtok( $ai, "\n" ) ); $data = array( 'slug' => $ai, 'url' => home_url( '/' . $ai . '/' ) ); }
		if ( 'alt' === $task ) { $lines = array_values( array_filter( array_map( 'trim', explode( "\n", $ai ) ) ) ); $data = array( 'alt' => mb_substr( $lines[0] ?? $ai, 0, 125 ), 'caption' => $lines[1] ?? '', 'filename' => $data['filename'] ?? '' ); $ai = $data['alt']; }
		if ( 'longtail' === $task ) { $lines = array_values( array_filter( array_map( static function ( $l ) { return trim( preg_replace( '/^\s*(?:[-*\d.)]+)\s*/', '', $l ) ); }, explode( "\n", $ai ) ) ) ); $data = array_map( static function ( $l ) { return array( 'text' => $l, 'intent' => 'AI', 'score' => 0 ); }, array_slice( $lines, 0, 10 ) ); $ai = implode( "\n", wp_list_pluck( $data, 'text' ) ); }
		if ( 'social' === $task ) { $data = array( 'social' => $ai ); }
		if ( 'titles' === $task ) {
			$lines = array_filter( array_map( 'trim', explode( "\n", $ai ) ) );
			$ai = implode( "\n", array_map( static function ( $l ) { return mb_substr( preg_replace( '/^\s*(?:[-*\d.)]+)\s*/', '', $l ), 0, 50 ); }, $lines ) );
		}
		wp_send_json_success( array( 'source' => 'ai', 'task' => $task, 'result' => $ai, 'data' => $data ) );
	}
	public static function apply() {
		check_ajax_referer( 'taca_generate', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$value = isset( $_POST['value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['value'] ) ) : '';
		$extra = isset( $_POST['extra'] ) ? sanitize_textarea_field( wp_unslash( $_POST['extra'] ) ) : '';
		self::guard( $post_id );
		if ( ! $post_id ) { wp_send_json_error( array( 'message' => __( 'Save the post as a draft first, then apply.', 'tirtasadewa-ai-content-assistant' ) ), 400 ); }
		switch ( $task ) {
			case 'meta':
				update_post_meta( $post_id, '_taca_meta_description', mb_substr( $value, 0, 300 ) );
				$msg = __( 'Meta description saved. It will be output in the page head.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'alt':
				$thumb = get_post_thumbnail_id( $post_id );
				if ( ! $thumb ) { wp_send_json_error( array( 'message' => __( 'This post has no featured image yet.', 'tirtasadewa-ai-content-assistant' ) ), 400 ); }
				update_post_meta( $thumb, '_wp_attachment_image_alt', $value );
				if ( '' !== $extra ) { wp_update_post( array( 'ID' => $thumb, 'post_excerpt' => $extra ) ); }
				$msg = __( 'Alt text and caption saved to the featured image.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'excerpt':
				wp_update_post( array( 'ID' => $post_id, 'post_excerpt' => $value ) );
				$msg = __( 'Excerpt saved.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'titles':
				wp_update_post( array( 'ID' => $post_id, 'post_title' => mb_substr( $value, 0, 50 ) ) );
				$msg = __( 'Title saved.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'slug':
				$slug = sanitize_title( $value );
				if ( '' === $slug ) { wp_send_json_error( array( 'message' => __( 'Nothing to apply.', 'tirtasadewa-ai-content-assistant' ) ), 400 ); }
				wp_update_post( array( 'ID' => $post_id, 'post_name' => $slug ) );
				$msg = __( 'Slug saved.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'social':
				$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $value ) ) ) );
				if ( ! empty( $lines[1] ) ) { update_post_meta( $post_id, '_taca_meta_description', mb_substr( $lines[1], 0, 300 ) ); }
				update_post_meta( $post_id, '_taca_social_meta', '1' );
				$msg = __( 'Meta sosial disimpan (deskripsi dari baris kedua) dan diaktifkan untuk post ini.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'keyword':
				update_post_meta( $post_id, '_taca_focus_keyword', $value );
				$msg = __( 'Focus keyword saved for this post.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'toc':
				$post = get_post( $post_id );
				$toc = TACA_SEO::toc_html( $post->post_content );
				if ( '' === $toc ) { wp_send_json_error( array( 'message' => __( 'Add at least two H2/H3 headings first.', 'tirtasadewa-ai-content-assistant' ) ), 400 ); }
				$content = TACA_SEO::add_heading_ids( $post->post_content );
				if ( false === strpos( $content, 'taca-toc' ) ) { $content = $toc . "\n" . $content; }
				wp_update_post( array( 'ID' => $post_id, 'post_content' => $content ) );
				$msg = __( 'Table of contents inserted at the top of the article.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'faq':
				update_post_meta( $post_id, '_taca_faq_schema', '1' );
				$msg = __( 'FAQ schema diaktifkan untuk post ini. JSON-LD FAQPage tampil di head sesudah post terbit.', 'tirtasadewa-ai-content-assistant' );
				break;
			case 'internal_link':
				$target_id = absint( $value );
				$target = $target_id ? get_post( $target_id ) : null;
				if ( ! $target || 'publish' !== $target->post_status || $target_id === $post_id ) {
					wp_send_json_error( array( 'message' => __( 'Post tujuan tidak valid.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
				}
				$post = get_post( $post_id );
				$url = get_permalink( $target );
				if ( false !== strpos( (string) $post->post_content, $url ) ) {
					wp_send_json_error( array( 'message' => __( 'Tautan itu sudah ada di isi artikel.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
				}
				$anchor = '' !== trim( $extra ) ? $extra : get_the_title( $target );
				/* translators: %s: linked post anchor text. */
				$para = '<p>' . sprintf( __( 'Baca juga: %s', 'tirtasadewa-ai-content-assistant' ), '<a href="' . esc_url( $url ) . '">' . esc_html( $anchor ) . '</a>' ) . '</p>';
				wp_update_post( array( 'ID' => $post_id, 'post_content' => $post->post_content . "\n" . $para ) );
				$msg = __( 'Internal link disisipkan di akhir artikel. Muat ulang editor untuk melihatnya.', 'tirtasadewa-ai-content-assistant' );
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Unknown task.', 'tirtasadewa-ai-content-assistant' ) ), 400 );
		}
		wp_send_json_success( array( 'message' => $msg ) );
	}
	private static function local( $task, $title, $content, $keyword, $post_id ) {
		switch ( $task ) {
			case 'titles':
				$data = TACA_SEO::titles( $title, $content, $keyword );
				return array( 'result' => implode( "\n", wp_list_pluck( $data, 'text' ) ), 'data' => $data );
			case 'meta':
				$meta = TACA_SEO::meta( $title, $content, $keyword );
				return array( 'result' => $meta, 'data' => array( 'chars' => mb_strlen( $meta ), 'target' => 150 ) );
			case 'excerpt':
				return array( 'result' => TACA_Local_Engine::excerpt( $content ), 'data' => array() );
			case 'alt':
				$file = '';
				if ( $post_id ) { $thumb = get_post_thumbnail_id( $post_id ); if ( $thumb ) { $file = basename( (string) get_attached_file( $thumb ) ); } }
				$data = TACA_SEO::image_text( $title, $content, $keyword, $file );
				return array( 'result' => $data['alt'], 'data' => $data );
			case 'slug':
				$kw = TACA_SEO::focus_keyword( $keyword, $title, $content );
				$slug = TACA_SEO::slug( $title, $kw );
				return array( 'result' => $slug, 'data' => array( 'slug' => $slug, 'url' => home_url( '/' . $slug . '/' ) ) );
			case 'analysis':
				$data = TACA_SEO::analyze( $title, $content, $keyword, $post_id );
				/* translators: %d: SEO score. */
				return array( 'result' => sprintf( __( 'SEO score %d/100', 'tirtasadewa-ai-content-assistant' ), $data['score'] ), 'data' => $data );
			case 'longtail':
				$data = TACA_SEO::longtail( $keyword, $title, $content );
				return array( 'result' => implode( "\n", wp_list_pluck( $data, 'text' ) ), 'data' => $data );
			case 'toc':
				$headings = TACA_SEO::headings( $content );
				return array( 'result' => TACA_SEO::toc_html( $content ), 'data' => array( 'headings' => $headings ) );
			case 'faq':
				$items = TACA_Pro::faq_items( $content );
				/* translators: %d: FAQ pair count. */
				return array( 'result' => sprintf( __( '%d pasangan tanya-jawab ditemukan', 'tirtasadewa-ai-content-assistant' ), count( $items ) ), 'data' => array( 'items' => $items, 'enabled' => $post_id ? TACA_Pro::faq_enabled( $post_id ) : false ) );
			case 'links':
				$data = TACA_Pro::internal_links( $post_id, $title, $content, $keyword );
				/* translators: %d: suggestion count. */
				return array( 'result' => sprintf( __( '%d saran internal link', 'tirtasadewa-ai-content-assistant' ), count( $data ) ), 'data' => $data );
			case 'social':
				$meta = TACA_SEO::meta( $title, $content, $keyword );
				$txt = $title . "\n" . $meta;
				return array( 'result' => $txt, 'data' => array( 'social' => $txt ) );
			case 'readability':
				$data = TACA_Pro::readability( $content );
				if ( ! $data ) { return array( 'result' => '', 'data' => array() ); }
				/* translators: 1: readability score, 2: label. */
				return array( 'result' => sprintf( __( 'Skor keterbacaan %1$d/100 — %2$s', 'tirtasadewa-ai-content-assistant' ), $data['score'], $data['label'] ), 'data' => $data );
			default:
				return array( 'result' => '', 'data' => array() );
		}
	}
	private static function prompt( $task, $title, $content, $keyword ) {
		$text = mb_substr( TACA_Local_Engine::plain( $content ), 0, 6000 );
		$kw = TACA_SEO::focus_keyword( $keyword, $title, $content );
		$map = array(
			'titles' => 'Give 5 compelling SEO title ideas, one per line, EACH at most 50 characters, focus keyword near the start. No numbering.',
			'meta' => 'Write one SEO meta description of 145-150 characters including the focus keyword naturally, with a soft call to action.',
			'excerpt' => 'Write a concise excerpt of about 30 words including the focus keyword naturally.',
			'alt' => "Write image SEO text in exactly 2 lines: line 1 alt text at most 125 characters including the focus keyword once; line 2 a short natural caption. No labels.",
			'slug' => 'Write ONE short SEO URL slug (lowercase words separated by hyphens, includes focus keyword, max 6 words). Output the slug only.',
			'analysis' => 'Analyze this article for SEO. Output: first line "Skor AI: N/100", then 5-8 bullet lines each starting "- " with a concrete fix (title, meta, keyword placement, headings, internal links, image alt, readability). Be specific to this content, do not invent search-volume data.',
			'longtail' => 'Give 10 long-tail keyword ideas with low competition intent related to the focus keyword, one per line, no numbering, no scores.',
			'toc' => 'Suggest an improved table-of-contents structure: list H2/H3 headings (prefix H2: or H3:) in logical order for this article, keeping existing good headings and adding missing ones.',
			'faq' => 'Write 5 FAQ pairs people would ask about this topic, based only on the content. Format each as "Q: ..." line then "A: ..." line.',
			'links' => 'Suggest internal-link anchor texts and where in the article to place them: 5 lines, each "anchor text -> section/topic it should link to". Only suggest topics plausibly on the same site.',
			'readability' => 'Assess readability: first line "Skor AI: N/100", then bullet lines "- " naming long/complex sentences to split and simpler wording suggestions, specific to this content.',
			'social' => "Write social meta in exactly 2 lines: line 1 Open Graph title at most 60 characters; line 2 Open Graph/Twitter description 120-150 characters with focus keyword. No labels.",
		);
		$ask = isset( $map[ $task ] ) ? $map[ $task ] : $map['excerpt'];
		return $ask . "\nFocus keyword: " . $kw . "\nTitle: " . $title . "\nContent: " . $text;
	}
}
