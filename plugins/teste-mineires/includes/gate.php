<?php
/**
 * A trava da compra no WooCommerce.
 *
 * O produto protegido só fica comprável para quem tem uma aprovação
 * válida. A trava vale na página do produto, no link direto de
 * "adicionar ao carrinho", no carrinho e no checkout.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** O WooCommerce está ativo? */
function tm_has_woo() {
	return class_exists( 'WooCommerce' );
}

/* -------------------------------------------------------------------------
 * 1. O produto é comprável?
 * ---------------------------------------------------------------------- */

function tm_is_purchasable( $purchasable, $product ) {
	if ( ! $purchasable || ! $product ) {
		return $purchasable;
	}

	if ( ! tm_is_protected( $product->get_id() ) ) {
		return $purchasable;
	}

	return tm_visitor_approved();
}
add_filter( 'woocommerce_is_purchasable', 'tm_is_purchasable', 10, 2 );
add_filter( 'woocommerce_variation_is_purchasable', 'tm_is_purchasable', 10, 2 );

/**
 * O UAI Card é de uma pessoa só: uma aprovação gera um cartão. Por isso ele
 * é vendido "individualmente" — a quantidade fica em 1, sem campo para mudar.
 */
function tm_sold_individually( $individual, $product ) {
	if ( $product && tm_is_protected( $product->get_id() ) ) {
		return true;
	}

	return $individual;
}
add_filter( 'woocommerce_is_sold_individually', 'tm_sold_individually', 10, 2 );

/* -------------------------------------------------------------------------
 * 2. Bloco na página do produto
 * ---------------------------------------------------------------------- */

function tm_product_notice() {
	global $product;

	if ( ! $product || ! tm_is_protected( $product->get_id() ) ) {
		return;
	}

	// Acabou de ser liberado por link: dá um alô e segue o baile.
	if ( isset( $_GET['tm_liberado'] ) && tm_visitor_approved() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<div class="tm-inline tm-inline--ok"><strong>%s</strong> %s</div>',
			esc_html__( 'Compra liberada!', 'teste-mineires' ),
			esc_html__( 'Você foi aprovado no teste — pode fechar o pedido.', 'teste-mineires' )
		);
		return;
	}

	if ( tm_visitor_approved() ) {
		return;
	}

	$total = tm_total_questions();
	$pass  = tm_pass_mark();

	?>
	<div class="tm-inline">
		<p class="tm-inline__title"><?php esc_html_e( 'O UAI Card não se entrega a qualquer um', 'teste-mineires' ); ?></p>
		<p class="tm-inline__text">
			<?php
			printf(
				/* translators: 1: total de perguntas, 2: acertos necessários */
				esc_html__( 'Para comprar, passe antes no teste: %1$d perguntas sorteadas, %2$d acertos liberam a compra na hora.', 'teste-mineires' ),
				(int) $total,
				(int) $pass
			);
			?>
		</p>
		<a class="tm-btn" href="<?php echo esc_url( tm_quiz_url() ); ?>"><?php esc_html_e( 'Fazer o teste', 'teste-mineires' ); ?></a>
	</div>
	<?php
}
add_action( 'woocommerce_single_product_summary', 'tm_product_notice', 31 );

/* -------------------------------------------------------------------------
 * 2b. O cartão preenchido é o produto: mostra ele na página de venda
 * ---------------------------------------------------------------------- */

/**
 * Quem passou no teste vê, na página do produto, o próprio cartão
 * já preenchido com o que respondeu no cadastro. É isso que está comprando.
 */
function tm_product_card_preview() {
	global $product;

	if ( ! $product || ! tm_is_protected( $product->get_id() ) ) {
		return;
	}

	$value   = isset( $_COOKIE['tm_pass'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['tm_pass'] ) ) : '';
	$attempt = tm_validate_pass( $value );

	if ( ! $attempt || empty( $attempt->card_number ) ) {
		return;
	}

	wp_enqueue_style( 'tm-card' );

	$card = tm_card_data( $attempt );

	?>
	<div class="tm-previa">
		<p class="tm-previa__titulo"><?php esc_html_e( 'É este o seu UAI Card', 'teste-mineires' ); ?></p>
		<?php echo tm_card_bg_defs_once(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
		<div class="tm-previa__par">
			<?php // na loja o cartão aparece como no papel, com o fundo branco ?>
			<?php echo tm_card_frame( tm_card_front( $card, false ), 'fluido', 0, false ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			<?php echo tm_card_frame( tm_card_back( $card, false ), 'fluido', 0, false ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
		</div>
		<p class="tm-previa__nota">
			<?php
			printf(
				/* translators: %s: número de usuário */
				esc_html__( 'Número de usuário %s. Ao fechar o pedido, o cartão é impresso com esses dados e enviado para o seu endereço.', 'teste-mineires' ),
				esc_html( $card['numero'] )
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'woocommerce_single_product_summary', 'tm_product_card_preview', 32 );

/** Estamos na página do produto UAI Card? */
function tm_is_card_page() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return false;
	}

	$produto = function_exists( 'wc_get_product' ) ? wc_get_product() : null;

	return $produto && tm_is_protected( $produto->get_id() );
}

/**
 * Na página do UAI Card quem mostra o produto é o próprio cartão.
 *
 * A galeria sai: a foto que estava lá era uma montagem de um cartão antigo,
 * e embaixo já aparece a frente e o verso com os dados de quem está
 * comprando. Sem a galeria, a página passa a ter uma coluna só.
 */
function tm_card_page_layout() {
	if ( ! tm_is_card_page() ) {
		return;
	}

	remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
	remove_action( 'woocommerce_product_thumbnails', 'woocommerce_show_product_thumbnails', 20 );
}
add_action( 'wp', 'tm_card_page_layout' );

/** Marca o corpo da página do UAI Card, para o CSS achar só ela. */
function tm_card_body_class( $classes ) {
	if ( tm_is_card_page() ) {
		$classes[] = 'tm-pagina-cartao';
	}

	return $classes;
}
add_filter( 'body_class', 'tm_card_body_class' );

/**
 * A miniatura do UAI Card no carrinho, no mini-carrinho e no pedido.
 *
 * No lugar da foto do produto entra a frente do cartão desenhada — a mesma
 * que a vitrine e a página do produto mostram. Pequena assim não dá para
 * ler, mas é a arte certa, e nunca fica velha.
 *
 * @param string $html Miniatura que o WooCommerce ia usar.
 * @param int    $id   Produto.
 * @return string
 */
function tm_mini_cartao( $html, $id ) {
	if ( ! $id || ! tm_is_protected( $id ) || ! function_exists( 'tm_vitrine_cartao_dados' ) ) {
		return $html;
	}

	wp_enqueue_style( 'tm-card' );

	return '<span class="tm-mini-cartao">'
		. tm_card_bg_defs_once()
		. tm_card_frame( tm_card_front( tm_vitrine_cartao_dados(), false ), 'fluido', 0, false )
		. '</span>';
}

/** No carrinho e no mini-carrinho. */
function tm_cart_item_thumbnail( $html, $cart_item = array(), $key = '' ) {
	$id = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;

	return tm_mini_cartao( $html, $id );
}
add_filter( 'woocommerce_cart_item_thumbnail', 'tm_cart_item_thumbnail', 10, 3 );

/** Na lista de itens do pedido. */
function tm_order_item_thumbnail( $html, $item ) {
	$id = ( is_object( $item ) && method_exists( $item, 'get_product_id' ) ) ? (int) $item->get_product_id() : 0;

	return tm_mini_cartao( $html, $id );
}
add_filter( 'woocommerce_order_item_thumbnail', 'tm_order_item_thumbnail', 10, 2 );

/** CSS mínimo do bloco, também fora da página do teste. */
function tm_inline_css() {
	if ( ! tm_has_woo() ) {
		return;
	}

	wp_register_style( 'tm-card', TM_URL . 'assets/card.css', array(), TM_VERSION );

	wp_register_style( 'tm-inline', false, array(), TM_VERSION );
	wp_enqueue_style( 'tm-inline' );

	$css = '
	.tm-inline{border:1px solid var(--lu-line,#d3e0e5);background:var(--lu-bg-blue,#edf5f7);border-radius:10px;padding:20px 22px;margin:18px 0}
	.tm-inline__title{font-family:var(--lu-serif,Georgia,serif);font-size:1.15rem;font-weight:600;margin:0 0 .4rem;color:var(--lu-ink,#14232a)}
	.tm-inline__text{margin:0 0 1rem;font-size:.95rem;color:var(--lu-ink-soft,#3d4f57)}
	.tm-inline--ok{border-color:#9ccfb6;background:#eef7f2}
	.tm-inline .tm-btn{display:inline-flex;align-items:center;justify-content:center;background:var(--lu-accent,#2b7f9b);color:#fff;border:0;border-radius:999px;padding:.9rem 1.7rem;font-weight:600;text-decoration:none;font-size:.95rem}
	.tm-inline .tm-btn:hover{background:var(--lu-blue-deep,#1d6479);color:#fff}
	.tm-previa{margin:22px 0}
	.tm-previa__titulo{font-family:var(--lu-serif,Georgia,serif);font-size:1.05rem;font-weight:600;margin:0 0 .7rem;color:var(--lu-ink,#14232a)}
	/* frente de um lado, verso do outro */
	.tm-previa__par{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;align-items:start}
	.tm-previa__par .tmc-plastico{box-shadow:inset 0 0 0 1px rgba(255,255,255,.72),0 1px 2px rgba(0,0,0,.08),0 14px 30px -18px rgba(0,0,0,.5)}
	.tm-previa__nota{margin:.9rem 0 0;font-size:.82rem;line-height:1.5;color:var(--lu-muted,#74848b)}
	@media(max-width:640px){.tm-previa__par{grid-template-columns:1fr}}

	/* a miniatura do cartão no carrinho, no lugar da foto do produto */
	.tm-mini-cartao{display:block;width:62px;max-width:100%}
	.tm-mini-cartao .tmc-frame{border-radius:3px}
	.woocommerce td.product-thumbnail .tm-mini-cartao{width:62px}
	.widget_shopping_cart .tm-mini-cartao,
	.woocommerce-mini-cart .tm-mini-cartao{width:54px}

	/* Sem a galeria, a página do UAI Card fica numa coluna só. */
	body.tm-pagina-cartao .lu-product,
	body.tm-pagina-cartao .woocommerce div.product{grid-template-columns:1fr}
	body.tm-pagina-cartao .woocommerce div.product div.images,
	body.tm-pagina-cartao .woocommerce-product-gallery{display:none}
	body.tm-pagina-cartao .woocommerce div.product div.summary{width:100%;float:none;margin:0}

	/* Numa coluna só, o miolo da página fica centralizado: nome, preço,
	   quantidade e botão, e a prévia do cartão logo abaixo. */
	body.tm-pagina-cartao .woocommerce div.product .product_title,
	body.tm-pagina-cartao .woocommerce div.product p.price,
	body.tm-pagina-cartao .woocommerce div.product span.price,
	body.tm-pagina-cartao .woocommerce div.product .woocommerce-product-details__short-description,
	body.tm-pagina-cartao .tm-previa__titulo,
	body.tm-pagina-cartao .tm-previa__nota{text-align:center}
	body.tm-pagina-cartao .woocommerce div.product form.cart{display:flex;flex-wrap:wrap;justify-content:center;align-items:center}
	body.tm-pagina-cartao .woocommerce div.product form.cart .quantity{float:none;margin:0}
	/* os cartões não precisam da largura toda da tela */
	body.tm-pagina-cartao .tm-previa__par{max-width:860px;margin-inline:auto}
	';

	wp_add_inline_style( 'tm-inline', $css );
}
add_action( 'wp_enqueue_scripts', 'tm_inline_css' );

/* -------------------------------------------------------------------------
 * 3. Carrinho e checkout
 * ---------------------------------------------------------------------- */

/** Impede adicionar ao carrinho (inclusive por link direto). */
function tm_validate_add_to_cart( $passed, $product_id ) {
	if ( ! tm_is_protected( $product_id ) || tm_visitor_approved() ) {
		return $passed;
	}

	wc_add_notice(
		sprintf(
			/* translators: %s: link do teste */
			__( 'Para pedir o UAI Card é preciso passar no teste antes. <a href="%s">Fazer o teste agora</a>.', 'teste-mineires' ),
			esc_url( tm_quiz_url() )
		),
		'error'
	);

	return false;
}
add_filter( 'woocommerce_add_to_cart_validation', 'tm_validate_add_to_cart', 10, 2 );

/** Se o item já estava no carrinho e a liberação venceu, tira de lá. */
function tm_check_cart_items() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}

	if ( tm_visitor_approved() ) {
		return;
	}

	foreach ( WC()->cart->get_cart() as $key => $item ) {
		$product_id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;

		if ( tm_is_protected( $product_id ) ) {
			WC()->cart->remove_cart_item( $key );

			wc_add_notice(
				sprintf(
					/* translators: %s: link do teste */
					__( 'A liberação da compra venceu. <a href="%s">Refaça o teste</a> para continuar.', 'teste-mineires' ),
					esc_url( tm_quiz_url() )
				),
				'error'
			);
		}
	}
}
add_action( 'woocommerce_check_cart_items', 'tm_check_cart_items' );

/* -------------------------------------------------------------------------
 * 4. Registro da compra
 * ---------------------------------------------------------------------- */

/** Anota em qual pedido a aprovação foi usada (aparece no relatório). */
function tm_record_order( $order_id ) {
	global $wpdb;

	if ( ! $order_id ) {
		return;
	}

	$value   = isset( $_COOKIE['tm_pass'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['tm_pass'] ) ) : '';
	$attempt = tm_validate_pass( $value );

	if ( ! $attempt ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->update( tm_table(), array( 'used_order' => (int) $order_id ), array( 'id' => (int) $attempt->id ) );
}
add_action( 'woocommerce_checkout_order_processed', 'tm_record_order' );

/* -------------------------------------------------------------------------
 * 5. Pedido pago: o cartão entra na fila de impressão
 * ---------------------------------------------------------------------- */

/**
 * Marca a emissão do cartão daquele pedido.
 *
 * A partir daqui o cartão preenchido aparece em Impressão, com o
 * status "aguardando impressão". Roda uma vez só: se já tem data de
 * emissão, não mexe (evita reemitir quando o pedido muda de status).
 *
 * @param int $order_id ID do pedido.
 */
function tm_mark_ready_to_print( $order_id ) {
	global $wpdb;

	$order_id = (int) $order_id;

	if ( ! $order_id ) {
		return;
	}

	$attempt = tm_attempt_by_order( $order_id );

	if ( ! $attempt || (int) $attempt->passed !== 1 || ! empty( $attempt->emitted_at ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->update(
		tm_table(),
		array( 'emitted_at' => current_time( 'mysql', true ) ),
		array( 'id' => (int) $attempt->id )
	);

	/**
	 * O cartão de alguém acabou de entrar na fila de impressão.
	 *
	 * @param object $attempt  Tentativa aprovada.
	 * @param int    $order_id Pedido pago.
	 */
	do_action( 'tm_card_emitted', $attempt, $order_id );
}
add_action( 'woocommerce_order_status_processing', 'tm_mark_ready_to_print' );
add_action( 'woocommerce_order_status_completed', 'tm_mark_ready_to_print' );
add_action( 'woocommerce_payment_complete', 'tm_mark_ready_to_print' );
