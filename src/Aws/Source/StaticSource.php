<?php
/**
 * Static credentials from constants or environment variables.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws\Source;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\CredentialSource;
use KamorionLabs\EdgeCacheTags\Support\Environment;

/**
 * Reads an access key / secret / optional session token triple.
 */
final class StaticSource implements CredentialSource {

	/**
	 * Constructor.
	 *
	 * @param Environment $env         Environment.
	 * @param string      $name        Source name.
	 * @param string      $key_name    Access key id variable.
	 * @param string      $secret_name Secret variable.
	 * @param string      $token_name  Session token variable.
	 * @param bool        $constants   Read PHP constants (true) or environment variables (false).
	 */
	public function __construct(
		private Environment $env,
		private string $name,
		private string $key_name,
		private string $secret_name,
		private string $token_name,
		private bool $constants
	) {
	}

	/**
	 * Constants defined in wp-config.php.
	 *
	 * @param Environment $env Environment.
	 */
	public static function constants( Environment $env ): self {
		return new self( $env, 'constants', 'EDGE_CACHE_TAGS_AWS_ACCESS_KEY_ID', 'EDGE_CACHE_TAGS_AWS_SECRET_ACCESS_KEY', 'EDGE_CACHE_TAGS_AWS_SESSION_TOKEN', true );
	}

	/**
	 * Standard AWS environment variables.
	 *
	 * @param Environment $env Environment.
	 */
	public static function environment( Environment $env ): self {
		return new self( $env, 'env', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_SESSION_TOKEN', false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Reads one value.
	 *
	 * @param string $name Variable name.
	 */
	private function read( string $name ): ?string {
		return $this->constants ? $this->env->constant( $name ) : $this->env->env( $name );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return null !== $this->read( $this->key_name ) || null !== $this->read( $this->secret_name );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws CredentialsException When only half of the pair is set.
	 */
	public function resolve(): Credentials {
		$key    = $this->read( $this->key_name );
		$secret = $this->read( $this->secret_name );
		if ( null === $key || null === $secret ) {
			throw new CredentialsException( sprintf( 'Both %s and %s must be set.', $this->key_name, $this->secret_name ) );
		}
		return new Credentials( $key, $secret, $this->read( $this->token_name ), null, $this->name );
	}
}
