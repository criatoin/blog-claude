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

/* Carrossel de destaques: setas, bolinhas, avanço automático e pausa. Sem este arquivo fica só a rolagem lateral. */
( function () {
	'use strict';
	var INTERVALO = 6000;
	var movimento = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : { matches: false };

	function criar( tag, classe, texto ) {
		var el = document.createElement( tag );
		if ( classe ) { el.className = classe; }
		if ( texto ) { el.textContent = texto; }
		return el;
	}

	function iniciar( raiz ) {
		var trilho = raiz.querySelector( '[data-agenda-trilho]' );
		var slides = trilho ? trilho.querySelectorAll( '.agenda__destaque' ) : [];
		if ( ! trilho || slides.length < 2 ) {
			return; // 1 slide: sem controles.
		}
		raiz.classList.add( 'agenda__carrossel--js' );

		var atual = 0;
		var pausadoPeloUsuario = movimento.matches; // movimento reduzido: começa pausado.
		var sobre = false, foco = false, toque = false;
		var timer = null;

		var controles = criar( 'div', 'agenda__carrossel-controles' );
		controles.setAttribute( 'data-agenda-carrossel-controles', '' );
		var ant = criar( 'button', 'agenda__carrossel-seta agenda__carrossel-seta--ant', '\u2039' );
		var prox = criar( 'button', 'agenda__carrossel-seta agenda__carrossel-seta--prox', '\u203A' );
		ant.type = prox.type = 'button';
		ant.setAttribute( 'aria-label', 'Anterior' );
		prox.setAttribute( 'aria-label', 'Próximo' );
		var pausa = criar( 'button', 'agenda__carrossel-pausa' );
		pausa.type = 'button';
		var bolinhas = criar( 'div', 'agenda__carrossel-bolinhas' );
		var botoes = [];
		Array.prototype.forEach.call( slides, function ( _, i ) {
			var b = criar( 'button', 'agenda__carrossel-bolinha' );
			b.type = 'button';
			b.setAttribute( 'aria-label', 'Ir para o destaque ' + ( i + 1 ) );
			b.addEventListener( 'click', function () { ir( i ); reiniciar(); } );
			bolinhas.appendChild( b );
			botoes.push( b );
		} );
		controles.appendChild( ant );
		controles.appendChild( prox );
		controles.appendChild( pausa );
		controles.appendChild( bolinhas );
		raiz.appendChild( controles );

		function comportamento() { return movimento.matches ? 'auto' : 'smooth'; }

		function marcar( i ) {
			atual = i;
			botoes.forEach( function ( b, k ) {
				if ( k === i ) { b.setAttribute( 'aria-current', 'true' ); } else { b.removeAttribute( 'aria-current' ); }
			} );
		}

		function ir( i ) {
			var n = slides.length;
			i = ( ( i % n ) + n ) % n;
			trilho.scrollTo( { left: slides[ i ].offsetLeft - trilho.offsetLeft, behavior: comportamento() } );
			marcar( i );
		}

		function rotulo() {
			var parado = pausadoPeloUsuario;
			pausa.textContent = parado ? '\u25B6' : '\u275A\u275A';
			pausa.setAttribute( 'aria-label', parado ? 'Continuar o avanço automático' : 'Pausar o avanço automático' );
			trilho.setAttribute( 'aria-live', parado ? 'polite' : 'off' );
		}

		function tocando() { return ! pausadoPeloUsuario && ! sobre && ! foco && ! toque && ! document.hidden; }

		function reiniciar() {
			if ( timer ) { clearInterval( timer ); timer = null; }
			if ( slides.length > 1 && ! pausadoPeloUsuario ) {
				timer = setInterval( function () { if ( tocando() ) { ir( atual + 1 ); } }, INTERVALO );
			}
		}

		var quadro = null;
		trilho.addEventListener( 'scroll', function () {
			if ( quadro ) { return; }
			quadro = window.requestAnimationFrame( function () {
				quadro = null;
				var largura = trilho.clientWidth || 1;
				var i = Math.round( trilho.scrollLeft / largura );
				i = Math.max( 0, Math.min( slides.length - 1, i ) );
				if ( i !== atual ) { marcar( i ); }
			} );
		}, { passive: true } );

		ant.addEventListener( 'click', function () { ir( atual - 1 ); reiniciar(); } );
		prox.addEventListener( 'click', function () { ir( atual + 1 ); reiniciar(); } );
		pausa.addEventListener( 'click', function () { pausadoPeloUsuario = ! pausadoPeloUsuario; rotulo(); reiniciar(); } );
		raiz.addEventListener( 'mouseenter', function () { sobre = true; } );
		raiz.addEventListener( 'mouseleave', function () { sobre = false; } );
		raiz.addEventListener( 'focusin', function () { foco = true; } );
		raiz.addEventListener( 'focusout', function ( e ) { if ( ! raiz.contains( e.relatedTarget ) ) { foco = false; } } );
		raiz.addEventListener( 'touchstart', function () { toque = true; }, { passive: true } );
		raiz.addEventListener( 'touchend', function () { toque = false; }, { passive: true } );
		raiz.addEventListener( 'touchcancel', function () { toque = false; }, { passive: true } );
		if ( movimento.addEventListener ) {
			movimento.addEventListener( 'change', function () { pausadoPeloUsuario = movimento.matches; rotulo(); reiniciar(); } );
		}

		marcar( 0 );
		rotulo();
		reiniciar();
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-agenda-carrossel]' ), iniciar );
}() );

/* Filtros e cidades: no computador a caixa "Filtrar" já abre; no celular a cidade atual fica visível na faixa rolável. Sem JS tudo funciona. */
( function () {
	'use strict';
	var caixa = document.querySelector( 'details.agenda__filtros-caixa' );
	if ( caixa && window.matchMedia && window.matchMedia( '(min-width: 760px)' ).matches ) {
		caixa.open = true; // só no carregamento: depois quem manda é o clique.
	}
	var atual = document.querySelector( '.agenda__cidades a[aria-current="page"]' );
	if ( atual && atual.scrollIntoView ) {
		try {
			atual.scrollIntoView( { inline: 'center', block: 'nearest', behavior: 'instant' } );
		} catch ( e ) {
			atual.scrollIntoView( { inline: 'center', block: 'nearest' } );
		}
	}
}() );

/* Filtros da lista: no celular o painel vira uma folha que sobe de baixo. Sem este arquivo o formulário fica sempre visível. */
( function () {
	'use strict';
	var botao = document.querySelector( '.agenda__filtros-botao' );
	var caixa = document.getElementById( 'agenda-filtros' );
	if ( ! botao || ! caixa ) {
		return;
	}
	var principal = caixa.closest( 'main' ) || caixa.parentNode;
	principal.classList.add( 'agenda--js' ); // reforço: o script inline do começo da lista já faz isto antes de pintar.

	var celular = window.matchMedia ? window.matchMedia( '(max-width: 759px)' ) : { matches: false };
	var veu = document.createElement( 'div' );
	veu.className = 'agenda__veu';
	caixa.parentNode.insertBefore( veu, caixa );
	var fechar = caixa.querySelector( '.agenda__filtros-fechar' );
	var aberto = false;

	function focaveis() {
		return Array.prototype.filter.call(
			caixa.querySelectorAll( 'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled])' ),
			function ( el ) { return el.offsetParent !== null || el === document.activeElement; }
		);
	}

	function abrir() {
		if ( aberto || ! celular.matches ) { return; }
		aberto = true;
		caixa.setAttribute( 'role', 'dialog' );
		caixa.setAttribute( 'aria-modal', 'true' );
		caixa.setAttribute( 'aria-labelledby', 'agenda-filtros-titulo' );
		caixa.classList.add( 'agenda__filtros-caixa--aberta' );
		veu.classList.add( 'agenda__veu--aberto' );
		document.body.classList.add( 'agenda-sem-rolagem' );
		botao.setAttribute( 'aria-expanded', 'true' );
		var primeiro = focaveis()[ 0 ];
		if ( fechar && fechar.offsetParent !== null ) { fechar.focus(); } else if ( primeiro ) { primeiro.focus(); }
	}

	function fecharPainel( devolverFoco ) {
		if ( ! aberto ) { return; }
		aberto = false;
		caixa.classList.remove( 'agenda__filtros-caixa--aberta' );
		caixa.removeAttribute( 'role' );
		caixa.removeAttribute( 'aria-modal' );
		caixa.removeAttribute( 'aria-labelledby' );
		veu.classList.remove( 'agenda__veu--aberto' );
		document.body.classList.remove( 'agenda-sem-rolagem' );
		botao.setAttribute( 'aria-expanded', 'false' );
		if ( devolverFoco ) { botao.focus(); }
	}

	botao.addEventListener( 'click', function () { if ( aberto ) { fecharPainel( true ); } else { abrir(); } } );
	if ( fechar ) { fechar.addEventListener( 'click', function () { fecharPainel( true ); } ); }
	veu.addEventListener( 'click', function () { fecharPainel( true ); } );
	document.addEventListener( 'keydown', function ( ev ) {
		if ( ! aberto ) { return; }
		if ( ev.key === 'Escape' ) { ev.preventDefault(); fecharPainel( true ); return; }
		if ( ev.key !== 'Tab' ) { return; }
		var itens = focaveis();
		if ( ! itens.length ) { return; }
		var primeiro = itens[ 0 ], ultimo = itens[ itens.length - 1 ];
		if ( ! caixa.contains( document.activeElement ) ) { ev.preventDefault(); primeiro.focus(); }
		else if ( ev.shiftKey && document.activeElement === primeiro ) { ev.preventDefault(); ultimo.focus(); }
		else if ( ! ev.shiftKey && document.activeElement === ultimo ) { ev.preventDefault(); primeiro.focus(); }
	} );
	// "Ver eventos" envia o formulário; a página recarrega com os filtros. Ao virar computador, fecha a folha.
	var mudou = function () { if ( ! celular.matches ) { fecharPainel( false ); } };
	if ( celular.addEventListener ) { celular.addEventListener( 'change', mudou ); } else if ( celular.addListener ) { celular.addListener( mudou ); }
}() );
