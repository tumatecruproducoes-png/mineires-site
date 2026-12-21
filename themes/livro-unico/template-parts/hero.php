<?php
/**
 * Herói da home: capa do livro + preço + botão comprar.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

$book     = lu_book_data();
$eyebrow  = lu_get_option( 'lu_hero_eyebrow', '' );
$cta      = lu_get_option( 'lu_cta_label', __( 'Comprar o livro', 'livro-unico' ) );
$badge    = $book['on_sale'] ? __( 'Oferta', 'livro-unico' ) : lu_get_option( 'lu_book_badge', '' );
?>

<section class="lu-hero">
	<div class="lu-wrap lu-hero__grid">

		<div class="lu-hero__content lu-reveal">

			<?php if ( $eyebrow ) : ?>
				<p class="lu-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
			<?php endif; ?>

			<h1 class="lu-hero__title"><?php echo esc_html( $book['title'] ); ?></h1>

			<?php if ( $book['subtitle'] ) : ?>
				<p class="lu-hero__subtitle"><?php echo esc_html( $book['subtitle'] ); ?></p>
			<?php endif; ?>

			<?php if ( $book['exists'] ) : ?>
				<p class="lu-hero__stock <?php echo $book['in_stock'] ? '' : 'is-out'; ?>">
					<?php echo $book['in_stock'] ? esc_html__( 'Disponível — envio imediato', 'livro-unico' ) : esc_html__( 'Temporariamente esgotado', 'livro-unico' ); ?>
				</p>
			<?php endif; ?>

			<?php if ( $book['excerpt'] ) : ?>
				<p class="lu-hero__excerpt"><?php echo esc_html( wp_trim_words( $book['excerpt'], 46 ) ); ?></p>
			<?php endif; ?>

			<div class="lu-hero__cta">
				<a class="lu-btn" href="<?php echo esc_url( $book['url'] ); ?>">
					<span><?php echo esc_html( $cta ); ?></span>
					<?php if ( $book['price_html'] ) : ?>
						<span class="lu-btn__price"><?php echo wp_kses_post( $book['price_html'] ); ?></span>
					<?php endif; ?>
				</a>

			</div>


		</div>

		<a class="lu-book lu-reveal" href="<?php echo esc_url( $book['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Ver a página de compra de %s', 'livro-unico' ), $book['title'] ) ); ?>">
			<div class="lu-book__inner">
				<div class="lu-book__pages" aria-hidden="true"></div>
				<div class="lu-book__cover">
					<?php
					if ( $book['cover'] ) {
						echo wp_kses_post( $book['cover'] );
					} else {
						echo '<span class="lu-book__placeholder"></span>';
					}
					?>
				</div>
				<span class="lu-book__shadow" aria-hidden="true"></span>
			</div>
			<?php if ( $badge ) : ?>
				<span class="lu-book__badge <?php echo $book['on_sale'] ? 'lu-book__badge--sale' : ''; ?>"><?php echo esc_html( $badge ); ?></span>
			<?php endif; ?>
			<span class="lu-book__hint"><?php esc_html_e( 'Clique na capa para comprar', 'livro-unico' ); ?></span>
		</a>

	</div>
</section>

