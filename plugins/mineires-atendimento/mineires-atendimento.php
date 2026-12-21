<?php
/**
 * Plugin Name:       Mineirês — Atendimento
 * Description:       Página de atendimento no painel: lista clientes (pedidos e quem fez o quiz do UAI Card), botão que abre o WhatsApp do cliente, nível de atendimento e observação da última conversa.
 * Version:           1.1.0
 * Update URI:        https://github.com/tumatecruproducoes-png/mineires-site
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            Paulo Araújo
 * Text Domain:       mineires-atendimento
 *
 * @package MineiresAtendimento
 */

defined( 'ABSPATH' ) || exit;

// Atualizações automáticas pelo GitHub (ver LEIA-ME do repositório).
require_once plugin_dir_path( __FILE__ ) . 'atualizador-github.php';

define( 'MA_VERSAO', '1.1.0' );

/* -------------------------------------------------------------------------
 * 1. Níveis, telefone e link do WhatsApp (funções puras)
 * ---------------------------------------------------------------------- */

/** Os níveis do funil de atendimento: chave => rótulo. */
function ma_niveis() {
	return array(
		'novo'       => __( 'Novo', 'mineires-atendimento' ),
		'em_conversa' => __( 'Em conversa', 'mineires-atendimento' ),
		'aguardando' => __( 'Aguardando cliente', 'mineires-atendimento' ),
		'resolvido'  => __( 'Resolvido', 'mineires-atendimento' ),
		'posvenda'   => __( 'Pós-venda', 'mineires-atendimento' ),
	);
}

/** Cor de cada nível (só para as etiquetas da tela). */
function ma_cor_nivel( $n ) {
	$c = array( 'novo' => '#2271b1', 'em_conversa' => '#b26200', 'aguardando' => '#8a2be2', 'resolvido' => '#1a7f37', 'posvenda' => '#7d2436' );
	return isset( $c[ $n ] ) ? $c[ $n ] : '#555';
}

/**
 * Telefone no formato do WhatsApp (só dígitos, com 55). Vazio se não parece um telefone.
 */
function ma_telefone_wa( $texto ) {
	$d = preg_replace( '/\D/', '', (string) $texto );
	$d = ltrim( $d, '0' );

	if ( strlen( $d ) >= 10 && strlen( $d ) <= 11 ) {
		return '55' . $d;
	}

	if ( strlen( $d ) >= 12 && strlen( $d ) <= 13 && 0 === strpos( $d, '55' ) ) {
		return $d;
	}

	return '';
}

/** O link que abre a conversa com o cliente (app ou WhatsApp Web). */
function ma_url_whatsapp( $telefone, $mensagem = '' ) {
	$n = ma_telefone_wa( $telefone );

	if ( '' === $n ) {
		return '';
	}

	return 'https://wa.me/' . $n . ( '' !== $mensagem ? '?text=' . rawurlencode( $mensagem ) : '' );
}

/** A mensagem inicial, com {nome} trocado pelo primeiro nome. */
function ma_mensagem( $nome ) {
	$modelo = (string) get_option( 'ma_mensagem', 'Olá {nome}, tudo bem? Aqui é o Paulo, do Dicionário Mineirês. ' );
	$primeiro = trim( strtok( trim( (string) $nome ) . ' ', ' ' ) );

	return str_replace( '{nome}', $primeiro, $modelo );
}

/**
 * Junta as fontes num cadastro só, por e-mail.
 *
 * @param array $pedidos Cada: email, nome, telefone, pedidos (int).
 * @param array $quiz    Cada: email, nome, passou (bool).
 * @param array $salvos  email => registro salvo (telefone, nivel, obs, ultimo).
 * @return array Lista ordenada: quem nunca foi atendido primeiro.
 */
function ma_mesclar( $pedidos, $quiz, $salvos ) {
	$todos = array();

	$pega = function ( $email ) use ( &$todos ) {
		$k = strtolower( trim( (string) $email ) );

		if ( '' === $k ) {
			return null;
		}

		if ( ! isset( $todos[ $k ] ) ) {
			$todos[ $k ] = array( 'email' => $k, 'nome' => '', 'telefone' => '', 'pedidos' => 0, 'quiz' => false, 'passou' => false, 'nivel' => 'novo', 'obs' => '', 'ultimo' => '' );
		}

		return $k;
	};

	foreach ( (array) $pedidos as $p ) {
		$k = $pega( isset( $p['email'] ) ? $p['email'] : '' );

		if ( null === $k ) {
			continue;
		}

		$todos[ $k ]['pedidos'] += (int) $p['pedidos'];

		if ( '' === $todos[ $k ]['nome'] ) {
			$todos[ $k ]['nome'] = (string) $p['nome'];
		}

		if ( '' === $todos[ $k ]['telefone'] && ! empty( $p['telefone'] ) ) {
			$todos[ $k ]['telefone'] = (string) $p['telefone'];
		}
	}

	foreach ( (array) $quiz as $q ) {
		$k = $pega( isset( $q['email'] ) ? $q['email'] : '' );

		if ( null === $k ) {
			continue;
		}

		$todos[ $k ]['quiz']   = true;
		$todos[ $k ]['passou'] = $todos[ $k ]['passou'] || ! empty( $q['passou'] );

		if ( '' === $todos[ $k ]['nome'] ) {
			$todos[ $k ]['nome'] = (string) $q['nome'];
		}
	}

	foreach ( (array) $salvos as $email => $s ) {
		$k = $pega( $email );

		if ( null === $k ) {
			continue;
		}

		// o que o admin digitou vale mais do que o que veio do pedido
		if ( ! empty( $s['telefone'] ) ) {
			$todos[ $k ]['telefone'] = (string) $s['telefone'];
		}

		foreach ( array( 'nivel', 'obs', 'ultimo' ) as $campo ) {
			if ( isset( $s[ $campo ] ) && '' !== $s[ $campo ] ) {
				$todos[ $k ][ $campo ] = (string) $s[ $campo ];
			}
		}
	}

	foreach ( $todos as $k => $c ) {
		if ( ! isset( ma_niveis()[ $c['nivel'] ] ) ) {
			$todos[ $k ]['nivel'] = 'novo';
		}
	}

	uasort( $todos, function ( $a, $b ) {
		// sem conversa registrada primeiro; depois a conversa mais antiga (quem espera há mais tempo)
		return strcmp( $a['ultimo'] ? $a['ultimo'] : '0', $b['ultimo'] ? $b['ultimo'] : '0' );
	} );

	return array_values( $todos );
}

/* -------------------------------------------------------------------------
 * 2. Dados: tabela própria + leitura de pedidos e quiz
 * ---------------------------------------------------------------------- */

function ma_tabela() {
	global $wpdb;
	return $wpdb->prefix . 'ma_contatos';
}

function ma_instalar() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	dbDelta( 'CREATE TABLE ' . ma_tabela() . " (
		email varchar(190) NOT NULL,
		telefone varchar(30) NOT NULL DEFAULT '',
		nivel varchar(20) NOT NULL DEFAULT 'novo',
		obs text NULL,
		ultimo_contato datetime DEFAULT NULL,
		atualizado datetime DEFAULT NULL,
		PRIMARY KEY  (email)
	) " . $wpdb->get_charset_collate() . ';' );

	update_option( 'ma_versao', MA_VERSAO, false );
}
register_activation_hook( __FILE__, 'ma_instalar' );

// Atualização do plugin sem reativar.
add_action( 'admin_init', function () {
	if ( get_option( 'ma_versao' ) !== MA_VERSAO ) {
		ma_instalar();
	}
} );

/** Pedidos: um registro por e-mail. */
function ma_ler_pedidos() {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}

	$por = array();

	foreach ( wc_get_orders( array( 'limit' => 500, 'orderby' => 'date', 'order' => 'DESC', 'status' => array( 'processing', 'completed', 'on-hold', 'pending' ) ) ) as $o ) {
		$email = strtolower( trim( (string) $o->get_billing_email() ) );

		if ( '' === $email ) {
			continue;
		}

		if ( ! isset( $por[ $email ] ) ) {
			$fone = $o->get_billing_phone() ? $o->get_billing_phone() : $o->get_shipping_phone();
			$por[ $email ] = array(
				'email'    => $email,
				'nome'     => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
				'telefone' => (string) $fone,
				'pedidos'  => 0,
			);
		}

		$por[ $email ]['pedidos']++;
	}

	return array_values( $por );
}

/** Quem fez o quiz do UAI Card (se o plugin do quiz estiver instalado). */
function ma_ler_quiz() {
	global $wpdb;

	$t = $wpdb->prefix . 'tm_attempts';

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
		return array();
	}

	$linhas = $wpdb->get_results( "SELECT email, MAX(name) AS nome, MAX(passed) AS passou FROM {$t} WHERE email <> '' GROUP BY email ORDER BY MAX(id) DESC LIMIT 1000" ); // phpcs:ignore WordPress.DB.PreparedSQL

	$out = array();

	foreach ( (array) $linhas as $l ) {
		$out[] = array( 'email' => $l->email, 'nome' => $l->nome, 'passou' => (bool) $l->passou );
	}

	return $out;
}

function ma_ler_salvos() {
	global $wpdb;

	$out = array();

	foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . ma_tabela() ) as $l ) { // phpcs:ignore WordPress.DB.PreparedSQL
		$out[ $l->email ] = array( 'telefone' => $l->telefone, 'nivel' => $l->nivel, 'obs' => (string) $l->obs, 'ultimo' => (string) $l->ultimo_contato );
	}

	return $out;
}

/* -------------------------------------------------------------------------
 * 3. A página
 * ---------------------------------------------------------------------- */

function ma_cap() {
	return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
}

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Atendimento', 'mineires-atendimento' ), __( 'Atendimento', 'mineires-atendimento' ), 'edit_posts', 'ma-atendimento', 'ma_pagina', 'dashicons-format-chat', 56 );
} );

function ma_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'ma-atendimento' ), $args ), admin_url( 'admin.php' ) );
}

function ma_data_br( $mysql ) {
	return $mysql ? date_i18n( 'd/m/Y H:i', strtotime( $mysql ) ) : '';
}

function ma_pagina() {
	if ( ! ma_cap() ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-atendimento' ) );
	}

	$niveis = ma_niveis();
	$lista  = ma_mesclar( ma_ler_pedidos(), ma_ler_quiz(), ma_ler_salvos() );
	$filtro = isset( $_GET['nivel'] ) ? sanitize_key( wp_unslash( $_GET['nivel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$busca  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	$conta = array_fill_keys( array_keys( $niveis ), 0 );

	foreach ( $lista as $c ) {
		$conta[ $c['nivel'] ]++;
	}

	$vista = array_filter( $lista, function ( $c ) use ( $filtro, $busca ) {
		if ( $filtro && $c['nivel'] !== $filtro ) {
			return false;
		}

		if ( '' !== $busca ) {
			$palheiro = strtolower( $c['nome'] . ' ' . $c['email'] . ' ' . $c['telefone'] . ' ' . $c['obs'] );

			if ( false === strpos( $palheiro, strtolower( $busca ) ) ) {
				return false;
			}
		}

		return true;
	} );

	$aviso = isset( $_GET['salvo'] ) ? sanitize_key( wp_unslash( $_GET['salvo'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Atendimento', 'mineires-atendimento' ); ?></h1>

		<?php if ( 'ok' === $aviso ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Atendimento salvo.', 'mineires-atendimento' ); ?></p></div>
		<?php endif; ?>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( ma_url() ); ?>" class="<?php echo $filtro ? '' : 'current'; ?>"><?php esc_html_e( 'Todos', 'mineires-atendimento' ); ?> <span class="count">(<?php echo (int) count( $lista ); ?>)</span></a></li>
			<?php foreach ( $niveis as $k => $rot ) : ?>
				<li>| <a href="<?php echo esc_url( ma_url( array( 'nivel' => $k ) ) ); ?>" class="<?php echo $filtro === $k ? 'current' : ''; ?>"><?php echo esc_html( $rot ); ?> <span class="count">(<?php echo (int) $conta[ $k ]; ?>)</span></a></li>
			<?php endforeach; ?>
		</ul>

		<form method="get" class="search-box" style="margin:8px 0">
			<input type="hidden" name="page" value="ma-atendimento" />
			<?php if ( $filtro ) : ?><input type="hidden" name="nivel" value="<?php echo esc_attr( $filtro ); ?>" /><?php endif; ?>
			<input type="search" name="s" value="<?php echo esc_attr( $busca ); ?>" placeholder="<?php esc_attr_e( 'Buscar nome, e-mail, telefone…', 'mineires-atendimento' ); ?>" />
			<button class="button"><?php esc_html_e( 'Buscar', 'mineires-atendimento' ); ?></button>
		</form>

		<details style="margin:14px 0">
			<summary><?php esc_html_e( 'Mensagem que abre no WhatsApp', 'mineires-atendimento' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px">
				<input type="hidden" name="action" value="ma_mensagem" />
				<?php wp_nonce_field( 'ma_mensagem' ); ?>
				<textarea name="mensagem" rows="2" class="large-text"><?php echo esc_textarea( get_option( 'ma_mensagem', 'Olá {nome}, tudo bem? Aqui é o Paulo, do Dicionário Mineirês. ' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( '{nome} vira o primeiro nome do cliente. Deixe em branco para abrir a conversa sem texto.', 'mineires-atendimento' ); ?></p>
				<button class="button"><?php esc_html_e( 'Salvar mensagem', 'mineires-atendimento' ); ?></button>
			</form>
		</details>

		<?php if ( ! $vista ) : ?>
			<p><?php esc_html_e( 'Nenhum cliente por aqui.', 'mineires-atendimento' ); ?></p>
		<?php endif; ?>

		<?php foreach ( $vista as $c ) : ?>
			<?php
			$zap = ma_url_whatsapp( $c['telefone'], ma_mensagem( $c['nome'] ) );
			$id  = md5( $c['email'] );
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff;border:1px solid #dcdcde;border-left:4px solid <?php echo esc_attr( ma_cor_nivel( $c['nivel'] ) ); ?>;padding:12px 14px;margin:0 0 10px;display:grid;grid-template-columns:minmax(180px,1.1fr) minmax(220px,1.6fr) minmax(160px,.8fr);gap:14px;align-items:start">
				<input type="hidden" name="action" value="ma_salvar" />
				<input type="hidden" name="email" value="<?php echo esc_attr( $c['email'] ); ?>" />
				<?php wp_nonce_field( 'ma_salvar' ); ?>

				<div>
					<strong style="font-size:15px"><?php echo esc_html( $c['nome'] ? $c['nome'] : $c['email'] ); ?></strong><br />
					<small><?php echo esc_html( $c['email'] ); ?></small><br />
					<span style="font-size:12px;color:#50575e">
						<?php
						$o = array();
						if ( $c['pedidos'] ) { $o[] = sprintf( /* translators: %d: pedidos */ _n( '%d pedido', '%d pedidos', $c['pedidos'], 'mineires-atendimento' ), $c['pedidos'] ); }
						if ( $c['quiz'] ) { $o[] = $c['passou'] ? __( 'passou no quiz', 'mineires-atendimento' ) : __( 'fez o quiz', 'mineires-atendimento' ); }
						echo esc_html( implode( ' · ', $o ) );
						?>
					</span>
					<div style="margin-top:8px">
						<label for="tel-<?php echo esc_attr( $id ); ?>" style="font-size:12px"><?php esc_html_e( 'WhatsApp / telefone', 'mineires-atendimento' ); ?></label><br />
						<input type="text" id="tel-<?php echo esc_attr( $id ); ?>" name="telefone" value="<?php echo esc_attr( $c['telefone'] ); ?>" placeholder="(37) 99999-0000" style="width:100%" />
					</div>
					<div style="margin-top:8px">
						<?php if ( $zap ) : ?>
							<a class="button button-primary" style="background:#1a9d4f;border-color:#157a3d" href="<?php echo esc_url( $zap ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Abrir WhatsApp', 'mineires-atendimento' ); ?></a>
						<?php else : ?>
							<span class="description"><?php esc_html_e( 'Sem telefone válido — digite o número acima e salve.', 'mineires-atendimento' ); ?></span>
						<?php endif; ?>
					</div>
				</div>

				<div>
					<label style="font-size:12px" for="obs-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Observação — última conversa', 'mineires-atendimento' ); ?></label>
					<textarea id="obs-<?php echo esc_attr( $id ); ?>" name="obs" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Ex.: falou que paga na sexta; pediu o UAI Card de presente.', 'mineires-atendimento' ); ?>"><?php echo esc_textarea( $c['obs'] ); ?></textarea>
					<small style="color:#50575e">
						<?php echo $c['ultimo'] ? esc_html( sprintf( /* translators: %s: data */ __( 'Última conversa registrada: %s', 'mineires-atendimento' ), ma_data_br( $c['ultimo'] ) ) ) : esc_html__( 'Nenhuma conversa registrada ainda.', 'mineires-atendimento' ); ?>
					</small>
				</div>

				<div>
					<label style="font-size:12px" for="niv-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Nível de atendimento', 'mineires-atendimento' ); ?></label>
					<select id="niv-<?php echo esc_attr( $id ); ?>" name="nivel" style="width:100%">
						<?php foreach ( $niveis as $k => $rot ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['nivel'], $k ); ?>><?php echo esc_html( $rot ); ?></option>
						<?php endforeach; ?>
					</select>
					<p style="margin:10px 0 0"><button class="button button-primary"><?php esc_html_e( 'Salvar', 'mineires-atendimento' ); ?></button></p>
					<p class="description" style="margin-top:6px"><?php esc_html_e( 'Salvar registra a data de hoje como última conversa quando você muda a observação ou o nível.', 'mineires-atendimento' ); ?></p>
				</div>
			</form>
		<?php endforeach; ?>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * 4. Salvar
 * ---------------------------------------------------------------------- */

add_action( 'admin_post_ma_salvar', function () {
	global $wpdb;

	if ( ! ma_cap() ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-atendimento' ) );
	}

	check_admin_referer( 'ma_salvar' );

	$email = isset( $_POST['email'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['email'] ) ) ) : '';

	if ( '' === $email || strlen( $email ) > 190 ) {
		wp_safe_redirect( ma_url() );
		exit;
	}

	$nivel = isset( $_POST['nivel'] ) ? sanitize_key( wp_unslash( $_POST['nivel'] ) ) : 'novo';
	$nivel = isset( ma_niveis()[ $nivel ] ) ? $nivel : 'novo';
	$obs   = isset( $_POST['obs'] ) ? sanitize_textarea_field( wp_unslash( $_POST['obs'] ) ) : '';
	$fone  = isset( $_POST['telefone'] ) ? substr( preg_replace( '/[^0-9+()\-\s]/', '', wp_unslash( $_POST['telefone'] ) ), 0, 30 ) : '';

	$antes  = $wpdb->get_row( $wpdb->prepare( 'SELECT nivel, obs, ultimo_contato FROM ' . ma_tabela() . ' WHERE email = %s', $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	$agora  = current_time( 'mysql' );
	$mudou  = ! $antes || (string) $antes->obs !== $obs || $antes->nivel !== $nivel;
	$ultimo = $mudou ? $agora : ( $antes ? $antes->ultimo_contato : null );

	$wpdb->replace( ma_tabela(), array( 'email' => $email, 'telefone' => $fone, 'nivel' => $nivel, 'obs' => $obs, 'ultimo_contato' => $ultimo, 'atualizado' => $agora ) );

	wp_safe_redirect( ma_url( array( 'salvo' => 'ok' ) ) );
	exit;
} );

add_action( 'admin_post_ma_mensagem', function () {
	if ( ! ma_cap() ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-atendimento' ) );
	}

	check_admin_referer( 'ma_mensagem' );

	update_option( 'ma_mensagem', isset( $_POST['mensagem'] ) ? sanitize_textarea_field( wp_unslash( $_POST['mensagem'] ) ) : '', false );

	wp_safe_redirect( ma_url( array( 'salvo' => 'ok' ) ) );
	exit;
} );
