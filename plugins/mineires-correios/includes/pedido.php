<?php
/**
 * O pedido virou envio: peso e medidas, destinatário, declaração de conteúdo,
 * pré-postagem, código de rastreio e o "enviado".
 *
 * @package MineiresCorreios
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Peso e medidas do pacote
 * ---------------------------------------------------------------------- */

/** Os mínimos que os Correios aceitam para uma caixa/pacote (cm). */
function mc_minimos() {
	return array( 'comp' => 16.0, 'larg' => 11.0, 'alt' => 2.0 );
}

/**
 * Junta os itens num pacote só.
 *
 * Cada item: peso (kg), comp, larg, alt (cm), qtd. Produto sem peso ou sem
 * medidas usa os padrões configurados — melhor um número aproximado do que
 * uma cotação que falha.
 *
 * @param array $itens
 * @return array peso_g, comp, larg, alt, formato.
 */
function mc_pacote_de_itens( $itens ) {
	$min     = mc_minimos();
	$peso    = (float) mc_cfg( 'peso_embalagem', 20 );          // gramas da embalagem vazia
	$p_pad   = (float) mc_cfg( 'peso_padrao', 100 );             // gramas de um item sem peso
	$comp    = $min['comp'];
	$larg    = $min['larg'];
	$alt     = 0.0;

	foreach ( (array) $itens as $i ) {
		$qtd = max( 1, (int) $i['qtd'] );
		$g   = ( isset( $i['peso'] ) && $i['peso'] > 0 ) ? (float) $i['peso'] * 1000 : $p_pad;

		$peso += $g * $qtd;

		$c = ( isset( $i['comp'] ) && $i['comp'] > 0 ) ? (float) $i['comp'] : 0;
		$l = ( isset( $i['larg'] ) && $i['larg'] > 0 ) ? (float) $i['larg'] : 0;
		$a = ( isset( $i['alt'] ) && $i['alt'] > 0 ) ? (float) $i['alt'] : 0;

		// o maior comprimento e a maior largura mandam; as alturas se empilham
		$comp = max( $comp, $c );
		$larg = max( $larg, $l );
		$alt += ( $a > 0 ? $a : 1.0 ) * $qtd;
	}

	$alt = max( $min['alt'], $alt + (float) mc_cfg( 'alt_embalagem', 0 ) );

	return array(
		'peso_g'  => (int) max( 1, ceil( $peso ) ),
		'comp'    => $comp,
		'larg'    => $larg,
		'alt'     => $alt,
		'formato' => 2, // 1 envelope, 2 caixa/pacote, 3 rolo
	);
}

/** Medidas de um produto convertidas para kg e cm, seja qual for a unidade da loja. */
function mc_medidas_do_produto( $p ) {
	$kg = function ( $v ) {
		$v = (float) $v;
		return function_exists( 'wc_get_weight' ) ? (float) wc_get_weight( $v, 'kg' ) : $v;
	};
	$cm = function ( $v ) {
		$v = (float) $v;
		return function_exists( 'wc_get_dimension' ) ? (float) wc_get_dimension( $v, 'cm' ) : $v;
	};

	return array(
		'peso' => $kg( $p->get_weight() ),
		'comp' => $cm( $p->get_length() ),
		'larg' => $cm( $p->get_width() ),
		'alt'  => $cm( $p->get_height() ),
	);
}

/** Os itens de um pacote do carrinho (para o cálculo de frete). */
function mc_itens_do_pacote( $pacote ) {
	$itens = array();

	foreach ( (array) $pacote['contents'] as $item ) {
		$p = $item['data'];

		if ( ! $p || ! $p->needs_shipping() ) {
			continue;
		}

		$itens[] = mc_medidas_do_produto( $p ) + array(
			'qtd' => (int) $item['quantity'],
		);
	}

	return $itens;
}

/** Os itens de um pedido. */
function mc_itens_do_pedido( $pedido ) {
	$itens = array();

	foreach ( $pedido->get_items() as $item ) {
		$p = $item->get_product();

		if ( ! $p || ! $p->needs_shipping() ) {
			continue;
		}

		$itens[] = mc_medidas_do_produto( $p ) + array(
			'qtd'   => (int) $item->get_quantity(),
			'nome'  => $item->get_name(),
			'total' => (float) $item->get_total(),
		);
	}

	return $itens;
}

/* -------------------------------------------------------------------------
 * 2. Endereço
 * ---------------------------------------------------------------------- */

/** Separa "DDD + número" de um telefone brasileiro. */
function mc_telefone( $texto ) {
	$d = mc_digitos( $texto );

	if ( strlen( $d ) > 11 && 0 === strpos( $d, '55' ) ) {
		$d = substr( $d, 2 );
	}

	if ( strlen( $d ) >= 10 ) {
		return array( substr( $d, 0, 2 ), substr( $d, 2 ) );
	}

	return array( '', $d );
}

/**
 * Tira o número de "Rua das Flores, 123" quando o pedido não tem o campo
 * separado.
 *
 * @return array logradouro, numero.
 */
function mc_separar_numero( $endereco ) {
	$endereco = trim( (string) $endereco );

	if ( preg_match( '/^(.*?)[,\s\-–]+(\d+[A-Za-z]?|s\/?n)\s*$/u', $endereco, $m ) && '' !== trim( $m[1] ) ) {
		return array( trim( $m[1] ), $m[2] );
	}

	return array( $endereco, '' );
}

/**
 * O endereço de entrega de um pedido, no jeito que os Correios pedem.
 *
 * @param object $pedido
 * @return array
 */
function mc_destinatario( $pedido ) {
	$meta = static function ( $campo ) use ( $pedido ) {
		foreach ( array( '_shipping_' . $campo, '_billing_' . $campo ) as $k ) {
			$v = trim( (string) $pedido->get_meta( $k ) );

			if ( '' !== $v ) {
				return $v;
			}
		}

		return '';
	};

	$rua    = trim( (string) $pedido->get_shipping_address_1() );
	$numero = $meta( 'number' );

	if ( '' === $numero ) {
		list( $rua, $numero ) = mc_separar_numero( $rua );
	}

	$nome = trim( $pedido->get_shipping_first_name() . ' ' . $pedido->get_shipping_last_name() );

	if ( '' === $nome ) {
		$nome = trim( $pedido->get_billing_first_name() . ' ' . $pedido->get_billing_last_name() );
	}

	$fone = mc_telefone( $pedido->get_shipping_phone() ? $pedido->get_shipping_phone() : $pedido->get_billing_phone() );
	$doc  = mc_digitos( $pedido->get_meta( '_billing_cpf' ) );

	if ( '' === $doc ) {
		$doc = mc_digitos( $pedido->get_meta( '_billing_cnpj' ) );
	}

	return array(
		'nome'     => $nome,
		'cpfCnpj'  => $doc,
		'ddd'      => $fone[0],
		'telefone' => $fone[1],
		'email'    => (string) $pedido->get_billing_email(),
		'cep'      => mc_digitos( $pedido->get_shipping_postcode() ),
		'logradouro'  => $rua,
		'numero'      => $numero,
		'complemento' => trim( (string) $pedido->get_shipping_address_2() ),
		'bairro'      => $meta( 'neighborhood' ),
		'cidade'      => trim( (string) $pedido->get_shipping_city() ),
		'uf'          => strtoupper( trim( (string) $pedido->get_shipping_state() ) ),
	);
}

/**
 * O que falta no endereço para os Correios aceitarem.
 *
 * @return string[] Lista de problemas, em português; vazia se está tudo certo.
 */
function mc_problemas_endereco( $d ) {
	$p = array();

	if ( '' === $d['nome'] ) {
		$p[] = __( 'nome do destinatário', 'mineires-correios' );
	}

	if ( 8 !== strlen( $d['cep'] ) ) {
		$p[] = __( 'CEP completo', 'mineires-correios' );
	}

	if ( '' === $d['logradouro'] ) {
		$p[] = __( 'rua', 'mineires-correios' );
	}

	if ( '' === $d['numero'] ) {
		$p[] = __( 'número', 'mineires-correios' );
	}

	if ( '' === $d['bairro'] ) {
		$p[] = __( 'bairro', 'mineires-correios' );
	}

	if ( '' === $d['cidade'] ) {
		$p[] = __( 'cidade', 'mineires-correios' );
	}

	if ( 2 !== strlen( $d['uf'] ) ) {
		$p[] = __( 'estado (UF)', 'mineires-correios' );
	}

	return $p;
}

/** O remetente (você), das configurações. */
function mc_remetente() {
	$fone = mc_telefone( mc_cfg( 'rem_telefone', '' ) );

	return array(
		'nome'        => (string) mc_cfg( 'rem_nome', '' ),
		'cpfCnpj'     => mc_digitos( mc_cfg( 'rem_documento', '' ) ),
		'ddd'         => $fone[0],
		'telefone'    => $fone[1],
		'email'       => (string) mc_cfg( 'rem_email', '' ),
		'cep'         => mc_digitos( mc_cfg( 'cep_origem', '' ) ),
		'logradouro'  => (string) mc_cfg( 'rem_rua', '' ),
		'numero'      => (string) mc_cfg( 'rem_numero', '' ),
		'complemento' => (string) mc_cfg( 'rem_complemento', '' ),
		'bairro'      => (string) mc_cfg( 'rem_bairro', '' ),
		'cidade'      => (string) mc_cfg( 'rem_cidade', '' ),
		'uf'          => strtoupper( (string) mc_cfg( 'rem_uf', '' ) ),
	);
}

/** Uma pessoa no formato da pré-postagem. */
function mc_pessoa_corpo( $d ) {
	$p = array(
		'nome'        => $d['nome'],
		'cpfCnpj'     => $d['cpfCnpj'],
		'dddTelefone' => $d['ddd'],
		'telefone'    => $d['telefone'],
		'email'       => $d['email'],
		'endereco'    => array(
			'cep'         => $d['cep'],
			'logradouro'  => $d['logradouro'],
			'numero'      => $d['numero'],
			'complemento' => $d['complemento'],
			'bairro'      => $d['bairro'],
			'cidade'      => $d['cidade'],
			'uf'          => $d['uf'],
		),
	);

	// campo vazio some do corpo: a API trata "" como dado inválido
	$p['endereco'] = array_filter( $p['endereco'], static function ( $v ) { return '' !== $v; } );

	return array_filter( $p, static function ( $v ) { return '' !== $v && array() !== $v; } );
}

/* -------------------------------------------------------------------------
 * 3. A pré-postagem de um pedido
 * ---------------------------------------------------------------------- */

/** Qual serviço do contrato vale para este pedido. */
function mc_servico_do_pedido( $pedido ) {
	foreach ( $pedido->get_shipping_methods() as $m ) {
		$s = (string) $m->get_meta( 'mc_servico' );

		if ( '' !== $s ) {
			return $s;
		}
	}

	return (string) mc_cfg( 'servico_padrao', '03298' );
}

/** O que está dentro do envelope, para a declaração de conteúdo. */
function mc_declaracao( $itens ) {
	$out = array();

	foreach ( (array) $itens as $i ) {
		$nome = trim( (string) ( isset( $i['nome'] ) ? $i['nome'] : '' ) );

		// a regra dos Correios: descrição com pelo menos 5 letras
		if ( strlen( $nome ) < 5 ) {
			$nome = str_pad( $nome, 5, '.' );
		}

		$out[] = array(
			'conteudo'   => $nome,
			'quantidade' => (string) max( 1, (int) $i['qtd'] ),
			'valor'      => number_format( max( 0.01, (float) ( isset( $i['total'] ) ? $i['total'] : 0 ) ), 2, '.', '' ),
		);
	}

	return $out;
}

/**
 * O corpo completo da pré-postagem.
 *
 * @return array|WP_Error
 */
function mc_prepostagem_corpo( $pedido ) {
	$dest = mc_destinatario( $pedido );
	$falta = mc_problemas_endereco( $dest );

	if ( $falta ) {
		return new WP_Error( 'mc_endereco', sprintf( /* translators: %s: lista */ __( 'Falta no endereço do pedido: %s.', 'mineires-correios' ), implode( ', ', $falta ) ) );
	}

	$rem = mc_remetente();
	$fr  = mc_problemas_endereco( $rem );

	if ( $fr ) {
		return new WP_Error( 'mc_remetente', sprintf( /* translators: %s: lista */ __( 'Falta nos dados do remetente (Configurações dos Correios): %s.', 'mineires-correios' ), implode( ', ', $fr ) ) );
	}

	$itens = mc_itens_do_pedido( $pedido );

	if ( ! $itens ) {
		return new WP_Error( 'mc_itens', __( 'O pedido não tem nenhum item que precise de envio.', 'mineires-correios' ) );
	}

	$pac = mc_pacote_de_itens( $itens );

	$corpo = array(
		'remetente'                    => mc_pessoa_corpo( $rem ),
		'destinatario'                 => mc_pessoa_corpo( $dest ),
		'codigoServico'                => mc_servico_do_pedido( $pedido ),
		'pesoInformado'                => (string) $pac['peso_g'],
		'codigoFormatoObjetoInformado' => (string) $pac['formato'],
		'alturaInformada'              => (string) (int) ceil( $pac['alt'] ),
		'larguraInformada'             => (string) (int) ceil( $pac['larg'] ),
		'comprimentoInformado'         => (string) (int) ceil( $pac['comp'] ),
		'cienteObjetoNaoProibido'      => 1,
		'itensDeclaracaoConteudo'      => mc_declaracao( $itens ),
		'logisticaReversa'             => 'N',
	);

	return apply_filters( 'mc_prepostagem_corpo', $corpo, $pedido );
}

/* -------------------------------------------------------------------------
 * 4. O que fica gravado no pedido
 * ---------------------------------------------------------------------- */

/** O estado do envio de um pedido: sem, pre, etiqueta, enviado. */
function mc_estado( $pedido ) {
	if ( $pedido->get_meta( '_mc_enviado_em' ) ) {
		return 'enviado';
	}

	if ( $pedido->get_meta( '_mc_etiqueta_em' ) ) {
		return 'etiqueta';
	}

	if ( $pedido->get_meta( '_mc_prepostagem_id' ) ) {
		return 'pre';
	}

	return 'sem';
}

function mc_estado_rotulo( $estado ) {
	$m = array(
		'sem'      => __( 'Sem pré-postagem', 'mineires-correios' ),
		'pre'      => __( 'Pré-postado', 'mineires-correios' ),
		'etiqueta' => __( 'Etiqueta impressa', 'mineires-correios' ),
		'enviado'  => __( 'Enviado', 'mineires-correios' ),
	);

	return isset( $m[ $estado ] ) ? $m[ $estado ] : $estado;
}

/** Link de rastreio dos Correios. */
function mc_url_rastreio( $codigo ) {
	return 'https://rastreamento.correios.com.br/app/index.php?objetos=' . rawurlencode( $codigo );
}

/**
 * Cria a pré-postagem do pedido e guarda o resultado.
 *
 * @return array|WP_Error id, codigo_objeto.
 */
function mc_prepostar_pedido( $pedido ) {
	if ( mc_estado( $pedido ) !== 'sem' ) {
		return new WP_Error( 'mc_ja', __( 'Este pedido já tem pré-postagem.', 'mineires-correios' ) );
	}

	$corpo = mc_prepostagem_corpo( $pedido );

	if ( is_wp_error( $corpo ) ) {
		return $corpo;
	}

	$r = mc_prepostar( $corpo );

	if ( is_wp_error( $r ) ) {
		return $r;
	}

	$pedido->update_meta_data( '_mc_prepostagem_id', $r['id'] );
	$pedido->update_meta_data( '_mc_codigo_objeto', $r['codigo_objeto'] );
	$pedido->update_meta_data( '_mc_servico', $corpo['codigoServico'] );
	$pedido->save();

	$pedido->add_order_note( sprintf(
		/* translators: 1: código de rastreio, 2: id */
		__( 'Correios: pré-postagem criada. Código de rastreio %1$s (pré-postagem %2$s).', 'mineires-correios' ),
		$r['codigo_objeto'] ? $r['codigo_objeto'] : '—',
		$r['id']
	) );

	return $r;
}

/**
 * Baixa o PDF com as etiquetas dos pedidos e marca-os como "etiqueta impressa".
 *
 * @param object[] $pedidos Pedidos já pré-postados.
 * @return string|WP_Error PDF.
 */
function mc_etiquetas_dos_pedidos( $pedidos ) {
	$ids     = array();
	$codigos = array();

	foreach ( $pedidos as $p ) {
		if ( $p->get_meta( '_mc_prepostagem_id' ) ) {
			$ids[]     = (string) $p->get_meta( '_mc_prepostagem_id' );
			$codigos[] = (string) $p->get_meta( '_mc_codigo_objeto' );
		}
	}

	if ( ! $ids ) {
		return new WP_Error( 'mc_sem_pre', __( 'Nenhum dos pedidos escolhidos tem pré-postagem.', 'mineires-correios' ) );
	}

	$pdf = mc_rotulos_pdf( $ids, array_values( array_filter( $codigos ) ) );

	if ( is_wp_error( $pdf ) ) {
		return $pdf;
	}

	foreach ( $pedidos as $p ) {
		if ( $p->get_meta( '_mc_prepostagem_id' ) && ! $p->get_meta( '_mc_etiqueta_em' ) ) {
			$p->update_meta_data( '_mc_etiqueta_em', gmdate( 'Y-m-d H:i:s' ) );
			$p->save();
		}
	}

	return $pdf;
}

/**
 * Marca como enviado: guarda a data, conclui o pedido (se estiver ligado) e
 * avisa o cliente com o código de rastreio.
 *
 * @return true|WP_Error
 */
function mc_marcar_enviado( $pedido ) {
	$codigo = (string) $pedido->get_meta( '_mc_codigo_objeto' );

	if ( '' === $codigo ) {
		return new WP_Error( 'mc_sem_codigo', __( 'O pedido ainda não tem código de rastreio.', 'mineires-correios' ) );
	}

	if ( mc_estado( $pedido ) === 'enviado' ) {
		return new WP_Error( 'mc_ja_enviado', __( 'Este pedido já foi marcado como enviado.', 'mineires-correios' ) );
	}

	$pedido->update_meta_data( '_mc_enviado_em', gmdate( 'Y-m-d H:i:s' ) );
	$pedido->save();

	$texto = sprintf(
		/* translators: 1: código, 2: link */
		__( 'Seu pedido foi postado nos Correios! Código de rastreio: %1$s — acompanhe em %2$s', 'mineires-correios' ),
		$codigo,
		mc_url_rastreio( $codigo )
	);

	if ( '1' === (string) mc_cfg( 'concluir', '1' ) ) {
		// o e-mail de "pedido concluído" leva o código (ver rastreio.php)
		$pedido->add_order_note( $texto );
		$pedido->update_status( 'completed', __( 'Correios: pedido enviado.', 'mineires-correios' ) );
	} else {
		$pedido->add_order_note( $texto, 1 ); // nota ao cliente: o WooCommerce manda o e-mail
	}

	return true;
}
