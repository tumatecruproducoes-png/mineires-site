<?php
/**
 * Criação automática das páginas e do menu na ativação do tema.
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

/**
 * Páginas que o tema cria sozinho.
 */
function lu_default_pages() {
	return array(
		'quero-vender' => array(
			'title'    => __( 'Quero vender', 'livro-unico' ),
			'template' => 'page-quero-vender.php',
			'form'     => 'vender',
		),
		'comprar-em-lote' => array(
			'title'    => __( 'Quero comprar em lote', 'livro-unico' ),
			'template' => 'page-comprar-em-lote.php',
			'form'     => 'lote',
		),
		'corrigir-expressao' => array(
			'title'    => __( 'Corrigir expressão', 'livro-unico' ),
			'template' => 'page-corrigir-expressao.php',
			'form'     => 'corrigir',
		),
		'enviar-expressao' => array(
			'title'    => __( 'Enviar expressão', 'livro-unico' ),
			'template' => 'page-enviar-expressao.php',
			'form'     => 'enviar',
		),
	);
}

/**
 * Ao ativar o tema: cria as páginas, monta o menu principal e
 * deixa tudo pronto para uso.
 */
function lu_after_switch_theme() {
	$pages    = lu_default_pages();
	$menu_ids = array();

	foreach ( $pages as $slug => $page ) {
		$existing = get_page_by_path( $slug );

		if ( $existing ) {
			$page_id = $existing->ID;
		} else {
			$page_id = wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $page['title'],
				'post_name'    => $slug,
				'post_content' => '',
			) );
		}

		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_post_meta( $page_id, '_wp_page_template', $page['template'] );
			$menu_ids[] = $page_id;
		}
	}

	// Menu principal.
	if ( ! has_nav_menu( 'primary' ) ) {
		$menu_name = __( 'Menu principal', 'livro-unico' );
		$menu      = wp_get_nav_menu_object( $menu_name );
		$menu_id   = $menu ? $menu->term_id : wp_create_nav_menu( $menu_name );

		if ( ! is_wp_error( $menu_id ) ) {
			// Só popula se o menu estiver vazio.
			$items = wp_get_nav_menu_items( $menu_id );

			if ( empty( $items ) ) {
				foreach ( $menu_ids as $order => $page_id ) {
					wp_update_nav_menu_item( $menu_id, 0, array(
						'menu-item-object-id' => $page_id,
						'menu-item-object'    => 'page',
						'menu-item-type'      => 'post_type',
						'menu-item-status'    => 'publish',
						'menu-item-position'  => $order + 1,
					) );
				}
			}

			$locations            = get_theme_mod( 'nav_menu_locations', array() );
			$locations['primary'] = $menu_id;
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	// Marca que a instalação inicial foi feita.
	update_option( 'lu_setup_done', 1 );

	flush_rewrite_rules();
}
add_action( 'after_switch_theme', 'lu_after_switch_theme' );

/**
 * Aviso no painel quando falta configurar o essencial.
 */
function lu_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( $screen && 'dashboard' !== $screen->id && 'themes' !== $screen->id ) {
		return;
	}

	$missing = array();

	if ( ! lu_has_woo() ) {
		$missing[] = __( 'instale e ative o WooCommerce', 'livro-unico' );
	} elseif ( ! lu_get_book() ) {
		$missing[] = __( 'cadastre o livro como produto no WooCommerce', 'livro-unico' );
	}

	if ( ! lu_get_option( 'lu_author_photo', '' ) ) {
		$missing[] = __( 'adicione a foto e a biografia do autor em Personalizar', 'livro-unico' );
	}

	if ( ! $missing ) {
		return;
	}

	printf(
		'<div class="notice notice-info is-dismissible"><p><strong>%s</strong> %s. <a href="%s">%s</a></p></div>',
		esc_html__( 'Livro Único:', 'livro-unico' ),
		esc_html( implode( '; ', $missing ) ),
		esc_url( admin_url( 'customize.php' ) ),
		esc_html__( 'Abrir o Personalizar', 'livro-unico' )
	);
}
add_action( 'admin_notices', 'lu_admin_notice' );
