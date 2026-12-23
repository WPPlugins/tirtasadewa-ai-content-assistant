<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Dashboard audit bulk: semua post/halaman dengan meta, excerpt,
 * atau alt gambar kosong, lengkap dengan skor SEO dan tautan edit.
 */
class TACA_Audit {

	const SLUG = 'tirtasadewa-ai-content-assistant-audit';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 ); // menu induk lebih dulu, submenu Pengaturan prioritas 11
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'TirtaSadewa AI Content Assistant', 'tirtasadewa-ai-content-assistant' ),
			__( 'AI Content', 'tirtasadewa-ai-content-assistant' ),
			'edit_posts',
			self::SLUG,
			array( __CLASS__, 'page' ),
			'dashicons-chart-bar',
			58
		);
		add_submenu_page(
			self::SLUG,
			__( 'Audit SEO Bulk', 'tirtasadewa-ai-content-assistant' ),
			__( 'Audit SEO', 'tirtasadewa-ai-content-assistant' ),
			'edit_posts',
			self::SLUG,
			array( __CLASS__, 'page' )
		);
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) { return; }
		wp_enqueue_style( 'taca-editor', TACA_URL . 'assets/editor.css', array(), TACA_VERSION );
	}

	private static function types() {
		return array( 'post', 'page' );
	}

	/** WHERE bersama untuk hitungan ringkasan dan daftar. */
	private static function where_sql( $statuses, $issue, $search, &$params ) {
		global $wpdb;
		$type_ph   = implode( ',', array_fill( 0, count( self::types() ), '%s' ) );
		$status_ph = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$params    = array_merge( self::types(), $statuses );
		$where     = "p.post_type IN ($type_ph) AND p.post_status IN ($status_ph)";
		if ( 'missing_meta' === $issue ) {
			$where .= " AND (m.meta_value IS NULL OR m.meta_value = '')";
		} elseif ( 'missing_excerpt' === $issue ) {
			$where .= " AND p.post_excerpt = ''";
		} elseif ( 'missing_alt' === $issue ) {
			$where .= " AND (th.meta_value IS NULL OR th.meta_value = '' OR alt.meta_value IS NULL OR alt.meta_value = '')";
		}
		if ( '' !== $search ) {
			$where   .= ' AND p.post_title LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		return $where;
	}

	private static function joins_sql() {
		global $wpdb;
		return " LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_taca_meta_description'"
			. " LEFT JOIN {$wpdb->postmeta} th ON th.post_id = p.ID AND th.meta_key = '_thumbnail_id'"
			. " LEFT JOIN {$wpdb->postmeta} alt ON alt.post_id = CAST(th.meta_value AS UNSIGNED) AND alt.meta_key = '_wp_attachment_image_alt'";
	}

	private static function count_where( $statuses, $issue, $search = '' ) {
		global $wpdb;
		$params = array();
		$where  = self::where_sql( $statuses, $issue, $search, $params );
		$sql    = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p" . self::joins_sql() . " WHERE $where";
		// phpcs:ignore WordPress.DB.PreparedSQL -- placeholder dibangun dari daftar tetap, nilai lewat prepare.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
	}

	private static function fetch_ids( $statuses, $issue, $search, $limit, $offset ) {
		global $wpdb;
		$params   = array();
		$where    = self::where_sql( $statuses, $issue, $search, $params );
		$params[] = $limit;
		$params[] = $offset;
		$sql = "SELECT DISTINCT p.ID, p.post_date FROM {$wpdb->posts} p" . self::joins_sql()
			. " WHERE $where ORDER BY p.post_date DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL -- placeholder dibangun dari daftar tetap, nilai lewat prepare.
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );
		return array_map( 'intval', (array) $rows );
	}

	private static function row_data( $post ) {
		$meta    = (string) get_post_meta( $post->ID, '_taca_meta_description', true );
		$thumb   = get_post_thumbnail_id( $post );
		$alt     = $thumb ? (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) : '';
		$keyword = (string) get_post_meta( $post->ID, '_taca_focus_keyword', true );
		$analysis = TACA_SEO::analyze( $post->post_title, $post->post_content, $keyword, $post->ID );
		$issues = array();
		if ( '' === trim( $meta ) ) { $issues[] = __( 'Meta kosong', 'tirtasadewa-ai-content-assistant' ); }
		elseif ( mb_strlen( $meta ) < 120 ) { $issues[] = __( 'Meta terlalu pendek', 'tirtasadewa-ai-content-assistant' ); }
		if ( '' === trim( (string) $post->post_excerpt ) ) { $issues[] = __( 'Excerpt kosong', 'tirtasadewa-ai-content-assistant' ); }
		if ( ! $thumb ) { $issues[] = __( 'Tanpa gambar unggulan', 'tirtasadewa-ai-content-assistant' ); }
		elseif ( '' === trim( $alt ) ) { $issues[] = __( 'Alt gambar kosong', 'tirtasadewa-ai-content-assistant' ); }
		if ( mb_strlen( TACA_SEO::plain( $post->post_title ) ) > 50 ) { $issues[] = __( 'Judul > 50 karakter', 'tirtasadewa-ai-content-assistant' ); }
		if ( $analysis['words'] < 300 ) { $issues[] = __( 'Artikel < 300 kata', 'tirtasadewa-ai-content-assistant' ); }
		return array(
			'meta_chars' => mb_strlen( $meta ),
			'has_excerpt' => '' !== trim( (string) $post->post_excerpt ),
			'has_thumb'  => (bool) $thumb,
			'has_alt'    => '' !== trim( $alt ),
			'score'      => $analysis['score'],
			'words'      => $analysis['words'],
			'issues'     => $issues,
		);
	}

	public static function page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Anda tidak punya izin membuka halaman ini.', 'tirtasadewa-ai-content-assistant' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filter daftar baca-saja.
		$status = isset( $_GET['taca_status'] ) ? sanitize_key( wp_unslash( $_GET['taca_status'] ) ) : 'publish';
		$issue  = isset( $_GET['taca_issue'] ) ? sanitize_key( wp_unslash( $_GET['taca_issue'] ) ) : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		if ( ! in_array( $status, array( 'publish', 'draft', 'all' ), true ) ) { $status = 'publish'; }
		if ( ! in_array( $issue, array( 'all', 'missing_meta', 'missing_excerpt', 'missing_alt', 'low_score' ), true ) ) { $issue = 'all'; }
		$statuses = 'all' === $status ? array( 'publish', 'draft', 'pending' ) : array( $status );
		$per_page = 20;

		$total_pub     = self::count_where( array( 'publish' ), 'all' );
		$missing_meta  = self::count_where( array( 'publish' ), 'missing_meta' );
		$missing_exc   = self::count_where( array( 'publish' ), 'missing_excerpt' );
		$missing_alt   = self::count_where( array( 'publish' ), 'missing_alt' );

		if ( 'low_score' === $issue ) {
			// Skor dihitung per post: saring 200 terbaru, lalu paginasi.
			$ids  = self::fetch_ids( $statuses, 'all', $search, 200, 0 );
			$rows = array();
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( ! $post || ! current_user_can( 'edit_post', $id ) ) { continue; }
				$data = self::row_data( $post );
				if ( $data['score'] < 60 ) { $rows[] = array( $post, $data ); }
			}
			$total = count( $rows );
			$rows  = array_slice( $rows, ( $paged - 1 ) * $per_page, $per_page );
		} else {
			$total = self::count_where( $statuses, $issue, $search );
			$ids   = self::fetch_ids( $statuses, $issue, $search, $per_page, ( $paged - 1 ) * $per_page );
			$rows  = array();
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( ! $post || ! current_user_can( 'edit_post', $id ) ) { continue; }
				$rows[] = array( $post, self::row_data( $post ) );
			}
		}
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );

		$cards = array(
			array( __( 'Post & halaman terbit', 'tirtasadewa-ai-content-assistant' ), $total_pub, 'all' ),
			array( __( 'Meta description kosong', 'tirtasadewa-ai-content-assistant' ), $missing_meta, 'missing_meta' ),
			array( __( 'Excerpt kosong', 'tirtasadewa-ai-content-assistant' ), $missing_exc, 'missing_excerpt' ),
			array( __( 'Alt / gambar unggulan kosong', 'tirtasadewa-ai-content-assistant' ), $missing_alt, 'missing_alt' ),
		);
		?>
		<div class="wrap taca-settings taca-audit">
			<div class="taca-hero">
				<h1><?php esc_html_e( 'Audit SEO Bulk', 'tirtasadewa-ai-content-assistant' ); ?></h1>
				<p><?php esc_html_e( 'Semua post dan halaman dalam satu daftar: meta, excerpt, alt gambar, dan skor SEO 12 cek. Klik Edit untuk memperbaikinya dengan panel AI Content di editor.', 'tirtasadewa-ai-content-assistant' ); ?></p>
			</div>

			<div class="taca-features">
				<?php foreach ( $cards as $c ) : ?>
					<a class="taca-feature taca-audit-card" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'taca_issue' => $c[2], 'taca_status' => 'publish' ), admin_url( 'admin.php' ) ) ); ?>">
						<strong class="taca-audit-num"><?php echo esc_html( number_format_i18n( $c[1] ) ); ?></strong>
						<span><?php echo esc_html( $c[0] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>

			<form method="get" class="taca-audit-filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label><?php esc_html_e( 'Status', 'tirtasadewa-ai-content-assistant' ); ?>
					<select name="taca_status">
						<option value="publish" <?php selected( $status, 'publish' ); ?>><?php esc_html_e( 'Terbit', 'tirtasadewa-ai-content-assistant' ); ?></option>
						<option value="draft" <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Draf', 'tirtasadewa-ai-content-assistant' ); ?></option>
						<option value="all" <?php selected( $status, 'all' ); ?>><?php esc_html_e( 'Semua', 'tirtasadewa-ai-content-assistant' ); ?></option>
					</select>
				</label>
				<label><?php esc_html_e( 'Masalah', 'tirtasadewa-ai-content-assistant' ); ?>
					<select name="taca_issue">
						<option value="all" <?php selected( $issue, 'all' ); ?>><?php esc_html_e( 'Semua', 'tirtasadewa-ai-content-assistant' ); ?></option>
						<option value="missing_meta" <?php selected( $issue, 'missing_meta' ); ?>><?php esc_html_e( 'Meta kosong', 'tirtasadewa-ai-content-assistant' ); ?></option>
						<option value="missing_excerpt" <?php selected( $issue, 'missing_excerpt' ); ?>><?php esc_html_e( 'Excerpt kosong', 'tirtasadewa-ai-content-assistant' ); ?></option>
						<option value="missing_alt" <?php selected( $issue, 'missing_alt' ); ?>><?php esc_html_e( 'Alt / gambar kosong', 'tirtasadewa-ai-content-assistant' ); ?></option>
						<option value="low_score" <?php selected( $issue, 'low_score' ); ?>><?php esc_html_e( 'Skor SEO < 60 (200 terbaru)', 'tirtasadewa-ai-content-assistant' ); ?></option>
					</select>
				</label>
				<label><?php esc_html_e( 'Cari judul', 'tirtasadewa-ai-content-assistant' ); ?>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>">
				</label>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Saring', 'tirtasadewa-ai-content-assistant' ); ?></button>
				<span class="taca-note">
					<?php
					/* translators: %s: total matching posts. */
					printf( esc_html__( '%s post cocok dengan saringan.', 'tirtasadewa-ai-content-assistant' ), esc_html( number_format_i18n( $total ) ) );
					?>
				</span>
			</form>

			<div class="taca-panel taca-audit-panel">
				<table class="widefat striped taca-audit-table">
					<thead><tr>
						<th><?php esc_html_e( 'Judul', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Skor', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Meta', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Excerpt', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Alt gambar', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Kata', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Masalah', 'tirtasadewa-ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Aksi', 'tirtasadewa-ai-content-assistant' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'Tidak ada post yang cocok. Kerja bagus — atau longgarkan saringannya.', 'tirtasadewa-ai-content-assistant' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : list( $post, $d ) = $row; ?>
						<tr>
							<td>
								<strong><a href="<?php echo esc_url( get_edit_post_link( $post ) ); ?>"><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(tanpa judul)', 'tirtasadewa-ai-content-assistant' ) ); ?></a></strong>
								<small class="taca-audit-meta"><?php echo esc_html( get_post_type_object( $post->post_type )->labels->singular_name ); ?> · <?php echo esc_html( get_post_status_object( $post->post_status )->label ); ?> · <?php echo esc_html( get_the_date( 'Y-m-d', $post ) ); ?></small>
							</td>
							<td><span class="taca-score taca-score--<?php echo $d['score'] >= 80 ? 'good' : ( $d['score'] >= 60 ? 'mid' : 'low' ); ?>"><?php echo esc_html( $d['score'] ); ?></span></td>
							<td><?php echo $d['meta_chars'] ? esc_html( $d['meta_chars'] . ' ' . __( 'karakter', 'tirtasadewa-ai-content-assistant' ) ) : '<span class="taca-missing">' . esc_html__( 'Kosong', 'tirtasadewa-ai-content-assistant' ) . '</span>'; ?></td>
							<td><?php echo $d['has_excerpt'] ? esc_html__( 'Ada', 'tirtasadewa-ai-content-assistant' ) : '<span class="taca-missing">' . esc_html__( 'Kosong', 'tirtasadewa-ai-content-assistant' ) . '</span>'; ?></td>
							<td><?php
								if ( ! $d['has_thumb'] ) { echo '<span class="taca-missing">' . esc_html__( 'Tanpa gambar', 'tirtasadewa-ai-content-assistant' ) . '</span>'; }
								elseif ( $d['has_alt'] ) { esc_html_e( 'Ada', 'tirtasadewa-ai-content-assistant' ); }
								else { echo '<span class="taca-missing">' . esc_html__( 'Kosong', 'tirtasadewa-ai-content-assistant' ) . '</span>'; }
							?></td>
							<td><?php echo esc_html( number_format_i18n( $d['words'] ) ); ?></td>
							<td><?php echo $d['issues'] ? esc_html( implode( ' · ', $d['issues'] ) ) : esc_html__( 'Bersih', 'tirtasadewa-ai-content-assistant' ); ?></td>
							<td class="taca-audit-actions">
								<a class="button button-small" href="<?php echo esc_url( get_edit_post_link( $post ) ); ?>"><?php esc_html_e( 'Edit', 'tirtasadewa-ai-content-assistant' ); ?></a>
								<?php if ( 'publish' === $post->post_status ) : ?>
									<a class="button button-small" href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Lihat', 'tirtasadewa-ai-content-assistant' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<h2><?php esc_html_e( 'Antrean terjadwal standar SEO', 'tirtasadewa-ai-content-assistant' ); ?></h2>
			<?php $taca_queue = TACA_Schedule::queue_rows(); ?>
			<?php if ( ! $taca_queue ) : ?>
				<p><?php esc_html_e( 'Belum ada artikel terjadwal lewat plugin ini. Jadwalkan dari panel editor: pilih waktu terbit, klik Cek SEO & jadwalkan.', 'tirtasadewa-ai-content-assistant' ); ?></p>
			<?php else : ?>
			<table class="widefat striped"><thead><tr>
				<th><?php esc_html_e( 'Artikel', 'tirtasadewa-ai-content-assistant' ); ?></th><th><?php esc_html_e( 'Waktu terbit', 'tirtasadewa-ai-content-assistant' ); ?></th>
				<th><?php esc_html_e( 'Status', 'tirtasadewa-ai-content-assistant' ); ?></th><th><?php esc_html_e( 'Skor SEO', 'tirtasadewa-ai-content-assistant' ); ?></th><th><?php esc_html_e( 'Peringatan', 'tirtasadewa-ai-content-assistant' ); ?></th>
			</tr></thead><tbody>
			<?php foreach ( $taca_queue as $row ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( get_edit_post_link( $row['post']->ID ) ); ?>"><?php echo esc_html( get_the_title( $row['post'] ) ); ?></a></td>
					<td><?php echo esc_html( $row['when'] ); ?></td>
					<td><?php echo 'future' === $row['status'] ? esc_html__( 'Terjadwal', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Dibatalkan ke draft', 'tirtasadewa-ai-content-assistant' ); ?></td>
					<td><?php echo esc_html( $row['score'] . '/100' ); ?> <?php echo $row['ok'] ? '✓' : '⚠'; ?></td>
					<td><?php echo $row['warning'] ? esc_html( $row['warning'] ) : '—'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php endif; ?>
			</div>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post( paginate_links( array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $total_pages,
						'prev_text' => __( '‹ Sebelumnya', 'tirtasadewa-ai-content-assistant' ),
						'next_text' => __( 'Berikutnya ›', 'tirtasadewa-ai-content-assistant' ),
					) ) );
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
