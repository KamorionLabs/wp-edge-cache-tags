<?php
/**
 * Base integration test case.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Integration;

use KamorionLabs\EdgeCacheTags\Plugin;
use KamorionLabs\EdgeCacheTags\Provider\NullProvider;
use KamorionLabs\EdgeCacheTags\Provider\Provider;

abstract class TestCase extends \WP_UnitTestCase {

	protected NullProvider $provider;

	public function set_up(): void {
		parent::set_up();
		$this->provider = new NullProvider( edge_cache_tags()->formatter(), 'x-cache-tags' );
		add_filter( 'edge_cache_tags_provider', array( $this, 'provider_filter' ) );
		edge_cache_tags()->reset();
		delete_option( 'edge_cache_tags_log' );
		delete_option( 'edge_cache_tags_pending' );
	}

	public function tear_down(): void {
		edge_cache_tags()->queue()->clear();
		remove_filter( 'edge_cache_tags_provider', array( $this, 'provider_filter' ) );
		edge_cache_tags()->reset();
		parent::tear_down();
	}

	public function provider_filter(): Provider {
		return $this->provider;
	}

	protected function plugin(): Plugin {
		return edge_cache_tags();
	}

	/**
	 * Keys of the main query after go_to().
	 *
	 * @return string[]
	 */
	protected function page_keys( string $url ): array {
		$this->go_to( $url );
		return $this->plugin()->emitter()->resolve_query( $GLOBALS['wp_query'] )->keys;
	}

	/**
	 * @return string[]
	 */
	protected function queued(): array {
		return $this->plugin()->queue()->keys();
	}
}
