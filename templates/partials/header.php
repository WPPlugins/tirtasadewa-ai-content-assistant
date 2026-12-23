<?php
/** Header bersama template custom (postingan + arsip). */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$taca_style  = isset( $taca_style ) ? $taca_style : TACA_Template::style();
$taca_latest = isset( $taca_latest ) ? $taca_latest : TACA_Template::latest( 0, 5 );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?><title><?php echo esc_html( wp_get_document_title() ); ?></title>
<?php endif; ?><?php wp_head(); ?>
</head>
<body <?php body_class( 'taca-tpl-body taca-style-' . $taca_style ); ?>>
<?php wp_body_open(); ?>
<a class="taca-skip" href="#taca-main"><?php esc_html_e( 'Lewati ke isi', 'tirtasadewa-ai-content-assistant' ); ?></a>
<header class="taca-tpl-header">
	<div class="taca-tpl-wrap taca-tpl-header-in">
		<a class="taca-tpl-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php if ( has_custom_logo() ) { the_custom_logo(); } ?>
			<span><?php bloginfo( 'name' ); ?></span>
		</a>
		<nav class="taca-tpl-nav" aria-label="<?php esc_attr_e( 'Menu utama', 'tirtasadewa-ai-content-assistant' ); ?>">
			<?php
			if ( has_nav_menu( 'primary' ) ) {
				wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'depth' => 1, 'fallback_cb' => false ) );
			} else {
				echo '<ul><li><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Beranda', 'tirtasadewa-ai-content-assistant' ) . '</a></li></ul>';
			}
			?>
		</nav>
		<form class="taca-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label class="taca-sr" for="taca-search-input"><?php esc_html_e( 'Cari artikel', 'tirtasadewa-ai-content-assistant' ); ?></label>
			<input id="taca-search-input" type="search" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Cari artikel…', 'tirtasadewa-ai-content-assistant' ); ?>">
			<button type="submit" aria-label="<?php esc_attr_e( 'Cari', 'tirtasadewa-ai-content-assistant' ); ?>">⌕</button>
		</form>
	</div>
</header>

<?php if ( 'portal' === $taca_style ) : ?>
<div class="taca-portal-topbar"><div class="taca-tpl-wrap taca-portal-topbar-in">
<span class="taca-portal-live"><?php esc_html_e( 'TERKINI', 'tirtasadewa-ai-content-assistant' ); ?></span>
<?php if ( $taca_latest ) : ?><a href="<?php echo esc_url( get_permalink( $taca_latest[0] ) ); ?>"><?php echo esc_html( get_the_title( $taca_latest[0] ) ); ?></a><?php endif; ?>
<span class="taca-portal-date"><?php echo esc_html( wp_date( 'l, j F Y' ) ); ?></span>
</div></div>
<?php $taca_allcats = get_categories( array( 'number' => 8, 'hide_empty' => true ) ); if ( $taca_allcats ) : ?>
<nav class="taca-portal-cats" aria-label="<?php esc_attr_e( 'Kategori berita', 'tirtasadewa-ai-content-assistant' ); ?>"><div class="taca-tpl-wrap taca-portal-cats-in">
<?php foreach ( $taca_allcats as $taca_c ) : ?><a href="<?php echo esc_url( get_category_link( $taca_c ) ); ?>"><?php echo esc_html( $taca_c->name ); ?></a><?php endforeach; ?>
</div></nav>
<?php endif; endif; ?>
