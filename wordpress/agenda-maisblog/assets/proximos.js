/* Carrossel de próximos eventos da home ([agenda_proximos formato="carrossel"]). Sem autoplay e sem dependências. */
( function () {
	'use strict';

	function iniciar( raiz ) {
		var trilho = raiz.querySelector( '.agenda__trilho' );
		var ant = raiz.querySelector( '.agenda__seta--ant' );
		var prox = raiz.querySelector( '.agenda__seta--prox' );
		if ( ! trilho || ! ant || ! prox ) {
			return;
		}

		function atualizar() {
			var max = trilho.scrollWidth - trilho.clientWidth;
			var temOverflow = max > 2;
			ant.hidden = ! temOverflow || trilho.scrollLeft <= 2;
			prox.hidden = ! temOverflow || trilho.scrollLeft >= max - 2;
		}

		function passo( sentido ) {
			var slide = trilho.querySelector( '.agenda__slide' );
			var largura = slide ? slide.getBoundingClientRect().width : trilho.clientWidth;
			var gap = parseFloat( window.getComputedStyle( trilho ).columnGap ) || 0;
			trilho.scrollBy( { left: sentido * ( largura + gap ), behavior: 'auto' } );
		}

		ant.addEventListener( 'click', function () { passo( -1 ); } );
		prox.addEventListener( 'click', function () { passo( 1 ); } );
		trilho.addEventListener( 'scroll', atualizar, { passive: true } );
		window.addEventListener( 'resize', atualizar );
		atualizar();
	}

	document.querySelectorAll( '[data-agenda-carrossel]' ).forEach( iniciar );
}() );
