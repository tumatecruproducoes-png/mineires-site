<?php
/**
 * Plugin Name: UAI Card — cadastro e prova
 * Plugin URI:  https://dicionariomineires.com.br
 * Description: Requerimento do UAI Card: cadastro do candidato (com foto) + prova teórica de questões sorteadas. Quem é aprovado libera a compra no WooCommerce, e o cartão preenchido com os dados dele entra numa fila de impressão em A4, no tamanho e no visual de um RG. O gabarito nunca sai do servidor.
 * Version:     1.22.0
 * Update URI:        https://github.com/tumatecruproducoes-png/mineires-site
 * Author:      Paulo Araújo
 * License:     GPL-2.0-or-later
 * Text Domain: teste-mineires
 * Requires PHP: 7.4
 * Requires at least: 6.1
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

// Atualizações automáticas pelo GitHub (ver LEIA-ME do repositório).
require_once plugin_dir_path( __FILE__ ) . 'atualizador-github.php';

define( 'TM_VERSION', '1.22.0' );
define( 'TM_FILE', __FILE__ );
define( 'TM_DIR', plugin_dir_path( __FILE__ ) );
define( 'TM_URL', plugin_dir_url( __FILE__ ) );

require_once TM_DIR . 'includes/helpers.php';
require_once TM_DIR . 'includes/qr.php';
require_once TM_DIR . 'includes/card-bg.php';
require_once TM_DIR . 'includes/card.php';
require_once TM_DIR . 'includes/questions.php';
require_once TM_DIR . 'includes/quiz.php';
require_once TM_DIR . 'includes/gate.php';
require_once TM_DIR . 'includes/vitrine.php';
require_once TM_DIR . 'includes/print.php';
require_once TM_DIR . 'includes/cleanup.php';
require_once TM_DIR . 'includes/manutencao.php';
require_once TM_DIR . 'includes/stats.php';
require_once TM_DIR . 'includes/funil.php';
require_once TM_DIR . 'includes/admin.php';

/* -------------------------------------------------------------------------
 * Ativação: cria a tabela de tentativas e a página do teste
 * ---------------------------------------------------------------------- */

function tm_activate() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = $wpdb->prefix . 'tm_attempts';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		email varchar(190) NOT NULL DEFAULT '',
		name varchar(190) NOT NULL DEFAULT '',
		photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
		card_number varchar(20) NOT NULL DEFAULT '',
		data longtext NULL,
		ip varchar(45) NOT NULL DEFAULT '',
		token char(64) NOT NULL DEFAULT '',
		score smallint(5) NOT NULL DEFAULT 0,
		total smallint(5) NOT NULL DEFAULT 0,
		passed tinyint(1) NOT NULL DEFAULT 0,
		started_at datetime DEFAULT NULL,
		finished_at datetime DEFAULT NULL,
		expires_at datetime DEFAULT NULL,
		used_order bigint(20) unsigned NOT NULL DEFAULT 0,
		emitted_at datetime DEFAULT NULL,
		printed_at datetime DEFAULT NULL,
		reminded_at datetime DEFAULT NULL,
		source varchar(60) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY email (email),
		KEY token (token),
		KEY finished_at (finished_at),
		KEY used_order (used_order),
		KEY emitted_at (emitted_at)
	) {$charset};";

	dbDelta( $sql );

	// Uma linha por resposta dada: mostra quais perguntas derrubam mais gente.
	$answers = $wpdb->prefix . 'tm_answers';

	dbDelta( "CREATE TABLE {$answers} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		attempt_id bigint(20) unsigned NOT NULL DEFAULT 0,
		question_id bigint(20) unsigned NOT NULL DEFAULT 0,
		position smallint(5) NOT NULL DEFAULT 0,
		result tinyint(1) NOT NULL DEFAULT 0,
		answered_at datetime DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY attempt_id (attempt_id),
		KEY question_id (question_id)
	) {$charset};" );

	// As etapas do funil que o banco não tem como saber sozinho (visita, carrinho).
	$events = $wpdb->prefix . 'tm_events';

	dbDelta( "CREATE TABLE {$events} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		visitor char(32) NOT NULL DEFAULT '',
		event varchar(20) NOT NULL DEFAULT '',
		source varchar(60) NOT NULL DEFAULT '',
		medium varchar(60) NOT NULL DEFAULT '',
		campaign varchar(80) NOT NULL DEFAULT '',
		created_at datetime DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY event_data (event, created_at),
		KEY source (source)
	) {$charset};" );

	tm_schedule_daily();

	// Página de entrada do funil (o endereço que vai nos anúncios).
	$entrada_id = (int) get_option( 'tm_landing_id', 0 );

	if ( ! $entrada_id || ! get_post( $entrada_id ) ) {
		$achada = get_page_by_path( 'cartao-mineiro' );

		if ( $achada ) {
			$entrada_id = $achada->ID;
		} else {
			$entrada_id = wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Carteira de Identidade Mineira', 'teste-mineires' ),
				'post_name'    => 'cartao-mineiro',
				'post_content' => '[uai_card_landing]',
			) );
		}

		if ( $entrada_id && ! is_wp_error( $entrada_id ) ) {
			update_option( 'tm_landing_id', (int) $entrada_id );
		}
	}

	// Página do teste.
	$page = get_page_by_path( 'uai-card' );

	if ( ! $page ) {
		$page_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __( 'UAI Card', 'teste-mineires' ),
			'post_name'    => 'uai-card',
			'post_content' => '[teste_compra]',
		) );
	} else {
		$page_id = $page->ID;
		if ( false === strpos( (string) $page->post_content, '[teste_compra]' ) ) {
			wp_update_post( array(
				'ID'           => $page_id,
				'post_content' => trim( $page->post_content . "\n\n[teste_compra]" ),
			) );
		}
	}

	if ( $page_id && ! is_wp_error( $page_id ) ) {
		update_option( 'tm_page_id', (int) $page_id );
	}

	// Valores padrão.
	$defaults = array(
		'tm_title'        => __( 'Requerimento do UAI Card', 'teste-mineires' ),
		'tm_legal_line'   => __( 'Autorizado pela Secretaria de Imigração de Minas Gerais — MP-MG nº 139, de 2024', 'teste-mineires' ),
		'tm_intro'        => tm_default_intro(),
		'tm_disclaimer'   => tm_default_disclaimer(),
		'tm_product_id'   => 0,
		'tm_questions'    => 25,
		'tm_pass'         => 18,
		'tm_seconds'      => 20,
		'tm_retry_hours'  => 24,
		'tm_valid_days'   => 7,
		'tm_admin_bypass' => 1,
		'tm_card_years'   => 2,
		'tm_per_sheet'    => 4,
		'tm_card_bg'      => 'branco',
		'tm_card_ink'     => 'vermelho',
		'tm_combo_preco'  => 39.90,
		'tm_vitrine_home' => 'depois',
		'tm_secretary_name' => 'Paulo Araújo',
	);

	foreach ( $defaults as $key => $value ) {
		if ( false === get_option( $key, false ) ) {
			add_option( $key, $value );
		}
	}

	update_option( 'tm_db_version', TM_VERSION );

	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'tm_activate' );

/** Atualiza a tabela quando o plugin é atualizado por cima. */
function tm_maybe_upgrade() {
	if ( get_option( 'tm_db_version' ) === TM_VERSION ) {
		return;
	}

	tm_activate();
}
add_action( 'admin_init', 'tm_maybe_upgrade' );

function tm_deactivate() {
	tm_unschedule_daily();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'tm_deactivate' );

/** Carrega traduções. */
function tm_load_textdomain() {
	load_plugin_textdomain( 'teste-mineires', false, dirname( plugin_basename( TM_FILE ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'tm_load_textdomain' );

/** Link rápido para as configurações na lista de plugins. */
function tm_plugin_links( $links ) {
	$url = admin_url( 'edit.php?post_type=tm_question&page=tm-settings' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Configurações', 'teste-mineires' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'tm_plugin_links' );
