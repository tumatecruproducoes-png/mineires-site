<?php
/**
 * O código de rastreio aparece onde o cliente e você olham: e-mails, a tela
 * "Meus pedidos" e o pedido no painel.
 *
 * @package MineiresCorreios
 */

defined( 'ABSPATH' ) || exit;

/** O código de rastreio de um pedido, se já houver. */
function mc_codigo_do_pedido( $pedido ) {
	return $pedido ? trim( (string) $pedido->get_meta( '_mc_codigo_objeto' ) ) : '';
}

/** Nos e-mails do pedido (concluído, detalhes) — só para o cliente, e só depois de enviado. */
function mc_email_rastreio( $pedido, $para_admin, $texto_puro ) {
	$codigo = mc_codigo_do_pedido( $pedido );

	if ( $para_admin || '' === $codigo || ! $pedido->get_meta( '_mc_enviado_em' ) ) {
		return;
	}

	if ( $texto_puro ) {
		echo "\n" . sprintf( /* translators: 1: código, 2: link */ __( 'Rastreio Correios: %1$s — %2$s', 'mineires-correios' ), $codigo, mc_url_rastreio( $codigo ) ) . "\n";
		return;
	}

	printf(
		'<p><strong>%s</strong> <a href="%s">%s</a></p>',
		esc_html__( 'Rastreio dos Correios:', 'mineires-correios' ),
		esc_url( mc_url_rastreio( $codigo ) ),
		esc_html( $codigo )
	);
}
add_action( 'woocommerce_email_order_meta', 'mc_email_rastreio', 20, 3 );

/** Na página do pedido, na conta do cliente. */
function mc_tela_rastreio( $pedido ) {
	$codigo = mc_codigo_do_pedido( $pedido );

	if ( '' === $codigo || ! $pedido->get_meta( '_mc_enviado_em' ) ) {
		return;
	}

	printf(
		'<p class="mc-rastreio"><strong>%s</strong> <a href="%s" target="_blank" rel="noopener">%s</a></p>',
		esc_html__( 'Rastreio dos Correios:', 'mineires-correios' ),
		esc_url( mc_url_rastreio( $codigo ) ),
		esc_html( $codigo )
	);
}
add_action( 'woocommerce_order_details_after_order_table', 'mc_tela_rastreio' );

/** No pedido, dentro do painel. */
function mc_admin_pedido( $pedido ) {
	$estado = mc_estado( $pedido );
	$codigo = mc_codigo_do_pedido( $pedido );

	echo '<p><strong>' . esc_html__( 'Correios:', 'mineires-correios' ) . '</strong> ' . esc_html( mc_estado_rotulo( $estado ) );

	if ( $codigo ) {
		echo ' — <a href="' . esc_url( mc_url_rastreio( $codigo ) ) . '" target="_blank" rel="noopener">' . esc_html( $codigo ) . '</a>';
	}

	echo '</p>';
}
add_action( 'woocommerce_admin_order_data_after_shipping_address', 'mc_admin_pedido' );
