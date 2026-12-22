<?php
/**
 * Livro Único — funções do tema.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

// Atualizações automáticas pelo GitHub (ver LEIA-ME do repositório).
require_once get_template_directory() . '/atualizador-github.php';

// A versão vem do próprio tema: a cada atualização o navegador baixa o CSS/JS novos.
define( 'LU_VERSION', wp_get_theme( get_template() )->get( 'Version' ) ? wp_get_theme( get_template() )->get( 'Version' ) : '1.4.0' );
define( 'LU_DIR', get_template_directory() );
define( 'LU_URI', get_template_directory_uri() );

/* -------------------------------------------------------------------------
 * 1. Setup
 * ---------------------------------------------------------------------- */

function lu_setup() {
	load_theme_textdomain( 'livro-unico', LU_DIR . '/languages' );

	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'custom-logo', array(
		'height'      => 60,
		'width'       => 240,
		'flex-height' => true,
		'flex-width'  => true,
	) );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'customize-selective-refresh-widgets' );

	// WooCommerce.
	add_theme_support( 'woocommerce', array(
		'thumbnail_image_width' => 420,
		'single_image_width'    => 800,
	) );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	register_nav_menus( array(
		'primary' => __( 'Menu principal', 'livro-unico' ),
	) );

	add_editor_style( 'assets/editor-style.css' );
}
add_action( 'after_setup_theme', 'lu_setup' );

function lu_content_width() {
	$GLOBALS['content_width'] = 760;
}
add_action( 'after_setup_theme', 'lu_content_width', 0 );

/* -------------------------------------------------------------------------
 * 2. Assets
 * ---------------------------------------------------------------------- */

function lu_assets() {
	wp_enqueue_style( 'livro-unico', get_stylesheet_uri(), array(), LU_VERSION );

	// Cor de destaque dinâmica vinda do Customizer.
	$accent = sanitize_hex_color( lu_get_option( 'lu_accent_color', '#2b7f9b' ) );
	$accent = $accent ? $accent : '#2b7f9b';
	$css    = ':root{--lu-accent:' . $accent . ';--lu-accent-soft:' . lu_hex_to_rgba( $accent, 0.08 ) . ';}';
	wp_add_inline_style( 'livro-unico', $css );

	wp_enqueue_script( 'livro-unico', LU_URI . '/assets/js/theme.js', array(), LU_VERSION, true );
	wp_localize_script( 'livro-unico', 'LU', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'i18n'    => array(
			'sending' => __( 'Enviando…', 'livro-unico' ),
			'error'   => __( 'Não foi possível enviar agora. Tente novamente em instantes.', 'livro-unico' ),
		),
	) );

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'lu_assets' );

/**
 * Marca <html class="js"> antes de pintar (a animação de entrada só vale com JavaScript)
 * e pré-carrega as duas fontes do tema, hospedadas aqui mesmo (nada de Google Fonts).
 */
function lu_head_early() {
	echo "<script>document.documentElement.className+=' js';setTimeout(function(){document.documentElement.className+=' lu-reveal-ok';},2500);</script>\n";
	foreach ( array( 'inter-latin-wght-normal.woff2', 'playfair-display-latin-wght-normal.woff2' ) as $file ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin />' . "\n",
			esc_url( LU_URI . '/assets/fonts/' . $file )
		);
	}
}
add_action( 'wp_head', 'lu_head_early', 1 );

/**
 * Descrição e prévia de compartilhamento (WhatsApp, Facebook...) quando nenhum
 * plugin de SEO está cuidando disso.
 */
function lu_seo_meta() {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
		return;
	}

	$book = lu_book_data();

	if ( is_singular() ) {
		$titulo = get_the_title();
		$desc   = has_excerpt() ? get_the_excerpt() : wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', get_queried_object_id() ) ) ), 30, '…' );
		if ( is_singular( 'product' ) && $book['excerpt'] ) {
			$desc = $book['excerpt'];
		}
	} else {
		$titulo = get_bloginfo( 'name' );
		$desc   = $book['excerpt'] ? $book['excerpt'] : get_bloginfo( 'description' );
	}

	// Páginas de formulário e a home não têm texto no editor: usam o que o visitante lê nelas.
	if ( is_front_page() && $book['excerpt'] ) {
		$desc = $book['excerpt'];
	} elseif ( is_page() ) {
		$formulario = lu_form_da_pagina();
		if ( $formulario ) {
			$desc = $formulario['intro'];
		}
	}

	/** Outros plugins (o UAI Card, por exemplo) podem dar a descrição das páginas deles. */
	$desc = trim( wp_strip_all_tags( (string) apply_filters( 'lu_seo_descricao', $desc ) ) );
	if ( '' === $desc ) {
		// Melhor "Contato — tagline" do que a mesma frase repetida em todas as páginas.
		$desc = trim( wp_strip_all_tags( $titulo ) . ' — ' . get_bloginfo( 'description' ), ' —' );
	}
	$desc = wp_html_excerpt( $desc, 200, '…' );

	$imagem = '';
	// No livro vale a capa em JPG do tema: o WhatsApp não mostra prévia de imagem muito pesada.
	if ( is_singular() && has_post_thumbnail() && get_queried_object_id() !== $book['id'] ) {
		$GLOBALS['lu_webp_pausa'] = true; // a prévia do WhatsApp/Facebook lê melhor JPG e PNG
		$imagem = (string) get_the_post_thumbnail_url( null, 'large' );
		$GLOBALS['lu_webp_pausa'] = false;
	}
	if ( ! $imagem ) {
		$imagem = (string) lu_get_option( 'lu_fallback_cover', LU_URI . '/assets/images/capa-livro.jpg' );
	}

	if ( $desc ) {
		printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
	}
	printf( '<meta property="og:locale" content="%s" />' . "\n", esc_attr( get_locale() ) );
	printf( '<meta property="og:type" content="%s" />' . "\n", is_singular( 'product' ) ? 'product' : 'website' );
	printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
	printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( wp_strip_all_tags( $titulo ) ) );
	if ( $desc ) {
		printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
	}
	printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( is_singular() ? get_permalink() : home_url( '/' ) ) );
	if ( $imagem ) {
		printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $imagem ) );
	}
	echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
}
add_action( 'wp_head', 'lu_seo_meta', 5 );

/** O formulário desta página (vender, lote, corrigir, enviar), se houver. */
function lu_form_da_pagina() {
	$modelos = array(
		'quero-vender'       => 'vender',
		'comprar-em-lote'    => 'lote',
		'corrigir-expressao' => 'corrigir',
		'enviar-expressao'   => 'enviar',
	);
	$slug    = (string) get_post_field( 'post_name', get_queried_object_id() );

	return isset( $modelos[ $slug ] ) ? lu_get_form( $modelos[ $slug ] ) : null;
}

/** "Dicionário Mineirês – Dicionário Mineirês" na página do livro: troca a repetição pelo subtítulo. */
function lu_titulo_sem_repetir( $partes ) {
	if ( isset( $partes['title'], $partes['site'] ) && 0 === strcasecmp( trim( $partes['title'] ), trim( $partes['site'] ) ) ) {
		$sub = lu_get_option( 'lu_book_subtitle', get_bloginfo( 'description' ) );
		if ( $sub ) {
			$partes['site'] = $sub;
		} else {
			unset( $partes['site'] );
		}
	}

	return $partes;
}
add_filter( 'document_title_parts', 'lu_titulo_sem_repetir' );

/* -------------------------------------------------------------------------
 * 3. Helpers
 * ---------------------------------------------------------------------- */

/**
 * Lê uma opção do Customizer com valor padrão.
 */
function lu_get_option( $key, $default = '' ) {
	$value = get_theme_mod( $key, $default );
	return ( '' === $value || null === $value ) ? $default : $value;
}

function lu_hex_to_rgba( $hex, $alpha = 1 ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) ) {
		$hex = '2b7f9b';
	}
	$r = hexdec( substr( $hex, 0, 2 ) );
	$g = hexdec( substr( $hex, 2, 2 ) );
	$b = hexdec( substr( $hex, 4, 2 ) );
	return sprintf( 'rgba(%d,%d,%d,%s)', $r, $g, $b, $alpha );
}

/**
 * WooCommerce está ativo?
 */
function lu_has_woo() {
	return class_exists( 'WooCommerce' );
}

/**
 * Retorna o (único) produto da loja.
 *
 * Usa o produto escolhido no Customizer; se não houver, pega o primeiro
 * produto publicado. O resultado fica em cache na requisição.
 *
 * @return WC_Product|null
 */
function lu_get_book() {
	static $cached = false;

	if ( false !== $cached ) {
		return $cached;
	}

	$cached = null;

	if ( ! lu_has_woo() ) {
		return $cached;
	}

	$id = absint( lu_get_option( 'lu_product_id', 0 ) );

	if ( $id ) {
		$product = wc_get_product( $id );
		if ( $product && 'publish' === get_post_status( $id ) ) {
			$cached = $product;
			return $cached;
		}
	}

	$products = wc_get_products( array(
		'status'  => 'publish',
		'limit'   => 1,
		'orderby' => 'date',
		'order'   => 'ASC',
	) );

	if ( ! empty( $products ) ) {
		$cached = $products[0];
	}

	return $cached;
}

/**
 * Dados do livro prontos para o template — com fallback para o Customizer
 * quando o WooCommerce ainda não está configurado.
 */
function lu_book_data() {
	static $data = null;

	if ( null !== $data ) {
		return $data;
	}

	$fallback_cover = lu_get_option( 'lu_fallback_cover', LU_URI . '/assets/images/capa-livro.jpg' );

	$data = array(
		'exists'     => false,
		'id'         => 0,
		'title'      => lu_get_option( 'lu_fallback_title', __( 'Dicionário Mineirês', 'livro-unico' ) ),
		'subtitle'   => lu_get_option( 'lu_book_subtitle', '' ),
		'excerpt'    => lu_get_option( 'lu_fallback_excerpt', __( 'Configure o WooCommerce e cadastre o livro como produto para que preço, estoque e botão de compra apareçam automaticamente aqui.', 'livro-unico' ) ),
		'price_html' => '',
		'price'      => '',
		'url'        => lu_has_woo() && function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '#',
		'add_to_cart'=> '',
		'cover'      => $fallback_cover ? '<img src="' . esc_url( $fallback_cover ) . '" alt="" width="640" height="913" loading="eager" fetchpriority="high" decoding="async" />' : '',
		'in_stock'   => true,
		'on_sale'    => false,
		'badge'      => lu_get_option( 'lu_book_badge', '' ),
	);

	$product = lu_get_book();

	if ( $product ) {
		$image = $product->get_image( 'woocommerce_single', array( 'class' => 'lu-book__img', 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 1024px) 320px, 420px' ) );

		$data['exists']      = true;
		$data['id']          = $product->get_id();
		$data['title']       = $product->get_name();
		$data['excerpt']     = $product->get_short_description() ? wp_strip_all_tags( $product->get_short_description() ) : $data['excerpt'];
		$data['price_html']  = $product->get_price_html();
		$data['price']       = wc_price( wc_get_price_to_display( $product ) );
		$data['url']         = get_permalink( $product->get_id() );
		$data['cover']       = $image ? $image : $data['cover'];
		$data['in_stock']    = $product->is_in_stock();
		$data['on_sale']     = $product->is_on_sale();
		$data['add_to_cart'] = $product->add_to_cart_url();
	}

	return $data;
}

/** Texto do botão do livro: sem estoque, não promete compra. */
function lu_cta_texto() {
	$book = lu_book_data();

	return $book['in_stock']
		? lu_get_option( 'lu_cta_label', __( 'Comprar o livro', 'livro-unico' ) )
		: __( 'Ver o livro', 'livro-unico' );
}

/**
 * Dados da empresa para o rodapé (Personalizar → 6. Dados da empresa).
 *
 * @return array Linhas, cada uma com os seus pedaços; vazio enquanto nada for preenchido.
 */
function lu_dados_empresa() {
	$doc     = lu_get_option( 'lu_emp_cnpj', '' );
	$digitos = strlen( preg_replace( '/[^0-9A-Za-z]/', '', $doc ) );

	// 14 caracteres é CNPJ, 11 é CPF; se a pessoa já escreveu o nome do documento, fica como está.
	if ( 14 === $digitos ) {
		$doc = 'CNPJ ' . $doc;
	} elseif ( 11 === $digitos ) {
		$doc = 'CPF ' . $doc;
	}

	return array_filter( array(
		array_filter( array( lu_get_option( 'lu_emp_nome', '' ), $doc ) ),
		array_filter( array( lu_get_option( 'lu_emp_endereco', '' ) ) ),
	) );
}

/** Links do rodapé: termos, privacidade e contato, só os que existirem. */
function lu_links_rodape() {
	$links  = array();
	$termos = absint( lu_get_option( 'lu_emp_termos', 0 ) );

	if ( ! $termos && lu_has_woo() ) {
		$termos = (int) wc_get_page_id( 'terms' );
	}

	$privacidade = (int) get_option( 'wp_page_for_privacy_policy' );

	foreach ( array_unique( array( $termos, $privacidade ) ) as $id ) {
		if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
			$links[ get_permalink( $id ) ] = get_the_title( $id );
		}
	}

	$email = sanitize_email( lu_get_option( 'lu_emp_email', '' ) );
	$fone  = lu_get_option( 'lu_emp_fone', '' );

	if ( $email ) {
		$links[ 'mailto:' . $email ] = $email;
	}
	if ( $fone ) {
		$links[ 'tel:' . preg_replace( '/[^\d+]/', '', $fone ) ] = $fone;
	}

	return $links;
}

/**
 * Ícone SVG inline.
 */
function lu_icon( $name, $echo = true ) {
	$icons = array(
		'cart'      => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
		'arrow'     => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
		'check'     => '<path d="M20 6 9 17l-5-5"/>',
		'star'      => '<path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2Z"/>',
		'truck'     => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
		'shield'    => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1Z"/>',
		'book'      => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
		'store'     => '<path d="m2 7 1.5-4h17L22 7"/><path d="M2 7h20v13a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1Z"/><path d="M6 21v-6h6v6"/>',
		'boxes'     => '<path d="M7 16.5 3 14v-4l4-2.5L11 10v4Z"/><path d="m13 10 4-2.5L21 10v4l-4 2.5L13 14Z"/><path d="m10 5 2-1.5L14 5"/>',
		'pencil'    => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
		'send'      => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
		'mail'      => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
		'phone'     => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92Z"/>',
		'clock'     => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
		'alert'     => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
		'sparkle'   => '<path d="M12 3v4"/><path d="M12 17v4"/><path d="M3 12h4"/><path d="M17 12h4"/><path d="m5.6 5.6 2.8 2.8"/><path d="m15.6 15.6 2.8 2.8"/><path d="m18.4 5.6-2.8 2.8"/><path d="m8.4 15.6-2.8 2.8"/>',
		'quote'     => '<path d="M10 11H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v7a4 4 0 0 1-4 4"/><path d="M20 11h-4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v7a4 4 0 0 1-4 4"/>',
	);

	$brands = array(
		'instagram' => '<rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>',
		'facebook'  => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3Z"/>',
		'youtube'   => '<path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33Z"/><path d="m9.75 15.02 5.75-3.27-5.75-3.27Z"/>',
		'tiktok'    => '<path d="M21 8.5a6.5 6.5 0 0 1-5-2.4V15a5.5 5.5 0 1 1-5.5-5.5c.34 0 .67.03 1 .09v3.02a2.5 2.5 0 1 0 1.5 2.29V2h3a4.5 4.5 0 0 0 5 4.5Z"/>',
		'x'         => '<path d="m3 3 7.5 9.5L3.5 21h2.2l6-6.7 5.1 6.7H21l-7.8-10L20.5 3h-2.2l-5.6 6.3L8 3Z"/>',
		'linkedin'  => '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6Z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/>',
		'spotify'   => '<circle cx="12" cy="12" r="10"/><path d="M7.5 9.5c3-1 6.5-.7 9 .9"/><path d="M8 13c2.4-.8 5.2-.5 7.2.8"/><path d="M8.6 16.2c1.9-.6 4-.4 5.6.6"/>',
		'site'      => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 0 20 15.3 15.3 0 0 1 0-20Z"/>',
	);

	$paths = isset( $icons[ $name ] ) ? $icons[ $name ] : ( isset( $brands[ $name ] ) ? $brands[ $name ] : '' );

	if ( ! $paths ) {
		return '';
	}

	$svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';

	if ( $echo ) {
		echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $svg;
}

/**
 * Redes sociais definidas no Customizer.
 */
function lu_social_links() {
	$networks = array(
		'instagram' => __( 'Instagram', 'livro-unico' ),
		'facebook'  => __( 'Facebook', 'livro-unico' ),
		'youtube'   => __( 'YouTube', 'livro-unico' ),
		'tiktok'    => __( 'TikTok', 'livro-unico' ),
		'x'         => __( 'X / Twitter', 'livro-unico' ),
		'linkedin'  => __( 'LinkedIn', 'livro-unico' ),
		'spotify'   => __( 'Spotify', 'livro-unico' ),
		'site'      => __( 'Site', 'livro-unico' ),
	);

	$out = array();

	foreach ( $networks as $key => $label ) {
		$url = lu_get_option( 'lu_social_' . $key, '' );
		if ( $url ) {
			$out[ $key ] = array(
				'label' => $label,
				'url'   => $url,
			);
		}
	}

	return $out;
}

/* -------------------------------------------------------------------------
 * 4. Includes
 * ---------------------------------------------------------------------- */

require_once LU_DIR . '/inc/customizer.php';
require_once LU_DIR . '/inc/forms.php';
require_once LU_DIR . '/inc/imagens.php';
require_once LU_DIR . '/inc/woocommerce.php';
require_once LU_DIR . '/inc/setup-pages.php';

/* -------------------------------------------------------------------------
 * 5. Ajustes finais
 * ---------------------------------------------------------------------- */

/** Excerpt mais curto e com reticências discretas. */
function lu_excerpt_more() {
	return '…';
}
add_filter( 'excerpt_more', 'lu_excerpt_more' );

/** Remove o emoji script (site mais leve). */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

/** Menu de fallback quando nenhum menu foi atribuído. */
function lu_fallback_menu() {
	$pages = lu_default_pages();

	echo '<ul class="lu-nav__list">';
	foreach ( $pages as $slug => $page ) {
		$obj = get_page_by_path( $slug );
		$url = $obj ? get_permalink( $obj ) : home_url( '/' . $slug . '/' );
		printf( '<li><a href="%s">%s</a></li>', esc_url( $url ), esc_html( $page['title'] ) );
	}
	echo '</ul>';
}
