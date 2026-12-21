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

/** Fundo do cartão pedido na tela: 'vazado' (vinil) ou 'branco' (padrão). */
function tm_sheet_bg( $valor = null ) {
	$valor = ( null === $valor ) ? tm_card_bg_mode() : (string) $valor;

	return ( 'vazado' === $valor ) ? 'vazado' : 'branco';
}

/** Tinta pedida na tela: 'vermelho' (padrão) ou 'verde' (como o RG). */
function tm_sheet_ink( $valor = null ) {
	$valor = ( null === $valor ) ? tm_card_ink() : (string) $valor;

	return ( 'verde' === $valor ) ? 'verde' : 'vermelho';
}

/** Endereço da folha pronta para imprimir. */
function tm_sheet_url( $ids, $por_folha = null, $fundo = null, $cor = null ) {
	$ids = implode( ',', array_map( 'absint', (array) $ids ) );

	// Não usar wp_nonce_url() aqui: ele devolve o endereço com "&amp;", e no
	// redirecionamento o navegador perdia o "page=tm-print" e caía na lista de perguntas.
	// Quem imprime este endereço em HTML já passa por esc_url().
	return add_query_arg(
		'_wpnonce',
		wp_create_nonce( 'tm_sheet_' . $ids ),
		tm_print_url( array(
			'tm_sheet' => 1,
			'ids'      => $ids,
			'pf'       => tm_per_sheet( $por_folha ),
			'fundo'    => tm_sheet_bg( $fundo ),
			'cor'      => tm_sheet_ink( $cor ),
		) )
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
		$fundo     = isset( $_GET['fundo'] ) ? sanitize_key( wp_unslash( $_GET['fundo'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cor       = isset( $_GET['cor'] ) ? sanitize_key( wp_unslash( $_GET['cor'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		tm_render_sheet( array_map( 'absint', array_filter( explode( ',', $ids ) ) ), $por_folha, $fundo, $cor );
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
		$fundo     = isset( $_POST['fundo'] ) ? tm_sheet_bg( sanitize_key( wp_unslash( $_POST['fundo'] ) ) ) : tm_sheet_bg();
		$cor       = isset( $_POST['cor'] ) ? tm_sheet_ink( sanitize_key( wp_unslash( $_POST['cor'] ) ) ) : tm_sheet_ink();

		// guarda as preferências para a próxima vez
		update_option( 'tm_per_sheet', $por_folha );
		update_option( 'tm_card_bg', $fundo );
		update_option( 'tm_card_ink', $cor );

		// Desenha a folha na própria resposta, sem redirecionar: assim nenhum cache, plugin de
		// segurança ou reescrita de endereço do servidor consegue desviar ou cortar o link.
		tm_render_sheet( $ids, $por_folha, $fundo, $cor );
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
	$fundo     = isset( $_POST['fundo'] ) ? tm_sheet_bg( sanitize_key( wp_unslash( $_POST['fundo'] ) ) ) : tm_sheet_bg();
	$cor       = isset( $_POST['cor'] ) ? tm_sheet_ink( sanitize_key( wp_unslash( $_POST['cor'] ) ) ) : tm_sheet_ink();

	update_option( 'tm_per_sheet', $por_folha );
	update_option( 'tm_card_bg', $fundo );
	update_option( 'tm_card_ink', $cor );

	tm_render_sheet( $ids, $por_folha, $fundo, $cor );
	exit;
}
add_action( 'admin_post_tm_print_sheet', 'tm_print_sheet_from_post' );
// O botão da tela busca a folha por AJAX e a escreve numa aba nova (não depende de navegação).
add_action( 'wp_ajax_tm_print_sheet', 'tm_print_sheet_from_post' );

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

	$fila = tm_print_queue( $filtro, array( 'busca' => $busca, 'pagina' => $pagina, 'por_pagina' => 40 ) );

	$abas = array(
		'aguardando'    => __( 'Aguardando impressão', 'teste-mineires' ),
		'impresso'      => __( 'Já impressos', 'teste-mineires' ),
		'sem_pagamento' => __( 'Aprovados sem pagar', 'teste-mineires' ),
		'todos'         => __( 'Todos', 'teste-mineires' ),
	);

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Impressão dos UAI Cards', 'teste-mineires' ); ?> <small style="font-size:12px;color:#888;font-weight:400">v<?php echo esc_html( TM_VERSION ); ?></small></h1>
		<div id="tm-print-erro" class="notice notice-error" style="display:none"><p></p></div>

		<p class="description" style="max-width:70ch">
			<?php esc_html_e( 'Marque os cartões e clique em "Imprimir selecionados". Cada usuário ocupa uma faixa da folha A4, com a frente e o verso lado a lado (90 × 60 mm cada face) e a linha de corte em volta. Aberto, o par ocupa 180 dos 210 mm da folha, sobrando 1,5 cm de cada lado. Se a sua impressora cortar as bordas, use "2 por folha", que vira os cartões de lado e deixa margem de sobra.', 'teste-mineires' ); ?>
		</p>

		<?php tm_print_notice(); ?>

		<h2 class="nav-tab-wrapper" style="margin-bottom:12px">
			<?php foreach ( $abas as $chave => $rotulo ) : ?>
				<a class="nav-tab <?php echo $filtro === $chave ? 'nav-tab-active' : ''; ?>"
					href="<?php echo esc_url( tm_print_url( array( 'filtro' => $chave, 'busca' => $busca ) ) ); ?>">
					<?php echo esc_html( $rotulo ); ?>
				</a>
			<?php endforeach; ?>
		</h2>

		<form method="get" style="margin:12px 0">
			<input type="hidden" name="post_type" value="tm_question" />
			<input type="hidden" name="page" value="tm-print" />
			<input type="hidden" name="filtro" value="<?php echo esc_attr( $filtro ); ?>" />
			<p class="search-box">
				<input type="search" name="busca" value="<?php echo esc_attr( $busca ); ?>"
					placeholder="<?php esc_attr_e( 'Nome, e-mail ou NU', 'teste-mineires' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Buscar', 'teste-mineires' ); ?></button>
			</p>
		</form>

		<form method="post">
			<?php wp_nonce_field( 'tm_print' ); ?>
			<input type="hidden" name="filtro" value="<?php echo esc_attr( $filtro ); ?>" />
			<input type="hidden" name="busca" value="<?php echo esc_attr( $busca ); ?>" />
			<input type="hidden" name="tm_do" id="tm-do" value="" />

			<div class="tablenav top">
				<div class="alignleft actions">
					<label for="tm-pf" class="screen-reader-text"><?php esc_html_e( 'Cartões por folha', 'teste-mineires' ); ?></label>
					<select name="pf" id="tm-pf">
						<?php foreach ( array( 4, 3, 2 ) as $opcao ) : ?>
							<option value="<?php echo (int) $opcao; ?>" <?php selected( tm_per_sheet(), $opcao ); ?>>
								<?php echo esc_html( tm_per_sheet_label( $opcao ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<label for="tm-cor" class="screen-reader-text"><?php esc_html_e( 'Cor da tinta', 'teste-mineires' ); ?></label>
					<select name="cor" id="tm-cor">
						<?php
						$cores = array(
							'vermelho' => __( 'Tinta vermelha', 'teste-mineires' ),
							'verde'    => __( 'Tinta verde (como o RG)', 'teste-mineires' ),
						);
						foreach ( $cores as $chave => $rotulo ) :
							?>
							<option value="<?php echo esc_attr( $chave ); ?>" <?php selected( tm_sheet_ink(), $chave ); ?>>
								<?php echo esc_html( $rotulo ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<label for="tm-fundo" class="screen-reader-text"><?php esc_html_e( 'Fundo do cartão', 'teste-mineires' ); ?></label>
					<select name="fundo" id="tm-fundo">
						<?php
						$fundos = array(
							'branco' => __( 'Fundo branco', 'teste-mineires' ),
							'vazado' => __( 'Fundo vazado (transparente)', 'teste-mineires' ),
						);
						foreach ( $fundos as $chave => $rotulo ) :
							?>
							<option value="<?php echo esc_attr( $chave ); ?>" <?php selected( tm_sheet_bg(), $chave ); ?>>
								<?php echo esc_html( $rotulo ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<button type="submit" name="action" value="tm_print_sheet" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" formtarget="_blank" class="button button-primary">
						<?php esc_html_e( 'Imprimir selecionados', 'teste-mineires' ); ?>
					</button>
					<button type="submit" name="tm_do" value="marcar" class="button">
						<?php esc_html_e( 'Marcar como impressos', 'teste-mineires' ); ?>
					</button>
					<button type="submit" name="tm_do" value="desmarcar" class="button">
						<?php esc_html_e( 'Devolver para a fila', 'teste-mineires' ); ?>
					</button>
				</div>
				<div class="tablenav-pages">
					<span class="displaying-num">
						<?php
						printf(
							/* translators: %d: quantidade */
							esc_html( _n( '%d cartão', '%d cartões', (int) $fila['total'], 'teste-mineires' ) ),
							(int) $fila['total']
						);
						?>
					</span>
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

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="tm-todos" /></td>
						<th style="width:140px"><?php esc_html_e( 'Nº de usuário', 'teste-mineires' ); ?></th>
						<th><?php esc_html_e( 'Titular', 'teste-mineires' ); ?></th>
						<th style="width:150px"><?php esc_html_e( 'Mora em', 'teste-mineires' ); ?></th>
						<th style="width:110px"><?php esc_html_e( 'Pedido', 'teste-mineires' ); ?></th>
						<th style="width:160px"><?php esc_html_e( 'Emitido em', 'teste-mineires' ); ?></th>
						<th style="width:190px"><?php esc_html_e( 'Situação', 'teste-mineires' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $fila['linhas'] ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'Nenhum cartão por aqui.', 'teste-mineires' ); ?></td></tr>
					<?php endif; ?>

					<?php foreach ( $fila['linhas'] as $linha ) : ?>
						<?php
						$card   = tm_card_data( $linha );
						$status = tm_card_status( $linha );
						?>
						<tr>
							<th class="check-column">
								<input type="checkbox" name="ids[]" value="<?php echo esc_attr( $linha->id ); ?>" />
							</th>
							<td>
								<code><?php echo esc_html( $linha->card_number ); ?></code>
							</td>
							<td>
								<strong><?php echo esc_html( $card['nome'] ); ?></strong><br/>
								<span class="description"><?php echo esc_html( $linha->email ); ?></span>
								<div class="row-actions">
									<span><a href="<?php echo esc_url( tm_sheet_url( array( $linha->id ) ) ); ?>">
										<?php esc_html_e( 'ver o cartão', 'teste-mineires' ); ?>
									</a></span>
								</div>
							</td>
							<td><?php echo esc_html( $card['cidade'] ); ?></td>
							<td>
								<?php if ( $linha->used_order ) : ?>
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . (int) $linha->used_order . '&action=edit' ) ); ?>">
										#<?php echo (int) $linha->used_order; ?>
									</a>
								<?php else : ?>
									<span class="description">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								echo $linha->emitted_at
									? esc_html( mysql2date( 'd/m/Y H:i', $linha->emitted_at ) )
									: '<span class="description">—</span>';
								?>
							</td>
							<td>
								<?php echo esc_html( tm_card_status_label( $status ) ); ?>
								<?php if ( 'impresso' === $status ) : ?>
									<br/><span class="description"><?php echo esc_html( mysql2date( 'd/m/Y H:i', $linha->printed_at ) ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</form>
	</div>

	<script>
	// "Imprimir selecionados": busca a folha por AJAX e escreve numa aba nova. Nenhum redirecionamento,
	// menu ou cache do site entra no meio; se algo der errado, o motivo aparece escrito na tela.
	( function () {
		var botao = document.querySelector( 'button[value="tm_print_sheet"]' );
		if ( ! botao || ! window.fetch ) { return; }
		var form = botao.form, aviso = document.getElementById( 'tm-print-erro' );
		function erro( msg ) { aviso.style.display = 'block'; aviso.querySelector( 'p' ).textContent = msg; aviso.scrollIntoView(); }
		botao.addEventListener( 'click', function ( ev ) {
			ev.preventDefault();
			aviso.style.display = 'none';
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
					} else {
						aba.close();
						erro( 'O site não devolveu a folha (HTTP ' + x.r.status + ( x.r.redirected ? ', redirecionado para ' + x.r.url : '' ) + '). Resposta: ' + x.t.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).slice( 0, 220 ) );
					}
				} )
				.catch( function ( e ) { aba.close(); erro( 'Falha ao pedir a folha: ' + e.message ); } );
		} );
	}() );

	// Garante que a ação chega ao servidor mesmo que algum script do site desative o botão ao enviar.
	document.querySelectorAll( 'button[name="tm_do"]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			document.getElementById( 'tm-do' ).value = b.value;
		} );
	} );
	document.getElementById( 'tm-todos' ).addEventListener( 'change', function ( e ) {
		document.querySelectorAll( 'input[name="ids[]"]' ).forEach( function ( c ) {
			c.checked = e.target.checked;
		} );
	} );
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
 * @param array $ids IDs das tentativas.
 */
/**
 * Desenha a folha pronta para a impressora e encerra a requisição.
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
 * @param array  $ids       IDs das tentativas.
 * @param int    $por_folha 4, 3 ou 2.
 * @param string $fundo     'branco' ou 'vazado'.
 * @param string $cor       'verde' ou 'vermelho'.
 */
function tm_render_sheet( $ids, $por_folha = null, $fundo = null, $cor = null ) {
	$cartoes   = tm_attempts_by_ids( $ids );
	$por_folha = tm_per_sheet( $por_folha );
	$vazado    = ( 'branco' !== tm_sheet_bg( $fundo ) );
	$folhas    = max( 1, (int) ceil( count( $cartoes ) / $por_folha ) );
	$deitado   = ( 2 === $por_folha );

	// A tinta não é passada campo a campo: o cartão lê a preferência salva.
	if ( null !== $cor ) {
		$cor = tm_sheet_ink( $cor );

		if ( $cor !== tm_card_ink() ) {
			update_option( 'tm_card_ink', $cor );
		}
	}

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
		display: flex;
		align-items: center;
		gap: 12px;
		flex-wrap: wrap;
		width: 210mm;
		margin: 0 auto 14px;
		padding: 12px 16px;
		background: #fff;
		border: 1px solid #d8d8dc;
		border-radius: 10px;
		font-size: 13px;
	}
	.tm-barra__txt { color: #55555c; margin-right: auto; }
	.tm-barra__nota {
		flex-basis: 100%;
		order: 9;
		margin: 0;
		font-size: 12px;
		line-height: 1.45;
		color: #6d6d75;
	}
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

<div class="tm-barra tm-nao-imprime">
	<span class="tm-barra__txt">
		<?php
		printf(
			/* translators: 1: cartões, 2: folhas, 3: arrumação escolhida */
			esc_html( __( '%1$s em %2$s — %3$s. Imprima em A4, escala 100%%, sem "ajustar à página".', 'teste-mineires' ) ),
			esc_html( sprintf( _n( '%d cartão', '%d cartões', count( $cartoes ), 'teste-mineires' ), count( $cartoes ) ) ),
			esc_html( sprintf( _n( '%d folha', '%d folhas', $folhas, 'teste-mineires' ), $folhas ) ),
			esc_html( tm_per_sheet_label( $por_folha ) )
		);
		?>
	</span>

	<p class="tm-barra__nota">
		<?php esc_html_e( 'Depois de imprimir a primeira folha, meça um cartão com a régua: fechado ele tem de dar 10,2 × 6,8 cm, o tamanho do RG. Se der menos, a impressora reduziu — desligue "ajustar à página".', 'teste-mineires' ); ?>
		<?php if ( 4 === $por_folha ) : ?>
			<?php esc_html_e( 'Nesta arrumação o par aberto ocupa 20,4 dos 21 cm da folha: se as bordas saírem cortadas, troque para "2 por folha".', 'teste-mineires' ); ?>
		<?php endif; ?>
		<?php if ( $deitado ) : ?>
			<?php esc_html_e( 'Aqui os cartões saem deitados: gire a folha para recortar.', 'teste-mineires' ); ?>
		<?php endif; ?>
		<?php if ( $vazado ) : ?>
			<?php esc_html_e( 'Fundo vazado: o xadrez cinza na tela é o que fica transparente no vinil e não sai impresso.', 'teste-mineires' ); ?>
		<?php endif; ?>
	</p>

	<button type="button" onclick="window.print()"><?php esc_html_e( 'Imprimir', 'teste-mineires' ); ?></button>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
		<input type="hidden" name="action" value="tm_mark_printed" />
		<?php wp_nonce_field( 'tm_print' ); ?>
		<?php foreach ( $cartoes as $linha ) : ?>
			<input type="hidden" name="ids[]" value="<?php echo esc_attr( $linha->id ); ?>" />
		<?php endforeach; ?>
		<button type="submit" class="tm-bt--ghost"><?php esc_html_e( 'Já imprimi — dar baixa', 'teste-mineires' ); ?></button>
	</form>

	<a class="tm-bt tm-bt--ghost" href="<?php echo esc_url( tm_print_url() ); ?>"><?php esc_html_e( 'Voltar à fila', 'teste-mineires' ); ?></a>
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
