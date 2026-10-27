<?php
/**
 * Small persistent key/value store abstraction.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Persistent storage (WordPress options in production, memory in tests).
 */
interface KeyValueStore {

	/**
	 * Reads a value.
	 *
	 * @param string $key           Key.
	 * @param mixed  $default_value Returned when the key is missing.
	 * @return mixed
	 */
	public function get( string $key, $default_value = null );

	/**
	 * Writes a value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public function set( string $key, $value ): void;

	/**
	 * Deletes a value.
	 *
	 * @param string $key Key.
	 */
	public function delete( string $key ): void;
}
