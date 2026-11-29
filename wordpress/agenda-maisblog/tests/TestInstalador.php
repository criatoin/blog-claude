<?php
use MaisBlog\Agenda\Instalador;

class TestInstalador extends \MaisBlog\Agenda\Tests\AgendaTestCase {

	public function test_ativar_cria_tabelas() {
		global $wpdb;
		$this->assertSame( Instalador::tabela_ocorrencias(), $wpdb->get_var( "SHOW TABLES LIKE '" . Instalador::tabela_ocorrencias() . "'" ) );
		$this->assertSame( Instalador::tabela_log(), $wpdb->get_var( "SHOW TABLES LIKE '" . Instalador::tabela_log() . "'" ) );
	}

	public function test_papeis_e_caps() {
		$this->assertNotNull( get_role( 'agenda_curador' ) );
		$this->assertNotNull( get_role( 'agenda_organizador' ) );
		foreach ( [ 'agenda_curador', 'administrator', 'editor' ] as $r ) {
			$this->assertTrue( get_role( $r )->has_cap( 'agenda_curar' ) );
		}
		foreach ( wp_roles()->roles as $slug => $_ ) {
			$this->assertFalse( get_role( $slug )->has_cap( 'agenda_patrocinio' ), $slug );
		}
		$this->assertFalse( get_role( 'agenda_organizador' )->has_cap( 'agenda_curar' ) );
	}

	public function test_ativar_duas_vezes_nao_duplica() {
		Instalador::ativar();
		Instalador::ativar();
		$this->assertCount( 4, get_terms( [ 'taxonomy' => 'agenda_cidade', 'hide_empty' => false ] ) );
		$this->assertCount( 9, get_terms( [ 'taxonomy' => 'agenda_categoria', 'hide_empty' => false ] ) );
	}

	// --- I1: ativação registra as rotas /agenda/ ----------------------------

	public function test_ativar_com_tipos_grava_as_rotas_da_agenda() {
		global $wp_rewrite;
		$this->set_permalink_structure( '/%postname%/' );
		// Simula ativação em wp-admin/WP-CLI: o init (que registra as rotas) já passou.
		$wp_rewrite->extra_rules_top = [];
		delete_option( 'rewrite_rules' );

		Instalador::ativar_com_tipos();

		$regras = get_option( 'rewrite_rules' );
		$this->assertIsArray( $regras );
		$this->assertArrayHasKey( '^agenda/?$', $regras );
		$cidades = implode( '|', array_map( 'preg_quote', array_keys( \MaisBlog\Agenda\Tipos::CIDADES ) ) );
		$this->assertArrayHasKey( '^agenda/(' . $cidades . ')/?$', $regras );
	}

	// --- I4: desativação limpa as rotas -------------------------------------

	public function test_desativar_remove_regras_e_cron() {
		$this->set_permalink_structure( '/%postname%/' );
		\MaisBlog\Agenda\Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->assertArrayHasKey( '^agenda/?$', (array) get_option( 'rewrite_rules' ) );
		\MaisBlog\Agenda\Cron::agendar();

		Instalador::desativar();

		$this->assertArrayNotHasKey( '^agenda/?$', (array) get_option( 'rewrite_rules' ) );
		$this->assertFalse( wp_next_scheduled( 'agenda_maisblog_diario' ) );
	}

	// --- I5: caminho de atualização -----------------------------------------

	private function contar_atualizacoes(): \Closure {
		$n = 0;
		add_action(
			'agenda_maisblog_atualizado',
			static function () use ( &$n ) {
				++$n;
			}
		);
		return static function () use ( &$n ) {
			return $n;
		};
	}

	public function test_verificar_versao_atualiza_em_admin() {
		global $wpdb;
		Instalador::$ja_verificou = false;
		update_option( 'agenda_maisblog_versao', '0.0.1' );
		$contagem = $this->contar_atualizacoes();
		set_current_screen( 'dashboard' );

		Instalador::verificar_versao();

		$this->assertSame( AGENDA_MAISBLOG_VERSAO, get_option( 'agenda_maisblog_versao' ) );
		$this->assertSame( 1, $contagem() );
		$this->assertSame( Instalador::tabela_ocorrencias(), $wpdb->get_var( "SHOW TABLES LIKE '" . Instalador::tabela_ocorrencias() . "'" ) );
		$this->assertTrue( get_role( 'administrator' )->has_cap( 'agenda_curar' ) );
		$this->assertNotEmpty( term_exists( 'americana', 'agenda_cidade' ) );
	}

	public function test_verificar_versao_igual_nao_reexecuta() {
		Instalador::$ja_verificou = false;
		update_option( 'agenda_maisblog_versao', AGENDA_MAISBLOG_VERSAO );
		$contagem = $this->contar_atualizacoes();
		set_current_screen( 'dashboard' );
		Instalador::verificar_versao();
		$this->assertSame( 0, $contagem() );
	}

	public function test_verificar_versao_no_front_nao_roda() {
		Instalador::$ja_verificou = false;
		update_option( 'agenda_maisblog_versao', '0.0.1' );
		$contagem = $this->contar_atualizacoes();
		set_current_screen( 'front' );
		Instalador::verificar_versao();
		$this->assertSame( 0, $contagem() );
		$this->assertSame( '0.0.1', get_option( 'agenda_maisblog_versao' ) );
	}

	public function test_verificar_versao_roda_uma_vez_por_requisicao() {
		Instalador::$ja_verificou = false;
		update_option( 'agenda_maisblog_versao', '0.0.1' );
		$contagem = $this->contar_atualizacoes();
		set_current_screen( 'dashboard' );
		Instalador::verificar_versao();
		update_option( 'agenda_maisblog_versao', '0.0.1' );
		Instalador::verificar_versao();
		$this->assertSame( 1, $contagem() );
	}

	public function test_verificar_versao_esta_ligada_no_init() {
		$this->assertSame( 30, has_action( 'init', [ Instalador::class, 'verificar_versao' ] ) );
	}
}
