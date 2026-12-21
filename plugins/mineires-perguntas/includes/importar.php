<?php
/**
 * Gravar as perguntas no site.
 *
 * @package MineiresPerguntas
 */

defined( 'ABSPATH' ) || exit;

/**
 * Já existe pergunta com esse enunciado?
 *
 * É o que permite rodar a importação de novo sem criar tudo em dobro — e
 * rodar de novo é comum, porque a importação vai em lotes.
 */
function mnp_ja_existe( $enunciado, $tipo ) {
	$achadas = get_posts( array(
		'post_type'      => $tipo,
		'post_status'    => 'any',
		'title'          => $enunciado,
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );

	return $achadas ? (int) $achadas[0] : 0;
}

/** Converte a letra da planilha para o formato que o teste espera. */
function mnp_valor_correta( $letra, $formato ) {
	$indice = array_search( strtoupper( trim( $letra ) ), array( 'A', 'B', 'C', 'D' ), true );

	if ( false === $indice ) {
		return '';
	}

	if ( 'indice' === $formato ) {
		return (string) $indice;
	}

	if ( 'numero' === $formato ) {
		return (string) ( $indice + 1 );
	}

	return strtoupper( trim( $letra ) );
}

/**
 * Cria uma pergunta.
 *
 * @return int|WP_Error id do post, 0 se já existia, ou erro.
 */
function mnp_gravar( $l, $mapa, $situacao = null ) {
	if ( mnp_ja_existe( $l['pergunta'], $mapa['tipo'] ) ) {
		return 0;
	}

	$id = wp_insert_post( array(
		'post_type'   => $mapa['tipo'],
		'post_status' => $situacao ? $situacao : $mapa['situacao'],
		'post_title'  => $l['pergunta'],
	), true );

	if ( is_wp_error( $id ) ) {
		return $id;
	}

	$alternativas = array( $l['a'], $l['b'], $l['c'], $l['d'] );

	if ( 'lista' === $mapa['alt_modo'] ) {
		update_post_meta( $id, $mapa['alt_lista'], $alternativas );
	} else {
		$campos = mnp_campos_alternativas( $mapa );

		foreach ( $campos as $i => $campo ) {
			update_post_meta( $id, $campo, $alternativas[ $i ] );
		}
	}

	if ( $mapa['correta'] ) {
		update_post_meta( $id, $mapa['correta'],
			mnp_valor_correta( $l['correta'], $mapa['formato'] ) );
	}

	if ( $mapa['justificativa'] && '' !== ( isset( $l['justificativa'] ) ? $l['justificativa'] : '' ) ) {
		update_post_meta( $id, $mapa['justificativa'], $l['justificativa'] );
	}

	if ( $mapa['tema'] && '' !== ( isset( $l['tema'] ) ? $l['tema'] : '' ) ) {
		wp_set_object_terms( $id, $l['tema'], $mapa['tema'] );
	}

	update_post_meta( $id, MNP_MARCA, MNP_VERSAO );

	return $id;
}

/**
 * Importa um lote.
 *
 * @return array{criadas:int, repetidas:int, erros:array, fim:bool, proximo:int}
 */
function mnp_importar_lote( $de = 0 ) {
	$linhas = mnp_ler_csv();

	if ( is_wp_error( $linhas ) ) {
		return array( 'criadas' => 0, 'repetidas' => 0,
			'erros' => array( $linhas->get_error_message() ), 'fim' => true, 'proximo' => 0 );
	}

	$mapa = mnp_mapa();
	$lote = array_slice( $linhas, max( 0, (int) $de ), MNP_LOTE );

	$criadas = 0;
	$repetidas = 0;
	$erros = array();

	foreach ( $lote as $l ) {
		$id = mnp_gravar( $l, $mapa );

		if ( is_wp_error( $id ) ) {
			$erros[] = $l['pergunta'] . ' — ' . $id->get_error_message();
			continue;
		}

		if ( 0 === $id ) {
			++$repetidas;
			continue;
		}

		++$criadas;
	}

	$proximo = $de + MNP_LOTE;

	return array(
		'criadas'   => $criadas,
		'repetidas' => $repetidas,
		'erros'     => $erros,
		'fim'       => $proximo >= count( $linhas ),
		'proximo'   => $proximo,
		'total'     => count( $linhas ),
	);
}

/** Os ids das perguntas que vieram de um importador — deste ou do anterior. */
function mnp_ids_importados( $quantas = 100 ) {
	$mapa = mnp_mapa();
	$ids = array();

	foreach ( array( MNP_MARCA, MNP_MARCA_ANTIGA ) as $carimbo ) {
		$achados = get_posts( array(
			'post_type'      => $mapa['tipo'],
			'post_status'    => 'any',
			'posts_per_page' => $quantas,
			'fields'         => 'ids',
			'meta_key'       => $carimbo, // phpcs:ignore WordPress.DB.SlowDBQuery
			'no_found_rows'  => true,
		) );

		$ids = array_merge( $ids, $achados );
	}

	return array_values( array_unique( $ids ) );
}

/** Apaga só as perguntas que um importador criou. */
function mnp_desfazer() {
	$ids = mnp_ids_importados( 100 );

	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}

	return count( $ids );
}

/** Quantas perguntas no site vieram de um importador. */
function mnp_quantas_importadas() {
	return count( mnp_ids_importados( 500 ) );
}
