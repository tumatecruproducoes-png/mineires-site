<?php
/**
 * Funções de apoio: opções, tabela, token de aprovação.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** Nome da tabela de tentativas. */
function tm_table() {
	global $wpdb;
	return $wpdb->prefix . 'tm_attempts';
}

/** Lê uma configuração com valor padrão. */
function tm_opt( $key, $default = '' ) {
	$value = get_option( $key, $default );
	return ( '' === $value || null === $value ) ? $default : $value;
}

/** Quantas perguntas o teste sorteia. */
function tm_total_questions() {
	return max( 1, (int) tm_opt( 'tm_questions', 25 ) );
}

/** Quantos acertos aprovam. */
function tm_pass_mark() {
	return max( 1, (int) tm_opt( 'tm_pass', 18 ) );
}

/** Segundos por pergunta. */
function tm_seconds_per_question() {
	return max( 5, (int) tm_opt( 'tm_seconds', 20 ) );
}

/** Horas de espera depois de uma reprovação. */
function tm_retry_hours() {
	return max( 0, (int) tm_opt( 'tm_retry_hours', 24 ) );
}

/** Por quantos dias a aprovação vale. */
function tm_valid_days() {
	return max( 1, (int) tm_opt( 'tm_valid_days', 7 ) );
}

/** IP do visitante (apenas para limitar abuso). */
function tm_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	// Atrás de Cloudflare ou de outro intermediário, REMOTE_ADDR é o dele — e
	// todo mundo pareceria a mesma pessoa. Só se acredita no cabeçalho quando
	// o administrador diz que o site fica atrás dele.
	$modo = (string) tm_opt( 'tm_proxy', 'nao' );
	$cab  = '';

	if ( 'cloudflare' === $modo && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$cab = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	} elseif ( 'proxy' === $modo && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$cab = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) )[0] );
	}

	if ( '' !== $cab && false !== filter_var( $cab, FILTER_VALIDATE_IP ) ) {
		$ip = $cab;
	}

	return substr( $ip, 0, 45 );
}

/** Normaliza o e-mail (minúsculas, sem espaços). */
function tm_normalize_email( $email ) {
	return strtolower( trim( sanitize_email( $email ) ) );
}

/** URL da página do teste. */
function tm_quiz_url() {
	$page_id = (int) tm_opt( 'tm_page_id', 0 );

	if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
		return get_permalink( $page_id );
	}

	$page = get_page_by_path( 'uai-card' );

	return $page ? get_permalink( $page ) : home_url( '/uai-card/' );
}

/**
 * Produto protegido pelo teste. 0 = nenhum.
 *
 * Antes, sem nada escolhido, o plugin adivinhava: pegava o primeiro produto
 * publicado da loja. Numa loja com mais de um item isso trava o produto
 * errado — o livro, por exemplo, que tem de continuar à venda para todo
 * mundo. Agora quem escolhe é você: enquanto não escolher, o teste não
 * bloqueia nada e o painel avisa.
 */
function tm_product_id() {
	return (int) tm_opt( 'tm_product_id', 0 );
}

/** O produto informado está protegido pelo teste? */
function tm_is_protected( $product_id ) {
	$protected = tm_product_id();
	return $protected && (int) $product_id === (int) $protected;
}

/* -------------------------------------------------------------------------
 * Tentativas
 * ---------------------------------------------------------------------- */

/** Última tentativa concluída deste e-mail. */
function tm_last_attempt( $email ) {
	global $wpdb;

	$email = tm_normalize_email( $email );

	if ( ! $email ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row( $wpdb->prepare(
		'SELECT * FROM ' . tm_table() . ' WHERE email = %s AND finished_at IS NOT NULL ORDER BY finished_at DESC LIMIT 1',
		$email
	) );
}

/**
 * Quantos segundos faltam para o e-mail poder tentar de novo.
 * 0 = pode tentar agora.
 */
function tm_lock_remaining( $email ) {
	$last = tm_last_attempt( $email );

	if ( ! $last || (int) $last->passed === 1 ) {
		return 0;
	}

	$hours = tm_retry_hours();

	if ( ! $hours ) {
		return 0;
	}

	$finished = strtotime( $last->finished_at . ' +0000' );
	$free_at  = $finished + ( $hours * HOUR_IN_SECONDS );
	$now      = time();

	return $free_at > $now ? $free_at - $now : 0;
}

/** Texto amigável para um tempo em segundos. */
function tm_human_time( $seconds ) {
	if ( $seconds <= 0 ) {
		return '';
	}

	$hours   = (int) floor( $seconds / HOUR_IN_SECONDS );
	$minutes = (int) floor( ( $seconds % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );

	if ( $hours > 0 ) {
		return sprintf(
			/* translators: 1: horas, 2: minutos */
			_n( '%1$d hora e %2$d minutos', '%1$d horas e %2$d minutos', $hours, 'teste-mineires' ),
			$hours,
			$minutes
		);
	}

	return sprintf(
		/* translators: %d: minutos */
		_n( '%d minuto', '%d minutos', max( 1, $minutes ), 'teste-mineires' ),
		max( 1, $minutes )
	);
}

/* -------------------------------------------------------------------------
 * Número de usuário do UAI Card (NU)
 *
 * Formato 139.NNNNNN-D
 *   139     prefixo fixo (MP-MG nº 139/2024)
 *   NNNNNN  sequencial da emissão
 *   D       dígito verificador (módulo 11)
 * ---------------------------------------------------------------------- */

/** Dígito verificador de um número de usuário. */
function tm_check_digit( $base ) {
	$base = preg_replace( '/\D/', '', (string) $base );
	$peso = 2;
	$soma = 0;

	for ( $i = strlen( $base ) - 1; $i >= 0; $i-- ) {
		$soma += (int) $base[ $i ] * $peso;
		$peso++;
	}

	$resto = $soma % 11;

	return ( $resto < 2 ) ? 0 : 11 - $resto;
}

/** Formata um sequencial no padrão do cartão. */
function tm_format_card_number( $sequencial ) {
	$base = '139' . str_pad( (string) absint( $sequencial ), 6, '0', STR_PAD_LEFT );

	return substr( $base, 0, 3 ) . '.' . substr( $base, 3 ) . '-' . tm_check_digit( $base );
}

/**
 * O número que este e-mail já tem, se tiver — sempre o primeiro.
 *
 * O número de usuário é da pessoa, não da tentativa: quem já foi aprovado
 * uma vez carrega o mesmo número para sempre, mesmo refazendo a prova.
 * Ordenado por id, o primeiro da lista é o mais antigo, que é o que
 * provavelmente já foi impresso e entregue.
 *
 * @param string $email E-mail do titular.
 * @return string Número já existente, ou '' se for o primeiro cartão dele.
 */
function tm_existing_card_number( $email ) {
	global $wpdb;

	$email = tm_normalize_email( $email );

	if ( ! $email ) {
		return '';
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	return (string) $wpdb->get_var( $wpdb->prepare(
		'SELECT card_number FROM ' . tm_table()
			. " WHERE email = %s AND card_number IS NOT NULL AND card_number <> ''"
			. ' ORDER BY id ASC LIMIT 1',
		$email
	) );
}

/**
 * O número deste e-mail: o que ele já tem, ou um novo da fila.
 *
 * É por aqui que passa toda emissão — a prova e a liberação manual —, para
 * ninguém sair com dois números.
 *
 * @param string $email E-mail do titular.
 * @return string
 */
function tm_card_number_for( $email ) {
	$ja = tm_existing_card_number( $email );

	return $ja ? $ja : tm_next_card_number();
}

/**
 * Põe todas as tentativas de um mesmo e-mail sob o primeiro número dele.
 *
 * Serve para arrumar o que ficou de antes, quando cada aprovação puxava um
 * número novo. Não mexe em quem só tem um.
 *
 * @return array Quantos e-mails e quantas linhas foram arrumados.
 */
function tm_unify_card_numbers() {
	global $wpdb;

	$tabela = tm_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$emails = $wpdb->get_col(
		'SELECT email FROM ' . $tabela
			. " WHERE card_number IS NOT NULL AND card_number <> ''"
			. ' GROUP BY email HAVING COUNT( DISTINCT card_number ) > 1'
	);

	$linhas = 0;

	foreach ( $emails as $email ) {
		$primeiro = tm_existing_card_number( $email );

		if ( ! $primeiro ) {
			continue;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$linhas += (int) $wpdb->query( $wpdb->prepare(
			'UPDATE ' . $tabela . ' SET card_number = %s'
				. " WHERE email = %s AND card_number IS NOT NULL AND card_number <> ''"
				. ' AND card_number <> %s',
			$primeiro,
			$email,
			$primeiro
		) );
	}

	return array( 'emails' => count( $emails ), 'linhas' => $linhas );
}

/** Quantos e-mails estão hoje com mais de um número. */
function tm_count_duplicate_numbers() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	return (int) $wpdb->get_var(
		'SELECT COUNT(*) FROM ( SELECT email FROM ' . tm_table()
			. " WHERE card_number IS NOT NULL AND card_number <> ''"
			. ' GROUP BY email HAVING COUNT( DISTINCT card_number ) > 1 ) AS d'
	);
}

/** Gera o próximo número da fila. */
function tm_next_card_number() {
	global $wpdb;

	// Ler, somar e gravar deixava duas aprovações no mesmo segundo com o mesmo
	// número. O banco soma e devolve o resultado numa operação só.
	if ( false === get_option( 'tm_card_seq', false ) ) {
		add_option( 'tm_card_seq', 0, '', 'no' );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$feito = $wpdb->query( $wpdb->prepare(
		"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( option_value + 1 ) WHERE option_name = %s",
		'tm_card_seq'
	) );

	if ( $feito ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$seq = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );

		wp_cache_delete( 'tm_card_seq', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		if ( $seq > 0 ) {
			return tm_format_card_number( $seq );
		}
	}

	// Plano B: o jeito antigo.
	$seq = (int) get_option( 'tm_card_seq', 0 ) + 1;
	update_option( 'tm_card_seq', $seq );

	return tm_format_card_number( $seq );
}

/** Confere se um número de usuário é válido. */
function tm_card_number_is_valid( $numero ) {
	$digitos = preg_replace( '/\D/', '', (string) $numero );

	if ( 10 !== strlen( $digitos ) || '139' !== substr( $digitos, 0, 3 ) ) {
		return false;
	}

	return (int) substr( $digitos, -1 ) === tm_check_digit( substr( $digitos, 0, 9 ) );
}

/* -------------------------------------------------------------------------
 * Aprovação: cookie assinado + link por e-mail
 * ---------------------------------------------------------------------- */

/** Assinatura de uma aprovação (impede forjar o cookie). */
function tm_sign( $id, $token ) {
	return hash_hmac( 'sha256', $id . '|' . $token, wp_salt( 'auth' ) );
}

/** Valor do cookie/link de liberação. */
function tm_pass_value( $attempt ) {
	return $attempt->id . '.' . substr( tm_sign( $attempt->id, $attempt->token ), 0, 32 );
}

/** Grava o cookie de liberação no navegador. */
function tm_set_cookie( $attempt ) {
	$expire = time() + ( tm_valid_days() * DAY_IN_SECONDS );

	setcookie(
		'tm_pass',
		tm_pass_value( $attempt ),
		array(
			'expires'  => $expire,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		)
	);

	$_COOKIE['tm_pass'] = tm_pass_value( $attempt );
}

/** Apaga o cookie (usado depois da compra). */
function tm_clear_cookie() {
	setcookie( 'tm_pass', '', time() - 3600, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN );
	unset( $_COOKIE['tm_pass'] );
}

/**
 * Valida um valor de liberação e devolve a tentativa aprovada.
 *
 * @return object|null
 */
function tm_validate_pass( $value ) {
	global $wpdb;

	if ( ! $value || false === strpos( $value, '.' ) ) {
		return null;
	}

	list( $id, $sig ) = explode( '.', $value, 2 );

	$id = absint( $id );

	if ( ! $id ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$attempt = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tm_table() . ' WHERE id = %d', $id ) );

	if ( ! $attempt || (int) $attempt->passed !== 1 ) {
		return null;
	}

	if ( ! hash_equals( substr( tm_sign( $attempt->id, $attempt->token ), 0, 32 ), (string) $sig ) ) {
		return null;
	}

	if ( $attempt->expires_at && strtotime( $attempt->expires_at . ' +0000' ) < time() ) {
		return null;
	}

	return $attempt;
}

/** A pessoa neste navegador está liberada para comprar? */
function tm_visitor_approved() {
	static $cached = null;

	if ( null !== $cached ) {
		return $cached;
	}

	// Administradores podem comprar sem o teste (opcional).
	if ( tm_opt( 'tm_admin_bypass', 1 ) && current_user_can( 'manage_options' ) ) {
		$cached = true;
		return $cached;
	}

	$value   = isset( $_COOKIE['tm_pass'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['tm_pass'] ) ) : '';
	$attempt = tm_validate_pass( $value );

	$cached = (bool) $attempt;

	return $cached;
}

/**
 * Link de liberação para abrir em qualquer aparelho.
 */
function tm_unlock_link( $attempt ) {
	return add_query_arg( 'tm_pass', rawurlencode( tm_pass_value( $attempt ) ), tm_quiz_url() );
}

/** Quem chega com ?tm_pass=... ganha o cookie e é mandado ao produto. */
function tm_catch_unlock_link() {
	if ( is_admin() || empty( $_GET['tm_pass'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$value   = sanitize_text_field( wp_unslash( $_GET['tm_pass'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$attempt = tm_validate_pass( $value );

	if ( ! $attempt ) {
		return;
	}

	tm_set_cookie( $attempt );

	$product_id = tm_product_id();
	$target     = $product_id ? get_permalink( $product_id ) : home_url( '/' );

	wp_safe_redirect( add_query_arg( 'tm_liberado', '1', $target ) );
	exit;
}
add_action( 'template_redirect', 'tm_catch_unlock_link', 5 );

/* -------------------------------------------------------------------------
 * Fila de impressão dos cartões
 * ---------------------------------------------------------------------- */

/** Uma tentativa pelo ID. */
function tm_attempt( $id ) {
	global $wpdb;

	$id = absint( $id );

	if ( ! $id ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tm_table() . ' WHERE id = %d', $id ) );
}

/** A tentativa que foi usada num pedido. */
function tm_attempt_by_order( $order_id ) {
	global $wpdb;

	$order_id = absint( $order_id );

	if ( ! $order_id ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row( $wpdb->prepare(
		'SELECT * FROM ' . tm_table() . ' WHERE used_order = %d ORDER BY id DESC LIMIT 1',
		$order_id
	) );
}

/** Várias tentativas de uma vez, na ordem em que foram pedidas. */
function tm_attempts_by_ids( $ids ) {
	global $wpdb;

	$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );

	if ( ! $ids ) {
		return array();
	}

	$marcadores = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$linhas = $wpdb->get_results( $wpdb->prepare(
		'SELECT * FROM ' . tm_table() . " WHERE id IN ({$marcadores})",
		$ids
	) );

	$por_id = array();

	foreach ( $linhas as $linha ) {
		$por_id[ (int) $linha->id ] = $linha;
	}

	$ordenadas = array();

	foreach ( $ids as $id ) {
		if ( isset( $por_id[ $id ] ) ) {
			$ordenadas[] = $por_id[ $id ];
		}
	}

	return $ordenadas;
}

/**
 * Em que pé está o cartão de uma tentativa.
 *
 * @return string 'aguardando', 'impresso' ou 'sem_pagamento'
 */
function tm_card_status( $attempt ) {
	if ( ! empty( $attempt->printed_at ) ) {
		return 'impresso';
	}

	if ( ! empty( $attempt->emitted_at ) ) {
		return 'aguardando';
	}

	return 'sem_pagamento';
}

/** Nome do status para mostrar na tela. */
function tm_card_status_label( $status ) {
	$rotulos = array(
		'aguardando'   => __( 'Aguardando impressão', 'teste-mineires' ),
		'impresso'     => __( 'Impresso', 'teste-mineires' ),
		'sem_pagamento' => __( 'Aprovado, sem pagamento', 'teste-mineires' ),
	);

	return isset( $rotulos[ $status ] ) ? $rotulos[ $status ] : $status;
}

/**
 * Cartões da fila.
 *
 * @param string $filtro 'aguardando', 'impresso', 'sem_pagamento' ou 'todos'.
 * @param array  $args   'busca', 'por_pagina', 'pagina'.
 * @return array {linhas, total}
 */
function tm_print_queue( $filtro = 'aguardando', $args = array() ) {
	global $wpdb;

	$args = wp_parse_args( $args, array(
		'busca'      => '',
		'por_pagina' => 40,
		'pagina'     => 1,
	) );

	$onde = array( 'passed = 1' );

	if ( 'aguardando' === $filtro ) {
		$onde[] = 'emitted_at IS NOT NULL AND printed_at IS NULL';
	} elseif ( 'impresso' === $filtro ) {
		$onde[] = 'printed_at IS NOT NULL';
	} elseif ( 'sem_pagamento' === $filtro ) {
		$onde[] = 'emitted_at IS NULL';
	}

	$valores = array();

	if ( '' !== trim( (string) $args['busca'] ) ) {
		$busca     = '%' . $wpdb->esc_like( trim( (string) $args['busca'] ) ) . '%';
		$onde[]    = '( name LIKE %s OR email LIKE %s OR card_number LIKE %s )';
		$valores[] = $busca;
		$valores[] = $busca;
		$valores[] = $busca;
	}

	$clausula = 'WHERE ' . implode( ' AND ', $onde );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$total = (int) $wpdb->get_var(
		$valores
			? $wpdb->prepare( 'SELECT COUNT(*) FROM ' . tm_table() . " {$clausula}", $valores )
			: 'SELECT COUNT(*) FROM ' . tm_table() . " {$clausula}"
	);

	$por_pagina = max( 1, (int) $args['por_pagina'] );
	$offset     = max( 0, ( (int) $args['pagina'] - 1 ) * $por_pagina );

	$sql = 'SELECT * FROM ' . tm_table() . " {$clausula} ORDER BY COALESCE(emitted_at, finished_at) DESC, id DESC LIMIT %d OFFSET %d";

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$linhas = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $valores, array( $por_pagina, $offset ) ) ) );

	return array(
		'linhas'     => $linhas ? $linhas : array(),
		'total'      => $total,
		'por_pagina' => $por_pagina,
		'pagina'     => max( 1, (int) $args['pagina'] ),
	);
}

/** Quantos cartões esperam a impressora. */
function tm_print_queue_count() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var(
		'SELECT COUNT(*) FROM ' . tm_table() . ' WHERE passed = 1 AND emitted_at IS NOT NULL AND printed_at IS NULL'
	);
}

/** Marca (ou desmarca) cartões como impressos. */
function tm_mark_printed( $ids, $impresso = true ) {
	global $wpdb;

	$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );

	if ( ! $ids ) {
		return 0;
	}

	$marcadores = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$valor      = $impresso ? current_time( 'mysql', true ) : null;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	return (int) $wpdb->query( $wpdb->prepare(
		'UPDATE ' . tm_table() . " SET printed_at = %s WHERE id IN ({$marcadores})",
		array_merge( array( $valor ), $ids )
	) );
}

/* -------------------------------------------------------------------------
 * Estados e filiação
 * ---------------------------------------------------------------------- */

/** As 27 unidades da federação, sigla => nome. */
function tm_ufs() {
	return array(
		'AC' => 'Acre',
		'AL' => 'Alagoas',
		'AP' => 'Amapá',
		'AM' => 'Amazonas',
		'BA' => 'Bahia',
		'CE' => 'Ceará',
		'DF' => 'Distrito Federal',
		'ES' => 'Espírito Santo',
		'GO' => 'Goiás',
		'MA' => 'Maranhão',
		'MT' => 'Mato Grosso',
		'MS' => 'Mato Grosso do Sul',
		'MG' => 'Minas Gerais',
		'PA' => 'Pará',
		'PB' => 'Paraíba',
		'PR' => 'Paraná',
		'PE' => 'Pernambuco',
		'PI' => 'Piauí',
		'RJ' => 'Rio de Janeiro',
		'RN' => 'Rio Grande do Norte',
		'RS' => 'Rio Grande do Sul',
		'RO' => 'Rondônia',
		'RR' => 'Roraima',
		'SC' => 'Santa Catarina',
		'SP' => 'São Paulo',
		'SE' => 'Sergipe',
		'TO' => 'Tocantins',
	);
}

/** Confere se a sigla existe de verdade. */
function tm_uf_valida( $sigla ) {
	$sigla = strtoupper( trim( (string) $sigla ) );
	return isset( tm_ufs()[ $sigla ] ) ? $sigla : '';
}

/**
 * Minúsculas sem acento, para comparar prefixos sem depender de intl.
 *
 * @param string $texto Texto qualquer.
 * @return string
 */
function tm_sem_acento( $texto ) {
	$texto = (string) $texto;

	if ( function_exists( 'mb_strtolower' ) ) {
		$texto = mb_strtolower( $texto, 'UTF-8' );
	} else {
		$texto = strtolower( $texto );
	}

	$de = array( 'á', 'à', 'â', 'ã', 'ä', 'é', 'è', 'ê', 'ë', 'í', 'ì', 'î', 'ï', 'ó', 'ò', 'ô', 'õ', 'ö', 'ú', 'ù', 'û', 'ü', 'ç', 'ñ', 'ª', 'º' );
	$para = array( 'a', 'a', 'a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'i', 'i', 'o', 'o', 'o', 'o', 'o', 'u', 'u', 'u', 'u', 'c', 'n', 'a', 'o' );

	return str_replace( $de, $para, $texto );
}

/**
 * Põe o tratamento na frente do nome, sem repetir o que já foi digitado.
 *
 * "Luís" com o tratamento "Seu" sai "Seu Luís"; "seu luis" sai "seu luis"
 * como está, porque o titular já escreveu o tratamento.
 *
 * @param string $nome       Nome como foi digitado.
 * @param string $tratamento 'Seu' ou 'Dona'.
 * @param array  $variantes  Outras formas que também contam como tratamento.
 * @return string
 */
function tm_trata_nome( $nome, $tratamento, $variantes = array() ) {
	$nome = trim( preg_replace( '/\s+/u', ' ', (string) $nome ) );

	if ( '' === $nome ) {
		return '';
	}

	$alvo  = tm_sem_acento( $nome );
	$todas = array_merge( array( $tratamento ), $variantes );

	foreach ( $todas as $forma ) {
		$forma = tm_sem_acento( $forma );

		if ( 0 === strpos( $alvo, $forma . ' ' ) || 0 === strpos( $alvo, $forma . '. ' ) ) {
			return $nome;
		}
	}

	return $tratamento . ' ' . $nome;
}

/** Junta os nomes da filiação em uma linha: "A", "A e B", "A, B e C". */
function tm_juntar_nomes( $nomes ) {
	$nomes = array_values( array_filter( array_map( 'trim', (array) $nomes ), 'strlen' ) );
	$fim   = array_pop( $nomes );

	if ( null === $fim ) {
		return '';
	}

	return $nomes ? implode( ', ', $nomes ) . ' e ' . $fim : $fim;
}
