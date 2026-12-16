/* +blog Home: menu e busca do celular, select de cidade. Sem dependências. */
( function () {
	'use strict';

	var cab = document.getElementById( 'mbh-cab' );
	if ( cab ) {
		var btnMenu = cab.querySelector( '.mbh-btn--menu' );
		var btnBusca = cab.querySelector( '.mbh-btn--busca' );
		var menu = document.getElementById( 'mbh-menu' );
		var campo = document.getElementById( 'mbh-s' );

		var abrir = function ( qual, aberto ) {
			var btn = 'menu' === qual ? btnMenu : btnBusca;
			cab.classList.toggle( 'menu' === qual ? 'mbh-menu-aberto' : 'mbh-busca-aberta', aberto );
			btn.setAttribute( 'aria-expanded', aberto ? 'true' : 'false' );
			btn.setAttribute( 'aria-label', ( aberto ? 'Fechar ' : 'Abrir ' ) + ( 'menu' === qual ? 'o menu' : 'a busca' ) );
		};

		btnMenu.addEventListener( 'click', function () {
			var abre = 'true' !== btnMenu.getAttribute( 'aria-expanded' );
			abrir( 'busca', false );
			abrir( 'menu', abre );
			if ( abre ) {
				var primeiro = menu.querySelector( 'a' );
				if ( primeiro ) {
					primeiro.focus();
				}
			}
		} );

		btnBusca.addEventListener( 'click', function () {
			var abre = 'true' !== btnBusca.getAttribute( 'aria-expanded' );
			abrir( 'menu', false );
			abrir( 'busca', abre );
			if ( abre && campo ) {
				campo.focus();
			}
		} );

		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' !== e.key ) {
				return;
			}
			if ( 'true' === btnMenu.getAttribute( 'aria-expanded' ) ) {
				abrir( 'menu', false );
				btnMenu.focus();
			}
			if ( 'true' === btnBusca.getAttribute( 'aria-expanded' ) ) {
				abrir( 'busca', false );
				btnBusca.focus();
			}
		} );

		document.addEventListener( 'click', function ( e ) {
			if ( ! cab.contains( e.target ) ) {
				abrir( 'menu', false );
				abrir( 'busca', false );
			}
		} );

		// Voltou para a tela larga: fecha o que estava aberto.
		var larga = window.matchMedia ? window.matchMedia( '(min-width: 768px)' ) : null;
		if ( larga && larga.addEventListener ) {
			larga.addEventListener( 'change', function ( e ) {
				if ( e.matches ) {
					abrir( 'menu', false );
					abrir( 'busca', false );
				}
			} );
		}
	}

	var cidade = document.querySelector( '[data-mbh-cidade]' );
	if ( cidade ) {
		cidade.addEventListener( 'change', function () {
			if ( cidade.value ) {
				window.location.href = cidade.value;
			}
		} );
	}

	// Miniaturas dos cards de post do Elementor: guarda a URL atual da imagem para o fundo desfocado (CSS).
	var miniaturas = document.querySelectorAll( '.elementor-post__thumbnail img' );
	Array.prototype.forEach.call( miniaturas, function ( img ) {
		var marcar = function () {
			var url = img.currentSrc || img.src;
			if ( ! url || ! img.naturalWidth || ! img.naturalHeight ) {
				return;
			}
			var r = img.naturalWidth / img.naturalHeight;
			if ( r >= 1.68 && r <= 1.88 ) { // ~16:9: preenche (cover), sem fundo desfocado
				img.parentNode.classList.add( 'mbh-foto--cheia' );
				return;
			}
			img.parentNode.classList.remove( 'mbh-foto--cheia' );
			img.parentNode.style.setProperty( '--mbh-bg', 'url("' + url.replace( /"/g, '%22' ) + '")' );
		};
		if ( img.complete && img.naturalWidth ) {
			marcar();
		}
		img.addEventListener( 'load', marcar );
	} );
}() );
