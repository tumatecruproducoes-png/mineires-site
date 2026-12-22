<?php
/**
 * Integração com o WooCommerce.
 *
 * A loja tem UM produto: a página de loja redireciona direto para o livro,
 * a sidebar é removida e a página de produto ganha layout de duas colunas.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

if ( ! lu_has_woo() ) {
	return;
}

/* -------------------------------------------------------------------------
 * 1. Wrappers e limpeza
 * ---------------------------------------------------------------------- */

remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );

// Loja de um produto só: o breadcrumb ("Home / Sem categoria / ...") e a linha de categoria só poluem.
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );

/** Disponibilidade sem a quantidade em estoque ("50 em estoque" não ajuda quem compra). */
function lu_availability_text( $text, $product ) {
	if ( $product && $product->is_in_stock() && ! $product->is_on_backorder() ) {
		return __( 'Disponível', 'livro-unico' );
	}
	return $text;
}
add_filter( 'woocommerce_get_availability_text', 'lu_availability_text', 10, 2 );

function lu_woo_wrapper_start() {
	echo '<main id="content" class="lu-wrap lu-section lu-section--tight">';
}
add_action( 'woocommerce_before_main_content', 'lu_woo_wrapper_start', 10 );

function lu_woo_wrapper_end() {
	echo '</main>';
}
add_action( 'woocommerce_after_main_content', 'lu_woo_wrapper_end', 10 );

/** Classe do grid na página do produto. */
function lu_product_class( $classes ) {
	if ( is_product() && is_main_query() ) {
		$classes[] = 'lu-product';
	}
	return $classes;
}
add_filter( 'post_class', 'lu_product_class' );

/* -------------------------------------------------------------------------
 * 2. Loja de produto único
 * ---------------------------------------------------------------------- */

/**
 * A loja tem um produto só: manda o visitante direto para ele.
 * Para desativar: add_filter( 'lu_redirect_shop', '__return_false' );
 */
function lu_redirect_shop_to_product() {
	if ( is_admin() || ! apply_filters( 'lu_redirect_shop', true ) ) {
		return;
	}

	if ( ! is_shop() && ! is_product_category() && ! is_product_tag() ) {
		return;
	}

	$product = lu_get_book();

	if ( $product ) {
		wp_safe_redirect( get_permalink( $product->get_id() ), 302 );
		exit;
	}
}
add_action( 'template_redirect', 'lu_redirect_shop_to_product' );

/* -------------------------------------------------------------------------
 * 3. Página do produto
 * ---------------------------------------------------------------------- */

/** Lista de garantias abaixo do botão de compra. */
function lu_product_trust() {
	$items = array(
		'truck'  => lu_get_option( 'lu_strip_1', __( 'Envio para todo o Brasil', 'livro-unico' ) ),
		'shield' => lu_get_option( 'lu_strip_2', __( 'Pagamento seguro', 'livro-unico' ) ),
		'star'   => lu_get_option( 'lu_strip_3', '' ),
	);

	echo '<ul class="lu-product__trust">';
	foreach ( $items as $icon => $text ) {
		if ( ! $text ) {
			continue;
		}
		echo '<li>' . lu_icon( $icon, false ) . '<span>' . esc_html( $text ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}


	echo '</ul>';
}
add_action( 'woocommerce_single_product_summary', 'lu_product_trust', 45 );

/** Textos mais diretos nos botões. */
function lu_add_to_cart_text( $text, $product = null ) {
	return __( 'Comprar agora', 'livro-unico' );
}
add_filter( 'woocommerce_product_single_add_to_cart_text', 'lu_add_to_cart_text', 10, 2 );

/**
 * Loja de um produto só: "Comprar agora" já leva ao pagamento (sem passar pelo carrinho).
 * Para voltar ao comportamento normal: add_filter( 'lu_buy_now', '__return_false' );
 */
function lu_buy_now_redirect( $url ) {
	if ( ! apply_filters( 'lu_buy_now', true ) || wp_doing_ajax() ) {
		return $url;
	}
	return wc_get_checkout_url();
}
add_filter( 'woocommerce_add_to_cart_redirect', 'lu_buy_now_redirect' );

/* -------------------------------------------------------------------------
 * 4. Carrinho no cabeçalho
 * ---------------------------------------------------------------------- */

function lu_cart_count_fragment( $fragments ) {
	ob_start();
	lu_cart_count_markup();
	$fragments['span.lu-cart-link__count'] = ob_get_clean();
	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'lu_cart_count_fragment' );

function lu_cart_count_markup() {
	$count = ( WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0;
	printf(
		'<span class="lu-cart-link__count" data-count="%1$d">%1$d</span>',
		absint( $count )
	);
}

/* -------------------------------------------------------------------------
 * 5. Ajustes gerais
 * ---------------------------------------------------------------------- */

/**
 * Remove só o CSS de grade/layout do WooCommerce — o visual vem do tema.
 * O CSS geral continua carregado (galeria, lightbox, ícones).
 */
function lu_woo_styles( $styles ) {
	unset( $styles['woocommerce-layout'] );
	unset( $styles['woocommerce-smallscreen'] );
	return $styles;
}
add_filter( 'woocommerce_enqueue_styles', 'lu_woo_styles' );

/**
 * Fora da loja (home, formulários, textos), o visitante não precisa do CSS nem dos
 * scripts do WooCommerce. O de origem do pedido fica: ele registra de onde a visita veio.
 */
function lu_woo_so_na_loja() {
	if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() || ! apply_filters( 'lu_woo_leve', true ) ) {
		return;
	}

	$post = is_singular() ? get_post() : null;

	// Página com bloco ou atalho da loja no texto continua com tudo.
	if ( $post && preg_match( '/<!-- wp:woocommerce\/|\[(products?|woocommerce_|add_to_cart|sale_products|featured_products|recent_products|best_selling)/', (string) $post->post_content ) ) {
		return;
	}

	wp_dequeue_style( 'woocommerce-general' );
	wp_dequeue_script( 'wc-add-to-cart' );
	wp_dequeue_script( 'woocommerce' );
}
add_action( 'wp_enqueue_scripts', 'lu_woo_so_na_loja', 99 );

/** Volta para a home, e não para a loja, no botão "continuar comprando". */
function lu_continue_shopping_url( $url ) {
	return home_url( '/' );
}
add_filter( 'woocommerce_continue_shopping_redirect', 'lu_continue_shopping_url' );

/** Esconde a contagem de resultados e a ordenação (só há um produto). */
remove_action( 'woocommerce_before_shop_loop', 'woocommerce_result_count', 20 );
remove_action( 'woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30 );

/** Miolo do carrinho vazio: leva de volta ao livro. */
function lu_empty_cart_button() {
	$product = lu_get_book();
	if ( $product ) {
		printf(
			'<p class="return-to-shop"><a class="lu-btn" href="%s">%s</a></p>',
			esc_url( get_permalink( $product->get_id() ) ),
			esc_html__( 'Ver o livro', 'livro-unico' )
		);
	}
}
add_action( 'woocommerce_cart_is_empty', 'lu_empty_cart_button', 20 );
