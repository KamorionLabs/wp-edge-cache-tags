<?php
/**
 * Cache for temporary credentials.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

/**
 * Stores serialized temporary credentials until shortly before expiry.
 */
interface CredentialCache {

	/**
	 * Returns cached data or null.
	 *
	 * @param string $key Cache key.
	 * @return array<string, mixed>|null
	 */
	public function get( string $key ): ?array;

	/**
	 * Stores data.
	 *
	 * @param string               $key   Cache key.
	 * @param array<string, mixed> $value Data.
	 * @param int                  $ttl   Time to live in seconds.
	 */
	public function set( string $key, array $value, int $ttl ): void;

	/**
	 * Removes data.
	 *
	 * @param string $key Cache key.
	 */
	public function delete( string $key ): void;
}
