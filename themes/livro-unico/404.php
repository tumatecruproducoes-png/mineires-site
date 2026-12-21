<?php
/**
 * Página não encontrada.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();

$lu_book = lu_book_data();
?>

<main id="content" class="lu-wrap lu-404">
	<p class="lu-404__code">404</p>
	<h1><?php esc_html_e( 'Esta página não existe', 'livro-unico' ); ?></h1>
	<p class="lu-lead" style="max-width:34rem;margin:0 auto 2rem">
		<?php esc_html_e( 'Mas o livro continua aqui, esperando por você.', 'livro-unico' ); ?>
	</p>

	<p>
		<a class="lu-btn" href="<?php echo esc_url( $lu_book['exists'] ? $lu_book['url'] : home_url( '/' ) ); ?>">
			<?php echo $lu_book['exists'] ? esc_html__( 'Ver o livro', 'livro-unico' ) : esc_html__( 'Voltar para a home', 'livro-unico' ); ?>
		</a>
	</p>

	<div style="margin-top:2.5rem"><?php get_search_form(); ?></div>
</main>

<?php
get_footer();
