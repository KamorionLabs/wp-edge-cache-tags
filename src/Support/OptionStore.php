<?php
/**
 * WordPress options backed store.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Stores values as non-autoloaded options.
 */
final class OptionStore implements KeyValueStore {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key           Key.
	 * @param mixed  $default_value Default.
	 * @return mixed
	 */
	public function get( string $key, $default_value = null ) {
		return get_option( $key, $default_value );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public function set( string $key, $value ): void {
		update_option( $key, $value, false );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Key.
	 */
	public function delete( string $key ): void {
		delete_option( $key );
	}
}
