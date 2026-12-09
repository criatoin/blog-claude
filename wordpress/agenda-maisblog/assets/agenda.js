/* Agenda +blog: melhorias opcionais da página do evento. Sem este arquivo tudo continua funcionando. */
( function () {
	'use strict';
	var botoes = document.querySelectorAll( '[data-agenda-copiar]' );
	if ( ! botoes.length || ! navigator.clipboard || ! navigator.clipboard.writeText ) {
		return; // sem suporte: o botão continua escondido e o link do WhatsApp segue valendo.
	}
	Array.prototype.forEach.call( botoes, function ( botao ) {
		var rotulo = botao.textContent;
		botao.hidden = false;
		botao.addEventListener( 'click', function () {
			navigator.clipboard.writeText( botao.getAttribute( 'data-agenda-copiar' ) ).then( function () {
				botao.textContent = botao.getAttribute( 'data-agenda-copiado' ) || rotulo;
				setTimeout( function () { botao.textContent = rotulo; }, 2000 );
			} ).catch( function () {} );
		} );
	} );
}() );
