<?php
/**
 * Shutdown flush, log, cron retries and admin bar.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Integration;

use KamorionLabs\EdgeCacheTags\Admin\AdminBar;
use KamorionLabs\EdgeCacheTags\Provider\Provider;
use KamorionLabs\EdgeCacheTags\Provider\PurgeResult;
use KamorionLabs\EdgeCacheTags\Purge\PendingPurges;
use KamorionLabs\EdgeCacheTags\Tests\Support\ScriptedProvider;

final class PurgeFlowTest extends TestCase {

	public function test_flush_purges_once_and_logs(): void {
		$post_id = self::factory()->post->create();
		$this->plugin()->on_shutdown();

		$this->assertCount( 1, $this->provider->purged );
		$this->assertContains( 'www-acme-example:post-' . $post_id, $this->provider->purged[0] );
		$entry = $this->plugin()->log()->entries()[0];
		$this->assertTrue( $entry['ok'] );
		$this->assertSame( 'shutdown', $entry['source'] );
		$this->assertSame( array(), $this->queued() );
	}

	public function test_failure_goes_to_cron_and_is_retried(): void {
		$scripted         = new ScriptedProvider( $this->plugin()->formatter() );
		$scripted->script = static fn( array $tags ) => PurgeResult::failed( $tags, 'HTTP 503', true );
		$filter           = static fn(): Provider => $scripted;
		add_filter( 'edge_cache_tags_provider', $filter, 20 );
		$this->plugin()->reset();

		$this->plugin()->queue()->add( array( 'post-1', 'home' ) );
		$this->plugin()->on_shutdown();

		$state = $this->plugin()->pending()->state();
		$this->assertSame( array( 'post-1', 'home' ), $state['keys'] );
		$this->assertSame( 1, $state['attempt'] );
		$this->assertNotFalse( wp_next_scheduled( PendingPurges::HOOK ) );

		$scripted->script = null;
		do_action( PendingPurges::HOOK );
		$this->assertSame( array(), $this->plugin()->pending()->state()['keys'] );
		$this->assertSame( array( 'www-acme-example:post-1', 'www-acme-example:home' ), end( $scripted->calls ) );

		remove_filter( 'edge_cache_tags_provider', $filter, 20 );
		wp_clear_scheduled_hook( PendingPurges::HOOK );
	}

	public function test_admin_bar_nodes_and_capability(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );

		$bar = new \WP_Admin_Bar();
		( new AdminBar( $this->plugin() ) )->menu( $bar );
		$this->assertNull( $bar->get_node( 'edge-cache-tags' ), 'anonymous users get nothing' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->plugin()->on_wp();
		$bar = new \WP_Admin_Bar();
		( new AdminBar( $this->plugin() ) )->menu( $bar );
		$page = $bar->get_node( 'edge-cache-tags-page' );
		$this->assertNotNull( $page );
		$this->assertStringContainsString( 'keys=post-' . $post_id, $page->href );
		$this->assertStringContainsString( '_wpnonce=', $page->href );
		$this->assertNotNull( $bar->get_node( 'edge-cache-tags-site' ) );

		$_GET['keys'] = 'post-' . $post_id . ',site,../*';
		$this->assertSame( array( 'post-' . $post_id, 'site' ), ( new AdminBar( $this->plugin() ) )->keys_for_request( 'page' ) );
		unset( $_GET['keys'] );
	}
}
