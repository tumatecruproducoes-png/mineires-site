<?php
/**
 * A planilha: ler e conferir antes de gravar qualquer coisa.
 *
 * @package MineiresPerguntas
 */

defined( 'ABSPATH' ) || exit;

/** A planilha enviada pela tela, se ainda estiver no lugar. */
function mnp_csv_enviado() {
	$enviada = (string) get_option( 'mnp_csv_enviado', '' );

	return ( $enviada && file_exists( $enviada ) ) ? $enviada : '';
}

/**
 * Onde a planilha mora: só a que você envia pela tela.
 *
 * Até a versão 1.1.1 vinha uma planilha pronta dentro do plugin. Ela trazia o
 * gabarito, e qualquer pessoa conseguia baixá-la pelo endereço da pasta.
 */
function mnp_caminho_csv() {
	return mnp_csv_enviado();
}

/**
 * A pasta das planilhas enviadas, dentro de uploads.
 *
 * A planilha traz o gabarito junto, então ela não pode ficar à mão de quem
 * passar pelo endereço. Três cuidados: o nome do arquivo leva um sufixo
 * sorteado, a pasta ganha um .htaccess que nega tudo (vale no Apache) e um
 * index.html vazio, que impede a listagem em qualquer servidor.
 *
 * @return string|WP_Error Caminho da pasta, com barra no fim.
 */
function mnp_pasta_envio() {
	$up = wp_upload_dir();

	if ( ! empty( $up['error'] ) ) {
		return new WP_Error( 'uploads', $up['error'] );
	}

	$pasta = trailingslashit( $up['basedir'] ) . 'mineires-perguntas/';

	if ( ! wp_mkdir_p( $pasta ) ) {
		return new WP_Error( 'pasta', sprintf(
			/* translators: %s: caminho da pasta */
			__( 'Não consegui criar a pasta %s. Veja as permissões de uploads.', 'mineires-perguntas' ),
			$pasta ) );
	}

	if ( ! file_exists( $pasta . '.htaccess' ) ) {
		file_put_contents( $pasta . '.htaccess', // phpcs:ignore WordPress.WP.AlternativeFunctions
			"Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
	}

	if ( ! file_exists( $pasta . 'index.html' ) ) {
		file_put_contents( $pasta . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	return $pasta;
}

/*
 * As duas funções abaixo isolam as chamadas do PHP que só funcionam num
 * envio de verdade. Ficam atrás de function_exists para o banco de testes
 * poder trocá-las por versões de mentira e exercitar o resto do caminho.
 */

if ( ! function_exists( 'mnp_veio_de_envio' ) ) {
	function mnp_veio_de_envio( $tmp ) {
		return is_uploaded_file( $tmp );
	}
}

if ( ! function_exists( 'mnp_mover_envio' ) ) {
	function mnp_mover_envio( $de, $para ) {
		return move_uploaded_file( $de, $para ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

/**
 * Guarda a planilha que veio do formulário.
 *
 * @param array $arquivo Uma entrada de $_FILES.
 * @return string|WP_Error Caminho do arquivo guardado.
 */
function mnp_guardar_envio( $arquivo ) {
	if ( empty( $arquivo['name'] ) || ! isset( $arquivo['tmp_name'] ) ) {
		return new WP_Error( 'vazio', __( 'Nenhum arquivo foi escolhido.', 'mineires-perguntas' ) );
	}

	if ( ! empty( $arquivo['error'] ) ) {
		$erros = array(
			UPLOAD_ERR_INI_SIZE   => __( 'O arquivo passou do limite de upload do servidor.', 'mineires-perguntas' ),
			UPLOAD_ERR_FORM_SIZE  => __( 'O arquivo passou do limite do formulário.', 'mineires-perguntas' ),
			UPLOAD_ERR_PARTIAL    => __( 'O envio foi interrompido no meio. Tente de novo.', 'mineires-perguntas' ),
			UPLOAD_ERR_NO_FILE    => __( 'Nenhum arquivo foi escolhido.', 'mineires-perguntas' ),
			UPLOAD_ERR_NO_TMP_DIR => __( 'O servidor está sem pasta temporária.', 'mineires-perguntas' ),
			UPLOAD_ERR_CANT_WRITE => __( 'O servidor não conseguiu gravar o arquivo.', 'mineires-perguntas' ),
		);

		$codigo = (int) $arquivo['error'];

		return new WP_Error( 'envio', isset( $erros[ $codigo ] )
			? $erros[ $codigo ]
			: __( 'O envio falhou.', 'mineires-perguntas' ) );
	}

	if ( ! mnp_veio_de_envio( $arquivo['tmp_name'] ) ) {
		return new WP_Error( 'suspeito', __( 'Esse arquivo não veio de um envio de verdade.', 'mineires-perguntas' ) );
	}

	if ( (int) $arquivo['size'] > MNP_ENVIO_MAX ) {
		return new WP_Error( 'grande', sprintf(
			/* translators: %s: tamanho máximo */
			__( 'A planilha passa de %s. Divida em arquivos menores.', 'mineires-perguntas' ),
			size_format( MNP_ENVIO_MAX ) ) );
	}

	$ext = strtolower( pathinfo( $arquivo['name'], PATHINFO_EXTENSION ) );

	if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
		return new WP_Error( 'tipo', __( 'Mande um arquivo .csv. No Excel, "Salvar como → CSV UTF-8"; no Google Planilhas, "Baixar → .csv".', 'mineires-perguntas' ) );
	}

	$pasta = mnp_pasta_envio();

	if ( is_wp_error( $pasta ) ) {
		return $pasta;
	}

	$nome = 'perguntas-' . gmdate( 'Y-m-d' ) . '-' . wp_generate_password( 12, false, false ) . '.csv';
	$destino = $pasta . $nome;

	if ( ! mnp_mover_envio( $arquivo['tmp_name'], $destino ) ) {
		return new WP_Error( 'mover', __( 'Não consegui guardar o arquivo na pasta de uploads.', 'mineires-perguntas' ) );
	}

	// Lê antes de aceitar: planilha sem as colunas certas não entra.
	$linhas = mnp_ler_csv( $destino );

	if ( is_wp_error( $linhas ) ) {
		unlink( $destino ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $linhas;
	}

	$faltando = array_diff( array( 'pergunta', 'a', 'b', 'c', 'd', 'correta' ),
		array_keys( $linhas[0] ) );

	if ( $faltando ) {
		unlink( $destino ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		return new WP_Error( 'colunas', sprintf(
			/* translators: %s: nomes de colunas */
			__( 'Faltam colunas no cabeçalho: %s. A primeira linha tem de ser: tema;pergunta;a;b;c;d;correta;justificativa', 'mineires-perguntas' ),
			implode( ', ', $faltando ) ) );
	}

	mnp_apagar_envio();
	update_option( 'mnp_csv_enviado', $destino, false );
	update_option( 'mnp_csv_nome', sanitize_file_name( $arquivo['name'] ), false );

	return $destino;
}

/** Joga fora a planilha enviada. */
function mnp_apagar_envio() {
	$antiga = mnp_csv_enviado();

	if ( $antiga ) {
		unlink( $antiga ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	delete_option( 'mnp_csv_enviado' );
	delete_option( 'mnp_csv_nome' );

	return (bool) $antiga;
}

/** O nome que o arquivo enviado tinha no computador de quem mandou. */
function mnp_nome_envio() {
	return (string) get_option( 'mnp_csv_nome', '' );
}

/**
 * Lê a planilha.
 *
 * Aceita ponto e vírgula ou vírgula: o Excel em português salva com ponto e
 * vírgula, o Google Planilhas com vírgula, e não dá para exigir que quem
 * edita saiba a diferença. O separador é deduzido da primeira linha.
 *
 * @return array|WP_Error
 */
function mnp_ler_csv( $caminho = null ) {
	$caminho = $caminho ? $caminho : mnp_caminho_csv();

	if ( ! $caminho ) {
		return new WP_Error( 'sem_csv', __( 'Nenhuma planilha enviada ainda. As perguntas que já estão no teste continuam lá.', 'mineires-perguntas' ) );
	}

	if ( ! file_exists( $caminho ) ) {
		return new WP_Error( 'sem_csv', sprintf(
			/* translators: %s: caminho do arquivo */
			__( 'Não achei a planilha em %s', 'mineires-perguntas' ), $caminho ) );
	}

	$f = fopen( $caminho, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	if ( ! $f ) {
		return new WP_Error( 'sem_leitura',
			__( 'A planilha existe mas não abriu — veja as permissões do arquivo.', 'mineires-perguntas' ) );
	}

	$primeira = fgets( $f );

	// o BOM que o Excel põe na frente do arquivo estraga o nome da 1ª coluna
	$primeira = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $primeira );
	$sep = ( substr_count( $primeira, ';' ) >= substr_count( $primeira, ',' ) ) ? ';' : ',';

	$cabecalho = array_map( function ( $c ) {
		return strtolower( trim( $c ) );
	}, str_getcsv( trim( $primeira ), $sep ) );

	$linhas = array();
	$n = 1;

	while ( ( $campos = fgetcsv( $f, 0, $sep ) ) !== false ) {
		++$n;

		if ( count( $campos ) === 1 && '' === trim( (string) $campos[0] ) ) {
			continue;
		}

		$linha = array();

		foreach ( $cabecalho as $i => $nome ) {
			$linha[ $nome ] = isset( $campos[ $i ] ) ? trim( (string) $campos[ $i ] ) : '';
		}

		$linha['__linha'] = $n;
		$linhas[] = $linha;
	}

	fclose( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	if ( ! $linhas ) {
		return new WP_Error( 'vazia', __( 'A planilha não tem nenhuma pergunta.', 'mineires-perguntas' ) );
	}

	return $linhas;
}

/**
 * Confere a planilha inteira.
 *
 * Melhor descobrir aqui do que descobrir com cem perguntas tortas no ar.
 */
function mnp_conferir( $linhas ) {
	$problemas = array();
	$vistos = array();

	foreach ( $linhas as $l ) {
		$onde = sprintf( __( 'linha %d', 'mineires-perguntas' ), $l['__linha'] );

		if ( '' === ( isset( $l['pergunta'] ) ? $l['pergunta'] : '' ) ) {
			$problemas[] = "{$onde}: sem enunciado";
		}

		foreach ( array( 'a', 'b', 'c', 'd' ) as $letra ) {
			if ( '' === ( isset( $l[ $letra ] ) ? $l[ $letra ] : '' ) ) {
				$problemas[] = "{$onde}: alternativa {$letra} vazia";
			}
		}

		$correta = strtoupper( trim( isset( $l['correta'] ) ? $l['correta'] : '' ) );

		if ( ! in_array( $correta, array( 'A', 'B', 'C', 'D' ), true ) ) {
			$problemas[] = "{$onde}: resposta \"{$correta}\" — tem de ser A, B, C ou D";
		}

		$chave = mb_strtolower( trim( isset( $l['pergunta'] ) ? $l['pergunta'] : '' ) );

		if ( '' !== $chave && isset( $vistos[ $chave ] ) ) {
			$problemas[] = "{$onde}: enunciado repetido da linha {$vistos[ $chave ]}";
		}

		$vistos[ $chave ] = $l['__linha'];
	}

	return $problemas;
}

/** Quantas respostas de cada letra — serve para ver se o gabarito está viciado. */
function mnp_gabarito( $linhas ) {
	$conta = array( 'A' => 0, 'B' => 0, 'C' => 0, 'D' => 0 );

	foreach ( $linhas as $l ) {
		$c = strtoupper( trim( isset( $l['correta'] ) ? $l['correta'] : '' ) );

		if ( isset( $conta[ $c ] ) ) {
			++$conta[ $c ];
		}
	}

	return $conta;
}
