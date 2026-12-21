<?php
/**
 * Painel: configurações, teste de conexão e a tela de envios.
 *
 * @package MineiresCorreios
 */

defined( 'ABSPATH' ) || exit;

function mc_menu() {
	add_submenu_page( 'woocommerce', __( 'Envios pelos Correios', 'mineires-correios' ), __( 'Envios Correios', 'mineires-correios' ), 'manage_woocommerce', 'mc-envios', 'mc_pagina_envios' );
	add_submenu_page( 'woocommerce', __( 'Configurações dos Correios', 'mineires-correios' ), __( 'Config. Correios', 'mineires-correios' ), 'manage_woocommerce', 'mc-config', 'mc_pagina_config' );
}
add_action( 'admin_menu', 'mc_menu', 60 );

function mc_url( $pagina, $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => $pagina ), $args ), admin_url( 'admin.php' ) );
}

/** Recados entre um envio e a tela seguinte. */
function mc_guardar_recados( $recados ) {
	set_transient( 'mc_rec_' . get_current_user_id(), $recados, 300 );
}

function mc_mostrar_recados() {
	$k = 'mc_rec_' . get_current_user_id();
	$r = get_transient( $k );

	if ( ! is_array( $r ) ) {
		return;
	}

	delete_transient( $k );

	foreach ( $r as $linha ) {
		printf(
			'<div class="notice notice-%s"><p>%s</p></div>',
			! empty( $linha['ok'] ) ? 'success' : 'error',
			esc_html( $linha['msg'] )
		);
	}
}

/* -------------------------------------------------------------------------
 * 1. Configurações
 * ---------------------------------------------------------------------- */

function mc_campos_texto() {
	return array( 'usuario', 'rem_nome', 'rem_email', 'rem_rua', 'rem_numero', 'rem_complemento', 'rem_bairro', 'rem_cidade', 'servico_padrao' );
}

function mc_campos_digitos() {
	return array( 'cartao', 'contrato', 'dr', 'cep_origem', 'rem_documento', 'rem_telefone' );
}

function mc_campos_numeros() {
	return array( 'peso_embalagem', 'peso_padrao', 'alt_embalagem' );
}

function mc_salvar_config() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-correios' ) );
	}

	check_admin_referer( 'mc_config' );

	$atual = get_option( 'mc_cfg', array() );
	$novo  = is_array( $atual ) ? $atual : array();

	foreach ( mc_campos_texto() as $k ) {
		$novo[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
	}

	foreach ( mc_campos_digitos() as $k ) {
		$novo[ $k ] = isset( $_POST[ $k ] ) ? mc_digitos( wp_unslash( $_POST[ $k ] ) ) : '';
	}

	foreach ( mc_campos_numeros() as $k ) {
		$novo[ $k ] = isset( $_POST[ $k ] ) ? (string) max( 0, mc_valor( wp_unslash( $_POST[ $k ] ) ) ) : '';
	}

	$novo['rem_uf']   = isset( $_POST['rem_uf'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_POST['rem_uf'] ) ), 0, 2 ) ) : '';
	$novo['ambiente'] = ( isset( $_POST['ambiente'] ) && 'homologacao' === $_POST['ambiente'] ) ? 'homologacao' : 'producao';
	$novo['concluir'] = empty( $_POST['concluir'] ) ? '0' : '1';

	// O código de acesso nunca volta para a tela: em branco = manter o que já está salvo.
	if ( ! empty( $_POST['codigo'] ) ) {
		$novo['codigo'] = trim( (string) wp_unslash( $_POST['codigo'] ) );
	}

	if ( ! empty( $_POST['apagar_codigo'] ) ) {
		$novo['codigo'] = '';
	}

	update_option( 'mc_cfg', $novo, false );
	mc_esquecer_token();

	mc_guardar_recados( array( array( 'ok' => true, 'msg' => __( 'Configurações salvas.', 'mineires-correios' ) ) ) );
	wp_safe_redirect( mc_url( 'mc-config' ) );
	exit;
}
add_action( 'admin_post_mc_salvar', 'mc_salvar_config' );

/** Testa a conexão passo a passo e diz o que deu certo. */
function mc_testar_conexao() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-correios' ) );
	}

	check_admin_referer( 'mc_testar' );

	mc_esquecer_token();

	$rec = array();

	$t = mc_token();
	$rec[] = is_wp_error( $t )
		? array( 'ok' => false, 'msg' => __( '1. Token: ', 'mineires-correios' ) . $t->get_error_message() )
		: array( 'ok' => true, 'msg' => __( '1. Token: os Correios aceitaram o usuário, o código de acesso e o cartão de postagem.', 'mineires-correios' ) );

	if ( ! is_wp_error( $t ) ) {
		$cep = mc_cep( mc_cfg( 'cep_origem', '' ) );
		$rec[] = is_wp_error( $cep )
			? array( 'ok' => false, 'msg' => __( '2. CEP de origem: ', 'mineires-correios' ) . $cep->get_error_message() )
			: array( 'ok' => true, 'msg' => __( '2. CEP de origem: encontrado.', 'mineires-correios' ) );

		$servico = (string) mc_cfg( 'servico_padrao', '03298' );
		$pac     = mc_pacote_de_itens( array( array( 'peso' => 0.1, 'comp' => 16, 'larg' => 11, 'alt' => 2, 'qtd' => 1 ) ) );
		$v       = mc_preco( $servico, '01310100', $pac );

		$rec[] = is_wp_error( $v )
			? array( 'ok' => false, 'msg' => sprintf( /* translators: %s: serviço */ __( '3. Preço do serviço %s: ', 'mineires-correios' ), $servico ) . $v->get_error_message() . ( ( $d = $v->get_error_data() ) && ! empty( $d['bruto'] ) ? ' — ' . $d['bruto'] : '' ) )
			: array( 'ok' => true, 'msg' => sprintf( /* translators: 1: serviço, 2: valor */ __( '3. Preço do serviço %1$s para 01310-100: R$ %2$s (cotação de 100 g).', 'mineires-correios' ), $servico, number_format( $v, 2, ',', '.' ) ) );
	}

	mc_guardar_recados( $rec );
	wp_safe_redirect( mc_url( 'mc-config' ) );
	exit;
}
add_action( 'admin_post_mc_testar', 'mc_testar_conexao' );

function mc_campo( $nome, $rotulo, $dica = '', $tipo = 'text', $largura = 'regular-text' ) {
	$v = mc_cfg( $nome, '' );
	?>
	<tr>
		<th scope="row"><label for="mc_<?php echo esc_attr( $nome ); ?>"><?php echo esc_html( $rotulo ); ?></label></th>
		<td>
			<input type="<?php echo esc_attr( $tipo ); ?>" class="<?php echo esc_attr( $largura ); ?>" id="mc_<?php echo esc_attr( $nome ); ?>" name="<?php echo esc_attr( $nome ); ?>" value="<?php echo esc_attr( $v ); ?>" />
			<?php if ( $dica ) : ?><p class="description"><?php echo esc_html( $dica ); ?></p><?php endif; ?>
		</td>
	</tr>
	<?php
}

function mc_pagina_config() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$codigo_salvo = '' !== mc_codigo_acesso();
	$por_arquivo  = defined( 'MC_CORREIOS_CODIGO' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Correios — configurações', 'mineires-correios' ); ?></h1>
		<?php mc_mostrar_recados(); ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mc_salvar" />
			<?php wp_nonce_field( 'mc_config' ); ?>

			<h2 class="title"><?php esc_html_e( 'Seu contrato', 'mineires-correios' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Os dados vêm do portal Meu Correios → Correios Web Services (cws.correios.com.br) e do seu contrato.', 'mineires-correios' ); ?></p>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mc_ambiente"><?php esc_html_e( 'Ambiente', 'mineires-correios' ); ?></label></th>
					<td>
						<select name="ambiente" id="mc_ambiente">
							<option value="producao" <?php selected( mc_ambiente(), 'producao' ); ?>><?php esc_html_e( 'Produção (envios de verdade)', 'mineires-correios' ); ?></option>
							<option value="homologacao" <?php selected( mc_ambiente(), 'homologacao' ); ?>><?php esc_html_e( 'Homologação (só para testar)', 'mineires-correios' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Comece em Homologação para conferir tudo; as credenciais de um ambiente não valem no outro.', 'mineires-correios' ); ?></p>
					</td>
				</tr>
				<?php if ( defined( 'MC_CORREIOS_USUARIO' ) ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Usuário', 'mineires-correios' ); ?></th><td><em><?php esc_html_e( 'Definido no wp-config.php.', 'mineires-correios' ); ?></em></td></tr>
				<?php else : ?>
					<?php mc_campo( 'usuario', __( 'Usuário do Meu Correios', 'mineires-correios' ), __( 'O login do portal (em Homologação costuma ser o CNPJ só com números).', 'mineires-correios' ) ); ?>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="mc_codigo"><?php esc_html_e( 'Código de acesso à API', 'mineires-correios' ); ?></label></th>
					<td>
						<?php if ( $por_arquivo ) : ?>
							<em><?php esc_html_e( 'Definido no wp-config.php.', 'mineires-correios' ); ?></em>
						<?php else : ?>
							<input type="password" class="regular-text" id="mc_codigo" name="codigo" value="" autocomplete="new-password" placeholder="<?php echo $codigo_salvo ? esc_attr__( '•••••••• (já salvo — deixe em branco para manter)', 'mineires-correios' ) : ''; ?>" />
							<p class="description"><?php esc_html_e( 'Não é a senha do site: é o código gerado em Meu Correios → Gestão de acesso a APIs. Ele não aparece de volta nesta tela.', 'mineires-correios' ); ?></p>
							<?php if ( $codigo_salvo ) : ?>
								<label><input type="checkbox" name="apagar_codigo" value="1" /> <?php esc_html_e( 'Apagar o código salvo', 'mineires-correios' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Mais seguro ainda: definir no wp-config.php  define( \'MC_CORREIOS_USUARIO\', \'...\' );  define( \'MC_CORREIOS_CODIGO\', \'...\' );', 'mineires-correios' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<?php mc_campo( 'cartao', __( 'Cartão de postagem', 'mineires-correios' ), __( 'Só números.', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'contrato', __( 'Contrato', 'mineires-correios' ), __( 'Opcional.', 'mineires-correios' ), 'text', 'regular-text' ); ?>
				<?php mc_campo( 'dr', __( 'Diretoria regional (DR)', 'mineires-correios' ), __( 'Opcional. O número que aparece no seu contrato.', 'mineires-correios' ), 'text', 'small-text' ); ?>
				<?php mc_campo( 'servico_padrao', __( 'Serviço padrão', 'mineires-correios' ), __( 'Código do serviço no seu contrato, usado quando o pedido não indica um (PAC costuma ser 03298; confira no contrato).', 'mineires-correios' ), 'text', 'small-text' ); ?>
			</table>

			<h2 class="title"><?php esc_html_e( 'Remetente (você)', 'mineires-correios' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php mc_campo( 'rem_nome', __( 'Nome', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_documento', __( 'CPF ou CNPJ', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_telefone', __( 'Telefone (com DDD)', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_email', __( 'E-mail', 'mineires-correios' ), '', 'email' ); ?>
				<?php mc_campo( 'cep_origem', __( 'CEP de origem', 'mineires-correios' ), __( 'De onde o pacote sai. Também é o CEP usado para calcular o frete.', 'mineires-correios' ), 'text', 'small-text' ); ?>
				<?php mc_campo( 'rem_rua', __( 'Rua', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_numero', __( 'Número', 'mineires-correios' ), '', 'text', 'small-text' ); ?>
				<?php mc_campo( 'rem_complemento', __( 'Complemento', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_bairro', __( 'Bairro', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_cidade', __( 'Cidade', 'mineires-correios' ) ); ?>
				<?php mc_campo( 'rem_uf', __( 'UF', 'mineires-correios' ), '', 'text', 'small-text' ); ?>
			</table>

			<h2 class="title"><?php esc_html_e( 'Embalagem e peso', 'mineires-correios' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php mc_campo( 'peso_embalagem', __( 'Peso da embalagem vazia (g)', 'mineires-correios' ), __( 'Somado ao peso dos produtos. Padrão: 20.', 'mineires-correios' ), 'text', 'small-text' ); ?>
				<?php mc_campo( 'peso_padrao', __( 'Peso de um item sem peso cadastrado (g)', 'mineires-correios' ), __( 'Quando um produto não tem peso no WooCommerce, usamos este valor. O ideal é cadastrar peso e medidas nos produtos. Padrão: 100.', 'mineires-correios' ), 'text', 'small-text' ); ?>
				<?php mc_campo( 'alt_embalagem', __( 'Altura extra da embalagem (cm)', 'mineires-correios' ), __( 'Somada à altura dos produtos. Padrão: 0. Os Correios exigem no mínimo 16 × 11 × 2 cm.', 'mineires-correios' ), 'text', 'small-text' ); ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ao marcar como enviado', 'mineires-correios' ); ?></th>
					<td>
						<label><input type="checkbox" name="concluir" value="1" <?php checked( '1', (string) mc_cfg( 'concluir', '1' ) ); ?> /> <?php esc_html_e( 'Mudar o pedido para "Concluído" (o e-mail ao cliente leva o código de rastreio).', 'mineires-correios' ); ?></label>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Salvar configurações', 'mineires-correios' ) ); ?>
		</form>

		<hr />
		<h2 class="title"><?php esc_html_e( 'Testar a conexão', 'mineires-correios' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Salve antes. O teste pede o token, consulta o seu CEP de origem e cota um envio de exemplo. Não cria nenhuma pré-postagem.', 'mineires-correios' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mc_testar" />
			<?php wp_nonce_field( 'mc_testar' ); ?>
			<?php submit_button( __( 'Testar agora', 'mineires-correios' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * 2. A tela de envios
 * ---------------------------------------------------------------------- */

/** Os pedidos da lista. */
function mc_pedidos_da_lista( $ver ) {
	$args = array(
		'limit'   => 100,
		'orderby' => 'date',
		'order'   => 'DESC',
		'status'  => 'enviados' === $ver ? array( 'completed' ) : array( 'processing' ),
	);

	if ( 'enviados' === $ver ) {
		$args['meta_key']     = '_mc_codigo_objeto'; // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['meta_compare'] = 'EXISTS';
		$args['limit']        = 50;
	}

	return wc_get_orders( $args );
}

function mc_pagina_envios() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$ver     = ( isset( $_GET['ver'] ) && 'enviados' === $_GET['ver'] ) ? 'enviados' : 'enviar'; // phpcs:ignore WordPress.Security.NonceVerification
	$pedidos = function_exists( 'wc_get_orders' ) ? mc_pedidos_da_lista( $ver ) : array();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Envios pelos Correios', 'mineires-correios' ); ?></h1>
		<?php mc_mostrar_recados(); ?>

		<?php if ( ! mc_configurado() ) : ?>
			<div class="notice notice-warning"><p>
				<?php esc_html_e( 'Os Correios ainda não estão configurados.', 'mineires-correios' ); ?>
				<a href="<?php echo esc_url( mc_url( 'mc-config' ) ); ?>"><?php esc_html_e( 'Configurar agora', 'mineires-correios' ); ?></a>
			</p></div>
		<?php endif; ?>

		<?php if ( 'homologacao' === mc_ambiente() ) : ?>
			<div class="notice notice-info"><p><?php esc_html_e( 'Ambiente de HOMOLOGAÇÃO: as etiquetas geradas aqui são de teste e não valem para postar.', 'mineires-correios' ); ?></p></div>
		<?php endif; ?>

		<p>
			<a class="button <?php echo 'enviar' === $ver ? 'button-primary' : ''; ?>" href="<?php echo esc_url( mc_url( 'mc-envios' ) ); ?>"><?php esc_html_e( 'Para enviar', 'mineires-correios' ); ?></a>
			<a class="button <?php echo 'enviados' === $ver ? 'button-primary' : ''; ?>" href="<?php echo esc_url( mc_url( 'mc-envios', array( 'ver' => 'enviados' ) ) ); ?>"><?php esc_html_e( 'Já enviados', 'mineires-correios' ); ?></a>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="mc-form">
			<input type="hidden" name="action" value="mc_acao" />
			<?php wp_nonce_field( 'mc_acao' ); ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.mc-ck').forEach(function(c){c.checked=this.checked}.bind(this))" /></td>
						<th><?php esc_html_e( 'Pedido', 'mineires-correios' ); ?></th>
						<th><?php esc_html_e( 'Destinatário', 'mineires-correios' ); ?></th>
						<th><?php esc_html_e( 'Serviço', 'mineires-correios' ); ?></th>
						<th><?php esc_html_e( 'Peso', 'mineires-correios' ); ?></th>
						<th><?php esc_html_e( 'Situação', 'mineires-correios' ); ?></th>
						<th><?php esc_html_e( 'Rastreio', 'mineires-correios' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $pedidos ) : ?>
						<tr><td colspan="7"><?php echo esc_html( 'enviados' === $ver ? __( 'Nenhum envio ainda.', 'mineires-correios' ) : __( 'Nenhum pedido esperando envio.', 'mineires-correios' ) ); ?></td></tr>
					<?php endif; ?>

					<?php foreach ( $pedidos as $p ) : ?>
						<?php
						$d      = mc_destinatario( $p );
						$falta  = mc_problemas_endereco( $d );
						$pac    = mc_pacote_de_itens( mc_itens_do_pedido( $p ) );
						$estado = mc_estado( $p );
						$cod    = mc_codigo_do_pedido( $p );
						?>
						<tr>
							<th class="check-column"><input type="checkbox" class="mc-ck" name="pedidos[]" value="<?php echo esc_attr( $p->get_id() ); ?>" /></th>
							<td><a href="<?php echo esc_url( $p->get_edit_order_url() ); ?>">#<?php echo esc_html( $p->get_order_number() ); ?></a><br /><small><?php echo esc_html( $p->get_date_created() ? $p->get_date_created()->date_i18n( 'd/m H:i' ) : '' ); ?></small></td>
							<td>
								<strong><?php echo esc_html( $d['nome'] ); ?></strong><br />
								<small><?php echo esc_html( $d['cidade'] . '/' . $d['uf'] . ' · ' . $d['cep'] ); ?></small>
								<?php if ( $falta && 'enviar' === $ver ) : ?>
									<br /><small style="color:#b32d2e"><?php echo esc_html( sprintf( /* translators: %s: lista */ __( 'Falta: %s', 'mineires-correios' ), implode( ', ', $falta ) ) ); ?></small>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( mc_servico_do_pedido( $p ) ); ?></td>
							<td><?php echo esc_html( $pac['peso_g'] . ' g' ); ?></td>
							<td><?php echo esc_html( mc_estado_rotulo( $estado ) ); ?></td>
							<td><?php echo $cod ? '<a href="' . esc_url( mc_url_rastreio( $cod ) ) . '" target="_blank" rel="noopener">' . esc_html( $cod ) . '</a>' : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( 'enviar' === $ver && $pedidos ) : ?>
				<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
					<button class="button button-primary" name="mc_acao" value="prepostar"><?php esc_html_e( '1. Gerar pré-postagem', 'mineires-correios' ); ?></button>
					<button class="button button-primary" name="mc_acao" value="etiquetas" formtarget="_blank"><?php esc_html_e( '2. Imprimir etiquetas (PDF)', 'mineires-correios' ); ?></button>
					<button class="button button-primary" name="mc_acao" value="enviar"><?php esc_html_e( '3. Marcar como enviado e avisar o cliente', 'mineires-correios' ); ?></button>
					<button class="button" name="mc_acao" value="simples" formtarget="_blank"><?php esc_html_e( 'Etiqueta de endereço simples (sem código)', 'mineires-correios' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Marque os pedidos e siga a ordem 1 → 2 → 3. As etiquetas dos Correios vêm em PDF, várias por folha A4: é só imprimir, recortar e colar. A etiqueta simples é só um endereço bonito, para quando a API estiver fora do ar — não leva código de rastreio.', 'mineires-correios' ); ?></p>
			<?php endif; ?>
		</form>
	</div>
	<?php
}

/** As ações da tela de envios. */
function mc_tratar_acao() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-correios' ) );
	}

	check_admin_referer( 'mc_acao' );

	$acao = isset( $_POST['mc_acao'] ) ? sanitize_key( wp_unslash( $_POST['mc_acao'] ) ) : '';
	$ids  = isset( $_POST['pedidos'] ) ? array_slice( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['pedidos'] ) ) ), 0, 100 ) : array();

	$pedidos = array();

	foreach ( $ids as $id ) {
		$p = wc_get_order( $id );

		if ( $p ) {
			$pedidos[] = $p;
		}
	}

	if ( ! $pedidos ) {
		mc_guardar_recados( array( array( 'ok' => false, 'msg' => __( 'Marque pelo menos um pedido.', 'mineires-correios' ) ) ) );
		wp_safe_redirect( mc_url( 'mc-envios' ) );
		exit;
	}

	$rec = array();

	if ( 'prepostar' === $acao ) {
		foreach ( $pedidos as $p ) {
			$r = mc_prepostar_pedido( $p );

			$rec[] = is_wp_error( $r )
				? array( 'ok' => false, 'msg' => sprintf( /* translators: 1: pedido, 2: erro */ __( 'Pedido #%1$s: %2$s', 'mineires-correios' ), $p->get_order_number(), $r->get_error_message() ) )
				: array( 'ok' => true, 'msg' => sprintf( /* translators: 1: pedido, 2: código */ __( 'Pedido #%1$s: pré-postado. Rastreio %2$s.', 'mineires-correios' ), $p->get_order_number(), $r['codigo_objeto'] ? $r['codigo_objeto'] : '—' ) );
		}
	} elseif ( 'etiquetas' === $acao ) {
		$pdf = mc_etiquetas_dos_pedidos( $pedidos );

		if ( ! is_wp_error( $pdf ) ) {
			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: inline; filename="etiquetas-correios-' . gmdate( 'Ymd-His' ) . '.pdf"' );
			header( 'Content-Length: ' . strlen( $pdf ) );
			echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}

		$rec[] = array( 'ok' => false, 'msg' => $pdf->get_error_message() );
	} elseif ( 'enviar' === $acao ) {
		foreach ( $pedidos as $p ) {
			$r = mc_marcar_enviado( $p );

			$rec[] = is_wp_error( $r )
				? array( 'ok' => false, 'msg' => sprintf( __( 'Pedido #%1$s: %2$s', 'mineires-correios' ), $p->get_order_number(), $r->get_error_message() ) )
				: array( 'ok' => true, 'msg' => sprintf( __( 'Pedido #%s: marcado como enviado; o cliente foi avisado.', 'mineires-correios' ), $p->get_order_number() ) );
		}
	} elseif ( 'simples' === $acao ) {
		mc_imprimir_etiquetas_simples( $pedidos );
		exit;
	}

	mc_guardar_recados( $rec );
	wp_safe_redirect( mc_url( 'mc-envios' ) );
	exit;
}
add_action( 'admin_post_mc_acao', 'mc_tratar_acao' );

/* -------------------------------------------------------------------------
 * 3. Etiqueta de endereço simples
 * ---------------------------------------------------------------------- */

/** O HTML de uma folha A4 com 4 etiquetas por página. */
function mc_html_etiquetas_simples( $pedidos ) {
	$rem = mc_remetente();
	$out = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>' . esc_html__( 'Etiquetas de endereço', 'mineires-correios' ) . '</title><style>'
		. '@page{size:A4;margin:0}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;color:#000}'
		. '.folha{width:210mm;height:297mm;display:grid;grid-template-columns:105mm 105mm;grid-template-rows:148.5mm 148.5mm;page-break-after:always;break-after:page}'
		. '.et{border:.2mm dashed #999;padding:9mm 9mm 7mm;display:flex;flex-direction:column;justify-content:space-between;overflow:hidden}'
		. '.et small{display:block;font-size:8pt;letter-spacing:.12em;text-transform:uppercase;color:#444;margin-bottom:2mm}'
		. '.dest{font-size:17pt;line-height:1.25}.dest b{font-size:20pt;display:block;margin-bottom:2mm}'
		. '.cep{font-size:24pt;font-weight:700;letter-spacing:.05em;margin-top:3mm}'
		. '.rem{font-size:9pt;line-height:1.35;border-top:.3mm solid #000;padding-top:3mm}'
		. '.ped{font-size:8pt;color:#444;text-align:right}'
		. '@media print{.et{border-color:transparent}}'
		. '</style></head><body>';

	foreach ( array_chunk( $pedidos, 4 ) as $grupo ) {
		$out .= '<div class="folha">';

		foreach ( $grupo as $p ) {
			$d = mc_destinatario( $p );

			$out .= '<div class="et"><div><small>' . esc_html__( 'Destinatário', 'mineires-correios' ) . '</small><div class="dest"><b>' . esc_html( $d['nome'] ) . '</b>'
				. esc_html( trim( $d['logradouro'] . ', ' . $d['numero'] . ( $d['complemento'] ? ' — ' . $d['complemento'] : '' ) ) ) . '<br>'
				. esc_html( $d['bairro'] ) . '<br>' . esc_html( $d['cidade'] . ' / ' . $d['uf'] ) . '</div>'
				. '<div class="cep">' . esc_html( preg_replace( '/^(\d{5})(\d{3})$/', '$1-$2', $d['cep'] ) ) . '</div></div>'
				. '<div><div class="rem"><small>' . esc_html__( 'Remetente', 'mineires-correios' ) . '</small>' . esc_html( $rem['nome'] ) . '<br>'
				. esc_html( trim( $rem['logradouro'] . ', ' . $rem['numero'] . ' — ' . $rem['bairro'] ) ) . '<br>'
				. esc_html( $rem['cidade'] . '/' . $rem['uf'] . ' · ' . preg_replace( '/^(\d{5})(\d{3})$/', '$1-$2', $rem['cep'] ) ) . '</div>'
				. '<div class="ped">' . esc_html( sprintf( /* translators: %s: número do pedido */ __( 'Pedido #%s', 'mineires-correios' ), $p->get_order_number() ) ) . '</div></div></div>';
		}

		$out .= '</div>';
	}

	return $out . '<script>window.addEventListener("load",function(){window.print()})</script></body></html>';
}

function mc_imprimir_etiquetas_simples( $pedidos ) {
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	echo mc_html_etiquetas_simples( $pedidos ); // phpcs:ignore WordPress.Security.EscapeOutput
}
