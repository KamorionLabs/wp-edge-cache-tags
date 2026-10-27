<?php
/**
 * Integration bootstrap: WordPress test suite with the plugin loaded as a mu-plugin.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

$root = dirname( __DIR__ );
require $root . '/vendor/autoload.php';
require $root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
putenv( 'AWS_EC2_METADATA_DISABLED=true' );

$tests_dir = getenv( 'WP_PHPUNIT__DIR' );
require $tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $root ) {
		require $root . '/edge-cache-tags.php';
	}
);

require $tests_dir . '/includes/bootstrap.php';
