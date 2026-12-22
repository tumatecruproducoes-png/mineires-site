<?php
/**
 * O funil de vendas: da primeira visita até o cartão pago.
 *
 *   página de entrada → prova → aprovado → oferta dos dois juntos
 *   → carrinho → pedido → agradecimento
 *
 * Este arquivo cuida de três coisas: saber de onde a pessoa veio (e contar
 * as etapas), montar as telas que faltavam (entrada, oferta depois da prova,
 * carrinho e agradecimento) e mostrar o funil no painel.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. De onde a pessoa veio
 * ---------------------------------------------------------------------- */

/**
 * Lê a origem de uma visita: UTM no endereço (anúncio, bio do Instagram) ou,
 * na falta, o site de onde ela clicou.
 *
 * @param array  $get      O $_GET.
 * @param string $referer  O cabeçalho Referer.
 * @param string $meu_host O endereço do próprio site (clique interno não conta).
 * @return array|null source, medium, campaign — ou null se não há o que gravar.
 */
function tm_funil_classificar( $get, $referer, $meu_host ) {
	$limpa = static function ( $v ) {
		return substr( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ), 0, 40 );
	};

	if ( ! empty( $get['utm_source'] ) ) {
		return array(
			'source'   => $limpa( $get['utm_source'] ) ? $limpa( $get['utm_source'] ) : 'direto',
			'medium'   => $limpa( isset( $get['utm_medium'] ) ? $get['utm_medium'] : '' ),
			'campaign' => $limpa( isset( $get['utm_campaign'] ) ? $get['utm_campaign'] : '' ),
			'forte'    => true,
		);
	}

	$host = strtolower( (string) wp_parse_url( (string) $referer, PHP_URL_HOST ) );

	if ( '' === $host || $host === strtolower( $meu_host ) || substr( $host, -strlen( $meu_host ) - 1 ) === '.' . strtolower( $meu_host ) ) {
		return null;
	}

	$conhecidos = array(
		'instagram' => 'instagram',
		'facebook'  => 'facebook',
		'fb.com'    => 'facebook',
		'google'    => 'google',
		'bing'      => 'bing',
		'whatsapp'  => 'whatsapp',
		'wa.me'     => 'whatsapp',
		't.co'      => 'x',
		'twitter'   => 'x',
		'tiktok'    => 'tiktok',
		'youtube'   => 'youtube',
		'youtu.be'  => 'youtube',
	);

	$origem = $limpa( str_replace( '.', '-', preg_replace( '/^www\./', '', $host ) ) );

	foreach ( $conhecidos as $trecho => $nome ) {
		if ( false !== strpos( $host, $trecho ) ) {
			$origem = $nome;
			break;
		}
	}

	return array( 'source' => $origem, 'medium' => 'referencia', 'campaign' => '', 'forte' => false );
}

/** Quebra o valor do cookie "origem|meio|campanha". */
function tm_funil_ler_cookie( $valor ) {
	$p = explode( '|', (string) $valor );

	return array(
		'source'   => isset( $p[0] ) && '' !== $p[0] ? $p[0] : 'direto',
		'medium'   => isset( $p[1] ) ? $p[1] : '',
		'campaign' => isset( $p[2] ) ? $p[2] : '',
	);
}

/** A origem desta pessoa. */
function tm_funil_origem() {
	$valor = isset( $_COOKIE['tm_src'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['tm_src'] ) ) : '';

	return tm_funil_ler_cookie( $valor );
}

/** Código anônimo do visitante, só para não contar a mesma pessoa duas vezes. */
function tm_funil_visitante() {
	$v = isset( $_COOKIE['tm_vid'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_COOKIE['tm_vid'] ) ) : '';

	if ( 32 === strlen( $v ) ) {
		return $v;
	}

	// Sem cookie (ou ainda não gravado): o IP dá um código estável o bastante para o dia.
	return md5( tm_ip() . ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '' ) ); // phpcs:ignore WordPress.Security
}

/** Nome da tabela de eventos. */
function tm_events_table() {
	global $wpdb;
	return $wpdb->prefix . 'tm_events';
}

/**
 * Anota uma etapa do funil. A mesma pessoa só conta uma vez por dia em cada
 * etapa: atualizar a página não infla o número.
 *
 * @param string $tipo visita | carrinho | combo.
 */
function tm_funil_registrar( $tipo ) {
	global $wpdb;

	$vid   = tm_funil_visitante();
	$chave = 'tm_ev_' . substr( md5( $tipo . $vid . gmdate( 'Ymd' ) ), 0, 24 );

	if ( get_transient( $chave ) ) {
		return;
	}

	set_transient( $chave, 1, DAY_IN_SECONDS );

	$o = tm_funil_origem();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->insert( tm_events_table(), array(
		'visitor'    => $vid,
		'event'      => substr( $tipo, 0, 20 ),
		'source'     => $o['source'],
		'medium'     => $o['medium'],
		'campaign'   => $o['campaign'],
		'created_at' => gmdate( 'Y-m-d H:i:s' ),
	) );
}

/** Grava os cookies de origem e conta a visita na página de entrada. */
function tm_funil_capturar() {
	if ( is_admin() || wp_doing_ajax() || headers_sent() ) {
		return;
	}

	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
	$achou = tm_funil_classificar( $_GET, $ref, $host ); // phpcs:ignore WordPress.Security.NonceVerification

	$opcoes = array(
		'path'     => COOKIEPATH ? COOKIEPATH : '/',
		'domain'   => COOKIE_DOMAIN,
		'secure'   => is_ssl(),
		'httponly' => true,
		'samesite' => 'Lax',
	);

	// A primeira origem vale 30 dias; um anúncio novo (UTM) a substitui.
	if ( $achou && ( ! empty( $achou['forte'] ) || empty( $_COOKIE['tm_src'] ) ) ) {
		$valor = $achou['source'] . '|' . $achou['medium'] . '|' . $achou['campaign'];

		setcookie( 'tm_src', $valor, array_merge( $opcoes, array( 'expires' => time() + 30 * DAY_IN_SECONDS ) ) );
		$_COOKIE['tm_src'] = $valor;
	}

	if ( tm_is_landing_page() ) {
		if ( empty( $_COOKIE['tm_vid'] ) ) {
			$vid = bin2hex( random_bytes( 16 ) );

			setcookie( 'tm_vid', $vid, array_merge( $opcoes, array( 'expires' => time() + 90 * DAY_IN_SECONDS ) ) );
			$_COOKIE['tm_vid'] = $vid;
		}

		tm_funil_registrar( 'visita' );
	}
}
add_action( 'template_redirect', 'tm_funil_capturar', 1 );

/** A origem acompanha a pessoa até o cadastro (quem fez a prova veio de onde?). */
function tm_funil_origem_texto() {
	$o = tm_funil_origem();

	return $o['source'];
}

/** O cartão foi para o carrinho. */
function tm_funil_carrinho( $chave, $product_id ) {
	if ( (int) $product_id === (int) tm_product_id() && tm_product_id() ) {
		tm_funil_registrar( 'carrinho' );
	}
}
add_action( 'woocommerce_add_to_cart', 'tm_funil_carrinho', 10, 2 );

/* -------------------------------------------------------------------------
 * 2. A página de entrada
 * ---------------------------------------------------------------------- */

/** ID da página de entrada. */
function tm_landing_id() {
	return (int) tm_opt( 'tm_landing_id', 0 );
}

/** Endereço da página de entrada — é este que vai nos anúncios e na bio. */
function tm_landing_url() {
	$id = tm_landing_id();

	if ( $id && 'publish' === get_post_status( $id ) ) {
		return get_permalink( $id );
	}

	return home_url( '/cartao-mineiro/' );
}

/** Estamos na página de entrada? */
function tm_is_landing_page() {
	$id = tm_landing_id();

	return $id && is_page( $id );
}

/** Quantos já passaram na prova — só aparece quando o número é de se orgulhar. */
function tm_funil_aprovados() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT email) FROM ' . tm_table() . ' WHERE passed = 1' );
}

function tm_landing_assets() {
	$esta = tm_is_landing_page();

	if ( ! $esta && ! ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) && ! ( function_exists( 'is_cart' ) && is_cart() ) ) {
		return;
	}

	wp_enqueue_style( 'tm-landing', TM_URL . 'assets/landing.css', array( 'tm-card' ), TM_VERSION );
}
add_action( 'wp_enqueue_scripts', 'tm_landing_assets', 20 );

/**
 * [uai_card_landing] — a página de entrada do funil.
 *
 * O que ela faz: explicar em dez segundos o que é, mostrar o cartão, dizer
 * quanto custa e levar para a prova. Nada de texto de mais.
 */
function tm_landing_shortcode() {
	wp_enqueue_style( 'tm-card' );

	$quiz     = tm_quiz_url();
	$total    = tm_total_questions();
	$minimo   = tm_pass_mark();
	$segundos = tm_seconds_per_question();
	$horas    = tm_retry_hours();
	$anos     = max( 1, (int) tm_opt( 'tm_card_years', 2 ) );

	$cartao = ( tm_has_woo() && tm_card_product_id() ) ? wc_get_product( tm_card_product_id() ) : null;
	$livro  = ( tm_has_woo() && tm_book_id() ) ? wc_get_product( tm_book_id() ) : null;
	$preco  = $cartao ? wp_strip_all_tags( wc_price( (float) $cartao->get_price() ) ) : '';
	$combo  = function_exists( 'tm_combo_ativo' ) && tm_has_woo() && tm_combo_ativo();
	$passou = tm_funil_aprovados();

	ob_start();
	?>
	<div class="tml">
		<section class="tml-hero">
			<div class="tml-hero__txt">
				<p class="tml-kicker"><?php esc_html_e( 'Secretaria de Imigração de Minas Gerais', 'teste-mineires' ); ?></p>
				<h1><?php esc_html_e( 'Cê é mineiro? Então prova.', 'teste-mineires' ); ?></h1>
				<p class="tml-lead">
					<?php esc_html_e( 'Passe na prova de mineiridade e tire a sua Carteira de Identidade Mineira, impressa com o seu nome e a sua foto e entregue na sua casa.', 'teste-mineires' ); ?>
				</p>
				<p class="tml-acao">
					<a class="tml-bt" href="<?php echo esc_url( $quiz ); ?>"><?php esc_html_e( 'Fazer a prova agora', 'teste-mineires' ); ?></a>
				</p>
				<ul class="tml-fatos">
					<li><strong><?php echo esc_html( $total ); ?></strong> <?php esc_html_e( 'perguntas', 'teste-mineires' ); ?></li>
					<li><strong><?php echo esc_html( $segundos ); ?>s</strong> <?php esc_html_e( 'cada uma', 'teste-mineires' ); ?></li>
					<li><strong><?php echo esc_html( $minimo ); ?></strong> <?php esc_html_e( 'acertos para passar', 'teste-mineires' ); ?></li>
				</ul>
			</div>
			<div class="tml-hero__cartao">
				<?php echo tm_vitrine_cartao(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
		</section>

		<section class="tml-passos">
			<h2><?php esc_html_e( 'Como funciona', 'teste-mineires' ); ?></h2>
			<ol>
				<li>
					<span>1</span>
					<h3><?php esc_html_e( 'Faça o cadastro e a prova', 'teste-mineires' ); ?></h3>
					<p><?php esc_html_e( 'Conte quem você é, mande uma foto e responda às perguntas. Levam poucos minutos.', 'teste-mineires' ); ?></p>
				</li>
				<li>
					<span>2</span>
					<h3><?php esc_html_e( 'Passou? O cartão é liberado', 'teste-mineires' ); ?></h3>
					<p><?php esc_html_e( 'Cadastro deferido na hora, com o seu número de usuário. Mandamos um link no seu e-mail também.', 'teste-mineires' ); ?></p>
				</li>
				<li>
					<span>3</span>
					<h3><?php esc_html_e( 'Receba em casa', 'teste-mineires' ); ?></h3>
					<p><?php esc_html_e( 'A carteira é impressa e plastificada, do tamanho de um RG, e chega no seu endereço.', 'teste-mineires' ); ?></p>
				</li>
			</ol>
		</section>

		<?php if ( $cartao ) : ?>
		<section class="tml-oferta">
			<h2><?php esc_html_e( 'O que você recebe', 'teste-mineires' ); ?></h2>
			<div class="tml-oferta__linha">
				<div class="tml-oferta__item">
					<h3><?php esc_html_e( 'Carteira de Identidade Mineira', 'teste-mineires' ); ?></h3>
					<p class="tml-preco"><?php echo esc_html( $preco ); ?></p>
					<p><?php echo esc_html( sprintf( /* translators: %d: anos */ _n( 'Impressa e plastificada, válida por %d ano. O frete é calculado no pedido.', 'Impressa e plastificada, válida por %d anos. O frete é calculado no pedido.', $anos, 'teste-mineires' ), $anos ) ); ?></p>
				</div>
				<?php if ( $combo && $livro ) : ?>
				<div class="tml-oferta__item tml-oferta__item--destaque">
					<span class="tml-selo"><?php echo esc_html( sprintf( /* translators: %s: valor da economia */ __( 'Economize %s', 'teste-mineires' ), tm_preco_simples( tm_combo_economia() ) ) ); ?></span>
					<h3><?php echo esc_html( sprintf( /* translators: %s: livro */ __( 'A carteira + %s', 'teste-mineires' ), $livro->get_name() ) ); ?></h3>
					<p class="tml-preco"><?php echo esc_html( wp_strip_all_tags( wc_price( tm_combo_preco() ) ) ); ?></p>
					<p>
						<?php esc_html_e( 'Os dois no mesmo pedido, com um frete só. A oferta aparece logo que você passar na prova.', 'teste-mineires' ); ?>
					</p>
				</div>
				<?php endif; ?>
			</div>
		</section>
		<?php endif; ?>

		<?php if ( $passou >= 30 ) : ?>
		<p class="tml-prova">
			<?php
			echo esc_html( sprintf(
				/* translators: %s: quantidade */
				__( '%s mineiros já passaram na prova.', 'teste-mineires' ),
				number_format( $passou, 0, ',', '.' )
			) );
			?>
		</p>
		<?php endif; ?>

		<section class="tml-faq">
			<h2><?php esc_html_e( 'Perguntas', 'teste-mineires' ); ?></h2>

			<details>
				<summary><?php esc_html_e( 'Isso vale como documento?', 'teste-mineires' ); ?></summary>
				<p><?php esc_html_e( 'Não. O UAI Card é um documento afetivo, uma brincadeira de mineiro para mineiro. Não substitui RG, CNH nem qualquer documento oficial.', 'teste-mineires' ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'Quem pode pedir?', 'teste-mineires' ); ?></summary>
				<p><?php esc_html_e( 'Quem mora em Minas há mais de cinco anos e passa na prova.', 'teste-mineires' ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'E se eu não passar?', 'teste-mineires' ); ?></summary>
				<p>
					<?php
					echo esc_html( $horas
						? sprintf( /* translators: %d: horas */ __( 'Você pode tentar de novo depois de %d horas. As perguntas são sorteadas, então a prova muda a cada tentativa.', 'teste-mineires' ), $horas )
						: __( 'Você pode tentar de novo na hora. As perguntas são sorteadas, então a prova muda a cada tentativa.', 'teste-mineires' )
					);
					?>
				</p>
			</details>
			<details>
				<summary><?php esc_html_e( 'Quanto tempo tenho para pedir depois de passar?', 'teste-mineires' ); ?></summary>
				<p><?php echo esc_html( sprintf( /* translators: %d: dias */ __( 'A aprovação vale por %d dias. Depois disso é preciso fazer a prova de novo.', 'teste-mineires' ), tm_valid_days() ) ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'Como a carteira chega?', 'teste-mineires' ); ?></summary>
				<p><?php esc_html_e( 'Impressa, plastificada e enviada pelo correio para o endereço do pedido.', 'teste-mineires' ); ?></p>
			</details>
		</section>

		<section class="tml-fim">
			<h2><?php esc_html_e( 'Bora ver se cê é mineiro de verdade?', 'teste-mineires' ); ?></h2>
			<p><a class="tml-bt" href="<?php echo esc_url( $quiz ); ?>"><?php esc_html_e( 'Fazer a prova agora', 'teste-mineires' ); ?></a></p>
		</section>
	</div>
	<?php

	return ob_get_clean();
}
add_shortcode( 'uai_card_landing', 'tm_landing_shortcode' );

/**
 * Descrição das páginas do cartão no Google e no WhatsApp.
 *
 * O texto delas vem de atalho, então o tema não teria o que ler.
 */
function tm_seo_descricao( $descricao ) {
	if ( tm_is_landing_page() || tm_is_quiz_page() ) {
		return sprintf(
			/* translators: 1: perguntas, 2: acertos */
			__( 'Cê é mineiro? Então prova. Acerte %2$d de %1$d perguntas sobre Minas e receba em casa a sua Carteira de Identidade Mineira, com seu nome e sua foto.', 'teste-mineires' ),
			tm_total_questions(),
			tm_pass_mark()
		);
	}

	return $descricao;
}
add_filter( 'lu_seo_descricao', 'tm_seo_descricao' );

/* -------------------------------------------------------------------------
 * 3. Depois da prova: a oferta dos dois juntos
 * ---------------------------------------------------------------------- */

/** Texto de preço, sem HTML. */
function tm_funil_preco_texto( $valor ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( (float) $valor ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * O que a tela de "aprovado" mostra além do botão do cartão: a oferta dos
 * dois juntos, se estiver valendo.
 *
 * @return array|null
 */
function tm_funil_oferta_aprovado() {
	if ( ! tm_has_woo() || ! function_exists( 'tm_combo_ativo' ) || ! tm_combo_ativo() ) {
		return null;
	}

	return array(
		'url'     => tm_combo_url(),
		'preco'   => tm_funil_preco_texto( tm_combo_preco() ),
		'economia' => tm_funil_preco_texto( tm_combo_cheio() - tm_combo_preco() ),
	);
}

/** Link do livro, para quem não passou: reprovar não precisa ser o fim da visita. */
function tm_funil_livro_url() {
	if ( ! tm_has_woo() || ! tm_book_id() ) {
		return '';
	}

	return (string) get_permalink( tm_book_id() );
}

/* -------------------------------------------------------------------------
 * 4. No carrinho e no agradecimento
 * ---------------------------------------------------------------------- */

/** Quem tem o cartão no carrinho e não o livro vê a oferta dos dois. */
function tm_funil_upsell_carrinho() {
	if ( ! tm_has_woo() || ! function_exists( 'tm_combo_ativo' ) || ! tm_combo_ativo() ) {
		return;
	}

	if ( ! tm_ja_no_carrinho( tm_card_product_id() ) || tm_ja_no_carrinho( tm_book_id() ) ) {
		return;
	}

	$livro = wc_get_product( tm_book_id() );

	if ( ! $livro ) {
		return;
	}

	$link = add_query_arg( 'add-to-cart', tm_book_id(), wc_get_cart_url() );
	?>
	<div class="tml-upsell">
		<div class="tml-upsell__img"><?php echo $livro->get_image( 'thumbnail' ); // phpcs:ignore WordPress.Security.EscapingOutput ?></div>
		<div class="tml-upsell__txt">
			<strong><?php esc_html_e( 'Falta o livro!', 'teste-mineires' ); ?></strong>
			<span>
				<?php
				echo esc_html( sprintf(
					/* translators: 1: livro, 2: preço fechado, 3: economia */
					__( 'Leve o %1$s junto: os dois por %2$s, com frete único. Você economiza %3$s.', 'teste-mineires' ),
					$livro->get_name(),
					tm_funil_preco_texto( tm_combo_preco() ),
					tm_funil_preco_texto( tm_combo_cheio() - tm_combo_preco() )
				) );
				?>
			</span>
		</div>
		<a class="tml-bt tml-bt--pequeno" href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Adicionar o livro', 'teste-mineires' ); ?></a>
	</div>
	<?php
}
add_action( 'woocommerce_before_cart_totals', 'tm_funil_upsell_carrinho' );

/** O link do "compartilhar": a pessoa mostra o cartão e o funil recomeça. */
function tm_funil_compartilhar_url() {
	$texto = sprintf(
		/* translators: 1: nome do site, 2: endereço */
		__( 'Passei na prova de mineiridade e tirei o meu UAI Card! Será que você é mineiro de verdade? %s', 'teste-mineires' ),
		tm_landing_url()
	);

	return 'https://wa.me/?text=' . rawurlencode( $texto );
}

/** Agradecimento: mostra o cartão do pedido e convida a divulgar. */
function tm_funil_agradecimento( $order_id ) {
	$a = tm_attempt_by_order( $order_id );

	if ( ! $a || (int) $a->passed !== 1 ) {
		return;
	}

	wp_enqueue_style( 'tm-card' );

	$card   = tm_card_data( $a );
	$insta  = ltrim( trim( (string) tm_opt( 'tm_instagram', '' ) ), '@' );
	$insta  = preg_replace( '/[^A-Za-z0-9_.]/', '', $insta );
	?>
	<section class="tml-obrigado">
		<h2><?php esc_html_e( 'Seu UAI Card está a caminho!', 'teste-mineires' ); ?></h2>
		<p><?php esc_html_e( 'Recebemos o pedido. Assim que o pagamento é confirmado, a carteira é impressa com estes dados e enviada para o seu endereço.', 'teste-mineires' ); ?></p>

		<?php echo tm_card_bg_defs_once(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
		<div class="tml-obrigado__par">
			<?php echo tm_card_frame( tm_card_front( $card, false ), 'fluido', 0, false ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			<?php echo tm_card_frame( tm_card_back( $card, false ), 'fluido', 0, false ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
		</div>

		<p>
			<?php
			echo esc_html( $insta
				? sprintf( /* translators: %s: perfil */ __( 'Mostre que você é mineiro de verdade: mande para os amigos ou marque @%s nas redes.', 'teste-mineires' ), $insta )
				: __( 'Mostre que você é mineiro de verdade: mande para os amigos.', 'teste-mineires' )
			);
			?>
		</p>
		<p><a class="tml-bt tml-bt--pequeno" href="<?php echo esc_url( tm_funil_compartilhar_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Chamar um amigo no WhatsApp', 'teste-mineires' ); ?></a></p>
	</section>
	<?php
}
add_action( 'woocommerce_thankyou', 'tm_funil_agradecimento', 5 );

/* -------------------------------------------------------------------------
 * 5. A conta do funil
 * ---------------------------------------------------------------------- */

/** As etapas, na ordem. */
function tm_funil_etapas() {
	return array(
		'visita'    => __( 'Visitaram a página de entrada', 'teste-mineires' ),
		'comecou'   => __( 'Começaram a prova', 'teste-mineires' ),
		'terminou'  => __( 'Terminaram a prova', 'teste-mineires' ),
		'passou'    => __( 'Passaram', 'teste-mineires' ),
		'carrinho'  => __( 'Puseram o cartão no carrinho', 'teste-mineires' ),
		'pedido'    => __( 'Fecharam o pedido', 'teste-mineires' ),
		'pagou'     => __( 'Pagaram', 'teste-mineires' ),
	);
}

/**
 * Soma o funil, no total e por origem.
 *
 * @param object[] $eventos   event, source, n.
 * @param object[] $tentativas source, passed, finished_at, used_order, emitted_at.
 * @return array total => etapa => n; origens => origem => etapa => n.
 */
function tm_funil_compute( $eventos, $tentativas ) {
	$zero   = array_fill_keys( array_keys( tm_funil_etapas() ), 0 );
	$total  = $zero;
	$origem = array();

	$soma = static function ( $fonte, $etapa, $n ) use ( &$total, &$origem, $zero ) {
		$fonte = '' === (string) $fonte ? 'direto' : (string) $fonte;

		if ( ! isset( $origem[ $fonte ] ) ) {
			$origem[ $fonte ] = $zero;
		}

		$total[ $etapa ]          += $n;
		$origem[ $fonte ][ $etapa ] += $n;
	};

	$mapa = array( 'visita' => 'visita', 'carrinho' => 'carrinho' );

	foreach ( (array) $eventos as $e ) {
		if ( isset( $mapa[ $e->event ] ) ) {
			$soma( $e->source, $mapa[ $e->event ], (int) $e->n );
		}
	}

	foreach ( (array) $tentativas as $t ) {
		$soma( $t->source, 'comecou', 1 );

		if ( ! empty( $t->finished_at ) ) {
			$soma( $t->source, 'terminou', 1 );

			if ( (int) $t->passed === 1 ) {
				$soma( $t->source, 'passou', 1 );

				if ( (int) $t->used_order > 0 ) {
					$soma( $t->source, 'pedido', 1 );
				}

				if ( ! empty( $t->emitted_at ) ) {
					$soma( $t->source, 'pagou', 1 );
				}
			}
		}
	}

	uasort( $origem, static function ( $a, $b ) {
		return array( $b['comecou'] + $b['visita'], $b['pagou'] ) <=> array( $a['comecou'] + $a['visita'], $a['pagou'] );
	} );

	return array( 'total' => $total, 'origens' => $origem );
}

/**
 * Onde o funil mais perde gente — e o que fazer a respeito.
 *
 * @param array $total Etapa => n.
 * @return array|null de, para, perda (0–100), dica.
 */
function tm_funil_gargalo( $total ) {
	$etapas = array_keys( tm_funil_etapas() );
	$pior   = null;

	for ( $i = 1; $i < count( $etapas ); $i++ ) {
		$de   = $etapas[ $i - 1 ];
		$para = $etapas[ $i ];

		// o carrinho não vem só de quem passou nesta contagem; ignora saltos sem base
		if ( $total[ $de ] < 10 ) {
			continue;
		}

		$perda = 100 - min( 100, $total[ $para ] * 100 / $total[ $de ] );

		if ( ! $pior || $perda > $pior['perda'] ) {
			$pior = array( 'de' => $de, 'para' => $para, 'perda' => $perda );
		}
	}

	if ( ! $pior ) {
		return null;
	}

	$dicas = array(
		'visita>comecou'    => __( 'Muita gente vê a página e não começa a prova. Teste um título e um botão mais chamativos, ou mostre o cartão maior logo no topo.', 'teste-mineires' ),
		'comecou>terminou'  => __( 'Quem começa não termina. Vale conferir se o cadastro está longo demais, se o tempo por pergunta está curto ou se alguma pergunta trava a prova.', 'teste-mineires' ),
		'terminou>passou'   => __( 'Muita gente reprova. Olhe as perguntas que mais derrubam em Estatísticas: talvez o mínimo de acertos esteja alto ou alguma pergunta esteja confusa.', 'teste-mineires' ),
		'passou>carrinho'   => __( 'Quem passa não pede o cartão. Use o lembrete por e-mail em Estatísticas e confira se a tela de aprovado deixa o botão claro.', 'teste-mineires' ),
		'carrinho>pedido'   => __( 'O cartão vai ao carrinho e o pedido não fecha. Confira o frete (Melhor Envio), as formas de pagamento e o tamanho do checkout.', 'teste-mineires' ),
		'pedido>pagou'      => __( 'O pedido é feito e não é pago. Pix e boleto sem pagamento costumam ficar aqui: um lembrete de pagamento ajuda.', 'teste-mineires' ),
	);

	$pior['dica'] = isset( $dicas[ $pior['de'] . '>' . $pior['para'] ] ) ? $dicas[ $pior['de'] . '>' . $pior['para'] ] : '';

	return $pior;
}

/* -------------------------------------------------------------------------
 * 6. A tela do funil no painel
 * ---------------------------------------------------------------------- */

function tm_funil_menu() {
	add_submenu_page(
		'edit.php?post_type=tm_question',
		__( 'Funil de vendas', 'teste-mineires' ),
		__( 'Funil', 'teste-mineires' ),
		'manage_options',
		'tm-funil',
		'tm_funil_page'
	);
}
add_action( 'admin_menu', 'tm_funil_menu', 13 );

function tm_funil_page() {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$periodos = tm_stats_periodos();
	$escolha  = isset( $_GET['periodo'] ) ? sanitize_key( wp_unslash( $_GET['periodo'] ) ) : '30'; // phpcs:ignore WordPress.Security.NonceVerification

	if ( ! isset( $periodos[ $escolha ] ) ) {
		$escolha = '30';
	}

	$dias   = (int) $periodos[ $escolha ]['dias'];
	$tz     = wp_timezone();
	$desde  = '';

	if ( $dias > 0 ) {
		$ini = new DateTime( '@' . time() );
		$ini->setTimezone( $tz );
		$ini->setTime( 0, 0, 0 );
		$ini->modify( '-' . ( $dias - 1 ) . ' day' );
		$ini->setTimezone( new DateTimeZone( 'UTC' ) );
		$desde = $ini->format( 'Y-m-d H:i:s' );
	}

	$onde_e = $desde ? $wpdb->prepare( ' WHERE created_at >= %s', $desde ) : '';
	$onde_t = $desde ? $wpdb->prepare( ' WHERE COALESCE(started_at, finished_at) >= %s', $desde ) : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$eventos = $wpdb->get_results( 'SELECT event, source, COUNT(*) AS n FROM ' . tm_events_table() . $onde_e . ' GROUP BY event, source' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$tent = $wpdb->get_results( 'SELECT source, passed, finished_at, used_order, emitted_at FROM ' . tm_table() . $onde_t );

	$f       = tm_funil_compute( $eventos, $tent );
	$etapas  = tm_funil_etapas();
	$total   = $f['total'];
	$base    = max( 1, $total['visita'] ? $total['visita'] : $total['comecou'] );
	$gargalo = tm_funil_gargalo( $total );
	$prev    = null;
	?>
	<style>
		.tm-fn{max-width:1100px}
		.tm-fn-filtro{display:flex;gap:6px;margin:14px 0 18px;flex-wrap:wrap}
		.tm-fn-filtro a{padding:6px 14px;border:1px solid #c3c4c7;border-radius:999px;background:#fff;text-decoration:none;color:#1d2327}
		.tm-fn-filtro a.on{background:#7d2436;border-color:#7d2436;color:#fff}
		.tm-fn-caixa{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 18px;margin-bottom:18px}
		.tm-fn-caixa h2{margin:0 0 12px;font-size:15px}
		.tm-fn-linha{display:grid;grid-template-columns:230px 1fr 150px;gap:12px;align-items:center;padding:7px 0}
		.tm-fn-barra{background:#f0f0f1;border-radius:6px;height:26px;overflow:hidden}
		.tm-fn-barra span{display:block;height:100%;background:linear-gradient(100deg,#7d2436,#5d1927);border-radius:6px;min-width:2px}
		.tm-fn-n{font-variant-numeric:tabular-nums}
		.tm-fn-n b{font-size:18px}
		.tm-fn-n small{display:block;color:#787c82}
		.tm-fn-queda{color:#b32d2e}
		.tm-fn-gargalo{border-left:4px solid #dba617;background:#fcf9e8;padding:12px 16px;border-radius:4px;margin-bottom:18px}
		.tm-fn table{width:100%;border-collapse:collapse}
		.tm-fn th,.tm-fn td{padding:7px 8px;text-align:right;border-bottom:1px solid #f0f0f1}
		.tm-fn th:first-child,.tm-fn td:first-child{text-align:left}
		.tm-fn th{font-size:12px;color:#50575e}
		@media (max-width:782px){.tm-fn-linha{grid-template-columns:1fr}}
	</style>

	<div class="wrap tm-fn">
		<h1><?php esc_html_e( 'Funil de vendas', 'teste-mineires' ); ?></h1>

		<p class="description">
			<?php esc_html_e( 'O caminho de quem chega: a página de entrada, a prova, a aprovação, o carrinho e o pagamento. Cada barra é quantas pessoas chegaram àquela etapa no período.', 'teste-mineires' ); ?>
			<br />
			<strong><?php esc_html_e( 'Endereço para anúncios e bio do Instagram:', 'teste-mineires' ); ?></strong>
			<a href="<?php echo esc_url( tm_landing_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( tm_landing_url() ); ?></a>
			<br />
			<span><?php esc_html_e( 'Para saber de onde vem cada pessoa, acrescente ao link: ?utm_source=instagram&utm_medium=bio (troque pela origem de cada anúncio ou publicação).', 'teste-mineires' ); ?></span>
		</p>

		<nav class="tm-fn-filtro">
			<?php foreach ( $periodos as $chave => $p ) : ?>
				<a class="<?php echo (string) $chave === (string) $escolha ? 'on' : ''; ?>"
					href="<?php echo esc_url( add_query_arg( array( 'post_type' => 'tm_question', 'page' => 'tm-funil', 'periodo' => $chave ), admin_url( 'edit.php' ) ) ); ?>">
					<?php echo esc_html( $p['rotulo'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php if ( $gargalo ) : ?>
			<div class="tm-fn-gargalo">
				<strong>
					<?php
					echo esc_html( sprintf(
						/* translators: 1: etapa anterior, 2: etapa seguinte, 3: percentual */
						__( 'Onde mais se perde gente: de "%1$s" para "%2$s" (%3$s%% não seguem).', 'teste-mineires' ),
						$etapas[ $gargalo['de'] ],
						$etapas[ $gargalo['para'] ],
						number_format( $gargalo['perda'], 0, ',', '.' )
					) );
					?>
				</strong>
				<?php if ( $gargalo['dica'] ) : ?>
					<br /><?php echo esc_html( $gargalo['dica'] ); ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="tm-fn-caixa">
			<h2><?php esc_html_e( 'As etapas', 'teste-mineires' ); ?></h2>

			<?php foreach ( $etapas as $chave => $rotulo ) : ?>
				<?php
				$n     = (int) $total[ $chave ];
				$larg  = min( 100, $n * 100 / $base );
				$queda = ( null !== $prev && $prev > 0 ) ? 100 - min( 100, $n * 100 / $prev ) : null;
				?>
				<div class="tm-fn-linha">
					<span><?php echo esc_html( $rotulo ); ?></span>
					<div class="tm-fn-barra"><span style="width:<?php echo esc_attr( round( $larg, 1 ) ); ?>%"></span></div>
					<div class="tm-fn-n">
						<b><?php echo esc_html( number_format_i18n( $n ) ); ?></b>
						<?php if ( null !== $queda && $queda > 0.5 ) : ?>
							<small class="<?php echo $queda >= 50 ? 'tm-fn-queda' : ''; ?>"><?php echo esc_html( sprintf( /* translators: %s: percentual */ __( '−%s%% da etapa anterior', 'teste-mineires' ), number_format( $queda, 0, ',', '.' ) ) ); ?></small>
						<?php elseif ( null !== $queda ) : ?>
							<small><?php esc_html_e( 'sem queda', 'teste-mineires' ); ?></small>
						<?php endif; ?>
					</div>
				</div>
				<?php $prev = $n; ?>
			<?php endforeach; ?>

			<p class="description" style="margin-bottom:0">
				<?php esc_html_e( 'As etapas de visita e carrinho só passam a ser contadas depois que a página de entrada e esta versão do plugin entram no ar. A contagem é de pessoas por dia: quem volta no dia seguinte entra de novo.', 'teste-mineires' ); ?>
			</p>
		</div>

		<div class="tm-fn-caixa">
			<h2><?php esc_html_e( 'Por origem', 'teste-mineires' ); ?></h2>
			<?php if ( ! $f['origens'] ) : ?>
				<p class="description"><?php esc_html_e( 'Ainda sem dados.', 'teste-mineires' ); ?></p>
			<?php else : ?>
				<table>
					<thead>
						<tr>
							<th><?php esc_html_e( 'Origem', 'teste-mineires' ); ?></th>
							<?php foreach ( $etapas as $rotulo ) : ?>
								<th><?php echo esc_html( $rotulo ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $f['origens'] as $nome => $linha ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $nome ); ?></strong></td>
								<?php foreach ( $etapas as $chave => $rotulo ) : ?>
									<td><?php echo esc_html( number_format_i18n( $linha[ $chave ] ) ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( '"direto" é quem chegou sem anúncio e sem link de outro site.', 'teste-mineires' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}
