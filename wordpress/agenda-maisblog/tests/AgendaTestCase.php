<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Instalador;
use WP_UnitTestCase;

/**
 * Base dos testes que dependem do WordPress.
 *
 * O WP_UnitTestCase apaga todos os termos ao fim de cada CLASSE de teste
 * (tear_down_after_class -> _delete_all_data); o bootstrap semeia as cidades só uma vez.
 * Por isso cada teste semeia (idempotente) dentro da sua transação, que é desfeita no fim.
 */
abstract class AgendaTestCase extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Instalador::ativar();
	}

	/** Evita vazamento de estado global (tela do admin, superglobais) entre testes e classes. */
	public function tear_down(): void {
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		$_GET     = [];
		$_POST    = [];
		$_REQUEST = [];
		parent::tear_down();
	}
}
