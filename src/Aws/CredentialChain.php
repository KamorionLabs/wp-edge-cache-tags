<?php
/**
 * Ordered AWS credential provider chain with caching.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

use KamorionLabs\EdgeCacheTags\Support\Clock;

/**
 * Resolves credentials from the first configured source, caching temporary ones.
 */
final class CredentialChain {

	public const CACHE_KEY = 'edge_cache_tags_aws_credentials';

	/**
	 * Refresh temporary credentials this many seconds before they expire.
	 */
	public const REFRESH_MARGIN = 300;

	/**
	 * Per-instance memoized credentials.
	 *
	 * @var Credentials|null
	 */
	private ?Credentials $memo = null;

	/**
	 * Constructor.
	 *
	 * @param CredentialSource[] $sources Ordered sources.
	 * @param CredentialCache    $cache   Cache for temporary credentials.
	 * @param Clock              $clock   Clock.
	 */
	public function __construct(
		private array $sources,
		private CredentialCache $cache,
		private Clock $clock
	) {
	}

	/**
	 * First configured source (no network access), or null.
	 */
	public function detect(): ?CredentialSource {
		foreach ( $this->sources as $source ) {
			if ( $source->is_configured() ) {
				return $source;
			}
		}
		return null;
	}

	/**
	 * Names of all sources in order.
	 *
	 * @return string[]
	 */
	public function source_names(): array {
		return array_map(
			static function ( CredentialSource $source ): string {
				return $source->name();
			},
			$this->sources
		);
	}

	/**
	 * Resolves credentials.
	 *
	 * @throws CredentialsException When no source is configured or the configured source fails.
	 */
	public function resolve(): Credentials {
		$now = $this->clock->now()->getTimestamp();

		if ( null !== $this->memo && ! $this->memo->expires_within( $now, self::REFRESH_MARGIN ) ) {
			return $this->memo;
		}

		$cached = Credentials::from_array( $this->cache->get( self::CACHE_KEY ) );
		if ( null !== $cached && ! $cached->expires_within( $now, self::REFRESH_MARGIN ) ) {
			$this->memo = $cached;
			return $cached;
		}

		$source = $this->detect();
		if ( null === $source ) {
			throw new CredentialsException( 'No AWS credentials source is configured (tried: ' . implode( ', ', $this->source_names() ) . ').' );
		}

		$credentials = $source->resolve();
		$this->memo  = $credentials;

		if ( null !== $credentials->expires_at ) {
			$ttl = $credentials->expires_at - self::REFRESH_MARGIN - $now;
			if ( $ttl > 0 ) {
				$this->cache->set( self::CACHE_KEY, $credentials->to_array(), $ttl );
			}
		}

		return $credentials;
	}

	/**
	 * Forgets memoized and cached credentials (e.g. after an ExpiredToken error).
	 */
	public function forget(): void {
		$this->memo = null;
		$this->cache->delete( self::CACHE_KEY );
	}
}
