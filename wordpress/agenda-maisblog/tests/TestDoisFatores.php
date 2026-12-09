<?php
namespace MaisBlog\Agenda\Tests;

/** Curador aprova o que vai ao ar: entra na verificação em duas etapas do SG Security junto com admin e editor. */
final class TestDoisFatores extends AgendaTestCase {

	public function test_curador_entra_nos_papeis_do_2fa_sem_tirar_os_outros(): void {
		$papeis = apply_filters( 'sg_security_2fa_roles', [ 'editor', 'administrator' ] );
		$this->assertContains( 'agenda_curador', $papeis );
		$this->assertContains( 'editor', $papeis );
		$this->assertContains( 'administrator', $papeis );
		$this->assertSame( $papeis, array_values( array_unique( $papeis ) ), 'sem duplicar' );
		$this->assertSame( $papeis, apply_filters( 'sg_security_2fa_roles', $papeis ), 'idempotente' );
	}

	public function test_organizador_fica_de_fora(): void {
		$this->assertNotContains( 'agenda_organizador', apply_filters( 'sg_security_2fa_roles', [ 'administrator' ] ) );
	}
}
