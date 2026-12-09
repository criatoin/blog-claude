<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Destaques;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\EventoVista;

/** Níveis de destaque (Plano 3, Task 4). "Agora" fixo: 2026-12-01 10:00. */
final class TestDestaques extends AgendaTestCase {

	private DateTimeImmutable $agora;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->agora = new DateTimeImmutable( '2026-12-01 10:00:00', wp_timezone() );
	}

	private function evento( string $titulo, string $nivel, array $args = [], string $data = '2026-12-20', string $ate = '' ): int {
		$id = Fabrica::evento( $args + [ 'titulo' => $titulo, 'regra' => [ 'tipo' => 'unico', 'data' => $data, 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ] ] );
		update_post_meta( $id, '_agenda_nivel_patrocinio', $nivel );
		if ( '' !== $ate ) {
			update_post_meta( $id, '_agenda_patrocinio_ate', $ate );
		}
		return $id;
	}

	private function titulos( array $f = [], ?DateTimeImmutable $agora = null ): array {
		return array_column( Destaques::para( $f, $agora ?? $this->agora ), 'titulo' );
	}

	public function test_regional_aparece_em_todas_as_cidades(): void {
		$this->evento( 'Regional', 'destaque_regional', [ 'cidade' => 'americana' ] );
		$this->assertSame( [ 'Regional' ], $this->titulos() );
		$this->assertSame( [ 'Regional' ], $this->titulos( [ 'cidade' => 'nova-odessa' ] ) );
		$this->assertSame( [ 'Regional' ], $this->titulos( [ 'cidade' => 'americana' ] ) );
	}

	public function test_destaque_de_cidade_so_com_a_cidade_no_filtro(): void {
		$this->evento( 'Da cidade', 'destaque_cidade', [ 'cidade' => 'americana' ] );
		$this->assertSame( [], $this->titulos(), 'sem cidade no filtro não há destaque de cidade' );
		$this->assertSame( [ 'Da cidade' ], $this->titulos( [ 'cidade' => 'americana' ] ) );
		$this->assertSame( [], $this->titulos( [ 'cidade' => 'nova-odessa' ] ) );
	}

	public function test_destaque_do_mes_que_vem_nao_aparece_com_filtro_hoje(): void {
		$this->evento( 'Janeiro', 'destaque_regional', [], '2027-01-10' );
		$this->assertSame( [], $this->titulos( [ 'periodo' => 'hoje' ] ) );
		$this->assertSame( [ 'Janeiro' ], $this->titulos( [ 'periodo' => 'intervalo', 'de' => '2027-01-01', 'ate' => '2027-01-31' ] ) );
	}

	public function test_destaque_vencido_nao_aparece(): void {
		$this->evento( 'Vencido', 'destaque_regional', [], '2026-12-20', '2026-11-30' );
		$this->evento( 'Vence hoje', 'destaque_regional', [], '2026-12-20', '2026-12-01' );
		$this->assertSame( [ 'Vence hoje' ], $this->titulos() );
		$id = $this->evento( 'Nivel', 'destaque_regional', [], '2026-12-20', '2026-11-30' );
		$this->assertSame( 'nenhum', Patrocinio::nivel_efetivo( $id, $this->agora ) );
		$this->assertTrue( Patrocinio::restrito( $id ), 'a restrição não muda com a validade' );
	}

	public function test_destaque_obedece_categoria_preco_e_busca(): void {
		$this->evento( 'Show grátis', 'destaque_regional', [ 'categoria' => 'show', 'gratuito' => true ] );
		$this->evento( 'Teatro pago', 'destaque_regional', [ 'categoria' => 'teatro', 'gratuito' => false ] );
		$this->assertSame( [ 'Show grátis' ], $this->titulos( [ 'categoria' => 'show' ] ) );
		$this->assertSame( [ 'Teatro pago' ], $this->titulos( [ 'preco' => 'pago' ] ) );
		$this->assertSame( [ 'Teatro pago' ], $this->titulos( [ 'q' => 'Teatro' ] ) );
		$this->assertSame( [], $this->titulos( [ 'categoria' => 'nao-existe' ] ) );
	}

	public function test_destaque_so_de_publicado_e_nao_cancelado(): void {
		$this->evento( 'No ar', 'destaque_regional' );
		$this->evento( 'Pendente', 'destaque_regional', [ 'status' => 'pending' ] );
		$this->evento( 'Cancelado', 'destaque_regional', [ 'cancelado' => true ] );
		$dia = $this->evento( 'Dia cancelado', 'destaque_regional' );
		foreach ( Ocorrencias::do_evento( $dia ) as $o ) {
			Ocorrencias::cancelar( (int) $o->id );
		}
		$this->assertSame( [ 'No ar' ], $this->titulos() );
	}

	public function test_regional_antes_de_cidade_e_maximo_respeitado(): void {
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->evento( "Cidade $i", 'destaque_cidade', [ 'cidade' => 'americana' ] );
		}
		$this->evento( 'Regional A', 'destaque_regional' );
		$this->evento( 'Regional B', 'destaque_regional' );
		$t = $this->titulos( [ 'cidade' => 'americana' ] );
		$this->assertCount( Destaques::MAXIMO, $t );
		$this->assertStringStartsWith( 'Regional', $t[0] );
		$this->assertStringStartsWith( 'Regional', $t[1] );
		$this->assertStringStartsWith( 'Cidade', $t[2] );
		add_filter( 'agenda_maisblog_destaques_maximo', static fn() => 1 );
		$this->assertCount( 1, $this->titulos( [ 'cidade' => 'americana' ] ) );
	}

	public function test_rodizio_estavel_no_mesmo_dia_e_muda_em_outro(): void {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->evento( "R$i", 'destaque_regional' );
		}
		$a = $this->titulos();
		$this->assertCount( Destaques::MAXIMO, $a );
		$this->assertSame( $a, $this->titulos( [], $this->agora->modify( '+6 hours' ) ), 'mesma ordem o dia todo' );
		$mudou = false;
		for ( $d = 1; $d <= 10 && ! $mudou; $d++ ) {
			$mudou = $this->titulos( [ 'periodo' => 'intervalo', 'de' => '2026-12-01', 'ate' => '2026-12-31' ], $this->agora->modify( "+$d days" ) ) !== $a;
		}
		$this->assertTrue( $mudou, 'em outro dia o rodízio troca' );
	}

	public function test_patrocinado_nao_vai_ao_topo_mas_tem_selo(): void {
		$this->evento( 'Só patrocinado', 'patrocinado' );
		$this->assertSame( [], $this->titulos() );
		$html = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertStringNotContainsString( 'agenda__destaques', $html );
		$this->assertStringContainsString( 'agenda__selo--patrocinado', $html );
	}

	public function test_card_e_pagina_mostram_selo_patrocinado_nos_tres_niveis(): void {
		foreach ( [ 'patrocinado', 'destaque_cidade', 'destaque_regional' ] as $nivel ) {
			$id = $this->evento( "N $nivel", $nivel, [ 'cidade' => 'americana' ] );
			$this->assertStringContainsString( 'agenda__selo--patrocinado', Publico::render_lista( [ 'agora' => $this->agora, 'q' => "N $nivel" ] ), $nivel );
			$this->assertStringContainsString( 'agenda__selo--patrocinado', EventoVista::render( $id ), $nivel );
		}
		$livre = $this->evento( 'Livre', 'nenhum' );
		$this->assertStringNotContainsString( 'agenda__selo--patrocinado', EventoVista::render( $livre ) );
		$this->assertStringNotContainsString( 'agenda__selo--patrocinado', Publico::render_lista( [ 'agora' => $this->agora, 'q' => 'Livre' ] ) );
	}

	public function test_destaque_aparece_no_topo_da_lista_e_das_grades(): void {
		$this->evento( 'Vitrine', 'destaque_regional' );
		foreach ( [ [ 'agora' => $this->agora ], [ 'agora' => $this->agora, 'visao' => 'mes', 'mes' => '2026-12' ], [ 'agora' => $this->agora, 'visao' => 'semana', 'semana' => '2026-12-14' ] ] as $f ) {
			$html = Publico::render_lista( $f );
			$this->assertStringContainsString( 'agenda__destaques', $html, wp_json_encode( array_keys( $f ) ) );
			$this->assertStringContainsString( 'Vitrine', $html );
		}
		$lista = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertGreaterThan( 1, substr_count( $lista, 'Vitrine' ), 'o destaque continua na lista normal' );
		$this->assertLessThan( strpos( $lista, 'agenda__cards' ), strpos( $lista, 'agenda__destaques' ), 'o topo vem antes da lista' );
	}
}
