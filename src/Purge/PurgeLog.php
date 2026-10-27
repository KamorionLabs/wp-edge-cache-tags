<?php
/**
 * Capped log of recent purges.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

use KamorionLabs\EdgeCacheTags\Support\Clock;
use KamorionLabs\EdgeCacheTags\Support\KeyValueStore;

/**
 * Keeps the last N purge attempts in a non-autoloaded option.
 */
final class PurgeLog {

	public const OPTION = 'edge_cache_tags_log';

	private const MAX_TAGS_PER_ENTRY = 100;

	/**
	 * Constructor.
	 *
	 * @param KeyValueStore $store Store.
	 * @param Clock         $clock Clock.
	 * @param int           $size  Entries kept.
	 */
	public function __construct( private KeyValueStore $store, private Clock $clock, private int $size = 50 ) {
	}

	/**
	 * Records an entry.
	 *
	 * @param string   $source   Origin (shutdown, cron, cli, admin-bar).
	 * @param string   $provider Provider id.
	 * @param string[] $tags     Tags.
	 * @param bool     $ok       Success.
	 * @param ?string  $id       Provider request id.
	 * @param ?string  $error    Error message.
	 */
	public function record( string $source, string $provider, array $tags, bool $ok, ?string $id, ?string $error ): void {
		$entries = $this->entries();
		array_unshift(
			$entries,
			array(
				'time'     => $this->clock->now()->getTimestamp(),
				'source'   => $source,
				'provider' => $provider,
				'tags'     => array_slice( array_values( $tags ), 0, self::MAX_TAGS_PER_ENTRY ),
				'count'    => count( $tags ),
				'ok'       => $ok,
				'id'       => $id,
				'error'    => null === $error ? null : substr( $error, 0, 500 ),
			)
		);
		$this->store->set( self::OPTION, array_slice( $entries, 0, max( 1, $this->size ) ) );
	}

	/**
	 * Entries, newest first.
	 *
	 * @return array<int, array{time: int, source: string, provider: string, tags: string[], count: int, ok: bool, id: ?string, error: ?string}>
	 */
	public function entries(): array {
		$entries = $this->store->get( self::OPTION, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Clears the log.
	 */
	public function clear(): void {
		$this->store->delete( self::OPTION );
	}
}
