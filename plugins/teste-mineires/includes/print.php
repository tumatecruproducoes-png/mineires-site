<?php
/**
 * Fila de impressão dos UAI Cards.
 *
 * Quando o pedido é pago, o cartão daquele usuário entra aqui. No painel
 * você marca os que quiser e manda imprimir: cada usuário ocupa uma faixa da
 * folha A4, com a frente e o verso lado a lado em tamanho de RG de verdade
 * (90 × 60 mm cada face, 180 mm o par aberto).
 *
 * Aberto, o par tem 180 mm dos 210 mm da folha — sobram 15 mm de cada lado.
 * Por isso existem três arrumações: 4 por folha aproveita o papel ao máximo,
 * 3 por folha deixa mais espaço entre os cartões, e 2 por folha vira os
 * cartões de lado e deixa 2,4 cm de margem — é a saída para impressora que
 * não chega perto da borda.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** Endereço da tela da fila. */
function tm_print_url( $args = array() ) {
	return add_query_arg(
		array_merge( array( 'post_type' => 'tm_question', 'page' => 'tm-print' ), $args ),
		admin_url( 'edit.php' )
	);
}

/** Quantos usuários cabem numa folha: 4, 3 ou 2. */
function tm_per_sheet( $valor = null ) {
	$valor = ( null === $valor ) ? (int) tm_opt( 'tm_per_sheet', 4 ) : (int) $valor;

	return in_array( $valor, array( 2, 3, 4 ), true ) ? $valor : 4;
}

/** Como cada arrumação se chama na tela. */
function tm_per_sheet_label( $por_folha ) {
	$rotulos = array(
		4 => __( '4 por folha — aproveita o papel', 'teste-mineires' ),
		3 => __( '3 por folha — mais espaço para recortar', 'teste-mineires' ),
		2 => __( '2 por folha — cartões de lado, margem larga', 'teste-mineires' ),
	);

	return isset( $rotulos[ $por_folha ] ) ? $rotulos[ $por_folha ] : '';
}

/**
 * Endereço da folha pronta para imprimir.
 *
 * @param int|int[] $ids       IDs das tentativas.
 * @param int|null  $por_folha 4, 3 ou 2 (padrão: o último usado).
 * @param bool      $sem_auto  true = abre sem chamar a janela de impressão sozinha (só para olhar).
 */
function tm_sheet_url( $ids, $por_folha = null, $sem_auto = false ) {
	$ids = implode( ',', array_map( 'absint', (array) $ids ) );

	// Não usar wp_nonce_url() aqui: ele devolve o endereço com "&amp;", e no
	// redirecionamento o navegador perdia o "page=tm-print" e caía na lista de perguntas.
	// Quem imprime este endereço em HTML já passa por esc_url().
	$args = array(
		'tm_sheet' => 1,
		'ids'      => $ids,
		'pf'       => tm_per_sheet( $por_folha ),
	);

	if ( $sem_auto ) {
		$args['auto'] = 0;
	}

	return add_query_arg(
		'_wpnonce',
		wp_create_nonce( 'tm_sheet_' . $ids ),
		tm_print_url( $args )
	);
}

/* -------------------------------------------------------------------------
 * 1. Menu
 * ---------------------------------------------------------------------- */

function tm_print_menu() {
	$fila  = tm_print_queue_count();
	$bolha = $fila
		? sprintf( ' <span class="awaiting-mod"><span class="pending-count">%d</span></span>', $fila )
		: '';

	add_submenu_page(
		'edit.php?post_type=tm_question',
		__( 'Impressão dos cartões', 'teste-mineires' ),
		__( 'Impressão', 'teste-mineires' ) . $bolha,
		'manage_options',
		'tm-print',
		'tm_print_page'
	);
}
add_action( 'admin_menu', 'tm_print_menu', 20 );

/* -------------------------------------------------------------------------
 * 2. Ações e desvio para a folha
 * ---------------------------------------------------------------------- */

function tm_print_router() {
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// --- a folha de impressão ---------------------------------------
	if ( ! empty( $_GET['tm_sheet'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ids = isset( $_GET['ids'] ) ? sanitize_text_field( wp_unslash( $_GET['ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		check_admin_referer( 'tm_sheet_' . $ids );

		$por_folha = isset( $_GET['pf'] ) ? absint( $_GET['pf'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		tm_render_sheet( array_map( 'absint', array_filter( explode( ',', $ids ) ) ), $por_folha );
		exit;
	}

	// --- ações em massa ---------------------------------------------
	if ( empty( $_POST['tm_do'] ) ) {
		return;
	}

	check_admin_referer( 'tm_print' );

	$acao = sanitize_key( wp_unslash( $_POST['tm_do'] ) );
	$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	$ids  = array_values( array_filter( $ids ) );

	$volta = array(
		'filtro' => isset( $_POST['filtro'] ) ? sanitize_key( wp_unslash( $_POST['filtro'] ) ) : 'aguardando',
		'busca'  => isset( $_POST['busca'] ) ? sanitize_text_field( wp_unslash( $_POST['busca'] ) ) : '',
	);

	if ( ! $ids ) {
		wp_safe_redirect( tm_print_url( array_merge( $volta, array( 'tm_msg' => 'vazio' ) ) ) );
		exit;
	}

	if ( 'imprimir' === $acao ) {
		$por_folha = isset( $_POST['pf'] ) ? tm_per_sheet( absint( $_POST['pf'] ) ) : tm_per_sheet();

		// guarda a arrumação para a próxima vez
		update_option( 'tm_per_sheet', $por_folha );

		// Desenha a folha na própria resposta, sem redirecionar: assim nenhum cache, plugin de
		// segurança ou reescrita de endereço do servidor consegue desviar ou cortar o link.
		tm_render_sheet( $ids, $por_folha );
		exit;
	}

	if ( 'marcar' === $acao || 'desmarcar' === $acao ) {
		tm_mark_printed( $ids, 'marcar' === $acao );

		wp_safe_redirect( tm_print_url( array_merge( $volta, array(
			'tm_msg' => 'marcar' === $acao ? 'impressos' : 'reabertos',
			'tm_n'   => count( $ids ),
		) ) ) );
		exit;
	}
}
add_action( 'admin_init', 'tm_print_router', 5 );

/**
 * "Imprimir selecionados": endereço próprio (admin-post.php), fora da tela da fila e do menu.
 * Assim nenhum recurso do painel que intercepta formulários ou navegação consegue desviar o clique
 * para a lista de perguntas. A folha abre em outra aba.
 */
function tm_print_sheet_from_post() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'teste-mineires' ) );
	}

	check_admin_referer( 'tm_print' );

	$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	$ids = array_values( array_filter( $ids ) );

	if ( ! $ids ) {
		if ( wp_doing_ajax() ) {
			wp_die( esc_html__( 'Marque pelo menos um cartão.', 'teste-mineires' ), '', array( 'response' => 400 ) );
		}

		wp_safe_redirect( tm_print_url( array( 'tm_msg' => 'vazio' ) ) );
		exit;
	}

	$por_folha = isset( $_POST['pf'] ) ? tm_per_sheet( absint( $_POST['pf'] ) ) : tm_per_sheet();

	update_option( 'tm_per_sheet', $por_folha );

	tm_render_sheet( $ids, $por_folha );
	exit;
}
add_action( 'admin_post_tm_print_sheet', 'tm_print_sheet_from_post' );
// O botão da tela busca a folha por AJAX e a escreve numa aba nova (não depende de navegação).
add_action( 'wp_ajax_tm_print_sheet', 'tm_print_sheet_from_post' );

/**
 * Guarda o enquadramento da foto de um cartão (zoom e posição dentro do quadro).
 *
 * Vai no cadastro do cartão, na chave "foto_ajuste"; centralizada e sem zoom, a chave é apagada.
 */
function tm_print_photo_save() {
	check_ajax_referer( 'tm_foto', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sem permissão.', 'teste-mineires' ) ), 403 );
	}

	global $wpdb;

	$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$linhas = tm_attempts_by_ids( array( $id ) );
	$linha  = $linhas ? reset( $linhas ) : null;

	if ( ! $linha ) {
		wp_send_json_error( array( 'message' => __( 'Cartão não encontrado.', 'teste-mineires' ) ) );
	}

	$src = tm_card_photo_src( (int) $linha->photo_id, 'large' );

	if ( ! $src ) {
		wp_send_json_error( array( 'message' => __( 'Este cartão não tem foto.', 'teste-mineires' ) ) );
	}

	$dados = ! empty( $linha->data ) ? json_decode( (string) $linha->data, true ) : array();
	$dados = is_array( $dados ) ? $dados : array();

	$ajuste = tm_card_photo_clamp(
		$src[1],
		$src[2],
		isset( $_POST['z'] ) ? (float) wp_unslash( $_POST['z'] ) : 1,
		isset( $_POST['u'] ) ? (float) wp_unslash( $_POST['u'] ) : 0.5,
		isset( $_POST['v'] ) ? (float) wp_unslash( $_POST['v'] ) : 0.5
	);

	// Centralizada e sem zoom é o padrão: não precisa guardar nada.
	if ( array( 'z' => 1.0, 'u' => 0.5, 'v' => 0.5 ) === $ajuste ) {
		unset( $dados['foto_ajuste'] );
	} else {
		$dados['foto_ajuste'] = $ajuste;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ok = $wpdb->update( tm_table(), array( 'data' => wp_json_encode( $dados ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );

	if ( false === $ok ) {
		wp_send_json_error( array( 'message' => __( 'Não consegui salvar. Tente de novo.', 'teste-mineires' ) ) );
	}

	wp_send_json_success( $ajuste );
}
add_action( 'wp_ajax_tm_photo_save', 'tm_print_photo_save' );

/** Botão "já imprimi" da própria folha. */
function tm_print_mark_from_sheet() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'teste-mineires' ) );
	}

	check_admin_referer( 'tm_print' );

	$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	$ids = array_values( array_filter( $ids ) );

	tm_mark_printed( $ids, true );

	wp_safe_redirect( tm_print_url( array( 'tm_msg' => 'impressos', 'tm_n' => count( $ids ) ) ) );
	exit;
}
add_action( 'admin_post_tm_mark_printed', 'tm_print_mark_from_sheet' );

/* -------------------------------------------------------------------------
 * 3. A tela da fila
 * ---------------------------------------------------------------------- */

function tm_print_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$filtro = isset( $_GET['filtro'] ) ? sanitize_key( wp_unslash( $_GET['filtro'] ) ) : 'aguardando'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$busca  = isset( $_GET['busca'] ) ? sanitize_text_field( wp_unslash( $_GET['busca'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$pagina = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$fila       = tm_print_queue( $filtro, array( 'busca' => $busca, 'pagina' => $pagina, 'por_pagina' => 40 ) );
	$aguardando = tm_print_queue_count();

	$abas = array(
		'aguardando'    => __( 'Aguardando impressão', 'teste-mineires' ),
		'impresso'      => __( 'Já impressos', 'teste-mineires' ),
		'sem_pagamento' => __( 'Aprovados sem pagar', 'teste-mineires' ),
		'todos'         => __( 'Todos', 'teste-mineires' ),
	);

	// Cada aba mostra só o botão que faz sentido nela.
	$mostra_marcar   = in_array( $filtro, array( 'aguardando', 'todos', 'sem_pagamento' ), true );
	$mostra_devolver = in_array( $filtro, array( 'impresso', 'todos' ), true );

	$arranjos = array(
		4 => array( __( '4 por folha', 'teste-mineires' ), __( 'Aproveita o papel', 'teste-mineires' ) ),
		3 => array( __( '3 por folha', 'teste-mineires' ), __( 'Mais espaço para recortar', 'teste-mineires' ) ),
		2 => array( __( '2 por folha', 'teste-mineires' ), __( 'Cartões de lado, margem larga', 'teste-mineires' ) ),
	);

	$vazio = array(
		'aguardando'    => __( 'Nenhum cartão esperando impressão. Quando um pedido for pago, o cartão aparece aqui.', 'teste-mineires' ),
		'impresso'      => __( 'Nenhum cartão foi marcado como impresso ainda.', 'teste-mineires' ),
		'sem_pagamento' => __( 'Nenhum aprovado está sem pagar.', 'teste-mineires' ),
		'todos'         => __( 'Nenhum cartão emitido ainda.', 'teste-mineires' ),
	);

	?>
	<style>
	.tm-fila .tm-versao { font-size: 12px; color: #7c7c84; margin-left: 6px; }
	.tm-fila .tm-intro { max-width: 78ch; margin: 6px 0 4px; font-size: 14px; color: #3c434a; }
	.tm-fila .tm-dicas { max-width: 78ch; margin: 0 0 14px; color: #50575e; }
	.tm-fila .tm-dicas summary { cursor: pointer; color: #2271b1; width: max-content; }
	.tm-fila .tm-dicas p { margin: 8px 0 0; line-height: 1.55; }

	.tm-fila .tm-busca { display: flex; gap: 6px; justify-content: flex-end; margin: -4px 0 10px; }
	.tm-fila .tm-busca input[type="search"] { min-width: 240px; }

	/* barra de ações: fica à vista enquanto a lista rola */
	.tm-fila .tm-bar {
		position: sticky;
		top: 32px;
		z-index: 30;
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 12px 24px;
		margin: 0 0 12px;
		padding: 12px 14px;
		background: #fff;
		border: 1px solid #c3c4c7;
		border-radius: 6px;
		box-shadow: 0 4px 14px -10px rgba(0, 0, 0, .5);
	}
	@media (max-width: 782px) { .tm-fila .tm-bar { top: 46px; } }

	.tm-fila .tm-lay { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; border: 0; }
	.tm-fila .tm-lay__op {
		display: flex;
		align-items: center;
		gap: 9px;
		padding: 7px 12px 7px 9px;
		border: 1px solid #c3c4c7;
		border-radius: 6px;
		background: #fff;
		cursor: pointer;
		line-height: 1.25;
	}
	.tm-fila .tm-lay__op:hover { border-color: #8c8f94; }
	.tm-fila .tm-lay__op input { position: absolute; opacity: 0; pointer-events: none; }
	.tm-fila .tm-lay__op:has(input:checked) {
		border-color: var(--wp-admin-theme-color, #2271b1);
		box-shadow: 0 0 0 1px var(--wp-admin-theme-color, #2271b1);
		background: #f6f9fc;
	}
	.tm-fila .tm-lay__op:has(input:focus-visible) { outline: 2px solid var(--wp-admin-theme-color, #2271b1); outline-offset: 2px; }
	.tm-fila .tm-lay__txt strong { display: block; font-size: 13px; color: #1d2327; }
	.tm-fila .tm-lay__txt small { color: #646970; font-size: 12px; }

	/* miniatura da folha A4 com os cartões */
	.tm-fila .tm-lay__fig {
		display: flex;
		flex-direction: column;
		gap: 2px;
		flex: none;
		width: 26px;
		height: 36px;
		padding: 3px;
		border: 1px solid #8c8f94;
		border-radius: 2px;
		background: #fff;
	}
	.tm-fila .tm-lay__fig i { display: block; flex: 1; border: 1px solid #c4272c; background: #f7d9da; border-radius: 1px; }
	.tm-fila .tm-lay__fig--2 { flex-direction: row; }

	.tm-fila .tm-bar__acoes { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
	.tm-fila .tm-sel { min-width: 130px; text-align: right; color: #50575e; font-size: 13px; }
	.tm-fila .tm-sel.is-on { color: #1d2327; font-weight: 600; }

	.tm-fila .tm-resumo { display: flex; justify-content: space-between; align-items: center; margin: 0 0 6px; color: #50575e; }
	.tm-fila .tm-resumo .tablenav-pages { margin: 0; }

	.tm-fila table.widefat td, .tm-fila table.widefat th { vertical-align: middle; }
	.tm-fila table.widefat tbody td { padding-top: 9px; padding-bottom: 9px; }
	.tm-fila tbody tr { cursor: pointer; }
	.tm-fila tbody tr.is-marcado td, .tm-fila tbody tr.is-marcado th { background: #f0f6fc !important; }
	.tm-fila .tm-nome strong { display: block; font-size: 14px; }
	.tm-fila .tm-mut { color: #646970; font-size: 12.5px; }
	.tm-fila .tm-num { white-space: nowrap; font-size: 12.5px; }
	.tm-fila .tm-vazio td { padding: 28px 16px; text-align: center; color: #646970; cursor: default; }

	.tm-fila .tm-pill { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
	.tm-fila .tm-pill--aguardando { background: #fcf3d6; color: #6e4e00; }
	.tm-fila .tm-pill--impresso { background: #e1f3e6; color: #1d5b32; }
	.tm-fila .tm-pill--sem_pagamento { background: #fbe4e4; color: #8e1c20; }
	.tm-fila .tm-pill-data { display: block; margin-top: 2px; }

	.tm-fila #tm-print-ok p { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }

	/* miniatura da foto (já no enquadramento que vai para o cartão) */
	.tm-fila .tm-foto-btn { display: flex; flex-direction: column; align-items: center; gap: 3px; padding: 0; border: 0; background: none; cursor: pointer; }
	.tm-fila .tm-mini { position: relative; display: block; width: 42px; height: 55px; overflow: hidden; border: 1px solid #c3c4c7; border-radius: 4px; background: #e9ded0; }
	.tm-fila .tm-mini img { display: block; }
	.tm-fila .tm-foto-btn:hover .tm-mini { border-color: var(--wp-admin-theme-color, #2271b1); box-shadow: 0 0 0 1px var(--wp-admin-theme-color, #2271b1); }
	.tm-fila .tm-foto-btn:focus-visible { outline: 2px solid var(--wp-admin-theme-color, #2271b1); outline-offset: 2px; border-radius: 4px; }
	.tm-fila .tm-foto-btn__txt { font-size: 11px; color: var(--wp-admin-theme-color, #2271b1); }

	/* janela de ajuste da foto */
	.tm-modal { position: fixed; inset: 0; z-index: 100000; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(29, 35, 39, .62); }
	.tm-modal[hidden] { display: none; }
	.tm-modal__caixa { width: 100%; max-width: 400px; max-height: calc(100vh - 32px); overflow: auto; padding: 18px 20px 16px; background: #fff; border-radius: 8px; box-shadow: 0 20px 60px -20px rgba(0, 0, 0, .6); }
	.tm-modal__caixa h2 { margin: 0 0 4px; font-size: 16px; }
	.tm-modal__nome { font-weight: 400; color: #50575e; }
	.tm-modal__dica { margin: 0 0 12px; color: #50575e; font-size: 12.5px; line-height: 1.45; }
	.tm-quadro {
		position: relative;
		width: 304px;
		height: 396px;
		max-width: 100%;
		margin: 0 auto 12px;
		overflow: hidden;
		border: 2px solid #8e1c20;
		border-radius: 8px;
		background: #e9ded0;
		cursor: grab;
		touch-action: none;
		user-select: none;
	}
	.tm-quadro:active { cursor: grabbing; }
	.tm-quadro:focus-visible { outline: 3px solid var(--wp-admin-theme-color, #2271b1); outline-offset: 2px; }
	.tm-quadro img { position: absolute; max-width: none; pointer-events: none; -webkit-user-drag: none; }
	/* a faixa que a sigla cobre no cartão */
	.tm-quadro__sigla {
		position: absolute; left: 0; right: 0; bottom: 0; padding: 7px 0 9px; pointer-events: none;
		background: linear-gradient(to top, rgba(42, 31, 35, .62), rgba(42, 31, 35, 0));
		font-size: 24px; font-weight: 700; letter-spacing: .5em; text-indent: .5em; text-align: center; color: rgba(255, 255, 255, .92);
	}
	.tm-modal__zoom { display: flex; align-items: center; gap: 8px; margin: 0 auto 14px; max-width: 304px; }
	.tm-modal__zoom input[type="range"] { flex: 1; }
	.tm-modal__zoom button { min-width: 34px; padding: 0 8px; font-size: 18px; line-height: 1; }
	.tm-modal__acoes { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
	.tm-modal__msg { flex-basis: 100%; min-height: 1.3em; font-size: 12.5px; color: #8e1c20; }
	</style>

	<div class="wrap tm-fila">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Impressão dos UAI Cards', 'teste-mineires' ); ?></h1>
		<span class="tm-versao">v<?php echo esc_html( TM_VERSION ); ?></span>
		<hr class="wp-header-end" />

		<div id="tm-print-erro" class="notice notice-error" style="display:none"><p></p></div>
		<div id="tm-print-ok" class="notice notice-success" style="display:none">
			<p>
				<span><?php esc_html_e( 'A folha abriu em outra aba. Depois de imprimir, tire estes cartões da fila:', 'teste-mineires' ); ?></span>
				<?php if ( $mostra_marcar ) : ?>
					<button type="button" class="button button-small" id="tm-ok-marcar"><?php esc_html_e( 'Marcar como impressos', 'teste-mineires' ); ?></button>
				<?php endif; ?>
			</p>
		</div>

		<?php tm_print_notice(); ?>

		<p class="tm-intro">
			<?php esc_html_e( 'Marque os cartões, escolha quantos cabem por folha e clique em "Imprimir selecionados". Cada usuário ocupa uma faixa da folha A4, com a frente e o verso lado a lado (90 × 60 mm cada face). O cartão sai sempre com tinta vermelha e fundo branco.', 'teste-mineires' ); ?>
		</p>
		<details class="tm-dicas">
			<summary><?php esc_html_e( 'Dicas para a impressão sair no tamanho certo', 'teste-mineires' ); ?></summary>
			<p><?php esc_html_e( 'Aberto, o par frente e verso ocupa 180 dos 210 mm da folha, sobrando 1,5 cm de cada lado. Na janela de impressão use papel A4 e escala 100%, sem "ajustar à página". Se a sua impressora cortar as bordas, escolha "2 por folha": ela vira os cartões de lado e deixa margem de sobra.', 'teste-mineires' ); ?></p>
		</details>

		<h2 class="nav-tab-wrapper" style="margin-bottom:14px">
			<?php foreach ( $abas as $chave => $rotulo ) : ?>
				<a class="nav-tab <?php echo $filtro === $chave ? 'nav-tab-active' : ''; ?>"
					href="<?php echo esc_url( tm_print_url( array( 'filtro' => $chave, 'busca' => $busca ) ) ); ?>">
					<?php echo esc_html( $rotulo ); ?>
					<?php if ( 'aguardando' === $chave && $aguardando ) : ?>
						<span class="count">(<?php echo (int) $aguardando; ?>)</span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</h2>

		<form method="get" class="tm-busca">
			<input type="hidden" name="post_type" value="tm_question" />
			<input type="hidden" name="page" value="tm-print" />
			<input type="hidden" name="filtro" value="<?php echo esc_attr( $filtro ); ?>" />
			<input type="search" name="busca" value="<?php echo esc_attr( $busca ); ?>"
				placeholder="<?php esc_attr_e( 'Nome, e-mail ou NU', 'teste-mineires' ); ?>"
				aria-label="<?php esc_attr_e( 'Buscar cartões', 'teste-mineires' ); ?>" />
			<button type="submit" class="button"><?php esc_html_e( 'Buscar', 'teste-mineires' ); ?></button>
			<?php if ( '' !== $busca ) : ?>
				<a class="button-link" style="align-self:center" href="<?php echo esc_url( tm_print_url( array( 'filtro' => $filtro ) ) ); ?>"><?php esc_html_e( 'limpar busca', 'teste-mineires' ); ?></a>
			<?php endif; ?>
		</form>

		<form method="post" id="tm-form">
			<?php wp_nonce_field( 'tm_print' ); ?>
			<input type="hidden" name="filtro" value="<?php echo esc_attr( $filtro ); ?>" />
			<input type="hidden" name="busca" value="<?php echo esc_attr( $busca ); ?>" />
			<input type="hidden" name="tm_do" id="tm-do" value="" />

			<div class="tm-bar">
				<fieldset class="tm-lay">
					<legend class="screen-reader-text"><?php esc_html_e( 'Cartões por folha', 'teste-mineires' ); ?></legend>
					<?php foreach ( $arranjos as $n => $textos ) : ?>
						<label class="tm-lay__op">
							<input type="radio" name="pf" value="<?php echo (int) $n; ?>" <?php checked( tm_per_sheet(), $n ); ?> />
							<span class="tm-lay__fig tm-lay__fig--<?php echo (int) $n; ?>" aria-hidden="true">
								<?php echo str_repeat( '<i></i>', (int) $n ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</span>
							<span class="tm-lay__txt">
								<strong><?php echo esc_html( $textos[0] ); ?></strong>
								<small><?php echo esc_html( $textos[1] ); ?></small>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<div class="tm-bar__acoes">
					<span class="tm-sel" id="tm-sel" aria-live="polite"><?php esc_html_e( 'Nenhum cartão marcado', 'teste-mineires' ); ?></span>
					<button type="submit" name="action" value="tm_print_sheet" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" formtarget="_blank" class="button button-primary" data-precisa-selecao>
						<?php esc_html_e( 'Imprimir selecionados', 'teste-mineires' ); ?>
					</button>
					<?php if ( $mostra_marcar ) : ?>
						<button type="submit" name="tm_do" value="marcar" class="button" data-precisa-selecao>
							<?php esc_html_e( 'Marcar como impressos', 'teste-mineires' ); ?>
						</button>
					<?php endif; ?>
					<?php if ( $mostra_devolver ) : ?>
						<button type="submit" name="tm_do" value="desmarcar" class="button" data-precisa-selecao>
							<?php esc_html_e( 'Devolver para a fila', 'teste-mineires' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<div class="tm-resumo">
				<span>
					<?php
					printf(
						/* translators: %d: quantidade */
						esc_html( _n( '%d cartão', '%d cartões', (int) $fila['total'], 'teste-mineires' ) ),
						(int) $fila['total']
					);
					?>
				</span>
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post( paginate_links( array(
						'base'      => tm_print_url( array( 'filtro' => $filtro, 'busca' => $busca, 'paged' => '%#%' ) ),
						'format'    => '',
						'current'   => (int) $fila['pagina'],
						'total'     => max( 1, (int) ceil( $fila['total'] / $fila['por_pagina'] ) ),
						'prev_text' => '‹',
						'next_text' => '›',
					) ) );
					?>
				</div>
			</div>

			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="tm-todos" aria-label="<?php esc_attr_e( 'Marcar todos', 'teste-mineires' ); ?>" /></td>
						<th style="width:74px"><?php esc_html_e( 'Foto', 'teste-mineires' ); ?></th>
						<th style="width:150px"><?php esc_html_e( 'Nº de usuário', 'teste-mineires' ); ?></th>
						<th><?php esc_html_e( 'Titular', 'teste-mineires' ); ?></th>
						<th style="width:150px"><?php esc_html_e( 'Mora em', 'teste-mineires' ); ?></th>
						<th style="width:90px"><?php esc_html_e( 'Pedido', 'teste-mineires' ); ?></th>
						<th style="width:130px"><?php esc_html_e( 'Emitido em', 'teste-mineires' ); ?></th>
						<th style="width:170px"><?php esc_html_e( 'Situação', 'teste-mineires' ); ?></th>
						<th style="width:70px"><span class="screen-reader-text"><?php esc_html_e( 'Ver', 'teste-mineires' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $fila['linhas'] ) : ?>
						<tr class="tm-vazio"><td colspan="9">
							<?php echo esc_html( '' !== $busca ? __( 'Nenhum cartão encontrado para essa busca.', 'teste-mineires' ) : ( isset( $vazio[ $filtro ] ) ? $vazio[ $filtro ] : $vazio['todos'] ) ); ?>
						</td></tr>
					<?php endif; ?>

					<?php foreach ( $fila['linhas'] as $linha ) : ?>
						<?php
						$card   = tm_card_data( $linha );
						$status = tm_card_status( $linha );
						?>
						<tr>
							<th scope="row" class="check-column">
								<input type="checkbox" name="ids[]" value="<?php echo esc_attr( $linha->id ); ?>"
									aria-label="<?php echo esc_attr( sprintf( /* translators: %s: nome */ __( 'Marcar %s', 'teste-mineires' ), $card['nome'] ) ); ?>" />
							</th>
							<td class="tm-fototd">
								<?php
								$grande = $linha->photo_id ? tm_card_photo_src( (int) $linha->photo_id, 'large' ) : null;
								$mini   = $linha->photo_id ? tm_card_photo_src( (int) $linha->photo_id, 'medium' ) : null;
								$aj     = $card['foto_ajuste'];
								?>
								<?php if ( $grande && $mini ) : ?>
									<button type="button" class="tm-foto-btn" title="<?php esc_attr_e( 'Ajustar a foto dentro do quadro do cartão', 'teste-mineires' ); ?>"
										data-id="<?php echo (int) $linha->id; ?>"
										data-nome="<?php echo esc_attr( $card['nome'] ); ?>"
										data-src="<?php echo esc_url( $grande[0] ); ?>"
										data-w="<?php echo (int) $grande[1]; ?>"
										data-h="<?php echo (int) $grande[2]; ?>"
										data-z="<?php echo esc_attr( $aj ? $aj['z'] : 1 ); ?>"
										data-u="<?php echo esc_attr( $aj ? $aj['u'] : 0.5 ); ?>"
										data-v="<?php echo esc_attr( $aj ? $aj['v'] : 0.5 ); ?>">
										<span class="tm-mini"><img loading="lazy" alt="" src="<?php echo esc_url( $mini[0] ); ?>" style="<?php echo esc_attr( tm_card_photo_style( $grande[1], $grande[2], $aj ) ); ?>" /></span>
										<span class="tm-foto-btn__txt"><?php esc_html_e( 'Ajustar', 'teste-mineires' ); ?></span>
									</button>
								<?php else : ?>
									<span class="tm-mut"><?php esc_html_e( 'sem foto', 'teste-mineires' ); ?></span>
								<?php endif; ?>
							</td>
							<td class="tm-num"><code><?php echo esc_html( $linha->card_number ); ?></code></td>
							<td class="tm-nome">
								<strong><?php echo esc_html( $card['nome'] ); ?></strong>
								<span class="tm-mut"><?php echo esc_html( $linha->email ); ?></span>
							</td>
							<td><?php echo '' !== $card['cidade'] ? esc_html( $card['cidade'] ) : '<span class="tm-mut">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
							<td>
								<?php if ( $linha->used_order ) : ?>
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . (int) $linha->used_order . '&action=edit' ) ); ?>">#<?php echo (int) $linha->used_order; ?></a>
								<?php else : ?>
									<span class="tm-mut">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								echo $linha->emitted_at
									? esc_html( mysql2date( 'd/m/Y H:i', $linha->emitted_at ) )
									: '<span class="tm-mut">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
								?>
							</td>
							<td>
								<span class="tm-pill tm-pill--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( tm_card_status_label( $status ) ); ?></span>
								<?php if ( 'impresso' === $status && ! empty( $linha->printed_at ) ) : ?>
									<span class="tm-mut tm-pill-data"><?php echo esc_html( mysql2date( 'd/m/Y H:i', $linha->printed_at ) ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<a class="button button-small" target="_blank" rel="noopener"
									href="<?php echo esc_url( tm_sheet_url( array( $linha->id ), null, true ) ); ?>">
									<?php esc_html_e( 'Ver', 'teste-mineires' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</form>
	</div>

	<div class="tm-modal" id="tm-foto-modal" hidden>
		<div class="tm-modal__caixa" role="dialog" aria-modal="true" aria-labelledby="tm-foto-titulo">
			<h2 id="tm-foto-titulo"><?php esc_html_e( 'Ajustar foto', 'teste-mineires' ); ?> <span class="tm-modal__nome" id="tm-foto-nome"></span></h2>
			<p class="tm-modal__dica"><?php esc_html_e( 'Arraste a foto para mover e use o controle abaixo (ou a roda do mouse) para ampliar. O quadro é do tamanho da foto no cartão; a faixa escura embaixo é coberta pela sigla.', 'teste-mineires' ); ?></p>
			<div class="tm-quadro" id="tm-quadro" tabindex="0" role="img" aria-label="<?php esc_attr_e( 'Quadro da foto. Use as setas para mover e + e - para ampliar.', 'teste-mineires' ); ?>">
				<img id="tm-quadro-img" alt="" draggable="false" />
				<div class="tm-quadro__sigla"><?php echo esc_html__( 'SIMG', 'teste-mineires' ); ?></div>
			</div>
			<div class="tm-modal__zoom">
				<button type="button" class="button" id="tm-z-menos" aria-label="<?php esc_attr_e( 'Reduzir', 'teste-mineires' ); ?>">&minus;</button>
				<input type="range" id="tm-z" min="1" max="3" step="0.01" value="1" aria-label="<?php esc_attr_e( 'Ampliar', 'teste-mineires' ); ?>" />
				<button type="button" class="button" id="tm-z-mais" aria-label="<?php esc_attr_e( 'Ampliar', 'teste-mineires' ); ?>">+</button>
			</div>
			<div class="tm-modal__acoes">
				<button type="button" class="button button-primary" id="tm-foto-salvar"><?php esc_html_e( 'Salvar', 'teste-mineires' ); ?></button>
				<button type="button" class="button" id="tm-foto-reset"><?php esc_html_e( 'Centralizar', 'teste-mineires' ); ?></button>
				<button type="button" class="button-link" id="tm-foto-fechar"><?php esc_html_e( 'Cancelar', 'teste-mineires' ); ?></button>
				<span class="tm-modal__msg" id="tm-foto-msg" aria-live="polite"></span>
			</div>
		</div>
	</div>

	<script>
	( function () {
		var form = document.getElementById( 'tm-form' );
		if ( ! form ) { return; }

		var sel = document.getElementById( 'tm-sel' ),
			todos = document.getElementById( 'tm-todos' ),
			acoes = form.querySelectorAll( '[data-precisa-selecao]' ),
			aviso = document.getElementById( 'tm-print-erro' ),
			ok = document.getElementById( 'tm-print-ok' );

		function caixas() { return form.querySelectorAll( 'input[name="ids[]"]' ); }

		// Contador, botões que dependem de seleção e destaque das linhas marcadas.
		function atualizar() {
			var total = caixas().length, n = form.querySelectorAll( 'input[name="ids[]"]:checked' ).length;
			sel.textContent = n === 0 ? 'Nenhum cartão marcado' : ( n === 1 ? '1 cartão marcado' : n + ' cartões marcados' );
			sel.classList.toggle( 'is-on', n > 0 );
			acoes.forEach( function ( b ) { b.disabled = n === 0; } );
			if ( todos ) { todos.checked = total > 0 && n === total; todos.indeterminate = n > 0 && n < total; }
			caixas().forEach( function ( c ) { c.closest( 'tr' ).classList.toggle( 'is-marcado', c.checked ); } );
		}

		form.addEventListener( 'change', function ( e ) {
			if ( e.target === todos ) { caixas().forEach( function ( c ) { c.checked = todos.checked; } ); }
			if ( e.target === todos || e.target.name === 'ids[]' ) { atualizar(); }
		} );

		// Clicar em qualquer parte da linha marca ou desmarca.
		form.querySelector( 'tbody' ).addEventListener( 'click', function ( e ) {
			if ( e.target.closest( 'a, button, input, label' ) ) { return; }
			var c = e.target.closest( 'tr' ) && e.target.closest( 'tr' ).querySelector( 'input[name="ids[]"]' );
			if ( c ) { c.checked = ! c.checked; atualizar(); }
		} );

		// Garante que "marcar" e "devolver" chegam ao servidor mesmo que algum script do site desative o botão ao enviar.
		form.querySelectorAll( 'button[name="tm_do"]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () { document.getElementById( 'tm-do' ).value = b.value; } );
		} );

		var marcarAviso = document.getElementById( 'tm-ok-marcar' );
		if ( marcarAviso ) {
			marcarAviso.addEventListener( 'click', function () {
				document.getElementById( 'tm-do' ).value = 'marcar';
				form.submit();
			} );
		}

		function erro( msg ) { ok.style.display = 'none'; aviso.style.display = 'block'; aviso.querySelector( 'p' ).textContent = msg; aviso.scrollIntoView( { block: 'center' } ); }

		// "Imprimir selecionados": busca a folha por AJAX e escreve numa aba nova. Nenhum redirecionamento,
		// menu ou cache do site entra no meio; se algo der errado, o motivo aparece escrito na tela.
		var botao = form.querySelector( 'button[value="tm_print_sheet"]' );
		if ( botao && window.fetch ) {
			botao.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				aviso.style.display = 'none';
				ok.style.display = 'none';
				if ( ! form.querySelector( 'input[name="ids[]"]:checked' ) ) { erro( 'Marque pelo menos um cartão.' ); return; }
				var aba = window.open( '', '_blank' ); // aberta já no clique, para o navegador não bloquear
				if ( ! aba ) { erro( 'O navegador bloqueou a aba nova. Libere pop-ups para este site e tente de novo.' ); return; }
				aba.document.write( '<p style="font-family:sans-serif">Montando a folha…</p>' );
				var dados = new FormData( form );
				dados.set( 'action', 'tm_print_sheet' );
				fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: dados } )
					.then( function ( r ) { return r.text().then( function ( t ) { return { r: r, t: t }; } ); } )
					.then( function ( x ) {
						if ( x.r.ok && x.t.indexOf( 'tmc-frame' ) !== -1 ) {
							aba.document.open(); aba.document.write( x.t ); aba.document.close();
							ok.style.display = 'block';
						} else {
							aba.close();
							erro( 'O site não devolveu a folha (HTTP ' + x.r.status + ( x.r.redirected ? ', redirecionado para ' + x.r.url : '' ) + '). Resposta: ' + x.t.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).slice( 0, 220 ) );
						}
					} )
					.catch( function ( e ) { aba.close(); erro( 'Falha ao pedir a folha: ' + e.message ); } );
			} );
		}

		atualizar();

		/* ------------------------------------------------------------------
		 * Ajuste da foto dentro do quadro (mover e ampliar)
		 * ---------------------------------------------------------------- */
		var modal = document.getElementById( 'tm-foto-modal' ),
			quadro = document.getElementById( 'tm-quadro' ),
			qimg = document.getElementById( 'tm-quadro-img' ),
			zr = document.getElementById( 'tm-z' ),
			msg = document.getElementById( 'tm-foto-msg' ),
			RAZAO = 304 / 396, // largura ÷ altura do quadro da foto no cartão
			f = null, gatilho = null, arrasto = null; // f = foto aberta: { id, w, h, z, u, v }

		function geom( z ) {
			var a = f.w / f.h, wp, hp;
			if ( a >= RAZAO ) { hp = 100 * z; wp = hp * a / RAZAO; } else { wp = 100 * z; hp = wp * RAZAO / a; }
			return { wp: wp, hp: hp };
		}
		function limpa() {
			f.z = Math.min( 3, Math.max( 1, f.z ) );
			var g = geom( f.z ), mx = 50 / g.wp, my = 50 / g.hp;
			f.u = Math.min( 1 - mx, Math.max( mx, f.u ) );
			f.v = Math.min( 1 - my, Math.max( my, f.v ) );
		}
		function estilo( el ) {
			var g = geom( f.z );
			el.style.position = 'absolute'; el.style.maxWidth = 'none';
			el.style.left = ( 50 - f.u * g.wp ) + '%'; el.style.top = ( 50 - f.v * g.hp ) + '%';
			el.style.width = g.wp + '%'; el.style.height = g.hp + '%';
		}
		function desenha() { limpa(); estilo( qimg ); zr.value = f.z; }

		function abrir( btn ) {
			gatilho = btn;
			f = { id: btn.dataset.id, w: +btn.dataset.w, h: +btn.dataset.h, z: +btn.dataset.z, u: +btn.dataset.u, v: +btn.dataset.v };
			document.getElementById( 'tm-foto-nome' ).textContent = '— ' + btn.dataset.nome;
			msg.textContent = '';
			qimg.src = btn.dataset.src;
			modal.hidden = false;
			desenha();
			quadro.focus();
		}
		function fechar() { modal.hidden = true; f = null; arrasto = null; if ( gatilho ) { gatilho.focus(); } }

		form.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.tm-foto-btn' );
			if ( b ) { e.preventDefault(); abrir( b ); }
		} );
		document.getElementById( 'tm-foto-fechar' ).addEventListener( 'click', fechar );
		modal.addEventListener( 'mousedown', function ( e ) { if ( e.target === modal ) { fechar(); } } );
		document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && ! modal.hidden ) { fechar(); } } );

		// Arrastar com o mouse ou o dedo.
		quadro.addEventListener( 'pointerdown', function ( e ) {
			arrasto = { x: e.clientX, y: e.clientY, u: f.u, v: f.v };
			quadro.setPointerCapture( e.pointerId );
		} );
		quadro.addEventListener( 'pointermove', function ( e ) {
			if ( ! arrasto || ! f ) { return; }
			var g = geom( f.z ), r = quadro.getBoundingClientRect();
			// a foto acompanha o ponteiro: andar uma fração do quadro muda u/v na proporção inversa do tamanho dela
			f.u = arrasto.u - ( ( e.clientX - arrasto.x ) / r.width ) * 100 / g.wp;
			f.v = arrasto.v - ( ( e.clientY - arrasto.y ) / r.height ) * 100 / g.hp;
			desenha();
		} );
		function solta() { arrasto = null; }
		quadro.addEventListener( 'pointerup', solta );
		quadro.addEventListener( 'pointercancel', solta );

		// Ampliar: controle, botões, roda do mouse e teclado.
		zr.addEventListener( 'input', function () { f.z = +zr.value; desenha(); } );
		document.getElementById( 'tm-z-menos' ).addEventListener( 'click', function () { f.z -= 0.1; desenha(); } );
		document.getElementById( 'tm-z-mais' ).addEventListener( 'click', function () { f.z += 0.1; desenha(); } );
		quadro.addEventListener( 'wheel', function ( e ) { e.preventDefault(); f.z -= e.deltaY * 0.0015; desenha(); }, { passive: false } );
		quadro.addEventListener( 'keydown', function ( e ) {
			var g = geom( f.z ), passo = 3, ok = true; // 3% do quadro por toque
			if ( e.key === 'ArrowLeft' ) { f.u -= passo / g.wp; }
			else if ( e.key === 'ArrowRight' ) { f.u += passo / g.wp; }
			else if ( e.key === 'ArrowUp' ) { f.v -= passo / g.hp; }
			else if ( e.key === 'ArrowDown' ) { f.v += passo / g.hp; }
			else if ( e.key === '+' || e.key === '=' ) { f.z += 0.1; }
			else if ( e.key === '-' ) { f.z -= 0.1; }
			else { ok = false; }
			if ( ok ) { e.preventDefault(); desenha(); }
		} );

		document.getElementById( 'tm-foto-reset' ).addEventListener( 'click', function () { f.z = 1; f.u = 0.5; f.v = 0.5; desenha(); } );

		document.getElementById( 'tm-foto-salvar' ).addEventListener( 'click', function () {
			var salvar = this, btn = gatilho;
			limpa();
			msg.textContent = 'Salvando…';
			salvar.disabled = true;
			var d = new FormData();
			d.set( 'action', 'tm_photo_save' );
			d.set( 'nonce', <?php echo wp_json_encode( wp_create_nonce( 'tm_foto' ) ); ?> );
			d.set( 'id', f.id ); d.set( 'z', f.z ); d.set( 'u', f.u ); d.set( 'v', f.v );
			fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: d } )
				.then( function ( r ) { return r.ok ? r.json() : { success: false, data: { message: 'O site respondeu HTTP ' + r.status + '. Atualize a página e tente de novo.' } }; } )
				.then( function ( res ) {
					salvar.disabled = false;
					if ( ! res || ! res.success ) { msg.textContent = ( res && res.data && res.data.message ) || 'Não consegui salvar.'; return; }
					// atualiza a miniatura da linha e os dados do botão
					btn.dataset.z = res.data.z; btn.dataset.u = res.data.u; btn.dataset.v = res.data.v;
					var aberta = f;
					f = { w: +btn.dataset.w, h: +btn.dataset.h, z: +res.data.z, u: +res.data.u, v: +res.data.v };
					estilo( btn.querySelector( '.tm-mini img' ) );
					f = aberta;
					if ( gatilho === btn && ! modal.hidden ) { fechar(); }
				} )
				.catch( function ( e ) { salvar.disabled = false; msg.textContent = 'Falha ao salvar: ' + e.message; } );
		} );
	}() );
	</script>
	<?php
}

/** Recados depois de uma ação. */
function tm_print_notice() {
	$msg = isset( $_GET['tm_msg'] ) ? sanitize_key( wp_unslash( $_GET['tm_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$n   = isset( $_GET['tm_n'] ) ? absint( $_GET['tm_n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( ! $msg ) {
		return;
	}

	$textos = array(
		'vazio'     => array( 'warning', __( 'Marque pelo menos um cartão.', 'teste-mineires' ) ),
		'impressos' => array( 'success', sprintf(
			/* translators: %d: quantidade */
			_n( '%d cartão marcado como impresso.', '%d cartões marcados como impressos.', $n, 'teste-mineires' ),
			$n
		) ),
		'reabertos' => array( 'success', sprintf(
			/* translators: %d: quantidade */
			_n( '%d cartão voltou para a fila.', '%d cartões voltaram para a fila.', $n, 'teste-mineires' ),
			$n
		) ),
	);

	if ( ! isset( $textos[ $msg ] ) ) {
		return;
	}

	printf(
		'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
		esc_attr( $textos[ $msg ][0] ),
		esc_html( $textos[ $msg ][1] )
	);
}

/* -------------------------------------------------------------------------
 * 4. A folha A4
 * ---------------------------------------------------------------------- */

/**
 * Desenha a folha pronta para a impressora e encerra a requisição.
 *
 * O cartão é sempre vermelho, com fundo branco.
 *
 * As três arrumações, em milímetros de A4 (210 × 297):
 *
 *   4 por folha — pares em pé, um embaixo do outro. O par aberto tem 180 mm,
 *                 sobram 15 mm de cada lado.
 *   3 por folha — igual, com bem mais ar entre um cartão e outro.
 *   2 por folha — os pares viram de lado (180 mm passam a ser a altura) e
 *                 ficam dois em pé lado a lado, para impressora que não
 *                 chega perto da borda.
 *
 * @param array    $ids       IDs das tentativas.
 * @param int|null $por_folha 4, 3 ou 2.
 */
function tm_render_sheet( $ids, $por_folha = null ) {
	$cartoes   = tm_attempts_by_ids( $ids );
	$por_folha = tm_per_sheet( $por_folha );
	$vazado    = false; // fundo sempre branco
	$folhas    = max( 1, (int) ceil( count( $cartoes ) / $por_folha ) );
	$deitado   = ( 2 === $por_folha );

	// Altura útil da folha, em mm. Não são os 297 mm inteiros do A4: o Chrome
	// joga a folha para a página seguinte quando ela encosta na altura exata
	// da página, e sobra uma folha em branco no meio do PDF.
	$util = 290;

	// Folga entre uma faixa e outra. Com o cartão em 90 × 60 mm sobra papel
	// de verdade mesmo com quatro por folha (4 × 60 mm são 240 mm), mas a
	// folga segue curta: é melhor sobrar margem embaixo do que arriscar
	// empurrar a última faixa para uma segunda folha.
	$folga = ( 4 === $por_folha ) ? 3 : 6;

	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );

	$css_cartao = @file_get_contents( TM_DIR . 'assets/card.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php esc_html_e( 'UAI Cards — impressão', 'teste-mineires' ); ?></title>
	<link rel="preconnect" href="https://fonts.googleapis.com" />
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;700&display=swap" />
	<style>
	<?php echo $css_cartao; // phpcs:ignore WordPress.Security.EscapingOutput ?>

	/* ---------------------------------------------------- a folha */
	@page { size: A4 portrait; margin: 0; }

	* { box-sizing: border-box; }

	body {
		margin: 0;
		padding: 18px 0 60px;
		background: #e9e9ec;
		font-family: Inter, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
		color: #222228;
		-webkit-print-color-adjust: exact;
		print-color-adjust: exact;
	}

	.tm-folha {
		position: relative;
		width: 210mm;
		height: <?php echo (int) $util; ?>mm;
		margin: 0 auto 8mm;
		background: #fff;
		box-shadow: 0 10px 30px -18px rgba(0, 0, 0, .5);
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: center;
		gap: <?php echo esc_html( rtrim( rtrim( number_format( $folga, 2, '.', '' ), '0' ), '.' ) ); ?>mm;
		overflow: hidden;
	}

	.tm-linha { display: flex; justify-content: center; }

	/* legenda + cartão andam juntos: é este bloco que vira de lado no 2 por folha */
	.tm-grupo {
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: <?php echo ( 4 === $por_folha ) ? '.8' : '1.6'; ?>mm;
	}

	/* frente e verso encostadas: a divisa entre elas é a dobra */
	.tm-par { position: relative; display: flex; gap: 0; }

	/* marcas da dobra, fora do cartão, em cima e embaixo */
	.tm-par::before,
	.tm-par::after {
		content: "";
		position: absolute;
		left: 50%;
		border-left: .2mm dashed #a9a9b0;
	}

	<?php if ( 4 === $por_folha ) : ?>
	.tm-par::before { top: -1.5mm; height: 1.1mm; }
	.tm-par::after { bottom: -1.5mm; height: 1.1mm; }
	.tm-corte { outline-offset: .6mm; }
	.tm-legenda { font-size: 6pt; }
	<?php elseif ( $deitado ) : ?>
	.tm-par::before { top: -4.2mm; height: 2.6mm; }
	.tm-par::after { bottom: -4.2mm; height: 2.6mm; }
	.tm-corte { outline-offset: 2mm; }
	.tm-legenda { font-size: 7pt; }
	<?php else : ?>
	/* o par aberto tem 180 dos 210 mm da folha; a guia de corte fica rente ao
	   cartão, para o recorte sair no tamanho certo */
	.tm-par::before { top: -3mm; height: 2mm; }
	.tm-par::after { bottom: -3mm; height: 2mm; }
	.tm-corte { outline-offset: .6mm; }
	.tm-legenda { font-size: 7pt; }
	<?php endif; ?>

	<?php if ( $deitado ) : ?>
	/* dois por folha: os pares viram 90° e ficam lado a lado, em pé */
	.tm-folha {
		flex-direction: row;
		align-items: center;
		justify-content: center;
		gap: 14mm;
	}
	.tm-linha {
		position: relative;
		width: 74mm;
		height: 210mm;
		flex: none;

		/* O bloco girado continua ocupando 180 mm de LARGURA no cálculo do
		   navegador, mesmo virado. Sem isto o Chrome enxerga uma página larga
		   demais e encolhe a folha inteira — os cartões saíam menores que o
		   tamanho pedido. O contain: strict prende a caixa ao que está escrito
		   aqui; funciona porque a largura e a altura vêm declaradas. */
		contain: strict;
	}
	.tm-grupo {
		position: absolute;
		top: 50%;
		left: 50%;
		transform: translate(-50%, -50%) rotate(90deg);
	}
	<?php endif; ?>

	/* guia de corte em volta do par inteiro */
	.tm-corte {
		outline: .2mm dashed #b4b4bb;
		line-height: 0;
	}

	.tm-legenda {
		margin: 0;
		line-height: 1.2;
		color: #7e7e87;
		text-align: center;
		letter-spacing: .01em;
		white-space: nowrap;
		overflow: hidden;
		max-width: 204mm;
	}
	.tm-legenda strong { color: #4c4c53; font-weight: 600; }
	.tm-legenda .tm-alerta { color: #a3231f; font-weight: 600; }

	.tm-vazio { padding: 40mm 20mm; text-align: center; color: #8a8a92; }

	/* ------------------------------------------------ barra de cima */
	.tm-barra {
		position: sticky;
		top: 0;
		z-index: 20;
		width: 210mm;
		margin: 0 auto 14px;
		padding: 12px 16px;
		background: #fff;
		border: 1px solid #d8d8dc;
		border-radius: 10px;
		font-size: 13px;
		box-shadow: 0 6px 18px -14px rgba(0, 0, 0, .45);
	}
	.tm-barra__topo { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
	.tm-barra__linha { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
	.tm-barra__botoes { display: inline-flex; align-items: center; gap: 8px; }
	.tm-barra__txt { color: #3b3b42; font-size: 14px; }
	.tm-barra__txt strong { color: #222228; }
	.tm-barra__volta { color: #8e1c20; font-weight: 600; text-decoration: none; }
	.tm-barra__volta:hover { text-decoration: underline; }

	/* troca de arrumação sem voltar à fila */
	.tm-barra__lay { display: inline-flex; border: 1px solid #d0d0d6; border-radius: 999px; overflow: hidden; }
	.tm-barra__lay a {
		padding: 7px 12px;
		color: #4c4c53;
		text-decoration: none;
		font-weight: 500;
		border-left: 1px solid #e3e3e7;
	}
	.tm-barra__lay a:first-child { border-left: 0; }
	.tm-barra__lay a:hover { background: #f5f5f7; }
	.tm-barra__lay a.is-on { background: #fbeaea; color: #8e1c20; font-weight: 700; }

	.tm-barra__dicas {
		flex-basis: 100%;
		margin: 10px 0 0;
		padding: 10px 0 0 18px;
		border-top: 1px solid #ececef;
		font-size: 12px;
		line-height: 1.5;
		color: #5f5f67;
	}
	.tm-barra__dicas li + li { margin-top: 2px; }

	.tm-barra button,
	.tm-barra a.tm-bt {
		font: inherit;
		font-weight: 600;
		padding: 9px 16px;
		border-radius: 999px;
		border: 1px solid #c4272c;
		background: #c4272c;
		color: #fff;
		text-decoration: none;
		cursor: pointer;
	}
	.tm-barra a.tm-bt--ghost,
	.tm-barra button.tm-bt--ghost {
		background: transparent;
		color: #8e1c20;
	}

	@media print {
		body { padding: 0; background: #fff; }
		.tm-nao-imprime { display: none !important; }
		.tm-folha {
			margin: 0;
			box-shadow: none;
			break-after: page;
			page-break-after: always;
		}
		.tm-folha:last-of-type { break-after: auto; page-break-after: auto; }
	}
	</style>
</head>
<body>

<?php
$ids_folha = array_map( static function ( $l ) {
	return (int) $l->id;
}, $cartoes );
?>
<div class="tm-barra tm-nao-imprime">
	<div class="tm-barra__topo">
		<span class="tm-barra__txt">
			<strong><?php echo esc_html( sprintf( _n( '%d cartão', '%d cartões', count( $cartoes ), 'teste-mineires' ), count( $cartoes ) ) ); ?></strong>
			<?php echo esc_html( sprintf( _n( 'em %d folha A4', 'em %d folhas A4', $folhas, 'teste-mineires' ), $folhas ) ); ?>
		</span>
		<a class="tm-barra__volta" href="<?php echo esc_url( tm_print_url() ); ?>">&larr; <?php esc_html_e( 'Voltar à fila', 'teste-mineires' ); ?></a>
	</div>

	<div class="tm-barra__linha">
		<span class="tm-barra__lay" role="group" aria-label="<?php esc_attr_e( 'Cartões por folha', 'teste-mineires' ); ?>">
			<?php foreach ( array( 4, 3, 2 ) as $opcao ) : ?>
				<a href="<?php echo esc_url( tm_sheet_url( $ids_folha, $opcao, true ) ); ?>"
					<?php echo $opcao === $por_folha ? 'class="is-on" aria-current="true"' : ''; ?>>
					<?php echo esc_html( sprintf( /* translators: %d: cartões por folha */ __( '%d por folha', 'teste-mineires' ), $opcao ) ); ?>
				</a>
			<?php endforeach; ?>
		</span>

		<span class="tm-barra__botoes">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="tm_mark_printed" />
				<?php wp_nonce_field( 'tm_print' ); ?>
				<?php foreach ( $cartoes as $linha ) : ?>
					<input type="hidden" name="ids[]" value="<?php echo esc_attr( $linha->id ); ?>" />
				<?php endforeach; ?>
				<button type="submit" class="tm-bt--ghost"><?php esc_html_e( 'Já imprimi — dar baixa', 'teste-mineires' ); ?></button>
			</form>
			<button type="button" onclick="window.print()"><?php esc_html_e( 'Imprimir', 'teste-mineires' ); ?></button>
		</span>
	</div>

	<ul class="tm-barra__dicas">
		<li><?php esc_html_e( 'Na janela de impressão: papel A4, escala 100%, sem "ajustar à página".', 'teste-mineires' ); ?></li>
		<li><?php esc_html_e( 'Depois da primeira folha, meça um cartão com a régua: fechado ele tem de dar 10,2 × 6,8 cm, o tamanho do RG. Se der menos, a impressora reduziu.', 'teste-mineires' ); ?></li>
		<?php if ( 4 === $por_folha ) : ?>
			<li><?php esc_html_e( 'Nesta arrumação o par aberto ocupa 20,4 dos 21 cm da folha: se as bordas saírem cortadas, troque para "2 por folha".', 'teste-mineires' ); ?></li>
		<?php endif; ?>
		<?php if ( $deitado ) : ?>
			<li><?php esc_html_e( 'Aqui os cartões saem deitados: gire a folha para recortar.', 'teste-mineires' ); ?></li>
		<?php endif; ?>
	</ul>
</div>

<?php echo tm_card_bg_defs(); // phpcs:ignore WordPress.Security.EscapingOutput ?>

<?php if ( ! $cartoes ) : ?>
	<div class="tm-folha"><p class="tm-vazio"><?php esc_html_e( 'Nenhum cartão selecionado.', 'teste-mineires' ); ?></p></div>
<?php endif; ?>

<?php foreach ( array_chunk( $cartoes, $por_folha ) as $folha ) : ?>
	<div class="tm-folha tm-folha--<?php echo (int) $por_folha; ?>">
		<?php foreach ( $folha as $linha ) : ?>
			<?php $card = tm_card_data( $linha ); ?>
			<div class="tm-linha">
				<div class="tm-grupo">
					<p class="tm-legenda">
						<strong><?php echo esc_html( $card['numero'] ); ?></strong> ·
						<?php echo esc_html( $card['nome'] ); ?>
						<?php if ( $linha->used_order ) : ?>
							· <?php printf( esc_html__( 'pedido #%d', 'teste-mineires' ), (int) $linha->used_order ); ?>
						<?php else : ?>
							· <span class="tm-alerta"><?php esc_html_e( 'sem pagamento', 'teste-mineires' ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $linha->printed_at ) ) : ?>
							· <span class="tm-alerta"><?php esc_html_e( 'reimpressão', 'teste-mineires' ); ?></span>
						<?php endif; ?>
					</p>

					<div class="tm-corte">
						<div class="tm-par">
							<?php echo tm_card_frame( tm_card_front( $card, $vazado ), 'mm', TM_CARD_MM_W, $vazado ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
							<?php echo tm_card_frame( tm_card_back( $card, $vazado ), 'mm', TM_CARD_MM_W, $vazado ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
						</div>
					</div>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
<?php endforeach; ?>

<script>
// espera as fotos carregarem antes de chamar a impressão
window.addEventListener( 'load', function () {
	if ( window.location.search.indexOf( 'auto=0' ) === -1 ) {
		window.setTimeout( function () { window.print(); }, 350 );
	}
} );
</script>

</body>
</html>
	<?php
}
