<?php
/**
 * Formulário de busca.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;
?>
<form role="search" method="get" class="lu-search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label class="screen-reader-text" for="lu-s"><?php esc_html_e( 'Buscar no site', 'livro-unico' ); ?></label>
	<input type="search" id="lu-s" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Buscar…', 'livro-unico' ); ?>" />
	<button type="submit" class="lu-btn lu-btn--sm"><?php esc_html_e( 'Buscar', 'livro-unico' ); ?></button>
</form>
