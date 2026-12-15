<?php
/**
 * Plugin Name:       +blog Home
 * Description:       Cabeçalho, home e rodapé do +blog em shortcodes: [maisblog_cabecalho], [maisblog_home] e [maisblog_rodape].
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Text Domain:       maisblog-home
 */

defined( 'ABSPATH' ) || exit;

define( 'MAISBLOG_HOME_VERSAO', '1.0.0' );
define( 'MAISBLOG_HOME_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAISBLOG_HOME_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/Home.php';

\MaisBlog\Home\Home::iniciar();

register_activation_hook( __FILE__, [ \MaisBlog\Home\Home::class, 'ativar' ] );
