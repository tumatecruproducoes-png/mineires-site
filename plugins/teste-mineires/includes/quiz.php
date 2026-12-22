<?php
/**
 * A prova teórica do UAI Card: cadastro, sorteio das questões
 * e correção no servidor.
 *
 * Nada do gabarito trafega para o navegador: a cada resposta o servidor
 * confere, guarda o placar numa sessão temporária e devolve só a próxima
 * questão.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Assets
 * ---------------------------------------------------------------------- */

/** A página em que a prova aparece — pelo ajuste ou pelo shortcode. */
function tm_is_quiz_page() {
	if ( ! is_singular() ) {
		return false;
	}

	$post = get_post();

	if ( ! $post ) {
		return false;
	}

	if ( (int) $post->ID === (int) tm_opt( 'tm_page_id', 0 ) ) {
		return true;
	}

	return has_shortcode( (string) $post->post_content, 'teste_compra' );
}

/**
 * Marca o corpo da página da prova.
 *
 * Serve para o CSS do plugin apertar os espaços do tema só aqui — o título
 * da página e a tarja da autorização —, sem tocar em nenhuma outra tela.
 */
function tm_body_class( $classes ) {
	if ( tm_is_quiz_page() ) {
		$classes[] = 'tm-pagina-teste';
	}

	if ( tm_is_landing_page() ) {
		$classes[] = 'tm-pagina-entrada';
	}

	return $classes;
}
add_filter( 'body_class', 'tm_body_class' );

function tm_assets() {
	if ( ! tm_is_quiz_page() ) {
		return;
	}

	wp_enqueue_style( 'tm-quiz', TM_URL . 'assets/quiz.css', array(), TM_VERSION );
	wp_enqueue_script( 'tm-quiz', TM_URL . 'assets/quiz.js', array(), TM_VERSION, true );

	$grupos = array();

	foreach ( tm_field_groups() as $grupo => $regra ) {
		if ( tm_group_fields( $grupo ) ) {
			$grupos[ $grupo ] = $regra['message'];
		}
	}

	wp_localize_script( 'tm-quiz', 'TM', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'tm_quiz' ),
		'groups'  => $grupos,
		'i18n'    => array(
			'error'     => __( 'Algo deu errado. Tente novamente em instantes.', 'teste-mineires' ),
			'expired'   => __( 'Esta página ficou aberta por muito tempo. Atualize a página (tecla F5) e tente de novo.', 'teste-mineires' ),
			'sending'   => __( 'Enviando…', 'teste-mineires' ),
			'timeUp'    => __( 'Tempo esgotado!', 'teste-mineires' ),
			'question'  => __( 'Questão', 'teste-mineires' ),
			'of'        => __( 'de', 'teste-mineires' ),
			'approved'  => __( 'Aprovado', 'teste-mineires' ),
			'rejected'  => __( 'Indeferido', 'teste-mineires' ),
			'hits'      => __( 'acertos', 'teste-mineires' ),
			'okText'    => __( 'Cadastro deferido. Emita agora o seu UAI Card provisório, válido por 2 anos — a taxa de emissão cobre a impressão e a entrega no seu endereço. Mandamos também um link no seu e-mail, caso prefira concluir de outro aparelho.', 'teste-mineires' ),
			'okButton'  => __( 'Emitir meu UAI Card', 'teste-mineires' ),
			'noText'    => __( 'Faltaram %1$d acertos para os %2$d exigidos. O candidato pode repetir a prova em %3$s.', 'teste-mineires' ),
			'noButton'  => __( 'Voltar ao site', 'teste-mineires' ),
			'comboButton' => __( 'Quero os dois por %s', 'teste-mineires' ),
			'comboSave'   => __( 'Cartão + livro no mesmo pedido, com frete único. Você economiza %s.', 'teste-mineires' ),
			'onlyCard'    => __( 'Quero só o cartão', 'teste-mineires' ),
			'bookButton'  => __( 'Enquanto isso, conheça o livro', 'teste-mineires' ),
			'photoBig'  => __( 'A foto precisa ter no máximo 5 MB.', 'teste-mineires' ),
			'required'  => __( 'Preencha todos os campos obrigatórios do cadastro.', 'teste-mineires' ),
		),
	) );
}
add_action( 'wp_enqueue_scripts', 'tm_assets' );

/* -------------------------------------------------------------------------
 * 2. Campos do cadastro
 * ---------------------------------------------------------------------- */

/**
 * Cadastro exigido antes da prova.
 * Para mudar, use o filtro 'tm_fields' num tema filho.
 */
function tm_fields() {
	$fields = array(
		'nome' => array(
			'label'    => __( 'Nome completo', 'teste-mineires' ),
			'type'     => 'text',
			'required' => true,
		),
		'filiacao_aviso' => array(
			'label' => __( 'Fi di quem', 'teste-mineires' ),
			'type'  => 'note',
			'full'  => true,
		),
		'pai' => array(
			'label' => __( 'Nome do pai', 'teste-mineires' ),
			'type'  => 'text',
			'group' => 'filiacao',
		),
		'mae' => array(
			'label' => __( 'Nome da mãe', 'teste-mineires' ),
			'type'  => 'text',
			'group' => 'filiacao',
		),
		'criou' => array(
			'label' => __( 'Ou quem criou', 'teste-mineires' ),
			'type'  => 'text',
			'group' => 'filiacao',
			'full'  => true,
			'hint'  => __( 'Avó, tia, padrinho — quem criou vale.', 'teste-mineires' ),
		),
		'origem_cidade' => array(
			'label'    => __( 'Cidade onde nasceu', 'teste-mineires' ),
			'type'     => 'text',
			'required' => true,
		),
		'origem_uf' => array(
			'label'       => __( 'Estado onde nasceu', 'teste-mineires' ),
			'type'        => 'select',
			'required'    => true,
			'options'     => tm_ufs(),
			'placeholder' => __( 'UF', 'teste-mineires' ),
			'hint'        => __( 'A sigla do estado de nascimento.', 'teste-mineires' ),
		),
		'cidade_atual' => array(
			'label'    => __( 'Cidade onde mora em Minas', 'teste-mineires' ),
			'type'     => 'text',
			'required' => true,
		),
		'desde' => array(
			'label'    => __( 'Mineiro desde (ano)', 'teste-mineires' ),
			'type'     => 'number',
			'required' => true,
			'min'      => 1900,
			'max'      => (int) gmdate( 'Y' ),
			'hint'     => sprintf(
				/* translators: %d: ano-limite para completar cinco anos de Minas */
				__( 'Ano em que passou a morar em Minas. Para requerer o cartão são precisos cinco anos, então até %d.', 'teste-mineires' ),
				(int) gmdate( 'Y' ) - 5
			),
		),
		'cidades_anteriores' => array(
			'label'    => __( 'Cidades mineiras onde já morou', 'teste-mineires' ),
			'type'     => 'text',
			'required' => false,
			'full'     => true,
			'hint'     => __( 'Separe por vírgula. Deixe em branco se esta for a primeira.', 'teste-mineires' ),
		),
		'motivo' => array(
			'label'    => __( 'Motivo pelo qual mora em Minas', 'teste-mineires' ),
			'type'     => 'textarea',
			'required' => true,
			'full'     => true,
			'hint'     => __( 'Pode ser trabalho, amor, família, o pão de queijo — vale a verdade.', 'teste-mineires' ),
		),
		'email' => array(
			'label'    => __( 'E-mail', 'teste-mineires' ),
			'type'     => 'email',
			'required' => true,
			'hint'     => __( 'Para onde vai o resultado e o link de emissão do cartão.', 'teste-mineires' ),
		),
		'foto' => array(
			'label'    => __( 'Foto do candidato', 'teste-mineires' ),
			'type'     => 'file',
			'required' => true,
			'full'     => true,
			'hint'     => __( 'Rosto visível, como em foto de documento. É a foto que sai impressa no UAI Card. JPG ou PNG, até 5 MB.', 'teste-mineires' ),
		),
	);

	return apply_filters( 'tm_fields', $fields );
}

/**
 * Grupos em que basta um campo preenchido.
 *
 * A chave é o que vai no 'group' do campo em tm_fields().
 */
function tm_field_groups() {
	return apply_filters( 'tm_field_groups', array(
		'filiacao' => array(
			'label'   => __( 'Fi di quem', 'teste-mineires' ),
			'message' => __( 'Diga de quem o candidato é filho: nome do pai, da mãe ou de quem criou — pelo menos um.', 'teste-mineires' ),
		),
	) );
}

/** Quais campos entram em cada grupo. */
function tm_group_fields( $grupo ) {
	$chaves = array();

	foreach ( tm_fields() as $key => $field ) {
		if ( isset( $field['group'] ) && $grupo === $field['group'] ) {
			$chaves[] = $key;
		}
	}

	return $chaves;
}

/**
 * Rótulos de campos que saíram do cadastro mas sobrevivem em registros antigos.
 *
 * Serve para a ficha no painel não esconder o que foi preenchido antes.
 */
function tm_legacy_labels() {
	return apply_filters( 'tm_legacy_labels', array(
		'filho_de' => __( 'Fi di quem (cadastro antigo)', 'teste-mineires' ),
		'origem'   => __( 'Cidade e estado de origem (cadastro antigo)', 'teste-mineires' ),
	) );
}

/* -------------------------------------------------------------------------
 * 3. Shortcode
 * ---------------------------------------------------------------------- */

function tm_shortcode() {
	$total     = tm_total_questions();
	$pass      = tm_pass_mark();
	$seconds   = tm_seconds_per_question();
	$available = count( tm_valid_question_ids() );
	$product   = tm_product_id();
	$approved  = tm_visitor_approved();

	ob_start();
	?>
	<div class="tm-quiz" id="tm-quiz">

		<?php if ( $available < $total ) : ?>

			<div class="tm-card tm-card--center">
				<h2><?php esc_html_e( 'Provas suspensas temporariamente', 'teste-mineires' ); ?></h2>
				<p><?php esc_html_e( 'A banca examinadora está preparando as questões. Volte daqui a pouco.', 'teste-mineires' ); ?></p>
			</div>

		<?php elseif ( $approved && ! isset( $_GET['refazer'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>

			<div class="tm-card tm-card--center">
				<div class="tm-badge tm-badge--ok"><?php esc_html_e( 'Deferido', 'teste-mineires' ); ?></div>
				<h2><?php esc_html_e( 'Seu cadastro já foi aprovado', 'teste-mineires' ); ?></h2>
				<p><?php esc_html_e( 'A emissão do UAI Card provisório está liberada neste aparelho.', 'teste-mineires' ); ?></p>
				<?php if ( $product ) : ?>
					<p><a class="tm-btn" href="<?php echo esc_url( get_permalink( $product ) ); ?>"><?php esc_html_e( 'Emitir meu UAI Card', 'teste-mineires' ); ?></a></p>
				<?php endif; ?>
			</div>

		<?php else : ?>

			<!-- Apresentação + cadastro -->
			<div class="tm-card tm-step" data-step="intro">

				<div class="tm-official">
					<span class="tm-official__seal" aria-hidden="true">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
							<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1Z"/>
							<path d="m9 12 2 2 4-4"/>
						</svg>
					</span>
					<span><?php echo wp_kses_post( tm_opt( 'tm_legal_line', __( 'Autorizado pela Secretaria de Imigração de Minas Gerais — MP-MG nº 139, de 2024', 'teste-mineires' ) ) ); ?></span>
				</div>

				<h2><?php echo esc_html( tm_opt( 'tm_title', __( 'Requerimento do UAI Card', 'teste-mineires' ) ) ); ?></h2>

				<div class="tm-prose">
					<?php echo wpautop( wp_kses_post( tm_preencher_texto( tm_intro_modelo() ) ) ); ?>
				</div>

				<div class="tm-rules">
					<span><strong><?php echo esc_html( $total ); ?></strong> <?php esc_html_e( 'questões sorteadas', 'teste-mineires' ); ?></span>
					<span><strong><?php echo esc_html( $seconds ); ?>s</strong> <?php esc_html_e( 'por questão', 'teste-mineires' ); ?></span>
					<span><strong><?php echo esc_html( $pass ); ?></strong> <?php esc_html_e( 'acertos para aprovação', 'teste-mineires' ); ?></span>
				</div>

				<h3 class="tm-subtitle"><?php esc_html_e( 'Cadastro do candidato', 'teste-mineires' ); ?></h3>

				<form class="tm-form" id="tm-start-form" novalidate enctype="multipart/form-data">
					<div class="tm-grid">
						<?php foreach ( tm_fields() as $key => $field ) : ?>
							<?php tm_render_field( $key, $field ); ?>
						<?php endforeach; ?>
					</div>

					<div class="tm-alert tm-alert--err" id="tm-start-error" role="alert"></div>

					<button type="submit" class="tm-btn tm-btn--block">
						<span class="tm-spinner" aria-hidden="true"></span>
						<span data-label><?php esc_html_e( 'Enviar cadastro e iniciar a prova', 'teste-mineires' ); ?></span>
					</button>

					<?php echo tm_aviso_privacidade(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
					<p class="tm-disclaimer"><?php echo wp_kses_post( tm_preencher_texto( tm_disclaimer_modelo() ) ); ?></p>
				</form>
			</div>

			<!-- Prova -->
			<div class="tm-card tm-step" data-step="quiz" hidden>
				<div class="tm-progress">
					<span class="tm-progress__count" id="tm-count"></span>
					<span class="tm-progress__timer" id="tm-timer">--</span>
				</div>
				<div class="tm-bar"><div class="tm-bar__fill" id="tm-bar"></div></div>

				<h2 class="tm-question" id="tm-question"></h2>

				<div class="tm-options" id="tm-options"></div>

				<p class="tm-score" id="tm-score"></p>
			</div>

			<!-- Resultado -->
			<div class="tm-card tm-card--center tm-step" data-step="result" hidden>
				<div class="tm-badge" id="tm-result-badge"></div>
				<h2 id="tm-result-title"></h2>
				<p id="tm-result-text"></p>
				<div id="tm-result-actions"></div>
			</div>

		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'teste_compra', 'tm_shortcode' );

/* Textos da apresentação.
 *
 * Os números e o preço entram por marcadores, para o texto nunca contradizer a
 * prova nem a loja: {perguntas} {segundos} {acertos} {preco} {anos}.
 */

/** Texto de apresentação padrão (com marcadores). */
function tm_default_intro() {
	return __(
		'Mora em Minas há mais de 5 anos? Então cê pode requerer o UAI Card, a carteira de quem é mineiro de verdade.

Mas primeiro tem a prova. As questões são sorteadas na hora e não dá para voltar, pular nem consultar: quem sabe, sabe.

Quem passa pode emitir o cartão provisório, válido por {anos} anos. A emissão custa {preco}, mais o frete.',
		'teste-mineires'
	);
}

/** Aviso obrigatório no rodapé do formulário (com marcadores). */
function tm_default_disclaimer() {
	return __( 'O UAI Card é um documento afetivo, sem valor legal ou oficial. A emissão custa {preco}, mais o frete.', 'teste-mineires' );
}

/**
 * O texto de apresentação em uso, ainda com os marcadores.
 *
 * Até a 1.24 o texto padrão era gravado nas configurações com os números e o
 * preço por extenso, e ficava velho. Quem nunca mexeu nele passa a usar o novo;
 * quem escreveu o próprio texto continua com ele.
 */
function tm_intro_modelo() {
	$texto = (string) tm_opt( 'tm_intro', '' );
	$limpo = preg_replace( '/\s+/u', ' ', trim( $texto ) );
	$velho = '/^O UAI Card é concedido a todos aqueles que moram em Minas Gerais há mais de 5 anos, .{0,1200}'
		. 'com \d+ questões sobre Minas Gerais.{0,900}Antes das questões, o candidato deve preencher o cadastro abaixo\.$/u';

	return ( '' === $limpo || preg_match( $velho, $limpo ) ) ? tm_default_intro() : $texto;
}

/** O aviso do rodapé em uso, com o preço antigo escrito à mão trocado pelo marcador. */
function tm_disclaimer_modelo() {
	return (string) preg_replace(
		'/A taxa de R\$\s*[\d.,]*\d cobre a impressão e a entrega do cartão\./u',
		'A emissão custa {preco}, mais o frete.',
		(string) tm_opt( 'tm_disclaimer', tm_default_disclaimer() )
	);
}

/** Preço do UAI Card na loja, em texto ("R$10,83"), ou vazio se não houver produto. */
function tm_preco_cartao_texto() {
	$produto = ( tm_has_woo() && tm_product_id() ) ? wc_get_product( tm_product_id() ) : null;

	if ( ! $produto || '' === (string) $produto->get_price() ) {
		return '';
	}

	return html_entity_decode( wp_strip_all_tags( wc_price( wc_get_price_to_display( $produto ) ) ), ENT_QUOTES, 'UTF-8' );
}

/** Troca os marcadores pelos valores das configurações e da loja. */
function tm_preencher_texto( $texto ) {
	$preco = tm_preco_cartao_texto();

	if ( '' === $preco ) {
		// Sem produto na loja não há preço a anunciar: a frase inteira sai.
		$texto = preg_replace( '/[^.!?\n]*\{preco\}[^.!?\n]*[.!?]?/u', '', $texto );
	}

	return strtr( $texto, array(
		'{perguntas}' => (string) tm_total_questions(),
		'{segundos}'  => (string) tm_seconds_per_question(),
		'{acertos}'   => (string) tm_pass_mark(),
		'{preco}'     => $preco,
		'{anos}'      => (string) max( 1, (int) tm_opt( 'tm_card_years', 2 ) ),
	) );
}

/** Aviso de privacidade do cadastro: a página pede foto e nome dos pais. */
function tm_aviso_privacidade() {
	$texto = apply_filters( 'tm_aviso_privacidade', __( 'Usamos seus dados e sua foto só para a prova, a emissão e a entrega do cartão.', 'teste-mineires' ) );
	$url   = get_privacy_policy_url();

	if ( ! $texto ) {
		return '';
	}

	return '<p class="tm-disclaimer tm-privacidade">' . esc_html( $texto )
		. ( $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Política de privacidade', 'teste-mineires' ) . '</a>' : '' )
		. '</p>';
}

/** Desenha um campo do cadastro. */
function tm_render_field( $key, $field ) {
	$type     = isset( $field['type'] ) ? $field['type'] : 'text';
	$required = ! empty( $field['required'] );
	$full     = ! empty( $field['full'] ) || in_array( $type, array( 'textarea', 'file' ), true );
	$id       = 'tm-f-' . sanitize_key( $key );
	$name     = 'f_' . sanitize_key( $key );
	$grupo    = isset( $field['group'] ) ? sanitize_key( $field['group'] ) : '';
	$marca    = $grupo ? 'data-group="' . esc_attr( $grupo ) . '"' : '';

	// Um aviso de grupo: só o texto, sem campo nenhum embaixo.
	if ( 'note' === $type ) {
		printf(
			'<div class="tm-field tm-field--full tm-field--nota"><p class="tm-nota__titulo">%s</p>%s</div>',
			esc_html( $field['label'] ),
			empty( $field['hint'] ) ? '' : '<p class="tm-nota__texto">' . esc_html( $field['hint'] ) . '</p>'
		);
		return;
	}

	echo '<div class="tm-field' . ( $full ? ' tm-field--full' : '' ) . ( $grupo ? ' tm-field--grupo' : '' ) . '">';

	printf(
		'<label for="%s">%s%s</label>',
		esc_attr( $id ),
		esc_html( $field['label'] ),
		$required ? ' <span class="tm-req">*</span>' : ''
	);

	switch ( $type ) {
		case 'select':
			printf(
				'<select id="%s" name="%s" %s %s>',
				esc_attr( $id ),
				esc_attr( $name ),
				$required ? 'data-required="1"' : '',
				$marca // phpcs:ignore WordPress.Security.EscapingOutput
			);

			printf(
				'<option value="">%s</option>',
				esc_html( isset( $field['placeholder'] ) ? $field['placeholder'] : __( 'Escolha', 'teste-mineires' ) )
			);

			foreach ( (array) $field['options'] as $valor => $rotulo ) {
				printf(
					'<option value="%s">%s</option>',
					esc_attr( $valor ),
					esc_html( is_string( $valor ) && $valor !== $rotulo ? $valor . ' — ' . $rotulo : $rotulo )
				);
			}

			echo '</select>';
			break;

		case 'textarea':
			printf(
				'<textarea id="%s" name="%s" rows="3" %s></textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				$required ? 'data-required="1"' : ''
			);
			break;

		case 'file':
			printf(
				'<input type="file" id="%s" name="%s" accept="image/jpeg,image/png,image/webp" %s />',
				esc_attr( $id ),
				esc_attr( $name ),
				$required ? 'data-required="1"' : ''
			);
			break;

		case 'number':
			printf(
				'<input type="number" inputmode="numeric" id="%s" name="%s" %s %s %s />',
				esc_attr( $id ),
				esc_attr( $name ),
				isset( $field['min'] ) ? 'min="' . esc_attr( $field['min'] ) . '"' : '',
				isset( $field['max'] ) ? 'max="' . esc_attr( $field['max'] ) . '"' : '',
				$required ? 'data-required="1"' : ''
			);
			break;

		default:
			printf(
				'<input type="%s" id="%s" name="%s" %s %s %s />',
				esc_attr( $type ),
				esc_attr( $id ),
				esc_attr( $name ),
				$required ? 'data-required="1"' : '',
				'email' === $type ? 'autocomplete="email"' : '',
				$marca // phpcs:ignore WordPress.Security.EscapingOutput
			);
	}

	if ( ! empty( $field['hint'] ) ) {
		printf( '<span class="tm-hint">%s</span>', esc_html( $field['hint'] ) );
	}

	echo '</div>';
}

/* -------------------------------------------------------------------------
 * 4. Sessão da prova
 * ---------------------------------------------------------------------- */

function tm_session_key( $token ) {
	return 'tm_s_' . $token;
}

function tm_get_session( $token ) {
	$token = preg_replace( '/[^a-f0-9]/', '', (string) $token );

	if ( ! $token ) {
		return null;
	}

	$data = get_transient( tm_session_key( $token ) );

	return is_array( $data ) ? $data : null;
}

function tm_save_session( $token, $data ) {
	set_transient( tm_session_key( $token ), $data, HOUR_IN_SECONDS );
}

/**
 * Monta o pacote de uma questão para enviar ao navegador
 * (sem o gabarito, com as alternativas embaralhadas).
 */
function tm_question_payload( $session ) {
	$index   = (int) $session['index'];
	$post_id = (int) $session['questions'][ $index ];
	$options = get_post_meta( $post_id, '_tm_options', true );

	if ( ! is_array( $options ) ) {
		$options = array();
	}

	$order = isset( $session['orders'][ $index ] ) ? $session['orders'][ $index ] : array( 0, 1, 2, 3 );

	$shuffled = array();

	foreach ( $order as $original ) {
		$shuffled[] = tm_texto_limpo( isset( $options[ $original ] ) ? $options[ $original ] : '' );
	}

	return array(
		'index'    => $index + 1,
		'total'    => count( $session['questions'] ),
		'question' => tm_question_text( $post_id ),
		'options'  => $shuffled,
		'seconds'  => tm_seconds_per_question(),
	);
}

/**
 * Texto da pergunta como foi escrito, sem código de aspa no meio.
 *
 * O enunciado vai para a tela como texto puro (o JavaScript usa textContent),
 * então o que chega aqui precisa ser o texto de verdade. O título passado
 * pelos filtros do WordPress vira &#8220;assim&#8221; e aparece escrito na
 * tela; por isso lemos o título cru e desfazemos as entidades.
 *
 * @param int $post_id Pergunta.
 * @return string
 */
function tm_question_text( $post_id ) {
	$post = get_post( $post_id );

	return $post ? tm_texto_limpo( $post->post_title ) : '';
}

/** Desfaz entidades HTML e aparas, para o texto sair limpo na tela. */
function tm_texto_limpo( $texto ) {
	$texto = (string) $texto;

	if ( false !== strpos( $texto, '&' ) ) {
		$texto = html_entity_decode( $texto, ENT_QUOTES, 'UTF-8' );

		// O editor às vezes grava &amp;#8220; — aí sobra uma entidade.
		if ( preg_match( '/&(#[0-9]+|#x[0-9a-f]+|[a-z]{2,8});/i', $texto ) ) {
			$texto = html_entity_decode( $texto, ENT_QUOTES, 'UTF-8' );
		}
	}

	return trim( $texto );
}

/* -------------------------------------------------------------------------
 * 5. Início: cadastro + sorteio
 * ---------------------------------------------------------------------- */

function tm_ajax_start() {
	check_ajax_referer( 'tm_quiz', 'nonce' );

	global $wpdb;

	// --- cadastro ---------------------------------------------------
	$data    = array();
	$missing = array();

	$grupos = array();

	foreach ( tm_fields() as $key => $field ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		if ( 'file' === $type || 'note' === $type ) {
			continue;
		}

		$name  = 'f_' . $key;
		$value = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$value = ( 'textarea' === $type ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );

		if ( 'email' === $type ) {
			$value = tm_normalize_email( $value );
		}

		// Numa lista fechada, só vale o que está na lista.
		if ( 'select' === $type && '' !== $value && ! isset( $field['options'][ $value ] ) ) {
			$value = '';
		}

		if ( ! empty( $field['required'] ) && '' === $value ) {
			$missing[] = $field['label'];
		}

		if ( isset( $field['group'] ) && '' !== $value ) {
			$grupos[ $field['group'] ] = true;
		}

		$data[ $key ] = $value;
	}

	if ( $missing ) {
		wp_send_json_error( array(
			'message' => sprintf(
				/* translators: %s: lista de campos */
				__( 'Complete o cadastro: %s.', 'teste-mineires' ),
				implode( ', ', $missing )
			),
		) );
	}

	// Grupos em que basta um campo preenchido — a filiação, por exemplo.
	foreach ( tm_field_groups() as $grupo => $regra ) {
		if ( empty( $grupos[ $grupo ] ) && tm_group_fields( $grupo ) ) {
			wp_send_json_error( array( 'message' => $regra['message'] ) );
		}
	}

	// A regra dos cinco anos de Minas.
	if ( isset( $data['desde'] ) && '' !== $data['desde'] ) {
		$ano   = (int) $data['desde'];
		$atual = (int) gmdate( 'Y' );

		if ( $ano < 1900 || $ano > $atual ) {
			wp_send_json_error( array(
				'message' => __( 'Confira o ano em que passou a morar em Minas.', 'teste-mineires' ),
			) );
		}

		if ( ( $atual - $ano ) < 5 ) {
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %d: ano-limite */
					__( 'O UAI Card é concedido a quem mora em Minas há mais de cinco anos — o ano informado precisa ser %d ou anterior.', 'teste-mineires' ),
					$atual - 5
				),
			) );
		}

		$data['desde'] = (string) $ano;
	}

	$email = isset( $data['email'] ) ? $data['email'] : '';

	if ( ! $email || ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Informe um e-mail válido.', 'teste-mineires' ) ) );
	}

	// Trava para quem foi reprovado há pouco.
	$remaining = tm_lock_remaining( $email );

	if ( $remaining > 0 ) {
		wp_send_json_error( array(
			'message' => sprintf(
				/* translators: %s: tempo restante */
				__( 'Este candidato prestou a prova há pouco. Nova tentativa liberada em %s.', 'teste-mineires' ),
				tm_human_time( $remaining )
			),
		) );
	}

	// Limite simples por conexão.
	$ip_key   = 'tm_ip_' . md5( tm_ip() );
	$ip_count = (int) get_transient( $ip_key );

	if ( $ip_count > 12 ) {
		wp_send_json_error( array( 'message' => __( 'Muitas tentativas a partir desta conexão. Aguarde um pouco.', 'teste-mineires' ) ) );
	}

	set_transient( $ip_key, $ip_count + 1, HOUR_IN_SECONDS );

	// --- foto -------------------------------------------------------
	$photo_id = 0;
	$fields   = tm_fields();
	$needs    = ! empty( $fields['foto']['required'] );

	if ( ! empty( $_FILES['f_foto']['name'] ) ) {
		$photo_id = tm_handle_photo( 'f_foto' );

		if ( is_wp_error( $photo_id ) ) {
			wp_send_json_error( array( 'message' => $photo_id->get_error_message() ) );
		}
	} elseif ( $needs ) {
		wp_send_json_error( array( 'message' => __( 'Anexe a foto do candidato — é ela que sai impressa no cartão.', 'teste-mineires' ) ) );
	}

	// --- sorteio ----------------------------------------------------
	$pool  = tm_valid_question_ids();
	$total = tm_total_questions();

	if ( count( $pool ) < $total ) {
		wp_send_json_error( array( 'message' => __( 'As provas estão suspensas no momento.', 'teste-mineires' ) ) );
	}

	shuffle( $pool );
	$questions = array_slice( $pool, 0, $total );

	$orders = array();

	foreach ( $questions as $i => $question_id ) {
		$order = array( 0, 1, 2, 3 );
		shuffle( $order );
		$orders[ $i ] = $order;
	}

	$token = hash( 'sha256', wp_generate_password( 32, false, false ) . microtime() );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->insert( tm_table(), array(
		'email'      => $email,
		'name'       => isset( $data['nome'] ) ? $data['nome'] : '',
		'photo_id'   => (int) $photo_id,
		'data'       => wp_json_encode( $data ),
		'ip'         => tm_ip(),
		'source'     => tm_funil_origem_texto(),
		'token'      => $token,
		'score'      => 0,
		'total'      => $total,
		'passed'     => 0,
		'started_at' => gmdate( 'Y-m-d H:i:s' ),
	) );

	$session = array(
		'attempt'   => (int) $wpdb->insert_id,
		'email'     => $email,
		'questions' => $questions,
		'orders'    => $orders,
		'index'     => 0,
		'score'     => 0,
		'deadline'  => time() + tm_seconds_per_question() + 5,
	);

	tm_save_session( $token, $session );

	wp_send_json_success( array(
		'token'    => $token,
		'question' => tm_question_payload( $session ),
	) );
}
add_action( 'wp_ajax_tm_start', 'tm_ajax_start' );
add_action( 'wp_ajax_nopriv_tm_start', 'tm_ajax_start' );

/**
 * Recebe a foto do candidato e devolve o ID do anexo.
 *
 * @return int|WP_Error
 */
function tm_handle_photo( $field ) {
	if ( ! function_exists( 'media_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$file = isset( $_FILES[ $field ] ) ? $_FILES[ $field ] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

	if ( ! $file || ! empty( $file['error'] ) ) {
		return new WP_Error( 'tm_upload', __( 'Não conseguimos receber a foto. Tente outra imagem.', 'teste-mineires' ) );
	}

	if ( (int) $file['size'] > 5 * MB_IN_BYTES ) {
		return new WP_Error( 'tm_upload', __( 'A foto precisa ter no máximo 5 MB.', 'teste-mineires' ) );
	}

	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
	$types = array( 'image/jpeg', 'image/png', 'image/webp' );

	if ( empty( $check['type'] ) || ! in_array( $check['type'], $types, true ) ) {
		return new WP_Error( 'tm_upload', __( 'Envie a foto em JPG, PNG ou WEBP.', 'teste-mineires' ) );
	}

	add_filter( 'upload_dir', 'tm_upload_dir' );
	add_filter( 'wp_handle_upload_prefilter', 'tm_photo_random_name' );
	$attachment_id = media_handle_upload( $field, 0 );
	remove_filter( 'wp_handle_upload_prefilter', 'tm_photo_random_name' );
	remove_filter( 'upload_dir', 'tm_upload_dir' );

	if ( is_wp_error( $attachment_id ) ) {
		return new WP_Error( 'tm_upload', __( 'Não conseguimos salvar a foto. Tente outra imagem.', 'teste-mineires' ) );
	}

	update_post_meta( $attachment_id, '_tm_candidate_photo', 1 );

	return (int) $attachment_id;
}

/**
 * A foto é de uma pessoa: o arquivo ganha um nome impossível de adivinhar,
 * em vez de "foto-joao.jpg", que qualquer um acharia pela URL.
 *
 * @param array $file Entrada de $_FILES.
 * @return array
 */
function tm_photo_random_name( $file ) {
	$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );

	if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) {
		$ext = 'jpg';
	}

	$file['name'] = 'uai-' . bin2hex( random_bytes( 12 ) ) . '.' . $ext;

	return $file;
}

/** Guarda as fotos numa pasta separada. */
function tm_upload_dir( $dirs ) {
	$dirs['subdir'] = '/uai-card';
	$dirs['path']   = $dirs['basedir'] . '/uai-card';
	$dirs['url']    = $dirs['baseurl'] . '/uai-card';

	return $dirs;
}

/* -------------------------------------------------------------------------
 * 6. Resposta
 * ---------------------------------------------------------------------- */

function tm_ajax_answer() {
	check_ajax_referer( 'tm_quiz', 'nonce' );

	$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	$session = tm_get_session( $token );

	if ( ! $session ) {
		wp_send_json_error( array( 'message' => __( 'Sua sessão expirou. Recarregue a página e comece de novo.', 'teste-mineires' ) ) );
	}

	$index  = (int) $session['index'];
	$choice = isset( $_POST['choice'] ) ? (int) $_POST['choice'] : -1;

	$sent_index = isset( $_POST['index'] ) ? (int) $_POST['index'] : -1;

	if ( $sent_index !== $index + 1 ) {
		wp_send_json_error( array( 'message' => __( 'Questão fora de ordem. Recarregue a página.', 'teste-mineires' ) ) );
	}

	$in_time = time() <= (int) $session['deadline'];
	$correct = false;

	if ( $in_time && $choice >= 0 && $choice <= 3 ) {
		$post_id      = (int) $session['questions'][ $index ];
		$right_option = (int) get_post_meta( $post_id, '_tm_correct', true );
		$order        = $session['orders'][ $index ];

		$chosen_original = isset( $order[ $choice ] ) ? (int) $order[ $choice ] : -1;
		$correct         = ( $chosen_original === $right_option );
	}

	// 1 acertou, 0 errou, 2 não respondeu a tempo.
	tm_log_answer(
		(int) $session['attempt'],
		(int) $session['questions'][ $index ],
		$index,
		( $in_time && $choice >= 0 && $choice <= 3 ) ? ( $correct ? 1 : 0 ) : 2
	);

	if ( $correct ) {
		$session['score'] = (int) $session['score'] + 1;
	}

	$session['index'] = $index + 1;

	$finished = $session['index'] >= count( $session['questions'] );

	if ( $finished ) {
		delete_transient( tm_session_key( $token ) );
		wp_send_json_success( tm_finish_attempt( $session, $correct ) );
	}

	$session['deadline'] = time() + tm_seconds_per_question() + 5;

	tm_save_session( $token, $session );

	wp_send_json_success( array(
		'correct'  => $correct,
		'score'    => (int) $session['score'],
		'finished' => false,
		'question' => tm_question_payload( $session ),
	) );
}
add_action( 'wp_ajax_tm_answer', 'tm_ajax_answer' );
add_action( 'wp_ajax_nopriv_tm_answer', 'tm_ajax_answer' );

/* -------------------------------------------------------------------------
 * 7. Encerramento
 * ---------------------------------------------------------------------- */

function tm_finish_attempt( $session, $last_correct ) {
	global $wpdb;

	$score  = (int) $session['score'];
	$total  = count( $session['questions'] );
	$passed = $score >= tm_pass_mark();

	$expires = $passed ? gmdate( 'Y-m-d H:i:s', time() + ( tm_valid_days() * DAY_IN_SECONDS ) ) : null;

	// O número é da pessoa, não da tentativa: quem já tem cartão refaz a
	// prova e continua com o mesmo número.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$email_da_vez = (string) $wpdb->get_var( $wpdb->prepare(
		'SELECT email FROM ' . tm_table() . ' WHERE id = %d',
		(int) $session['attempt']
	) );

	$numero = $passed ? tm_card_number_for( $email_da_vez ) : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->update(
		tm_table(),
		array(
			'card_number' => $numero,
			'score'       => $score,
			'total'       => $total,
			'passed'      => $passed ? 1 : 0,
			'finished_at' => gmdate( 'Y-m-d H:i:s' ),
			'expires_at'  => $expires,
		),
		array( 'id' => (int) $session['attempt'] )
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$attempt = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tm_table() . ' WHERE id = %d', (int) $session['attempt'] ) );

	$response = array(
		'correct'  => (bool) $last_correct,
		'finished' => true,
		'passed'   => $passed,
		'score'    => $score,
		'total'    => $total,
		'needed'   => tm_pass_mark(),
	);

	if ( $passed && $attempt ) {
		tm_set_cookie( $attempt );
		tm_send_pass_email( $attempt );

		$product_id           = tm_product_id();
		$response['buyUrl']   = $product_id ? get_permalink( $product_id ) : home_url( '/' );
		$response['validity'] = tm_valid_days();
		$response['number']   = $attempt->card_number;
		$response['combo']    = tm_funil_oferta_aprovado(); // null quando a oferta dos dois não está valendo
	} else {
		$response['retryIn'] = tm_human_time( tm_retry_hours() * HOUR_IN_SECONDS );
		$response['bookUrl'] = tm_funil_livro_url();
	}

	/**
	 * Depois de uma prova concluída (útil para integrar com outros sistemas).
	 */
	do_action( 'tm_attempt_finished', $attempt, $passed, $score );

	return $response;
}

/** Manda o link de emissão para quem passou. */
function tm_send_pass_email( $attempt ) {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$link = tm_unlock_link( $attempt );
	$nome = $attempt->name ? $attempt->name : __( 'candidato', 'teste-mineires' );

	$subject = sprintf(
		/* translators: %s: nome do site */
		__( '[%s] Cadastro deferido — seu UAI Card está liberado', 'teste-mineires' ),
		$site
	);

	$body = '<div style="background:#eef4f6;padding:24px"><div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #d3e0e5;border-radius:8px;padding:24px;font:400 15px/1.6 Arial,sans-serif;color:#14232a">'
		. '<p style="margin:0 0 6px;font:600 11px/1 Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#c4272c">' . esc_html__( 'Secretaria de Imigração de Minas Gerais', 'teste-mineires' ) . '</p>'
		. '<h2 style="margin:0 0 12px;font:600 20px/1.3 Georgia,serif;color:#1d6479">' . esc_html__( 'Cadastro deferido', 'teste-mineires' ) . '</h2>'
		. '<p>' . esc_html( sprintf(
			/* translators: 1: nome, 2: acertos, 3: total */
			__( '%1$s, você acertou %2$d de %3$d na prova teórica e está apto a emitir o UAI Card provisório, com validade de 2 anos.', 'teste-mineires' ),
			$nome,
			(int) $attempt->score,
			(int) $attempt->total
		) ) . '</p>'
		. '<p style="margin:18px 0;padding:14px 16px;background:#f4f4f5;border:1px solid #d8d8dc;border-radius:8px">'
		. '<span style="font:700 10px/1 Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#c4272c">' . esc_html__( 'Número de usuário (NU)', 'teste-mineires' ) . '</span><br/>'
		. '<strong style="font:700 22px/1.4 monospace;color:#8e1c20">' . esc_html( $attempt->card_number ) . '</strong></p>'
		. '<p>' . esc_html( sprintf(
			/* translators: %d: dias */
			__( 'A emissão já está liberada no aparelho em que você fez a prova. Para concluir de outro celular ou computador, use o botão abaixo — ele vale por %d dias.', 'teste-mineires' ),
			tm_valid_days()
		) ) . '</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#2b7f9b;color:#fff;text-decoration:none;padding:14px 22px;border-radius:999px;font-weight:600">'
		. esc_html__( 'Emitir meu UAI Card', 'teste-mineires' ) . '</a></p>'
		. '<p style="font-size:12px;color:#74848b">' . esc_html__( 'Não compartilhe este link: ele libera a emissão de um cartão. O UAI Card é um documento afetivo, sem valor legal.', 'teste-mineires' ) . '</p>'
		. '</div></div>';

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );

	wp_mail( $attempt->email, $subject, $body, $headers );
}
