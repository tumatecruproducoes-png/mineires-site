<?php
/**
 * Formulários do tema: quero vender, comprar em lote,
 * corrigir expressão e enviar expressão.
 *
 * - Envio por AJAX (com fallback sem JavaScript)
 * - E-mail para o autor + cópia guardada no painel
 * - Nonce, honeypot e trava de tempo contra spam
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Definição dos formulários
 * ---------------------------------------------------------------------- */

/**
 * Todos os formulários do tema.
 */
function lu_forms() {
	$forms = array(

		'vender' => array(
			'title'   => __( 'Quero vender o livro', 'livro-unico' ),
			'eyebrow' => __( 'Revenda e parcerias', 'livro-unico' ),
			'intro'   => __( 'Livrarias, sebos, escolas, feiras e revendedores autônomos: preencha os dados abaixo e o autor entra em contato com as condições de revenda.', 'livro-unico' ),
			'subject' => __( 'Nova solicitação de revenda', 'livro-unico' ),
			'success' => __( 'Recebemos sua solicitação! O autor responde em até 2 dias úteis com as condições de revenda.', 'livro-unico' ),
			'submit'  => __( 'Enviar solicitação', 'livro-unico' ),
			'icon'    => 'store',
			'aside'   => array(
				__( 'Condições especiais a partir de 5 exemplares', 'livro-unico' ),
				__( 'Material de divulgação em alta resolução', 'livro-unico' ),
				__( 'Nota fiscal e envio para todo o Brasil', 'livro-unico' ),
				__( 'Possibilidade de consignação', 'livro-unico' ),
			),
			'fields'  => array(
				'nome'      => array( 'label' => __( 'Seu nome', 'livro-unico' ), 'type' => 'text', 'required' => true ),
				'email'     => array( 'label' => __( 'E-mail', 'livro-unico' ), 'type' => 'email', 'required' => true ),
				'telefone'  => array( 'label' => __( 'Telefone / celular', 'livro-unico' ), 'type' => 'tel', 'required' => false ),
				'empresa'   => array( 'label' => __( 'Loja, sebo ou instituição', 'livro-unico' ), 'type' => 'text', 'required' => false ),
				'perfil'    => array(
					'label'    => __( 'Como você pretende vender?', 'livro-unico' ),
					'type'     => 'select',
					'required' => true,
					'options'  => array(
						'livraria'    => __( 'Livraria', 'livro-unico' ),
						'sebo'        => __( 'Sebo / usados', 'livro-unico' ),
						'escola'      => __( 'Escola ou universidade', 'livro-unico' ),
						'evento'      => __( 'Eventos e feiras', 'livro-unico' ),
						'online'      => __( 'Loja online / marketplace', 'livro-unico' ),
						'autonomo'    => __( 'Revenda autônoma', 'livro-unico' ),
						'outro'       => __( 'Outro', 'livro-unico' ),
					),
				),
				'cidade'    => array( 'label' => __( 'Cidade / estado', 'livro-unico' ), 'type' => 'text', 'required' => false ),
				'quantidade'=> array( 'label' => __( 'Quantidade estimada por pedido', 'livro-unico' ), 'type' => 'number', 'required' => false, 'hint' => __( 'Uma estimativa já ajuda.', 'livro-unico' ) ),
				'mensagem'  => array( 'label' => __( 'Conte um pouco sobre sua operação', 'livro-unico' ), 'type' => 'textarea', 'required' => false, 'full' => true ),
			),
		),

		'lote' => array(
			'title'   => __( 'Quero comprar em lote', 'livro-unico' ),
			'eyebrow' => __( 'Compra em quantidade', 'livro-unico' ),
			'intro'   => __( 'Para empresas, escolas, bibliotecas, eventos e presentes corporativos. Informe a quantidade e o prazo e receba um orçamento com desconto progressivo.', 'livro-unico' ),
			'subject' => __( 'Novo pedido de compra em lote', 'livro-unico' ),
			'success' => __( 'Pedido recebido! Você recebe o orçamento por e-mail em até 2 dias úteis.', 'livro-unico' ),
			'submit'  => __( 'Pedir orçamento', 'livro-unico' ),
			'icon'    => 'boxes',
			'aside'   => array(
				__( 'Desconto progressivo por quantidade', 'livro-unico' ),
				__( 'Emissão de nota fiscal e empenho', 'livro-unico' ),
				__( 'Personalização com dedicatória do autor', 'livro-unico' ),
				__( 'Entrega em endereço único ou distribuída', 'livro-unico' ),
			),
			'fields'  => array(
				'nome'       => array( 'label' => __( 'Seu nome', 'livro-unico' ), 'type' => 'text', 'required' => true ),
				'email'      => array( 'label' => __( 'E-mail', 'livro-unico' ), 'type' => 'email', 'required' => true ),
				'telefone'   => array( 'label' => __( 'Telefone / celular', 'livro-unico' ), 'type' => 'tel', 'required' => false ),
				'empresa'    => array( 'label' => __( 'Empresa ou instituição', 'livro-unico' ), 'type' => 'text', 'required' => false ),
				'quantidade' => array( 'label' => __( 'Quantidade de exemplares', 'livro-unico' ), 'type' => 'number', 'required' => true ),
				'prazo'      => array(
					'label'    => __( 'Para quando você precisa?', 'livro-unico' ),
					'type'     => 'select',
					'required' => false,
					'options'  => array(
						'urgente'  => __( 'Até 15 dias', 'livro-unico' ),
						'30dias'   => __( 'Até 30 dias', 'livro-unico' ),
						'60dias'   => __( 'Até 60 dias', 'livro-unico' ),
						'flexivel' => __( 'Sem pressa / a combinar', 'livro-unico' ),
					),
				),
				'cidade'     => array( 'label' => __( 'Cidade de entrega', 'livro-unico' ), 'type' => 'text', 'required' => false ),
				'nota'       => array(
					'label'    => __( 'Precisa de nota fiscal com CNPJ?', 'livro-unico' ),
					'type'     => 'select',
					'required' => false,
					'options'  => array(
						'sim' => __( 'Sim', 'livro-unico' ),
						'nao' => __( 'Não', 'livro-unico' ),
					),
				),
				'mensagem'   => array( 'label' => __( 'Detalhes do pedido', 'livro-unico' ), 'type' => 'textarea', 'required' => false, 'full' => true, 'hint' => __( 'Ex.: dedicatória, embalagem, data do evento.', 'livro-unico' ) ),
			),
		),

		'corrigir' => array(
			'title'   => __( 'Corrigir uma expressão', 'livro-unico' ),
			'eyebrow' => __( 'Ajude a melhorar o livro', 'livro-unico' ),
			'intro'   => __( 'Encontrou uma expressão com significado, grafia ou origem equivocada? Conte para o autor: as correções entram nas próximas edições, com crédito a quem enviou.', 'livro-unico' ),
			'subject' => __( 'Correção de expressão enviada pelo site', 'livro-unico' ),
			'success' => __( 'Obrigado! Sua correção foi registrada e será analisada pelo autor.', 'livro-unico' ),
			'submit'  => __( 'Enviar correção', 'livro-unico' ),
			'icon'    => 'pencil',
			'aside'   => array(
				__( 'Toda correção aceita entra na próxima edição', 'livro-unico' ),
				__( 'Quem envia pode ser creditado nos agradecimentos', 'livro-unico' ),
				__( 'Fontes e referências são muito bem-vindas', 'livro-unico' ),
			),
			'fields'  => array(
				'nome'      => array( 'label' => __( 'Seu nome', 'livro-unico' ), 'type' => 'text', 'required' => true ),
				'email'     => array( 'label' => __( 'E-mail', 'livro-unico' ), 'type' => 'email', 'required' => true ),
				'expressao' => array( 'label' => __( 'Expressão como está no livro', 'livro-unico' ), 'type' => 'text', 'required' => true, 'full' => true ),
				'pagina'    => array( 'label' => __( 'Página ou capítulo', 'livro-unico' ), 'type' => 'text', 'required' => false ),
				'edicao'    => array( 'label' => __( 'Edição do exemplar', 'livro-unico' ), 'type' => 'text', 'required' => false, 'hint' => __( 'Se souber.', 'livro-unico' ) ),
				'correcao'  => array( 'label' => __( 'Qual é a correção?', 'livro-unico' ), 'type' => 'textarea', 'required' => true, 'full' => true ),
				'fonte'     => array( 'label' => __( 'Fonte ou referência', 'livro-unico' ), 'type' => 'textarea', 'required' => false, 'full' => true, 'hint' => __( 'Dicionário, obra, região onde a expressão é usada…', 'livro-unico' ) ),
				'credito'   => array( 'label' => __( 'Quero ser creditado se a correção for aceita', 'livro-unico' ), 'type' => 'checkbox', 'required' => false, 'full' => true ),
			),
		),

		'enviar' => array(
			'title'   => __( 'Enviar uma expressão', 'livro-unico' ),
			'eyebrow' => __( 'Colabore com o acervo', 'livro-unico' ),
			'intro'   => __( 'Conhece uma expressão que merece estar no livro? Envie para o autor com significado, região e um exemplo de uso. As melhores entram nas próximas edições.', 'livro-unico' ),
			'subject' => __( 'Nova expressão enviada pelo site', 'livro-unico' ),
			'success' => __( 'Recebemos sua expressão! Obrigado por contribuir com o livro.', 'livro-unico' ),
			'submit'  => __( 'Enviar expressão', 'livro-unico' ),
			'icon'    => 'send',
			'aside'   => array(
				__( 'Expressões regionais e de família são as favoritas', 'livro-unico' ),
				__( 'Envie quantas quiser, uma por vez', 'livro-unico' ),
				__( 'Colaboradores são citados nos agradecimentos', 'livro-unico' ),
			),
			'fields'  => array(
				'nome'        => array( 'label' => __( 'Seu nome', 'livro-unico' ), 'type' => 'text', 'required' => true ),
				'email'       => array( 'label' => __( 'E-mail', 'livro-unico' ), 'type' => 'email', 'required' => true ),
				'expressao'   => array( 'label' => __( 'A expressão', 'livro-unico' ), 'type' => 'text', 'required' => true, 'full' => true ),
				'significado' => array( 'label' => __( 'O que ela significa?', 'livro-unico' ), 'type' => 'textarea', 'required' => true, 'full' => true ),
				'regiao'      => array( 'label' => __( 'Região / estado onde se usa', 'livro-unico' ), 'type' => 'text', 'required' => false ),
				'origem'      => array( 'label' => __( 'Onde você ouviu?', 'livro-unico' ), 'type' => 'text', 'required' => false, 'hint' => __( 'Família, trabalho, rua, um livro…', 'livro-unico' ) ),
				'exemplo'     => array( 'label' => __( 'Exemplo de uso em uma frase', 'livro-unico' ), 'type' => 'textarea', 'required' => false, 'full' => true ),
				'credito'     => array( 'label' => __( 'Quero ser creditado se a expressão for publicada', 'livro-unico' ), 'type' => 'checkbox', 'required' => false, 'full' => true ),
			),
		),
	);

	/**
	 * Permite adicionar ou alterar formulários a partir de um plugin
	 * ou tema filho.
	 */
	return apply_filters( 'lu_forms', $forms );
}

function lu_get_form( $type ) {
	$forms = lu_forms();
	return isset( $forms[ $type ] ) ? $forms[ $type ] : null;
}

/* -------------------------------------------------------------------------
 * 2. Renderização
 * ---------------------------------------------------------------------- */

/**
 * Imprime um formulário completo.
 *
 * @param string $type vender|lote|corrigir|enviar
 */
function lu_render_form( $type ) {
	$form = lu_get_form( $type );

	if ( ! $form ) {
		return;
	}

	$sent  = isset( $_GET['lu_sent'] ) ? sanitize_key( wp_unslash( $_GET['lu_sent'] ) ) : '';
	$fail  = isset( $_GET['lu_error'] ) ? sanitize_text_field( wp_unslash( $_GET['lu_error'] ) ) : '';
	$is_ok = ( $sent === $type );
	?>
	<form class="lu-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-lu-form="<?php echo esc_attr( $type ); ?>" novalidate>

		<div class="lu-alert lu-alert--ok <?php echo $is_ok ? 'is-visible' : ''; ?>" data-lu-success role="status">
			<?php lu_icon( 'check' ); ?>
			<span><?php echo esc_html( $form['success'] ); ?></span>
		</div>

		<div class="lu-alert lu-alert--err <?php echo $fail ? 'is-visible' : ''; ?>" data-lu-error role="alert">
			<?php lu_icon( 'alert' ); ?>
			<span><?php echo $fail ? esc_html( $fail ) : ''; ?></span>
		</div>

		<div class="lu-form__grid">
			<?php foreach ( $form['fields'] as $key => $field ) : ?>
				<?php lu_render_field( $key, $field ); ?>
			<?php endforeach; ?>
		</div>

		<?php // Anti-spam: honeypot + carimbo de tempo. ?>
		<div class="lu-form__hp" aria-hidden="true">
			<label>
				<?php esc_html_e( 'Deixe este campo em branco', 'livro-unico' ); ?>
				<input type="text" name="lu_website" tabindex="-1" autocomplete="off" />
			</label>
		</div>
		<input type="hidden" name="lu_time" value="<?php echo esc_attr( time() ); ?>" />
		<input type="hidden" name="action" value="lu_submit_form" />
		<input type="hidden" name="lu_type" value="<?php echo esc_attr( $type ); ?>" />
		<input type="hidden" name="lu_redirect" value="<?php echo esc_url( lu_current_url() ); ?>" />
		<?php wp_nonce_field( 'lu_form_' . $type, 'lu_nonce' ); ?>

		<div class="lu-form__footer">
			<p class="lu-form__note">
				<?php
				echo esc_html( lu_get_option( 'lu_privacy_note', __( 'Usamos seus dados só para responder a esta mensagem.', 'livro-unico' ) ) );
				$lu_priv = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
				if ( $lu_priv ) {
					echo ' <a href="' . esc_url( $lu_priv ) . '">' . esc_html__( 'Política de privacidade', 'livro-unico' ) . '</a>';
				}
				?>
			</p>
			<button type="submit" class="lu-btn">
				<span class="lu-form__spinner" aria-hidden="true"></span>
				<span data-lu-label><?php echo esc_html( $form['submit'] ); ?></span>
			</button>
		</div>
	</form>
	<?php
}

/**
 * Atributos que ajudam o navegador a preencher (autocomplete, teclado certo no celular)
 * e o exemplo escrito dentro do campo.
 */
function lu_field_attrs( $key, $type, $field ) {
	$auto = array(
		'nome'     => 'name',
		'email'    => 'email',
		'telefone' => 'tel',
		'empresa'  => 'organization',
		'cidade'   => 'address-level2',
	);
	$exemplo = array(
		'telefone' => '(31) 99999-9999',
		'cidade'   => __( 'Ex.: Belo Horizonte, MG', 'livro-unico' ),
	);

	$attrs = '';

	if ( isset( $auto[ $key ] ) ) {
		$attrs .= ' autocomplete="' . esc_attr( $auto[ $key ] ) . '"';
	}
	if ( 'tel' === $type ) {
		$attrs .= ' inputmode="tel"';
	}
	if ( 'email' === $type ) {
		$attrs .= ' inputmode="email" autocapitalize="off" spellcheck="false"';
	}

	$placeholder = '';
	if ( ! empty( $field['placeholder'] ) ) {
		$placeholder = $field['placeholder'];
	} elseif ( ! empty( $field['hint'] ) ) {
		$placeholder = $field['hint'];
	} elseif ( isset( $exemplo[ $key ] ) ) {
		$placeholder = $exemplo[ $key ];
	}
	if ( $placeholder ) {
		$attrs .= ' placeholder="' . esc_attr( $placeholder ) . '"';
	}

	return $attrs;
}

/**
 * Imprime um campo.
 */
function lu_render_field( $key, $field ) {
	$type     = isset( $field['type'] ) ? $field['type'] : 'text';
	$required = ! empty( $field['required'] );
	$full     = ! empty( $field['full'] ) || in_array( $type, array( 'textarea', 'checkbox' ), true );
	$id       = 'lu-' . sanitize_key( $key ) . '-' . wp_rand( 100, 999 );
	$name     = 'lu_' . sanitize_key( $key );
	$class    = 'lu-field' . ( $full ? ' lu-field--full' : '' );

	echo '<div class="' . esc_attr( $class ) . '">';

	if ( 'checkbox' === $type ) {
		printf(
			'<label class="lu-checkbox" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> <span>%4$s</span></label>',
			esc_attr( $id ),
			esc_attr( $name ),
			$required ? 'required' : '',
			esc_html( $field['label'] )
		);
		echo '</div>';
		return;
	}

	printf(
		'<label for="%s">%s%s</label>',
		esc_attr( $id ),
		esc_html( $field['label'] ),
		$required ? ' <span class="req" aria-hidden="true">*</span>' : ''
	);

	switch ( $type ) {
		case 'textarea':
			printf(
				'<textarea id="%s" name="%s" rows="5" %s></textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				( $required ? 'required' : '' ) . ( ! empty( $field['hint'] ) ? ' placeholder="' . esc_attr( $field['hint'] ) . '"' : '' )
			);
			break;

		case 'select':
			printf( '<select id="%s" name="%s" %s>', esc_attr( $id ), esc_attr( $name ), $required ? 'required' : '' );
			printf( '<option value="">%s</option>', esc_html__( 'Selecione…', 'livro-unico' ) );
			foreach ( (array) $field['options'] as $value => $label ) {
				printf( '<option value="%s">%s</option>', esc_attr( $value ), esc_html( $label ) );
			}
			echo '</select>';
			break;

		case 'number':
			printf(
				'<input type="number" min="1" step="1" id="%s" name="%s" %s />',
				esc_attr( $id ),
				esc_attr( $name ),
				$required ? 'required' : ''
			);
			break;

		default:
			printf(
				'<input type="%s" id="%s" name="%s" %s %s />',
				esc_attr( $type ),
				esc_attr( $id ),
				esc_attr( $name ),
				$required ? 'required' : '',
				lu_field_attrs( $key, $type, $field )
			);
	}

	// Dica curta de campo de uma linha vira exemplo dentro do campo (não desalinha a linha do formulário).
	if ( ! empty( $field['hint'] ) && ! in_array( $type, array( 'text', 'tel', 'email', 'textarea' ), true ) ) {
		printf( '<span class="lu-field__hint">%s</span>', esc_html( $field['hint'] ) );
	}

	echo '</div>';
}

function lu_current_url() {
	global $wp;
	return home_url( add_query_arg( array(), $wp->request ? $wp->request . '/' : '' ) );
}

/* -------------------------------------------------------------------------
 * 3. Processamento
 * ---------------------------------------------------------------------- */

/**
 * Valida e processa um envio. Retorna WP_Error ou array de sucesso.
 */
function lu_process_submission( $post_data ) {
	$type = isset( $post_data['lu_type'] ) ? sanitize_key( $post_data['lu_type'] ) : '';
	$form = lu_get_form( $type );

	if ( ! $form ) {
		return new WP_Error( 'lu_type', __( 'Formulário inválido.', 'livro-unico' ) );
	}

	// Nonce.
	$nonce = isset( $post_data['lu_nonce'] ) ? $post_data['lu_nonce'] : '';
	if ( ! wp_verify_nonce( $nonce, 'lu_form_' . $type ) ) {
		return new WP_Error( 'lu_nonce', __( 'Sua sessão expirou. Atualize a página e tente novamente.', 'livro-unico' ) );
	}

	// Honeypot.
	if ( ! empty( $post_data['lu_website'] ) ) {
		return new WP_Error( 'lu_spam', __( 'Não foi possível enviar sua mensagem.', 'livro-unico' ) );
	}

	// Preenchido rápido demais = robô.
	$time = isset( $post_data['lu_time'] ) ? absint( $post_data['lu_time'] ) : 0;
	if ( $time && ( time() - $time ) < 3 ) {
		return new WP_Error( 'lu_speed', __( 'Envio muito rápido. Confira os dados e tente novamente.', 'livro-unico' ) );
	}

	// Limite de envios por hora vindos do mesmo endereço (freia robôs que ignoram o campo escondido).
	// Padrão: 5. Para mudar: add_filter( 'lu_rate_limit', fn() => 10 ); para desligar: retornar 0.
	$limite = (int) apply_filters( 'lu_rate_limit', 5 );
	$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$chave  = 'lu_rate_' . md5( $ip . '|' . $type );
	$feitos = (int) get_transient( $chave );
	if ( $limite > 0 && $ip && $feitos >= $limite ) {
		return new WP_Error( 'lu_rate', __( 'Muitos envios em pouco tempo. Tente de novo mais tarde.', 'livro-unico' ) );
	}

	// Campos.
	$values  = array();
	$missing = array();

	foreach ( $form['fields'] as $key => $field ) {
		$name  = 'lu_' . $key;
		$raw   = isset( $post_data[ $name ] ) ? wp_unslash( $post_data[ $name ] ) : '';
		$ftype = isset( $field['type'] ) ? $field['type'] : 'text';

		switch ( $ftype ) {
			case 'email':
				$value = sanitize_email( $raw );
				if ( $value && ! is_email( $value ) ) {
					return new WP_Error( 'lu_email', __( 'Informe um e-mail válido.', 'livro-unico' ) );
				}
				break;
			case 'textarea':
				$value = sanitize_textarea_field( $raw );
				break;
			case 'number':
				$value = '' === $raw ? '' : (string) absint( $raw );
				break;
			case 'checkbox':
				$value = empty( $raw ) ? '' : __( 'Sim', 'livro-unico' );
				break;
			case 'select':
				$value = sanitize_text_field( $raw );
				if ( $value && isset( $field['options'][ $value ] ) ) {
					$value = $field['options'][ $value ];
				}
				break;
			default:
				$value = sanitize_text_field( $raw );
		}

		if ( ! empty( $field['required'] ) && '' === $value ) {
			$missing[] = $field['label'];
		}

		$values[ $key ] = array(
			'label' => $field['label'],
			'value' => $value,
		);
	}

	if ( $missing ) {
		return new WP_Error(
			'lu_required',
			sprintf(
				/* translators: %s: lista de campos */
				__( 'Preencha os campos obrigatórios: %s.', 'livro-unico' ),
				implode( ', ', $missing )
			)
		);
	}

	// Conta este envio no limite por hora.
	if ( $limite > 0 && $ip ) {
		set_transient( $chave, $feitos + 1, HOUR_IN_SECONDS );
	}

	// Guarda no painel.
	$post_id = lu_store_submission( $type, $form, $values );

	// Envia o e-mail.
	lu_send_submission_email( $type, $form, $values );

	/**
	 * Depois de um envio válido (útil para integrar com CRM, Mailchimp etc).
	 */
	do_action( 'lu_form_submitted', $type, $values, $post_id );

	return array(
		'message' => $form['success'],
		'id'      => $post_id,
	);
}

/**
 * Salva o envio como post privado, para o autor consultar no painel.
 */
function lu_store_submission( $type, $form, $values ) {
	$name = isset( $values['nome']['value'] ) ? $values['nome']['value'] : __( 'Sem nome', 'livro-unico' );

	$lines = array();
	foreach ( $values as $field ) {
		if ( '' !== $field['value'] ) {
			$lines[] = $field['label'] . ': ' . $field['value'];
		}
	}

	$post_id = wp_insert_post( array(
		'post_type'    => 'lu_submission',
		'post_status'  => 'publish',
		'post_title'   => sprintf( '[%s] %s', $form['title'], $name ),
		'post_content' => implode( "\n", $lines ),
	), true );

	if ( is_wp_error( $post_id ) ) {
		return 0;
	}

	update_post_meta( $post_id, '_lu_type', $type );
	update_post_meta( $post_id, '_lu_data', $values );
	update_post_meta( $post_id, '_lu_ip', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );

	return $post_id;
}

/**
 * Envia o e-mail para o autor.
 */
function lu_send_submission_email( $type, $form, $values ) {
	$to = lu_get_option( 'lu_form_email', get_option( 'admin_email' ) );

	if ( ! is_email( $to ) ) {
		$to = get_option( 'admin_email' );
	}

	$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$subject = sprintf( '[%s] %s', $site, $form['subject'] );

	$rows = '';
	foreach ( $values as $field ) {
		if ( '' === $field['value'] ) {
			continue;
		}
		$rows .= '<tr><td style="padding:8px 12px;border-bottom:1px solid #e6eef1;font:600 13px/1.4 Arial,sans-serif;color:#5a6b73;width:38%;vertical-align:top">'
			. esc_html( $field['label'] )
			. '</td><td style="padding:8px 12px;border-bottom:1px solid #e6eef1;font:400 14px/1.5 Arial,sans-serif;color:#14232a">'
			. nl2br( esc_html( $field['value'] ) )
			. '</td></tr>';
	}

	$body = '<div style="background:#eef4f6;padding:24px"><div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #d3e0e5;border-radius:8px;overflow:hidden">'
		. '<div style="padding:20px 24px;border-bottom:1px solid #d3e0e5"><h2 style="margin:0;font:600 18px/1.3 Georgia,serif;color:#14232a">' . esc_html( $form['title'] ) . '</h2>'
		. '<p style="margin:6px 0 0;font:400 13px/1.4 Arial,sans-serif;color:#74848b">' . esc_html( sprintf( __( 'Enviado pelo site em %s', 'livro-unico' ), wp_date( 'd/m/Y \à\s H:i' ) ) ) . '</p></div>'
		. '<table style="width:100%;border-collapse:collapse">' . $rows . '</table>'
		. '</div></div>';

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );

	if ( ! empty( $values['email']['value'] ) && is_email( $values['email']['value'] ) ) {
		$from_name = ! empty( $values['nome']['value'] ) ? $values['nome']['value'] : $values['email']['value'];
		$headers[] = sprintf( 'Reply-To: %s <%s>', $from_name, $values['email']['value'] );
	}

	return wp_mail( $to, $subject, $body, $headers );
}

/* -------------------------------------------------------------------------
 * 4. Endpoints (AJAX + fallback)
 * ---------------------------------------------------------------------- */

function lu_ajax_submit_form() {
	$result = lu_process_submission( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verificado em lu_process_submission().

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 200 );
	}

	wp_send_json_success( array( 'message' => $result['message'] ) );
}
add_action( 'wp_ajax_lu_submit_form', 'lu_ajax_submit_form' );
add_action( 'wp_ajax_nopriv_lu_submit_form', 'lu_ajax_submit_form' );

/**
 * Fallback sem JavaScript: volta para a página com a mensagem na URL.
 */
function lu_post_submit_form() {
	$redirect = isset( $_POST['lu_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['lu_redirect'] ) ) : home_url( '/' );
	$type     = isset( $_POST['lu_type'] ) ? sanitize_key( wp_unslash( $_POST['lu_type'] ) ) : '';

	$result = lu_process_submission( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verificado em lu_process_submission().

	if ( is_wp_error( $result ) ) {
		$redirect = add_query_arg( 'lu_error', rawurlencode( $result->get_error_message() ), $redirect );
	} else {
		$redirect = add_query_arg( 'lu_sent', $type, $redirect );
	}

	wp_safe_redirect( $redirect . '#form' );
	exit;
}
add_action( 'admin_post_lu_submit_form', 'lu_post_submit_form' );
add_action( 'admin_post_nopriv_lu_submit_form', 'lu_post_submit_form' );

/* -------------------------------------------------------------------------
 * 5. Painel: mensagens recebidas
 * ---------------------------------------------------------------------- */

function lu_register_submission_cpt() {
	register_post_type( 'lu_submission', array(
		'labels' => array(
			'name'          => __( 'Mensagens', 'livro-unico' ),
			'singular_name' => __( 'Mensagem', 'livro-unico' ),
			'menu_name'     => __( 'Mensagens do site', 'livro-unico' ),
			'all_items'     => __( 'Todas as mensagens', 'livro-unico' ),
			'search_items'  => __( 'Buscar mensagens', 'livro-unico' ),
			'not_found'     => __( 'Nenhuma mensagem ainda.', 'livro-unico' ),
		),
		'public'              => false,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_icon'           => 'dashicons-email-alt',
		'menu_position'       => 26,
		'exclude_from_search' => true,
		'supports'            => array( 'title', 'editor' ),
		'capabilities'        => array(
			'create_posts' => 'do_not_allow',
		),
		'map_meta_cap'        => true,
	) );
}
add_action( 'init', 'lu_register_submission_cpt' );

function lu_submission_columns( $columns ) {
	return array(
		'cb'       => isset( $columns['cb'] ) ? $columns['cb'] : '',
		'title'    => __( 'Remetente', 'livro-unico' ),
		'lu_type'  => __( 'Tipo', 'livro-unico' ),
		'lu_email' => __( 'E-mail', 'livro-unico' ),
		'date'     => __( 'Recebida em', 'livro-unico' ),
	);
}
add_filter( 'manage_lu_submission_posts_columns', 'lu_submission_columns' );

function lu_submission_column( $column, $post_id ) {
	if ( 'lu_type' === $column ) {
		$type = get_post_meta( $post_id, '_lu_type', true );
		$form = lu_get_form( $type );
		echo esc_html( $form ? $form['title'] : $type );
	}

	if ( 'lu_email' === $column ) {
		$data = get_post_meta( $post_id, '_lu_data', true );
		if ( ! empty( $data['email']['value'] ) ) {
			printf( '<a href="mailto:%1$s">%1$s</a>', esc_attr( $data['email']['value'] ) );
		} else {
			echo '—';
		}
	}
}
add_action( 'manage_lu_submission_posts_custom_column', 'lu_submission_column', 10, 2 );

function lu_submission_metabox() {
	add_meta_box( 'lu_submission_data', __( 'Dados enviados', 'livro-unico' ), 'lu_submission_metabox_render', 'lu_submission', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'lu_submission_metabox' );

function lu_submission_metabox_render( $post ) {
	$data = get_post_meta( $post->ID, '_lu_data', true );

	if ( empty( $data ) || ! is_array( $data ) ) {
		echo '<p>' . esc_html__( 'Sem dados estruturados.', 'livro-unico' ) . '</p>';
		return;
	}

	echo '<table class="widefat striped"><tbody>';
	foreach ( $data as $field ) {
		if ( '' === $field['value'] ) {
			continue;
		}
		echo '<tr><th style="width:32%">' . esc_html( $field['label'] ) . '</th><td>' . nl2br( esc_html( $field['value'] ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
