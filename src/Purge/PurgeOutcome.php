<?php
/**
 * Outcome of a purge request (possibly several provider calls).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

use KamorionLabs\EdgeCacheTags\Provider\PurgeResult;

/**
 * Aggregated batch results.
 */
final class PurgeOutcome {

	/**
	 * Constructor.
	 *
	 * @param string[]      $tags       Tags actually requested.
	 * @param PurgeResult[] $results    One result per batch.
	 * @param string[]      $retry_keys Keys of retryable failed batches.
	 * @param bool          $collapsed  Whether the request was collapsed to the site tag.
	 */
	public function __construct(
		public readonly array $tags,
		public readonly array $results,
		public readonly array $retry_keys,
		public readonly bool $collapsed
	) {
	}

	/**
	 * Whether every batch succeeded.
	 */
	public function success(): bool {
		foreach ( $this->results as $result ) {
			if ( ! $result->success ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Provider request ids.
	 *
	 * @return string[]
	 */
	public function ids(): array {
		$ids = array();
		foreach ( $this->results as $result ) {
			if ( null !== $result->id ) {
				$ids[] = $result->id;
			}
		}
		return $ids;
	}

	/**
	 * Error messages.
	 *
	 * @return string[]
	 */
	public function errors(): array {
		$errors = array();
		foreach ( $this->results as $result ) {
			if ( null !== $result->error ) {
				$errors[] = $result->error;
			}
		}
		return $errors;
	}
}
