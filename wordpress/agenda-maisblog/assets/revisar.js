/* Tela "Revisar evento": só a confirmação leve antes de aprovar. Sem JavaScript, o link segue normalmente. */
( function () {
	document.addEventListener( 'click', function ( e ) {
		var alvo = e.target.closest ? e.target.closest( '[data-agenda-confirmar]' ) : null;
		if ( alvo && ! window.confirm( alvo.getAttribute( 'data-agenda-confirmar' ) ) ) {
			e.preventDefault();
		}
	} );
}() );
