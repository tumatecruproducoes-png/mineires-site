<?php
/**
 * Painel: configurações e relatório de tentativas.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

function tm_admin_menu() {
	add_submenu_page(
		'edit.php?post_type=tm_question',
		__( 'Configurações do teste', 'teste-mineires' ),
		__( 'Configurações', 'teste-mineires' ),
		'manage_options',
		'tm-settings',
		'tm_settings_page'
	);

	add_submenu_page(
		'edit.php?post_type=tm_question',
		__( 'Tentativas', 'teste-mineires' ),
		__( 'Tentativas', 'teste-mineires' ),
		'manage_options',
		'tm-attempts',
		'tm_attempts_page'
	);
}
add_action( 'admin_menu', 'tm_admin_menu' );

/* -------------------------------------------------------------------------
 * Configurações
 * ---------------------------------------------------------------------- */

/** Só aceita as três opções de intermediário. */
function tm_limpa_proxy( $valor ) {
	$valor = sanitize_key( $valor );

	return in_array( $valor, array( 'nao', 'cloudflare', 'proxy' ), true ) ? $valor : 'nao';
}

function tm_register_settings() {
	$fields = array(
		'tm_title'        => 'sanitize_text_field',
		'tm_legal_line'   => 'wp_kses_post',
		'tm_intro'        => 'wp_kses_post',
		'tm_disclaimer'   => 'wp_kses_post',
		'tm_product_id'   => 'absint',
		'tm_book_id'      => 'absint',
		'tm_combo_preco'  => 'tm_limpa_valor',
		'tm_vitrine_home' => 'sanitize_key',
		'tm_vitrine_foto' => 'absint',
		'tm_questions'    => 'absint',
		'tm_pass'         => 'absint',
		'tm_seconds'      => 'absint',
		'tm_retry_hours'  => 'absint',
		'tm_valid_days'   => 'absint',
		'tm_admin_bypass' => 'absint',
		'tm_proxy'        => 'tm_limpa_proxy',
		'tm_instagram'    => 'sanitize_text_field',
		'tm_retention_days' => 'absint',
	);

	foreach ( $fields as $key => $sanitize ) {
		register_setting( 'tm_settings', $key, array( 'sanitize_callback' => $sanitize ) );
	}
}
add_action( 'admin_init', 'tm_register_settings' );

function tm_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$products = array();

	if ( function_exists( 'wc_get_products' ) ) {
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 100 ) ) as $product ) {
			$products[ $product->get_id() ] = $product->get_name();
		}
	}

	$valid = count( tm_valid_question_ids() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Teste antes da compra', 'teste-mineires' ); ?></h1>

		<div class="notice notice-info inline" style="margin:16px 0;padding:12px">
			<p style="margin:0">
				<strong><?php esc_html_e( 'Como funciona:', 'teste-mineires' ); ?></strong>
				<?php esc_html_e( 'a pessoa faz o teste na página abaixo. Passando, o produto escolhido fica comprável para ela. Quem não passa espera o tempo configurado para tentar de novo.', 'teste-mineires' ); ?>
				<br />
				<strong><?php esc_html_e( 'Página do teste:', 'teste-mineires' ); ?></strong>
				<a href="<?php echo esc_url( tm_quiz_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( tm_quiz_url() ); ?></a>
				&nbsp;·&nbsp;
				<strong><?php esc_html_e( 'Perguntas prontas:', 'teste-mineires' ); ?></strong> <?php echo esc_html( $valid ); ?>
			</p>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'tm_settings' ); ?>

			<h2 class="title"><?php esc_html_e( 'Textos da página', 'teste-mineires' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="tm_title"><?php esc_html_e( 'Título', 'teste-mineires' ); ?></label></th>
					<td><input type="text" class="regular-text" name="tm_title" id="tm_title" value="<?php echo esc_attr( tm_opt( 'tm_title', '' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tm_legal_line"><?php esc_html_e( 'Linha do selo', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="text" class="large-text" name="tm_legal_line" id="tm_legal_line" value="<?php echo esc_attr( tm_opt( 'tm_legal_line', '' ) ); ?>" />
						<p class="description"><?php esc_html_e( 'Aparece na faixa com o brasão, no topo da página.', 'teste-mineires' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tm_intro"><?php esc_html_e( 'Texto de apresentação', 'teste-mineires' ); ?></label></th>
					<td>
						<textarea name="tm_intro" id="tm_intro" rows="10" class="large-text"><?php echo esc_textarea( tm_intro_modelo() ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Cada linha em branco vira um parágrafo. Use {perguntas}, {segundos}, {acertos}, {preco} e {anos}: o site troca pelos valores certos sozinho. Para voltar ao texto padrão, apague tudo e salve.', 'teste-mineires' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tm_disclaimer"><?php esc_html_e( 'Aviso no rodapé do formulário', 'teste-mineires' ); ?></label></th>
					<td>
						<textarea name="tm_disclaimer" id="tm_disclaimer" rows="3" class="large-text"><?php echo esc_textarea( tm_disclaimer_modelo() ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Deixa claro que o cartão é uma brincadeira e quanto custa. Aceita {preco}, que vem do produto na loja. Recomendado manter.', 'teste-mineires' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'Regras da prova', 'teste-mineires' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="tm_product_id"><?php esc_html_e( 'Produto protegido', 'teste-mineires' ); ?></label></th>
					<td>
						<select name="tm_product_id" id="tm_product_id">
							<option value="0"><?php esc_html_e( '— Nenhum: o teste não bloqueia nada —', 'teste-mineires' ); ?></option>
							<?php foreach ( $products as $id => $name ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( (int) tm_opt( 'tm_product_id', 0 ), $id ); ?>>
									<?php echo esc_html( $name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Escolha o UAI Card. Só ele exige o teste — o livro e os demais produtos continuam à venda para todo mundo, sem passar por nada.', 'teste-mineires' ); ?>
						</p>
						<?php if ( ! tm_product_id() ) : ?>
							<p class="description" style="color:#b32d2e;font-weight:600">
								<?php esc_html_e( 'Nenhum produto escolhido: hoje o teste não bloqueia a compra de nada.', 'teste-mineires' ); ?>
							</p>
						<?php endif; ?>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_book_id"><?php esc_html_e( 'Produto do livro', 'teste-mineires' ); ?></label></th>
					<td>
						<select name="tm_book_id" id="tm_book_id">
							<option value="0"><?php esc_html_e( '— Nenhum: não mostrar a vitrine —', 'teste-mineires' ); ?></option>
							<?php foreach ( $products as $id => $name ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( (int) tm_opt( 'tm_book_id', 0 ), $id ); ?>>
									<?php echo esc_html( $name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'O livro não exige teste nenhum: ele entra aqui só para a vitrine da home montar a oferta dos dois juntos.', 'teste-mineires' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_combo_preco"><?php esc_html_e( 'Preço dos dois juntos', 'teste-mineires' ); ?></label></th>
					<td>
						R$ <input type="number" step="0.01" min="0" name="tm_combo_preco" id="tm_combo_preco"
							value="<?php echo esc_attr( tm_combo_preco() ); ?>" class="small-text" />
						<p class="description">
							<?php esc_html_e( 'O preço fechado de levar o livro e o UAI Card no mesmo pedido. A diferença para a soma dos dois é abatida sozinha no carrinho, mesmo que a pessoa tenha posto um de cada vez. Zero desliga a oferta.', 'teste-mineires' ); ?>
						</p>
						<?php if ( tm_combo_cheio() > 0 ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: 1: soma dos dois, 2: preço do combo, 3: desconto */
									esc_html__( 'Hoje: os dois separados dão %1$s. Com o combo a %2$s, o desconto é de %3$s.', 'teste-mineires' ),
									esc_html( tm_preco_simples( tm_combo_cheio() ) ),
									esc_html( tm_preco_simples( tm_combo_preco() ) ),
									esc_html( tm_preco_simples( tm_combo_economia() ) )
								);
								?>
							</p>
							<?php if ( tm_combo_preco() > 0 && ! tm_combo_preco_ok() ) : ?>
								<p class="description" style="color:#b32d2e;font-weight:600">
									<?php esc_html_e( 'O preço do combo tem de ser menor que a soma dos dois, senão a oferta não aparece.', 'teste-mineires' ); ?>
								</p>
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_vitrine_home"><?php esc_html_e( 'Vitrine na home', 'teste-mineires' ); ?></label></th>
					<td>
						<select name="tm_vitrine_home" id="tm_vitrine_home">
							<option value="depois" <?php selected( tm_vitrine_na_home(), 'depois' ); ?>><?php esc_html_e( 'Aparecer sozinha, abaixo do conteúdo da home', 'teste-mineires' ); ?></option>
							<option value="antes" <?php selected( tm_vitrine_na_home(), 'antes' ); ?>><?php esc_html_e( 'Aparecer sozinha, acima do conteúdo da home', 'teste-mineires' ); ?></option>
							<option value="" <?php selected( tm_vitrine_na_home(), '' ); ?>><?php esc_html_e( 'Não aparecer sozinha — eu coloco com o atalho', 'teste-mineires' ); ?></option>
						</select>
						<p class="description">
							<?php esc_html_e( 'Com a vitrine automática ligada você não precisa editar a home: ela entra sozinha. Para pôr em outra página, ou num lugar exato da home, use o atalho:', 'teste-mineires' ); ?>
							<code>[uai_vitrine]</code>
						</p>
						<?php tm_vitrine_diagnostico(); ?>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_vitrine_foto"><?php esc_html_e( 'Foto do cartão de exemplo', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="number" min="0" name="tm_vitrine_foto" id="tm_vitrine_foto" value="<?php echo esc_attr( (int) tm_opt( 'tm_vitrine_foto', 0 ) ); ?>" class="small-text" />
						<?php
						$foto_exemplo = (int) tm_opt( 'tm_vitrine_foto', 0 );
						$url_exemplo  = $foto_exemplo ? wp_get_attachment_image_url( $foto_exemplo, 'thumbnail' ) : '';
						?>
						<?php if ( $url_exemplo ) : ?>
							<img src="<?php echo esc_url( $url_exemplo ); ?>" alt="" style="height:54px;width:auto;vertical-align:middle;margin-left:10px;border-radius:4px" />
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( 'Na vitrine e na página do produto, quem ainda não fez o teste vê um cartão de exemplo. Ponha aqui o número (ID) de uma imagem da biblioteca para ela sair como a foto desse cartão. Em branco, sai a silhueta cinza.', 'teste-mineires' ); ?>
							<?php esc_html_e( 'O número aparece no endereço quando você abre a imagem na biblioteca: item=123.', 'teste-mineires' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_questions"><?php esc_html_e( 'Perguntas por teste', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="number" min="1" max="100" name="tm_questions" id="tm_questions" value="<?php echo esc_attr( tm_total_questions() ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( 'Sorteadas do banco de perguntas a cada tentativa.', 'teste-mineires' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_pass"><?php esc_html_e( 'Acertos para passar', 'teste-mineires' ); ?></label></th>
					<td><input type="number" min="1" max="100" name="tm_pass" id="tm_pass" value="<?php echo esc_attr( tm_pass_mark() ); ?>" class="small-text" /></td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_seconds"><?php esc_html_e( 'Segundos por pergunta', 'teste-mineires' ); ?></label></th>
					<td><input type="number" min="5" max="300" name="tm_seconds" id="tm_seconds" value="<?php echo esc_attr( tm_seconds_per_question() ); ?>" class="small-text" /></td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_retry_hours"><?php esc_html_e( 'Espera depois de reprovar', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="number" min="0" max="720" name="tm_retry_hours" id="tm_retry_hours" value="<?php echo esc_attr( tm_retry_hours() ); ?>" class="small-text" />
						<?php esc_html_e( 'horas', 'teste-mineires' ); ?>
						<p class="description"><?php esc_html_e( '0 deixa tentar de novo na hora.', 'teste-mineires' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_valid_days"><?php esc_html_e( 'Aprovação vale por', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="number" min="1" max="365" name="tm_valid_days" id="tm_valid_days" value="<?php echo esc_attr( tm_valid_days() ); ?>" class="small-text" />
						<?php esc_html_e( 'dias', 'teste-mineires' ); ?>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Administradores', 'teste-mineires' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="tm_admin_bypass" value="1" <?php checked( 1, (int) tm_opt( 'tm_admin_bypass', 1 ) ); ?> />
							<?php esc_html_e( 'Podem comprar sem fazer o teste (útil para você testar a loja).', 'teste-mineires' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'Conexão, redes e privacidade', 'teste-mineires' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="tm_proxy"><?php esc_html_e( 'O site fica atrás de', 'teste-mineires' ); ?></label></th>
					<td>
						<select name="tm_proxy" id="tm_proxy">
							<option value="nao" <?php selected( tm_opt( 'tm_proxy', 'nao' ), 'nao' ); ?>><?php esc_html_e( 'Nada (conexão direta)', 'teste-mineires' ); ?></option>
							<option value="cloudflare" <?php selected( tm_opt( 'tm_proxy', 'nao' ), 'cloudflare' ); ?>><?php esc_html_e( 'Cloudflare', 'teste-mineires' ); ?></option>
							<option value="proxy" <?php selected( tm_opt( 'tm_proxy', 'nao' ), 'proxy' ); ?>><?php esc_html_e( 'Outro intermediário (proxy, balanceador)', 'teste-mineires' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'O teste limita quantas provas saem de cada conexão. Se o site passa por um intermediário e isto fica em "Nada", todos os visitantes parecem ter o mesmo IP e o limite trava a prova para todo mundo depois de poucas tentativas.', 'teste-mineires' ); ?></p>
						<p class="description"><?php echo esc_html( sprintf( /* translators: %s: IP */ __( 'O IP que o teste está enxergando agora para você: %s', 'teste-mineires' ), tm_ip() ) ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_instagram"><?php esc_html_e( 'Seu Instagram', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" name="tm_instagram" id="tm_instagram" placeholder="@seuperfil" value="<?php echo esc_attr( tm_opt( 'tm_instagram', '' ) ); ?>" />
						<p class="description"><?php esc_html_e( 'Aparece na tela de agradecimento, convidando a pessoa a marcar você ao mostrar o cartão.', 'teste-mineires' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="tm_retention_days"><?php esc_html_e( 'Apagar provas que não passaram depois de', 'teste-mineires' ); ?></label></th>
					<td>
						<input type="number" min="0" max="3650" name="tm_retention_days" id="tm_retention_days" value="<?php echo esc_attr( tm_retention_days() ); ?>" class="small-text" />
						<?php esc_html_e( 'dias', 'teste-mineires' ); ?>
						<p class="description"><?php esc_html_e( 'Apaga, uma vez por dia, quem fez a prova e não passou (e quem começou e abandonou), junto com a foto e as respostas. Quem passou nunca é apagado: o cartão depende desses dados. 0 desliga. Sugestão: 90.', 'teste-mineires' ); ?></p>
						<?php $ultima = get_option( 'tm_last_purge' ); ?>
						<?php if ( is_array( $ultima ) && ! empty( $ultima['provas'] ) ) : ?>
							<p class="description"><?php echo esc_html( sprintf( /* translators: 1: data, 2: provas, 3: fotos */ __( 'Última limpeza: %1$s — %2$d provas e %3$d fotos apagadas.', 'teste-mineires' ), $ultima['quando'] . ' UTC', (int) $ultima['provas'], (int) $ultima['fotos'] ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Tentativas
 * ---------------------------------------------------------------------- */

function tm_attempts_page() {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Ações do painel.
	if ( isset( $_POST['tm_action'] ) && check_admin_referer( 'tm_attempts' ) ) {
		$email = isset( $_POST['tm_email'] ) ? tm_normalize_email( wp_unslash( $_POST['tm_email'] ) ) : '';

		if ( 'unlock' === $_POST['tm_action'] && $email && is_email( $email ) ) {
			tm_manual_approve( $email );
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( '%s liberado manualmente.', 'teste-mineires' ), $email ) ) . '</p></div>';
		}

		if ( 'reset' === $_POST['tm_action'] && $email && is_email( $email ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( tm_table(), array( 'email' => $email, 'passed' => 0 ) );
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Bloqueio de %s removido — pode tentar de novo agora.', 'teste-mineires' ), $email ) ) . '</p></div>';
		}

		if ( 'unificar' === $_POST['tm_action'] ) {
			$r = tm_unify_card_numbers();

			echo '<div class="notice notice-success"><p>' . esc_html( sprintf(
				/* translators: 1: e-mails, 2: linhas */
				__( 'Números unificados: %1$d e-mails arrumados, %2$d registros passaram a usar o primeiro número de cada um.', 'teste-mineires' ),
				(int) $r['emails'],
				(int) $r['linhas']
			) ) . '</p></div>';
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( 'SELECT * FROM ' . tm_table() . ' WHERE finished_at IS NOT NULL ORDER BY finished_at DESC LIMIT 300' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$stats = $wpdb->get_row( 'SELECT COUNT(*) AS total, SUM(passed) AS aprovados FROM ' . tm_table() . ' WHERE finished_at IS NOT NULL' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tentativas do teste', 'teste-mineires' ); ?></h1>

		<p>
			<?php
			$total     = $stats ? (int) $stats->total : 0;
			$aprovados = $stats ? (int) $stats->aprovados : 0;
			$taxa      = $total ? round( $aprovados * 100 / $total ) : 0;

			printf(
				/* translators: 1: total, 2: aprovados, 3: percentual */
				esc_html__( '%1$d testes concluídos · %2$d aprovados (%3$d%%)', 'teste-mineires' ),
				$total,
				$aprovados,
				$taxa
			);
			?>
		</p>

		<form method="post" style="background:#fff;border:1px solid #ccd0d4;padding:14px;margin:16px 0;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
			<?php wp_nonce_field( 'tm_attempts' ); ?>
			<label for="tm_email"><strong><?php esc_html_e( 'E-mail:', 'teste-mineires' ); ?></strong></label>
			<input type="email" name="tm_email" id="tm_email" class="regular-text" placeholder="pessoa@exemplo.com" required />
			<button type="submit" name="tm_action" value="unlock" class="button button-primary"><?php esc_html_e( 'Liberar compra manualmente', 'teste-mineires' ); ?></button>
			<button type="submit" name="tm_action" value="reset" class="button"><?php esc_html_e( 'Remover bloqueio de 24h', 'teste-mineires' ); ?></button>
		</form>

		<?php $duplicados = tm_count_duplicate_numbers(); ?>

		<?php if ( $duplicados ) : ?>
			<form method="post" class="notice notice-warning" style="padding:12px 14px;margin:16px 0">
				<?php wp_nonce_field( 'tm_attempts' ); ?>
				<p style="margin:0 0 10px">
					<strong>
						<?php
						printf(
							/* translators: %d: quantos e-mails */
							esc_html( _n(
								'%d e-mail está com mais de um número de usuário.',
								'%d e-mails estão com mais de um número de usuário.',
								$duplicados,
								'teste-mineires'
							) ),
							(int) $duplicados
						);
						?>
					</strong>
					<?php esc_html_e( 'Vem de antes, quando cada aprovação puxava um número novo. Daqui em diante isso não acontece mais: quem já tem cartão continua com o mesmo número ao refazer a prova.', 'teste-mineires' ); ?>
				</p>
				<p style="margin:0">
					<button type="submit" name="tm_action" value="unificar" class="button"><?php esc_html_e( 'Unificar pelo primeiro número de cada um', 'teste-mineires' ); ?></button>
					<span class="description" style="margin-left:8px"><?php esc_html_e( 'Mantém o número mais antigo — o que provavelmente já foi impresso — e reescreve os outros registros daquele e-mail.', 'teste-mineires' ); ?></span>
				</p>
			</form>
		<?php endif; ?>

		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:56px"><?php esc_html_e( 'Foto', 'teste-mineires' ); ?></th>
					<th><?php esc_html_e( 'Candidato', 'teste-mineires' ); ?></th>
					<th><?php esc_html_e( 'Nº do cartão', 'teste-mineires' ); ?></th>
					<th><?php esc_html_e( 'Resultado', 'teste-mineires' ); ?></th>
					<th><?php esc_html_e( 'Acertos', 'teste-mineires' ); ?></th>
					<th><?php esc_html_e( 'Concluído em', 'teste-mineires' ); ?></th>
					<th><?php esc_html_e( 'Pedido', 'teste-mineires' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'Nenhuma prova realizada ainda.', 'teste-mineires' ); ?></td></tr>
				<?php endif; ?>

				<?php foreach ( (array) $rows as $row ) : ?>
					<tr>
						<td>
							<?php if ( ! empty( $row->photo_id ) ) : ?>
								<a href="<?php echo esc_url( wp_get_attachment_url( (int) $row->photo_id ) ); ?>" target="_blank" rel="noopener">
									<?php echo wp_get_attachment_image( (int) $row->photo_id, array( 48, 48 ), false, array( 'style' => 'width:48px;height:48px;object-fit:cover;border-radius:6px' ) ); ?>
								</a>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
						<td>
							<strong><?php echo esc_html( $row->name ? $row->name : '—' ); ?></strong><br />
							<a href="mailto:<?php echo esc_attr( $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a>
							<?php
							$dados = ! empty( $row->data ) ? json_decode( $row->data, true ) : array();
							if ( is_array( $dados ) && $dados ) :
								?>
								<details style="margin-top:6px">
									<summary style="cursor:pointer;color:#2271b1"><?php esc_html_e( 'ver cadastro', 'teste-mineires' ); ?></summary>
									<table style="margin-top:6px;font-size:12px;line-height:1.5">
										<?php
										$rotulos = array();

										foreach ( tm_fields() as $key => $field ) {
											if ( 'file' === $field['type'] || 'note' === $field['type'] ) {
												continue;
											}

											$rotulos[ $key ] = $field['label'];
										}

										// Campos de cadastros antigos, que saíram do formulário.
										foreach ( tm_legacy_labels() as $key => $rotulo ) {
											if ( ! isset( $rotulos[ $key ] ) ) {
												$rotulos[ $key ] = $rotulo;
											}
										}
										?>
										<?php foreach ( $rotulos as $key => $rotulo ) : ?>
											<?php if ( empty( $dados[ $key ] ) ) { continue; } ?>
											<tr>
												<td style="padding:2px 10px 2px 0;color:#646970;vertical-align:top"><?php echo esc_html( $rotulo ); ?></td>
												<td style="padding:2px 0"><?php echo esc_html( $dados[ $key ] ); ?></td>
											</tr>
										<?php endforeach; ?>
									</table>
								</details>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( ! empty( $row->card_number ) ) : ?>
								<code style="font-size:13px;color:#8e1c20;font-weight:700"><?php echo esc_html( $row->card_number ); ?></code>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
						<td>
							<?php if ( (int) $row->passed === 1 ) : ?>
								<span style="color:#1d6479;font-weight:600"><?php esc_html_e( 'Aprovado', 'teste-mineires' ); ?></span>
							<?php else : ?>
								<span style="color:#c4272c;font-weight:600"><?php esc_html_e( 'Reprovado', 'teste-mineires' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $row->score . '/' . $row->total ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $row->finished_at, 'd/m/Y H:i' ) ); ?></td>
						<td>
							<?php if ( (int) $row->used_order ) : ?>
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . (int) $row->used_order . '&action=edit' ) ); ?>">#<?php echo esc_html( (int) $row->used_order ); ?></a>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/** Cria uma aprovação manual e manda o link por e-mail. */
function tm_manual_approve( $email ) {
	global $wpdb;

	$token = hash( 'sha256', wp_generate_password( 32, false, false ) . microtime() );
	$now   = gmdate( 'Y-m-d H:i:s' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->insert( tm_table(), array(
		'email'       => $email,
		'card_number' => tm_card_number_for( $email ),
		'ip'          => 'admin',
		'token'       => $token,
		'score'       => tm_pass_mark(),
		'total'       => tm_total_questions(),
		'passed'      => 1,
		'started_at'  => $now,
		'finished_at' => $now,
		'expires_at'  => gmdate( 'Y-m-d H:i:s', time() + ( tm_valid_days() * DAY_IN_SECONDS ) ),
	) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$attempt = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tm_table() . ' WHERE id = %d', (int) $wpdb->insert_id ) );

	if ( $attempt ) {
		tm_send_pass_email( $attempt );
	}
}

/* -------------------------------------------------------------------------
 * Aviso: o teste não serve de nada sem um produto escolhido
 * ---------------------------------------------------------------------- */

/**
 * Nas telas do plugin, avisa se ninguém escolheu o produto protegido — ou se
 * o que estava escolhido sumiu da loja.
 */
function tm_aviso_produto() {
	$tela = get_current_screen();

	if ( ! $tela || false === strpos( (string) $tela->id, 'tm_question' ) ) {
		return;
	}

	if ( ! function_exists( 'wc_get_product' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$id   = tm_product_id();
	$link = admin_url( 'edit.php?post_type=tm_question&page=tm-settings' );

	if ( ! $id ) {
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'O teste não está bloqueando produto nenhum: falta escolher qual produto exige a prova.', 'teste-mineires' ),
			esc_url( $link ),
			esc_html__( 'escolher o UAI Card agora', 'teste-mineires' )
		);

		return;
	}

	if ( ! wc_get_product( $id ) ) {
		printf(
			'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'O produto protegido pelo teste não existe mais na loja.', 'teste-mineires' ),
			esc_url( $link ),
			esc_html__( 'escolher outro', 'teste-mineires' )
		);
	}
}
add_action( 'admin_notices', 'tm_aviso_produto' );

/** O desconto do combo nunca é negativo. */
function tm_limpa_valor( $valor ) {
	return max( 0, (float) str_replace( ',', '.', (string) $valor ) );
}

/* -------------------------------------------------------------------------
 * Por que a vitrine não aparece
 * ---------------------------------------------------------------------- */

/**
 * Lista, item por item, o que falta para a vitrine entrar no ar.
 *
 * Economiza o "não tá aparecendo e eu não sei por quê": a tela responde.
 */
function tm_vitrine_diagnostico() {
	$livro  = tm_book_id() ? wc_get_product( tm_book_id() ) : null;
	$cartao = tm_card_product_id() ? wc_get_product( tm_card_product_id() ) : null;

	$itens = array(
		array(
			tm_has_woo(),
			__( 'WooCommerce ativo', 'teste-mineires' ),
			__( 'Sem ele não há produto nem carrinho.', 'teste-mineires' ),
		),
		array(
			(bool) $livro,
			__( 'Produto do livro escolhido', 'teste-mineires' ),
			$livro ? $livro->get_name() : __( 'Escolha no campo "Produto do livro", aqui em cima.', 'teste-mineires' ),
		),
		array(
			(bool) $cartao,
			__( 'Produto do UAI Card escolhido', 'teste-mineires' ),
			$cartao
				? $cartao->get_name()
				: __( 'Crie o produto UAI Card na loja e escolha no campo "Produto protegido".', 'teste-mineires' ),
		),
		array(
			(bool) tm_vitrine_na_home(),
			__( 'Vitrine automática ligada', 'teste-mineires' ),
			__( 'O seletor logo acima.', 'teste-mineires' ),
		),
		array(
			tm_combo_ativo(),
			__( 'Oferta dos dois juntos', 'teste-mineires' ),
			tm_combo_ativo()
				? __( 'No ar.', 'teste-mineires' )
				: ( tm_combo_preco_ok()
					? __( 'Escondida: o livro ou o cartão está sem estoque.', 'teste-mineires' )
					: __( 'Opcional: sem um preço de combo menor que a soma, a vitrine mostra só duas ofertas.', 'teste-mineires' ) ),
		),
	);

	echo '<ul style="margin:10px 0 0;line-height:1.7">';

	foreach ( $itens as $item ) {
		printf(
			'<li>%s <strong>%s</strong> — <span class="description">%s</span></li>',
			$item[0] ? '✅' : '⚠️',
			esc_html( $item[1] ),
			esc_html( $item[2] )
		);
	}

	echo '</ul>';

	printf(
		'<p class="description" style="margin-top:10px;max-width:70ch">%s <code>[uai_vitrine]</code></p>',
		esc_html__( 'Se tudo acima estiver verde e mesmo assim a vitrine não aparecer, a sua home é montada pelo tema ou por um construtor de páginas. Nesse caso o plugin tenta encaixá-la logo antes do rodapé; se ainda assim não couber bem, ponha o atalho no lugar exato que você quiser:', 'teste-mineires' )
	);
}
