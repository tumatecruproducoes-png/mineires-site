<?php
/**
 * Página padrão.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>

<main id="content">
	<?php while ( have_posts() ) : the_post(); ?>

		<div class="lu-wrap lu-page-header">
			<h1 class="lu-page-header__title"><?php the_title(); ?></h1>
			<?php if ( has_excerpt() ) : ?>
				<p class="lu-page-header__desc"><?php echo esc_html( get_the_excerpt() ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( has_post_thumbnail() ) : ?>
			<div class="lu-wrap" style="margin-bottom:2.5rem">
				<div style="border-radius:10px;overflow:hidden"><?php the_post_thumbnail( 'large' ); ?></div>
			</div>
		<?php endif; ?>

		<?php // Carrinho, pagamento e conta usam a largura do site; texto corrido fica na coluna estreita. ?>
		<div class="lu-wrap<?php echo ( lu_has_woo() && ( is_cart() || is_checkout() || is_account_page() ) ) ? '' : ' lu-wrap--narrow'; ?> lu-section" style="padding-top:0">
			<div class="lu-entry-content">
				<?php
				the_content();
				wp_link_pages( array( 'before' => '<nav class="lu-pagination">', 'after' => '</nav>' ) );
				?>
			</div>

			<?php
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</div>

	<?php endwhile; ?>
</main>

<?php
get_footer();
