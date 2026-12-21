/**
 * Atualização ao vivo no Personalizar.
 */
( function ( $ ) {
	'use strict';

	function bind( setting, selector ) {
		wp.customize( setting, function ( value ) {
			value.bind( function ( to ) {
				$( selector ).text( to );
			} );
		} );
	}

	bind( 'lu_hero_eyebrow', '.lu-hero .lu-eyebrow' );
	bind( 'lu_book_subtitle', '.lu-hero__subtitle' );
	bind( 'lu_author_name', '.lu-author__name' );
	bind( 'lu_author_role', '.lu-author__role' );
	bind( 'lu_cta_label', '.lu-hero__cta .lu-btn > span:first-child' );

	wp.customize( 'lu_accent_color', function ( value ) {
		value.bind( function ( to ) {
			document.documentElement.style.setProperty( '--lu-accent', to );
		} );
	} );
} )( jQuery );
