<?php
/**
 * Home: capa do livro + sobre o autor. Nada mais.
 * As demais funções (vender, lote, corrigir e enviar expressão)
 * ficam só no menu principal.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>

<main id="content">

	<?php get_template_part( 'template-parts/hero' ); ?>

	<?php
	// Conteúdo livre: se a home for uma página estática com texto,
	// ele aparece entre a capa e a seção do autor.
	if ( is_page() && have_posts() ) :
		while ( have_posts() ) :
			the_post();
			$lu_content = trim( get_the_content() );

			if ( $lu_content ) :
				?>
				<section class="lu-section lu-section--tight">
					<div class="lu-wrap lu-wrap--narrow lu-entry-content lu-reveal">
						<?php the_content(); ?>
					</div>
				</section>
				<?php
			endif;
		endwhile;
		rewind_posts();
	endif;
	?>

	<?php get_template_part( 'template-parts/author' ); ?>

</main>

<?php
get_footer();
