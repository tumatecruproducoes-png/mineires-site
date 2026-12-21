<?php
/**
 * Rodapé — apenas as redes sociais do autor.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

$lu_social = lu_social_links();
?>

<footer class="lu-footer" id="lu-footer">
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
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
