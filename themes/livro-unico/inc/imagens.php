<?php
/**
 * Imagens leves.
 *
 * A capa do livro estava indo para o visitante como PNG de mais de 1 MB. Aqui o
 * tema cria, ao lado de cada PNG ou JPG da biblioteca, uma cópia em WebP
 * ("capa.png.webp") e entrega essa cópia no site. O arquivo original nunca é
 * alterado nem apagado.
 *
 * A conversão roda em segundo plano (agendador do WordPress). Enquanto a cópia
 * não existe, vale a imagem original. Para desligar tudo:
 * add_filter( 'lu_webp', '__return_false' );
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

/** Quantas imagens são convertidas por vez, e o tamanho máximo do original. */
define( 'LU_WEBP_LOTE', 4 );
define( 'LU_WEBP_MAX_PX', 25000000 );

/** Vale trocar imagens neste pedido? Só nas páginas que o visitante vê. */
function lu_webp_ligado() {
	static $pode = null;

	if ( null === $pode ) {
		$pode = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	return $pode && ! is_admin() && ! is_feed() && ! wp_is_json_request()
		&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		&& empty( $GLOBALS['lu_webp_pausa'] )
		&& apply_filters( 'lu_webp', true );
}

/** Caminho no disco de uma imagem da biblioteca, ou '' se não for uma. */
function lu_webp_caminho( $url ) {
	static $up = null;

	if ( null === $up ) {
		$up = wp_get_upload_dir();
	}

	$url  = set_url_scheme( (string) $url, 'https' );
	$base = trailingslashit( set_url_scheme( $up['baseurl'], 'https' ) );

	if ( 0 !== strpos( $url, $base ) || ! preg_match( '/\.(png|jpe?g)$/i', $url ) ) {
		return '';
	}

	$rel = rawurldecode( substr( $url, strlen( $base ) ) );

	return 0 === validate_file( $rel ) ? trailingslashit( $up['basedir'] ) . $rel : '';
}

/** Endereço da cópia em WebP; o próprio endereço, se ela ainda não existir. */
function lu_webp_url( $url ) {
	static $visto = array();

	if ( ! is_string( $url ) || ! lu_webp_ligado() ) {
		return $url;
	}

	if ( isset( $visto[ $url ] ) ) {
		return $visto[ $url ];
	}

	$saida   = $url;
	$caminho = lu_webp_caminho( $url );

	if ( $caminho && file_exists( $caminho ) ) {
		$copia = $caminho . '.webp';

		if ( file_exists( $copia ) && filemtime( $copia ) >= filemtime( $caminho ) ) {
			// Cópia vazia quer dizer "já tentei e não compensou".
			if ( filesize( $copia ) > 0 ) {
				$saida = $url . '.webp';
			}
		} else {
			$GLOBALS['lu_webp_fila'][ $caminho ] = true;
		}
	}

	$visto[ $url ] = $saida;

	return $saida;
}

/** No fim da página, guarda o que falta converter e agenda a conversão. */
function lu_webp_agendar() {
	if ( empty( $GLOBALS['lu_webp_fila'] ) ) {
		return;
	}

	$fila  = (array) get_option( 'lu_webp_fila', array() );
	$novas = array_diff( array_keys( $GLOBALS['lu_webp_fila'] ), $fila );

	if ( $novas ) {
		update_option( 'lu_webp_fila', array_slice( array_merge( $fila, $novas ), 0, 200 ), false );
	}

	if ( ! wp_next_scheduled( 'lu_webp_converter' ) ) {
		wp_schedule_single_event( time(), 'lu_webp_converter' );
	}
}
add_action( 'shutdown', 'lu_webp_agendar' );

/** Converte um lote da fila. */
function lu_webp_converter() {
	$fila = array_values( (array) get_option( 'lu_webp_fila', array() ) );

	for ( $i = 0; $i < LU_WEBP_LOTE && $fila; $i++ ) {
		$caminho = array_shift( $fila );

		// Sai da fila antes de converter: se faltar memória no meio, a próxima vez pula esta.
		update_option( 'lu_webp_fila', $fila, false );

		if ( is_string( $caminho ) && file_exists( $caminho ) ) {
			lu_webp_criar( $caminho );
		}
	}

	if ( $fila ) {
		wp_schedule_single_event( time() + 30, 'lu_webp_converter' );
	}
}
add_action( 'lu_webp_converter', 'lu_webp_converter' );

/** Cria a cópia em WebP de um arquivo. */
function lu_webp_criar( $caminho ) {
	$copia = $caminho . '.webp';

	if ( ! wp_is_writable( dirname( $caminho ) ) ) {
		return false;
	}

	// Marca a tentativa: um arquivo que não converte não volta para a fila a cada visita.
	if ( false === file_put_contents( $copia, '' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return false;
	}

	$tam = wp_getimagesize( $caminho );

	if ( ! $tam || $tam[0] * $tam[1] > LU_WEBP_MAX_PX ) {
		return false;
	}

	wp_raise_memory_limit( 'image' );
	$editor = wp_get_image_editor( $caminho );

	if ( is_wp_error( $editor ) ) {
		return false;
	}

	$editor->set_quality( 82 );
	$salvo = $editor->save( $copia . '.tmp.webp', 'image/webp' );

	if ( is_wp_error( $salvo ) || empty( $salvo['path'] ) || ! file_exists( $salvo['path'] ) ) {
		return false;
	}

	clearstatcache();

	// Zero byte: PNG de paleta em servidores sem Imagick não converte. Fica o original.
	$peso = (int) filesize( $salvo['path'] );

	if ( $peso > 0 && $peso < filesize( $caminho ) ) {
		$ok = rename( $salvo['path'], $copia ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		clearstatcache();

		return $ok;
	}

	wp_delete_file( $salvo['path'] );

	return false;
}

/** Apagou a imagem na biblioteca: a cópia vai junto. */
function lu_webp_apagar( $arquivo ) {
	if ( is_string( $arquivo ) && preg_match( '/\.(png|jpe?g)$/i', $arquivo ) && file_exists( $arquivo . '.webp' ) ) {
		unlink( $arquivo . '.webp' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	return $arquivo;
}
add_filter( 'wp_delete_file', 'lu_webp_apagar' );

/* ---- onde a troca acontece ---- */

function lu_webp_src( $imagem ) {
	if ( is_array( $imagem ) && ! empty( $imagem[0] ) ) {
		$imagem[0] = lu_webp_url( $imagem[0] );
	}

	return $imagem;
}
add_filter( 'wp_get_attachment_image_src', 'lu_webp_src' );

function lu_webp_srcset( $fontes ) {
	foreach ( (array) $fontes as $i => $fonte ) {
		$fontes[ $i ]['url'] = lu_webp_url( $fonte['url'] );
	}

	return $fontes;
}
add_filter( 'wp_calculate_image_srcset', 'lu_webp_srcset' );

/** Imagens escritas no texto das páginas. */
function lu_webp_conteudo( $tag ) {
	return preg_replace_callback(
		'/https?:\/\/[^\s"\',]+\.(?:png|jpe?g)(?=["\'\s,])/i',
		function ( $m ) {
			return lu_webp_url( $m[0] );
		},
		$tag
	);
}
add_filter( 'wp_content_img_tag', 'lu_webp_conteudo', 20 );

/** O zoom da capa abria o arquivo original, de mais de 3 MB. */
add_filter( 'woocommerce_gallery_full_size', function () {
	return '1536x1536';
} );

/** A logo aparece com 46 px de altura: o navegador não precisa da versão de 1536 px. */
function lu_logo_atributos( $atributos ) {
	$atributos['sizes'] = '200px';

	return $atributos;
}
add_filter( 'get_custom_logo_image_attributes', 'lu_logo_atributos' );
