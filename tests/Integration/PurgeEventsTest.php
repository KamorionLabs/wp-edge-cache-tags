<?php
/**
 * Content events queue the right keys.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Integration;

final class PurgeEventsTest extends TestCase {

	public function test_publish_queues_post_terms_author_and_listings(): void {
		$author   = self::factory()->user->create( array( 'role' => 'author' ) );
		$category = self::factory()->category->create();
		$post_id  = self::factory()->post->create(
			array(
				'post_author'   => $author,
				'post_category' => array( $category ),
			)
		);
		$queued   = $this->queued();
		foreach ( array( 'post-' . $post_id, 'term-' . $category, 'author-' . $author, 'archive-post', 'home', 'front', 'feed' ) as $key ) {
			$this->assertContains( $key, $queued );
		}
		$this->assertNotContains( 'site', $queued );
	}

	public function test_drafts_are_ignored_until_published(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Still a draft',
			)
		);
		$this->assertSame( array(), $this->queued() );

		wp_publish_post( $post_id );
		$this->assertContains( 'post-' . $post_id, $this->queued() );
	}

	public function test_update_unpublish_and_trash(): void {
		$post_id = self::factory()->post->create();
		$this->plugin()->queue()->clear();

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Updated',
			)
		);
		$this->assertContains( 'post-' . $post_id, $this->queued() );

		$this->plugin()->queue()->clear();
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);
		$this->assertContains( 'post-' . $post_id, $this->queued() );

		wp_publish_post( $post_id );
		$this->plugin()->queue()->clear();
		wp_trash_post( $post_id );
		$this->assertContains( 'post-' . $post_id, $this->queued() );
	}

	public function test_removed_term_is_purged(): void {
		$old     = self::factory()->category->create();
		$new     = self::factory()->category->create();
		$post_id = self::factory()->post->create( array( 'post_category' => array( $old ) ) );
		$this->plugin()->queue()->clear();

		wp_set_post_categories( $post_id, array( $new ) );
		$queued = $this->queued();
		$this->assertContains( 'term-' . $old, $queued );
		$this->assertContains( 'term-' . $new, $queued );
	}

	public function test_term_edit_and_delete(): void {
		$tag_id = self::factory()->tag->create();
		$this->plugin()->queue()->clear();
		wp_update_term( $tag_id, 'post_tag', array( 'name' => 'Renamed' ) );
		$this->assertSame( array( 'term-' . $tag_id, 'taxonomy-post_tag' ), $this->queued() );

		$this->plugin()->queue()->clear();
		wp_delete_term( $tag_id, 'post_tag' );
		$this->assertContains( 'term-' . $tag_id, $this->queued() );
	}

	public function test_comments(): void {
		$post_id = self::factory()->post->create();
		$this->plugin()->queue()->clear();

		$pending = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => '0',
			)
		);
		$this->assertSame( array(), $this->queued() );

		wp_set_comment_status( $pending, 'approve' );
		$this->assertSame( array( 'post-' . $post_id ), $this->queued() );

		$this->plugin()->queue()->clear();
		wp_set_comment_status( $pending, 'spam' );
		$this->assertSame( array( 'post-' . $post_id ), $this->queued() );
	}

	public function test_site_wide_events(): void {
		$menu_id = wp_create_nav_menu( 'Main' );
		$this->plugin()->queue()->clear();
		wp_update_nav_menu_object( $menu_id, array( 'menu-name' => 'Main menu' ) );
		$this->assertSame( array( 'site' ), $this->queued() );

		$this->plugin()->queue()->clear();
		update_option( 'blogname', 'Acme renamed' );
		$this->assertSame( array( 'site' ), $this->queued() );

		$this->plugin()->queue()->clear();
		do_action( 'switch_theme', 'other', wp_get_theme(), wp_get_theme() );
		$this->assertSame( array( 'site' ), $this->queued() );
	}

	public function test_attachment_purges_itself_and_parent(): void {
		$parent        = self::factory()->post->create();
		$attachment_id = self::factory()->attachment->create( array( 'post_parent' => $parent ) );
		$this->plugin()->queue()->clear();

		wp_update_post(
			array(
				'ID'           => $attachment_id,
				'post_excerpt' => 'New caption',
			)
		);
		$this->assertSame( array( 'post-' . $attachment_id, 'post-' . $parent ), $this->queued() );
	}

	public function test_non_public_post_types_are_ignored(): void {
		register_post_type( 'internal_note', array( 'public' => false ) );
		self::factory()->post->create( array( 'post_type' => 'internal_note' ) );
		$this->assertSame( array(), $this->queued() );
		unregister_post_type( 'internal_note' );
	}
}
