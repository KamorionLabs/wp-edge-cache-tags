<?php
/**
 * Request-scoped purge queue flushed once at shutdown.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

/**
 * Collects and deduplicates keys during a request.
 */
final class PurgeQueue {

	/**
	 * Queued keys.
	 *
	 * @var array<string, true>
	 */
	private array $keys = array();

	/**
	 * Returns seconds elapsed since the request started.
	 *
	 * @var callable(): float
	 */
	private $elapsed;

	/**
	 * Constructor.
	 *
	 * @param Purger            $purger      Purger.
	 * @param Scheduler         $scheduler   Scheduler for hand-off and retries.
	 * @param callable(): float $elapsed     Elapsed seconds provider.
	 * @param float             $max_seconds Above this request duration, hand off to cron instead of calling the CDN.
	 */
	public function __construct( private Purger $purger, private Scheduler $scheduler, callable $elapsed, private float $max_seconds = 20.0 ) {
		$this->elapsed = $elapsed;
	}

	/**
	 * Queues keys.
	 *
	 * @param string|string[] $keys Keys.
	 */
	public function add( $keys ): void {
		foreach ( (array) $keys as $key ) {
			$key = (string) $key;
			if ( '' !== $key ) {
				$this->keys[ $key ] = true;
			}
		}
	}

	/**
	 * Queued keys.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array_map( 'strval', array_keys( $this->keys ) );
	}

	/**
	 * Drops queued keys.
	 */
	public function clear(): void {
		$this->keys = array();
	}

	/**
	 * Flushes the queue: one purge call (or cron hand-off), retries scheduled on failure.
	 */
	public function flush(): ?PurgeOutcome {
		if ( array() === $this->keys ) {
			return null;
		}
		$keys = $this->keys();
		$this->clear();

		if ( call_user_func( $this->elapsed ) > $this->max_seconds ) {
			$planned = $this->purger->plan( $keys )['keys'];
			if ( array() !== $planned ) {
				$this->scheduler->defer( $planned, 0, 0 );
			}
			return null;
		}

		$outcome = $this->purger->purge( $keys, 'shutdown' );
		if ( array() !== $outcome->retry_keys ) {
			$this->scheduler->defer( $outcome->retry_keys, 1, RetryPolicy::delay( 1 ) );
		}
		return $outcome;
	}
}
