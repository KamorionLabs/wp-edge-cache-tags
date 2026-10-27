<?php
/**
 * Turns keys into provider purge calls.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

use KamorionLabs\EdgeCacheTags\Provider\Provider;
use KamorionLabs\EdgeCacheTags\Provider\PurgeResult;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * Normalizes, collapses, batches and logs purges.
 *
 * Guarantees: only `#<namespace>:<key>` tags reach the provider, never a
 * wildcard; a request containing `site` or more than max_purge_tags keys
 * becomes a single purge of the site tag.
 */
final class Purger {

	/**
	 * Constructor.
	 *
	 * @param Provider     $provider       Provider.
	 * @param TagFormatter $formatter      Formatter.
	 * @param PurgeLog     $log            Log.
	 * @param int          $max_purge_tags Overflow threshold.
	 */
	public function __construct(
		private Provider $provider,
		private TagFormatter $formatter,
		private PurgeLog $log,
		private int $max_purge_tags = 100
	) {
	}

	/**
	 * Provider in use.
	 */
	public function provider(): Provider {
		return $this->provider;
	}

	/**
	 * Normalizes keys: strips this site's namespace prefix, sanitizes, dedupes,
	 * collapses to `site` when present or above the overflow threshold.
	 *
	 * @param string[] $keys Keys (or full tags of this namespace).
	 * @return array{keys: string[], collapsed: bool}
	 */
	public function plan( array $keys ): array {
		$prefix     = $this->formatter->namespace() . ':';
		$normalized = array();
		foreach ( $keys as $key ) {
			$key = strtolower( trim( (string) $key ) );
			if ( str_starts_with( $key, $prefix ) ) {
				$key = substr( $key, strlen( $prefix ) );
			}
			$key = TagFormatter::sanitize_key( $key );
			if ( '' !== $key && null !== $this->formatter->tag( $key ) ) {
				$normalized[ $key ] = true;
			}
		}
		$normalized = array_map( 'strval', array_keys( $normalized ) );

		if ( array() === $normalized ) {
			return array(
				'keys'      => array(),
				'collapsed' => false,
			);
		}
		if ( in_array( TagFormatter::SITE_KEY, $normalized, true ) ) {
			return array(
				'keys'      => array( TagFormatter::SITE_KEY ),
				'collapsed' => count( $normalized ) > 1,
			);
		}
		if ( count( $normalized ) > $this->max_purge_tags ) {
			return array(
				'keys'      => array( TagFormatter::SITE_KEY ),
				'collapsed' => true,
			);
		}
		return array(
			'keys'      => $normalized,
			'collapsed' => false,
		);
	}

	/**
	 * Purges keys synchronously.
	 *
	 * @param string[] $keys   Keys.
	 * @param string   $source Origin for the log.
	 */
	public function purge( array $keys, string $source ): PurgeOutcome {
		$plan = $this->plan( $keys );
		$tags = $this->formatter->tags( $plan['keys'] );
		if ( array() === $tags ) {
			return new PurgeOutcome( array(), array(), array(), false );
		}

		$results    = array();
		$retry_keys = array();
		$batch_size = max( 1, $this->provider->max_tags_per_purge() );

		foreach ( array_chunk( $tags, $batch_size ) as $batch ) {
			try {
				$result = $this->provider->purge( $batch );
			} catch ( \Throwable $e ) {
				$result = PurgeResult::failed( $batch, get_class( $e ) . ': ' . $e->getMessage(), false );
			}
			$results[] = $result;
			$this->log->record( $source, $this->provider->id(), $batch, $result->success, $result->id, $result->error );
			if ( ! $result->success && $result->retryable ) {
				foreach ( $batch as $tag ) {
					$retry_keys[] = substr( $tag, strlen( $this->formatter->namespace() ) + 1 );
				}
			}
		}

		return new PurgeOutcome( $tags, $results, $retry_keys, $plan['collapsed'] );
	}

	/**
	 * Log accessor.
	 */
	public function log(): PurgeLog {
		return $this->log;
	}
}
