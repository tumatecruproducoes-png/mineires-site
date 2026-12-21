<?php
/**
 * Listagem padrão (blog, arquivos e busca).
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>

<main id="content">

	<div class="lu-wrap lu-page-header">
		<?php if ( is_search() ) : ?>
			<p class="lu-eyebrow"><?php esc_html_e( 'Busca', 'livro-unico' ); ?></p>
			<h1 class="lu-page-header__title"><?php echo esc_html( get_search_query() ); ?></h1>
		<?php elseif ( is_archive() ) : ?>
			<h1 class="lu-page-header__title"><?php echo esc_html( wp_strip_all_tags( get_the_archive_title() ) ); ?></h1>
			<?php the_archive_description( '<p class="lu-page-header__desc">', '</p>' ); ?>
		<?php else : ?>
			<h1 class="lu-page-header__title"><?php esc_html_e( 'Novidades', 'livro-unico' ); ?></h1>
		<?php endif; ?>
	</div>

	<div class="lu-wrap lu-wrap--narrow lu-section" style="padding-top:0">

		<?php if ( have_posts() ) : ?>
			<div class="lu-posts">
				<?php while ( have_posts() ) : the_post(); ?>
					<article <?php post_class( 'lu-post-card' ); ?>>
						<?php if ( has_post_thumbnail() ) : ?>
							<a class="lu-post-card__thumb" href="<?php the_permalink(); ?>"><?php the_post_thumbnail( 'large' ); ?></a>
						<?php endif; ?>
						<h2 class="lu-post-card__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
						<p class="lu-post-card__meta"><?php echo esc_html( get_the_date() ); ?></p>
						<p><?php echo esc_html( get_the_excerpt() ); ?></p>
						<p><a class="lu-card__more" href="<?php the_permalink(); ?>"><?php esc_html_e( 'Continuar lendo', 'livro-unico' ); ?> <?php lu_icon( 'arrow' ); ?></a></p>
					</article>
				<?php endwhile; ?>
			</div>

			<?php
			the_posts_pagination( array(
				'class'     => 'lu-pagination',
				'mid_size'  => 1,
				'prev_text' => '←',
				'next_text' => '→',
			) );
			?>

		<?php else : ?>
			<p><?php esc_html_e( 'Nada encontrado por aqui.', 'livro-unico' ); ?></p>
			<?php get_search_form(); ?>
		<?php endif; ?>

	</div>

</main>

<?php
get_footer();
