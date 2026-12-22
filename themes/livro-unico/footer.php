<?php
/**
 * Rodapé — apenas as redes sociais do autor.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

$lu_social = lu_social_links();
?>

<?php $lu_book = lu_book_data(); ?>

<?php if ( is_front_page() && $lu_book['exists'] && $lu_book['in_stock'] ) : ?>
	<?php // Barra de compra: no celular, aparece quando o botão do topo sai da tela. ?>
	<div class="lu-buybar" id="lu-buybar">
		<a class="lu-btn" href="<?php echo esc_url( $lu_book['url'] ); ?>">
			<span><?php echo esc_html( lu_get_option( 'lu_cta_label', __( 'Comprar o livro', 'livro-unico' ) ) ); ?></span>
			<?php if ( $lu_book['price_html'] ) : ?>
				<span class="lu-btn__price"><?php echo wp_kses_post( $lu_book['price_html'] ); ?></span>
			<?php endif; ?>
		</a>
	</div>
<?php endif; ?>

<footer class="lu-footer<?php echo $lu_social ? '' : ' lu-footer--plain'; ?>" id="lu-footer">
	<div class="lu-wrap">
		<?php if ( $lu_social ) : ?>
			<ul class="lu-social">
				<?php foreach ( $lu_social as $lu_key => $lu_net ) : ?>
					<li>
						<a href="<?php echo esc_url( $lu_net['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $lu_net['label'] ); ?>" title="<?php echo esc_attr( $lu_net['label'] ); ?>">
							<?php lu_icon( $lu_key ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="lu-footer__copy">&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
