<?php
/**
 * Tags generated for real WordPress queries.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Integration;

final class QueryTagsTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function test_namespace_from_home_url(): void {
		$this->assertSame( 'www-acme-example', $this->plugin()->formatter()->namespace() );
	}

	public function test_single_post(): void {
		$category = self::factory()->category->create();
		$post_id  = self::factory()->post->create( array( 'post_category' => array( $category ) ) );

		$this->go_to( get_permalink( $post_id ) );
		$resolution = $this->plugin()->emitter()->resolve_query( $GLOBALS['wp_query'] );

		$this->assertSame( array( 'site', 'post-' . $post_id ), $resolution->keys );
		$this->assertSame( 'post-' . $post_id, $resolution->primary );
		$this->assertSame( 'www-acme-example:site,www-acme-example:post-' . $post_id, $resolution->header_value() );
		$this->assertSame( $resolution->keys, $this->plugin()->emitter()->last_resolution()?->keys, 'the wp action computed the same tags' );
	}

	public function test_blog_home_lists_posts(): void {
		$ids  = self::factory()->post->create_many( 3 );
		$keys = $this->page_keys( home_url( '/' ) );
		foreach ( array( 'site', 'front', 'home', 'archive-post' ) as $key ) {
			$this->assertContains( $key, $keys );
		}
		foreach ( $ids as $id ) {
			$this->assertContains( 'post-' . $id, $keys );
		}
	}

	public function test_category_archive(): void {
		$category = self::factory()->category->create( array( 'slug' => 'news' ) );
		$post_id  = self::factory()->post->create( array( 'post_category' => array( $category ) ) );
		$this->go_to( get_category_link( $category ) );
		$resolution = $this->plugin()->emitter()->resolve_query( $GLOBALS['wp_query'] );
		$this->assertSame( 'term-' . $category, $resolution->primary );
		$this->assertContains( 'post-' . $post_id, $resolution->keys );
		$this->assertNotContains( 'home', $resolution->keys );
	}

	public function test_author_search_feed_and_404(): void {
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $author,
				'post_title'  => 'Findable unicorn',
			)
		);

		$this->assertContains( 'author-' . $author, $this->page_keys( get_author_posts_url( $author ) ) );

		$search = $this->page_keys( home_url( '/?s=unicorn' ) );
		$this->assertContains( 'search', $search );
		$this->assertContains( 'post-' . $post_id, $search );

		$this->assertContains( 'feed', $this->page_keys( get_feed_link() ) );

		$this->assertSame( array( 'site', '404' ), $this->page_keys( home_url( '/does-not-exist-at-all/' ) ) );
	}

	public function test_static_front_page_and_posts_page(): void {
		$front = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Welcome',
			)
		);
		$blog  = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Blog',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $blog );

		$keys = $this->page_keys( home_url( '/' ) );
		$this->assertContains( 'front', $keys );
		$this->assertContains( 'post-' . $front, $keys );

		$keys = $this->page_keys( get_permalink( $blog ) );
		$this->assertContains( 'home', $keys );
		$this->assertContains( 'post-' . $blog, $keys );
		$this->assertNotContains( 'front', $keys );
	}

	public function test_custom_post_type_archive(): void {
		register_post_type(
			'product',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);
		flush_rewrite_rules();
		$id   = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$keys = $this->page_keys( get_post_type_archive_link( 'product' ) );
		$this->assertContains( 'archive-product', $keys );
		$this->assertContains( 'post-' . $id, $keys );
		unregister_post_type( 'product' );
	}

	public function test_large_listing_falls_back_to_archive_tag(): void {
		self::factory()->post->create_many( 60 );
		update_option( 'posts_per_page', 60 );
		$degraded = array();
		add_action(
			'edge_cache_tags_degraded',
			static function ( $resolution ) use ( &$degraded ) {
				$degraded[] = $resolution;
			}
		);

		$this->go_to( home_url( '/' ) );
		$resolution = $this->plugin()->emitter()->resolve_query( $GLOBALS['wp_query'] );

		$this->assertTrue( $resolution->degraded );
		$this->assertLessThanOrEqual( 50, count( $resolution->tags ) );
		$this->assertContains( 'archive-post', $resolution->keys );
		$this->assertCount( 0, preg_grep( '/^post-\d+$/', $resolution->keys ) );
		$this->assertNotEmpty( $degraded );
	}

	public function test_url_resolver_matches_main_query(): void {
		$post_id = self::factory()->post->create( array( 'post_name' => 'resolved-post' ) );
		$query   = $this->plugin()->url_resolver()->resolve( get_permalink( $post_id ) );
		$this->assertSame( array( 'site', 'post-' . $post_id ), $this->plugin()->emitter()->resolve_query( $query )->keys );

		$query = $this->plugin()->url_resolver()->resolve( '/no-such-page-here/' );
		$this->assertTrue( $query->is_404() );

		foreach ( array( 'https://other.example/', rest_url( 'wp/v2/posts' ), home_url( '/?rest_route=/wp/v2/posts' ) ) as $rejected ) {
			try {
				$this->plugin()->url_resolver()->resolve( $rejected );
				$this->fail( 'Accepted ' . $rejected );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertNotEmpty( $e->getMessage() );
			}
		}
	}
}
