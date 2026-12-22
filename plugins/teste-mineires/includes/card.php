<?php
/**
 * O UAI Card em si: monta a frente e o verso com os dados do titular.
 *
 * O cartão segue a linha da Carteira de Identidade Nacional — brasão no
 * alto, foto à esquerda, campos em pares rótulo/valor, faixa escura no pé e
 * fundo gravado atrás de tudo — mas em bege e bordô, e com os textos da
 * Secretaria de Imigração de Minas Gerais.
 *
 * O desenho vive numa prancheta fixa de 1020 × 680 px e depois encolhe por
 * transform:scale() para o tamanho da ocasião: 90 × 60 mm no papel, ou o que
 * couber na tela. Como a proporção é a mesma (3:2), nada distorce.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** Largura da prancheta do cartão, em px. */
const TM_CARD_W = 1020;

/** Altura da prancheta do cartão, em px. */
const TM_CARD_H = 680;

/** Largura do cartão impresso, em mm. */
const TM_CARD_MM_W = 90.0;

/** Altura do cartão impresso, em mm. */
const TM_CARD_MM_H = 60.0;

/* -------------------------------------------------------------------------
 * Dados
 * ---------------------------------------------------------------------- */

/** Por quantos anos o cartão provisório vale. */
function tm_card_years() {
	return max( 1, (int) tm_opt( 'tm_card_years', 2 ) );
}

/**
 * Fundo do cartão: sempre branco.
 *
 * Antes dava para escolher "vazado" (transparente, para vinil). Hoje o cartão é
 * sempre impresso com fundo branco; a opção salva no banco (tm_card_bg) é ignorada.
 *
 * @return string
 */
function tm_card_bg_mode() {
	return 'branco';
}

/**
 * Cor da tinta do cartão: sempre vermelha, a cor do UAI Card.
 *
 * Antes dava para escolher verde (como o RG). Hoje é sempre vermelho; a opção
 * salva no banco (tm_card_ink) é ignorada.
 *
 * @return string
 */
function tm_card_ink() {
	return 'vermelho';
}

/** O QR leva uma placa branca atrás mesmo no modo vazado? */
function tm_card_qr_plate() {
	/**
	 * Leitor de QR precisa de contraste: sem o fundo claro, o código só lê
	 * se o adesivo for colado em superfície clara. Use o filtro para vazar
	 * o QR também.
	 */
	return (bool) apply_filters( 'tm_card_qr_plate', true );
}

/** O cartão está sendo desenhado vazado (para vinil)? */
function tm_card_is_vazado( $vazado = null ) {
	return ( null === $vazado ) ? ( 'vazado' === tm_card_bg_mode() ) : (bool) $vazado;
}

/** Classes extras do cartão conforme a tinta e o modo de fundo. */
function tm_card_mode_class( $vazado = null ) {
	$classes = ' tmc--' . tm_card_ink();

	if ( tm_card_is_vazado( $vazado ) ) {
		$classes .= tm_card_qr_plate() ? ' tmc--vazado tmc--qr-branco' : ' tmc--vazado';
	}

	return $classes;
}

/** Nome de quem assina o verso. */
function tm_secretary_name() {
	return (string) tm_opt( 'tm_secretary_name', 'Paulo Araújo' );
}

/** Data de emissão do cartão (timestamp). */
function tm_card_issued_at( $attempt ) {
	foreach ( array( 'emitted_at', 'finished_at' ) as $campo ) {
		if ( ! empty( $attempt->$campo ) ) {
			return (int) strtotime( $attempt->$campo . ' +0000' );
		}
	}

	return time();
}

/**
 * Reúne tudo que sai impresso no cartão de uma tentativa aprovada.
 *
 * @param object $attempt Linha da tabela de tentativas.
 * @return array
 */
function tm_card_data( $attempt ) {
	$dados = array();

	if ( ! empty( $attempt->data ) ) {
		$decodificado = json_decode( (string) $attempt->data, true );

		if ( is_array( $decodificado ) ) {
			$dados = $decodificado;
		}
	}

	$pega = static function ( $chave ) use ( $dados ) {
		return isset( $dados[ $chave ] ) ? trim( (string) $dados[ $chave ] ) : '';
	};

	$emissao  = tm_card_issued_at( $attempt );
	$validade = strtotime( '+' . tm_card_years() . ' years', $emissao );
	$numero   = (string) $attempt->card_number;
	$cidade   = $pega( 'cidade_atual' );

	// Foto ampliada precisa de mais pixels, senão sai borrada na impressão.
	$foto_ajuste = tm_card_photo_adjust( $dados );
	$foto_tam    = ! $foto_ajuste ? 'medium_large' : ( $foto_ajuste['z'] > 1.2 ? 'full' : 'large' );
	$foto_src    = tm_card_photo_src( (int) $attempt->photo_id, $foto_tam );
	$foto_url    = $foto_src ? $foto_src[0] : '';
	$foto_w      = $foto_src ? $foto_src[1] : 0;
	$foto_h      = $foto_src ? $foto_src[2] : 0;

	$card = array(
		'id'            => (int) $attempt->id,
		'numero'        => $numero,
		'nome'          => $pega( 'nome' ) ? $pega( 'nome' ) : (string) $attempt->name,
		'filho_de'      => tm_card_filiacao( $pega ),
		'naturalidade'  => tm_card_naturalidade( $pega ),
		'cidade'        => $cidade,
		'desde'         => $pega( 'desde' ),
		'anteriores'    => $pega( 'cidades_anteriores' ),
		'motivo'        => $pega( 'motivo' ),
		'email'         => (string) $attempt->email,
		'foto'          => $foto_url,
		'foto_w'        => $foto_w,
		'foto_h'        => $foto_h,
		'foto_ajuste'   => $foto_ajuste,
		'emissao'       => $emissao,
		'validade'      => $validade,
		'secretario'    => tm_secretary_name(),
		'regional'      => tm_card_region( $cidade ),
		'qr'            => tm_card_verify_url( $numero ),
		'via'           => __( '1ª VIA', 'teste-mineires' ),
		'status'        => tm_opt( 'tm_card_status', __( 'Residente', 'teste-mineires' ) ),
		'orgao'         => __( 'SIMG', 'teste-mineires' ),
	);

	return apply_filters( 'tm_card_data', $card, $attempt );
}

/**
 * Regional que assina o cartão: a cidade do titular, sem o estado grudado.
 * "Juiz de Fora / MG" vira "Juiz de Fora".
 */
function tm_card_region( $cidade ) {
	$cidade = trim( (string) $cidade );

	if ( '' === $cidade ) {
		return __( 'Minas Gerais', 'teste-mineires' );
	}

	$partes = preg_split( '#\s*[/\-–]\s*#u', $cidade );

	return trim( $partes[0] );
}

/** Endereço da foto do titular, no tamanho que o cartão precisa. */
function tm_card_photo_url( $photo_id ) {
	if ( ! $photo_id ) {
		return '';
	}

	$url = wp_get_attachment_image_url( $photo_id, 'medium_large' );

	return $url ? $url : (string) wp_get_attachment_url( $photo_id );
}

/**
 * A foto no tamanho pedido: [ endereço, largura, altura ] ou null.
 *
 * @param int    $photo_id Anexo da foto.
 * @param string $tamanho  Tamanho do WordPress ('medium', 'medium_large', 'large'...).
 */
function tm_card_photo_src( $photo_id, $tamanho = 'medium_large' ) {
	if ( ! $photo_id ) {
		return null;
	}

	$img = wp_get_attachment_image_src( $photo_id, $tamanho );

	if ( $img && ! empty( $img[0] ) ) {
		return array( (string) $img[0], max( 1, (int) $img[1] ), max( 1, (int) $img[2] ) );
	}

	$url = wp_get_attachment_url( $photo_id );
	$meta = wp_get_attachment_metadata( $photo_id );

	return $url ? array( (string) $url, max( 1, (int) ( $meta['width'] ?? 1 ) ), max( 1, (int) ( $meta['height'] ?? 1 ) ) ) : null;
}

/** Proporção (largura ÷ altura) do quadro da foto no cartão: 304 × 396, igual ao .tmc-foto do card.css. */
function tm_card_photo_ratio() {
	return 304 / 396;
}

/**
 * Tamanho da foto dentro do quadro, em % do quadro, para um zoom.
 *
 * Zoom 1 = a foto cobre o quadro inteiro (o mesmo que "object-fit: cover").
 *
 * @return array{wp: float, hp: float}
 */
function tm_card_photo_geom( $img_w, $img_h, $z ) {
	$fa = tm_card_photo_ratio();
	$a  = max( 1, (int) $img_w ) / max( 1, (int) $img_h );

	if ( $a >= $fa ) {
		$hp = 100 * $z;
		$wp = $hp * $a / $fa;
	} else {
		$wp = 100 * $z;
		$hp = $wp * $fa / $a;
	}

	return array( 'wp' => $wp, 'hp' => $hp );
}

/**
 * Enquadramento permitido: zoom de 1 a 3 e posição que nunca deixa faixa vazia no quadro.
 *
 * @param float $z Zoom (1 = cobre o quadro).
 * @param float $u Ponto da foto (0 a 1, da esquerda para a direita) que fica no centro do quadro.
 * @param float $v Ponto da foto (0 a 1, de cima para baixo) que fica no centro do quadro.
 * @return array{z: float, u: float, v: float}
 */
function tm_card_photo_clamp( $img_w, $img_h, $z, $u, $v ) {
	$z = min( 3.0, max( 1.0, (float) $z ) );
	$g = tm_card_photo_geom( $img_w, $img_h, $z );

	$mx = 50 / $g['wp'];
	$my = 50 / $g['hp'];

	return array(
		'z' => round( $z, 3 ),
		'u' => round( min( 1 - $mx, max( $mx, (float) $u ) ), 4 ),
		'v' => round( min( 1 - $my, max( $my, (float) $v ) ), 4 ),
	);
}

/** O estilo que posiciona a foto no quadro, conforme o enquadramento. */
function tm_card_photo_style( $img_w, $img_h, $ajuste ) {
	$c = tm_card_photo_clamp(
		$img_w,
		$img_h,
		isset( $ajuste['z'] ) ? $ajuste['z'] : 1,
		isset( $ajuste['u'] ) ? $ajuste['u'] : 0.5,
		isset( $ajuste['v'] ) ? $ajuste['v'] : 0.5
	);
	$g = tm_card_photo_geom( $img_w, $img_h, $c['z'] );

	return sprintf(
		'position:absolute;max-width:none;object-fit:fill;left:%.3F%%;top:%.3F%%;width:%.3F%%;height:%.3F%%',
		50 - $c['u'] * $g['wp'],
		50 - $c['v'] * $g['hp'],
		$g['wp'],
		$g['hp']
	);
}

/** O enquadramento guardado no cadastro do cartão, ou array() se ninguém ajustou. */
function tm_card_photo_adjust( $dados ) {
	if ( empty( $dados['foto_ajuste'] ) || ! is_array( $dados['foto_ajuste'] ) ) {
		return array();
	}

	$a = $dados['foto_ajuste'];

	return array(
		'z' => isset( $a['z'] ) ? (float) $a['z'] : 1.0,
		'u' => isset( $a['u'] ) ? (float) $a['u'] : 0.5,
		'v' => isset( $a['v'] ) ? (float) $a['v'] : 0.5,
	);
}

/** Endereço que o QR do verso abre. */
function tm_card_verify_url( $numero ) {
	$digitos = preg_replace( '/\D/', '', (string) $numero );

	return add_query_arg( 'nu', $digitos, tm_quiz_url() );
}

/** Data no formato do cartão. */
function tm_card_date( $timestamp, $separador = ' / ' ) {
	return implode( $separador, array(
		gmdate( 'd', $timestamp ),
		gmdate( 'm', $timestamp ),
		gmdate( 'Y', $timestamp ),
	) );
}

/* -------------------------------------------------------------------------
 * Peças do desenho
 * ---------------------------------------------------------------------- */

/** Brasão do UAI Card (emblema próprio, sem insígnia oficial de verdade). */
function tm_card_emblem( $classe = 'tmc-brasao' ) {
	// currentColor: o brasão acompanha a tinta de onde ele for usado.
	return '<svg class="' . esc_attr( $classe ) . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
		. '<circle cx="32" cy="32" r="30.1" fill="none" stroke="currentColor" stroke-width="1.9"/>'
		. '<circle cx="32" cy="32" r="27" fill="none" stroke="currentColor" stroke-width=".8" opacity=".55"/>'
		. '<path d="M20 25.5 L26 17.5 L30 22 L35.5 14.5 L43 25.5 Z" fill="currentColor" opacity=".9"/>'
		. '<circle cx="39" cy="14.5" r="2.6" fill="currentColor" opacity=".85"/>'
		. '<text x="32" y="43.5" text-anchor="middle" fill="currentColor"'
		. ' font-family="Inter,Helvetica,Arial,sans-serif" font-size="16.5" font-weight="800">UAI</text>'
		. '<path d="M17 46.5 H47" stroke="currentColor" stroke-width=".9" opacity=".55"/>'
		. '<text x="32.6" y="54" text-anchor="middle" fill="currentColor"'
		. ' font-family="Inter,Helvetica,Arial,sans-serif" font-size="8" font-weight="700"'
		. ' letter-spacing="1.2">CARD</text>'
		. '</svg>';
}

/** Silhueta usada quando a foto não abriu. */
function tm_card_photo_placeholder() {
	return '<svg viewBox="0 0 230 300" preserveAspectRatio="xMidYMid slice" aria-hidden="true">'
		. '<rect width="230" height="300" fill="#f4f4f5"/>'
		. '<circle cx="115" cy="112" r="48" fill="#d8d8dc"/>'
		. '<path d="M28 300c0-50 39-86 87-86s87 36 87 86Z" fill="#d8d8dc"/>'
		. '</svg>';
}

/**
 * O desenho do fundo, uma vez só por página.
 *
 * Os símbolos têm id fixo, e repetir ids no mesmo HTML não quebra nada mas
 * pesa à toa — numa página com a vitrine e o carrinho seriam 28 KB de bônus
 * por cartão. Quem chama em laço usa esta; quem monta uma página inteira
 * sozinho (a folha de impressão) pode chamar tm_card_bg_defs() direto.
 *
 * @return string
 */
function tm_card_bg_defs_once() {
	static $saiu = false;

	if ( $saiu ) {
		return '';
	}

	$saiu = true;

	return tm_card_bg_defs();
}

/** Chama o fundo de papel-moeda já desenhado na página. */
function tm_card_bg( $face ) {
	/**
	 * Força da trama de papel-moeda, de 0 a 1. Baixe para 0 se quiser o fundo
	 * completamente limpo.
	 */
	$forca = (float) apply_filters( 'tm_card_bg_opacity', 0.62 );
	$forca = max( 0, min( 1, $forca ) );

	if ( ! $forca ) {
		return '';
	}

	return sprintf(
		'<svg class="tmc-bg" style="opacity:%s" viewBox="0 0 %d %d" preserveAspectRatio="none" aria-hidden="true">'
			. '<use href="#tm-bg-%s" xlink:href="#tm-bg-%s"/></svg>',
		esc_attr( rtrim( rtrim( number_format( $forca, 2, '.', '' ), '0' ), '.' ) ),
		TM_CARD_W,
		TM_CARD_H,
		esc_attr( $face ),
		esc_attr( $face )
	);
}

/* -------------------------------------------------------------------------
 * Frente e verso
 * ---------------------------------------------------------------------- */

/**
 * A linha da filiação, montada a partir dos três campos do cadastro.
 *
 * O pai sai com "Seu" na frente e a mãe com "Dona", sem repetir o tratamento
 * quando o titular já o escreveu. Quem criou entra como foi digitado. Registro
 * antigo, com o campo único 'filho_de', sai como está.
 *
 * @param callable $pega Leitor dos dados do cadastro.
 * @return string
 */
function tm_card_filiacao( $pega ) {
	$pai   = $pega( 'pai' );
	$mae   = $pega( 'mae' );
	$criou = $pega( 'criou' );

	if ( '' === $pai && '' === $mae && '' === $criou ) {
		return $pega( 'filho_de' ); // cadastro antigo
	}

	$nomes = array();

	if ( '' !== $pai ) {
		$nomes[] = tm_trata_nome( $pai, __( 'Seu', 'teste-mineires' ), array( 'sr', 'senhor', 'so', 'sô' ) );
	}

	if ( '' !== $mae ) {
		$nomes[] = tm_trata_nome( $mae, __( 'Dona', 'teste-mineires' ), array( 'dna', 'dª', 'd', 'sra', 'senhora' ) );
	}

	if ( '' !== $criou ) {
		$nomes[] = $criou;
	}

	return tm_juntar_nomes( $nomes );
}

/**
 * Cidade e estado de nascimento: "Recife / PE".
 *
 * @param callable $pega Leitor dos dados do cadastro.
 * @return string
 */
function tm_card_naturalidade( $pega ) {
	$cidade = $pega( 'origem_cidade' );
	$uf     = tm_uf_valida( $pega( 'origem_uf' ) );

	if ( '' === $cidade && '' === $uf ) {
		return $pega( 'origem' ); // cadastro antigo
	}

	if ( '' === $uf ) {
		return $cidade;
	}

	return '' === $cidade ? $uf : $cidade . ' / ' . $uf;
}

/**
 * Valor comprido demais para a largura do campo ganha um corpo menor, em vez
 * de ser cortado com reticências. Dois degraus, depois o texto quebra mesmo.
 *
 * @param string $valor  Texto do campo.
 * @param int    $limite Quantos caracteres cabem no corpo cheio.
 * @return string Classe extra.
 */
function tm_card_fit( $valor, $limite ) {
	$n = function_exists( 'mb_strlen' ) ? mb_strlen( $valor ) : strlen( $valor );

	if ( ! $limite || $n <= $limite ) {
		return '';
	}

	if ( $n <= $limite * 1.2 ) {
		return ' tmc-valor--a2';
	}

	return ( $n <= $limite * 1.55 ) ? ' tmc-valor--a3' : ' tmc-valor--a4';
}

/** Um campo do cartão. */
function tm_card_field( $rotulo, $valor, $classe = 'tmc-valor--peq', $limite = 0 ) {
	return sprintf(
		'<div class="tmc-dado"><p class="tmc-rotulo">%s</p><p class="tmc-valor %s%s">%s</p></div>',
		esc_html( $rotulo ),
		esc_attr( $classe ),
		esc_attr( tm_card_fit( (string) $valor, $limite ) ),
		'' !== $valor ? esc_html( $valor ) : '&mdash;'
	);
}

/**
 * A serra do brasão, ampliada. Ocupa o lugar onde a carteira nacional põe
 * o mapa do Brasil — mas é a marca do próprio cartão, não geografia fingida.
 */
function tm_card_serra() {
	return '<svg class="tmc-serra" viewBox="0 0 188 120" aria-hidden="true" focusable="false">'
		// a serra em traço, não em mancha: cheia demais ela vira um borrão
		. '<path d="M8 110 L46 40 L70 76 L104 18 L150 110" fill="none" stroke="currentColor"'
		. ' stroke-width="5" stroke-linejoin="round" stroke-linecap="round"/>'
		. '<path d="M96 110 L132 56 L168 110" fill="none" stroke="currentColor"'
		. ' stroke-width="4" stroke-linejoin="round" stroke-linecap="round" opacity=".6"/>'
		. '<circle cx="128" cy="28" r="13" fill="none" stroke="currentColor" stroke-width="4"/>'
		. '<path d="M4 110 H180" stroke="currentColor" stroke-width="3" opacity=".5"/>'
		. '</svg>';
}

/**
 * Um campo do cartão: rótulo em cima, valor embaixo.
 *
 * @param string $rotulo       O nome do campo.
 * @param string $valor        O conteúdo.
 * @param string $classe_valor Classe extra do valor (corpo, status, número).
 * @param int    $limite       Quantos caracteres cabem no corpo cheio.
 * @param string $classe_campo Classe extra da caixa (largura fixa).
 * @return string
 */
function tm_card_campo( $rotulo, $valor, $classe_valor = '', $limite = 0, $classe_campo = '' ) {
	$valor = (string) $valor;

	return sprintf(
		'<div class="tmc-campo%1$s"><p class="tmc-rotulo">%2$s</p><p class="tmc-valor%3$s%4$s">%5$s</p></div>',
		$classe_campo ? ' ' . esc_attr( $classe_campo ) : '',
		esc_html( $rotulo ),
		$classe_valor ? ' ' . esc_attr( $classe_valor ) : '',
		esc_attr( tm_card_fit( $valor, $limite ) ),
		'' !== $valor ? esc_html( $valor ) : '&mdash;'
	);
}

/**
 * Frente do cartão — a face da foto.
 *
 * Brasão e nome da repartição no alto, foto à esquerda com a sigla vazada
 * por cima, os campos à direita em pares rótulo/valor e a faixa bordô no pé
 * com o nome do documento.
 */
function tm_card_front( $card, $vazado = null ) {
	if ( $card['foto'] && ! empty( $card['foto_ajuste'] ) && ! empty( $card['foto_w'] ) ) {
		// Enquadrada à mão: a foto é posicionada dentro do quadro (zoom e deslocamento).
		$foto = sprintf(
			'<img src="%s" alt="" style="%s" />',
			esc_url( $card['foto'] ),
			esc_attr( tm_card_photo_style( $card['foto_w'], $card['foto_h'], $card['foto_ajuste'] ) )
		);
	} elseif ( $card['foto'] ) {
		$foto = sprintf( '<img src="%s" alt="" />', esc_url( $card['foto'] ) );
	} else {
		$foto = tm_card_photo_placeholder();
	}

	ob_start();
	?>
	<div class="tmc tmc--frente<?php echo esc_attr( tm_card_mode_class( $vazado ) ); ?>">
		<?php echo tm_card_bg( 'frente' ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
		<?php echo tm_card_serra(); // phpcs:ignore WordPress.Security.EscapingOutput ?>

		<div class="tmc-cab">
			<?php echo tm_card_emblem(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			<div class="tmc-cab__txt">
				<p class="tmc-cab__pais"><?php esc_html_e( 'República Afetiva de Minas Gerais', 'teste-mineires' ); ?></p>
				<p class="tmc-cab__org"><?php esc_html_e( 'Secretaria de Imigração de Minas Gerais', 'teste-mineires' ); ?></p>
			</div>
		</div>

		<div class="tmc-foto">
			<?php echo $foto; // phpcs:ignore WordPress.Security.EscapingOutput ?>
			<div class="tmc-foto__sigla"><?php echo esc_html( $card['orgao'] ); ?></div>
		</div>

		<div class="tmc-campos">
			<div class="tmc-linha">
				<?php echo tm_card_campo( __( 'Nome', 'teste-mineires' ), $card['nome'], 'tmc-valor--a2', 28 ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
			<div class="tmc-linha">
				<?php echo tm_card_campo( __( 'Filiação — fi di quem', 'teste-mineires' ), $card['filho_de'], 'tmc-valor--a2 tmc-valor--multi', 34 ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
			<div class="tmc-linha">
				<div class="tmc-campo tmc-campo--curto">
					<p class="tmc-rotulo"><?php esc_html_e( 'Registro Geral', 'teste-mineires' ); ?></p>
					<p class="tmc-valor tmc-valor--num"><?php echo esc_html( $card['numero'] ); ?></p>
				</div>
				<?php echo tm_card_campo( __( 'Naturalidade', 'teste-mineires' ), $card['naturalidade'], 'tmc-valor--a2', 12 ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
			<div class="tmc-linha">
				<div class="tmc-campo tmc-campo--curto">
					<p class="tmc-rotulo"><?php esc_html_e( 'Data de expedição', 'teste-mineires' ); ?></p>
					<p class="tmc-valor tmc-valor--num"><?php echo esc_html( tm_card_date( $card['emissao'], '/' ) ); ?></p>
				</div>
				<div class="tmc-campo">
					<p class="tmc-rotulo"><?php esc_html_e( 'Validade', 'teste-mineires' ); ?></p>
					<p class="tmc-valor tmc-valor--num"><?php echo esc_html( tm_card_date( $card['validade'], '/' ) ); ?></p>
				</div>
			</div>
		</div>

		<p class="tmc-aviso">
			<?php esc_html_e( 'Documento afetivo', 'teste-mineires' ); ?>
			<em><?php esc_html_e( '· sem valor legal', 'teste-mineires' ); ?></em>
		</p>

		<div class="tmc-faixa">
			<span class="tmc-faixa__nome"><?php esc_html_e( 'Carteira de Identidade Mineira', 'teste-mineires' ); ?></span>
			<span class="tmc-faixa__lei"><?php echo esc_html( tm_opt( 'tm_legal_short', __( 'MP-MG nº 139, de 2024', 'teste-mineires' ) ) ); ?></span>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Verso do cartão — a face dos dados.
 *
 * QR de conferência grande à esquerda, onde mora e desde quando à direita,
 * a firma de quem expediu no canto e a tarja vertical na lateral.
 */
function tm_card_back( $card, $vazado = null ) {
	$qr = function_exists( 'tm_qr_svg' )
		? tm_qr_svg( $card['qr'], array( 'margin' => 1, 'dark' => '#2a1f23', 'light' => '#f7f0e4', 'ecc' => 'M' ) )
		: '';

	ob_start();
	?>
	<div class="tmc tmc--verso<?php echo esc_attr( tm_card_mode_class( $vazado ) ); ?>">
		<?php echo tm_card_bg( 'verso' ); // phpcs:ignore WordPress.Security.EscapingOutput ?>

		<div class="tmc-cab">
			<?php echo tm_card_emblem(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			<div class="tmc-cab__txt">
				<p class="tmc-cab__pais"><?php esc_html_e( 'República Afetiva de Minas Gerais', 'teste-mineires' ); ?></p>
				<p class="tmc-cab__org">
					<?php
					printf(
						/* translators: %s: número de usuário */
						esc_html__( 'Registro Geral %s', 'teste-mineires' ),
						esc_html( $card['numero'] )
					);
					?>
				</p>
			</div>
		</div>

		<div class="tmc-qr"><?php echo $qr; // phpcs:ignore WordPress.Security.EscapingOutput ?></div>

		<div class="tmc-verso-campos">
			<div class="tmc-linha">
				<?php echo tm_card_campo( __( 'Mora em', 'teste-mineires' ), $card['cidade'], 'tmc-valor--a2', 22 ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
			<div class="tmc-linha">
				<?php echo tm_card_campo( __( 'Mineiro desde', 'teste-mineires' ), $card['desde'], '', 0, 'tmc-campo--estreito' ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
				<?php echo tm_card_campo( __( 'Status', 'teste-mineires' ), $card['status'], 'tmc-valor--status', 12 ); // phpcs:ignore WordPress.Security.EscapingOutput ?>
			</div>
		</div>

		<div class="tmc-firma">
			<p class="tmc-firma__nome"><?php echo esc_html( $card['secretario'] ); ?></p>
			<div class="tmc-firma__risco"></div>
			<p class="tmc-firma__cargo"><?php esc_html_e( 'Secretaria de Imigração de MG', 'teste-mineires' ); ?></p>
			<p class="tmc-firma__onde">
				<?php
				printf(
					/* translators: %s: cidade do titular */
					esc_html__( 'Regional %s', 'teste-mineires' ),
					esc_html( $card['regional'] )
				);
				?>
			</p>
		</div>

		<div class="tmc-tarja"><span><?php esc_html_e( 'Válida em todo o território mineiro', 'teste-mineires' ); ?></span></div>

		<div class="tmc-faixa">
			<span class="tmc-faixa__nome"><?php esc_html_e( 'UAI Card provisório', 'teste-mineires' ); ?></span>
			<span class="tmc-faixa__lei"><?php esc_html_e( 'Documento afetivo · sem valor legal', 'teste-mineires' ); ?></span>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Cartão inteiro (frente e verso) dentro de molduras do tamanho pedido.
 *
 * @param object $attempt Tentativa aprovada.
 * @param string $unidade 'mm' para o papel, 'px' para a tela.
 * @param float  $largura Largura de cada face na unidade escolhida.
 * @return string
 */
function tm_card_pair( $attempt, $unidade = 'mm', $largura = TM_CARD_MM_W, $vazado = null ) {
	$card = tm_card_data( $attempt );

	return tm_card_frame( tm_card_front( $card, $vazado ), $unidade, $largura, $vazado )
		. tm_card_frame( tm_card_back( $card, $vazado ), $unidade, $largura, $vazado );
}

/**
 * Coloca uma face dentro de uma moldura já no tamanho final.
 *
 * Com $unidade 'fluido' a moldura ocupa a largura que tiver e a prancheta
 * encolhe junto, por unidade de contêiner. É o que a loja usa: lá o espaço
 * depende da tela, e uma medida fixa ou estouraria a coluna ou deixaria o
 * cartão pequeno à toa.
 */
function tm_card_frame( $html, $unidade = 'mm', $largura = TM_CARD_MM_W, $vazado = null ) {
	if ( 'fluido' === $unidade ) {
		// A capa de plástico só existe na tela. No papel não se imprime
		// laminação: lá a moldura sai limpa, do tamanho exato em mm.
		return sprintf(
			'<span class="tmc-plastico">'
				. '<div class="tmc-frame tmc-frame--fluido%3$s">'
				// a primeira escala é o que vale em navegador sem cqw
				. '<div class="tmc-scale" style="transform:scale(.35);transform:scale(calc(100cqw / %2$dpx))">%1$s</div>'
				. '</div></span>',
			$html,
			TM_CARD_W,
			esc_attr( tm_card_is_vazado( $vazado ) ? ' tmc-frame--vazado' : '' )
		);
	}

	// 1 px de CSS = 1/96 pol; 1 mm = 96/25.4 px. Daí sai a redução da prancheta.
	$altura     = $largura * TM_CARD_MM_H / TM_CARD_MM_W;
	$largura_px = ( 'mm' === $unidade ) ? ( $largura * 96 / 25.4 ) : $largura;
	$altura_px  = ( 'mm' === $unidade ) ? ( $altura * 96 / 25.4 ) : $altura;

	// Cada eixo encolhe pelo seu próprio fator: se um dia a prancheta e o
	// cartão impresso deixarem de ter a mesma proporção, a medida no papel
	// continua exata e nada da arte é cortado.
	$escala_x = $largura_px / TM_CARD_W;
	$escala_y = $altura_px / TM_CARD_H;

	return sprintf(
		'<div class="tmc-frame%6$s" style="width:%1$s%3$s;height:%2$s%3$s"><div class="tmc-scale" style="transform:scale(%4$s)">%5$s</div></div>',
		esc_attr( rtrim( rtrim( number_format( $largura, 3, '.', '' ), '0' ), '.' ) ),
		esc_attr( rtrim( rtrim( number_format( $altura, 3, '.', '' ), '0' ), '.' ) ),
		esc_attr( $unidade ),
		esc_attr( number_format( $escala_x, 6, '.', '' ) . ',' . number_format( $escala_y, 6, '.', '' ) ),
		$html,
		esc_attr( tm_card_is_vazado( $vazado ) ? ' tmc-frame--vazado' : '' )
	);
}
