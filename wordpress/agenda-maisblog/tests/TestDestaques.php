<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Destaques;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\EventoVista;
use MaisBlog\Agenda\Vista\Formato;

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
		$id = $this->evento( 'Janeiro', 'destaque_regional', [], '2027-01-10' );
		update_post_meta( $id, '_agenda_patrocinio_de', '2026-12-01' ); // fora da janela de 30 dias, então começa manual.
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

	public function test_ordem_por_data_o_mais_proximo_primeiro(): void {
		$this->evento( 'Terceiro', 'destaque_regional', [], '2026-12-25' );
		$this->evento( 'Primeiro', 'destaque_cidade', [ 'cidade' => 'americana' ], '2026-12-10' );
		$this->evento( 'Segundo', 'destaque_regional', [], '2026-12-15' );
		$this->assertSame( [ 'Primeiro', 'Segundo', 'Terceiro' ], $this->titulos( [ 'cidade' => 'americana' ] ), 'a data manda, não o nível' );
		$this->assertSame( [ 'Segundo', 'Terceiro' ], $this->titulos(), 'sem cidade: só regionais' );
		$this->assertSame( $this->titulos(), $this->titulos( [], $this->agora->modify( '+1 day' ) ), 'sem rodízio: a ordem não muda de um dia para o outro' );
	}

	public function test_desempate_regional_antes_de_cidade_depois_id(): void {
		$this->evento( 'Cidade', 'destaque_cidade', [ 'cidade' => 'americana' ] );
		$r2 = $this->evento( 'Regional 2', 'destaque_regional' );
		$r1 = $this->evento( 'Regional 1', 'destaque_regional' );
		$this->assertLessThan( $r1, $r2 );
		$this->assertSame( [ 'Regional 2', 'Regional 1', 'Cidade' ], $this->titulos( [ 'cidade' => 'americana' ] ) );
	}

	public function test_teto_de_10_e_filtro(): void {
		$this->assertSame( 10, Destaques::MAXIMO );
		for ( $i = 1; $i <= 12; $i++ ) {
			$this->evento( "R$i", 'destaque_regional', [], sprintf( '2026-12-%02d', 5 + $i ) );
		}
		$t = $this->titulos();
		$this->assertCount( 10, $t );
		$this->assertSame( 'R1', $t[0] );
		add_filter( 'agenda_maisblog_destaques_maximo', static fn() => 2 );
		$this->assertCount( 2, $this->titulos() );
	}

	public function test_janela_de_30_dias_31_nao_30_sim_e_o_dia_do_evento(): void {
		$this->evento( 'A 31 dias', 'destaque_regional', [], '2027-01-01' );
		$this->assertSame( [], $this->titulos( [ 'periodo' => 'intervalo', 'de' => '2026-12-01', 'ate' => '2027-02-01' ] ) );
		$this->evento( 'A 30 dias', 'destaque_regional', [], '2026-12-31' );
		$this->assertSame( [ 'A 30 dias' ], $this->titulos( [ 'periodo' => 'intervalo', 'de' => '2026-12-01', 'ate' => '2027-02-01' ] ) );
		$hoje = $this->evento( 'Hoje', 'destaque_regional', [], '2026-12-01' );
		$this->assertTrue( Destaques::na_janela( $hoje, $this->agora ) );
		$this->assertContains( 'Hoje', $this->titulos() );
		// com o filtro de dias, a janela muda.
		add_filter( 'agenda_maisblog_destaque_dias_antes', static fn() => 5 );
		$this->assertSame( [ 'Hoje' ], $this->titulos( [ 'periodo' => 'intervalo', 'de' => '2026-12-01', 'ate' => '2027-02-01' ] ) );
	}

	public function test_comeca_em_manual_antecipa_a_janela(): void {
		$id = $this->evento( 'Longe', 'destaque_regional', [], '2027-02-10' );
		$f  = [ 'periodo' => 'intervalo', 'de' => '2026-12-01', 'ate' => '2027-03-01' ];
		$this->assertSame( [], $this->titulos( $f ) );
		update_post_meta( $id, '_agenda_patrocinio_de', '2026-12-01' );
		$this->assertSame( [ 'Longe' ], $this->titulos( $f ) );
		update_post_meta( $id, '_agenda_patrocinio_de', '2026-12-02' );
		$this->assertSame( [], $this->titulos( $f ), 'ainda não chegou o dia do "Começa em"' );
		update_post_meta( $id, '_agenda_patrocinio_de', 'lixo' );
		$this->assertSame( [], $this->titulos( $f ), '"Começa em" inválido volta ao padrão de 30 dias' );
	}

	public function test_recorrente_semanal_aparece_pela_proxima_ocorrencia(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Semanal', 'regra' => [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-04', 'ate' => '2027-03-26' ] ] );
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'destaque_regional' );
		$this->assertGreaterThan( 3, count( Ocorrencias::do_evento( $id ) ), 'a regra gerou ocorrências' );
		$this->assertSame( [ 'Semanal' ], $this->titulos() );
		$depois = $this->agora->modify( '+60 days' );
		$this->assertSame( [ 'Semanal' ], $this->titulos( [], $depois ), 'segue ativo enquanto houver datas' );
		$this->assertFalse( Destaques::na_janela( $id, $this->agora->modify( '+200 days' ) ), 'sem ocorrência futura' );
	}

	public function test_na_janela_sem_ocorrencia_futura_e_false(): void {
		$id = $this->evento( 'Passado', 'destaque_regional', [], '2026-11-10' );
		$this->assertFalse( Destaques::na_janela( $id, $this->agora ) );
	}

	public function test_selo_patrocinado_nao_depende_da_janela(): void {
		$id = $this->evento( 'Longe', 'destaque_regional', [], '2027-03-10' );
		$this->assertFalse( Destaques::na_janela( $id, $this->agora ) );
		$this->assertSame( 'destaque_regional', Patrocinio::nivel_efetivo( $id, $this->agora ) );
		$this->assertStringContainsString( 'agenda__selo--patrocinado', EventoVista::render( $id ) );
	}

	public function test_carrossel_com_um_item_nao_tem_controles(): void {
		$this->evento( 'Unico', 'destaque_regional' );
		$html = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertStringContainsString( 'aria-roledescription="carrossel"', $html );
		$this->assertStringContainsString( 'aria-label="1 de 1"', $html );
		$this->assertStringNotContainsString( 'data-agenda-carrossel-controles', $html );
	}

	public function test_carrossel_com_varios_itens_marcacao_e_carregamento(): void {
		$this->evento( 'Um', 'destaque_regional', [], '2026-12-10' );
		$this->evento( 'Dois', 'destaque_regional', [], '2026-12-12' );
		$html = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertStringContainsString( 'aria-roledescription="carrossel"', $html );
		$this->assertStringContainsString( 'aria-label="1 de 2"', $html );
		$this->assertStringContainsString( 'aria-label="2 de 2"', $html );
		$this->assertSame( 2, substr_count( $html, 'aria-roledescription="slide"' ) );
		$this->assertLessThan( strpos( $html, 'Dois' ), strpos( $html, 'Um' ) );
	}

	public function test_capa_do_primeiro_slide_tem_prioridade_e_dos_outros_lazy(): void {
		$img = static fn( string $t ): array => [ 'capa_url' => 'https://exemplo.test/' . $t . '.jpg', 'dia' => '2026-12-10', 'categoria' => '', 'categoria_nome' => '', 'gratuito' => false, 'titulo' => $t, 'permalink' => 'https://exemplo.test/' . $t, 'inicio' => '2026-12-10 20:00:00', 'fim' => '2026-12-10 23:00:00', 'local_nome' => '', 'cidade' => '' ];
		$html = Formato::parte( 'destaque', [ 'itens' => [ $img( 'a' ), $img( 'b' ), $img( 'c' ) ] ] );
		$this->assertSame( 1, substr_count( $html, 'fetchpriority="high"' ) );
		$this->assertSame( 1, substr_count( $html, 'loading="eager"' ) );
		$this->assertSame( 2, substr_count( $html, 'loading="lazy"' ) );
		$this->assertLessThan( strpos( $html, 'b.jpg' ), strpos( $html, 'fetchpriority="high"' ) );
		$this->assertStringContainsString( 'aria-label="3 de 3"', $html );
	}

	public function test_visibilidade_nunca_enfraquece(): void {
		$this->evento( 'No ar', 'destaque_regional' );
		$this->evento( 'Rascunho', 'destaque_regional', [ 'status' => 'draft' ] );
		$this->evento( 'Pendente', 'destaque_regional', [ 'status' => 'pending' ] );
		$this->evento( 'Cancelado', 'destaque_regional', [ 'cancelado' => true ] );
		$this->assertSame( [ 'No ar' ], $this->titulos() );
	}

	public function test_patrocinado_nao_vai_ao_topo_mas_tem_selo(): void {
		$this->evento( 'Só patrocinado', 'patrocinado' );
		$this->assertSame( [], $this->titulos() );
		$html = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertStringNotContainsString( 'agenda__carrossel', $html );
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
			$this->assertStringContainsString( 'agenda__carrossel', $html, wp_json_encode( array_keys( $f ) ) );
			$this->assertStringContainsString( 'Vitrine', $html );
		}
		$lista = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertGreaterThan( 1, substr_count( $lista, 'Vitrine' ), 'o destaque continua na lista normal' );
		$this->assertLessThan( strpos( $lista, 'agenda__cards' ), strpos( $lista, 'agenda__carrossel' ), 'o topo vem antes da lista' );
	}
}
