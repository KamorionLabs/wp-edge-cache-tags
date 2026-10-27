<?php
/**
 * WordPress credential cache.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

/**
 * Uses the object cache. Transients (database) are only used when the
 * `edge_cache_tags_cache_credentials_in_transient` filter returns true,
 * because without a persistent object cache they would store temporary
 * secrets in wp_options.
 */
final class WpCredentialCache implements CredentialCache {

	private const GROUP = 'edge-cache-tags';

	/**
	 * Whether to use transients.
	 */
	private function use_transient(): bool {
		if ( wp_using_ext_object_cache() ) {
			return false;
		}
		return (bool) apply_filters( 'edge_cache_tags_cache_credentials_in_transient', false );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Cache key.
	 */
	public function get( string $key ): ?array {
		$value = $this->use_transient() ? get_transient( $key ) : wp_cache_get( $key, self::GROUP );
		return is_array( $value ) ? $value : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $key   Cache key.
	 * @param array<string, mixed> $value Data.
	 * @param int                  $ttl   TTL.
	 */
	public function set( string $key, array $value, int $ttl ): void {
		if ( $this->use_transient() ) {
			set_transient( $key, $value, $ttl );
			return;
		}
		wp_cache_set( $key, $value, self::GROUP, $ttl );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Cache key.
	 */
	public function delete( string $key ): void {
		delete_transient( $key );
		wp_cache_delete( $key, self::GROUP );
	}
}
