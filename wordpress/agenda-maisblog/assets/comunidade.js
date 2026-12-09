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

	// Patrocínio: o bloco explicativo só aparece com a caixa marcada (sem JavaScript fica visível).
	var caixaPatro = document.getElementById( 'agenda-patrocinio' );
	var blocoPatro = document.querySelector( '[data-agenda-patrocinio]' );
	if ( caixaPatro && blocoPatro ) {
		var alternarPatro = function () {
			blocoPatro.hidden = ! caixaPatro.checked;
		};
		caixaPatro.addEventListener( 'change', alternarPatro );
		alternarPatro();
	}

	// Entrada: preço, link e aviso da taxa só aparecem em "Pago" (os valores digitados não são apagados).
	var pago = document.querySelector( '[data-agenda-pago]' );
	var gratis = document.getElementById( 'agenda-gratuito-sim' );
	var cobrado = document.getElementById( 'agenda-gratuito-nao' );
	if ( pago && gratis && cobrado ) {
		var alternarPago = function () {
			pago.hidden = gratis.checked;
		};
		gratis.addEventListener( 'change', alternarPago );
		cobrado.addEventListener( 'change', alternarPago );
		alternarPago();
	}
} )();
