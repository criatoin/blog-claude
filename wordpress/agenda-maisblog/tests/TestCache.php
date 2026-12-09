<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Integracoes\Cache;

/** Integração com o WP Rocket (Plano 3, Task 8): exclusões e limpeza pontual, e nada sem o plugin. */
final class TestCache extends AgendaTestCase {

	public function test_paginas_da_comunidade_fora_do_cache(): void {
		$uris = apply_filters( 'rocket_cache_reject_uri', [ '/carrinho/' ] );
		$this->assertContains( '/carrinho/', $uris, 'não apaga o que já havia' );
		$this->assertContains( '/agenda/(entrar|enviar|meus-eventos)/(.*)', $uris );
		$this->assertContains( '/agenda/evento/(.*)/ics/?', $uris );
		$this->assertSame( $uris, apply_filters( 'rocket_cache_reject_uri', $uris ), 'sem duplicar' );
		foreach ( [ 'entrar', 'enviar', 'meus-eventos' ] as $pagina ) {
			$this->assertSame( 1, preg_match( '#^' . str_replace( '#', '\#', $uris[1] ) . '#', '/agenda/' . $pagina . '/' ), $pagina );
		}
		$this->assertSame( 1, preg_match( '#' . $uris[2] . '#', '/agenda/evento/show-x/ics/' ) );
	}

	/** Vem ANTES do teste que define as funções falsas (o PHP não as desdefine): sem WP Rocket, limpar não quebra. */
	public function test_sem_wp_rocket_nada_acontece(): void {
		if ( function_exists( 'rocket_clean_post' ) ) {
			$this->markTestSkipped( 'As funções falsas do WP Rocket já foram definidas por outro teste deste processo.' );
		}
		$evento = Fabrica::evento();
		Cache::limpar( $evento ); // sem rocket_* definidas: não pode dar erro fatal
		$this->assertFalse( function_exists( 'rocket_clean_post' ) );
	}

	public function test_conteudo_mudou_limpa_evento_e_lista(): void {
		$GLOBALS['agenda_rocket'] = [ 'posts' => [], 'arquivos' => [] ];
		if ( ! function_exists( 'rocket_clean_post' ) ) {
			eval( 'function rocket_clean_post( $id ) { $GLOBALS["agenda_rocket"]["posts"][] = (int) $id; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
			eval( 'function rocket_clean_files( $urls ) { $GLOBALS["agenda_rocket"]["arquivos"] = array_merge( $GLOBALS["agenda_rocket"]["arquivos"], (array) $urls ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		$local  = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Cache' ] );
		$evento = Fabrica::evento( [ 'titulo' => 'Show Cache' ] );
		update_post_meta( $evento, '_agenda_local_id', $local );

		do_action( 'agenda_maisblog_conteudo_mudou', $evento );

		$this->assertEqualsCanonicalizing( [ $evento, $local ], $GLOBALS['agenda_rocket']['posts'] );
		$urls = $GLOBALS['agenda_rocket']['arquivos'];
		$this->assertContains( home_url( '/agenda/' ), $urls );
		foreach ( [ 'americana', 'santa-barbara-doeste', 'nova-odessa' ] as $cidade ) {
			$this->assertContains( home_url( '/agenda/' . $cidade . '/' ), $urls, $cidade );
		}
		$GLOBALS['agenda_rocket'] = [ 'posts' => [], 'arquivos' => [] ]; // as funções falsas continuam definidas neste processo: o global precisa continuar existindo
	}
}
