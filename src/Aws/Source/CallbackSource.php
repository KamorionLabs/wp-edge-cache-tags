<?php
/**
 * Credentials supplied by a callback (WordPress filter).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws\Source;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\CredentialSource;

/**
 * Wraps a callable returning Credentials|null.
 */
final class CallbackSource implements CredentialSource {

	/**
	 * Memoized callback result.
	 *
	 * @var Credentials|null|false False when not evaluated yet.
	 */
	private $result = false;

	/**
	 * Constructor.
	 *
	 * @param callable(): ?Credentials $callback Callback.
	 * @param string                   $name     Source name.
	 */
	public function __construct( private $callback, private string $name = 'filter' ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Evaluates the callback once.
	 */
	private function evaluate(): ?Credentials {
		if ( false === $this->result ) {
			$value        = call_user_func( $this->callback );
			$this->result = $value instanceof Credentials ? $value : null;
		}
		return $this->result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return null !== $this->evaluate();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws CredentialsException When the callback returned nothing.
	 */
	public function resolve(): Credentials {
		$credentials = $this->evaluate();
		if ( null === $credentials ) {
			throw new CredentialsException( 'Credentials filter returned nothing.' );
		}
		return $credentials;
	}
}
