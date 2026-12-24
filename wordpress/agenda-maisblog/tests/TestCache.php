<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Cron;
use MaisBlog\Agenda\Integracoes\Cache;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;

/**
 * Integração com o LiteSpeed Cache (o site saiu do WP Rocket em 12/2026). O LiteSpeed expõe a API por ações
 * (`litespeed_*`): sem o plugin ninguém as escuta e nada acontece. Aqui os testes escutam essas ações.
 */
final class TestCache extends AgendaTestCase {

	/** @var array<int, array{0:string,1:array}> */
	private array $chamadas = [];

	private string $uri_original = '';

	public function tear_down(): void {
		$_SERVER['REQUEST_URI'] = $this->uri_original; // go_to() muda a URL da requisição: não vaza para outros testes.
		parent::tear_down();
	}

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar(); // set_permalink_structure() zera as permastructs dos tipos já registrados
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->chamadas = [];
		foreach ( [ 'litespeed_control_set_nocache', 'litespeed_tag_add', 'litespeed_control_set_ttl', 'litespeed_purge', 'litespeed_purge_post' ] as $acao ) {
			add_action(
				$acao,
				function ( ...$args ) use ( $acao ) {
					$this->chamadas[] = [ $acao, $args ];
				},
				10,
				2
			);
		}
	}

	/** @return array<int, array> argumentos de cada chamada da ação */
	private function chamadas_de( string $acao ): array {
		$saida = [];
		foreach ( $this->chamadas as [ $nome, $args ] ) {
			if ( $nome === $acao ) {
				$saida[] = $args;
			}
		}
		return $saida;
	}

	public function test_paginas_da_comunidade_fora_do_cache(): void {
		add_filter( 'agenda_maisblog_definir_donotcache', '__return_false' );
		\MaisBlog\Agenda\Comunidade\Paginas::sem_cache();
		$this->assertCount( 1, $this->chamadas_de( 'litespeed_control_set_nocache' ) );
		$this->assertCount( 0, $this->chamadas_de( 'litespeed_tag_add' ), 'página pessoal não ganha a tag pública' );
	}

	public function test_ics_e_404_da_agenda_fora_do_cache(): void {
		$pendente = Fabrica::evento( [ 'titulo' => 'Pendente Cache', 'status' => 'pending' ] );
		$this->go_to( get_permalink( $pendente ) ); // o próprio WP já responde 404 ao visitante
		$this->assertTrue( is_404() );
		Cache::marcar();
		$this->assertCount( 1, $this->chamadas_de( 'litespeed_control_set_nocache' ), '404 de evento não publicado não pode ficar guardado depois da aprovação' );
		$this->assertCount( 0, $this->chamadas_de( 'litespeed_tag_add' ) );

		$this->chamadas = [];
		$this->go_to( home_url( '/agenda/evento/nao-existe/ics/' ) );
		Cache::marcar();
		$this->assertCount( 1, $this->chamadas_de( 'litespeed_control_set_nocache' ), '.ics inexistente' );

		$this->chamadas = [];
		$post = self::factory()->post->create( [ 'post_status' => 'draft' ] );
		$this->go_to( '/?p=' . $post );
		Cache::marcar();
		$this->assertSame( [], $this->chamadas, '404 fora da agenda continua com o LiteSpeed' );
	}

	public function test_lista_e_evento_ganham_tag_e_validade_ate_a_meia_noite(): void {
		$evento = Fabrica::evento( [ 'titulo' => 'Show Tag' ] );
		foreach ( [ home_url( '/agenda/' ), home_url( '/agenda/americana/' ), get_permalink( $evento ) ] as $url ) {
			$this->chamadas = [];
			$this->go_to( $url );
			Cache::marcar();
			$this->assertSame( [ [ Cache::TAG ] ], $this->chamadas_de( 'litespeed_tag_add' ), $url );
			$ttl = $this->chamadas_de( 'litespeed_control_set_ttl' );
			$this->assertCount( 1, $ttl, $url );
			$this->assertGreaterThan( 0, $ttl[0][0] );
			$this->assertLessThanOrEqual( DAY_IN_SECONDS, $ttl[0][0] );
		}
	}

	public function test_fora_da_agenda_nada_acontece(): void {
		$post = self::factory()->post->create( [ 'post_title' => 'Notícia comum' ] );
		$this->go_to( get_permalink( $post ) );
		Cache::marcar();
		$this->assertSame( [], $this->chamadas );
	}

	public function test_segundos_ate_a_meia_noite_no_fuso_do_site(): void {
		$fuso = new \DateTimeZone( 'America/Sao_Paulo' );
		$this->assertSame( 3600, Cache::segundos_ate_meia_noite( new \DateTimeImmutable( '2026-12-09 23:00:00', $fuso ) ) );
		$this->assertSame( DAY_IN_SECONDS, Cache::segundos_ate_meia_noite( new \DateTimeImmutable( '2026-12-09 00:00:00', $fuso ) ) );
		$this->assertSame( 60, Cache::segundos_ate_meia_noite( new \DateTimeImmutable( '2026-12-31 23:59:00', $fuso ) ), 'virada do ano' );
	}

	public function test_conteudo_mudou_limpa_a_tag_e_o_post(): void {
		$evento = Fabrica::evento( [ 'titulo' => 'Show Cache' ] );
		$this->chamadas = []; // criar já publicado também limpa
		do_action( 'agenda_maisblog_conteudo_mudou', $evento );
		$this->assertSame( [ [ Cache::TAG ] ], $this->chamadas_de( 'litespeed_purge' ) );
		$this->assertSame( [ [ $evento ] ], $this->chamadas_de( 'litespeed_purge_post' ) );
	}

	/** Painel, importação e botão do Telegram publicam por wp_update_post(), sem passar pela curadoria. */
	public function test_publicar_editar_e_despublicar_limpam_a_tag(): void {
		$evento = Fabrica::evento( [ 'titulo' => 'Rascunho Cache', 'status' => 'draft' ] );
		wp_update_post( [ 'ID' => $evento, 'post_title' => 'Rascunho Cache 2' ] );
		$this->assertSame( [], $this->chamadas_de( 'litespeed_purge' ), 'rascunho não aparece no site: nada a limpar' );
		foreach ( [ [ 'post_status' => 'publish' ], [ 'post_title' => 'Título novo' ], [ 'post_status' => 'draft' ] ] as $mudanca ) {
			$this->chamadas = [];
			wp_update_post( [ 'ID' => $evento ] + $mudanca );
			$this->assertContains( [ Cache::TAG ], $this->chamadas_de( 'litespeed_purge' ), (string) wp_json_encode( $mudanca ) );
		}
		$this->chamadas = [];
		self::factory()->post->create( [ 'post_title' => 'Notícia' ] );
		$this->assertSame( [], $this->chamadas_de( 'litespeed_purge' ), 'post comum não limpa a agenda' );
	}

	public function test_tarefa_diaria_limpa_a_tag(): void {
		Cache::limpar_tudo();
		$this->assertSame( [ [ Cache::TAG ] ], $this->chamadas_de( 'litespeed_purge' ) );
		$this->assertNotFalse( has_action( Cron::HOOK, [ Cache::class, 'limpar_tudo' ] ) );
	}
}
