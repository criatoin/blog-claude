<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function iniciar(): void {
		add_action( 'init', [ Tipos::class, 'registrar' ] );
		add_filter( 'pre_insert_term', [ Tipos::class, 'bloquear_cidade_nova' ], 10, 2 );
		add_action( 'before_delete_post', [ Ocorrencias::class, 'apagar_do_evento' ] );
		add_filter( 'xmlrpc_allow_post_type_writes', [ Tipos::class, 'bloquear_xmlrpc' ], 10, 2 );
		add_action( Cron::HOOK, [ Cron::class, 'rodar' ] );
		add_action( 'init', [ Cron::class, 'garantir_agendamento' ] );
		add_action( 'init', [ Instalador::class, 'verificar_versao' ], 30 );
		Publico::iniciar();
		Comunidade\Paginas::iniciar();
		Comunidade\Organizador::iniciar();
		Comunidade\Login::iniciar();
		Comunidade\EnvioTela::iniciar();
		Comunidade\Upload::iniciar();
		add_action( 'admin_notices', [ Admin\Avisos::class, 'mostrar' ] );
		Privacidade::iniciar();
		Guarda::iniciar();
		Patrocinio::iniciar();
		Seo::iniciar();
		SeoPaginas::iniciar();
		Sitemap::iniciar();
		Proximos::iniciar();
		Admin\EventoMetabox::iniciar();
		Admin\PatrocinioMetabox::iniciar();
		Admin\LocalMetabox::iniciar();
		Admin\ListaPendentes::iniciar();
		Admin\Configuracoes::iniciar();
		Integracoes\Cache::iniciar();
		Rest\Importar::iniciar();
		Rest\Semana::iniciar();
	}
}
