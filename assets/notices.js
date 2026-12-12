/**
 * Avisos do painel: fechar no X e recolher os que chegarem depois da carga.
 *
 * O PHP já move os avisos do wp-admin para o bloco próprio antes de imprimir a
 * tela, mas plugins que injetam por JavaScript (cache, updater, banners de
 * licença) aparecem depois. Este script pega esses também.
 *
 * Escrever sem depender de nome de evento é de propósito: o combinador do
 * LiteSpeed reescreve DOMContentLoaded no bundle e a inicialização se perde.
 *
 * @package savitri-access
 */
( function () {
	'use strict';

	var ALVO_ID = 'sv-extra-notices';
	var TIPOS = [ 'error', 'warning', 'warn', 'info', 'success' ];
	var FECHAR_LABEL = 'Fechar aviso';

	function tipoDe( el ) {
		for ( var i = 0; i < TIPOS.length; i++ ) {
			if ( el.classList.contains( 'notice-' + TIPOS[ i ] ) ) {
				var t = TIPOS[ i ];
				if ( 'warning' === t ) { t = 'warn'; }
				if ( 'success' === t ) { t = 'ok'; }
				return t;
			}
		}
		if ( el.classList.contains( 'updated' ) ) { return 'ok'; }
		if ( el.classList.contains( 'error' ) ) { return 'error'; }
		return 'info';
	}

	function botaoFechar() {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'sv-alert__close';
		b.setAttribute( 'aria-label', FECHAR_LABEL );
		b.title = FECHAR_LABEL;
		b.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
		b.addEventListener( 'click', function () {
			var alerta = b.closest( '.sv-alert' );
			if ( alerta ) { alerta.remove(); }
		} );
		return b;
	}

	function prenderFechar( raiz ) {
		var botoes = raiz.querySelectorAll( '.sv-alert__close' );
		Array.prototype.forEach.call( botoes, function ( b ) {
			if ( b.dataset.svPronto ) { return; }
			b.dataset.svPronto = '1';
			b.addEventListener( 'click', function () {
				var alerta = b.closest( '.sv-alert' );
				if ( alerta ) { alerta.remove(); }
			} );
		} );
	}

	function mover() {
		var alvo = document.getElementById( ALVO_ID );
		var app = document.querySelector( '.sv-app' );
		if ( ! alvo || ! app ) { return; }

		var avisos = app.querySelectorAll( '.notice, .update-nag, .error, .updated' );

		Array.prototype.forEach.call( avisos, function ( el ) {
			if ( el.closest( '.sv-alert' ) || el.closest( '#' + ALVO_ID ) ) { return; }
			if ( el.dataset.svMovido ) { return; }
			el.dataset.svMovido = '1';

			var caixa = document.createElement( 'div' );
			caixa.className = 'sv-alert sv-alert--' + tipoDe( el );

			var corpo = document.createElement( 'div' );
			corpo.className = 'sv-alert__body';

			// Copia o conteúdo, descartando o botão de dispensar do wp-admin e ícones soltos.
			var copia = el.cloneNode( true );
			Array.prototype.forEach.call( copia.querySelectorAll( '.notice-dismiss, .dashicons' ), function ( lixo ) {
				if ( lixo.parentNode ) { lixo.parentNode.removeChild( lixo ); }
			} );

			while ( copia.firstChild ) {
				corpo.appendChild( copia.firstChild );
			}

			caixa.appendChild( corpo );
			caixa.appendChild( botaoFechar() );

			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
			alvo.appendChild( caixa );
			alvo.hidden = false;
		} );

		prenderFechar( document );
	}

	function iniciar() {
		mover();

		var tentativas = 0;
		var timer = window.setInterval( function () {
			tentativas++;
			mover();
			if ( tentativas >= 20 ) { window.clearInterval( timer ); }
		}, 250 );

		if ( window.MutationObserver ) {
			var obs = new MutationObserver( function () { mover(); } );
			obs.observe( document.body, { childList: true, subtree: true } );
			window.setTimeout( function () { obs.disconnect(); }, 8000 );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', iniciar );
		// Rede de segurança caso o nome do evento seja reescrito pelo combinador.
		window.setTimeout( iniciar, 1200 );
	} else {
		iniciar();
	}
}() );
