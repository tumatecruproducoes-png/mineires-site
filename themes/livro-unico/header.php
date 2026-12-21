<?php
/**
 * Cabeçalho.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

$lu_book = lu_book_data();
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<link rel="profile" href="https://gmpg.org/xfn/11" />
	<?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="skip-link screen-reader-text" href="#content"><?php esc_html_e( 'Pular para o conteúdo', 'livro-unico' ); ?></a>

<header class="lu-header" id="lu-header">
	<div class="lu-wrap lu-header__inner">

		<?php if ( has_custom_logo() ) : ?>
			<div class="lu-brand"><?php the_custom_logo(); ?></div>
		<?php else : ?>
			<a class="lu-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<span>
					<?php bloginfo( 'name' ); ?>
					<?php if ( get_bloginfo( 'description' ) ) : ?>
						<span class="lu-brand__tag"><?php bloginfo( 'description' ); ?></span>
					<?php endif; ?>
				</span>
			</a>
		<?php endif; ?>

		<nav class="lu-nav" id="lu-nav" aria-label="<?php esc_attr_e( 'Menu principal', 'livro-unico' ); ?>">
			<?php
			if ( has_nav_menu( 'primary' ) ) {
				wp_nav_menu( array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'lu-nav__list',
					'depth'          => 2,
				) );
			} else {
				lu_fallback_menu();
			}
			?>

			<?php if ( $lu_book['exists'] ) : ?>
				<a class="lu-btn lu-btn--sm" href="<?php echo esc_url( $lu_book['url'] ); ?>">
					<?php echo esc_html( lu_get_option( 'lu_cta_label', __( 'Comprar o livro', 'livro-unico' ) ) ); ?>
				</a>
			<?php endif; ?>
		</nav>

		<div class="lu-header__actions">
			<?php if ( lu_has_woo() ) : ?>
				<a class="lu-cart-link" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="<?php esc_attr_e( 'Ver carrinho', 'livro-unico' ); ?>">
					<?php lu_icon( 'cart' ); ?>
					<?php lu_cart_count_markup(); ?>
				</a>
			<?php endif; ?>

			<button class="lu-burger" type="button" aria-expanded="false" aria-controls="lu-nav" aria-label="<?php esc_attr_e( 'Abrir menu', 'livro-unico' ); ?>">
				<span></span><span></span><span></span>
			</button>
		</div>

	</div>
</header>
