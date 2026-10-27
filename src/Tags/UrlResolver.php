<?php
/**
 * Runs the query WordPress would run for a URL (no HTTP request, no CDN).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Resolves a site URL to an executed WP_Query.
 */
final class UrlResolver {

	/**
	 * Parses the URL like WP::parse_request() and runs the query.
	 *
	 * @param string $url Absolute URL of this site, or a path.
	 * @throws \InvalidArgumentException When the URL belongs to another host or is a REST URL.
	 */
	public function resolve( string $url ): \WP_Query {
		$home  = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! is_array( $home ) ) {
			throw new \InvalidArgumentException( 'Invalid URL.' );
		}
		if ( isset( $parts['host'] ) && strtolower( $parts['host'] ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
			throw new \InvalidArgumentException( 'URL does not belong to this site.' );
		}

		$path  = $parts['path'] ?? '/';
		$query = $parts['query'] ?? '';

		// WP::parse_request() would serve (and exit on) REST requests.
		$rest_path = (string) wp_parse_url( rest_url(), PHP_URL_PATH );
		if ( str_starts_with( trailingslashit( $path ), trailingslashit( $rest_path ) ) || str_contains( $query, 'rest_route=' ) ) {
			throw new \InvalidArgumentException( 'REST API URLs are not supported, tags are emitted on REST responses directly.' );
		}

		$backup_server = $_SERVER;
		$backup_get    = $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- restored below, read-only simulation.

		$_SERVER['REQUEST_URI'] = $path . ( '' === $query ? '' : '?' . $query );
		$_SERVER['PHP_SELF']    = '/index.php';
		unset( $_SERVER['PATH_INFO'] );
		$get = array();
		parse_str( $query, $get );
		$_GET = $get;

		try {
			$wp = new \WP();
			$wp->parse_request();
			$wp_query = new \WP_Query();
			$wp_query->query( $wp->query_vars );
			$this->handle_404( $wp_query );
		} finally {
			$_SERVER = $backup_server;
			$_GET    = $backup_get;
		}

		return $wp_query;
	}

	/**
	 * Simplified WP::handle_404().
	 *
	 * @param \WP_Query $query Query.
	 */
	private function handle_404( \WP_Query $query ): void {
		if ( $query->is_404() || ! empty( $query->posts ) ) {
			return;
		}
		if ( $query->is_home() || $query->is_search() || $query->is_feed() || $query->is_robots() || $query->is_favicon() ) {
			return;
		}
		if ( $query->is_archive() && ! $query->is_paged() && ( $query->get_queried_object() || $query->is_date() || $query->is_post_type_archive() ) ) {
			return;
		}
		$query->set_404();
	}
}
