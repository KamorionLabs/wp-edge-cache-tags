<?php
/**
 * WordPress test suite configuration (values from the environment).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/vendor/johnpbloch/wordpress-core/' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

/**
 * Environment variable with default.
 *
 * @param string $name          Variable.
 * @param string $default_value Default.
 */
function edge_cache_tags_test_env( string $name, string $default_value ): string {
	$value = getenv( $name );
	return false === $value ? $default_value : $value;
}

define( 'DB_NAME', edge_cache_tags_test_env( 'WP_TESTS_DB_NAME', 'wordpress_test' ) );
define( 'DB_USER', edge_cache_tags_test_env( 'WP_TESTS_DB_USER', 'root' ) );
define( 'DB_PASSWORD', edge_cache_tags_test_env( 'WP_TESTS_DB_PASSWORD', '' ) );
define( 'DB_HOST', edge_cache_tags_test_env( 'WP_TESTS_DB_HOST', '127.0.0.1' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY', 'test' );
define( 'SECURE_AUTH_KEY', 'test' );
define( 'LOGGED_IN_KEY', 'test' );
define( 'NONCE_KEY', 'test' );
define( 'AUTH_SALT', 'test' );
define( 'SECURE_AUTH_SALT', 'test' );
define( 'LOGGED_IN_SALT', 'test' );
define( 'NONCE_SALT', 'test' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'www.acme.example' );
define( 'WP_TESTS_EMAIL', 'admin@acme.example' );
define( 'WP_TESTS_TITLE', 'Acme' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
