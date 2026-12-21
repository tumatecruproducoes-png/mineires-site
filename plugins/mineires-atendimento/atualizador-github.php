<?php
/**
 * Atualizador pelo GitHub — o mesmo arquivo vai dentro de cada plugin e tema do repositório.
 *
 * Como funciona: o WordPress (6.1 ou mais novo) já sabe perguntar "tem versão nova?" para qualquer
 * plugin/tema com o cabeçalho "Update URI: https://github.com/dono/repositorio". Este arquivo responde
 * a essa pergunta olhando as Releases do repositório, e o WordPress faz o resto (baixa, troca os
 * arquivos e, se estiver ligado, atualiza sozinho).
 *
 * Convenção: cada versão é uma Release com a tag  nome-da-pasta-vX.Y.Z  (ex.: teste-mineires-v1.22.0)
 * e um arquivo .zip anexo cujo nome começa com o nome da pasta (ex.: teste-mineires-1.22.0.zip).
 *
 * Para desligar as atualizações automáticas (continua avisando): define( 'MINEIRES_AUTO_UPDATE', false );
 * Para repositório PRIVADO: define( 'MINEIRES_GITHUB_TOKEN', 'token só de leitura' ); no wp-config.php.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'mineires_gh_repo' ) ) {

	/** "https://github.com/dono/repo" → "dono/repo" (vazio se não for do GitHub). */
	function mineires_gh_repo( $uri ) {
		if ( preg_match( '#^https://github\.com/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+?)(?:\.git)?/?$#', trim( (string) $uri ), $m ) ) {
			return $m[1];
		}

		return '';
	}

	/** Versão contida numa tag "pasta-v1.2.3" (vazio se a tag é de outra pasta). */
	function mineires_gh_versao_da_tag( $tag, $pasta ) {
		$prefixo = $pasta . '-v';

		if ( 0 === strpos( (string) $tag, $prefixo ) && preg_match( '/^\d+\.\d+(\.\d+)?$/', substr( $tag, strlen( $prefixo ) ) ) ) {
			return substr( $tag, strlen( $prefixo ) );
		}

		return '';
	}

	/**
	 * A release mais nova de uma pasta que tenha o .zip anexado.
	 *
	 * @param array  $releases Resposta de /releases da API do GitHub.
	 * @param string $pasta    Nome da pasta do plugin/tema.
	 * @param bool   $privado  Se true, usa a URL da API (precisa de token) em vez do link público.
	 * @return array|null versao, zip, url
	 */
	function mineires_gh_escolher( $releases, $pasta, $privado = false ) {
		$melhor = null;

		foreach ( (array) $releases as $r ) {
			if ( ! is_array( $r ) || ! empty( $r['draft'] ) || ! empty( $r['prerelease'] ) ) {
				continue;
			}

			$versao = mineires_gh_versao_da_tag( isset( $r['tag_name'] ) ? $r['tag_name'] : '', $pasta );

			if ( '' === $versao || ( $melhor && version_compare( $versao, $melhor['versao'], '<=' ) ) ) {
				continue;
			}

			foreach ( (array) ( isset( $r['assets'] ) ? $r['assets'] : array() ) as $a ) {
				$nome = isset( $a['name'] ) ? $a['name'] : '';

				if ( '.zip' === substr( $nome, -4 ) && 0 === strpos( $nome, $pasta ) ) {
					$link = $privado ? ( isset( $a['url'] ) ? $a['url'] : '' ) : ( isset( $a['browser_download_url'] ) ? $a['browser_download_url'] : '' );

					if ( '' !== $link ) {
						$melhor = array( 'versao' => $versao, 'zip' => $link, 'url' => isset( $r['html_url'] ) ? $r['html_url'] : '' );
					}

					break;
				}
			}
		}

		return $melhor;
	}

	/** Lê as releases do repositório (guardadas por 6 h; se o GitHub falhar, espera 1 h antes de tentar de novo). */
	function mineires_gh_releases( $repo ) {
		$chave = 'mineires_gh_' . md5( $repo );
		$cache = get_transient( $chave );

		if ( is_array( $cache ) ) {
			return $cache;
		}

		$cab = array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'Mineires-Atualizador' );

		if ( defined( 'MINEIRES_GITHUB_TOKEN' ) && MINEIRES_GITHUB_TOKEN ) {
			$cab['Authorization'] = 'Bearer ' . MINEIRES_GITHUB_TOKEN;
		}

		$url  = 'https://api.github.com/repos/' . $repo . '/releases?per_page=50';
		$args = array( 'timeout' => 15, 'headers' => $cab );
		$resp = apply_filters( 'mineires_gh_http', null, $url, $args );

		if ( null === $resp ) {
			$resp = wp_remote_get( $url, $args );
		}

		$lista = array();

		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$j = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			$lista = is_array( $j ) ? $j : array();
			set_transient( $chave, $lista, 6 * HOUR_IN_SECONDS );

			return $lista;
		}

		set_transient( $chave, array(), HOUR_IN_SECONDS );

		return array();
	}

	/**
	 * A resposta que o WordPress espera para um plugin ou tema.
	 *
	 * @param string $uri     Valor do cabeçalho Update URI.
	 * @param string $pasta   Pasta do plugin/tema.
	 * @param string $versao  Versão instalada.
	 * @return array|false
	 */
	function mineires_gh_resposta( $uri, $pasta, $versao ) {
		$repo = mineires_gh_repo( $uri );

		if ( '' === $repo ) {
			return false;
		}

		$privado = defined( 'MINEIRES_GITHUB_TOKEN' ) && MINEIRES_GITHUB_TOKEN;
		$achou   = mineires_gh_escolher( mineires_gh_releases( $repo ), $pasta, (bool) $privado );

		if ( ! $achou || version_compare( $achou['versao'], (string) $versao, '<=' ) ) {
			return false;
		}

		return array(
			'id'      => $uri . '#' . $pasta,
			'slug'    => $pasta,
			'version' => $achou['versao'],
			'url'     => $achou['url'],
			'package' => $achou['zip'],
		);
	}

	// Plugins: o WordPress chama update_plugins_{host} para quem tem Update URI de github.com.
	add_filter( 'update_plugins_github.com', function ( $resposta, $dados, $arquivo ) {
		if ( false !== $resposta && null !== $resposta ) {
			return $resposta;
		}

		return mineires_gh_resposta( isset( $dados['UpdateURI'] ) ? $dados['UpdateURI'] : '', dirname( $arquivo ), isset( $dados['Version'] ) ? $dados['Version'] : '0' );
	}, 10, 3 );

	// Temas: igual, com o nome da pasta do tema.
	add_filter( 'update_themes_github.com', function ( $resposta, $dados, $pasta ) {
		if ( false !== $resposta && null !== $resposta ) {
			return $resposta;
		}

		return mineires_gh_resposta( isset( $dados['UpdateURI'] ) ? $dados['UpdateURI'] : '', $pasta, isset( $dados['Version'] ) ? $dados['Version'] : '0' );
	}, 10, 3 );

	// Atualização automática ligada por padrão (só para o que vem do nosso GitHub).
	$mineires_auto = function ( $atualizar, $item ) {
		$id = is_object( $item ) && isset( $item->id ) ? (string) $item->id : '';

		if ( 0 === strpos( $id, 'https://github.com/' ) && ( ! defined( 'MINEIRES_AUTO_UPDATE' ) || MINEIRES_AUTO_UPDATE ) ) {
			return true;
		}

		return $atualizar;
	};
	add_filter( 'auto_update_plugin', $mineires_auto, 10, 2 );
	add_filter( 'auto_update_theme', $mineires_auto, 10, 2 );

	// Repositório privado: o download da release precisa do token e do tipo de conteúdo certo.
	add_filter( 'http_request_args', function ( $args, $url ) {
		if ( defined( 'MINEIRES_GITHUB_TOKEN' ) && MINEIRES_GITHUB_TOKEN && 0 === strpos( $url, 'https://api.github.com/repos/' ) && false !== strpos( $url, '/releases/assets/' ) ) {
			$args['headers']['Authorization'] = 'Bearer ' . MINEIRES_GITHUB_TOKEN;
			$args['headers']['Accept']        = 'application/octet-stream';
		}

		return $args;
	}, 10, 2 );
}
