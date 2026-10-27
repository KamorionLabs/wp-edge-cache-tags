<?php
/**
 * Provider returning scripted results.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Support;

use KamorionLabs\EdgeCacheTags\Provider\AbstractProvider;
use KamorionLabs\EdgeCacheTags\Provider\PurgeResult;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

final class ScriptedProvider extends AbstractProvider {

	/**
	 * @var array<int, string[]>
	 */
	public array $calls = array();

	/**
	 * @var callable(string[]): PurgeResult|null
	 */
	public $script = null;

	public function __construct( TagFormatter $formatter, private int $batch = 3000 ) {
		parent::__construct( $formatter, 'x-cache-tags' );
	}

	public function id(): string {
		return 'scripted';
	}

	public function max_tags_per_object(): int {
		return 50;
	}

	public function max_tags_per_purge(): int {
		return $this->batch;
	}

	public function purge( array $tags ): PurgeResult {
		$this->assert_tags( $tags );
		$this->calls[] = $tags;
		return null === $this->script ? PurgeResult::ok( $tags, 'I' . count( $this->calls ) ) : ( $this->script )( $tags );
	}

	public function describe(): array {
		return array( 'provider' => 'scripted' );
	}
}
