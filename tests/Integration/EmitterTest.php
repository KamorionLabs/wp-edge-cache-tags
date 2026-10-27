<?php
/**
 * Header emission for pages and REST responses.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Integration;

use KamorionLabs\EdgeCacheTags\Tags\Emitter;
use KamorionLabs\EdgeCacheTags\Tags\QueryTagGenerator;
use KamorionLabs\EdgeCacheTags\Tags\RequestPolicy;

final class EmitterTest extends TestCase {

	/**
	 * @var string[]
	 */
	private array $sent = array();

	private function emitter(): Emitter {
		return new Emitter(
			$this->plugin()->provider(),
			$this->plugin()->formatter(),
			new QueryTagGenerator(),
			$this->plugin()->rest_collector(),
			new RequestPolicy(),
			4000,
			function ( string $line ): void {
				$this->sent[] = $line;
			}
		);
	}

	public function test_anonymous_page_gets_header(): void {
		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );
		$emitter = $this->emitter();
		$emitter->emit( $emitter->resolve_query( $GLOBALS['wp_query'] ) );
		$this->assertSame( array( 'x-cache-tags: www-acme-example:site,www-acme-example:post-' . $post_id ), $this->sent );
	}

	public function test_policy_skips_logged_in_previews_and_protected_posts(): void {
		$policy  = new RequestPolicy();
		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );
		$this->assertTrue( $policy->should_tag_page( $GLOBALS['wp_query'] ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( $policy->should_tag_page( $GLOBALS['wp_query'] ) );
		wp_set_current_user( 0 );

		$protected = self::factory()->post->create( array( 'post_password' => 'secret' ) );
		$this->go_to( get_permalink( $protected ) );
		$this->assertFalse( $policy->should_tag_page( $GLOBALS['wp_query'] ) );

		set_current_screen( 'dashboard' );
		$this->assertFalse( $policy->should_tag_page( $GLOBALS['wp_query'] ) );
		set_current_screen( 'front' );

		$this->assertTrue( RequestPolicy::has_no_cache_header( array( 'Cache-Control: no-cache, must-revalidate, max-age=0' ) ) );
		$this->assertTrue( RequestPolicy::has_no_cache_header( array( 'cache-control: private' ) ) );
		$this->assertFalse( RequestPolicy::has_no_cache_header( array( 'Cache-Control: public, max-age=300' ) ) );
	}

	private function rest_get( string $route ): \WP_REST_Response {
		$request  = new \WP_REST_Request( 'GET', $route );
		$server   = rest_get_server();
		$response = $server->dispatch( $request );
		return apply_filters( 'rest_post_dispatch', rest_ensure_response( $response ), $server, $request );
	}

	public function test_rest_single_and_collection(): void {
		$post_id = self::factory()->post->create();

		$single = $this->rest_get( '/wp/v2/posts/' . $post_id );
		$this->assertSame(
			'www-acme-example:site,www-acme-example:rest,www-acme-example:post-' . $post_id,
			$single->get_headers()['x-cache-tags']
		);

		$collection = $this->rest_get( '/wp/v2/posts' );
		$tags       = explode( ',', $collection->get_headers()['x-cache-tags'] );
		$this->assertContains( 'www-acme-example:archive-post', $tags );
		$this->assertContains( 'www-acme-example:post-' . $post_id, $tags );

		$categories = $this->rest_get( '/wp/v2/categories' );
		$this->assertStringContainsString( 'www-acme-example:taxonomy-category', $categories->get_headers()['x-cache-tags'] );
	}

	public function test_rest_logged_in_is_not_tagged(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->rest_get( '/wp/v2/posts' );
		$this->assertArrayNotHasKey( 'x-cache-tags', $response->get_headers() );
	}
}
