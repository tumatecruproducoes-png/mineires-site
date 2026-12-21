<?php
/**
 * Gerador de QR Code em PHP puro (modo byte), sem dependências externas.
 *
 * Implementa a norma ISO/IEC 18004 para as versões 1 a 20, nos quatro níveis
 * de correção de erros (L, M, Q, H). Não usa GD, Imagick nem rede: a saída é
 * um <svg> inline montado apenas com strings.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Tabelas por versão
 * ---------------------------------------------------------------------- */

/**
 * Tabela de blocos Reed-Solomon por versão e nível de correção.
 *
 * Cada entrada é: array( total de codewords, codewords de dados,
 * codewords de ECC por bloco, array de grupos array( nº de blocos,
 * codewords de dados por bloco ) ).
 *
 * @return array
 */
function tm_qr_rs_table() {
	static $table = null;

	if ( null !== $table ) {
		return $table;
	}

	$table = array(
		1  => array(
			'L' => array( 26, 19, 7, array( array( 1, 19 ) ) ),
			'M' => array( 26, 16, 10, array( array( 1, 16 ) ) ),
			'Q' => array( 26, 13, 13, array( array( 1, 13 ) ) ),
			'H' => array( 26, 9, 17, array( array( 1, 9 ) ) ),
		),
		2  => array(
			'L' => array( 44, 34, 10, array( array( 1, 34 ) ) ),
			'M' => array( 44, 28, 16, array( array( 1, 28 ) ) ),
			'Q' => array( 44, 22, 22, array( array( 1, 22 ) ) ),
			'H' => array( 44, 16, 28, array( array( 1, 16 ) ) ),
		),
		3  => array(
			'L' => array( 70, 55, 15, array( array( 1, 55 ) ) ),
			'M' => array( 70, 44, 26, array( array( 1, 44 ) ) ),
			'Q' => array( 70, 34, 18, array( array( 2, 17 ) ) ),
			'H' => array( 70, 26, 22, array( array( 2, 13 ) ) ),
		),
		4  => array(
			'L' => array( 100, 80, 20, array( array( 1, 80 ) ) ),
			'M' => array( 100, 64, 18, array( array( 2, 32 ) ) ),
			'Q' => array( 100, 48, 26, array( array( 2, 24 ) ) ),
			'H' => array( 100, 36, 16, array( array( 4, 9 ) ) ),
		),
		5  => array(
			'L' => array( 134, 108, 26, array( array( 1, 108 ) ) ),
			'M' => array( 134, 86, 24, array( array( 2, 43 ) ) ),
			'Q' => array( 134, 62, 18, array( array( 2, 15 ), array( 2, 16 ) ) ),
			'H' => array( 134, 46, 22, array( array( 2, 11 ), array( 2, 12 ) ) ),
		),
		6  => array(
			'L' => array( 172, 136, 18, array( array( 2, 68 ) ) ),
			'M' => array( 172, 108, 16, array( array( 4, 27 ) ) ),
			'Q' => array( 172, 76, 24, array( array( 4, 19 ) ) ),
			'H' => array( 172, 60, 28, array( array( 4, 15 ) ) ),
		),
		7  => array(
			'L' => array( 196, 156, 20, array( array( 2, 78 ) ) ),
			'M' => array( 196, 124, 18, array( array( 4, 31 ) ) ),
			'Q' => array( 196, 88, 18, array( array( 2, 14 ), array( 4, 15 ) ) ),
			'H' => array( 196, 66, 26, array( array( 4, 13 ), array( 1, 14 ) ) ),
		),
		8  => array(
			'L' => array( 242, 194, 24, array( array( 2, 97 ) ) ),
			'M' => array( 242, 154, 22, array( array( 2, 38 ), array( 2, 39 ) ) ),
			'Q' => array( 242, 110, 22, array( array( 4, 18 ), array( 2, 19 ) ) ),
			'H' => array( 242, 86, 26, array( array( 4, 14 ), array( 2, 15 ) ) ),
		),
		9  => array(
			'L' => array( 292, 232, 30, array( array( 2, 116 ) ) ),
			'M' => array( 292, 182, 22, array( array( 3, 36 ), array( 2, 37 ) ) ),
			'Q' => array( 292, 132, 20, array( array( 4, 16 ), array( 4, 17 ) ) ),
			'H' => array( 292, 100, 24, array( array( 4, 12 ), array( 4, 13 ) ) ),
		),
		10 => array(
			'L' => array( 346, 274, 18, array( array( 2, 68 ), array( 2, 69 ) ) ),
			'M' => array( 346, 216, 26, array( array( 4, 43 ), array( 1, 44 ) ) ),
			'Q' => array( 346, 154, 24, array( array( 6, 19 ), array( 2, 20 ) ) ),
			'H' => array( 346, 122, 28, array( array( 6, 15 ), array( 2, 16 ) ) ),
		),
		11 => array(
			'L' => array( 404, 324, 20, array( array( 4, 81 ) ) ),
			'M' => array( 404, 254, 30, array( array( 1, 50 ), array( 4, 51 ) ) ),
			'Q' => array( 404, 180, 28, array( array( 4, 22 ), array( 4, 23 ) ) ),
			'H' => array( 404, 140, 24, array( array( 3, 12 ), array( 8, 13 ) ) ),
		),
		12 => array(
			'L' => array( 466, 370, 24, array( array( 2, 92 ), array( 2, 93 ) ) ),
			'M' => array( 466, 290, 22, array( array( 6, 36 ), array( 2, 37 ) ) ),
			'Q' => array( 466, 206, 26, array( array( 4, 20 ), array( 6, 21 ) ) ),
			'H' => array( 466, 158, 28, array( array( 7, 14 ), array( 4, 15 ) ) ),
		),
		13 => array(
			'L' => array( 532, 428, 26, array( array( 4, 107 ) ) ),
			'M' => array( 532, 334, 22, array( array( 8, 37 ), array( 1, 38 ) ) ),
			'Q' => array( 532, 244, 24, array( array( 8, 20 ), array( 4, 21 ) ) ),
			'H' => array( 532, 180, 22, array( array( 12, 11 ), array( 4, 12 ) ) ),
		),
		14 => array(
			'L' => array( 581, 461, 30, array( array( 3, 115 ), array( 1, 116 ) ) ),
			'M' => array( 581, 365, 24, array( array( 4, 40 ), array( 5, 41 ) ) ),
			'Q' => array( 581, 261, 20, array( array( 11, 16 ), array( 5, 17 ) ) ),
			'H' => array( 581, 197, 24, array( array( 11, 12 ), array( 5, 13 ) ) ),
		),
		15 => array(
			'L' => array( 655, 523, 22, array( array( 5, 87 ), array( 1, 88 ) ) ),
			'M' => array( 655, 415, 24, array( array( 5, 41 ), array( 5, 42 ) ) ),
			'Q' => array( 655, 295, 30, array( array( 5, 24 ), array( 7, 25 ) ) ),
			'H' => array( 655, 223, 24, array( array( 11, 12 ), array( 7, 13 ) ) ),
		),
		16 => array(
			'L' => array( 733, 589, 24, array( array( 5, 98 ), array( 1, 99 ) ) ),
			'M' => array( 733, 453, 28, array( array( 7, 45 ), array( 3, 46 ) ) ),
			'Q' => array( 733, 325, 24, array( array( 15, 19 ), array( 2, 20 ) ) ),
			'H' => array( 733, 253, 30, array( array( 3, 15 ), array( 13, 16 ) ) ),
		),
		17 => array(
			'L' => array( 815, 647, 28, array( array( 1, 107 ), array( 5, 108 ) ) ),
			'M' => array( 815, 507, 28, array( array( 10, 46 ), array( 1, 47 ) ) ),
			'Q' => array( 815, 367, 28, array( array( 1, 22 ), array( 15, 23 ) ) ),
			'H' => array( 815, 283, 28, array( array( 2, 14 ), array( 17, 15 ) ) ),
		),
		18 => array(
			'L' => array( 901, 721, 30, array( array( 5, 120 ), array( 1, 121 ) ) ),
			'M' => array( 901, 563, 26, array( array( 9, 43 ), array( 4, 44 ) ) ),
			'Q' => array( 901, 397, 28, array( array( 17, 22 ), array( 1, 23 ) ) ),
			'H' => array( 901, 313, 28, array( array( 2, 14 ), array( 19, 15 ) ) ),
		),
		19 => array(
			'L' => array( 991, 795, 28, array( array( 3, 113 ), array( 4, 114 ) ) ),
			'M' => array( 991, 627, 26, array( array( 3, 44 ), array( 11, 45 ) ) ),
			'Q' => array( 991, 445, 26, array( array( 17, 21 ), array( 4, 22 ) ) ),
			'H' => array( 991, 341, 26, array( array( 9, 13 ), array( 16, 14 ) ) ),
		),
		20 => array(
			'L' => array( 1085, 861, 28, array( array( 3, 107 ), array( 5, 108 ) ) ),
			'M' => array( 1085, 669, 26, array( array( 3, 41 ), array( 13, 42 ) ) ),
			'Q' => array( 1085, 485, 30, array( array( 15, 24 ), array( 5, 25 ) ) ),
			'H' => array( 1085, 385, 28, array( array( 15, 15 ), array( 10, 16 ) ) ),
		),
	);

	return $table;
}

/**
 * Coordenadas centrais dos padrões de alinhamento por versão.
 *
 * @param int $version Versão do QR (1..20).
 * @return array Lista de coordenadas (linhas e colunas combinadas).
 */
function tm_qr_align_positions( $version ) {
	static $table = array(
		1  => array(),
		2  => array( 6, 18 ),
		3  => array( 6, 22 ),
		4  => array( 6, 26 ),
		5  => array( 6, 30 ),
		6  => array( 6, 34 ),
		7  => array( 6, 22, 38 ),
		8  => array( 6, 24, 42 ),
		9  => array( 6, 26, 46 ),
		10 => array( 6, 28, 50 ),
		11 => array( 6, 30, 54 ),
		12 => array( 6, 32, 58 ),
		13 => array( 6, 34, 62 ),
		14 => array( 6, 26, 46, 66 ),
		15 => array( 6, 26, 48, 70 ),
		16 => array( 6, 26, 50, 74 ),
		17 => array( 6, 30, 54, 78 ),
		18 => array( 6, 30, 56, 82 ),
		19 => array( 6, 30, 58, 86 ),
		20 => array( 6, 34, 62, 90 ),
	);

	return isset( $table[ $version ] ) ? $table[ $version ] : array();
}

/**
 * Valor de 2 bits do nível de correção usado na informação de formato.
 *
 * @param string $ecc Nível 'L', 'M', 'Q' ou 'H'.
 * @return int
 */
function tm_qr_ecc_bits( $ecc ) {
	$map = array(
		'L' => 1,
		'M' => 0,
		'Q' => 3,
		'H' => 2,
	);

	return isset( $map[ $ecc ] ) ? $map[ $ecc ] : 0;
}

/* -------------------------------------------------------------------------
 * Aritmética em GF(256)
 * ---------------------------------------------------------------------- */

/**
 * Tabelas de exponencial e logaritmo de GF(256) (polinômio 0x11D).
 *
 * @return array array( $exp, $log )
 */
function tm_qr_gf_tables() {
	static $tables = null;

	if ( null !== $tables ) {
		return $tables;
	}

	$exp = array_fill( 0, 512, 0 );
	$log = array_fill( 0, 256, 0 );
	$x   = 1;

	for ( $i = 0; $i < 255; $i++ ) {
		$exp[ $i ]   = $x;
		$log[ $x ]   = $i;
		$x         <<= 1;
		if ( $x & 0x100 ) {
			$x ^= 0x11D;
		}
	}

	for ( $i = 255; $i < 512; $i++ ) {
		$exp[ $i ] = $exp[ $i - 255 ];
	}

	$tables = array( $exp, $log );

	return $tables;
}

/**
 * Multiplica dois elementos de GF(256).
 *
 * @param int $a Primeiro fator.
 * @param int $b Segundo fator.
 * @return int
 */
function tm_qr_gf_mul( $a, $b ) {
	if ( 0 === $a || 0 === $b ) {
		return 0;
	}

	list( $exp, $log ) = tm_qr_gf_tables();

	return $exp[ $log[ $a ] + $log[ $b ] ];
}

/**
 * Polinômio gerador de Reed-Solomon para o grau pedido.
 *
 * g(x) = (x - a^0)(x - a^1)...(x - a^(n-1)) sobre GF(256).
 *
 * @param int $degree Quantidade de codewords de ECC.
 * @return array Coeficientes, do maior para o menor grau.
 */
function tm_qr_rs_generator( $degree ) {
	static $cache = array();

	if ( isset( $cache[ $degree ] ) ) {
		return $cache[ $degree ];
	}

	list( $exp, $log ) = tm_qr_gf_tables();

	$poly = array( 1 );

	for ( $i = 0; $i < $degree; $i++ ) {
		$next = array_fill( 0, count( $poly ) + 1, 0 );

		foreach ( $poly as $k => $coef ) {
			$next[ $k ]     ^= tm_qr_gf_mul( $coef, 1 );
			$next[ $k + 1 ] ^= tm_qr_gf_mul( $coef, $exp[ $i ] );
		}

		$poly = $next;
	}

	$cache[ $degree ] = $poly;

	return $poly;
}

/**
 * Calcula os codewords de correção de erro de um bloco de dados.
 *
 * @param array $block     Codewords de dados (inteiros 0..255).
 * @param int   $ecc_count Quantidade de codewords de ECC a gerar.
 * @return array
 */
function tm_qr_rs_ecc( $block, $ecc_count ) {
	$gen  = tm_qr_rs_generator( $ecc_count );
	$rest = array_merge( $block, array_fill( 0, $ecc_count, 0 ) );
	$len  = count( $block );

	for ( $i = 0; $i < $len; $i++ ) {
		$factor = $rest[ $i ];

		if ( 0 === $factor ) {
			continue;
		}

		foreach ( $gen as $k => $coef ) {
			$rest[ $i + $k ] ^= tm_qr_gf_mul( $coef, $factor );
		}
	}

	return array_slice( $rest, $len, $ecc_count );
}

/* -------------------------------------------------------------------------
 * Codificação dos dados
 * ---------------------------------------------------------------------- */

/**
 * Menor versão (1..20) capaz de guardar os dados no nível pedido.
 *
 * @param int    $length Quantidade de bytes do conteúdo.
 * @param string $ecc    Nível de correção.
 * @return int|false Versão escolhida ou false se não couber.
 */
function tm_qr_pick_version( $length, $ecc ) {
	$table = tm_qr_rs_table();

	for ( $version = 1; $version <= 20; $version++ ) {
		$count_bits   = ( $version <= 9 ) ? 8 : 16;
		$needed_bits  = 4 + $count_bits + ( 8 * $length );
		$capacity_bits = $table[ $version ][ $ecc ][1] * 8;

		if ( $needed_bits <= $capacity_bits ) {
			return $version;
		}
	}

	return false;
}

/**
 * Monta o fluxo final de codewords (dados + ECC já intercalados).
 *
 * @param string $data    Conteúdo em bytes.
 * @param int    $version Versão do QR.
 * @param string $ecc     Nível de correção.
 * @return array Lista de codewords.
 */
function tm_qr_codewords( $data, $version, $ecc ) {
	$table  = tm_qr_rs_table();
	$spec   = $table[ $version ][ $ecc ];
	$groups = $spec[3];
	$ecc_cw = $spec[2];

	$count_bits = ( $version <= 9 ) ? 8 : 16;
	$length     = strlen( $data );

	// Fluxo de bits: indicador de modo (0100), contador e os bytes.
	$bits = '0100';
	$bits .= str_pad( decbin( $length ), $count_bits, '0', STR_PAD_LEFT );

	for ( $i = 0; $i < $length; $i++ ) {
		$bits .= str_pad( decbin( ord( $data[ $i ] ) ), 8, '0', STR_PAD_LEFT );
	}

	$limit = $spec[1] * 8;

	// Terminador: até quatro zeros, sem estourar a capacidade.
	$bits .= str_repeat( '0', min( 4, $limit - strlen( $bits ) ) );

	// Completa até fechar o byte.
	$rest = strlen( $bits ) % 8;
	if ( $rest ) {
		$bits .= str_repeat( '0', 8 - $rest );
	}

	// Bytes de preenchimento alternados 0xEC / 0x11.
	$fill = intdiv( $limit - strlen( $bits ), 8 );
	for ( $i = 0; $i < $fill; $i++ ) {
		$bits .= ( 0 === $i % 2 ) ? '11101100' : '00010001';
	}

	// Converte o fluxo em codewords.
	$stream = array();
	$total  = strlen( $bits ) / 8;
	for ( $i = 0; $i < $total; $i++ ) {
		$stream[] = bindec( substr( $bits, $i * 8, 8 ) );
	}

	// Divide em blocos conforme a tabela de grupos.
	$data_blocks = array();
	$ecc_blocks  = array();
	$offset      = 0;
	$max_data    = 0;

	foreach ( $groups as $group ) {
		list( $block_count, $block_size ) = $group;

		for ( $b = 0; $b < $block_count; $b++ ) {
			$block         = array_slice( $stream, $offset, $block_size );
			$offset       += $block_size;
			$data_blocks[] = $block;
			$ecc_blocks[]  = tm_qr_rs_ecc( $block, $ecc_cw );
			$max_data      = max( $max_data, $block_size );
		}
	}

	// Intercala: primeiro os dados, depois o ECC.
	$out = array();

	for ( $i = 0; $i < $max_data; $i++ ) {
		foreach ( $data_blocks as $block ) {
			if ( $i < count( $block ) ) {
				$out[] = $block[ $i ];
			}
		}
	}

	for ( $i = 0; $i < $ecc_cw; $i++ ) {
		foreach ( $ecc_blocks as $block ) {
			$out[] = $block[ $i ];
		}
	}

	return $out;
}

/* -------------------------------------------------------------------------
 * Informação de formato e de versão (BCH)
 * ---------------------------------------------------------------------- */

/**
 * Número de bits significativos de um inteiro.
 *
 * @param int $value Valor.
 * @return int
 */
function tm_qr_bch_digit( $value ) {
	$digit = 0;

	while ( 0 !== $value ) {
		$digit++;
		$value >>= 1;
	}

	return $digit;
}

/**
 * Informação de formato: BCH(15,5) com máscara 0x5412.
 *
 * @param int $data Nível de correção (2 bits) e máscara (3 bits).
 * @return int Quinze bits.
 */
function tm_qr_format_bits( $data ) {
	$g15 = 0x537; // 1335.
	$d   = $data << 10;

	while ( tm_qr_bch_digit( $d ) - tm_qr_bch_digit( $g15 ) >= 0 ) {
		$d ^= $g15 << ( tm_qr_bch_digit( $d ) - tm_qr_bch_digit( $g15 ) );
	}

	return ( ( ( $data << 10 ) | $d ) ^ 0x5412 );
}

/**
 * Informação de versão: BCH(18,6), usada a partir da versão 7.
 *
 * @param int $version Versão do QR.
 * @return int Dezoito bits.
 */
function tm_qr_version_bits( $version ) {
	$g18 = 0x1F25; // 7973.
	$d   = $version << 12;

	while ( tm_qr_bch_digit( $d ) - tm_qr_bch_digit( $g18 ) >= 0 ) {
		$d ^= $g18 << ( tm_qr_bch_digit( $d ) - tm_qr_bch_digit( $g18 ) );
	}

	return ( ( $version << 12 ) | $d );
}

/* -------------------------------------------------------------------------
 * Desenho da matriz
 * ---------------------------------------------------------------------- */

/**
 * Matriz com apenas os padrões fixos (localização, alinhamento e tempo).
 *
 * Posições ainda livres ficam com null.
 *
 * @param int $version Versão do QR.
 * @return array
 */
function tm_qr_template( $version ) {
	static $cache = array();

	if ( isset( $cache[ $version ] ) ) {
		return $cache[ $version ];
	}

	$size   = $version * 4 + 17;
	$matrix = array();

	for ( $r = 0; $r < $size; $r++ ) {
		$matrix[ $r ] = array_fill( 0, $size, null );
	}

	// Três padrões de localização com seus separadores.
	$corners = array( array( 0, 0 ), array( $size - 7, 0 ), array( 0, $size - 7 ) );

	foreach ( $corners as $corner ) {
		list( $row, $col ) = $corner;

		for ( $r = -1; $r <= 7; $r++ ) {
			if ( $row + $r <= -1 || $row + $r >= $size ) {
				continue;
			}

			for ( $c = -1; $c <= 7; $c++ ) {
				if ( $col + $c <= -1 || $col + $c >= $size ) {
					continue;
				}

				$dark = ( $r >= 0 && $r <= 6 && ( 0 === $c || 6 === $c ) )
					|| ( $c >= 0 && $c <= 6 && ( 0 === $r || 6 === $r ) )
					|| ( $r >= 2 && $r <= 4 && $c >= 2 && $c <= 4 );

				$matrix[ $row + $r ][ $col + $c ] = $dark ? 1 : 0;
			}
		}
	}

	// Padrões de alinhamento (pula os que caem sobre os localizadores).
	$positions = tm_qr_align_positions( $version );

	foreach ( $positions as $row ) {
		foreach ( $positions as $col ) {
			if ( null !== $matrix[ $row ][ $col ] ) {
				continue;
			}

			for ( $r = -2; $r <= 2; $r++ ) {
				for ( $c = -2; $c <= 2; $c++ ) {
					$dark = ( -2 === $r || 2 === $r || -2 === $c || 2 === $c || ( 0 === $r && 0 === $c ) );

					$matrix[ $row + $r ][ $col + $c ] = $dark ? 1 : 0;
				}
			}
		}
	}

	// Padrões de tempo.
	for ( $i = 8; $i < $size - 8; $i++ ) {
		if ( null === $matrix[ $i ][6] ) {
			$matrix[ $i ][6] = ( 0 === $i % 2 ) ? 1 : 0;
		}

		if ( null === $matrix[6][ $i ] ) {
			$matrix[6][ $i ] = ( 0 === $i % 2 ) ? 1 : 0;
		}
	}

	$cache[ $version ] = $matrix;

	return $matrix;
}

/**
 * Monta a matriz completa para uma máscara.
 *
 * Quando $test é verdadeiro, as áreas de formato e de versão ficam claras —
 * é assim que a pontuação das máscaras é calculada, para que a escolha
 * dependa só dos dados e dos padrões fixos.
 *
 * @param int   $version   Versão do QR.
 * @param array $codewords Codewords já intercalados.
 * @param string $ecc      Nível de correção.
 * @param int   $mask      Máscara 0..7.
 * @param bool  $test      Modo de avaliação.
 * @return array Matriz de 0/1.
 */
function tm_qr_build( $version, $codewords, $ecc, $mask, $test = false ) {
	$size   = $version * 4 + 17;
	$matrix = tm_qr_template( $version );

	// Informação de formato (15 bits), gravada em dois lugares.
	$bits = tm_qr_format_bits( ( tm_qr_ecc_bits( $ecc ) << 3 ) | $mask );

	for ( $i = 0; $i < 15; $i++ ) {
		$mod = ( ! $test && 1 === ( ( $bits >> $i ) & 1 ) ) ? 1 : 0;

		if ( $i < 6 ) {
			$matrix[ $i ][8] = $mod;
		} elseif ( $i < 8 ) {
			$matrix[ $i + 1 ][8] = $mod;
		} else {
			$matrix[ $size - 15 + $i ][8] = $mod;
		}

		if ( $i < 8 ) {
			$matrix[8][ $size - $i - 1 ] = $mod;
		} elseif ( 8 === $i ) {
			$matrix[8][ 15 - $i ] = $mod;
		} else {
			$matrix[8][ 15 - $i - 1 ] = $mod;
		}
	}

	// Módulo escuro fixo.
	$matrix[ $size - 8 ][8] = $test ? 0 : 1;

	// Informação de versão (18 bits) a partir da versão 7.
	if ( $version >= 7 ) {
		$vbits = tm_qr_version_bits( $version );

		for ( $i = 0; $i < 18; $i++ ) {
			$mod = ( ! $test && 1 === ( ( $vbits >> $i ) & 1 ) ) ? 1 : 0;

			$matrix[ intdiv( $i, 3 ) ][ ( $i % 3 ) + $size - 11 ]   = $mod;
			$matrix[ ( $i % 3 ) + $size - 11 ][ intdiv( $i, 3 ) ] = $mod;
		}
	}

	// Distribuição dos dados em zigue-zague, da direita para a esquerda.
	$inc        = -1;
	$row        = $size - 1;
	$bit_index  = 7;
	$byte_index = 0;
	$total      = count( $codewords );

	for ( $base = $size - 1; $base > 0; $base -= 2 ) {
		// A coluna 6 é o padrão de tempo vertical: salta-se uma casa à esquerda.
		$col = ( $base <= 6 ) ? $base - 1 : $base;

		$cols = array( $col, $col - 1 );

		while ( true ) {
			foreach ( $cols as $c ) {
				if ( null !== $matrix[ $row ][ $c ] ) {
					continue;
				}

				$dark = false;

				if ( $byte_index < $total ) {
					$dark = 1 === ( ( $codewords[ $byte_index ] >> $bit_index ) & 1 );
				}

				if ( tm_qr_mask( $mask, $row, $c ) ) {
					$dark = ! $dark;
				}

				$matrix[ $row ][ $c ] = $dark ? 1 : 0;
				$bit_index--;

				if ( -1 === $bit_index ) {
					$byte_index++;
					$bit_index = 7;
				}
			}

			$row += $inc;

			if ( $row < 0 || $row >= $size ) {
				$row -= $inc;
				$inc  = -$inc;
				break;
			}
		}
	}

	return $matrix;
}

/**
 * Regras das oito máscaras padrão.
 *
 * @param int $pattern Máscara 0..7.
 * @param int $i       Linha.
 * @param int $j       Coluna.
 * @return bool Verdadeiro quando o módulo deve ser invertido.
 */
function tm_qr_mask( $pattern, $i, $j ) {
	switch ( $pattern ) {
		case 0:
			return 0 === ( $i + $j ) % 2;
		case 1:
			return 0 === $i % 2;
		case 2:
			return 0 === $j % 3;
		case 3:
			return 0 === ( $i + $j ) % 3;
		case 4:
			return 0 === ( intdiv( $i, 2 ) + intdiv( $j, 3 ) ) % 2;
		case 5:
			return 0 === ( ( $i * $j ) % 2 ) + ( ( $i * $j ) % 3 );
		case 6:
			return 0 === ( ( ( $i * $j ) % 2 ) + ( ( $i * $j ) % 3 ) ) % 2;
		case 7:
			return 0 === ( ( ( $i * $j ) % 3 ) + ( ( $i + $j ) % 2 ) ) % 2;
	}

	return false;
}

/**
 * Pontuação de penalidade da matriz (as quatro regras da norma).
 *
 * Quanto menor, melhor a máscara.
 *
 * @param array $matrix Matriz de 0/1.
 * @return int
 */
function tm_qr_penalty( $matrix ) {
	$size  = count( $matrix );
	$score = 0;

	// Regra 1: sequências de cinco ou mais módulos iguais em linha ou coluna.
	for ( $r = 0; $r < $size; $r++ ) {
		$previous = $matrix[ $r ][0];
		$run      = 0;

		for ( $c = 0; $c < $size; $c++ ) {
			if ( $matrix[ $r ][ $c ] === $previous ) {
				$run++;
			} else {
				if ( $run >= 5 ) {
					$score += $run - 2;
				}
				$run      = 1;
				$previous = $matrix[ $r ][ $c ];
			}
		}

		if ( $run >= 5 ) {
			$score += $run - 2;
		}
	}

	for ( $c = 0; $c < $size; $c++ ) {
		$previous = $matrix[0][ $c ];
		$run      = 0;

		for ( $r = 0; $r < $size; $r++ ) {
			if ( $matrix[ $r ][ $c ] === $previous ) {
				$run++;
			} else {
				if ( $run >= 5 ) {
					$score += $run - 2;
				}
				$run      = 1;
				$previous = $matrix[ $r ][ $c ];
			}
		}

		if ( $run >= 5 ) {
			$score += $run - 2;
		}
	}

	// Regra 2: blocos 2x2 da mesma cor.
	for ( $r = 0; $r < $size - 1; $r++ ) {
		$this_row = $matrix[ $r ];
		$next_row = $matrix[ $r + 1 ];

		for ( $c = 0; $c < $size - 1; $c++ ) {
			$value = $this_row[ $c ];

			if ( $this_row[ $c + 1 ] === $value && $next_row[ $c ] === $value && $next_row[ $c + 1 ] === $value ) {
				$score += 3;
			}
		}
	}

	// Regra 3: padrão 1:1:3:1:1 cercado por quatro módulos claros.
	for ( $r = 0; $r < $size; $r++ ) {
		$row = $matrix[ $r ];

		for ( $c = 0; $c <= $size - 11; $c++ ) {
			if ( tm_qr_finder_like( $row, $c ) ) {
				$score += 40;
			}
		}
	}

	for ( $c = 0; $c < $size; $c++ ) {
		$column = array();

		for ( $r = 0; $r < $size; $r++ ) {
			$column[] = $matrix[ $r ][ $c ];
		}

		for ( $r = 0; $r <= $size - 11; $r++ ) {
			if ( tm_qr_finder_like( $column, $r ) ) {
				$score += 40;
			}
		}
	}

	// Regra 4: desequilíbrio entre módulos escuros e claros.
	$dark = 0;

	foreach ( $matrix as $row ) {
		$dark += array_sum( $row );
	}

	$percent = ( $dark / ( $size * $size ) ) * 100;
	$rating  = (int) ( abs( $percent - 50 ) / 5 );

	$score += $rating * 10;

	return $score;
}

/**
 * Verifica os dois padrões proibidos a partir de um deslocamento.
 *
 * 10111010000 ou 00001011101.
 *
 * @param array $line   Linha ou coluna da matriz.
 * @param int   $offset Posição inicial.
 * @return bool
 */
function tm_qr_finder_like( $line, $offset ) {
	if ( $line[ $offset + 1 ] || ! $line[ $offset + 4 ] || $line[ $offset + 5 ] || ! $line[ $offset + 6 ] || $line[ $offset + 9 ] ) {
		return false;
	}

	$first = $line[ $offset ] && $line[ $offset + 2 ] && $line[ $offset + 3 ]
		&& ! $line[ $offset + 7 ] && ! $line[ $offset + 8 ] && ! $line[ $offset + 10 ];

	$second = ! $line[ $offset ] && ! $line[ $offset + 2 ] && ! $line[ $offset + 3 ]
		&& $line[ $offset + 7 ] && $line[ $offset + 8 ] && $line[ $offset + 10 ];

	return $first || $second;
}

/* -------------------------------------------------------------------------
 * API pública
 * ---------------------------------------------------------------------- */

/**
 * Devolve a matriz de módulos do QR (array de arrays de 0/1).
 *
 * @param string $data Texto a codificar (byte mode, UTF-8).
 * @param string $ecc  'L', 'M', 'Q' ou 'H'. Padrão 'M'.
 * @return array|false false se o texto não couber.
 */
function tm_qr_matrix( $data, $ecc = 'M' ) {
	$data = (string) $data;
	$ecc  = strtoupper( (string) $ecc );

	if ( ! in_array( $ecc, array( 'L', 'M', 'Q', 'H' ), true ) ) {
		$ecc = 'M';
	}

	$version = tm_qr_pick_version( strlen( $data ), $ecc );

	if ( false === $version ) {
		return false;
	}

	$codewords = tm_qr_codewords( $data, $version, $ecc );

	// Escolhe a máscara de menor penalidade.
	$best  = 0;
	$lower = null;

	for ( $mask = 0; $mask < 8; $mask++ ) {
		$score = tm_qr_penalty( tm_qr_build( $version, $codewords, $ecc, $mask, true ) );

		if ( null === $lower || $score < $lower ) {
			$lower = $score;
			$best  = $mask;
		}
	}

	return tm_qr_build( $version, $codewords, $ecc, $best, false );
}

/**
 * Devolve o QR como <svg> inline, pronto para imprimir.
 *
 * @param string $data Texto a codificar.
 * @param array  $args 'size' (px ou qualquer unidade CSS, padrão '100%'),
 *                     'margin' (quiet zone em módulos, padrão 2),
 *                     'dark' (cor, padrão '#2b2b2b'), 'light' (cor ou '' para transparente),
 *                     'ecc' ('L'|'M'|'Q'|'H', padrão 'M'), 'class' (classe CSS).
 * @return string
 */
function tm_qr_svg( $data, $args = array() ) {
	$defaults = array(
		'size'   => '100%',
		'margin' => 2,
		'dark'   => '#2b2b2b',
		'light'  => '#ffffff',
		'ecc'    => 'M',
		'class'  => '',
	);

	$args = array_merge( $defaults, is_array( $args ) ? $args : array() );

	$matrix = tm_qr_matrix( $data, $args['ecc'] );

	if ( false === $matrix ) {
		return '';
	}

	$size   = count( $matrix );
	$margin = max( 0, (int) $args['margin'] );
	$total  = $size + ( 2 * $margin );

	$rects = '';

	// Junta módulos escuros vizinhos na horizontal num único <rect>.
	foreach ( $matrix as $r => $row ) {
		$run = 0;

		for ( $c = 0; $c <= $size; $c++ ) {
			$dark = ( $c < $size ) && $row[ $c ];

			if ( $dark ) {
				$run++;
				continue;
			}

			if ( $run > 0 ) {
				$rects .= '<rect x="' . ( $margin + $c - $run ) . '" y="' . ( $margin + $r ) . '" width="' . $run . '" height="1"/>';
				$run    = 0;
			}
		}
	}

	$esc = function_exists( 'esc_attr' ) ? 'esc_attr' : 'htmlspecialchars';

	$attributes  = ' xmlns="http://www.w3.org/2000/svg"';
	$attributes .= ' viewBox="0 0 ' . $total . ' ' . $total . '"';
	$attributes .= ' width="' . call_user_func( $esc, $args['size'] ) . '"';
	$attributes .= ' height="' . call_user_func( $esc, $args['size'] ) . '"';
	$attributes .= ' shape-rendering="crispEdges"';
	$attributes .= ' preserveAspectRatio="xMidYMid meet"';
	$attributes .= ' role="img"';

	if ( '' !== $args['class'] ) {
		$attributes .= ' class="' . call_user_func( $esc, $args['class'] ) . '"';
	}

	$svg = '<svg' . $attributes . '>';

	if ( '' !== $args['light'] ) {
		$svg .= '<rect width="' . $total . '" height="' . $total . '" fill="' . call_user_func( $esc, $args['light'] ) . '"/>';
	}

	$svg .= '<g fill="' . call_user_func( $esc, $args['dark'] ) . '">' . $rects . '</g>';
	$svg .= '</svg>';

	return $svg;
}
