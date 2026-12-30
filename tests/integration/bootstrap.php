<?php
require __DIR__ . '/../../vendor/autoload.php';

$wp_phpunit_dir = getenv( 'WP_TESTS_DIR' );
if ( false === $wp_phpunit_dir ) {
	$wp_phpunit_dir = getenv( 'WP_PHPUNIT__DIR' );
}
if ( false === $wp_phpunit_dir ) {
	$wp_phpunit_dir = __DIR__ . '/../../vendor/wp-phpunit/wp-phpunit';
}

$_tests_dir = rtrim( $wp_phpunit_dir, '/\\' );

$GLOBALS['wp_tests_options'] = [
	'active_plugins' => [ 'batchpilot/batchpilot.php' ],
];

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__, 2 ) . '/batchpilot.php';
	}
);

if ( getenv( 'BATCHPILOT_TEST_WC' ) ) {
	tests_add_filter(
		'muplugins_loaded',
		static function (): void {
			require WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		}
	);
	tests_add_filter(
		'setup_theme',
		static function (): void {
			WC_Install::install();
			// Reload roles so the capabilities the installer adds apply to this process.
			$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			wp_roles();
		}
	);
}

require $_tests_dir . '/includes/bootstrap.php';
