/* +blog Home: carrossel de destaques. Rolagem com snap (funciona sem JS); o JS acrescenta setas, pontos, pausa e autoplay de 7 s. */
( function () {
	'use strict';
	var car = document.querySelector( '[data-mbh-car]' );
	if ( ! car ) {
		return;
	}
	var tr = car.querySelector( '.mbh-car__trilho' );
	var slides = [].slice.call( tr.children );
	var n = slides.length;
	var ctl = car.querySelector( '.mbh-car__ctl' );
	if ( n < 2 || ! ctl ) {
		return;
	}
	var pontos = [].slice.call( car.querySelectorAll( '.mbh-car__ponto' ) );
	var pausa = car.querySelector( '.mbh-car__pausa' );
	var setas = [].slice.call( car.querySelectorAll( '.mbh-car__seta' ) );
	var reduz = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var i = 0, t = 0, userPausa = false, suspenso = false, visivel = true, rolando = 0;

	car.classList.add( 'mbh-car--js' );
	ctl.hidden = false;
	setas.forEach( function ( b ) { b.hidden = false; } );
	if ( reduz ) {
		pausa.hidden = true;
	}

	function marcar( k ) {
		i = k;
		pontos.forEach( function ( p, j ) {
			if ( j === k ) {
				p.setAttribute( 'aria-current', 'true' );
			} else {
				p.removeAttribute( 'aria-current' );
			}
		} );
	}

	function ir( k ) {
		k = ( k + n ) % n;
		marcar( k );
		tr.scrollTo( { left: slides[ k ].offsetLeft, behavior: reduz ? 'auto' : 'smooth' } );
	}

	function tocando() {
		return ! reduz && ! userPausa && ! suspenso && visivel && ! document.hidden;
	}

	function agendar() {
		clearTimeout( t );
		if ( tocando() ) {
			t = setTimeout( function () { ir( i + 1 ); agendar(); }, 7000 );
		}
	}

	tr.addEventListener( 'scroll', function () {
		clearTimeout( rolando );
		rolando = setTimeout( function () {
			var k = Math.round( tr.scrollLeft / tr.clientWidth );
			if ( k !== i && k >= 0 && k < n ) {
				marcar( k );
			}
			agendar();
		}, 120 );
	}, { passive: true } );

	setas[ 0 ].addEventListener( 'click', function () { ir( i - 1 ); agendar(); } );
	setas[ 1 ].addEventListener( 'click', function () { ir( i + 1 ); agendar(); } );
	pontos.forEach( function ( p, j ) {
		p.addEventListener( 'click', function () { ir( j ); agendar(); } );
	} );
	pausa.addEventListener( 'click', function () {
		userPausa = ! userPausa;
		pausa.setAttribute( 'aria-label', userPausa ? 'Retomar a rotação dos destaques' : 'Pausar a rotação dos destaques' );
		pausa.firstChild.textContent = userPausa ? '▶' : '❚❚';
		car.setAttribute( 'aria-live', userPausa ? 'polite' : 'off' );
		agendar();
	} );

	function suspender( v ) {
		suspenso = v;
		agendar();
	}
	car.addEventListener( 'mouseenter', function () { suspender( true ); } );
	car.addEventListener( 'mouseleave', function () { suspender( false ); } );
	car.addEventListener( 'focusin', function () { suspender( true ); } );
	car.addEventListener( 'focusout', function () { suspender( false ); } );
	car.addEventListener( 'touchstart', function () { suspender( true ); }, { passive: true } );
	car.addEventListener( 'touchend', function () { setTimeout( function () { suspender( false ); }, 4000 ); }, { passive: true } );
	car.addEventListener( 'keydown', function ( e ) {
		if ( 'ArrowLeft' === e.key ) {
			ir( i - 1 );
			e.preventDefault();
		} else if ( 'ArrowRight' === e.key ) {
			ir( i + 1 );
			e.preventDefault();
		}
	} );
	document.addEventListener( 'visibilitychange', agendar );
	if ( 'IntersectionObserver' in window ) {
		new IntersectionObserver( function ( es ) {
			visivel = es[ 0 ].isIntersecting;
			agendar();
		} ).observe( car );
	}
	window.addEventListener( 'resize', function () { tr.scrollLeft = slides[ i ].offsetLeft; } );
	agendar();
}() );
