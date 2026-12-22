<?php
/**
 * Plugin Name:       +blog Banners
 * Description:       Banners animados do +blog e da TOIN, em rodízio no navegador, pelo shortcode [maisblog_banner].
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Text Domain:       maisblog-banners
 */

defined( 'ABSPATH' ) || exit;

define( 'MAISBLOG_BANNERS_VERSAO', '1.0.0' );
define( 'MAISBLOG_BANNERS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAISBLOG_BANNERS_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/Banners.php';

\MaisBlog\Banners\Banners::iniciar();
