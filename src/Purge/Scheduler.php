<?php
/**
 * Deferred purge scheduling.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

/**
 * Hands keys over to a background runner (WP-Cron in production).
 */
interface Scheduler {

	/**
	 * Schedules keys for a later purge.
	 *
	 * @param string[] $keys    Keys.
	 * @param int      $attempt Attempt number the deferred run will be (0 = hand-off).
	 * @param int      $delay   Seconds from now.
	 */
	public function defer( array $keys, int $attempt, int $delay ): void;
}
