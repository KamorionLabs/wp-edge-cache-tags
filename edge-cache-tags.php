<?php
/**
 * Plugin Name:       Edge Cache Tags
 * Plugin URI:        https://github.com/kamorionlabs/wp-edge-cache-tags
 * Description:       Tags responses with CDN cache tags and purges by tag when content changes. CloudFront first, other CDNs pluggable.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            KamorionLabs
 * Author URI:        https://github.com/kamorionlabs
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       edge-cache-tags
 *
 * @package KamorionLabs\EdgeCacheTags
 */

defined( 'ABSPATH' ) || exit;

// Loaded both as mu-plugin and regular plugin: keep the first one.
if ( defined( 'EDGE_CACHE_TAGS_VERSION' ) ) {
	return;
}

define( 'EDGE_CACHE_TAGS_VERSION', '0.1.0' );
define( 'EDGE_CACHE_TAGS_FILE', __FILE__ );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Edge Cache Tags requires PHP 8.1 or later.', 'edge-cache-tags' ) . '</p></div>';
		}
	);
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
\KamorionLabs\EdgeCacheTags\Autoloader::register();
\KamorionLabs\EdgeCacheTags\Plugin::boot( __FILE__ );

/**
 * Plugin service container.
 */
function edge_cache_tags(): \KamorionLabs\EdgeCacheTags\Plugin {
	return \KamorionLabs\EdgeCacheTags\Plugin::instance();
}

/**
 * Queues keys (e.g. 'post-12', 'archive-product') for purge at the end of the request.
 *
 * @param string|string[] $keys Keys.
 */
function edge_cache_tags_purge( $keys ): void {
	\KamorionLabs\EdgeCacheTags\Plugin::instance()->queue()->add( $keys );
}
