<?php
/**
 * Scheduler recording deferrals.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Support;

use KamorionLabs\EdgeCacheTags\Purge\Scheduler;

final class RecordingScheduler implements Scheduler {

	/**
	 * @var array<int, array{keys: string[], attempt: int, delay: int}>
	 */
	public array $deferred = array();

	public function defer( array $keys, int $attempt, int $delay ): void {
		$this->deferred[] = compact( 'keys', 'attempt', 'delay' );
	}
}
