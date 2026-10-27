<?php
/**
 * Pending purges persisted between requests and processed by WP-Cron.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

use KamorionLabs\EdgeCacheTags\Support\Clock;
use KamorionLabs\EdgeCacheTags\Support\KeyValueStore;

/**
 * Stores pending keys in an option and schedules a single cron event.
 */
final class PendingPurges implements Scheduler {

	public const OPTION = 'edge_cache_tags_pending';
	public const HOOK   = 'edge_cache_tags_process_pending';

	/**
	 * Event scheduler: fn( int $timestamp ): void, replacing any earlier event.
	 *
	 * @var callable(int): void
	 */
	private $schedule_event;

	/**
	 * Constructor.
	 *
	 * @param KeyValueStore       $store          Store.
	 * @param Clock               $clock          Clock.
	 * @param callable(int): void $schedule_event Schedules HOOK at a timestamp.
	 */
	public function __construct( private KeyValueStore $store, private Clock $clock, callable $schedule_event ) {
		$this->schedule_event = $schedule_event;
	}

	/**
	 * Pending state.
	 *
	 * @return array{keys: string[], attempt: int, run_at: int}
	 */
	public function state(): array {
		$state = $this->store->get( self::OPTION, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		return array(
			'keys'    => isset( $state['keys'] ) && is_array( $state['keys'] ) ? array_values( array_map( 'strval', $state['keys'] ) ) : array(),
			'attempt' => isset( $state['attempt'] ) ? (int) $state['attempt'] : 0,
			'run_at'  => isset( $state['run_at'] ) ? (int) $state['run_at'] : 0,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $keys    Keys.
	 * @param int      $attempt Attempt.
	 * @param int      $delay   Delay.
	 */
	public function defer( array $keys, int $attempt, int $delay ): void {
		if ( array() === $keys ) {
			return;
		}
		$state  = $this->state();
		$run_at = $this->clock->now()->getTimestamp() + max( 0, $delay );
		if ( array() !== $state['keys'] && $state['run_at'] > 0 ) {
			$run_at = min( $run_at, $state['run_at'] );
		}
		$this->store->set(
			self::OPTION,
			array(
				'keys'    => array_values( array_unique( array_merge( $state['keys'], array_values( $keys ) ) ) ),
				'attempt' => max( $state['attempt'], $attempt ),
				'run_at'  => $run_at,
			)
		);
		call_user_func( $this->schedule_event, $run_at );
	}

	/**
	 * Processes pending keys (cron callback).
	 *
	 * @param Purger $purger Purger.
	 */
	public function process( Purger $purger ): ?PurgeOutcome {
		$state = $this->state();
		$this->store->delete( self::OPTION );
		if ( array() === $state['keys'] ) {
			return null;
		}
		$attempt = max( 1, $state['attempt'] );
		$outcome = $purger->purge( $state['keys'], 'cron' );
		if ( array() !== $outcome->retry_keys ) {
			if ( RetryPolicy::can_retry( $attempt ) ) {
				$this->defer( $outcome->retry_keys, $attempt + 1, RetryPolicy::delay( $attempt + 1 ) );
			} else {
				$purger->log()->record( 'cron', $purger->provider()->id(), $outcome->retry_keys, false, null, sprintf( 'Giving up after %d attempts.', $attempt ) );
			}
		}
		return $outcome;
	}
}
