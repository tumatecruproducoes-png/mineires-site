<?php
/**
 * O mapa: como o teste deste site guarda uma pergunta.
 *
 * Cada instalação do teste pode nomear os campos de um jeito. Em vez de
 * adivinhar, o plugin pergunta — e a tela de inspeção mostra os nomes de
 * verdade, lidos de uma pergunta que já existe.
 *
 * @package MineiresPerguntas
 */

defined( 'ABSPATH' ) || exit;

/** Valores de partida. São um palpite, e a inspeção serve para corrigi-los. */
function mnp_mapa_padrao() {
	return array(
		'tipo'          => 'tm_question',
		'alt_modo'      => 'campos',          // 'campos' (quatro) ou 'lista' (um só)
		'alt_campos'    => '_tm_a, _tm_b, _tm_c, _tm_d',
		'alt_lista'     => '_tm_options',
		'correta'       => '_tm_correct',
		'formato'       => 'letra',           // 'letra', 'indice' ou 'numero'
		'justificativa' => '_tm_rationale',
		'tema'          => '',                // taxonomia, ou vazio
		'situacao'      => 'publish',
		'conferido'     => 0,
	);
}

function mnp_mapa() {
	$salvo = get_option( 'mnp_mapa', array() );
	return wp_parse_args( is_array( $salvo ) ? $salvo : array(), mnp_mapa_padrao() );
}

function mnp_salvar_mapa( $novo ) {
	$padrao = mnp_mapa_padrao();
	$limpo  = array();

	foreach ( $padrao as $chave => $_ ) {
		$valor = isset( $novo[ $chave ] ) ? wp_unslash( $novo[ $chave ] ) : '';

		if ( 'conferido' === $chave ) {
			$limpo[ $chave ] = empty( $valor ) ? 0 : 1;
			continue;
		}

		if ( 'alt_modo' === $chave ) {
			$limpo[ $chave ] = ( 'lista' === $valor ) ? 'lista' : 'campos';
			continue;
		}

		if ( 'formato' === $chave ) {
			$limpo[ $chave ] = in_array( $valor, array( 'letra', 'indice', 'numero' ), true )
				? $valor : 'letra';
			continue;
		}

		if ( 'situacao' === $chave ) {
			$limpo[ $chave ] = ( 'draft' === $valor ) ? 'draft' : 'publish';
			continue;
		}

		$limpo[ $chave ] = sanitize_text_field( $valor );
	}

	// autoload desligado: isto só é lido na tela do importador, não em toda visita
	update_option( 'mnp_mapa', $limpo, false );

	return $limpo;
}

/** Os quatro campos das alternativas, já separados e na ordem A, B, C, D. */
function mnp_campos_alternativas( $mapa ) {
	$campos = array_values( array_filter( array_map( 'trim',
		explode( ',', (string) $mapa['alt_campos'] ) ) ) );

	return ( 4 === count( $campos ) ) ? $campos : array();
}
