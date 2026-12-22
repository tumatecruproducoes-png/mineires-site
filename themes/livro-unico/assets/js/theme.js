/**
 * Livro Único — comportamento do tema.
 * Sem dependências.
 */
( function () {
	'use strict';

	var doc = document;

	/* ------------------------------------------------------------------
	 * Menu mobile
	 * --------------------------------------------------------------- */
	var burger = doc.querySelector( '.lu-burger' );
	var nav = doc.getElementById( 'lu-nav' );

	if ( burger && nav ) {
		burger.addEventListener( 'click', function () {
			var open = burger.getAttribute( 'aria-expanded' ) === 'true';
			burger.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
			nav.classList.toggle( 'is-open', ! open );
			doc.body.style.overflow = open ? '' : 'hidden';
		} );

		// Os itens do menu são âncoras da home: sem fechar a cortina, ela
		// ficaria por cima da seção para onde o link leva. Vale em qualquer
		// largura, porque agora o menu é hambúrguer em qualquer tela.
		nav.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( 'a' ) ) {
				burger.setAttribute( 'aria-expanded', 'false' );
				nav.classList.remove( 'is-open' );
				doc.body.style.overflow = '';
			}
		} );

		// Ao passar para tela larga, o menu deixa de ser cortina: solta a rolagem da página.
		if ( window.matchMedia ) {
			window.matchMedia( '(min-width: 1025px)' ).addEventListener( 'change', function ( e ) {
				if ( e.matches ) {
					burger.setAttribute( 'aria-expanded', 'false' );
					nav.classList.remove( 'is-open' );
					doc.body.style.overflow = '';
				}
			} );
		}

		doc.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && nav.classList.contains( 'is-open' ) ) {
				burger.setAttribute( 'aria-expanded', 'false' );
				nav.classList.remove( 'is-open' );
				doc.body.style.overflow = '';
				burger.focus();
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Cabeçalho com sombra ao rolar + barra de compra
	 * --------------------------------------------------------------- */
	var header = doc.getElementById( 'lu-header' );
	var buybar = doc.getElementById( 'lu-buybar' );
	var ticking = false;

	function onScroll() {
		var y = window.pageYOffset || doc.documentElement.scrollTop;

		if ( header ) {
			header.classList.toggle( 'is-stuck', y > 8 );
		}

		if ( buybar ) {
			var footer = doc.getElementById( 'lu-footer' );
			var nearFooter = false;

			if ( footer ) {
				nearFooter = footer.getBoundingClientRect().top < window.innerHeight - 60;
			}

			// Só aparece quando o botão de compra do topo já saiu da tela.
			var cta = doc.getElementById( 'lu-hero-cta' );
			var ctaVisivel = false;

			if ( cta ) {
				var r = cta.getBoundingClientRect();
				ctaVisivel = r.top >= 0 && r.bottom <= window.innerHeight; // inteiro na tela
			}

			buybar.classList.toggle( 'is-visible', ! ctaVisivel && ! nearFooter );
		}

		ticking = false;
	}

	window.addEventListener( 'scroll', function () {
		if ( ! ticking ) {
			window.requestAnimationFrame( onScroll );
			ticking = true;
		}
	}, { passive: true } );

	onScroll();

	/* ------------------------------------------------------------------
	 * Aparecer ao rolar
	 * --------------------------------------------------------------- */
	var reveals = doc.querySelectorAll( '.lu-reveal' );

	if ( reveals.length ) {
		if ( 'IntersectionObserver' in window ) {
			var io = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.isIntersecting ) {
						entry.target.classList.add( 'is-in' );
						io.unobserve( entry.target );
					}
				} );
			}, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 } );

			reveals.forEach( function ( el ) {
				io.observe( el );
			} );
		} else {
			reveals.forEach( function ( el ) {
				el.classList.add( 'is-in' );
			} );
		}
	}

	/* ------------------------------------------------------------------
	 * Formulários via AJAX
	 * --------------------------------------------------------------- */
	var forms = doc.querySelectorAll( '[data-lu-form]' );

	forms.forEach( function ( form ) {
		var success = form.querySelector( '[data-lu-success]' );
		var error = form.querySelector( '[data-lu-error]' );
		var button = form.querySelector( 'button[type="submit"]' );
		var label = form.querySelector( '[data-lu-label]' );
		var original = label ? label.textContent : '';

		function show( box, message ) {
			[ success, error ].forEach( function ( el ) {
				if ( el ) {
					el.classList.remove( 'is-visible' );
				}
			} );

			if ( ! box ) {
				return;
			}

			if ( message ) {
				var span = box.querySelector( 'span' );
				if ( span ) {
					span.textContent = message;
				}
			}

			box.classList.add( 'is-visible' );
			box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}

		form.addEventListener( 'submit', function ( e ) {
			if ( typeof window.FormData === 'undefined' || typeof window.fetch === 'undefined' ) {
				return; // deixa o envio normal acontecer
			}

			// Validação nativa do navegador.
			if ( ! form.checkValidity() ) {
				form.reportValidity();
				return;
			}

			e.preventDefault();

			var data = new FormData( form );
			data.set( 'action', 'lu_submit_form' );

			if ( button ) {
				button.classList.add( 'is-loading' );
				button.disabled = true;
			}
			if ( label && window.LU && LU.i18n ) {
				label.textContent = LU.i18n.sending;
			}

			fetch( ( window.LU && LU.ajaxUrl ) || form.action, {
				method: 'POST',
				credentials: 'same-origin',
				body: data
			} )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( res && res.success ) {
						show( success, res.data && res.data.message );
						form.reset();
					} else {
						show( error, ( res && res.data && res.data.message ) || ( window.LU && LU.i18n.error ) );
					}
				} )
				.catch( function () {
					show( error, window.LU && LU.i18n ? LU.i18n.error : 'Erro ao enviar.' );
				} )
				.then( function () {
					if ( button ) {
						button.classList.remove( 'is-loading' );
						button.disabled = false;
					}
					if ( label ) {
						label.textContent = original;
					}
				} );
		} );
	} );

	/* ------------------------------------------------------------------
	 * Limpa parâmetros de sucesso/erro da URL
	 * --------------------------------------------------------------- */
	if ( window.history && window.history.replaceState && /lu_(sent|error)=/.test( window.location.search ) ) {
		var url = new URL( window.location.href );
		url.searchParams.delete( 'lu_sent' );
		url.searchParams.delete( 'lu_error' );
		window.history.replaceState( {}, '', url.toString() );
	}
} )();
