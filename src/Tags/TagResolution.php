<?php
/**
 * Result of fitting a tag set into provider limits.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Final tags for a response.
 */
final class TagResolution {

	/**
	 * Constructor.
	 *
	 * @param string[] $tags     Full tags to emit.
	 * @param string[] $keys     Keys (without namespace) to emit.
	 * @param bool     $degraded Whether fine-grained keys were replaced by coarse ones.
	 * @param string[] $dropped  Keys that did not make it.
	 * @param ?string  $primary  Most specific key identifying the page (used by "purge this page").
	 */
	public function __construct(
		public readonly array $tags,
		public readonly array $keys,
		public readonly bool $degraded = false,
		public readonly array $dropped = array(),
		public readonly ?string $primary = null
	) {
	}

	/**
	 * Header value with the provider separator.
	 *
	 * @param string $separator Separator.
	 */
	public function header_value( string $separator = ',' ): string {
		return implode( $separator, $this->tags );
	}

	/**
	 * Keys to purge to invalidate exactly this page with the least collateral damage.
	 *
	 * @return string[]
	 */
	public function page_purge_keys(): array {
		if ( null !== $this->primary && in_array( $this->primary, $this->keys, true ) ) {
			return array( $this->primary );
		}
		return array_values( array_diff( $this->keys, array( TagFormatter::SITE_KEY ) ) );
	}
}
