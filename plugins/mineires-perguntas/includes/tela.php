<?php
/**
 * A tela do painel, em Ferramentas.
 *
 * @package MineiresPerguntas
 */

defined( 'ABSPATH' ) || exit;

function mnp_menu() {
	add_management_page(
		__( 'Importar perguntas', 'mineires-perguntas' ),
		__( 'Importar perguntas', 'mineires-perguntas' ),
		'manage_options',
		'mineires-perguntas',
		'mnp_pagina'
	);
}
add_action( 'admin_menu', 'mnp_menu' );

function mnp_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'mineires-perguntas' ), $args ),
		admin_url( 'tools.php' ) );
}

/** Recebe os botões. Tudo com nonce: são ações que gravam e apagam. */
function mnp_processar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'mineires-perguntas' ) );
	}

	check_admin_referer( 'mnp' );

	$acao = isset( $_POST['acao'] ) ? sanitize_key( wp_unslash( $_POST['acao'] ) ) : '';
	$volta = array();

	/*
	 * A trava vale aqui também, e não só escondendo o botão.
	 * Botão escondido continua acionável por quem montar o formulário na
	 * mão, e o estrago aqui seria cem perguntas tortas no site.
	 */
	$mapa_atual = mnp_mapa();

	if ( in_array( $acao, array( 'ensaiar', 'importar' ), true ) && empty( $mapa_atual['conferido'] ) ) {
		wp_safe_redirect( mnp_url( array( 'aviso' => 'travado' ) ) );
		exit;
	}

	if ( 'enviar' === $acao ) {
		$arquivo = isset( $_FILES['mnp_planilha'] ) ? $_FILES['mnp_planilha'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$guardado = mnp_guardar_envio( $arquivo );

		if ( is_wp_error( $guardado ) ) {
			$volta['aviso'] = 'envio_ruim';
			$volta['erro'] = $guardado->get_error_message();
		} else {
			$volta['aviso'] = 'enviado';
		}

	} elseif ( 'usar_do_plugin' === $acao ) {
		$volta['aviso'] = mnp_apagar_envio() ? 'voltou_plugin' : 'ja_era_do_plugin';

	} elseif ( 'adivinhar' === $acao ) {
		$mapa = mnp_mapa();
		$palpite = mnp_adivinhar( $mapa['tipo'] );

		if ( $palpite && $palpite['completo'] ) {
			$novo = array_merge( $mapa, array(
				'alt_modo'      => $palpite['alt_modo'],
				'alt_campos'    => $palpite['alt_campos'] ? $palpite['alt_campos'] : $mapa['alt_campos'],
				'alt_lista'     => $palpite['alt_lista'] ? $palpite['alt_lista'] : $mapa['alt_lista'],
				'correta'       => $palpite['correta'],
				'formato'       => $palpite['formato'],
				'justificativa' => $palpite['justificativa'],
				'conferido'     => 0,   // ainda assim exige o ensaio antes de soltar
			) );
			mnp_salvar_mapa( $novo );
			$volta['aviso'] = 'adivinhado';
		} else {
			$volta['aviso'] = 'sem_palpite';
		}

	} elseif ( 'salvar' === $acao ) {
		mnp_salvar_mapa( isset( $_POST['mapa'] ) ? (array) wp_unslash( $_POST['mapa'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$volta['aviso'] = 'salvo';

	} elseif ( 'ensaiar' === $acao ) {
		$linhas = mnp_ler_csv();

		if ( is_wp_error( $linhas ) ) {
			$volta['aviso'] = 'sem_csv';
		} else {
			$id = mnp_gravar( $linhas[0], mnp_mapa(), 'draft' );
			$volta['aviso'] = is_wp_error( $id ) ? 'erro' : ( $id ? 'ensaiado' : 'ja_existe' );

			if ( ! is_wp_error( $id ) && $id ) {
				$volta['ensaio'] = $id;
			}
		}

	} elseif ( 'importar' === $acao ) {
		$de = isset( $_POST['de'] ) ? (int) $_POST['de'] : 0;
		$r = mnp_importar_lote( $de );

		$volta['aviso'] = $r['fim'] ? 'acabou' : 'lote';
		$volta['criadas'] = $r['criadas'];
		$volta['repetidas'] = $r['repetidas'];

		if ( ! $r['fim'] ) {
			$volta['de'] = $r['proximo'];
		}

	} elseif ( 'desfazer' === $acao ) {
		$volta['aviso'] = 'desfeito';
		$volta['apagadas'] = mnp_desfazer();
	}

	wp_safe_redirect( mnp_url( $volta ) );
	exit;
}
add_action( 'admin_post_mnp', 'mnp_processar' );

function mnp_botao( $acao, $rotulo, $classe = 'button', $extra = array() ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
		style="display:inline-block;margin:0 6px 6px 0">
		<?php wp_nonce_field( 'mnp' ); ?>
		<input type="hidden" name="action" value="mnp" />
		<input type="hidden" name="acao" value="<?php echo esc_attr( $acao ); ?>" />
		<?php foreach ( $extra as $k => $v ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
		<?php endforeach; ?>
		<button type="submit" class="<?php echo esc_attr( $classe ); ?>"><?php echo esc_html( $rotulo ); ?></button>
	</form>
	<?php
}

/** O que a inspeção descobriu sobre as perguntas que já existem. */
function mnp_inspecao( $mapa ) {
	$exemplo = get_posts( array(
		'post_type'      => $mapa['tipo'],
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
	) );

	echo '<h2>' . esc_html__( 'Como este site guarda uma pergunta', 'mineires-perguntas' ) . '</h2>';

	if ( ! $exemplo ) {
		echo '<p>' . sprintf(
			/* translators: %s: nome do tipo de conteúdo */
			esc_html__( 'Não achei nenhuma pergunta do tipo "%s".', 'mineires-perguntas' ),
			esc_html( $mapa['tipo'] )
		) . '</p>';

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$tipos = $wpdb->get_results(
			"SELECT post_type, COUNT(*) AS n FROM {$wpdb->posts}
			 WHERE post_status NOT IN ('auto-draft','inherit')
			 GROUP BY post_type ORDER BY n DESC LIMIT 20" );

		echo '<p>' . esc_html__( 'Os tipos que existem aqui são:', 'mineires-perguntas' ) . '</p><ul>';

		foreach ( $tipos as $t ) {
			echo '<li><code>' . esc_html( $t->post_type ) . '</code> — ' . (int) $t->n . '</li>';
		}

		echo '</ul><p>' . esc_html__( 'O das perguntas costuma ter "question" ou "quiz" no nome. Ponha o certo no campo "Tipo de conteúdo" e salve.', 'mineires-perguntas' ) . '</p>';
		return;
	}

	$p = $exemplo[0];

	echo '<p>' . sprintf(
		/* translators: 1: id, 2: título */
		esc_html__( 'Li a pergunta #%1$d — "%2$s" — e ela guarda isto:', 'mineires-perguntas' ),
		(int) $p->ID, esc_html( mb_substr( $p->post_title, 0, 60 ) )
	) . '</p>';

	echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>'
		. esc_html__( 'Campo', 'mineires-perguntas' ) . '</th><th>'
		. esc_html__( 'Conteúdo', 'mineires-perguntas' ) . '</th></tr></thead><tbody>';

	foreach ( get_post_meta( $p->ID ) as $campo => $valores ) {
		$v = maybe_unserialize( $valores[0] );
		$v = is_array( $v ) ? wp_json_encode( $v, JSON_UNESCAPED_UNICODE ) : (string) $v;

		echo '<tr><td><code>' . esc_html( $campo ) . '</code></td><td>'
			. esc_html( mb_substr( $v, 0, 90 ) ) . '</td></tr>';
	}

	echo '</tbody></table>';

	$taxos = get_object_taxonomies( $mapa['tipo'] );

	echo '<p>' . esc_html__( 'Agrupamentos desse tipo:', 'mineires-perguntas' ) . ' '
		. ( $taxos ? '<code>' . esc_html( implode( '</code>, <code>', $taxos ) ) . '</code>'
			: esc_html__( 'nenhum', 'mineires-perguntas' ) ) . '</p>';

	$palpite = mnp_adivinhar( $mapa['tipo'] );

	if ( $palpite && $palpite['completo'] ) {
		echo '<div class="notice notice-info inline" style="max-width:860px"><p><strong>'
			. esc_html__( 'Acho que já sei quais são:', 'mineires-perguntas' ) . '</strong></p><ul style="margin:0 0 10px 20px;list-style:disc">';

		echo '<li>' . esc_html__( 'Alternativas:', 'mineires-perguntas' ) . ' <code>'
			. esc_html( 'lista' === $palpite['alt_modo'] ? $palpite['alt_lista'] : $palpite['alt_campos'] )
			. '</code></li>';
		echo '<li>' . esc_html__( 'Resposta:', 'mineires-perguntas' ) . ' <code>'
			. esc_html( $palpite['correta'] ) . '</code> (' . esc_html( $palpite['formato'] ) . ')</li>';
		echo '<li>' . esc_html__( 'Explicação:', 'mineires-perguntas' ) . ' <code>'
			. esc_html( $palpite['justificativa'] ? $palpite['justificativa'] : '—' ) . '</code></li>';

		echo '</ul><p>';
		mnp_botao( 'adivinhar', __( 'Usar esta sugestão', 'mineires-perguntas' ), 'button button-primary' );
		echo ' <span class="description">'
			. esc_html__( 'Ela preenche o formulário abaixo. Confira, marque a confirmação e faça o ensaio antes de importar tudo.', 'mineires-perguntas' )
			. '</span></p></div>';
	} else {
		echo '<p><strong>' . esc_html__( 'Copie esses nomes para o formulário abaixo.', 'mineires-perguntas' )
			. '</strong> ' . esc_html__( 'As quatro alternativas, a resposta e a explicação.', 'mineires-perguntas' ) . '</p>';
	}
}

function mnp_avisos() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$aviso = isset( $_GET['aviso'] ) ? sanitize_key( wp_unslash( $_GET['aviso'] ) ) : '';

	if ( ! $aviso ) {
		return;
	}

	$criadas = isset( $_GET['criadas'] ) ? (int) $_GET['criadas'] : 0;
	$repetidas = isset( $_GET['repetidas'] ) ? (int) $_GET['repetidas'] : 0;
	$apagadas = isset( $_GET['apagadas'] ) ? (int) $_GET['apagadas'] : 0;
	$ensaio = isset( $_GET['ensaio'] ) ? (int) $_GET['ensaio'] : 0;
	$erro = isset( $_GET['erro'] ) ? sanitize_text_field( wp_unslash( $_GET['erro'] ) ) : '';
	// phpcs:enable

	$tipo = 'notice-success';
	$texto = '';

	if ( 'enviado' === $aviso ) {
		$texto = __( 'Planilha recebida. Confira a conferência abaixo e siga para o ensaio.', 'mineires-perguntas' );

	} elseif ( 'envio_ruim' === $aviso ) {
		$tipo = 'notice-error';
		$texto = $erro ? $erro : __( 'Não consegui receber a planilha.', 'mineires-perguntas' );

	} elseif ( 'voltou_plugin' === $aviso ) {
		$tipo = 'notice-warning';
		$texto = __( 'Apaguei a planilha enviada. Voltamos para a de exemplo, que vem dentro do plugin.', 'mineires-perguntas' );

	} elseif ( 'ja_era_do_plugin' === $aviso ) {
		$texto = __( 'Já estava usando a planilha de exemplo do plugin.', 'mineires-perguntas' );

	} elseif ( 'salvo' === $aviso ) {
		$texto = __( 'Ajustes salvos.', 'mineires-perguntas' );

	} elseif ( 'ensaiado' === $aviso ) {
		$texto = sprintf(
			/* translators: %s: link para editar */
			__( 'Criei UMA pergunta como rascunho. %s — confira se as alternativas caíram nos campos certos antes de importar o resto.', 'mineires-perguntas' ),
			'<a href="' . esc_url( get_edit_post_link( $ensaio ) ) . '">' . __( 'Abrir a pergunta', 'mineires-perguntas' ) . '</a>'
		);

	} elseif ( 'ja_existe' === $aviso ) {
		$tipo = 'notice-warning';
		$texto = __( 'A primeira pergunta da planilha já existe no site. Pode ir direto para a importação.', 'mineires-perguntas' );

	} elseif ( 'lote' === $aviso ) {
		$texto = sprintf(
			/* translators: 1: criadas, 2: repetidas */
			__( 'Lote importado: %1$d criadas, %2$d já existiam. Clique em "Importar o próximo lote" para seguir.', 'mineires-perguntas' ),
			$criadas, $repetidas );

	} elseif ( 'acabou' === $aviso ) {
		$texto = sprintf(
			/* translators: 1: criadas, 2: repetidas */
			__( 'Acabou. Neste lote: %1$d criadas, %2$d já existiam. Todas as perguntas da planilha estão no site.', 'mineires-perguntas' ),
			$criadas, $repetidas );

	} elseif ( 'desfeito' === $aviso ) {
		$tipo = 'notice-warning';
		$texto = sprintf(
			/* translators: %d: quantidade */
			__( 'Apaguei %d perguntas — só as que este plugin criou.', 'mineires-perguntas' ), $apagadas );

	} elseif ( 'adivinhado' === $aviso ) {
		$texto = __( 'Preenchi os campos com o que li de uma pergunta verdadeira. Confira abaixo, marque a confirmação, salve e faça o ensaio.', 'mineires-perguntas' );

	} elseif ( 'sem_palpite' === $aviso ) {
		$tipo = 'notice-warning';
		$texto = __( 'Não consegui deduzir. Ou não há pergunta criada à mão para eu ler, ou o tipo de conteúdo está errado. Veja a tabela da inspeção e preencha à mão.', 'mineires-perguntas' );

	} elseif ( 'travado' === $aviso ) {
		$tipo = 'notice-error';
		$texto = __( 'Travado: marque "Conferi os campos acima" e salve antes de ensaiar ou importar.', 'mineires-perguntas' );

	} elseif ( 'sem_csv' === $aviso ) {
		$tipo = 'notice-error';
		$texto = __( 'Não achei planilha nenhuma para ler. Envie um arquivo CSV no passo 1.', 'mineires-perguntas' );

	} else {
		$tipo = 'notice-error';
		$texto = __( 'Algo deu errado ao gravar.', 'mineires-perguntas' );
	}

	echo '<div class="notice ' . esc_attr( $tipo ) . '"><p>' . wp_kses_post( $texto ) . '</p></div>';
}

function mnp_pagina() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$mapa = mnp_mapa();
	$linhas = mnp_ler_csv();
	$erro_csv = is_wp_error( $linhas );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$de = isset( $_GET['de'] ) ? (int) $_GET['de'] : 0;

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Importar perguntas', 'mineires-perguntas' ); ?></h1>

		<?php mnp_avisos(); ?>

		<p style="max-width:720px">
			<?php esc_html_e( 'Este plugin põe no teste as perguntas de uma planilha. Depois de importadas, elas viram perguntas normais: aparecem na lista do painel e você edita, apaga ou cria outras como sempre.', 'mineires-perguntas' ); ?>
		</p>

		<h2><?php esc_html_e( '1. A planilha', 'mineires-perguntas' ); ?></h2>

		<?php
		$enviada = mnp_csv_enviado();
		$nome_envio = mnp_nome_envio();
		?>

		<div class="card" style="max-width:720px;padding:4px 20px 14px">
			<p>
				<?php if ( $enviada ) : ?>
					<strong><?php esc_html_e( 'Usando a planilha que você enviou:', 'mineires-perguntas' ); ?></strong>
					<code><?php echo esc_html( $nome_envio ? $nome_envio : basename( $enviada ) ); ?></code>
				<?php else : ?>
					<strong><?php esc_html_e( 'Usando a planilha de exemplo que vem no plugin.', 'mineires-perguntas' ); ?></strong>
					<?php esc_html_e( 'Envie a sua abaixo para trocar.', 'mineires-perguntas' ); ?>
				<?php endif; ?>
			</p>

			<form method="post" enctype="multipart/form-data"
				action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mnp' ); ?>
				<input type="hidden" name="action" value="mnp" />
				<input type="hidden" name="acao" value="enviar" />
				<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo (int) MNP_ENVIO_MAX; ?>" />

				<p>
					<input type="file" name="mnp_planilha" accept=".csv,text/csv,text/plain" required />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Enviar planilha', 'mineires-perguntas' ); ?></button>
				</p>

				<p class="description">
					<?php esc_html_e( 'Arquivo .csv, até 2 MB. A primeira linha tem de ser o cabeçalho:', 'mineires-perguntas' ); ?>
					<code>tema;pergunta;a;b;c;d;correta;justificativa</code><br />
					<?php esc_html_e( 'Separador ponto e vírgula ou vírgula, tanto faz. Obrigatórias: pergunta, as quatro alternativas e a letra da correta (A, B, C ou D). Tema e justificativa são opcionais.', 'mineires-perguntas' ); ?>
					<?php if ( file_exists( MNP_DIR . 'modelo-perguntas.csv' ) ) : ?>
						<br /><a href="<?php echo esc_url( plugins_url( 'modelo-perguntas.csv', MNP_ARQUIVO ) ); ?>" download><?php esc_html_e( 'Baixar um modelo preenchido', 'mineires-perguntas' ); ?></a>
					<?php endif; ?>
				</p>
			</form>

			<?php if ( $enviada ) : ?>
				<p class="description">
					<?php esc_html_e( 'Enviar outra troca esta. Para voltar à de exemplo:', 'mineires-perguntas' ); ?>
					<?php mnp_botao( 'usar_do_plugin', __( 'descartar a planilha enviada', 'mineires-perguntas' ), 'button-link' ); ?>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( $erro_csv ) : ?>
			<p style="color:#b32d2e"><?php echo esc_html( $linhas->get_error_message() ); ?></p>
		<?php else :
			$problemas = mnp_conferir( $linhas );
			$gab = mnp_gabarito( $linhas );
			?>
			<p>
				<strong><?php echo (int) count( $linhas ); ?></strong>
				<?php esc_html_e( 'perguntas na planilha.', 'mineires-perguntas' ); ?>
				<?php esc_html_e( 'Gabarito:', 'mineires-perguntas' ); ?>
				<?php foreach ( $gab as $letra => $n ) : ?>
					<code><?php echo esc_html( $letra . ': ' . $n ); ?></code>
				<?php endforeach; ?>
			</p>

			<?php if ( $problemas ) : ?>
				<div class="notice notice-error inline"><p>
					<strong><?php esc_html_e( 'A planilha tem problemas. Corrija antes de importar:', 'mineires-perguntas' ); ?></strong>
				</p><ul style="margin:0 0 10px 20px;list-style:disc">
					<?php foreach ( array_slice( $problemas, 0, 15 ) as $x ) : ?>
						<li><?php echo esc_html( $x ); ?></li>
					<?php endforeach; ?>
				</ul></div>
			<?php else : ?>
				<p style="color:#1a7f37"><?php esc_html_e( 'Conferida: toda pergunta tem enunciado, quatro alternativas e resposta válida.', 'mineires-perguntas' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>

		<h2><?php esc_html_e( '2. Inspecionar', 'mineires-perguntas' ); ?></h2>
		<?php mnp_inspecao( $mapa ); ?>

		<h2><?php esc_html_e( '3. Apontar os campos', 'mineires-perguntas' ); ?></h2>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mnp' ); ?>
			<input type="hidden" name="action" value="mnp" />
			<input type="hidden" name="acao" value="salvar" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mnp-tipo"><?php esc_html_e( 'Tipo de conteúdo', 'mineires-perguntas' ); ?></label></th>
					<td><input id="mnp-tipo" name="mapa[tipo]" type="text" class="regular-text"
						value="<?php echo esc_attr( $mapa['tipo'] ); ?>" />
					<p class="description"><?php esc_html_e( 'O tipo das perguntas do teste.', 'mineires-perguntas' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'As alternativas', 'mineires-perguntas' ); ?></th>
					<td>
						<label><input type="radio" name="mapa[alt_modo]" value="campos"
							<?php checked( $mapa['alt_modo'], 'campos' ); ?> />
							<?php esc_html_e( 'em quatro campos separados:', 'mineires-perguntas' ); ?></label>
						<input name="mapa[alt_campos]" type="text" class="regular-text"
							value="<?php echo esc_attr( $mapa['alt_campos'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Os quatro nomes separados por vírgula, na ordem A, B, C, D.', 'mineires-perguntas' ); ?></p>

						<label style="display:block;margin-top:10px"><input type="radio" name="mapa[alt_modo]" value="lista"
							<?php checked( $mapa['alt_modo'], 'lista' ); ?> />
							<?php esc_html_e( 'ou num campo só, como lista:', 'mineires-perguntas' ); ?></label>
						<input name="mapa[alt_lista]" type="text" class="regular-text"
							value="<?php echo esc_attr( $mapa['alt_lista'] ); ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mnp-correta"><?php esc_html_e( 'A resposta certa', 'mineires-perguntas' ); ?></label></th>
					<td>
						<input id="mnp-correta" name="mapa[correta]" type="text" class="regular-text"
							value="<?php echo esc_attr( $mapa['correta'] ); ?>" />
						<select name="mapa[formato]">
							<option value="letra" <?php selected( $mapa['formato'], 'letra' ); ?>><?php esc_html_e( 'gravada como letra (A–D)', 'mineires-perguntas' ); ?></option>
							<option value="indice" <?php selected( $mapa['formato'], 'indice' ); ?>><?php esc_html_e( 'como índice (0–3)', 'mineires-perguntas' ); ?></option>
							<option value="numero" <?php selected( $mapa['formato'], 'numero' ); ?>><?php esc_html_e( 'como número (1–4)', 'mineires-perguntas' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mnp-just"><?php esc_html_e( 'A explicação', 'mineires-perguntas' ); ?></label></th>
					<td><input id="mnp-just" name="mapa[justificativa]" type="text" class="regular-text"
						value="<?php echo esc_attr( $mapa['justificativa'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Deixe vazio se o seu teste não tiver esse campo.', 'mineires-perguntas' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="mnp-tema"><?php esc_html_e( 'Agrupar por tema', 'mineires-perguntas' ); ?></label></th>
					<td><input id="mnp-tema" name="mapa[tema]" type="text" class="regular-text"
						value="<?php echo esc_attr( $mapa['tema'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Nome da taxonomia. Vazio para não agrupar.', 'mineires-perguntas' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'As perguntas nascem', 'mineires-perguntas' ); ?></th>
					<td><select name="mapa[situacao]">
						<option value="publish" <?php selected( $mapa['situacao'], 'publish' ); ?>><?php esc_html_e( 'publicadas, já valendo', 'mineires-perguntas' ); ?></option>
						<option value="draft" <?php selected( $mapa['situacao'], 'draft' ); ?>><?php esc_html_e( 'como rascunho, para revisar', 'mineires-perguntas' ); ?></option>
					</select></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Confirmação', 'mineires-perguntas' ); ?></th>
					<td><label><input type="checkbox" name="mapa[conferido]" value="1"
						<?php checked( $mapa['conferido'], 1 ); ?> />
						<?php esc_html_e( 'Conferi os campos acima com a inspeção', 'mineires-perguntas' ); ?></label>
					<p class="description"><?php esc_html_e( 'Sem isto marcado, o ensaio e a importação ficam travados. Importar com os campos errados cria perguntas quebradas em série.', 'mineires-perguntas' ); ?></p></td>
				</tr>
			</table>

			<?php submit_button( __( 'Salvar ajustes', 'mineires-perguntas' ) ); ?>
		</form>

		<h2><?php esc_html_e( '4. Ensaiar e importar', 'mineires-perguntas' ); ?></h2>

		<?php if ( ! $mapa['conferido'] ) : ?>
			<p style="color:#b32d2e">
				<?php esc_html_e( 'Travado: marque a confirmação acima e salve.', 'mineires-perguntas' ); ?>
			</p>
		<?php elseif ( $erro_csv ) : ?>
			<p style="color:#b32d2e"><?php esc_html_e( 'Sem planilha, não há o que importar.', 'mineires-perguntas' ); ?></p>
		<?php else : ?>
			<p>
				<?php mnp_botao( 'ensaiar', __( 'Ensaiar com uma pergunta', 'mineires-perguntas' ) ); ?>
				<?php mnp_botao(
					'importar',
					$de ? sprintf(
						/* translators: %d: a partir de qual */
						__( 'Importar o próximo lote (a partir da %d)', 'mineires-perguntas' ), $de + 1 )
						: __( 'Importar o primeiro lote', 'mineires-perguntas' ),
					'button button-primary',
					array( 'de' => $de )
				); ?>
			</p>
			<p class="description" style="max-width:720px">
				<?php printf(
					/* translators: 1: tamanho do lote, 2: já importadas */
					esc_html__( 'Vai de %1$d em %1$d, para não pesar na memória do servidor. Já vieram deste plugin: %2$d perguntas. Rodar de novo não duplica nada.', 'mineires-perguntas' ),
					(int) MNP_LOTE, (int) mnp_quantas_importadas() ); ?>
			</p>

			<h2><?php esc_html_e( 'Voltar atrás', 'mineires-perguntas' ); ?></h2>
			<p class="description" style="max-width:720px">
				<?php esc_html_e( 'Apaga só as perguntas que este plugin criou — elas levam um carimbo próprio. O que você escreveu à mão não é tocado. Apaga até 100 por vez.', 'mineires-perguntas' ); ?>
			</p>
			<?php mnp_botao( 'desfazer', __( 'Apagar as perguntas importadas', 'mineires-perguntas' ), 'button button-link-delete' ); ?>
		<?php endif; ?>
	</div>
	<?php
}
