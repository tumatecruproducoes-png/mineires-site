<?php
/**
 * Limpeza da biblioteca de mídia.
 *
 * Varre as imagens do site e mostra as que nenhuma página, post, produto,
 * capa, logo, configuração, campo personalizado ou arquivo do tema usa.
 * Nada é apagado sozinho: a varredura só lista, e você escolhe.
 *
 * A varredura erra para o lado seguro. Qualquer sinal de uso — mesmo o nome
 * do arquivo aparecendo solto num texto — conta como "em uso", porque apagar
 * uma imagem usada é bem pior do que deixar uma imagem morta no servidor.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** Quantas imagens são conferidas por vez (cada rodada é uma requisição). */
const TM_CLEANUP_LOTE = 15;

/** Endereço da tela de limpeza. */
function tm_cleanup_url( $args = array() ) {
	return add_query_arg(
		array_merge( array( 'post_type' => 'tm_question', 'page' => 'tm-cleanup' ), $args ),
		admin_url( 'edit.php' )
	);
}

/* -------------------------------------------------------------------------
 * 1. Menu
 * ---------------------------------------------------------------------- */

function tm_cleanup_menu() {
	add_submenu_page(
		'edit.php?post_type=tm_question',
		__( 'Limpeza da biblioteca', 'teste-mineires' ),
		__( 'Limpeza', 'teste-mineires' ),
		'manage_options',
		'tm-cleanup',
		'tm_cleanup_page'
	);
}
add_action( 'admin_menu', 'tm_cleanup_menu', 30 );

/* -------------------------------------------------------------------------
 * 2. Onde a imagem pode estar sendo usada
 * ---------------------------------------------------------------------- */

/** Nomes de arquivo da imagem e de todos os tamanhos que o WordPress gerou. */
function tm_cleanup_filenames( $id ) {
	$nomes = array();
	$file  = get_post_meta( $id, '_wp_attached_file', true );

	if ( $file ) {
		$nomes[] = basename( $file );
	}

	$meta = wp_get_attachment_metadata( $id );

	if ( ! empty( $meta['file'] ) ) {
		$nomes[] = basename( $meta['file'] );
	}

	if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $tamanho ) {
			if ( ! empty( $tamanho['file'] ) ) {
				$nomes[] = basename( $tamanho['file'] );
			}
		}
	}

	return array_values( array_unique( array_filter( $nomes ) ) );
}

/**
 * O "nome-base" do arquivo, sem extensão e sem o sufixo de tamanho.
 * capa-livro-300x200.jpg → capa-livro
 */
function tm_cleanup_basename( $id ) {
	$file = (string) get_post_meta( $id, '_wp_attached_file', true );

	if ( ! $file ) {
		return '';
	}

	$nome = basename( $file );
	$nome = preg_replace( '/\.[a-z0-9]+$/i', '', $nome );

	return (string) preg_replace( '/-\d+x\d+$/', '', $nome );
}

/** Conteúdo dos arquivos do tema, lido uma vez por varredura. */
function tm_cleanup_theme_blob() {
	static $blob = null;

	if ( null !== $blob ) {
		return $blob;
	}

	$blob  = '';
	$pastas = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );

	foreach ( $pastas as $pasta ) {
		if ( ! is_dir( $pasta ) ) {
			continue;
		}

		$itens = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pasta, FilesystemIterator::SKIP_DOTS ) );

		foreach ( $itens as $item ) {
			if ( ! $item->isFile() || ! preg_match( '/\.(php|css|js|json|html)$/i', $item->getFilename() ) ) {
				continue;
			}

			if ( $item->getSize() > 512 * KB_IN_BYTES || strlen( $blob ) > 4 * MB_IN_BYTES ) {
				continue;
			}

			$blob .= "\n" . (string) @file_get_contents( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
	}

	return $blob;
}

/**
 * Procura onde a imagem aparece.
 *
 * @param int $id ID do anexo.
 * @return array Lista de lugares. Vazia = ninguém usa.
 */
function tm_cleanup_usage( $id ) {
	global $wpdb;

	$id    = (int) $id;
	$onde  = array();
	$base  = tm_cleanup_basename( $id );
	$curto = $base && strlen( $base ) < 4; // nome curto demais para procurar solto

	// --- marcada à mão para nunca ser apagada -----------------------
	if ( get_post_meta( $id, '_tm_keep', true ) ) {
		$onde[] = __( 'marcada para manter sempre', 'teste-mineires' );
		return $onde;
	}

	// --- capa (imagem destacada) de algum conteúdo ------------------
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$capa = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d",
		$id
	) );

	if ( $capa ) {
		$onde[] = sprintf(
			/* translators: %d: quantidade de conteúdos */
			_n( 'capa de %d conteúdo', 'capa de %d conteúdos', $capa, 'teste-mineires' ),
			$capa
		);
	}

	// --- foto de um UAI Card ----------------------------------------
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$cartao = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . tm_table() . ' WHERE photo_id = %d', $id ) );

	if ( $cartao ) {
		$onde[] = __( 'foto de um UAI Card', 'teste-mineires' );
	}

	// --- logo, ícone do site e ajustes do tema ----------------------
	if ( (int) get_option( 'site_icon' ) === $id ) {
		$onde[] = __( 'ícone do site', 'teste-mineires' );
	}

	$mods = get_theme_mods();

	if ( is_array( $mods ) ) {
		$serial = maybe_serialize( $mods );

		if ( (int) get_theme_mod( 'custom_logo' ) === $id ) {
			$onde[] = __( 'logo do site', 'teste-mineires' );
		} elseif ( $base && ! $curto && false !== strpos( (string) $serial, $base ) ) {
			$onde[] = __( 'personalização do tema', 'teste-mineires' );
		}
	}

	// --- galeria de produto do WooCommerce, ACF, construtores -------
	$padroes = array( $id, '"' . $id . '"', 'wp-image-' . $id );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$metas = $wpdb->get_results( $wpdb->prepare(
		"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
		  WHERE post_id <> %d
		    AND ( meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s )
		  LIMIT 40",
		$id,
		(string) $id,
		'%' . $wpdb->esc_like( 'wp-image-' . $id ) . '%',
		'%' . $wpdb->esc_like( '"' . $id . '"' ) . '%'
	) );

	foreach ( $metas as $meta ) {
		// lista de IDs separada por vírgula (galeria de produto, por exemplo)
		if ( preg_match( '/^[\d,\s]+$/', (string) $meta->meta_value ) ) {
			$ids = array_map( 'intval', preg_split( '/[,\s]+/', (string) $meta->meta_value ) );

			if ( ! in_array( $id, $ids, true ) ) {
				continue;
			}
		}

		$onde[] = sprintf(
			/* translators: 1: campo, 2: id do conteúdo */
			__( 'campo %1$s do conteúdo #%2$d', 'teste-mineires' ),
			$meta->meta_key,
			(int) $meta->post_id
		);
		break;
	}

	if ( $base && ! $curto ) {
		$como = '%' . $wpdb->esc_like( $base ) . '%';

		// --- dentro do texto de páginas, posts e produtos -----------
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$post = $wpdb->get_row( $wpdb->prepare(
			"SELECT ID, post_title, post_type FROM {$wpdb->posts}
			  WHERE ID <> %d AND post_status <> 'inherit' AND post_type <> 'revision'
			    AND ( post_content LIKE %s OR post_excerpt LIKE %s )
			  LIMIT 1",
			$id,
			$como,
			$como
		) );

		if ( $post ) {
			$onde[] = sprintf(
				/* translators: 1: título, 2: tipo de conteúdo */
				__( 'no texto de “%1$s” (%2$s)', 'teste-mineires' ),
				$post->post_title ? $post->post_title : '#' . $post->ID,
				$post->post_type
			);
		}

		// --- em algum campo personalizado ---------------------------
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$meta_nome = $wpdb->get_row( $wpdb->prepare(
			"SELECT post_id, meta_key FROM {$wpdb->postmeta}
			  WHERE post_id <> %d AND meta_value LIKE %s LIMIT 1",
			$id,
			$como
		) );

		if ( $meta_nome ) {
			$onde[] = sprintf(
				/* translators: 1: campo, 2: id do conteúdo */
				__( 'campo %1$s do conteúdo #%2$d', 'teste-mineires' ),
				$meta_nome->meta_key,
				(int) $meta_nome->post_id
			);
		}

		// --- em alguma configuração do site (widgets, plugins) ------
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$opcao = $wpdb->get_var( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options}
			  WHERE option_name NOT LIKE %s AND option_value LIKE %s LIMIT 1",
			$wpdb->esc_like( '_transient' ) . '%',
			$como
		) );

		if ( $opcao ) {
			$onde[] = sprintf(
				/* translators: %s: nome da configuração */
				__( 'configuração %s', 'teste-mineires' ),
				$opcao
			);
		}

		// --- em menus, categorias e perfis --------------------------
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$termo = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_value LIKE %s", $como ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$usuario = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_value LIKE %s", $como ) );

		if ( $termo ) {
			$onde[] = __( 'em uma categoria ou etiqueta', 'teste-mineires' );
		}

		if ( $usuario ) {
			$onde[] = __( 'no perfil de um usuário', 'teste-mineires' );
		}

		// --- escrita direto no tema ---------------------------------
		if ( false !== strpos( tm_cleanup_theme_blob(), $base ) ) {
			$onde[] = __( 'escrita num arquivo do tema', 'teste-mineires' );
		}
	} elseif ( $curto ) {
		// nome curto demais: não dá para procurar sem dar falso positivo
		$onde[] = __( 'nome curto demais para conferir com segurança', 'teste-mineires' );
	}

	/**
	 * Permite que outro plugin diga que está usando a imagem.
	 *
	 * @param array $onde Lugares encontrados.
	 * @param int   $id   ID do anexo.
	 */
	return apply_filters( 'tm_cleanup_usage', $onde, $id );
}

/** Quanto a imagem ocupa no disco, somando todos os tamanhos. */
function tm_cleanup_size( $id ) {
	$file = get_attached_file( $id );

	if ( ! $file || ! file_exists( $file ) ) {
		return 0;
	}

	$total = (int) filesize( $file );
	$meta  = wp_get_attachment_metadata( $id );
	$pasta = dirname( $file );

	if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $tamanho ) {
			$caminho = $pasta . '/' . basename( $tamanho['file'] );

			if ( file_exists( $caminho ) ) {
				$total += (int) filesize( $caminho );
			}
		}
	}

	return $total;
}

/* -------------------------------------------------------------------------
 * 3. A varredura, em lotes
 * ---------------------------------------------------------------------- */

/** Todos os IDs de imagem da biblioteca. */
function tm_cleanup_all_ids() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_map( 'intval', (array) $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts}
		  WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'
		  ORDER BY ID ASC"
	) );
}

/** Resultado guardado da última varredura. */
function tm_cleanup_state( $novo = null ) {
	if ( null !== $novo ) {
		update_option( 'tm_cleanup_state', $novo, false );
		return $novo;
	}

	$estado = get_option( 'tm_cleanup_state', array() );

	return is_array( $estado ) ? $estado : array();
}

/** Confere um lote e devolve o andamento. */
function tm_cleanup_run_chunk( $offset ) {
	$estado = tm_cleanup_state();

	if ( 0 === (int) $offset || empty( $estado['ids'] ) ) {
		$estado = array(
			'ids'     => tm_cleanup_all_ids(),
			'sobrando' => array(),
			'total'   => 0,
			'bytes'   => 0,
			'quando'  => current_time( 'mysql', true ),
		);
		$estado['total'] = count( $estado['ids'] );
	}

	$ids   = array_slice( $estado['ids'], (int) $offset, TM_CLEANUP_LOTE );
	$feito = (int) $offset + count( $ids );

	foreach ( $ids as $id ) {
		$onde = tm_cleanup_usage( $id );

		if ( $onde ) {
			continue;
		}

		$bytes = tm_cleanup_size( $id );

		$estado['sobrando'][] = array(
			'id'    => (int) $id,
			'bytes' => $bytes,
		);

		$estado['bytes'] += $bytes;
	}

	$estado['feito'] = $feito;

	tm_cleanup_state( $estado );

	return array(
		'feito'     => $feito,
		'total'     => (int) $estado['total'],
		'sem_uso'   => count( $estado['sobrando'] ),
		'bytes'     => (int) $estado['bytes'],
		'terminou'  => $feito >= (int) $estado['total'],
	);
}

/** AJAX: roda um lote. */
function tm_cleanup_ajax_scan() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sem permissão.', 'teste-mineires' ) ) );
	}

	check_ajax_referer( 'tm_cleanup' );

	$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

	wp_send_json_success( tm_cleanup_run_chunk( $offset ) );
}
add_action( 'wp_ajax_tm_cleanup_scan', 'tm_cleanup_ajax_scan' );

/* -------------------------------------------------------------------------
 * 4. Apagar (ou proteger) o que foi marcado
 * ---------------------------------------------------------------------- */

/** O WordPress está com a lixeira de mídia ligada? */
function tm_cleanup_has_trash() {
	return defined( 'MEDIA_TRASH' ) && MEDIA_TRASH;
}

/** Registra o que saiu, para você saber depois. */
function tm_cleanup_log( $linhas ) {
	$log = get_option( 'tm_cleanup_log', array() );
	$log = is_array( $log ) ? $log : array();
	$log = array_merge( $linhas, $log );

	update_option( 'tm_cleanup_log', array_slice( $log, 0, 200 ), false );
}

function tm_cleanup_router() {
	if ( ! is_admin() || empty( $_POST['tm_cleanup_do'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	check_admin_referer( 'tm_cleanup' );

	$acao = sanitize_key( wp_unslash( $_POST['tm_cleanup_do'] ) );
	$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	$ids  = array_values( array_filter( $ids ) );

	if ( ! $ids ) {
		wp_safe_redirect( tm_cleanup_url( array( 'tm_msg' => 'vazio' ) ) );
		exit;
	}

	if ( 'manter' === $acao ) {
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_tm_keep', 1 );
		}

		tm_cleanup_forget( $ids );

		wp_safe_redirect( tm_cleanup_url( array( 'tm_msg' => 'mantidas', 'tm_n' => count( $ids ) ) ) );
		exit;
	}

	$forcar  = ( 'apagar' === $acao ) || ! tm_cleanup_has_trash();
	$apagou  = 0;
	$pulou   = 0;
	$bytes   = 0;
	$linhas  = array();

	foreach ( $ids as $id ) {
		$anexo = get_post( $id );

		if ( ! $anexo || 'attachment' !== $anexo->post_type ) {
			continue;
		}

		// confere de novo, agora: a lista pode ter envelhecido
		if ( tm_cleanup_usage( $id ) ) {
			$pulou++;
			continue;
		}

		$tamanho = tm_cleanup_size( $id );
		$arquivo = basename( (string) get_attached_file( $id ) );

		if ( wp_delete_attachment( $id, $forcar ) ) {
			$apagou++;
			$bytes += $tamanho;
			$linhas[] = array(
				'id'      => (int) $id,
				'arquivo' => $arquivo,
				'bytes'   => (int) $tamanho,
				'quando'  => current_time( 'mysql', true ),
				'modo'    => $forcar ? 'apagada' : 'lixeira',
			);
		}
	}

	if ( $linhas ) {
		tm_cleanup_log( $linhas );
	}

	tm_cleanup_forget( $ids );

	wp_safe_redirect( tm_cleanup_url( array(
		'tm_msg'   => 'apagadas',
		'tm_n'     => $apagou,
		'tm_pulou' => $pulou,
		'tm_bytes' => $bytes,
	) ) );
	exit;
}
add_action( 'admin_init', 'tm_cleanup_router', 5 );

/** Tira IDs já resolvidos da lista guardada. */
function tm_cleanup_forget( $ids ) {
	$estado = tm_cleanup_state();

	if ( empty( $estado['sobrando'] ) ) {
		return;
	}

	$ids = array_map( 'intval', $ids );

	$estado['sobrando'] = array_values( array_filter(
		$estado['sobrando'],
		static function ( $linha ) use ( $ids ) {
			return ! in_array( (int) $linha['id'], $ids, true );
		}
	) );

	$estado['bytes'] = array_sum( wp_list_pluck( $estado['sobrando'], 'bytes' ) );

	tm_cleanup_state( $estado );
}

/* -------------------------------------------------------------------------
 * 5. A tela
 * ---------------------------------------------------------------------- */

function tm_cleanup_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$estado  = tm_cleanup_state();
	$lista   = isset( $estado['sobrando'] ) ? $estado['sobrando'] : array();
	$total   = isset( $estado['total'] ) ? (int) $estado['total'] : 0;
	$quando  = isset( $estado['quando'] ) ? $estado['quando'] : '';
	$parcial = $lista && isset( $estado['feito'] ) && $estado['feito'] < $total;

	// as maiores primeiro: é onde está o espaço
	usort( $lista, static function ( $a, $b ) {
		return (int) $b['bytes'] <=> (int) $a['bytes'];
	} );

	?>
	<div class="wrap tm-limpeza">
		<h1><?php esc_html_e( 'Limpeza da biblioteca', 'teste-mineires' ); ?></h1>

		<p class="description" style="max-width:75ch">
			<?php esc_html_e( 'A varredura procura cada imagem da biblioteca em páginas, posts, produtos, capas, galerias, campos personalizados, menus, configurações do site e nos arquivos do tema. Aparecem aqui só as que não foram encontradas em lugar nenhum.', 'teste-mineires' ); ?>
		</p>

		<?php tm_cleanup_notice(); ?>

		<div class="tm-limpeza__topo">
			<button type="button" class="button button-primary" id="tm-varrer">
				<?php esc_html_e( 'Varrer a biblioteca', 'teste-mineires' ); ?>
			</button>

			<span id="tm-progresso" class="tm-limpeza__progresso" role="status" aria-live="polite">
				<?php if ( $quando ) : ?>
					<?php
					printf(
						/* translators: 1: quantidade, 2: data */
						esc_html__( 'Última varredura: %1$s sem uso, em %2$s.', 'teste-mineires' ),
						esc_html( number_format_i18n( count( $lista ) ) ),
						esc_html( mysql2date( 'd/m/Y H:i', $quando ) )
					);
					?>
					<?php if ( $parcial ) : ?>
						<strong><?php esc_html_e( '(a varredura não terminou)', 'teste-mineires' ); ?></strong>
					<?php endif; ?>
				<?php endif; ?>
			</span>
		</div>

		<?php if ( ! tm_cleanup_has_trash() ) : ?>
			<div class="notice notice-info inline" style="margin:14px 0">
				<p>
					<?php esc_html_e( 'Neste site o WordPress apaga imagens de vez, sem lixeira. Para poder recuperar o que apagar, coloque esta linha no wp-config.php:', 'teste-mineires' ); ?>
					<code>define( 'MEDIA_TRASH', true );</code>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( $lista ) : ?>
			<form method="post">
				<?php wp_nonce_field( 'tm_cleanup' ); ?>

				<div class="tablenav top">
					<div class="alignleft actions">
						<?php if ( tm_cleanup_has_trash() ) : ?>
							<button type="submit" name="tm_cleanup_do" value="lixeira" class="button button-primary">
								<?php esc_html_e( 'Mover para a lixeira', 'teste-mineires' ); ?>
							</button>
						<?php endif; ?>
						<button type="submit" name="tm_cleanup_do" value="apagar" class="button"
							onclick="return confirm('<?php echo esc_js( __( 'Apagar de vez as imagens marcadas? Isso não tem volta sem um backup.', 'teste-mineires' ) ); ?>');">
							<?php esc_html_e( 'Apagar de vez', 'teste-mineires' ); ?>
						</button>
						<button type="submit" name="tm_cleanup_do" value="manter" class="button">
							<?php esc_html_e( 'Manter sempre', 'teste-mineires' ); ?>
						</button>
					</div>
					<div class="tablenav-pages">
						<span class="displaying-num">
							<?php
							printf(
								/* translators: 1: quantidade, 2: espaço */
								esc_html__( '%1$s imagens · %2$s de espaço', 'teste-mineires' ),
								esc_html( number_format_i18n( count( $lista ) ) ),
								esc_html( size_format( array_sum( wp_list_pluck( $lista, 'bytes' ) ), 1 ) )
							);
							?>
						</span>
					</div>
				</div>

				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<td class="check-column"><input type="checkbox" id="tm-todas" /></td>
							<th style="width:90px"><?php esc_html_e( 'Imagem', 'teste-mineires' ); ?></th>
							<th><?php esc_html_e( 'Arquivo', 'teste-mineires' ); ?></th>
							<th style="width:130px"><?php esc_html_e( 'Medidas', 'teste-mineires' ); ?></th>
							<th style="width:110px"><?php esc_html_e( 'Espaço', 'teste-mineires' ); ?></th>
							<th style="width:140px"><?php esc_html_e( 'Enviada em', 'teste-mineires' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $lista as $linha ) : ?>
							<?php
							$id   = (int) $linha['id'];
							$post = get_post( $id );

							if ( ! $post ) {
								continue;
							}

							$meta = wp_get_attachment_metadata( $id );
							$arq  = basename( (string) get_attached_file( $id ) );
							?>
							<tr>
								<th class="check-column">
									<input type="checkbox" name="ids[]" value="<?php echo esc_attr( $id ); ?>" />
								</th>
								<td>
									<a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>" target="_blank" rel="noopener">
										<?php echo wp_get_attachment_image( $id, array( 70, 70 ), true, array( 'style' => 'width:70px;height:70px;object-fit:cover;border-radius:6px' ) ); ?>
									</a>
								</td>
								<td>
									<strong><?php echo esc_html( $arq ); ?></strong><br/>
									<span class="description"><?php echo esc_html( get_the_title( $id ) ); ?></span>
									<div class="row-actions">
										<span><a href="<?php echo esc_url( wp_get_attachment_url( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'abrir', 'teste-mineires' ); ?></a> | </span>
										<span><a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'detalhes', 'teste-mineires' ); ?></a></span>
									</div>
								</td>
								<td>
									<?php
									echo ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) )
										? esc_html( $meta['width'] . ' × ' . $meta['height'] )
										: '<span class="description">—</span>';
									?>
								</td>
								<td><?php echo esc_html( size_format( (int) $linha['bytes'], 1 ) ); ?></td>
								<td><?php echo esc_html( mysql2date( 'd/m/Y', $post->post_date ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</form>
		<?php elseif ( $quando ) : ?>
			<p style="padding:24px 0"><?php esc_html_e( 'Nenhuma imagem sem uso. A biblioteca está limpa.', 'teste-mineires' ); ?></p>
		<?php endif; ?>

		<?php tm_cleanup_log_box(); ?>
	</div>

	<style>
		.tm-limpeza__topo { display: flex; align-items: center; gap: 14px; margin: 16px 0 4px; }
		.tm-limpeza__progresso { color: #50575e; }
		.tm-limpeza__barra { width: 220px; height: 8px; border-radius: 999px; background: #dcdcde; overflow: hidden; }
		.tm-limpeza__barra span { display: block; height: 100%; width: 0; background: #2271b1; transition: width .2s; }
		.tm-limpeza__log { margin-top: 28px; max-width: 900px; }
		.tm-limpeza__log summary { cursor: pointer; font-weight: 600; }
		.tm-limpeza__log table { margin-top: 10px; }
	</style>

	<script>
	( function () {
		var botao = document.getElementById( 'tm-varrer' );
		var saida = document.getElementById( 'tm-progresso' );

		document.getElementById( 'tm-todas' ) && document.getElementById( 'tm-todas' ).addEventListener( 'change', function ( e ) {
			document.querySelectorAll( 'input[name="ids[]"]' ).forEach( function ( c ) { c.checked = e.target.checked; } );
		} );

		if ( ! botao ) { return; }

		var barra = document.createElement( 'span' );
		barra.className = 'tm-limpeza__barra';
		barra.innerHTML = '<span></span>';
		barra.hidden = true;
		botao.parentNode.insertBefore( barra, saida );

		botao.addEventListener( 'click', function () {
			botao.disabled = true;
			barra.hidden = false;
			rodar( 0 );
		} );

		function rodar( offset ) {
			var corpo = new FormData();
			corpo.append( 'action', 'tm_cleanup_scan' );
			corpo.append( '_wpnonce', '<?php echo esc_js( wp_create_nonce( 'tm_cleanup' ) ); ?>' );
			corpo.append( 'offset', offset );

			fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: corpo } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( ! res || ! res.success ) {
						saida.textContent = '<?php echo esc_js( __( 'A varredura falhou. Recarregue a página e tente de novo.', 'teste-mineires' ) ); ?>';
						botao.disabled = false;
						return;
					}

					var d = res.data;
					barra.firstChild.style.width = ( d.total ? ( d.feito / d.total * 100 ) : 100 ) + '%';
					saida.textContent = d.feito + ' / ' + d.total + ' · ' + d.sem_uso + ' <?php echo esc_js( __( 'sem uso', 'teste-mineires' ) ); ?>';

					if ( d.terminou ) {
						window.location.reload();
						return;
					}

					rodar( d.feito );
				} )
				.catch( function () {
					saida.textContent = '<?php echo esc_js( __( 'A varredura parou. Recarregue a página e tente de novo.', 'teste-mineires' ) ); ?>';
					botao.disabled = false;
				} );
		}
	} )();
	</script>
	<?php
}

/** Recados depois de uma ação. */
function tm_cleanup_notice() {
	$msg = isset( $_GET['tm_msg'] ) ? sanitize_key( wp_unslash( $_GET['tm_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$n   = isset( $_GET['tm_n'] ) ? absint( $_GET['tm_n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( ! $msg ) {
		return;
	}

	if ( 'apagadas' === $msg ) {
		$bytes = isset( $_GET['tm_bytes'] ) ? absint( $_GET['tm_bytes'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pulou = isset( $_GET['tm_pulou'] ) ? absint( $_GET['tm_pulou'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$texto = sprintf(
			/* translators: 1: quantidade, 2: espaço */
			_n( '%1$s imagem apagada, %2$s liberados.', '%1$s imagens apagadas, %2$s liberados.', $n, 'teste-mineires' ),
			number_format_i18n( $n ),
			size_format( $bytes, 1 )
		);

		if ( $pulou ) {
			$texto .= ' ' . sprintf(
				/* translators: %d: quantidade */
				_n( '%d foi poupada porque passou a ser usada depois da varredura.', '%d foram poupadas porque passaram a ser usadas depois da varredura.', $pulou, 'teste-mineires' ),
				$pulou
			);
		}

		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $texto ) );
		return;
	}

	$textos = array(
		'vazio'    => array( 'warning', __( 'Marque pelo menos uma imagem.', 'teste-mineires' ) ),
		'mantidas' => array( 'success', sprintf(
			/* translators: %d: quantidade */
			_n( '%d imagem marcada para manter sempre.', '%d imagens marcadas para manter sempre.', $n, 'teste-mineires' ),
			$n
		) ),
	);

	if ( isset( $textos[ $msg ] ) ) {
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $textos[ $msg ][0] ),
			esc_html( $textos[ $msg ][1] )
		);
	}
}

/** Histórico do que já saiu. */
function tm_cleanup_log_box() {
	$log = get_option( 'tm_cleanup_log', array() );

	if ( ! is_array( $log ) || ! $log ) {
		return;
	}

	?>
	<details class="tm-limpeza__log">
		<summary>
			<?php
			printf(
				/* translators: %s: quantidade */
				esc_html__( 'O que já foi apagado (%s)', 'teste-mineires' ),
				esc_html( number_format_i18n( count( $log ) ) )
			);
			?>
		</summary>
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Arquivo', 'teste-mineires' ); ?></th>
					<th style="width:110px"><?php esc_html_e( 'Espaço', 'teste-mineires' ); ?></th>
					<th style="width:120px"><?php esc_html_e( 'Como', 'teste-mineires' ); ?></th>
					<th style="width:160px"><?php esc_html_e( 'Quando', 'teste-mineires' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array_slice( $log, 0, 50 ) as $linha ) : ?>
					<tr>
						<td><?php echo esc_html( isset( $linha['arquivo'] ) ? $linha['arquivo'] : '' ); ?></td>
						<td><?php echo esc_html( size_format( isset( $linha['bytes'] ) ? (int) $linha['bytes'] : 0, 1 ) ); ?></td>
						<td><?php echo esc_html( isset( $linha['modo'] ) && 'lixeira' === $linha['modo'] ? __( 'lixeira', 'teste-mineires' ) : __( 'apagada', 'teste-mineires' ) ); ?></td>
						<td><?php echo esc_html( isset( $linha['quando'] ) ? mysql2date( 'd/m/Y H:i', $linha['quando'] ) : '' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</details>
	<?php
}
