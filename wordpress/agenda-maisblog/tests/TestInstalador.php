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
}
