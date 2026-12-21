<?php
/**
 * Seção "Sobre o autor".
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

$photo   = lu_get_option( 'lu_author_photo', '' );
$name    = lu_get_option( 'lu_author_name', '' );
$role    = lu_get_option( 'lu_author_role', '' );
$bio     = lu_get_option( 'lu_author_bio', '' );
$quote   = lu_get_option( 'lu_author_quote', '' );
$eyebrow = lu_get_option( 'lu_author_eyebrow', __( 'Sobre o autor', 'livro-unico' ) );
$social  = lu_social_links();

if ( ! $name && ! $bio ) {
	return;
}
?>

<section class="lu-section lu-section--alt" id="autor">
	<div class="lu-wrap lu-author__grid lu-reveal">

		<div class="lu-author__photo">
			<?php if ( $photo ) : ?>
				<img src="<?php echo esc_url( $photo ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy" />
			<?php endif; ?>
		</div>

		<div class="lu-author__text">
			<?php if ( $eyebrow ) : ?>
				<p class="lu-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
			<?php endif; ?>

			<h2 class="lu-author__name"><?php echo esc_html( $name ); ?></h2>

			<?php if ( $role ) : ?>
				<p class="lu-author__role"><?php echo esc_html( $role ); ?></p>
			<?php endif; ?>

			<div class="lu-author__bio">
				<?php echo wpautop( wp_kses_post( $bio ) ); ?>
			</div>

			<?php if ( $quote ) : ?>
				<p class="lu-author__quote"><?php echo esc_html( $quote ); ?></p>
			<?php endif; ?>

			<?php if ( $social ) : ?>
				<ul class="lu-social lu-social--light lu-author__links">
					<?php foreach ( $social as $key => $net ) : ?>
						<li>
							<a href="<?php echo esc_url( $net['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $net['label'] ); ?>">
								<?php lu_icon( $key ); ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>

	</div>
</section>
