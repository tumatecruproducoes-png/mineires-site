<?php
/**
 * A vitrine da home: o livro, o UAI Card e os dois juntos.
 *
 * O combo não é um terceiro produto. O botão "os dois juntos" joga o livro e
 * o cartão no carrinho de uma vez, e o desconto entra sozinho sempre que os
 * dois estiverem lá — mesmo que a pessoa tenha adicionado um de cada vez.
 * Assim o catálogo fica com dois produtos só, e o pedido chega com os dois
 * itens separados, que é o que você precisa para despachar: o livro vai pelo
 * correio e o cartão vai para a fila de impressão.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** O produto do livro. */
function tm_book_id() {
	return (int) tm_opt( 'tm_book_id', 0 );
}

/** O produto do UAI Card — é o mesmo que o teste protege. */
function tm_card_product_id() {
	return tm_product_id();
}

/**
 * Quanto custa levar os dois. 0 desliga a oferta.
 *
 * Você escreve o preço fechado — R$ 39,90 — e o plugin faz a conta do
 * desconto sozinho. É mais fácil de pensar do que "quanto abater", e é o
 * número que a pessoa vê na vitrine.
 */
function tm_combo_preco() {
	return (float) tm_opt( 'tm_combo_preco', 0 );
}

/** A soma dos dois produtos pelo preço cheio. */
function tm_combo_cheio() {
	$livro  = tm_book_id() ? wc_get_product( tm_book_id() ) : null;
	$cartao = tm_card_product_id() ? wc_get_product( tm_card_product_id() ) : null;

	if ( ! $livro || ! $cartao ) {
		return 0;
	}

	return (float) $livro->get_price() + (float) $cartao->get_price();
}

/** O combo está valendo? Precisa de um preço menor que a soma e dos dois em estoque. */
function tm_combo_ativo() {
	return tm_combo_preco_ok() && tm_tem_estoque( tm_book_id() ) && tm_tem_estoque( tm_card_product_id() );
}

/** Dá para comprar esse produto agora? */
function tm_tem_estoque( $product_id ) {
	$produto = $product_id ? wc_get_product( $product_id ) : null;

	return $produto && $produto->is_in_stock();
}

/** O preço do combo é menor que a soma dos dois? */
function tm_combo_preco_ok() {
	$preco = tm_combo_preco();
	$cheio = tm_combo_cheio();

	return ( $preco > 0 && $cheio > 0 && $preco < $cheio );
}

/** A vitrine tem o que mostrar? */
function tm_vitrine_pronta() {
	return tm_has_woo() && tm_book_id() && tm_card_product_id();
}

/* -------------------------------------------------------------------------
 * 1. O botão "os dois juntos"
 * ---------------------------------------------------------------------- */

/** Endereço que põe os dois no carrinho. */
function tm_combo_url() {
	return wp_nonce_url( add_query_arg( 'tm_combo', 1, home_url( '/' ) ), 'tm_combo' );
}

/**
 * Põe o livro e o cartão no carrinho e manda a pessoa para lá.
 *
 * Se a pessoa ainda não passou no teste, o cartão não entra — a trava do
 * carrinho barra — então ela é mandada para o teste antes.
 */
function tm_combo_adicionar() {
	if ( empty( $_GET['tm_combo'] ) || ! tm_has_woo() || ! function_exists( 'WC' ) || ! WC()->cart ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	check_admin_referer( 'tm_combo' );

	if ( ! tm_visitor_approved() ) {
		wp_safe_redirect( add_query_arg( 'combo', 1, tm_quiz_url() ) );
		exit;
	}

	foreach ( array( tm_book_id(), tm_card_product_id() ) as $id ) {
		if ( $id && ! tm_ja_no_carrinho( $id ) ) {
			WC()->cart->add_to_cart( $id );
		}
	}

	wp_safe_redirect( wc_get_cart_url() );
	exit;
}
add_action( 'template_redirect', 'tm_combo_adicionar', 5 );

/** Esse produto já está no carrinho? */
function tm_ja_no_carrinho( $product_id ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}

	foreach ( WC()->cart->get_cart() as $item ) {
		if ( (int) ( $item['product_id'] ?? 0 ) === (int) $product_id ) {
			return true;
		}
	}

	return false;
}

/* -------------------------------------------------------------------------
 * 2. O desconto de levar os dois
 * ---------------------------------------------------------------------- */

/**
 * Abate o desconto quando o livro e o cartão estão no mesmo carrinho.
 *
 * É uma taxa negativa, e não um cupom: a pessoa não precisa digitar nada e o
 * desconto some sozinho se ela tirar um dos dois do carrinho.
 */
function tm_combo_desconto() {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}

	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}

	if ( ! tm_combo_ativo() ) {
		return;
	}

	if ( ! tm_ja_no_carrinho( tm_book_id() ) || ! tm_ja_no_carrinho( tm_card_product_id() ) ) {
		return;
	}

	// O abatimento é a diferença entre a soma cheia e o preço fechado dos
	// dois. Se a pessoa levar mais de uma unidade, só o primeiro par entra
	// na promoção — o subtotal maior não aumenta o desconto.
	$abate = min( tm_combo_cheio() - tm_combo_preco(), (float) WC()->cart->get_subtotal() );

	if ( $abate <= 0 ) {
		return;
	}

	WC()->cart->add_fee( __( 'Desconto: livro + UAI Card', 'teste-mineires' ), -1 * $abate, false );
}
add_action( 'woocommerce_cart_calculate_fees', 'tm_combo_desconto' );

/** Quanto o combo economiza, em reais, para escrever na vitrine. */
function tm_combo_economia() {
	return tm_combo_ativo() ? ( tm_combo_cheio() - tm_combo_preco() ) : 0;
}

/**
 * Um preço em texto puro, para caber dentro de uma frase.
 *
 * O wc_price() devolve HTML com espaço rígido; aqui ele vira texto de gente.
 *
 * @param float $valor Em reais.
 * @return string
 */
function tm_preco_simples( $valor ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $valor ) ), ENT_QUOTES, 'UTF-8' );
}

/* -------------------------------------------------------------------------
 * 3. A vitrine
 * ---------------------------------------------------------------------- */

/**
 * Monta uma oferta da vitrine.
 *
 * @param array $oferta chave, produto, título, texto, preço, botão, link, destaque.
 * @return string
 */
/**
 * Os dados do cartão que a vitrine mostra.
 *
 * Quem já passou no teste vê o cartão dele mesmo. Quem ainda não passou vê
 * um de exemplo — é a vitrine, não o documento de ninguém.
 *
 * @return array
 */
function tm_vitrine_cartao_dados() {
	$valor = isset( $_COOKIE['tm_pass'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['tm_pass'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$meu   = $valor ? tm_validate_pass( $valor ) : null;

	if ( $meu && ! empty( $meu->card_number ) ) {
		return tm_card_data( $meu );
	}

	$exemplo = (object) array(
		'id'          => 0,
		'name'        => 'Paulo Araújo',
		'email'       => '',
		'card_number' => tm_format_card_number( 1 ),
		'photo_id'    => (int) tm_opt( 'tm_vitrine_foto', 0 ),
		'emitted_at'  => null,
		'created_at'  => gmdate( 'Y-m-d H:i:s' ),
		'data'        => wp_json_encode( array(
			'nome'          => 'Paulo Araújo',
			'pai'           => 'Luiz',
			'mae'           => 'Arlete',
			'origem_cidade' => 'Recife',
			'origem_uf'     => 'PE',
			'cidade_atual'  => 'Divinópolis',
			'desde'         => '2010',
		) ),
	);

	/**
	 * Permite trocar o cartão de exemplo da vitrine.
	 *
	 * @param array $card Dados já prontos do cartão.
	 */
	return apply_filters( 'tm_vitrine_cartao', tm_card_data( $exemplo ) );
}

/**
 * O cartão desenhado para a vitrine: verso atrás, frente na frente, os dois
 * levemente tortos, como na foto de catálogo que isto substitui.
 *
 * @param bool $miudo Versão menor, para a oferta dos dois juntos.
 * @return string
 */
function tm_vitrine_cartao( $miudo = false ) {
	$card = tm_vitrine_cartao_dados();

	return '<div class="tmv-cartao' . ( $miudo ? ' tmv-cartao--miudo' : '' ) . '">'
		. '<div class="tmv-cartao__verso">'
		. tm_card_frame( tm_card_back( $card, false ), 'fluido', 0, false )
		. '</div><div class="tmv-cartao__frente">'
		. tm_card_frame( tm_card_front( $card, false ), 'fluido', 0, false )
		. '</div></div>';
}

function tm_vitrine_oferta( $oferta ) {
	$produto = $oferta['produto'] ?? null;
	$dupla   = $oferta['dupla'] ?? array();
	$imagem  = '';
	$cartao  = tm_card_product_id();

	if ( $produto ) {
		$imagem = ( (int) $produto->get_id() === (int) $cartao )
			? tm_vitrine_cartao()
			: $produto->get_image( 'medium', array( 'class' => 'tmv-oferta__img' ) );
	}

	// a oferta dos dois juntos não tem produto próprio: mostra os dois
	foreach ( $dupla as $item ) {
		if ( ! $item ) {
			continue;
		}

		$imagem .= ( (int) $item->get_id() === (int) $cartao )
			? tm_vitrine_cartao( true )
			: $item->get_image( 'medium', array( 'class' => 'tmv-oferta__img' ) );
	}

	ob_start();
	?>
	<div class="tmv-oferta<?php echo ! empty( $oferta['destaque'] ) ? ' tmv-oferta--destaque' : ''; ?>">
		<?php if ( ! empty( $oferta['selo'] ) ) : ?>
			<span class="tmv-selo"><?php echo esc_html( $oferta['selo'] ); ?></span>
		<?php endif; ?>

		<?php if ( $imagem ) : ?>
			<div class="tmv-oferta__foto<?php echo $dupla ? ' tmv-oferta__foto--dupla' : ''; ?>">
				<?php echo $imagem; // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
		<?php endif; ?>

		<div class="tmv-oferta__txt">
			<p class="tmv-oferta__nome"><?php echo esc_html( $oferta['titulo'] ); ?></p>
			<p class="tmv-oferta__sub"><?php echo esc_html( $oferta['texto'] ); ?></p>

			<p class="tmv-oferta__preco">
				<?php echo wp_kses_post( $oferta['preco'] ); ?>
			</p>

			<a class="tmv-bt<?php echo ! empty( $oferta['destaque'] ) ? ' tmv-bt--destaque' : ''; ?><?php echo ! empty( $oferta['apagado'] ) ? ' tmv-bt--linha' : ''; ?>"
				href="<?php echo esc_url( $oferta['link'] ); ?>">
				<?php echo esc_html( $oferta['botao'] ); ?>
			</a>

			<?php if ( ! empty( $oferta['nota'] ) ) : ?>
				<p class="tmv-oferta__nota"><?php echo esc_html( $oferta['nota'] ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php

	return ob_get_clean();
}

/**
 * [uai_vitrine] — as três ofertas, lado a lado.
 */
function tm_vitrine_shortcode( $atts ) {
	if ( ! tm_vitrine_pronta() ) {
		return '';
	}

	$atts = shortcode_atts( array(
		'titulo'   => __( 'Escolha o seu', 'teste-mineires' ),
		'subtitulo' => '',
	), $atts, 'uai_vitrine' );

	$livro  = wc_get_product( tm_book_id() );
	$cartao = wc_get_product( tm_card_product_id() );

	if ( ! $livro || ! $cartao ) {
		return '';
	}

	wp_enqueue_style( 'tm-vitrine' );

	$aprovado = tm_visitor_approved();
	$economia = tm_combo_economia();
	$tem_livro = tm_tem_estoque( tm_book_id() );

	/* ---------------------------------------------------------- livro */
	$ofertas = array();

	$ofertas[] = array(
		'produto' => $livro,
		'titulo'  => $livro->get_name(),
		'texto'   => __( 'Mais de 600 expressões do dialeto mais querido do Brasil.', 'teste-mineires' ),
		'preco'   => $livro->get_price_html(),
		'botao'   => $tem_livro ? __( 'Comprar o livro', 'teste-mineires' ) : __( 'Ver o livro', 'teste-mineires' ),
		'link'    => $tem_livro ? $livro->add_to_cart_url() : get_permalink( $livro->get_id() ),
		'nota'    => $tem_livro ? __( 'Envio para todo o Brasil.', 'teste-mineires' ) : __( 'Esgotado no momento.', 'teste-mineires' ),
		'apagado' => ! $tem_livro,
	);

	/* --------------------------------------------------------- cartão */
	$ofertas[] = array(
		'produto' => $cartao,
		'titulo'  => $cartao->get_name(),
		'texto'   => __( 'A sua carteira de mineiro, impressa com o seu nome e a sua foto.', 'teste-mineires' ),
		'preco'   => $cartao->get_price_html(),
		'botao'   => $aprovado
			? __( 'Pegar o meu cartão', 'teste-mineires' )
			: __( 'Fazer o teste', 'teste-mineires' ),
		'link'    => $aprovado ? $cartao->add_to_cart_url() : tm_quiz_url(),
		'nota'    => $aprovado
			? __( 'Você já passou no teste.', 'teste-mineires' )
			: sprintf(
				/* translators: 1: perguntas, 2: acertos */
				__( 'Para quem acertar %2$d de %1$d no teste.', 'teste-mineires' ),
				(int) tm_total_questions(),
				(int) tm_pass_mark()
			),
	);

	/* ----------------------------------------------------------- os dois */
	if ( tm_combo_ativo() ) {
		$preco = '<span class="tmv-de">' . wp_kses_post( wc_price( tm_combo_cheio() ) ) . '</span> '
			. '<strong>' . wp_kses_post( wc_price( tm_combo_preco() ) ) . '</strong>';

		$ofertas[] = array(
			'produto'  => null,
			'dupla'    => array( $livro, $cartao ),
			'destaque' => true,
			'selo'     => sprintf(
				/* translators: %s: quanto economiza */
				__( 'economize %s', 'teste-mineires' ),
				tm_preco_simples( $economia )
			),
			'titulo'   => __( 'Os dois juntos', 'teste-mineires' ),
			'texto'    => __( 'O livro e o UAI Card no mesmo pedido, com desconto e um frete só.', 'teste-mineires' ),
			'preco'    => $preco,
			'botao'    => $aprovado
				? __( 'Quero os dois', 'teste-mineires' )
				: __( 'Fazer o teste', 'teste-mineires' ),
			'link'     => $aprovado ? tm_combo_url() : add_query_arg( 'combo', 1, tm_quiz_url() ),
			'nota'     => $aprovado ? '' : __( 'O cartão exige o teste; o livro vai junto depois.', 'teste-mineires' ),
		);
	}

	wp_enqueue_style( 'tm-card' );

	ob_start();
	?>
	<section class="tmv">
		<?php echo tm_card_bg_defs_once(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
		<?php if ( $atts['titulo'] ) : ?>
			<h2 class="tmv__titulo"><?php echo esc_html( $atts['titulo'] ); ?></h2>
		<?php endif; ?>

		<?php if ( $atts['subtitulo'] ) : ?>
			<p class="tmv__sub"><?php echo esc_html( $atts['subtitulo'] ); ?></p>
		<?php endif; ?>

		<div class="tmv__grade">
			<?php foreach ( $ofertas as $oferta ) : ?>
				<?php echo tm_vitrine_oferta( $oferta ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			<?php endforeach; ?>
		</div>
	</section>
	<?php

	return apply_filters( 'tm_vitrine_saida', ob_get_clean() );
}
add_shortcode( 'uai_vitrine', 'tm_vitrine_shortcode' );
add_filter( 'tm_vitrine_saida', 'tm_vitrine_marcar' );

/* -------------------------------------------------------------------------
 * 4. Entrar sozinha na home
 * ---------------------------------------------------------------------- */

/**
 * Onde a vitrine entra sozinha: '' (lugar nenhum), 'depois' ou 'antes'.
 *
 * Lido direto do get_option, e não pelo tm_opt: aqui o vazio é uma escolha
 * de verdade — "não aparecer" —, e o tm_opt trocaria esse vazio pelo padrão,
 * fazendo a vitrine voltar sozinha depois de você desligar.
 */
function tm_vitrine_na_home() {
	$onde = (string) get_option( 'tm_vitrine_home', 'depois' );

	return in_array( $onde, array( 'antes', 'depois' ), true ) ? $onde : '';
}

/**
 * A vitrine já saiu nesta página? Evita que apareça duas vezes.
 *
 * Mora num global, e não num estático, para poder ser zerada — o que o
 * teste automatizado precisa fazer entre um cenário e outro.
 */
function tm_vitrine_ja_saiu( $marcar = false ) {
	if ( $marcar ) {
		$GLOBALS['tm_vitrine_saiu'] = true;
	}

	return ! empty( $GLOBALS['tm_vitrine_saiu'] );
}

/** O atalho foi usado à mão: a automática se cala. */
function tm_vitrine_marcar( $saida ) {
	tm_vitrine_ja_saiu( true );

	return $saida;
}

/**
 * Caminho 1: dentro do conteúdo da home.
 *
 * Funciona quando a home é uma página comum, escrita no editor. Temas que
 * montam a home por template próprio não passam por aqui — para esses existe
 * o caminho 2.
 *
 * @param string $conteudo O que o tema ia mostrar.
 * @return string
 */
function tm_vitrine_home( $conteudo ) {
	$onde = tm_vitrine_na_home();

	if ( ! $onde || ! is_front_page() || ! in_the_loop() || ! is_main_query() ) {
		return $conteudo;
	}

	if ( tm_vitrine_ja_saiu() || has_shortcode( $conteudo, 'uai_vitrine' ) ) {
		return $conteudo;
	}

	$vitrine = tm_vitrine_shortcode( array() );

	if ( '' === $vitrine ) {
		return $conteudo;
	}

	tm_vitrine_ja_saiu( true );

	return ( 'antes' === $onde ) ? ( $vitrine . $conteudo ) : ( $conteudo . $vitrine );
}
add_filter( 'the_content', 'tm_vitrine_home', 25 );

/**
 * Caminho 2: no tema Livro Único, logo abaixo da capa do livro.
 *
 * A home desse tema é montada por front-page.php, que chama a capa, depois
 * o conteúdo da página (só se houver texto) e depois a seção do autor. Com a
 * home sem texto, o the_content nunca roda — por isso o caminho 1 não pega
 * ali.
 *
 * O WordPress dispara "get_template_part_{slug}" antes de carregar cada
 * pedaço de template. Pendurando nesse gancho, a vitrine entra exatamente
 * entre a capa e o "sobre o autor", sem precisar editar o tema — e portanto
 * sem se perder quando o tema for atualizado.
 */
function tm_vitrine_antes_do_autor() {
	if ( ! tm_vitrine_na_home() || ! is_front_page() || tm_vitrine_ja_saiu() ) {
		return;
	}

	$vitrine = tm_vitrine_shortcode( array() );

	if ( '' === $vitrine ) {
		return;
	}

	tm_vitrine_ja_saiu( true );

	// as classes são as do próprio tema: a vitrine herda largura e respiro
	echo '<section class="lu-section tmv-secao"><div class="lu-wrap">'
		. $vitrine // phpcs:ignore WordPress.Security.EscapingOutput
		. '</div></section>';
}
add_action( 'get_template_part_template-parts/author', 'tm_vitrine_antes_do_autor' );

/**
 * Caminho 3: logo antes do rodapé.
 *
 * Rede de segurança para qualquer outro tema ou construtor de página que não
 * passe pelos dois caminhos acima. O get_footer dispara no fim do template,
 * depois de todo o conteúdo e antes do rodapé — é o gancho que existe em
 * praticamente todo tema.
 */
function tm_vitrine_antes_rodape() {
	if ( ! tm_vitrine_na_home() || ! is_front_page() || tm_vitrine_ja_saiu() ) {
		return;
	}

	$vitrine = tm_vitrine_shortcode( array() );

	if ( '' === $vitrine ) {
		return;
	}

	tm_vitrine_ja_saiu( true );

	// fora do container do tema: a faixa cria o seu próprio respiro
	echo '<div class="tmv-faixa">' . $vitrine . '</div>'; // phpcs:ignore WordPress.Security.EscapingOutput
}
add_action( 'get_footer', 'tm_vitrine_antes_rodape', 5 );

/** O CSS da vitrine. */
function tm_vitrine_css() {
	wp_register_style( 'tm-vitrine', TM_URL . 'assets/vitrine.css', array(), TM_VERSION );
}
add_action( 'wp_enqueue_scripts', 'tm_vitrine_css', 5 );
