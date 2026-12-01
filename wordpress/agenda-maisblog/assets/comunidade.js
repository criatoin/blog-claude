/* Agenda +blog: formulário público de envio. Melhoria opcional: sem este arquivo o formulário funciona
 * (todos os campos ficam visíveis); aqui só se esconde o que não se aplica. */
( function () {
	'use strict';

	// Regra: mostra só o bloco do tipo escolhido.
	var tipo = document.querySelector( '[data-agenda-tipo]' );
	if ( tipo ) {
		var alternarRegra = function () {
			document.querySelectorAll( '.agenda-regra [data-tipos]' ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-tipos' ).split( ' ' ).indexOf( tipo.value ) === -1;
			} );
		};
		tipo.addEventListener( 'change', alternarRegra );
		alternarRegra();
	}

	// Local: os campos do local novo só aparecem em "Outro local".
	var local = document.querySelector( '[data-agenda-local]' );
	var novo = document.querySelector( '[data-agenda-novo-local]' );
	if ( local && novo ) {
		var alternarLocal = function () {
			novo.hidden = local.value !== 'novo';
		};
		local.addEventListener( 'change', alternarLocal );
		alternarLocal();
	}
} )();
