<?php
/**
 * Common provider behaviour.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Provider;

use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * Header name from configuration, purge_all() = purge of the site tag.
 */
abstract class AbstractProvider implements Provider {

	/**
	 * Constructor.
	 *
	 * @param TagFormatter $formatter   Formatter (namespace).
	 * @param string       $header_name Header name.
	 */
	public function __construct( protected TagFormatter $formatter, protected string $header_name ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function header_name(): string {
		return $this->header_name;
	}

	/**
	 * {@inheritDoc}
	 */
	public function header_separator(): string {
		return ',';
	}

	/**
	 * {@inheritDoc}
	 */
	public function purge_all(): PurgeResult {
		return $this->purge( array( $this->formatter->site_tag() ) );
	}

	/**
	 * Rejects anything that is not a strict `<namespace>:<key>` tag.
	 *
	 * @param string[] $tags Tags.
	 * @throws \InvalidArgumentException On invalid tag or batch size.
	 */
	protected function assert_tags( array $tags ): void {
		if ( array() === $tags ) {
			throw new \InvalidArgumentException( 'Nothing to purge.' );
		}
		if ( count( $tags ) > $this->max_tags_per_purge() ) {
			throw new \InvalidArgumentException( 'Too many tags for one purge call.' );
		}
		foreach ( $tags as $tag ) {
			if ( ! is_string( $tag ) || ! TagFormatter::is_valid_tag( $tag ) ) {
				throw new \InvalidArgumentException( 'Invalid cache tag.' );
			}
		}
	}
}
