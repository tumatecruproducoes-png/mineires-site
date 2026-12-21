<?php
/**
 * Plugin Name:       Mineirês — Correios
 * Description:       Frete no checkout, pré-postagem, etiquetas em PDF (várias por folha A4), código de rastreio para o cliente e "marcar como enviado" — usando o seu contrato dos Correios.
 * Version:           1.1.0
 * Update URI:        https://github.com/tumatecruproducoes-png/mineires-site
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            Paulo Araújo
 * Text Domain:       mineires-correios
 * WC requires at least: 7.0
 *
 * @package MineiresCorreios
 */

defined( 'ABSPATH' ) || exit;

// Atualizações automáticas pelo GitHub (ver LEIA-ME do repositório).
require_once plugin_dir_path( __FILE__ ) . 'atualizador-github.php';

define( 'MC_VERSAO', '1.1.0' );
define( 'MC_ARQUIVO', __FILE__ );
define( 'MC_DIR', plugin_dir_path( __FILE__ ) );

// Declara compatibilidade com o armazenamento de pedidos de alta performance (HPOS).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MC_ARQUIVO, true );
		}
	}
);

require_once MC_DIR . 'includes/api.php';
require_once MC_DIR . 'includes/pedido.php';
require_once MC_DIR . 'includes/rastreio.php';

if ( is_admin() ) {
	require_once MC_DIR . 'includes/admin.php';
}

/** O método de frete só existe depois que o WooCommerce carrega a base dele. */
function mc_carregar_frete() {
	if ( class_exists( 'WC_Shipping_Method' ) ) {
		require_once MC_DIR . 'includes/frete.php';
	}
}
add_action( 'woocommerce_shipping_init', 'mc_carregar_frete' );

function mc_registrar_frete( $metodos ) {
	$metodos['mineires_correios'] = 'MC_Metodo_Frete';
	return $metodos;
}
add_filter( 'woocommerce_shipping_methods', 'mc_registrar_frete' );

/** Atalho "Configurar" na lista de plugins. */
function mc_atalhos( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=mc-config' ) ) . '">' . esc_html__( 'Configurar', 'mineires-correios' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mc_atalhos' );

/** Aviso se o WooCommerce não estiver ativo. */
function mc_aviso_sem_woo() {
	if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Mineirês — Correios precisa do WooCommerce ativo.', 'mineires-correios' ) . '</p></div>';
}
add_action( 'admin_notices', 'mc_aviso_sem_woo' );
