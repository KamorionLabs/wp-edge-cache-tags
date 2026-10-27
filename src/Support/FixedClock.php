<?php
/**
 * Fixed clock (tests).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Clock returning a configurable instant.
 */
final class FixedClock implements Clock {

	/**
	 * Current instant.
	 *
	 * @var \DateTimeImmutable
	 */
	private \DateTimeImmutable $now;

	/**
	 * Constructor.
	 *
	 * @param string $now Any date string parseable by DateTimeImmutable (UTC).
	 */
	public function __construct( string $now ) {
		$this->now = new \DateTimeImmutable( $now, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function now(): \DateTimeImmutable {
		return $this->now;
	}

	/**
	 * Moves the clock forward.
	 *
	 * @param int $seconds Seconds to add.
	 */
	public function advance( int $seconds ): void {
		$this->now = $this->now->modify( sprintf( '+%d seconds', $seconds ) );
	}
}
