<?php
/**
 * Provider that only logs (local development, unconfigured sites).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Provider;

use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * Emits tags and records purges without calling any CDN.
 */
final class NullProvider extends AbstractProvider {

	/**
	 * Purge calls received (inspection in tests and dry runs).
	 *
	 * @var array<int, string[]>
	 */
	public array $purged = array();

	/**
	 * Logger.
	 *
	 * @var callable(string): void|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param TagFormatter                $formatter   Formatter.
	 * @param string                      $header_name Header name.
	 * @param callable(string): void|null $logger     Optional logger.
	 * @param int                         $max_tags    Max tags per object to emulate.
	 */
	public function __construct( TagFormatter $formatter, string $header_name, ?callable $logger = null, private int $max_tags = 50 ) {
		parent::__construct( $formatter, $header_name );
		$this->logger = $logger;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'null';
	}

	/**
	 * {@inheritDoc}
	 */
	public function max_tags_per_object(): int {
		return $this->max_tags;
	}

	/**
	 * {@inheritDoc}
	 */
	public function max_tags_per_purge(): int {
		return 3000;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $tags Tags.
	 */
	public function purge( array $tags ): PurgeResult {
		$this->assert_tags( $tags );
		$this->purged[] = $tags;
		if ( null !== $this->logger ) {
			call_user_func( $this->logger, '[edge-cache-tags] null provider purge: ' . implode( ',', $tags ) );
		}
		return PurgeResult::ok( $tags, 'null-' . count( $this->purged ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function describe(): array {
		return array(
			'provider' => 'null',
			'note'     => 'Tags are emitted, purges are only logged.',
		);
	}
}
