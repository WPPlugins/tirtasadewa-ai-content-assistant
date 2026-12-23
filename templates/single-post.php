<?php
/**
 * Template custom semua single post — TirtaSadewa AI Content Assistant.
 * Bukan tampilan bawaan theme: header, hero, isi, daftar isi, FAQ,
 * artikel terkait, bagikan, dan footer dari plugin ini.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$post = get_queried_object();
if ( ! $post instanceof WP_Post ) { $post = get_post(); }
if ( ! $post ) { return; }

list( $taca_content, $taca_toc ) = TACA_Template::content_with_toc( $post );
$taca_cats    = get_the_category( $post->ID );
$taca_tags    = get_the_tags( $post->ID );
$taca_url     = get_permalink( $post );
$taca_title   = get_the_title( $post );
$taca_faq     = ( class_exists( 'TACA_Pro' ) && TACA_Pro::faq_enabled( $post->ID ) )
	? TACA_Pro::faq_items( $post->post_content ) : array();
$taca_related = TACA_Template::related( $post );
$taca_style   = TACA_Template::style();
$taca_latest  = TACA_Template::latest( $post->ID, 5 );
$taca_refs    = 'wiki' === $taca_style ? TACA_Template::references( $post->post_content ) : array();
$taca_author_name = get_the_author_meta( 'display_name', $post->post_author );
$taca_author_bio  = get_the_author_meta( 'description', $post->post_author );
$taca_prev = get_previous_post(); $taca_next = get_next_post();
$taca_share   = array(
	'WhatsApp' => 'https://wa.me/?text=' . rawurlencode( $taca_title . ' ' . $taca_url ),
	'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $taca_url ),
	'X'        => 'https://twitter.com/intent/tweet?text=' . rawurlencode( $taca_title ) . '&url=' . rawurlencode( $taca_url ),
	'Telegram' => 'https://t.me/share/url?url=' . rawurlencode( $taca_url ) . '&text=' . rawurlencode( $taca_title ),
);
include TACA_DIR . 'templates/partials/header.php';
?>
<main class="taca-tpl-main" id="taca-main">
	<div class="taca-layout">
	<article class="taca-tpl-article" itemscope itemtype="https://schema.org/Article">
		<div class="taca-tpl-wrap">
			<nav class="taca-tpl-crumb" aria-label="Breadcrumb">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Beranda', 'tirtasadewa-ai-content-assistant' ); ?></a>
				<?php if ( $taca_cats ) : ?>
					<span aria-hidden="true">›</span>
					<a href="<?php echo esc_url( get_category_link( $taca_cats[0] ) ); ?>"><?php echo esc_html( $taca_cats[0]->name ); ?></a>
				<?php endif; ?>
			</nav>

			<?php if ( $taca_cats ) : ?>
				<div class="taca-tpl-cats">
					<?php foreach ( $taca_cats as $taca_cat ) : ?>
						<a href="<?php echo esc_url( get_category_link( $taca_cat ) ); ?>"><?php echo esc_html( $taca_cat->name ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<h1 class="taca-tpl-title" itemprop="headline"><?php echo esc_html( $taca_title ); ?></h1>

			<div class="taca-tpl-meta">
				<?php echo get_avatar( $post->post_author, 44, '', '', array( 'class' => 'taca-tpl-avatar' ) ); ?>
				<div>
					<span class="taca-tpl-author" itemprop="author"><?php $taca_author = get_the_author_meta( 'display_name', $post->post_author ); echo esc_html( $taca_author ? $taca_author : get_bloginfo( 'name' ) ); ?></span>
					<span class="taca-tpl-date">
						<time datetime="<?php echo esc_attr( get_the_date( 'c', $post ) ); ?>" itemprop="datePublished"><?php echo esc_html( get_the_date( '', $post ) ); ?></time>
						· <?php
						/* translators: %d: minutes. */
						printf( esc_html__( '%d menit baca', 'tirtasadewa-ai-content-assistant' ), (int) TACA_Template::reading_minutes( $post ) );
						?>
					</span>
				</div>
			</div>
		</div>

		<?php if ( has_post_thumbnail( $post ) ) : ?>
			<figure class="taca-tpl-hero">
				<?php echo get_the_post_thumbnail( $post, 'large', array( 'itemprop' => 'image', 'fetchpriority' => 'high', 'decoding' => 'async' ) ); ?>
				<?php $taca_cap = get_the_post_thumbnail_caption( $post ); if ( $taca_cap ) : ?>
					<figcaption><?php echo esc_html( $taca_cap ); ?></figcaption>
				<?php endif; ?>
			</figure>
		<?php endif; ?>

		<div class="taca-tpl-wrap">
			<?php if ( count( $taca_toc ) >= 2 ) : ?>
				<nav class="taca-tpl-toc" aria-label="<?php esc_attr_e( 'Daftar isi', 'tirtasadewa-ai-content-assistant' ); ?>">
					<strong><?php esc_html_e( 'Daftar isi', 'tirtasadewa-ai-content-assistant' ); ?></strong>
					<ol>
						<?php foreach ( $taca_toc as $taca_item ) : ?>
							<li class="taca-tpl-toc-<?php echo (int) $taca_item['level']; ?>">
								<a href="#<?php echo esc_attr( $taca_item['id'] ); ?>"><?php echo esc_html( $taca_item['text'] ); ?></a>
							</li>
						<?php endforeach; ?>
					</ol>
				</nav>
			<?php endif; ?>

			<?php if ( 'wiki' === $taca_style ) : ?>
			<aside class="taca-infobox" aria-label="<?php esc_attr_e( 'Kotak fakta', 'tirtasadewa-ai-content-assistant' ); ?>">
				<div class="taca-infobox-title"><?php echo esc_html( $taca_title ); ?></div>
				<?php if ( has_post_thumbnail( $post ) ) : ?><figure><?php echo get_the_post_thumbnail( $post, 'medium', array( 'loading' => 'lazy', 'decoding' => 'async' ) ); ?><?php $taca_cap2 = get_the_post_thumbnail_caption( $post ); if ( $taca_cap2 ) : ?><figcaption><?php echo esc_html( $taca_cap2 ); ?></figcaption><?php endif; ?></figure><?php endif; ?>
				<table>
				<?php if ( $taca_cats ) : ?><tr><th><?php esc_html_e( 'Kategori', 'tirtasadewa-ai-content-assistant' ); ?></th><td><?php echo esc_html( implode( ', ', wp_list_pluck( $taca_cats, 'name' ) ) ); ?></td></tr><?php endif; ?>
				<tr><th><?php esc_html_e( 'Penulis', 'tirtasadewa-ai-content-assistant' ); ?></th><td><?php echo esc_html( $taca_author_name ? $taca_author_name : get_bloginfo( 'name' ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Terbit', 'tirtasadewa-ai-content-assistant' ); ?></th><td><?php echo esc_html( get_the_date( '', $post ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Diperbarui', 'tirtasadewa-ai-content-assistant' ); ?></th><td><?php echo esc_html( get_the_modified_date( '', $post ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Waktu baca', 'tirtasadewa-ai-content-assistant' ); ?></th><td><?php printf( esc_html__( '%d menit', 'tirtasadewa-ai-content-assistant' ), (int) TACA_Template::reading_minutes( $post ) ); ?></td></tr>
				<?php if ( $taca_tags ) : ?><tr><th><?php esc_html_e( 'Topik', 'tirtasadewa-ai-content-assistant' ); ?></th><td><?php echo esc_html( implode( ', ', wp_list_pluck( $taca_tags, 'name' ) ) ); ?></td></tr><?php endif; ?>
				</table>
			</aside>
			<?php endif; ?>

			<div class="taca-tpl-content" itemprop="articleBody">
				<?php echo $taca_content; // phpcs:ignore WordPress.Security.EscapeOutput -- isi post lewat the_content. ?>
			</div>

			<?php if ( $taca_tags ) : ?>
				<div class="taca-tpl-tags">
					<?php foreach ( $taca_tags as $taca_tag ) : ?>
						<a href="<?php echo esc_url( get_tag_link( $taca_tag ) ); ?>">#<?php echo esc_html( $taca_tag->name ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="taca-tpl-share">
				<span><?php esc_html_e( 'Bagikan:', 'tirtasadewa-ai-content-assistant' ); ?></span>
				<?php foreach ( $taca_share as $taca_name => $taca_link ) : ?>
					<a href="<?php echo esc_url( $taca_link ); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html( $taca_name ); ?></a>
				<?php endforeach; ?>
				<button type="button" class="taca-tpl-copy" data-url="<?php echo esc_attr( $taca_url ); ?>"><?php esc_html_e( 'Salin tautan', 'tirtasadewa-ai-content-assistant' ); ?></button>
			</div>

			<?php if ( $taca_faq ) : ?>
				<section class="taca-tpl-faq">
					<h2><?php esc_html_e( 'Pertanyaan yang sering diajukan', 'tirtasadewa-ai-content-assistant' ); ?></h2>
					<?php foreach ( $taca_faq as $taca_qa ) : ?>
						<details>
							<summary><?php echo esc_html( $taca_qa['question'] ); ?></summary>
							<p><?php echo esc_html( $taca_qa['answer'] ); ?></p>
						</details>
					<?php endforeach; ?>
				</section>
			<?php endif; ?>
			<?php if ( $taca_refs ) : ?>
			<section class="taca-refs"><h2><?php esc_html_e( 'Referensi', 'tirtasadewa-ai-content-assistant' ); ?></h2><ol>
			<?php foreach ( $taca_refs as $taca_ref ) : ?><li><a href="<?php echo esc_url( $taca_ref['url'] ); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html( $taca_ref['text'] ); ?></a> <span>(<?php echo esc_html( $taca_ref['host'] ); ?>)</span></li><?php endforeach; ?>
			</ol></section>
			<?php endif; ?>

			<?php if ( in_array( $taca_style, array( 'blog', 'portal', 'majalah' ), true ) ) : ?>
			<aside class="taca-authorbox">
				<?php echo get_avatar( $post->post_author, 72, '', '', array( 'class' => 'taca-authorbox-avatar', 'loading' => 'lazy' ) ); ?>
				<div><span class="taca-authorbox-label"><?php esc_html_e( 'Ditulis oleh', 'tirtasadewa-ai-content-assistant' ); ?></span>
				<strong><?php echo esc_html( $taca_author_name ? $taca_author_name : get_bloginfo( 'name' ) ); ?></strong>
				<?php if ( $taca_author_bio ) : ?><p><?php echo esc_html( $taca_author_bio ); ?></p><?php endif; ?>
				<a href="<?php echo esc_url( get_author_posts_url( $post->post_author ) ); ?>"><?php esc_html_e( 'Lihat semua tulisan', 'tirtasadewa-ai-content-assistant' ); ?> →</a></div>
			</aside>
			<?php endif; ?>

			<?php if ( $taca_prev || $taca_next ) : ?>
			<nav class="taca-prevnext" aria-label="<?php esc_attr_e( 'Artikel sebelum dan sesudah', 'tirtasadewa-ai-content-assistant' ); ?>">
				<?php if ( $taca_prev ) : ?><a class="taca-pn taca-pn-prev" href="<?php echo esc_url( get_permalink( $taca_prev ) ); ?>"><span>← <?php esc_html_e( 'Sebelumnya', 'tirtasadewa-ai-content-assistant' ); ?></span><strong><?php echo esc_html( get_the_title( $taca_prev ) ); ?></strong></a><?php endif; ?>
				<?php if ( $taca_next ) : ?><a class="taca-pn taca-pn-next" href="<?php echo esc_url( get_permalink( $taca_next ) ); ?>"><span><?php esc_html_e( 'Berikutnya', 'tirtasadewa-ai-content-assistant' ); ?> →</span><strong><?php echo esc_html( get_the_title( $taca_next ) ); ?></strong></a><?php endif; ?>
			</nav>
			<?php endif; ?>
		</div>
	</article>

	<?php if ( in_array( $taca_style, array( 'portal', 'wiki', 'docs' ), true ) ) : ?>
	<aside class="taca-sidebar">
		<?php if ( count( $taca_toc ) >= 2 && in_array( $taca_style, array( 'wiki', 'docs' ), true ) ) : ?>
		<nav class="taca-side-toc" aria-label="<?php esc_attr_e( 'Di halaman ini', 'tirtasadewa-ai-content-assistant' ); ?>">
			<strong><?php esc_html_e( 'Di halaman ini', 'tirtasadewa-ai-content-assistant' ); ?></strong>
			<ol><?php foreach ( $taca_toc as $taca_item ) : ?><li class="taca-tpl-toc-<?php echo (int) $taca_item['level']; ?>"><a href="#<?php echo esc_attr( $taca_item['id'] ); ?>"><?php echo esc_html( $taca_item['text'] ); ?></a></li><?php endforeach; ?></ol>
		</nav>
		<?php endif; ?>
		<?php if ( 'portal' === $taca_style && $taca_latest ) : ?>
		<section class="taca-side-box taca-popular"><h2><?php esc_html_e( 'Terpopuler', 'tirtasadewa-ai-content-assistant' ); ?></h2><ol>
		<?php foreach ( $taca_latest as $taca_i => $taca_lp ) : ?><li><span class="taca-pop-num"><?php echo (int) $taca_i + 1; ?></span><a href="<?php echo esc_url( get_permalink( $taca_lp ) ); ?>"><?php echo esc_html( get_the_title( $taca_lp ) ); ?></a></li><?php endforeach; ?>
		</ol></section>
		<section class="taca-side-box taca-latest"><h2><?php esc_html_e( 'Berita Terbaru', 'tirtasadewa-ai-content-assistant' ); ?></h2>
		<?php foreach ( $taca_latest as $taca_lp ) : ?><article class="taca-latest-item"><a href="<?php echo esc_url( get_permalink( $taca_lp ) ); ?>"><?php if ( has_post_thumbnail( $taca_lp ) ) { echo get_the_post_thumbnail( $taca_lp, 'thumbnail', array( 'loading' => 'lazy', 'decoding' => 'async' ) ); } ?><span><strong><?php echo esc_html( get_the_title( $taca_lp ) ); ?></strong><time datetime="<?php echo esc_attr( get_the_date( 'c', $taca_lp ) ); ?>"><?php echo esc_html( get_the_date( '', $taca_lp ) ); ?></time></span></a></article><?php endforeach; ?>
		</section>
		<?php endif; ?>
		<?php if ( 'docs' === $taca_style && $taca_latest ) : ?>
		<nav class="taca-side-box taca-docs-nav" aria-label="<?php esc_attr_e( 'Panduan lain', 'tirtasadewa-ai-content-assistant' ); ?>"><h2><?php esc_html_e( 'Panduan Lain', 'tirtasadewa-ai-content-assistant' ); ?></h2><ul>
		<?php foreach ( $taca_latest as $taca_lp ) : ?><li><a href="<?php echo esc_url( get_permalink( $taca_lp ) ); ?>"><?php echo esc_html( get_the_title( $taca_lp ) ); ?></a></li><?php endforeach; ?>
		</ul></nav>
		<?php endif; ?>
	</aside>
	<?php endif; ?>
	</div><!-- .taca-layout -->

	<?php if ( $taca_related ) : ?>
		<section class="taca-tpl-related">
			<div class="taca-tpl-wrap">
				<h2><?php esc_html_e( 'Artikel terkait', 'tirtasadewa-ai-content-assistant' ); ?></h2>
				<div class="taca-tpl-grid">
					<?php foreach ( $taca_related as $taca_rel ) : ?>
						<article class="taca-tpl-card">
							<a href="<?php echo esc_url( get_permalink( $taca_rel ) ); ?>">
								<?php if ( has_post_thumbnail( $taca_rel ) ) { echo get_the_post_thumbnail( $taca_rel, 'medium', array( 'loading' => 'lazy', 'decoding' => 'async' ) ); } ?>
								<h3><?php echo esc_html( get_the_title( $taca_rel ) ); ?></h3>
								<time datetime="<?php echo esc_attr( get_the_date( 'c', $taca_rel ) ); ?>"><?php echo esc_html( get_the_date( '', $taca_rel ) ); ?></time>
							</a>
						</article>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>
</main>

<?php include TACA_DIR . 'templates/partials/footer.php'; ?>
