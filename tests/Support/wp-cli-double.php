<?php
/**
 * Minimal WP_CLI test double (no WP-CLI runtime in the test suite).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	require __DIR__ . '/WpCliDouble.php';
}
if ( ! function_exists( 'WP_CLI\Utils\format_items' ) ) {
	require __DIR__ . '/wp-cli-utils-double.php';
}
