/* Agenda +blog: editor de eventos no painel. */
( function () {
	'use strict';

	// Mostra só a parte da regra que vale para o tipo escolhido.
	var seletor = document.querySelector( '[data-agenda-tipo]' );
	if ( seletor ) {
		var alternar = function () {
			document.querySelectorAll( '.agenda-regra [data-tipos]' ).forEach( function ( el ) {
				var tipos = el.getAttribute( 'data-tipos' ).split( ' ' );
				el.hidden = tipos.indexOf( seletor.value ) === -1;
			} );
		};
		seletor.addEventListener( 'change', alternar );
		alternar();
	}

	// Cancelamentos: confirma e envia por POST para admin-post.php.
	document.addEventListener( 'click', function ( ev ) {
		var botao = ev.target.closest ? ev.target.closest( '.agenda-cancelar' ) : null;
		if ( ! botao ) {
			return;
		}
		ev.preventDefault();
		var acao = botao.getAttribute( 'data-acao' );
		var texto = acao === 'agenda_cancelar_serie'
			? 'Tem certeza que quer cancelar o evento "' + botao.getAttribute( 'data-titulo' ) + '"?'
			: 'Tem certeza que quer cancelar a data de ' + botao.getAttribute( 'data-data' ) + '?';
		if ( ! window.confirm( texto ) ) {
			return;
		}
		var campos = {
			action: acao,
			evento_id: botao.getAttribute( 'data-evento' ),
			_wpnonce: botao.getAttribute( 'data-nonce' )
		};
		if ( acao === 'agenda_cancelar_data' ) {
			campos.ocorrencia_id = botao.getAttribute( 'data-ocorrencia' );
		}
		var form = document.createElement( 'form' );
		form.method = 'post';
		form.action = botao.getAttribute( 'data-url' );
		Object.keys( campos ).forEach( function ( nome ) {
			var input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = nome;
			input.value = campos[ nome ];
			form.appendChild( input );
		} );
		document.body.appendChild( form );
		form.submit();
	} );
}() );
