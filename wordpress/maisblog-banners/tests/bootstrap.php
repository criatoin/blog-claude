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
		require dirname( __DIR__ ) . '/maisblog-banners.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';
