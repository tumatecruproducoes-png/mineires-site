<?php
/**
 * Conversa com a API dos Correios (CWS): token, preço, prazo, CEP,
 * pré-postagem e rótulo.
 *
 * Tudo que fala com a rede passa por mc_chamar(). Os nomes de campo dos
 * corpos de requisição ficam nas funções mc_*_corpo(), uma por chamada, para
 * ajustar num lugar só se os Correios mudarem alguma coisa.
 *
 * @package MineiresCorreios
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Configuração
 * ---------------------------------------------------------------------- */

/** Uma configuração do plugin. */
function mc_cfg( $chave, $padrao = '' ) {
	$todas = get_option( 'mc_cfg', array() );

	if ( is_array( $todas ) && isset( $todas[ $chave ] ) && '' !== $todas[ $chave ] ) {
		return $todas[ $chave ];
	}

	return $padrao;
}

/**
 * O usuário e o código de acesso podem ficar no wp-config.php (mais seguro
 * que o banco de dados): define( 'MC_CORREIOS_USUARIO', '...' ) e
 * define( 'MC_CORREIOS_CODIGO', '...' ).
 */
function mc_usuario() {
	return defined( 'MC_CORREIOS_USUARIO' ) ? (string) MC_CORREIOS_USUARIO : (string) mc_cfg( 'usuario', '' );
}

function mc_codigo_acesso() {
	return defined( 'MC_CORREIOS_CODIGO' ) ? (string) MC_CORREIOS_CODIGO : (string) mc_cfg( 'codigo', '' );
}

/** O ambiente: 'producao' ou 'homologacao'. */
function mc_ambiente() {
	return 'homologacao' === mc_cfg( 'ambiente', 'producao' ) ? 'homologacao' : 'producao';
}

function mc_base() {
	return 'homologacao' === mc_ambiente() ? 'https://apihom.correios.com.br' : 'https://api.correios.com.br';
}

/** Anota um problema no registro do WooCommerce (WooCommerce → Status → Logs), sem dados sensíveis. */
function mc_log( $texto ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->warning( $texto, array( 'source' => 'mineires-correios' ) );
	}
}

/** Só os dígitos. */
function mc_digitos( $texto ) {
	return preg_replace( '/\D/', '', (string) $texto );
}

/** O plugin tem o mínimo para falar com os Correios? */
function mc_configurado() {
	return '' !== mc_usuario() && '' !== mc_codigo_acesso() && '' !== mc_digitos( mc_cfg( 'cartao', '' ) ) && 8 === strlen( mc_digitos( mc_cfg( 'cep_origem', '' ) ) );
}

/* -------------------------------------------------------------------------
 * 2. A chamada
 * ---------------------------------------------------------------------- */

/**
 * Faz uma chamada e devolve o resultado já interpretado.
 *
 * @param string $metodo  GET, POST, DELETE.
 * @param string $caminho Começa com /.
 * @param array  $opcoes  query (array), corpo (array), basic (array usuario, senha), token (bool).
 * @return array|WP_Error codigo, corpo (JSON já decodificado ou null), bruto, tipo.
 */
function mc_chamar( $metodo, $caminho, $opcoes = array(), $tentativa = 1 ) {
	$url = mc_base() . $caminho;

	if ( ! empty( $opcoes['query'] ) ) {
		$url = add_query_arg( $opcoes['query'], $url );
	}

	$cab = array( 'Accept' => 'application/json' );

	if ( ! empty( $opcoes['basic'] ) ) {
		$cab['Authorization'] = 'Basic ' . base64_encode( $opcoes['basic'][0] . ':' . $opcoes['basic'][1] );
	} elseif ( ! isset( $opcoes['token'] ) || $opcoes['token'] ) {
		$token = mc_token();

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$cab['Authorization'] = 'Bearer ' . $token;
	}

	$args = array( 'method' => $metodo, 'timeout' => 25, 'headers' => $cab );

	if ( isset( $opcoes['corpo'] ) ) {
		$cab['Content-Type']  = 'application/json';
		$args['headers']      = $cab;
		$args['body']         = wp_json_encode( $opcoes['corpo'] );
	}

	$resp = apply_filters( 'mc_http_pre', null, $metodo, $url, $args );

	if ( null === $resp ) {
		$resp = wp_remote_request( $url, $args );
	}

	if ( is_wp_error( $resp ) ) {
		return new WP_Error( 'mc_rede', sprintf( /* translators: %s: erro */ __( 'Não consegui falar com os Correios: %s', 'mineires-correios' ), $resp->get_error_message() ) );
	}

	$codigo = (int) wp_remote_retrieve_response_code( $resp );
	$bruto  = (string) wp_remote_retrieve_body( $resp );
	$tipo   = (string) wp_remote_retrieve_header( $resp, 'content-type' );
	$corpo  = null;

	if ( '' !== $bruto && false === stripos( $tipo, 'pdf' ) ) {
		$j = json_decode( $bruto, true );

		if ( JSON_ERROR_NONE === json_last_error() ) {
			$corpo = $j;
		}
	}

	// token vencido antes da hora: pede outro e tenta mais uma vez
	if ( 401 === $codigo && $tentativa < 2 && empty( $opcoes['basic'] ) ) {
		mc_esquecer_token();

		return mc_chamar( $metodo, $caminho, $opcoes, $tentativa + 1 );
	}

	if ( $codigo >= 400 || 0 === $codigo ) {
		return new WP_Error( 'mc_http_' . $codigo, mc_mensagem_de_erro( $codigo, $corpo, $bruto ), array( 'codigo' => $codigo, 'bruto' => mc_cortar( $bruto ) ) );
	}

	return array( 'codigo' => $codigo, 'corpo' => $corpo, 'bruto' => $bruto, 'tipo' => $tipo );
}

/** Corta um texto grande, sem deixar vazar nada além do necessário para diagnosticar. */
function mc_cortar( $texto, $max = 600 ) {
	$texto = (string) $texto;

	return strlen( $texto ) > $max ? substr( $texto, 0, $max ) . '…' : $texto;
}

/** Transforma a resposta de erro dos Correios numa frase. */
function mc_mensagem_de_erro( $codigo, $corpo, $bruto ) {
	$partes = array();

	if ( is_array( $corpo ) ) {
		foreach ( array( 'msgs', 'mensagens' ) as $k ) {
			if ( ! empty( $corpo[ $k ] ) ) {
				foreach ( (array) $corpo[ $k ] as $m ) {
					$partes[] = is_array( $m ) ? ( isset( $m['mensagem'] ) ? $m['mensagem'] : wp_json_encode( $m ) ) : (string) $m;
				}
			}
		}

		foreach ( array( 'mensagem', 'causa', 'message', 'error' ) as $k ) {
			if ( ! $partes && ! empty( $corpo[ $k ] ) && is_string( $corpo[ $k ] ) ) {
				$partes[] = $corpo[ $k ];
			}
		}
	}

	$texto = $partes ? implode( ' · ', array_unique( $partes ) ) : mc_cortar( wp_strip_all_tags( $bruto ), 200 );

	$dica = array(
		400 => __( 'Algum dado foi recusado.', 'mineires-correios' ),
		401 => __( 'Usuário, código de acesso ou cartão de postagem não foram aceitos.', 'mineires-correios' ),
		403 => __( 'Seu contrato não tem permissão para esta operação.', 'mineires-correios' ),
		429 => __( 'Muitas chamadas seguidas. Espere um minuto e tente de novo.', 'mineires-correios' ),
	);

	return trim( sprintf( 'Correios (%d): %s %s', $codigo, isset( $dica[ $codigo ] ) ? $dica[ $codigo ] : '', $texto ) );
}

/* -------------------------------------------------------------------------
 * 3. Token
 * ---------------------------------------------------------------------- */

function mc_chave_token() {
	return 'mc_token_' . mc_ambiente() . '_' . substr( md5( mc_usuario() . mc_digitos( mc_cfg( 'cartao', '' ) ) ), 0, 10 );
}

function mc_esquecer_token() {
	delete_transient( mc_chave_token() );
}

/** O corpo do pedido de token. */
function mc_token_corpo() {
	$c = array( 'numero' => mc_digitos( mc_cfg( 'cartao', '' ) ) );

	if ( '' !== mc_digitos( mc_cfg( 'contrato', '' ) ) ) {
		$c['contrato'] = mc_digitos( mc_cfg( 'contrato', '' ) );
	}

	if ( '' !== mc_digitos( mc_cfg( 'dr', '' ) ) ) {
		$c['dr'] = (int) mc_digitos( mc_cfg( 'dr', '' ) );
	}

	return $c;
}

/**
 * O token (vale 24 h; guardamos por 22 h e o reaproveitamos — a API limita
 * a 3 pedidos de token por segundo).
 *
 * @return string|WP_Error
 */
function mc_token() {
	$guardado = get_transient( mc_chave_token() );

	if ( is_string( $guardado ) && '' !== $guardado ) {
		return $guardado;
	}

	if ( '' === mc_usuario() || '' === mc_codigo_acesso() || '' === mc_digitos( mc_cfg( 'cartao', '' ) ) ) {
		return new WP_Error( 'mc_config', __( 'Falta preencher usuário, código de acesso e cartão de postagem dos Correios.', 'mineires-correios' ) );
	}

	$r = mc_chamar( 'POST', '/token/v1/autentica/cartaopostagem', array(
		'basic' => array( mc_usuario(), mc_codigo_acesso() ),
		'corpo' => mc_token_corpo(),
	) );

	if ( is_wp_error( $r ) ) {
		return $r;
	}

	$token = is_array( $r['corpo'] ) && ! empty( $r['corpo']['token'] ) ? (string) $r['corpo']['token'] : '';

	if ( '' === $token ) {
		return new WP_Error( 'mc_token', __( 'Os Correios responderam, mas sem o token. Confira o cartão de postagem.', 'mineires-correios' ) );
	}

	set_transient( mc_chave_token(), $token, 22 * HOUR_IN_SECONDS );

	return $token;
}

/* -------------------------------------------------------------------------
 * 4. CEP, preço e prazo
 * ---------------------------------------------------------------------- */

/** Consulta um CEP. */
function mc_cep( $cep ) {
	$cep = mc_digitos( $cep );

	return mc_chamar( 'GET', '/cep/v1/enderecos/' . rawurlencode( $cep ) );
}

/** Lê um valor em reais que pode vir "25,40", "25.40" ou 25.4. */
function mc_valor( $v ) {
	if ( is_numeric( $v ) ) {
		return (float) $v;
	}

	$v = trim( (string) $v );

	if ( false !== strpos( $v, ',' ) ) {
		$v = str_replace( '.', '', $v );
		$v = str_replace( ',', '.', $v );
	}

	return (float) preg_replace( '/[^0-9.]/', '', $v );
}

/**
 * Preço de um serviço para um pacote.
 *
 * @param string $servico Código do serviço no contrato.
 * @param string $cep_destino
 * @param array  $pacote peso_g, comp, larg, alt, formato.
 * @return float|WP_Error
 */
function mc_preco( $servico, $cep_destino, $pacote ) {
	$chave = 'mc_p_' . md5( wp_json_encode( array( mc_ambiente(), $servico, mc_digitos( $cep_destino ), $pacote, mc_digitos( mc_cfg( 'cep_origem', '' ) ) ) ) );
	$cache = get_transient( $chave );

	if ( false !== $cache ) {
		return (float) $cache;
	}

	$r = mc_chamar( 'GET', '/preco/v1/nacional/' . rawurlencode( $servico ), array( 'query' => mc_preco_query( $cep_destino, $pacote ) ) );

	if ( is_wp_error( $r ) ) {
		return $r;
	}

	$c = is_array( $r['corpo'] ) ? $r['corpo'] : array();
	$v = null;

	foreach ( array( 'pcFinal', 'precoFinal', 'pcFinalCentavos' ) as $k ) {
		if ( isset( $c[ $k ] ) && '' !== $c[ $k ] ) {
			$v = ( 'pcFinalCentavos' === $k ) ? (float) $c[ $k ] / 100 : mc_valor( $c[ $k ] );
			break;
		}
	}

	if ( null === $v || $v <= 0 ) {
		return new WP_Error( 'mc_preco', __( 'Os Correios não devolveram o preço desse serviço para esse CEP.', 'mineires-correios' ) );
	}

	set_transient( $chave, $v, 6 * HOUR_IN_SECONDS );

	return $v;
}

/** Os parâmetros da consulta de preço. */
function mc_preco_query( $cep_destino, $pacote ) {
	return array(
		'cepDestino'  => mc_digitos( $cep_destino ),
		'cepOrigem'   => mc_digitos( mc_cfg( 'cep_origem', '' ) ),
		'psObjeto'    => (int) $pacote['peso_g'],
		'tpObjeto'    => (int) $pacote['formato'],
		'comprimento' => (int) ceil( $pacote['comp'] ),
		'largura'     => (int) ceil( $pacote['larg'] ),
		'altura'      => (int) ceil( $pacote['alt'] ),
	);
}

/**
 * Prazo de entrega em dias.
 *
 * @return int|WP_Error
 */
function mc_prazo( $servico, $cep_destino ) {
	$chave = 'mc_z_' . md5( mc_ambiente() . $servico . mc_digitos( $cep_destino ) . mc_digitos( mc_cfg( 'cep_origem', '' ) ) );
	$cache = get_transient( $chave );

	if ( false !== $cache ) {
		return (int) $cache;
	}

	$r = mc_chamar( 'GET', '/prazo/v1/nacional/' . rawurlencode( $servico ), array(
		'query' => array(
			'cepOrigem'  => mc_digitos( mc_cfg( 'cep_origem', '' ) ),
			'cepDestino' => mc_digitos( $cep_destino ),
		),
	) );

	if ( is_wp_error( $r ) ) {
		return $r;
	}

	$c = is_array( $r['corpo'] ) ? $r['corpo'] : array();

	if ( ! isset( $c['prazoEntrega'] ) ) {
		return new WP_Error( 'mc_prazo', __( 'Os Correios não devolveram o prazo.', 'mineires-correios' ) );
	}

	set_transient( $chave, (int) $c['prazoEntrega'], 6 * HOUR_IN_SECONDS );

	return (int) $c['prazoEntrega'];
}

/* -------------------------------------------------------------------------
 * 5. Pré-postagem
 * ---------------------------------------------------------------------- */

/**
 * Cria a pré-postagem de um envio.
 *
 * @param array $corpo Montado por mc_prepostagem_corpo().
 * @return array|WP_Error id, codigo_objeto, status.
 */
function mc_prepostar( $corpo ) {
	$r = mc_chamar( 'POST', '/prepostagem/v1/prepostagens', array( 'corpo' => $corpo ) );

	if ( is_wp_error( $r ) ) {
		return $r;
	}

	$c = is_array( $r['corpo'] ) ? $r['corpo'] : array();

	// algumas versões devolvem o objeto direto, outras dentro de uma lista
	if ( isset( $c['prePostagens'][0] ) && is_array( $c['prePostagens'][0] ) ) {
		$c = $c['prePostagens'][0];
	}

	$id     = isset( $c['id'] ) ? (string) $c['id'] : ( isset( $c['idPrePostagem'] ) ? (string) $c['idPrePostagem'] : '' );
	$codigo = isset( $c['codigoObjeto'] ) ? (string) $c['codigoObjeto'] : '';

	if ( '' === $id ) {
		return new WP_Error( 'mc_pre', __( 'Os Correios aceitaram, mas não devolveram o número da pré-postagem.', 'mineires-correios' ), array( 'bruto' => mc_cortar( $r['bruto'] ) ) );
	}

	return array(
		'id'            => $id,
		'codigo_objeto' => $codigo,
		'status'        => isset( $c['statusAtual'] ) ? (string) $c['statusAtual'] : '',
	);
}

/** Cancela uma pré-postagem (para refazer um envio errado). */
function mc_cancelar_prepostagem( $id ) {
	return mc_chamar( 'DELETE', '/prepostagem/v1/prepostagens/' . rawurlencode( $id ) );
}

/* -------------------------------------------------------------------------
 * 6. Rótulo (a etiqueta em PDF)
 * ---------------------------------------------------------------------- */

/** O corpo do pedido de rótulo, nas duas formas que a API já aceitou. */
function mc_rotulo_corpo( $ids, $variante = 'ids' ) {
	$base = array(
		'idCorreios'           => mc_usuario(),
		'numeroCartaoPostagem' => mc_digitos( mc_cfg( 'cartao', '' ) ),
		'tipoRotulo'           => 'P',
		'formatoRotulo'        => 'ET',
		'layoutImpressao'      => 'PADRAO',
	);

	return 'ids' === $variante
		? array_merge( $base, array( 'idsPrePostagem' => array_values( $ids ) ) )
		: array_merge( $base, array( 'codigosObjeto' => array_values( $ids ) ) );
}

/**
 * Pede o PDF das etiquetas e baixa.
 *
 * @param string[] $ids     IDs das pré-postagens.
 * @param string[] $codigos Códigos de objeto (plano B, se a API não aceitar os IDs).
 * @return string|WP_Error O conteúdo do PDF.
 */
function mc_rotulos_pdf( $ids, $codigos = array() ) {
	$recibo = null;
	$erro   = null;

	foreach ( array( array( 'ids', $ids ), array( 'codigos', $codigos ) ) as $v ) {
		if ( ! $v[1] ) {
			continue;
		}

		$r = mc_chamar( 'POST', '/prepostagem/v1/prepostagens/rotulo/assincrono/pdf', array( 'corpo' => mc_rotulo_corpo( $v[1], $v[0] ) ) );

		if ( is_wp_error( $r ) ) {
			$erro = $r;

			// só vale tentar a outra forma se foi o formato que a API recusou
			if ( 'mc_http_400' !== $r->get_error_code() ) {
				return $r;
			}

			continue;
		}

		$c = is_array( $r['corpo'] ) ? $r['corpo'] : array();

		foreach ( array( 'idRecibo', 'recibo', 'id' ) as $k ) {
			if ( ! empty( $c[ $k ] ) ) {
				$recibo = (string) $c[ $k ];
				break 2;
			}
		}
	}

	if ( null === $recibo ) {
		return $erro ? $erro : new WP_Error( 'mc_rotulo', __( 'Os Correios não devolveram o recibo da etiqueta.', 'mineires-correios' ) );
	}

	// A etiqueta é feita em segundo plano: espera um pouco e tenta baixar.
	$espera = apply_filters( 'mc_rotulo_esperas', array( 2, 4, 8 ) );
	$ultimo = null;

	foreach ( $espera as $seg ) {
		if ( $seg > 0 ) {
			sleep( (int) $seg );
		}

		$d = mc_chamar( 'GET', '/prepostagem/v1/prepostagens/rotulo/download/assincrono/' . rawurlencode( $recibo ) );

		if ( is_wp_error( $d ) ) {
			$ultimo = $d;
			continue;
		}

		$pdf = mc_extrair_pdf( $d );

		if ( null !== $pdf ) {
			return $pdf;
		}

		$ultimo = new WP_Error( 'mc_rotulo_ainda', __( 'A etiqueta ainda está sendo preparada pelos Correios.', 'mineires-correios' ) );
	}

	return $ultimo ? $ultimo : new WP_Error( 'mc_rotulo_pdf', __( 'Não consegui baixar a etiqueta.', 'mineires-correios' ) );
}

/** Tira o PDF de uma resposta, venha ele cru ou em base64 dentro de um JSON. */
function mc_extrair_pdf( $resp ) {
	$bruto = isset( $resp['bruto'] ) ? (string) $resp['bruto'] : '';

	if ( 0 === strpos( $bruto, '%PDF' ) ) {
		return $bruto;
	}

	if ( is_array( $resp['corpo'] ) ) {
		foreach ( array( 'dados', 'arquivo', 'pdf', 'conteudo' ) as $k ) {
			if ( ! empty( $resp['corpo'][ $k ] ) && is_string( $resp['corpo'][ $k ] ) ) {
				$bin = base64_decode( $resp['corpo'][ $k ], true );

				if ( false !== $bin && 0 === strpos( $bin, '%PDF' ) ) {
					return $bin;
				}
			}
		}
	}

	return null;
}
