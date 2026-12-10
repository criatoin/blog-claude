<?php
/**
 * Plugin Name:       Agenda +blog
 * Description:       Agenda da Comunidade +blog: eventos, locais, organizadores e curadoria.
 * Version:           0.3.10
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Text Domain:       agenda-maisblog
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'AGENDA_MAISBLOG_VERSAO', '0.3.10' );
define( 'AGENDA_MAISBLOG_DIR', plugin_dir_path( __FILE__ ) );
define( 'AGENDA_MAISBLOG_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $classe ) {
		$prefixo = 'MaisBlog\\Agenda\\';
		if ( strncmp( $classe, $prefixo, strlen( $prefixo ) ) !== 0 ) {
			return;
		}
		$relativo = substr( $classe, strlen( $prefixo ) );
		$arquivo  = AGENDA_MAISBLOG_DIR . 'includes/' . str_replace( '\\', '/', $relativo ) . '.php';
		if ( is_readable( $arquivo ) ) {
			require $arquivo;
		}
	}
);

register_activation_hook( __FILE__, [ \MaisBlog\Agenda\Instalador::class, 'ativar_com_tipos' ] );

register_deactivation_hook( __FILE__, [ \MaisBlog\Agenda\Instalador::class, 'desativar' ] );

\MaisBlog\Agenda\Plugin::iniciar();
