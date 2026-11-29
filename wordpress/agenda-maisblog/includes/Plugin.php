<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function iniciar(): void {
		add_action( 'init', [ Tipos::class, 'registrar' ] );
		add_filter( 'pre_insert_term', [ Tipos::class, 'bloquear_cidade_nova' ], 10, 2 );
	}
}
