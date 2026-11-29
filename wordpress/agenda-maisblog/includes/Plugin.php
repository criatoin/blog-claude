<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function iniciar(): void {
		add_action( 'init', [ Tipos::class, 'registrar' ] );
	}
}
