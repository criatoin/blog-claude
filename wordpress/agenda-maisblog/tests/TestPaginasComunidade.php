<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Comunidade\Paginas;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;

class TestPaginasComunidade extends AgendaTestCase {

	/** Destino do último redirecionamento interceptado. */
	private ?string $destino = null;

	private string $uri_original = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->destino      = null;
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar(); // set_permalink_structure() zera as permastructs dos tipos já registrados
		Publico::registrar_rotas();
		flush_rewrite_rules();
		add_filter(
			'wp_redirect',
			function ( $destino ) {
				$this->destino = (string) $destino;
				throw new SaiuException( 'redirect' );
			}
		);
	}

	public function tear_down(): void {
		unset( $_SERVER['REQUEST_METHOD'] );
		$_SERVER['REQUEST_URI'] = $this->uri_original;
		parent::tear_down();
	}

	/** Roda o template_redirect inteiro (ponto de entrada real) e devolve o destino do redirecionamento, ou null. */
	private function despachar(): ?string {
		$this->destino = null;
		try {
			do_action( 'template_redirect' );
		} catch ( SaiuException $e ) {
			return $this->destino;
		}
		return null;
	}

	public function test_rotas_das_tres_paginas(): void {
		foreach ( [ 'entrar', 'enviar', 'meus-eventos' ] as $p ) {
			$this->go_to( '/agenda/' . $p . '/' );
			$this->assertSame( $p, get_query_var( 'agenda_pagina' ), $p );
			$this->assertFalse( is_404(), $p );
			$this->assertFalse( is_home(), $p );
			$this->assertTrue( Publico::e_pagina_agenda(), $p );
			$this->assertSame( AGENDA_MAISBLOG_DIR . 'templates/comunidade.php', Publico::template( 'original.php' ), $p );
			$this->assertStringContainsString( 'Agenda', (string) Publico::titulo( 'x' ), $p );
		}
		$this->go_to( '/agenda/' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertTrue( Publico::e_pagina_agenda() );
		$this->go_to( '/agenda/outra-coisa/' );
		$this->assertSame( '', get_query_var( 'agenda_pagina' ) );
		$this->assertFalse( Publico::e_pagina_agenda() );
		$this->assertArrayHasKey( Publico::REGRA_COMUNIDADE, (array) get_option( 'rewrite_rules' ) );
	}

	public function test_query_string_nao_sequestra(): void {
		foreach ( [ '/?agenda_pagina=enviar', '/?agenda_pagina=entrar&p=1', '/?agenda_pagina=meus-eventos' ] as $url ) {
			$this->go_to( $url );
			$this->assertSame( '', get_query_var( 'agenda_pagina' ), $url );
			$this->assertFalse( Publico::e_pagina_agenda(), $url );
		}
		// Em uma rota nossa, a página é a do caminho, nunca a da query string.
		$this->go_to( '/agenda/enviar/?agenda_pagina=entrar' );
		$this->assertSame( 'enviar', get_query_var( 'agenda_pagina' ) );
		$this->go_to( '/agenda/?agenda_pagina=meus-eventos' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
	}

	public function test_paginas_sem_cache_e_noindex(): void {
		$this->go_to( '/agenda/entrar/' );
		$antes = did_action( 'agenda_maisblog_sem_cache' );
		$this->despachar();
		$this->assertSame( $antes + 1, did_action( 'agenda_maisblog_sem_cache' ) );

		$robots = apply_filters( 'wp_robots', [ 'max-image-preview' => 'large' ] );
		$this->assertTrue( $robots['noindex'] );
		$this->assertTrue( $robots['nofollow'] );
		$this->assertArrayNotHasKey( 'max-image-preview', $robots );

		// A lista pública continua indexável e com cache.
		$this->go_to( '/agenda/' );
		$antes = did_action( 'agenda_maisblog_sem_cache' );
		$this->despachar();
		$this->assertSame( $antes, did_action( 'agenda_maisblog_sem_cache' ) );
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ) );
	}

	public function test_nao_cachear_so_nas_tres_paginas(): void {
		$chamadas = 0;
		add_filter(
			'agenda_maisblog_definir_donotcache',
			static function () use ( &$chamadas ) {
				++$chamadas;
				return false; // não define a constante (ela vazaria para o resto do processo de teste)
			}
		);
		foreach ( [ 'entrar', 'enviar', 'meus-eventos' ] as $i => $p ) {
			$this->go_to( '/agenda/' . $p . '/' );
			$this->despachar();
			$this->assertSame( $i + 1, $chamadas, $p );
		}
		$this->go_to( '/agenda/' );
		$this->despachar();
		$this->go_to( '/agenda/americana/' );
		$this->despachar();
		$this->assertSame( 3, $chamadas );
	}

	public function test_enviar_sem_login_vai_para_entrar_com_volta(): void {
		$_SERVER['REQUEST_URI'] = '/agenda/enviar/?editar=7';
		$this->go_to( '/agenda/enviar/?editar=7' );
		$destino = $this->despachar();
		$this->assertSame( Links::entrar( '/agenda/enviar/?editar=7' ), $destino );
		$this->assertStringContainsString( 'volta=', (string) $destino );

		$_SERVER['REQUEST_URI'] = '/agenda/meus-eventos/';
		$this->go_to( '/agenda/meus-eventos/' );
		$this->assertSame( Links::entrar( '/agenda/meus-eventos/' ), $this->despachar() );
	}

	public function test_perfil_incompleto_nao_entra_em_enviar(): void {
		wp_set_current_user( Fabrica::organizador( [], false ) );
		$_SERVER['REQUEST_URI'] = '/agenda/enviar/';
		$this->go_to( '/agenda/enviar/' );
		$this->assertSame( Links::entrar( '/agenda/enviar/' ), $this->despachar() );
	}

	public function test_entrar_logado_completo_vai_para_volta(): void {
		wp_set_current_user( Fabrica::organizador() );
		$this->go_to( '/agenda/entrar/' );
		$_GET = [ 'volta' => '/agenda/enviar/?editar=3' ];
		$this->assertSame( home_url( '/agenda/enviar/?editar=3' ), $this->despachar() );

		$_GET = [ 'volta' => 'https://evil.example/agenda/enviar/' ];
		$this->assertSame( Links::meus_eventos(), $this->despachar() );

		$_GET = [ 'volta' => [ 'x' ] ];
		$this->assertSame( Links::meus_eventos(), $this->despachar() );
	}

	public function test_entrar_logado_incompleto_nao_redireciona(): void {
		wp_set_current_user( Fabrica::organizador( [], false ) );
		$this->go_to( '/agenda/entrar/' );
		$this->assertNull( $this->despachar() );
	}

	public function test_post_so_dispara_acao_quando_permitido(): void {
		$disparos = [ 'entrar' => 0, 'enviar' => 0 ];
		foreach ( array_keys( $disparos ) as $p ) {
			add_action(
				'agenda_maisblog_post_' . $p,
				static function () use ( &$disparos, $p ) {
					++$disparos[ $p ];
				}
			);
		}
		// GET não dispara.
		$this->go_to( '/agenda/entrar/' );
		$this->assertNull( $this->despachar() );
		$this->assertSame( 0, $disparos['entrar'] );
		// POST em entrar sem login dispara (é o formulário de e-mail/código).
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertNull( $this->despachar() );
		$this->assertSame( 1, $disparos['entrar'] );
		// POST em enviar sem login vai para entrar e NÃO dispara.
		$_SERVER['REQUEST_URI'] = '/agenda/enviar/';
		$this->go_to( '/agenda/enviar/' );
		$this->assertNotNull( $this->despachar() );
		$this->assertSame( 0, $disparos['enviar'] );
		// Logado e completo: dispara.
		wp_set_current_user( Fabrica::organizador() );
		$this->assertNull( $this->despachar() );
		$this->assertSame( 1, $disparos['enviar'] );
	}

	public function test_render_tem_ponto_de_extensao(): void {
		remove_all_filters( 'agenda_maisblog_render_enviar' ); // o miolo real (EnvioTela) é testado em TestEnvioTela
		$this->assertSame( '', Paginas::render( 'enviar' ) );
		add_filter(
			'agenda_maisblog_render_enviar',
			static function () {
				return '<p>miolo</p>';
			}
		);
		$this->assertSame( '<p>miolo</p>', Paginas::render( 'enviar' ) );
		$this->assertSame( '', Paginas::render( 'qualquer' ) );
	}

	public function test_volta_segura_recusa_externo(): void {
		$padrao = Links::meus_eventos();
		foreach ( [
			'',
			'https://evil.example/agenda/enviar/',
			str_replace( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'evil.example', home_url( '/agenda/enviar/' ) ), // mesmo esquema e porta, outro host
			'//evil.example/agenda/enviar/',
			'/\\evil.example/agenda/enviar/',
			'javascript:alert(1)',
			'/wp-admin/',
			'/agenda/',
			'/agenda/enviar/../../wp-admin/',
			'/agenda/enviar/%2e%2e/wp-admin/',
			'/agenda/enviarx/',
			"/agenda/enviar/\r\nLocation: https://evil.example",
			'https://evil.example/?x=' . home_url( '/agenda/enviar/' ),
		] as $ruim ) {
			$this->assertSame( $padrao, Links::volta_segura( $ruim ), $ruim );
		}
		$this->assertSame( home_url( '/agenda/enviar/?editar=4' ), Links::volta_segura( '/agenda/enviar/?editar=4' ) );
		$this->assertSame( home_url( '/agenda/meus-eventos/' ), Links::volta_segura( '/agenda/meus-eventos' ) );
		$this->assertSame( home_url( '/agenda/enviar/' ), Links::volta_segura( home_url( '/agenda/enviar/' ) ) );
		$this->assertSame( home_url( '/agenda/enviar/' ), Links::volta_segura( '/agenda/enviar/#fragmento' ) );
	}

	public function test_links(): void {
		$this->assertSame( home_url( '/agenda/entrar/' ), Links::entrar() );
		$this->assertSame( home_url( '/agenda/entrar/' ), Links::entrar( 'https://evil.example/' ) );
		$this->assertSame( home_url( '/agenda/entrar/?volta=%2Fagenda%2Fenviar%2F%3Feditar%3D5' ), Links::entrar( '/agenda/enviar/?editar=5' ) );
		$this->assertSame( home_url( '/agenda/enviar/' ), Links::enviar() );
		$this->assertSame( home_url( '/agenda/enviar/?editar=9' ), Links::enviar( 9 ) );
		$this->assertSame( home_url( '/agenda/meus-eventos/' ), Links::meus_eventos() );
		$this->assertSame( home_url( '/agenda/meus-eventos/?ver=3' ), Links::meus_eventos( [ 'ver' => 3 ] ) );
		$this->assertSame( admin_url( 'edit.php?post_type=agenda_evento&post_status=pending' ), Links::pendentes() );
		$this->assertSame( admin_url( 'post.php?post=12&action=edit' ), Links::editar_no_painel( 12 ) );
	}

	public function test_hooks_registrados(): void {
		$this->assertSame( 5, has_action( 'template_redirect', [ Paginas::class, 'despachar' ] ) );
		$this->assertNotFalse( has_filter( 'wp_robots', [ Paginas::class, 'noindex' ] ) );
	}
}
