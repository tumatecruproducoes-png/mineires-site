<?php
/**
 * Ao excluir o plugin, apaga as configurações (inclusive o código de acesso salvo).
 * Os dados dentro dos pedidos (código de rastreio, datas) ficam.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'mc_cfg' );
