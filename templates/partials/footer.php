<?php
/** Footer bersama template custom (postingan + arsip). */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$taca_foot_cats = get_categories( array( 'number' => 8, 'hide_empty' => true ) );
?>
<footer class="taca-tpl-footer">
	<div class="taca-tpl-wrap">
		<strong><?php bloginfo( 'name' ); ?></strong>
		<?php $taca_desc = get_bloginfo( 'description' ); if ( $taca_desc ) : ?>
			<p><?php echo esc_html( $taca_desc ); ?></p>
		<?php endif; ?>
		<?php if ( $taca_foot_cats ) : ?>
		<nav class="taca-foot-cats" aria-label="<?php esc_attr_e( 'Kategori', 'tirtasadewa-ai-content-assistant' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Beranda', 'tirtasadewa-ai-content-assistant' ); ?></a>
			<?php foreach ( $taca_foot_cats as $taca_fc ) : ?><a href="<?php echo esc_url( get_category_link( $taca_fc ) ); ?>"><?php echo esc_html( $taca_fc->name ); ?></a><?php endforeach; ?>
		</nav>
		<?php endif; ?>
		<p class="taca-tpl-copyright">© <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?>. <?php esc_html_e( 'Template oleh TirtaSadewa AI Content Assistant.', 'tirtasadewa-ai-content-assistant' ); ?></p>
	</div>
</footer>
<script>
document.addEventListener('click',function(e){var b=e.target.closest('.taca-tpl-copy');if(!b)return;var u=b.getAttribute('data-url');if(navigator.clipboard){navigator.clipboard.writeText(u).then(function(){b.textContent='Tersalin';setTimeout(function(){b.textContent='Salin tautan';},2000);});}});
</script>
<?php wp_footer(); ?>
</body>
</html>
