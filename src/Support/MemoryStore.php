<?php
/**
 * In-memory store (tests, dry runs).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Non-persistent key/value store.
 */
final class MemoryStore implements KeyValueStore {

	/**
	 * Stored values.
	 *
	 * @var array<string, mixed>
	 */
	private array $values = array();

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key           Key.
	 * @param mixed  $default_value Default.
	 * @return mixed
	 */
	public function get( string $key, $default_value = null ) {
		return array_key_exists( $key, $this->values ) ? $this->values[ $key ] : $default_value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public function set( string $key, $value ): void {
		$this->values[ $key ] = $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Key.
	 */
	public function delete( string $key ): void {
		unset( $this->values[ $key ] );
	}
}
