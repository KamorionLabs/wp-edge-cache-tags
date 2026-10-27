<?php
/**
 * Read access to configuration constants and environment variables.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Abstraction over constants and environment variables (mockable in tests).
 */
interface Environment {

	/**
	 * Returns the value of a PHP constant, or null when undefined or not scalar.
	 *
	 * @param string $name Constant name.
	 */
	public function constant( string $name ): ?string;

	/**
	 * Returns the value of an environment variable, or null when unset or empty.
	 *
	 * @param string $name Variable name.
	 */
	public function env( string $name ): ?string;

	/**
	 * Returns the constant if defined, otherwise the environment variable.
	 *
	 * @param string $name Setting name.
	 */
	public function setting( string $name ): ?string;
}
