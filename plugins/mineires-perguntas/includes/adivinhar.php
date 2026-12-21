<?php
/**
 * Descobrir sozinho como o teste guarda uma pergunta.
 *
 * A versão anterior deixava isso por conta de quem instalava: era preciso
 * ler a inspeção e copiar os nomes à mão. Quem não fez isso importou cem
 * perguntas só com o enunciado, e elas apareceram no painel marcadas como
 * "Incompleta". Aqui o plugin lê uma pergunta verdadeira e propõe o mapa.
 *
 * @package MineiresPerguntas
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uma pergunta que NÃO tenha vindo de importador.
 *
 * Importante: se pegar uma das importadas, ela só tem o enunciado e os
 * campos que nós mesmos gravamos — e aí a adivinhação confirmaria o próprio
 * erro em vez de corrigi-lo.
 */
function mnp_pergunta_modelo( $tipo ) {
	$candidatas = get_posts( array(
		'post_type'      => $tipo,
		'post_status'    => 'any',
		'posts_per_page' => 25,
		'orderby'        => 'ID',
		'order'          => 'ASC',
	) );

	foreach ( $candidatas as $p ) {
		$meta = get_post_meta( $p->ID );

		if ( isset( $meta[ MNP_MARCA ] ) || isset( $meta[ MNP_MARCA_ANTIGA ] ) ) {
			continue;
		}

		if ( $meta ) {
			return $p;
		}
	}

	return null;
}

/** Separa o nome de um campo em "miolo" e "final": _tm_opt_a -> _tm_opt_ + a */
function mnp_partir_campo( $campo ) {
	if ( preg_match( '/^(.*?)([a-d]|[0-4])$/i', $campo, $m ) ) {
		return array( $m[1], strtolower( $m[2] ) );
	}

	return null;
}

/**
 * Olha os campos de uma pergunta e propõe um mapa.
 *
 * @return array|null
 */
function mnp_adivinhar( $tipo ) {
	$modelo = mnp_pergunta_modelo( $tipo );

	if ( ! $modelo ) {
		return null;
	}

	$bruto = get_post_meta( $modelo->ID );
	$valores = array();

	foreach ( $bruto as $campo => $lista ) {
		if ( '_' === substr( $campo, 0, 1 ) && in_array( $campo, array( '_edit_lock', '_edit_last' ), true ) ) {
			continue;
		}

		$valores[ $campo ] = maybe_unserialize( $lista[0] );
	}

	$palpite = array( 'modelo' => $modelo->ID, 'alt_modo' => '', 'alt_campos' => '',
		'alt_lista' => '', 'correta' => '', 'formato' => 'letra', 'justificativa' => '' );

	// 1. as alternativas num campo só, como lista de quatro
	foreach ( $valores as $campo => $v ) {
		if ( is_array( $v ) && count( $v ) >= 3 && count( $v ) <= 6 ) {
			$palpite['alt_modo'] = 'lista';
			$palpite['alt_lista'] = $campo;
			break;
		}
	}

	// 2. ou em quatro campos irmãos: mesmo miolo, finais a/b/c/d ou 1/2/3/4
	if ( ! $palpite['alt_modo'] ) {
		$familias = array();

		foreach ( $valores as $campo => $v ) {
			if ( ! is_string( $v ) ) {
				continue;
			}

			$partes = mnp_partir_campo( $campo );

			if ( $partes ) {
				$familias[ $partes[0] ][ $partes[1] ] = $campo;
			}
		}

		foreach ( $familias as $irmaos ) {
			if ( count( $irmaos ) < 4 ) {
				continue;
			}

			ksort( $irmaos );
			$quatro = array_slice( array_values( $irmaos ), 0, 4 );

			$palpite['alt_modo'] = 'campos';
			$palpite['alt_campos'] = implode( ', ', $quatro );
			break;
		}
	}

	$usados = array();

	if ( 'lista' === $palpite['alt_modo'] ) {
		$usados[] = $palpite['alt_lista'];
	} elseif ( $palpite['alt_campos'] ) {
		$usados = array_map( 'trim', explode( ',', $palpite['alt_campos'] ) );
	}

	// 3. a resposta: um campo curtinho, com uma letra A–D ou um dígito
	foreach ( $valores as $campo => $v ) {
		if ( in_array( $campo, $usados, true ) || ! is_string( $v ) ) {
			continue;
		}

		$v = trim( $v );

		if ( preg_match( '/^[A-Da-d]$/', $v ) ) {
			$palpite['correta'] = $campo;
			$palpite['formato'] = 'letra';
			$usados[] = $campo;
			break;
		}

		if ( preg_match( '/^[0-4]$/', $v ) ) {
			$palpite['correta'] = $campo;
			$palpite['formato'] = ( '0' === $v ) ? 'indice' : 'numero';
			$usados[] = $campo;
			break;
		}
	}

	// 4. a explicação: o campo de texto mais longo que sobrou
	$maior = 0;

	foreach ( $valores as $campo => $v ) {
		if ( in_array( $campo, $usados, true ) || ! is_string( $v ) ) {
			continue;
		}

		$tamanho = mb_strlen( trim( $v ) );

		if ( $tamanho > 25 && $tamanho > $maior ) {
			$maior = $tamanho;
			$palpite['justificativa'] = $campo;
		}
	}

	$palpite['completo'] = ( $palpite['alt_modo'] && $palpite['correta'] );

	return $palpite;
}
