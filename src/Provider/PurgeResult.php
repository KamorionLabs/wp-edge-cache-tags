<?php
/**
 * Outcome of one provider purge call.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Provider;

/**
 * Success with an optional request id, or failure with an error message.
 */
final class PurgeResult {

	/**
	 * Constructor.
	 *
	 * @param bool     $success   Success flag.
	 * @param string[] $tags      Tags concerned.
	 * @param ?string  $id        Provider request id (CloudFront invalidation id).
	 * @param ?string  $error     Error message.
	 * @param bool     $retryable Whether retrying later may succeed.
	 */
	public function __construct(
		public readonly bool $success,
		public readonly array $tags,
		public readonly ?string $id = null,
		public readonly ?string $error = null,
		public readonly bool $retryable = false
	) {
	}

	/**
	 * Success factory.
	 *
	 * @param string[] $tags Tags.
	 * @param ?string  $id   Request id.
	 */
	public static function ok( array $tags, ?string $id = null ): self {
		return new self( true, $tags, $id );
	}

	/**
	 * Failure factory.
	 *
	 * @param string[] $tags      Tags.
	 * @param string   $error     Error.
	 * @param bool     $retryable Retryable flag.
	 */
	public static function failed( array $tags, string $error, bool $retryable ): self {
		return new self( false, $tags, null, $error, $retryable );
	}
}
