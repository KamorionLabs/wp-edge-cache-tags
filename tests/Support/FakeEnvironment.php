<?php
/**
 * Array-backed environment.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Support;

use KamorionLabs\EdgeCacheTags\Support\Environment;

final class FakeEnvironment implements Environment {

	/**
	 * @param array<string, string> $constants Constants.
	 * @param array<string, string> $env       Environment variables.
	 */
	public function __construct( public array $constants = array(), public array $env = array() ) {
	}

	public function constant( string $name ): ?string {
		return isset( $this->constants[ $name ] ) && '' !== $this->constants[ $name ] ? $this->constants[ $name ] : null;
	}

	public function env( string $name ): ?string {
		return isset( $this->env[ $name ] ) && '' !== $this->env[ $name ] ? $this->env[ $name ] : null;
	}

	public function setting( string $name ): ?string {
		return $this->constant( $name ) ?? $this->env( $name );
	}
}
