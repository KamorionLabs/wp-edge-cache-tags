<?php
/**
 * Environment backed by real constants and process environment.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Reads constants (wp-config.php) first, then getenv(), $_SERVER and $_ENV.
 */
final class SystemEnvironment implements Environment {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name Constant name.
	 */
	public function constant( string $name ): ?string {
		if ( ! defined( $name ) ) {
			return null;
		}
		$value = constant( $name );
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		return '' === $value ? null : $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name Variable name.
	 */
	public function env( string $name ): ?string {
		$value = getenv( $name );
		if ( false === $value || '' === $value ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- environment values, never output.
			$value = $_SERVER[ $name ] ?? ( $_ENV[ $name ] ?? null );
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		return '' === $value ? null : $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name Setting name.
	 */
	public function setting( string $name ): ?string {
		return $this->constant( $name ) ?? $this->env( $name );
	}
}
