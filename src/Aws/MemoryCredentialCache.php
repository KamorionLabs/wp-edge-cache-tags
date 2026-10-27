<?php
/**
 * Per-process credential cache.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

use KamorionLabs\EdgeCacheTags\Support\Clock;

/**
 * In-memory cache honoring TTLs against a clock.
 */
final class MemoryCredentialCache implements CredentialCache {

	/**
	 * Entries: key => [expires_at, value].
	 *
	 * @var array<string, array{0: int, 1: array<string, mixed>}>
	 */
	private array $entries = array();

	/**
	 * Constructor.
	 *
	 * @param Clock $clock Clock.
	 */
	public function __construct( private Clock $clock ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Cache key.
	 */
	public function get( string $key ): ?array {
		if ( ! isset( $this->entries[ $key ] ) ) {
			return null;
		}
		if ( $this->entries[ $key ][0] <= $this->clock->now()->getTimestamp() ) {
			unset( $this->entries[ $key ] );
			return null;
		}
		return $this->entries[ $key ][1];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $key   Cache key.
	 * @param array<string, mixed> $value Data.
	 * @param int                  $ttl   TTL.
	 */
	public function set( string $key, array $value, int $ttl ): void {
		$this->entries[ $key ] = array( $this->clock->now()->getTimestamp() + $ttl, $value );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Cache key.
	 */
	public function delete( string $key ): void {
		unset( $this->entries[ $key ] );
	}
}
