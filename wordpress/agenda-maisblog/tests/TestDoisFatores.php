<?php
namespace MaisBlog\Agenda\Tests;

/** Desde a 0.3.11 o curador NÃO usa 2FA por aplicativo: a agenda não mexe mais na lista de papéis do SG Security. */
final class TestDoisFatores extends AgendaTestCase {

	public function test_curador_nao_entra_nos_papeis_do_2fa_e_os_outros_ficam(): void {
		$papeis = apply_filters( 'sg_security_2fa_roles', [ 'editor', 'administrator' ] );
		$this->assertNotContains( 'agenda_curador', $papeis );
		$this->assertSame( [ 'editor', 'administrator' ], $papeis );
	}

	public function test_organizador_tambem_fica_de_fora(): void {
		$this->assertNotContains( 'agenda_organizador', apply_filters( 'sg_security_2fa_roles', [ 'administrator' ] ) );
	}
}
