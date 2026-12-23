<?php
/**
 * Template arsip utuh satu tampilan — beranda, kategori, tag, penulis,
 * arsip tanggal, dan pencarian mengikuti gaya pilihan (lima gaya).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$taca_style   = TACA_Template::style();
$taca_latest  = TACA_Template::latest( 0, 5 );
$taca_heading = TACA_Template::archive_heading();
$taca_cats    = get_categories( array( 'number' => 12, 'hide_empty' => true ) );
$taca_posts   = array();
while ( have_posts() ) { the_post(); $taca_posts[] = $GLOBALS['post']; }
$taca_found   = isset( $GLOBALS['wp_query'] ) ? (int) $GLOBALS['wp_query']->found_posts : count( $taca_posts );
$taca_paged   = max( 1, (int) get_query_var( 'paged' ) );
$taca_featured = ( is_home() && 1 === $taca_paged && $taca_posts
	&& in_array( $taca_style, array( 'portal', 'majalah', 'blog' ), true ) ) ? $taca_posts[0] : null;
$taca_rest    = $taca_featured ? array_slice( $taca_posts, 1 ) : $taca_posts;

/** Satu kartu/Baris artikel arsip. */
$taca_card = static function ( $p, $variant = 'grid', $eager = false ) {
	$cats = get_the_category( $p->ID );
	?>
	<article class="taca-arch-card taca-arch-card--<?php echo esc_attr( $variant ); ?>">
		<?php if ( has_post_thumbnail( $p ) ) : ?>
		<a class="taca-arch-thumb" href="<?php echo esc_url( get_permalink( $p ) ); ?>" tabindex="-1" aria-hidden="true">
			<?php echo get_the_post_thumbnail( $p, 'featured' === $variant ? 'large' : 'medium', array(
				'loading' => $eager ? 'eager' : 'lazy', 'decoding' => 'async',
				'fetchpriority' => $eager ? 'high' : 'auto',
				'alt' => esc_attr( get_the_title( $p ) ),
			) ); ?>
		</a>
		<?php endif; ?>
		<div class="taca-arch-card-in">
			<?php if ( $cats ) : ?><div class="taca-tpl-cats"><?php foreach ( array_slice( $cats, 0, 2 ) as $c ) : ?><a href="<?php echo esc_url( get_category_link( $c ) ); ?>"><?php echo esc_html( $c->name ); ?></a><?php endforeach; ?></div><?php endif; ?>
			<h2 class="taca-arch-title"><a href="<?php echo esc_url( get_permalink( $p ) ); ?>"><?php echo esc_html( get_the_title( $p ) ); ?></a></h2>
			<p class="taca-arch-excerpt"><?php echo esc_html( TACA_Template::excerpt( $p, 'featured' === $variant ? 34 : 22 ) ); ?></p>
			<p class="taca-arch-meta">
				<?php echo esc_html( get_the_author_meta( 'display_name', $p->post_author ) ); ?> ·
				<time datetime="<?php echo esc_attr( get_the_date( 'c', $p ) ); ?>"><?php echo esc_html( get_the_date( '', $p ) ); ?></time> ·
				<?php printf( esc_html__( '%d menit baca', 'tirtasadewa-ai-content-assistant' ), (int) TACA_Template::reading_minutes( $p ) ); ?>
			</p>
		</div>
	</article>
	<?php
};

include TACA_DIR . 'templates/partials/header.php';
?>
<main class="taca-tpl-main taca-arch" id="taca-main">
	<div class="taca-arch-layout">
		<div class="taca-arch-main">
			<header class="taca-arch-hero">
				<nav class="taca-tpl-crumb" aria-label="Breadcrumb">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Beranda', 'tirtasadewa-ai-content-assistant' ); ?></a>
					<?php if ( ! is_home() ) : ?><span aria-hidden="true">›</span><span><?php echo esc_html( $taca_heading['kicker'] ); ?></span><?php endif; ?>
				</nav>
				<span class="taca-arch-kicker"><?php echo esc_html( $taca_heading['kicker'] ); ?></span>
				<h1 class="taca-arch-h1"><?php echo esc_html( $taca_heading['title'] ); ?></h1>
				<?php if ( '' !== trim( (string) $taca_heading['desc'] ) ) : ?><p class="taca-arch-desc"><?php echo esc_html( $taca_heading['desc'] ); ?></p><?php endif; ?>
				<p class="taca-arch-count"><?php
					/* translators: %s: jumlah artikel. */
					printf( esc_html__( '%s artikel', 'tirtasadewa-ai-content-assistant' ), esc_html( number_format_i18n( $taca_found ) ) );
				?></p>
				<?php if ( in_array( $taca_style, array( 'majalah', 'blog', 'docs' ), true ) && $taca_cats ) : ?>
				<nav class="taca-arch-chips" aria-label="<?php esc_attr_e( 'Kategori', 'tirtasadewa-ai-content-assistant' ); ?>">
					<?php foreach ( array_slice( $taca_cats, 0, 8 ) as $c ) : ?><a href="<?php echo esc_url( get_category_link( $c ) ); ?>"><?php echo esc_html( $c->name ); ?></a><?php endforeach; ?>
				</nav>
				<?php endif; ?>
			</header>

			<?php if ( $taca_posts ) : ?>
				<?php if ( $taca_featured ) { $taca_card( $taca_featured, 'featured', true ); } ?>
				<?php if ( $taca_rest ) : ?>
				<div class="taca-arch-list">
					<?php foreach ( $taca_rest as $i => $p ) {
						$variant = in_array( $taca_style, array( 'wiki', 'docs' ), true ) ? 'row' : 'grid';
						$taca_card( $p, $variant, ! $taca_featured && 0 === $i );
					} ?>
				</div>
				<?php endif; ?>
				<nav class="taca-pagination" aria-label="<?php esc_attr_e( 'Halaman artikel', 'tirtasadewa-ai-content-assistant' ); ?>">
					<?php echo wp_kses_post( paginate_links( array(
						'prev_text' => '← ' . __( 'Sebelumnya', 'tirtasadewa-ai-content-assistant' ),
						'next_text' => __( 'Berikutnya', 'tirtasadewa-ai-content-assistant' ) . ' →',
						'mid_size'  => 2,
					) ) ); ?>
				</nav>
			<?php else : ?>
				<section class="taca-arch-empty">
					<h2><?php esc_html_e( 'Belum ada artikel di sini', 'tirtasadewa-ai-content-assistant' ); ?></h2>
					<p><?php echo is_search()
						? esc_html__( 'Tidak ada hasil untuk kata kunci itu. Coba kata lain, atau jelajahi artikel terbaru di bawah.', 'tirtasadewa-ai-content-assistant' )
						: esc_html__( 'Artikel pertama akan tampil di sini begitu diterbitkan.', 'tirtasadewa-ai-content-assistant' ); ?></p>
					<form class="taca-search taca-search--big" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
						<label class="taca-sr" for="taca-empty-search"><?php esc_html_e( 'Cari artikel', 'tirtasadewa-ai-content-assistant' ); ?></label>
						<input id="taca-empty-search" type="search" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Cari artikel…', 'tirtasadewa-ai-content-assistant' ); ?>">
						<button type="submit"><?php esc_html_e( 'Cari', 'tirtasadewa-ai-content-assistant' ); ?></button>
					</form>
					<?php if ( $taca_latest ) : ?><div class="taca-arch-list"><?php foreach ( $taca_latest as $p ) { $taca_card( $p, 'grid' ); } ?></div><?php endif; ?>
				</section>
			<?php endif; ?>
		</div>

		<?php if ( in_array( $taca_style, array( 'portal', 'wiki', 'docs' ), true ) ) : ?>
		<aside class="taca-sidebar taca-arch-side">
			<?php if ( 'portal' === $taca_style && $taca_latest ) : ?>
			<section class="taca-side-box taca-popular"><h2><?php esc_html_e( 'Terpopuler', 'tirtasadewa-ai-content-assistant' ); ?></h2><ol>
			<?php foreach ( $taca_latest as $i => $lp ) : ?><li><span class="taca-pop-num"><?php echo (int) $i + 1; ?></span><a href="<?php echo esc_url( get_permalink( $lp ) ); ?>"><?php echo esc_html( get_the_title( $lp ) ); ?></a></li><?php endforeach; ?>
			</ol></section>
			<section class="taca-side-box taca-latest"><h2><?php esc_html_e( 'Berita Terbaru', 'tirtasadewa-ai-content-assistant' ); ?></h2>
			<?php foreach ( $taca_latest as $lp ) : ?><article class="taca-latest-item"><a href="<?php echo esc_url( get_permalink( $lp ) ); ?>"><?php if ( has_post_thumbnail( $lp ) ) { echo get_the_post_thumbnail( $lp, 'thumbnail', array( 'loading' => 'lazy', 'decoding' => 'async', 'alt' => '' ) ); } ?><span><strong><?php echo esc_html( get_the_title( $lp ) ); ?></strong><time datetime="<?php echo esc_attr( get_the_date( 'c', $lp ) ); ?>"><?php echo esc_html( get_the_date( '', $lp ) ); ?></time></span></a></article><?php endforeach; ?>
			</section>
			<?php endif; ?>
			<?php if ( $taca_cats ) : ?>
			<nav class="taca-side-box taca-side-cats" aria-label="<?php esc_attr_e( 'Kategori', 'tirtasadewa-ai-content-assistant' ); ?>">
				<h2><?php echo 'docs' === $taca_style ? esc_html__( 'Bab Panduan', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Kategori', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<ul><?php foreach ( $taca_cats as $c ) : ?><li><a href="<?php echo esc_url( get_category_link( $c ) ); ?>"><?php echo esc_html( $c->name ); ?></a><span><?php echo (int) $c->count; ?></span></li><?php endforeach; ?></ul>
			</nav>
			<?php endif; ?>
			<?php if ( in_array( $taca_style, array( 'wiki', 'docs' ), true ) && $taca_latest ) : ?>
			<nav class="taca-side-box taca-docs-nav" aria-label="<?php esc_attr_e( 'Artikel terbaru', 'tirtasadewa-ai-content-assistant' ); ?>">
				<h2><?php echo 'wiki' === $taca_style ? esc_html__( 'Artikel Terbaru', 'tirtasadewa-ai-content-assistant' ) : esc_html__( 'Panduan Lain', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<ul><?php foreach ( $taca_latest as $lp ) : ?><li><a href="<?php echo esc_url( get_permalink( $lp ) ); ?>"><?php echo esc_html( get_the_title( $lp ) ); ?></a></li><?php endforeach; ?></ul>
			</nav>
			<?php endif; ?>
		</aside>
		<?php endif; ?>
	</div>
</main>
<?php include TACA_DIR . 'templates/partials/footer.php'; ?>
