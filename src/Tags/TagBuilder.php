<?php
/**
 * Collects keys for a response and fits them into provider limits.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Essential keys are always kept; detail keys (e.g. each post of a listing)
 * are replaced by their coarse fallback keys when the set does not fit,
 * so a listing never silently loses its purge coverage.
 */
final class TagBuilder {

	/**
	 * Essential keys.
	 *
	 * @var array<string, true>
	 */
	private array $essential = array( TagFormatter::SITE_KEY => true );

	/**
	 * Detail keys.
	 *
	 * @var array<string, true>
	 */
	private array $detail = array();

	/**
	 * Coarse keys replacing details on overflow.
	 *
	 * @var array<string, true>
	 */
	private array $fallback = array();

	/**
	 * Primary key.
	 *
	 * @var string|null
	 */
	private ?string $primary = null;

	/**
	 * Adds an essential key.
	 *
	 * @param string $key Key.
	 */
	public function add( string $key ): self {
		$key = TagFormatter::sanitize_key( $key );
		if ( '' !== $key ) {
			$this->essential[ $key ] = true;
		}
		return $this;
	}

	/**
	 * Adds a detail key and the coarse key that covers it.
	 *
	 * @param string  $key      Detail key.
	 * @param ?string $fallback Coarse key covering the same purge events.
	 */
	public function add_detail( string $key, ?string $fallback = null ): self {
		$key = TagFormatter::sanitize_key( $key );
		if ( '' !== $key ) {
			$this->detail[ $key ] = true;
		}
		if ( null !== $fallback ) {
			$this->add_fallback( $fallback );
		}
		return $this;
	}

	/**
	 * Adds a coarse key used only on overflow.
	 *
	 * @param string $key Key.
	 */
	public function add_fallback( string $key ): self {
		$key = TagFormatter::sanitize_key( $key );
		if ( '' !== $key ) {
			$this->fallback[ $key ] = true;
		}
		return $this;
	}

	/**
	 * Sets the most specific key of the page (and makes it essential).
	 *
	 * @param string $key Key.
	 */
	public function set_primary( string $key ): self {
		$key = TagFormatter::sanitize_key( $key );
		if ( '' !== $key ) {
			$this->primary           = $key;
			$this->essential[ $key ] = true;
		}
		return $this;
	}

	/**
	 * Primary key, if any.
	 */
	public function primary(): ?string {
		return $this->primary;
	}

	/**
	 * All keys before limits.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array_map( 'strval', array_keys( $this->essential + $this->detail ) );
	}

	/**
	 * Essential keys.
	 *
	 * @return string[]
	 */
	public function essential_keys(): array {
		return array_map( 'strval', array_keys( $this->essential ) );
	}

	/**
	 * Fits keys into a tag count and header byte budget.
	 *
	 * @param TagFormatter $formatter Formatter.
	 * @param int          $max_count Max tags per cached object.
	 * @param int          $max_bytes Max header value length.
	 * @param string       $separator Header separator.
	 */
	public function resolve( TagFormatter $formatter, int $max_count, int $max_bytes, string $separator = ',' ): TagResolution {
		$all = $this->keys();
		if ( self::fits( $formatter, $all, $max_count, $max_bytes, $separator ) ) {
			return $this->resolution( $formatter, $all, false, array() );
		}

		$coarse = array_map( 'strval', array_keys( $this->essential + $this->fallback ) );
		if ( self::fits( $formatter, $coarse, $max_count, $max_bytes, $separator ) ) {
			return $this->resolution( $formatter, $coarse, true, array_values( array_diff( $all, $coarse ) ) );
		}

		// Last resort: keep keys in priority order (site first) while they fit.
		$kept = array();
		foreach ( $coarse as $key ) {
			$candidate = array_merge( $kept, array( $key ) );
			if ( self::fits( $formatter, $candidate, $max_count, $max_bytes, $separator ) ) {
				$kept = $candidate;
			}
		}
		if ( array() === $kept ) {
			$kept = array( TagFormatter::SITE_KEY );
		}
		$dropped = array_values( array_diff( array_unique( array_merge( $all, $coarse ) ), $kept ) );
		return $this->resolution( $formatter, $kept, true, $dropped );
	}

	/**
	 * Builds the resolution object.
	 *
	 * @param TagFormatter $formatter Formatter.
	 * @param string[]     $keys      Kept keys.
	 * @param bool         $degraded  Degraded flag.
	 * @param string[]     $dropped   Dropped keys.
	 */
	private function resolution( TagFormatter $formatter, array $keys, bool $degraded, array $dropped ): TagResolution {
		$kept_keys = array();
		$tags      = array();
		foreach ( $keys as $key ) {
			$tag = $formatter->tag( $key );
			if ( null !== $tag ) {
				$tags[]      = $tag;
				$kept_keys[] = $key;
			}
		}
		return new TagResolution( $tags, $kept_keys, $degraded, $dropped, $this->primary );
	}

	/**
	 * Whether keys fit the limits once formatted.
	 *
	 * @param TagFormatter $formatter Formatter.
	 * @param string[]     $keys      Keys.
	 * @param int          $max_count Max count.
	 * @param int          $max_bytes Max bytes.
	 * @param string       $separator Separator.
	 */
	private static function fits( TagFormatter $formatter, array $keys, int $max_count, int $max_bytes, string $separator ): bool {
		$tags = $formatter->tags( $keys );
		return count( $tags ) <= $max_count && strlen( implode( $separator, $tags ) ) <= $max_bytes;
	}
}
