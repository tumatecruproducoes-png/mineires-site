<?php
/**
 * Opções do tema no Personalizar (Customizer).
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

/**
 * Controle simples de textarea (compatível com WP antigos).
 */
function lu_sanitize_html( $value ) {
	return wp_kses_post( $value );
}

function lu_sanitize_text( $value ) {
	return sanitize_text_field( $value );
}

function lu_sanitize_url( $value ) {
	return esc_url_raw( $value );
}

function lu_sanitize_int( $value ) {
	return absint( $value );
}

function lu_customize_register( $wp_customize ) {

	/* ---------------------------------------------------------------
	 * Painel principal
	 * ------------------------------------------------------------ */
	$wp_customize->add_panel( 'lu_panel', array(
		'title'    => __( 'Livro Único — configurações', 'livro-unico' ),
		'priority' => 20,
	) );

	/* ---------------------------------------------------------------
	 * 1. O livro
	 * ------------------------------------------------------------ */
	$wp_customize->add_section( 'lu_book', array(
		'title'       => __( '1. O livro', 'livro-unico' ),
		'panel'       => 'lu_panel',
		'description' => __( 'Escolha o produto do WooCommerce que representa o livro. Preço, estoque e link de compra são puxados automaticamente.', 'livro-unico' ),
	) );

	// Seleção do produto.
	$choices = array( 0 => __( '— Detectar automaticamente (primeiro produto) —', 'livro-unico' ) );

	if ( function_exists( 'wc_get_products' ) ) {
		$products = wc_get_products( array( 'status' => 'publish', 'limit' => 50 ) );
		foreach ( $products as $product ) {
			$choices[ $product->get_id() ] = $product->get_name();
		}
	}

	$wp_customize->add_setting( 'lu_product_id', array(
		'default'           => 0,
		'sanitize_callback' => 'lu_sanitize_int',
		'transport'         => 'refresh',
	) );
	$wp_customize->add_control( 'lu_product_id', array(
		'label'   => __( 'Produto do livro', 'livro-unico' ),
		'section' => 'lu_book',
		'type'    => 'select',
		'choices' => $choices,
	) );

	$fields = array(
		'lu_hero_eyebrow'    => array( __( 'Texto pequeno acima do título', 'livro-unico' ), __( '3ª edição · revista e atualizada', 'livro-unico' ), 'text' ),
		'lu_book_subtitle'   => array( __( 'Subtítulo do livro', 'livro-unico' ), __( 'Mais de 600 expressões do dialeto mais querido do Brasil', 'livro-unico' ), 'text' ),
		'lu_book_badge'      => array( __( 'Selo sobre a capa (ex.: 3ª edição)', 'livro-unico' ), __( '3ª edição', 'livro-unico' ), 'text' ),
		'lu_cta_label'       => array( __( 'Texto do botão de compra', 'livro-unico' ), __( 'Quero meu exemplar', 'livro-unico' ), 'text' ),
		'lu_strip_1'         => array( __( 'Garantia 1 (página do livro)', 'livro-unico' ), __( 'Envio para todo o Brasil', 'livro-unico' ), 'text' ),
		'lu_strip_2'         => array( __( 'Garantia 2 (página do livro)', 'livro-unico' ), __( 'Pagamento seguro (Pix, cartão, boleto)', 'livro-unico' ), 'text' ),
		'lu_strip_3'         => array( __( 'Garantia 3 (página do livro)', 'livro-unico' ), __( 'Exemplar autografado sob pedido', 'livro-unico' ), 'text' ),
		'lu_fallback_title'  => array( __( 'Título alternativo (sem WooCommerce)', 'livro-unico' ), __( 'Dicionário Mineirês', 'livro-unico' ), 'text' ),
	);

	foreach ( $fields as $key => $field ) {
		$wp_customize->add_setting( $key, array(
			'default'           => $field[1],
			'sanitize_callback' => 'url' === $field[2] ? 'lu_sanitize_url' : 'lu_sanitize_text',
			'transport'         => 'postMessage',
		) );
		$wp_customize->add_control( $key, array(
			'label'   => $field[0],
			'section' => 'lu_book',
			'type'    => 'url' === $field[2] ? 'url' : 'text',
		) );
	}

	$wp_customize->add_setting( 'lu_fallback_excerpt', array(
		'default'           => '',
		'sanitize_callback' => 'lu_sanitize_html',
	) );
	$wp_customize->add_control( 'lu_fallback_excerpt', array(
		'label'       => __( 'Descrição curta alternativa', 'livro-unico' ),
		'description' => __( 'Usada apenas quando o produto do WooCommerce não tem descrição curta.', 'livro-unico' ),
		'section'     => 'lu_book',
		'type'        => 'textarea',
	) );

	$wp_customize->add_setting( 'lu_fallback_cover', array(
		'default'           => '',
		'sanitize_callback' => 'lu_sanitize_url',
	) );
	$wp_customize->add_control( new WP_Customize_Image_Control( $wp_customize, 'lu_fallback_cover', array(
		'label'       => __( 'Capa alternativa', 'livro-unico' ),
		'description' => __( 'Usada quando o WooCommerce não está configurado.', 'livro-unico' ),
		'section'     => 'lu_book',
	) ) );

	/* ---------------------------------------------------------------
	 * 2. Sobre o autor
	 * ------------------------------------------------------------ */
	$wp_customize->add_section( 'lu_author', array(
		'title' => __( '2. Sobre o autor', 'livro-unico' ),
		'panel' => 'lu_panel',
	) );

	$author_fields = array(
		'lu_author_eyebrow' => array( __( 'Rótulo da seção', 'livro-unico' ), __( 'Sobre o autor', 'livro-unico' ) ),
		'lu_author_name'    => array( __( 'Nome do autor', 'livro-unico' ), __( 'Paulo Araújo', 'livro-unico' ) ),
		'lu_author_role'    => array( __( 'Descrição curta (ex.: escritor e pesquisador)', 'livro-unico' ), __( 'Autor do Dicionário Mineirês', 'livro-unico' ) ),
	);

	foreach ( $author_fields as $key => $field ) {
		$wp_customize->add_setting( $key, array(
			'default'           => $field[1],
			'sanitize_callback' => 'lu_sanitize_text',
			'transport'         => 'postMessage',
		) );
		$wp_customize->add_control( $key, array(
			'label'   => $field[0],
			'section' => 'lu_author',
			'type'    => 'text',
		) );
	}

	$wp_customize->add_setting( 'lu_author_bio', array(
		'default'           => __( 'Escreva aqui a biografia do autor: trajetória, obras anteriores, o que motivou este livro e por que ele importa para quem vai ler. Dois ou três parágrafos curtos funcionam melhor do que um texto longo.', 'livro-unico' ),
		'sanitize_callback' => 'lu_sanitize_html',
	) );
	$wp_customize->add_control( 'lu_author_bio', array(
		'label'   => __( 'Biografia', 'livro-unico' ),
		'section' => 'lu_author',
		'type'    => 'textarea',
	) );

	$wp_customize->add_setting( 'lu_author_quote', array(
		'default'           => '',
		'sanitize_callback' => 'lu_sanitize_text',
	) );
	$wp_customize->add_control( 'lu_author_quote', array(
		'label'       => __( 'Frase de destaque', 'livro-unico' ),
		'description' => __( 'Uma citação curta do autor sobre o livro (opcional).', 'livro-unico' ),
		'section'     => 'lu_author',
		'type'        => 'textarea',
	) );

	$wp_customize->add_setting( 'lu_author_photo', array(
		'default'           => '',
		'sanitize_callback' => 'lu_sanitize_url',
	) );
	$wp_customize->add_control( new WP_Customize_Image_Control( $wp_customize, 'lu_author_photo', array(
		'label'   => __( 'Foto do autor', 'livro-unico' ),
		'section' => 'lu_author',
	) ) );

	/* ---------------------------------------------------------------
	 * 3. Redes sociais
	 * ------------------------------------------------------------ */
	$wp_customize->add_section( 'lu_social', array(
		'title'       => __( '3. Redes sociais do autor', 'livro-unico' ),
		'panel'       => 'lu_panel',
		'description' => __( 'Deixe em branco as redes que não quiser exibir. Aparecem no rodapé.', 'livro-unico' ),
	) );

	$networks = array(
		'instagram' => 'Instagram',
		'facebook'  => 'Facebook',
		'youtube'   => 'YouTube',
		'tiktok'    => 'TikTok',
		'x'         => 'X / Twitter',
		'linkedin'  => 'LinkedIn',
		'spotify'   => 'Spotify',
		'site'      => __( 'Site pessoal / blog', 'livro-unico' ),
	);

	foreach ( $networks as $key => $label ) {
		$wp_customize->add_setting( 'lu_social_' . $key, array(
			'default'           => '',
			'sanitize_callback' => 'lu_sanitize_url',
		) );
		$wp_customize->add_control( 'lu_social_' . $key, array(
			'label'   => $label,
			'section' => 'lu_social',
			'type'    => 'url',
		) );
	}

	/* ---------------------------------------------------------------
	 * 4. Formulários e contato
	 * ------------------------------------------------------------ */
	$wp_customize->add_section( 'lu_contact', array(
		'title' => __( '4. Formulários e contato', 'livro-unico' ),
		'panel' => 'lu_panel',
	) );

	$wp_customize->add_setting( 'lu_form_email', array(
		'default'           => get_option( 'admin_email' ),
		'sanitize_callback' => 'sanitize_email',
	) );
	$wp_customize->add_control( 'lu_form_email', array(
		'label'       => __( 'E-mail que recebe os formulários', 'livro-unico' ),
		'description' => __( 'Todas as mensagens (vender, lote, corrigir e enviar expressão) chegam neste endereço.', 'livro-unico' ),
		'section'     => 'lu_contact',
		'type'        => 'email',
	) );

	$wp_customize->add_setting( 'lu_privacy_note', array(
		'default'           => __( 'Seus dados são usados apenas para responder a esta mensagem.', 'livro-unico' ),
		'sanitize_callback' => 'lu_sanitize_text',
	) );
	$wp_customize->add_control( 'lu_privacy_note', array(
		'label'   => __( 'Aviso de privacidade abaixo dos formulários', 'livro-unico' ),
		'section' => 'lu_contact',
		'type'    => 'text',
	) );

	/* ---------------------------------------------------------------
	 * 6. Dados da empresa (rodapé)
	 * ------------------------------------------------------------ */
	$wp_customize->add_section( 'lu_empresa', array(
		'title'       => __( '6. Dados da empresa (rodapé)', 'livro-unico' ),
		'panel'       => 'lu_panel',
		'priority'    => 200,
		'description' => __( 'Loja virtual precisa mostrar quem vende: nome, CNPJ ou CPF, endereço e contato (Decreto 7.962/2013). O que ficar em branco não aparece.', 'livro-unico' ),
	) );

	$empresa = array(
		'lu_emp_nome'     => array( __( 'Razão social ou nome completo', 'livro-unico' ), 'text', 'lu_sanitize_text' ),
		'lu_emp_cnpj'     => array( __( 'CNPJ ou CPF', 'livro-unico' ), 'text', 'lu_sanitize_text' ),
		'lu_emp_endereco' => array( __( 'Endereço', 'livro-unico' ), 'text', 'lu_sanitize_text' ),
		'lu_emp_email'    => array( __( 'E-mail de atendimento', 'livro-unico' ), 'email', 'sanitize_email' ),
		'lu_emp_fone'     => array( __( 'Telefone ou WhatsApp', 'livro-unico' ), 'text', 'lu_sanitize_text' ),
		'lu_emp_termos'   => array( __( 'Página de termos', 'livro-unico' ), 'dropdown-pages', 'absint' ),
	);

	foreach ( $empresa as $key => $campo ) {
		$wp_customize->add_setting( $key, array(
			'default'           => 'dropdown-pages' === $campo[1] ? 0 : '',
			'sanitize_callback' => $campo[2],
		) );
		$wp_customize->add_control( $key, array(
			'label'   => $campo[0],
			'section' => 'lu_empresa',
			'type'    => $campo[1],
		) );
	}

	/* ---------------------------------------------------------------
	 * 5. Aparência
	 * ------------------------------------------------------------ */
	$wp_customize->add_section( 'lu_style', array(
		'title' => __( '5. Aparência', 'livro-unico' ),
		'panel' => 'lu_panel',
	) );

	$wp_customize->add_setting( 'lu_accent_color', array(
		'default'           => '#2b7f9b',
		'sanitize_callback' => 'sanitize_hex_color',
	) );
	$wp_customize->add_control( new WP_Customize_Color_Control( $wp_customize, 'lu_accent_color', array(
		'label'       => __( 'Cor principal', 'livro-unico' ),
		'description' => __( 'É o azul do azulejo da capa, usado nos botões e destaques. O vermelho do título entra só nos detalhes.', 'livro-unico' ),
		'section'     => 'lu_style',
	) ) );

	/* ---------------------------------------------------------------
	 * Preview parcial
	 * ------------------------------------------------------------ */
	if ( isset( $wp_customize->selective_refresh ) ) {
		$wp_customize->selective_refresh->add_partial( 'lu_author_name', array(
			'selector'        => '.lu-author__name',
			'render_callback' => function () {
				return esc_html( lu_get_option( 'lu_author_name', '' ) );
			},
		) );
	}
}
add_action( 'customize_register', 'lu_customize_register' );

/**
 * Live preview no Customizer.
 */
function lu_customize_preview_js() {
	wp_enqueue_script( 'lu-customizer', LU_URI . '/assets/js/customizer.js', array( 'customize-preview' ), LU_VERSION, true );
}
add_action( 'customize_preview_init', 'lu_customize_preview_js' );
