<?php
/**
 * Bootstrap dos testes (wp-env tests-cli).
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = '/wordpress-phpunit';
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/agenda-maisblog.php';
	}
);

// Ativação roda após o WP carregar (taxonomias já registradas em init).
tests_add_filter(
	'init',
	static function () {
		\MaisBlog\Agenda\Instalador::ativar();
	},
	999
);

require $_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/AgendaTestCase.php';
require_once __DIR__ . '/Fabrica.php';
require_once __DIR__ . '/SaiuException.php';
