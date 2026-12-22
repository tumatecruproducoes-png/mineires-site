<?php
/**
 * Plugin Name: Dicionário Mineirês — importar perguntas
 * Plugin URI:  https://dicionariomineires.com.br
 * Description: Põe perguntas de uma planilha dentro do teste, de uma vez, e deixa cada uma editável no painel como qualquer outra. A planilha é enviada pela própria tela do painel. Tem inspeção da estrutura, ensaio com uma pergunta só, importação em lotes e desfazer.
 * Version:     1.2.0
 * Update URI:        https://github.com/tumatecruproducoes-png/mineires-site
 * Author:      Paulo Araújo
 * License:     GPL-2.0-or-later
 * Text Domain: mineires-perguntas
 * Requires PHP: 7.4
 * Requires at least: 6.1
 *
 * @package MineiresPerguntas
 */

defined( 'ABSPATH' ) || exit;

// Atualizações automáticas pelo GitHub (ver LEIA-ME do repositório).
require_once plugin_dir_path( __FILE__ ) . 'atualizador-github.php';

define( 'MNP_VERSAO', '1.2.0' );
define( 'MNP_ARQUIVO', __FILE__ );
define( 'MNP_DIR', plugin_dir_path( __FILE__ ) );

/** Carimbo nas perguntas criadas aqui: é por ele que o desfazer se guia. */
define( 'MNP_MARCA', '_mnp_importado' );

/**
 * O carimbo da versão anterior, que era um arquivo solto em mu-plugins.
 * Fica aqui para o desfazer alcançar também as perguntas importadas por
 * ela — senão quem usou a versão velha teria de apagar cem à mão.
 */
define( 'MNP_MARCA_ANTIGA', '_mn_importado' );

/** Quantas por vez. Fatiado para não estourar a memória do servidor. */
define( 'MNP_LOTE', 10 );

/** Tamanho máximo da planilha enviada pela tela. */
define( 'MNP_ENVIO_MAX', 2 * MB_IN_BYTES );

require_once MNP_DIR . 'includes/mapa.php';
require_once MNP_DIR . 'includes/planilha.php';
require_once MNP_DIR . 'includes/adivinhar.php';
require_once MNP_DIR . 'includes/importar.php';
require_once MNP_DIR . 'includes/tela.php';

/**
 * Link rápido na lista de plugins.
 */
function mnp_links( $links ) {
	$url = admin_url( 'tools.php?page=mineires-perguntas' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">'
		. esc_html__( 'Importar perguntas', 'mineires-perguntas' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mnp_links' );
