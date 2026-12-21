<?php
/**
 * Post único.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>

<main id="content">
	<?php while ( have_posts() ) : the_post(); ?>

		<div class="lu-wrap lu-page-header">
			<p class="lu-eyebrow"><?php echo esc_html( get_the_date() ); ?></p>
			<h1 class="lu-page-header__title"><?php the_title(); ?></h1>
		</div>

		<?php if ( has_post_thumbnail() ) : ?>
			<div class="lu-wrap" style="margin-bottom:2.5rem">
				<div style="border-radius:10px;overflow:hidden"><?php the_post_thumbnail( 'large' ); ?></div>
			</div>
		<?php endif; ?>

		<div class="lu-wrap lu-wrap--narrow lu-section" style="padding-top:0">
			<article <?php post_class( 'lu-entry-content' ); ?>>
				<?php the_content(); ?>
			</article>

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
