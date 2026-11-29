<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function iniciar(): void {
		add_action( 'init', [ Tipos::class, 'registrar' ] );
		add_filter( 'pre_insert_term', [ Tipos::class, 'bloquear_cidade_nova' ], 10, 2 );
		add_action( 'before_delete_post', [ Ocorrencias::class, 'apagar_do_evento' ] );
		add_filter( 'xmlrpc_allow_post_type_writes', [ Tipos::class, 'bloquear_xmlrpc' ], 10, 2 );
		Publico::iniciar();
		Admin\EventoMetabox::iniciar();
		Admin\LocalMetabox::iniciar();
	}
}
