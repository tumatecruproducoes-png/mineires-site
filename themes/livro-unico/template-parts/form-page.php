<?php
/**
 * Estrutura das páginas com formulário.
 *
 * @package LivroUnico
 *
 * @var array $args ['type' => vender|lote|corrigir|enviar]
 */

defined( 'ABSPATH' ) || exit;

$type = isset( $args['type'] ) ? $args['type'] : '';
$form = lu_get_form( $type );

if ( ! $form ) {
	return;
}

$book = lu_book_data();
?>

<main id="content">

	<div class="lu-wrap lu-page-header">
		<p class="lu-eyebrow"><?php echo esc_html( $form['eyebrow'] ); ?></p>
		<h1 class="lu-page-header__title"><?php the_title(); ?></h1>
		<p class="lu-page-header__desc"><?php echo esc_html( $form['intro'] ); ?></p>
	</div>

	<div class="lu-wrap lu-section lu-section--tight" style="padding-top:0" id="form">
		<div class="lu-form-layout">

			<div class="lu-reveal">
				<?php
				// Conteúdo livre da página, se o autor escrever algo no editor.
				while ( have_posts() ) :
					the_post();
					$content = trim( get_the_content() );
					if ( $content ) {
						echo '<div class="lu-entry-content" style="margin-bottom:2rem">';
						the_content();
						echo '</div>';
					}
				endwhile;

				lu_render_form( $type );
				?>
			</div>

			<aside class="lu-aside lu-reveal">

				<?php if ( ! empty( $form['aside'] ) ) : ?>
					<div class="lu-aside__box">
						<h3><?php esc_html_e( 'Como funciona', 'livro-unico' ); ?></h3>
						<ul class="lu-aside__list">
							<?php foreach ( $form['aside'] as $item ) : ?>
								<li><?php lu_icon( 'check' ); ?><span><?php echo esc_html( $item ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<?php if ( $book['exists'] ) : ?>
					<div class="lu-aside__box">
						<h3><?php esc_html_e( 'O livro', 'livro-unico' ); ?></h3>
						<a class="lu-aside__book" href="<?php echo esc_url( $book['url'] ); ?>">
							<?php echo wp_kses_post( $book['cover'] ); ?>
							<span>
								<strong><?php echo esc_html( $book['title'] ); ?></strong>
								<span><?php echo wp_kses_post( $book['price_html'] ); ?></span>
							</span>
						</a>
						<p style="margin-top:1.1rem">
							<a class="lu-btn lu-btn--sm lu-btn--block" href="<?php echo esc_url( $book['url'] ); ?>">
								<?php echo esc_html( lu_get_option( 'lu_cta_label', __( 'Comprar o livro', 'livro-unico' ) ) ); ?>
							</a>
						</p>
					</div>
				<?php endif; ?>

				<?php
				$mail = lu_get_option( 'lu_form_email', '' );
				if ( $mail ) :
					?>
					<div class="lu-aside__box">
						<h3><?php esc_html_e( 'Prefere falar direto?', 'livro-unico' ); ?></h3>
						<ul class="lu-aside__list">
							<li>
								<?php lu_icon( 'mail' ); ?>
								<a href="mailto:<?php echo esc_attr( $mail ); ?>"><?php echo esc_html( $mail ); ?></a>
							</li>
							<li><?php lu_icon( 'clock' ); ?><span><?php esc_html_e( 'Resposta em até 2 dias úteis', 'livro-unico' ); ?></span></li>
						</ul>
					</div>
				<?php endif; ?>

			</aside>

		</div>
	</div>

</main>
