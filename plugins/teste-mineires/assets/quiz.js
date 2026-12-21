/**
 * Teste antes da compra — controle da tela.
 * O gabarito fica no servidor: aqui só chegam as alternativas.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'tm-quiz' );

	if ( ! root || typeof window.TM === 'undefined' ) {
		return;
	}

	var steps = {};
	root.querySelectorAll( '.tm-step' ).forEach( function ( el ) {
		steps[ el.dataset.step ] = el;
	} );

	var startForm = document.getElementById( 'tm-start-form' );

	if ( ! startForm ) {
		return; // já aprovado ou teste indisponível
	}

	var emailField  = document.getElementById( 'tm-f-email' );
	var startError  = document.getElementById( 'tm-start-error' );
	var countEl     = document.getElementById( 'tm-count' );
	var timerEl     = document.getElementById( 'tm-timer' );
	var barEl       = document.getElementById( 'tm-bar' );
	var questionEl  = document.getElementById( 'tm-question' );
	var optionsEl   = document.getElementById( 'tm-options' );
	var scoreEl     = document.getElementById( 'tm-score' );

	var token   = '';
	var current = null;
	var timer   = null;
	var locked  = false;

	function show( name ) {
		Object.keys( steps ).forEach( function ( key ) {
			steps[ key ].hidden = key !== name;
		} );
	}

	function post( action, data, form ) {
		var body = form ? new FormData( form ) : new FormData();
		body.append( 'action', action );
		body.append( 'nonce', TM.nonce );

		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return fetch( TM.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( r ) {
			return r.json();
		} );
	}

	/* ---------------------------------------------------------------
	 * Cronômetro
	 * ------------------------------------------------------------ */

	function stopTimer() {
		if ( timer ) {
			clearInterval( timer );
			timer = null;
		}
	}

	function startTimer( seconds ) {
		stopTimer();

		var total = seconds;
		var left  = seconds;

		timerEl.textContent = left + 's';
		timerEl.classList.remove( 'is-low' );
		barEl.style.transition = 'none';
		barEl.style.width = '100%';

		// força o reflow para a barra reiniciar do zero
		void barEl.offsetWidth;
		barEl.style.transition = 'width 1s linear';

		timer = setInterval( function () {
			left -= 1;

			if ( left <= 0 ) {
				stopTimer();
				timerEl.textContent = '0s';
				barEl.style.width = '0%';
				answer( -1 ); // deixou o tempo acabar
				return;
			}

			timerEl.textContent = left + 's';
			timerEl.classList.toggle( 'is-low', left <= 5 );
			barEl.style.width = ( left / total * 100 ) + '%';
		}, 1000 );

		// primeira redução imediata para a barra começar a andar
		barEl.style.width = ( ( total - 1 ) / total * 100 ) + '%';
	}

	/* ---------------------------------------------------------------
	 * Perguntas
	 * ------------------------------------------------------------ */

	function renderQuestion( q ) {
		current = q;
		locked  = false;

		countEl.textContent  = TM.i18n.question + ' ' + q.index + ' ' + TM.i18n.of + ' ' + q.total;
		questionEl.textContent = q.question;

		optionsEl.innerHTML = '';

		q.options.forEach( function ( text, i ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'tm-option';
			btn.innerHTML = '<span class="tm-option__letter">' + String.fromCharCode( 65 + i ) + '</span><span>' + escapeHtml( text ) + '</span>';
			btn.addEventListener( 'click', function () {
				answer( i, btn );
			} );
			optionsEl.appendChild( btn );
		} );

		startTimer( q.seconds );
	}

	function escapeHtml( text ) {
		var div = document.createElement( 'div' );
		div.textContent = text;
		return div.innerHTML;
	}

	function answer( choice, button ) {
		if ( locked || ! current ) {
			return;
		}

		locked = true;
		stopTimer();

		optionsEl.querySelectorAll( '.tm-option' ).forEach( function ( el ) {
			el.disabled = true;
		} );

		if ( button ) {
			button.classList.add( 'is-chosen' );
		} else {
			timerEl.textContent = TM.i18n.timeUp;
		}

		post( 'tm_answer', {
			token: token,
			index: current.index,
			choice: choice
		} ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				fail( res && res.data ? res.data.message : TM.i18n.error );
				return;
			}

			var data = res.data;

			if ( button ) {
				button.classList.add( data.correct ? 'is-right' : 'is-wrong' );
			}

			if ( typeof data.score !== 'undefined' ) {
				scoreEl.textContent = data.score + ' ✓';
			}

			setTimeout( function () {
				if ( data.finished ) {
					renderResult( data );
				} else {
					renderQuestion( data.question );
				}
			}, 550 );
		} ).catch( function () {
			fail( TM.i18n.error );
		} );
	}

	function fail( message ) {
		show( 'intro' );
		startError.textContent = message;
		startError.classList.add( 'is-visible' );
	}

	/* ---------------------------------------------------------------
	 * Resultado
	 * ------------------------------------------------------------ */

	function renderResult( data ) {
		var badge   = document.getElementById( 'tm-result-badge' );
		var title   = document.getElementById( 'tm-result-title' );
		var text    = document.getElementById( 'tm-result-text' );
		var actions = document.getElementById( 'tm-result-actions' );

		badge.className = 'tm-badge ' + ( data.passed ? 'tm-badge--ok' : 'tm-badge--no' );
		badge.textContent = data.passed ? TM.i18n.approved : TM.i18n.rejected;

		title.textContent = data.score + ' de ' + data.total + ' ' + TM.i18n.hits;

		var antigo = document.getElementById( 'tm-result-number' );
		if ( antigo ) { antigo.remove(); }

		if ( data.passed && data.number ) {
			var box = document.createElement( 'p' );
			box.id = 'tm-result-number';
			box.className = 'tm-number';
			box.innerHTML = '<span>N\u00famero de usu\u00e1rio (NU)</span>';
			var strong = document.createElement( 'strong' );
			strong.textContent = data.number;
			box.appendChild( strong );
			title.insertAdjacentElement( 'afterend', box );
		}

		var links = [];

		function botao( classe, href, texto ) {
			var a = document.createElement( 'a' );
			a.className = classe;
			a.href = href;
			a.textContent = texto;
			return a;
		}

		if ( data.passed ) {
			text.textContent = TM.i18n.okText;

			if ( data.combo ) {
				// o caminho principal é levar os dois; o cartão sozinho fica como alternativa
				links.push( botao( 'tm-btn', data.combo.url, TM.i18n.comboButton.replace( '%s', data.combo.preco ) ) );

				var nota = document.createElement( 'p' );
				nota.className = 'tm-result__nota';
				nota.textContent = TM.i18n.comboSave.replace( '%s', data.combo.economia );
				links.push( nota );

				links.push( botao( 'tm-btn tm-btn--ghost', data.buyUrl, TM.i18n.onlyCard ) );
			} else {
				links.push( botao( 'tm-btn', data.buyUrl, TM.i18n.okButton ) );
			}
		} else {
			text.textContent = TM.i18n.noText
				.replace( '%1$d', data.needed - data.score )
				.replace( '%2$d', data.needed )
				.replace( '%3$s', data.retryIn );

			if ( data.bookUrl ) {
				links.push( botao( 'tm-btn', data.bookUrl, TM.i18n.bookButton ) );
			}

			links.push( botao( 'tm-btn tm-btn--ghost', window.location.origin, TM.i18n.noButton ) );
		}

		actions.innerHTML = '';
		links.forEach( function ( el ) { actions.appendChild( el ); } );

		show( 'result' );
		root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}

	/* ---------------------------------------------------------------
	 * Início
	 * ------------------------------------------------------------ */

	startForm.addEventListener( 'submit', function ( e ) {
		e.preventDefault();

		var button = startForm.querySelector( 'button[type="submit"]' );
		var label  = startForm.querySelector( '[data-label]' );
		var original = label ? label.textContent : '';

		startError.classList.remove( 'is-visible' );

		// campos obrigatórios
		var faltando = false;

		startForm.querySelectorAll( '[data-required]' ).forEach( function ( el ) {
			var vazio = ( el.type === 'file' ) ? ! el.files.length : ! el.value.trim();
			el.classList.toggle( 'is-missing', vazio );
			if ( vazio ) { faltando = true; }
		} );

		if ( faltando ) {
			startError.textContent = TM.i18n.required;
			startError.classList.add( 'is-visible' );
			startForm.querySelector( '.is-missing' ).focus();
			return;
		}

		// Grupos em que basta um dos campos: a filiação, por exemplo.
		var grupoVazio = null;

		Object.keys( TM.groups || {} ).forEach( function ( nome ) {
			if ( grupoVazio ) {
				return;
			}

			var campos = startForm.querySelectorAll( '[data-group="' + nome + '"]' );

			if ( ! campos.length ) {
				return;
			}

			var algum = false;

			campos.forEach( function ( el ) {
				if ( el.value.trim() ) { algum = true; }
			} );

			if ( ! algum ) {
				grupoVazio = nome;
				campos.forEach( function ( el ) {
					el.classList.add( 'is-missing' );
				} );
			}
		} );

		if ( grupoVazio ) {
			startError.textContent = TM.groups[ grupoVazio ];
			startError.classList.add( 'is-visible' );
			startForm.querySelector( '[data-group="' + grupoVazio + '"]' ).focus();
			return;
		}

		if ( emailField && emailField.value.indexOf( '@' ) === -1 ) {
			startError.textContent = 'Informe um e-mail válido.';
			startError.classList.add( 'is-visible' );
			return;
		}

		var foto = startForm.querySelector( 'input[type="file"]' );

		if ( foto && foto.files.length && foto.files[0].size > 5 * 1024 * 1024 ) {
			startError.textContent = TM.i18n.photoBig;
			startError.classList.add( 'is-visible' );
			return;
		}

		button.classList.add( 'is-loading' );
		button.disabled = true;
		if ( label ) {
			label.textContent = TM.i18n.sending;
		}

		post( 'tm_start', {}, startForm ).then( function ( res ) {
			button.classList.remove( 'is-loading' );
			button.disabled = false;
			if ( label ) {
				label.textContent = original;
			}

			if ( ! res || ! res.success ) {
				startError.innerHTML = res && res.data ? res.data.message : TM.i18n.error;
				startError.classList.add( 'is-visible' );
				return;
			}

			token = res.data.token;
			scoreEl.textContent = '';
			show( 'quiz' );
			renderQuestion( res.data.question );
		} ).catch( function () {
			button.classList.remove( 'is-loading' );
			button.disabled = false;
			if ( label ) {
				label.textContent = original;
			}
			startError.textContent = TM.i18n.error;
			startError.classList.add( 'is-visible' );
		} );
	} );

	// Avisa se tentar sair no meio do teste.
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( token && current && steps.quiz && ! steps.quiz.hidden ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	function limparMarca( alvo ) {
		if ( ! alvo || ! alvo.classList ) {
			return;
		}

		alvo.classList.remove( 'is-missing' );

		// Num grupo, preencher um campo desobriga os irmãos.
		var grupo = alvo.dataset ? alvo.dataset.group : '';

		if ( grupo && alvo.value.trim() ) {
			startForm.querySelectorAll( '[data-group="' + grupo + '"]' ).forEach( function ( el ) {
				el.classList.remove( 'is-missing' );
			} );
		}
	}

	startForm.addEventListener( 'input', function ( e ) {
		limparMarca( e.target );
	} );

	startForm.addEventListener( 'change', function ( e ) {
		limparMarca( e.target );
	} );

	// Responder com o teclado: 1-4 ou A-D.
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! current || locked || steps.quiz.hidden ) {
			return;
		}

		var map = { '1': 0, '2': 1, '3': 2, '4': 3, 'a': 0, 'b': 1, 'c': 2, 'd': 3 };
		var key = e.key.toLowerCase();

		if ( key in map ) {
			var buttons = optionsEl.querySelectorAll( '.tm-option' );
			if ( buttons[ map[ key ] ] ) {
				buttons[ map[ key ] ].click();
			}
		}
	} );
} )();
