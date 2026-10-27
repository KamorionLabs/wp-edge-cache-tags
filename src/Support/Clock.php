<?php
/**
 * Clock abstraction.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Support;

/**
 * Provides the current time (overridable in tests).
 */
interface Clock {

	/**
	 * Current time as a UTC immutable date.
	 */
	public function now(): \DateTimeImmutable;
}
