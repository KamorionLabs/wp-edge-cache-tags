<?php
/**
 * Content change listeners feeding the purge queue.
 *
 * Event list inspired by Pantheon Advanced Page Cache (GPL-2.0-or-later).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * Hooks WordPress content events.
 */
final class PurgeEvents {

	/**
	 * Options whose change purges the whole site.
	 */
	public const SITE_OPTIONS = array(
		'blogname',
		'blogdescription',
		'permalink_structure',
		'category_base',
		'tag_base',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'posts_per_page',
		'posts_per_rss',
		'date_format',
		'time_format',
		'WPLANG',
		'site_icon',
		'sidebars_widgets',
	);

	/**
	 * Returns the current request queue.
	 *
	 * @var callable(): PurgeQueue
	 */
	private $queue;

	/**
	 * Constructor.
	 *
	 * @param callable(): PurgeQueue $queue Queue accessor (resolved lazily).
	 * @param PurgeKeys              $keys  Key mapper.
	 */
	public function __construct( callable $queue, private PurgeKeys $keys ) {
		$this->queue = $queue;
	}

	/**
	 * Queues keys.
	 *
	 * @param string|string[] $keys Keys.
	 */
	private function add( $keys ): void {
		call_user_func( $this->queue )->add( $keys );
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'on_set_object_terms' ), 10, 6 );
		add_action( 'before_delete_post', array( $this, 'on_before_delete_post' ), 10, 2 );
		add_action( 'edit_attachment', array( $this, 'on_attachment' ) );
		add_action( 'delete_attachment', array( $this, 'on_attachment' ) );

		add_action( 'created_term', array( $this, 'on_term' ), 10, 3 );
		add_action( 'edited_term', array( $this, 'on_term' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'on_term' ), 10, 3 );

		add_action( 'comment_post', array( $this, 'on_comment_post' ), 10, 2 );
		add_action( 'edit_comment', array( $this, 'on_edit_comment' ) );
		add_action( 'transition_comment_status', array( $this, 'on_transition_comment_status' ), 10, 3 );

		add_action( 'profile_update', array( $this, 'on_user' ) );
		add_action( 'deleted_user', array( $this, 'on_user' ) );

		foreach ( array( 'wp_update_nav_menu', 'wp_delete_nav_menu', 'customize_save_after', 'switch_theme' ) as $hook ) {
			add_action( $hook, array( $this, 'purge_site' ) );
		}
		/**
		 * Filters the options whose update purges the whole site.
		 *
		 * @param string[] $options Option names.
		 */
		foreach ( (array) apply_filters( 'edge_cache_tags_site_options', self::SITE_OPTIONS ) as $option ) {
			add_action( 'update_option_' . $option, array( $this, 'purge_site' ) );
		}
	}

	/**
	 * Queues the site key.
	 */
	public function purge_site(): void {
		$this->add( TagFormatter::SITE_KEY );
	}

	/**
	 * Publish, update of a published post, unpublish, trash.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_transition_post_status( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || 'nav_menu_item' === $post->post_type ) {
			return;
		}
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		$this->add( $this->keys->for_post( $post ) );
	}

	/**
	 * Author change of a published post: the previous author archive changes too.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $after   Post after.
	 * @param \WP_Post $before  Post before.
	 */
	public function on_post_updated( $post_id, $after, $before ): void {
		unset( $post_id );
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post ) {
			return;
		}
		if ( 'publish' === $before->post_status && (int) $before->post_author !== (int) $after->post_author && (int) $before->post_author > 0 ) {
			$this->add( 'author-' . (int) $before->post_author );
		}
	}

	/**
	 * Terms removed from a published post: their archives change.
	 *
	 * @param int               $object_id  Object id.
	 * @param array<int|string> $terms      Terms.
	 * @param array<int|string> $tt_ids     New term taxonomy ids.
	 * @param string            $taxonomy   Taxonomy.
	 * @param bool              $append     Append flag.
	 * @param array<int|string> $old_tt_ids Previous term taxonomy ids.
	 */
	public function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
		unset( $terms, $append );
		$post = get_post( (int) $object_id );
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! is_taxonomy_viewable( (string) $taxonomy ) ) {
			return;
		}
		$changed = array_merge(
			array_diff( array_map( 'intval', (array) $old_tt_ids ), array_map( 'intval', (array) $tt_ids ) ),
			array_diff( array_map( 'intval', (array) $tt_ids ), array_map( 'intval', (array) $old_tt_ids ) )
		);
		foreach ( $changed as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', $tt_id, (string) $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$this->add( 'term-' . $term->term_id );
			}
		}
	}

	/**
	 * Permanent deletion of a published post (terms still attached here).
	 *
	 * @param int           $post_id Post id.
	 * @param \WP_Post|null $post    Post.
	 */
	public function on_before_delete_post( $post_id, $post = null ): void {
		$post = $post instanceof \WP_Post ? $post : get_post( (int) $post_id );
		if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
			$this->add( $this->keys->for_post( $post ) );
		}
	}

	/**
	 * Attachment edited or deleted.
	 *
	 * @param int $attachment_id Attachment id.
	 */
	public function on_attachment( $attachment_id ): void {
		$post = get_post( (int) $attachment_id );
		if ( $post instanceof \WP_Post ) {
			$this->add( $this->keys->for_post( $post ) );
		}
	}

	/**
	 * Term created, edited or deleted.
	 *
	 * @param int    $term_id  Term id.
	 * @param int    $tt_id    Term taxonomy id.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_term( $term_id, $tt_id, $taxonomy ): void {
		unset( $tt_id );
		$this->add( $this->keys->for_term( (int) $term_id, (string) $taxonomy ) );
	}

	/**
	 * New comment, purged only when approved.
	 *
	 * @param int        $comment_id Comment id.
	 * @param int|string $approved   1, 0, 'spam' or 'trash'.
	 */
	public function on_comment_post( $comment_id, $approved ): void {
		if ( 1 !== (int) $approved ) {
			return;
		}
		$comment = get_comment( (int) $comment_id );
		if ( $comment instanceof \WP_Comment ) {
			$this->add( $this->keys->for_comment( $comment ) );
		}
	}

	/**
	 * Approved comment edited.
	 *
	 * @param int $comment_id Comment id.
	 */
	public function on_edit_comment( $comment_id ): void {
		$comment = get_comment( (int) $comment_id );
		if ( $comment instanceof \WP_Comment && '1' === (string) $comment->comment_approved ) {
			$this->add( $this->keys->for_comment( $comment ) );
		}
	}

	/**
	 * Comment approved or unapproved, spammed, trashed, deleted.
	 *
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment.
	 */
	public function on_transition_comment_status( $new_status, $old_status, $comment ): void {
		if ( ! $comment instanceof \WP_Comment || ( 'approved' !== $new_status && 'approved' !== $old_status ) ) {
			return;
		}
		$this->add( $this->keys->for_comment( $comment ) );
	}

	/**
	 * Author profile changed (author archive shows name, bio...).
	 *
	 * @param int $user_id User id.
	 */
	public function on_user( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id > 0 && ( 'deleted_user' === current_action() || count_user_posts( $user_id ) > 0 ) ) {
			$this->add( 'author-' . $user_id );
		}
	}
}
