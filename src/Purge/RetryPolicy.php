<?php
/**
 * Exponential backoff for failed purges.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

/**
 * 60s, 120s, 240s, 480s, 960s then give up.
 */
final class RetryPolicy {

	public const MAX_ATTEMPTS = 5;
	public const BASE_DELAY   = 60;
	public const MAX_DELAY    = 3600;

	/**
	 * Delay before the given attempt (1-based). Attempt 0 means "hand-off, run ASAP".
	 *
	 * @param int $attempt Attempt number.
	 */
	public static function delay( int $attempt ): int {
		if ( $attempt <= 0 ) {
			return 0;
		}
		return (int) min( self::MAX_DELAY, self::BASE_DELAY * ( 2 ** ( $attempt - 1 ) ) );
	}

	/**
	 * Whether another attempt is allowed after the given one.
	 *
	 * @param int $attempt Attempt just made.
	 */
	public static function can_retry( int $attempt ): bool {
		return $attempt < self::MAX_ATTEMPTS;
	}
}
