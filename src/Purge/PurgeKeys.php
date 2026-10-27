<?php
/**
 * Keys to purge for content objects.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Purge;

/**
 * Maps posts, terms, comments and users to the keys that reference them.
 */
final class PurgeKeys {

	/**
	 * Keys affected by a change of a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	public function for_post( \WP_Post $post ): array {
		if ( 'revision' === $post->post_type ) {
			$parent = get_post( (int) $post->post_parent );
			return $parent instanceof \WP_Post ? $this->for_post( $parent ) : array();
		}

		if ( 'attachment' === $post->post_type ) {
			$keys = array( 'post-' . $post->ID );
			if ( $post->post_parent > 0 ) {
				$keys[] = 'post-' . (int) $post->post_parent;
			}
			return $this->filter( $keys, $post );
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return array();
		}

		$keys = array( 'post-' . $post->ID );
		if ( (int) $post->post_author > 0 ) {
			$keys[] = 'author-' . (int) $post->post_author;
		}
		$keys[] = 'archive-' . $post->post_type;
		foreach ( array( 'home', 'front', 'feed', 'search', '404' ) as $key ) {
			$keys[] = $key;
		}
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			if ( ! is_taxonomy_viewable( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $post, $taxonomy );
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$keys[] = 'term-' . $term->term_id;
			}
		}
		return $this->filter( $keys, $post );
	}

	/**
	 * Keys affected by a change of a term.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	public function for_term( int $term_id, string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) || ! is_taxonomy_viewable( $taxonomy ) ) {
			return array();
		}
		$keys = array( 'term-' . $term_id, 'taxonomy-' . $taxonomy );
		/**
		 * Filters the keys purged when a term changes.
		 *
		 * @param string[] $keys     Keys.
		 * @param int      $term_id  Term id.
		 * @param string   $taxonomy Taxonomy.
		 */
		return (array) apply_filters( 'edge_cache_tags_term_purge_keys', $keys, $term_id, $taxonomy );
	}

	/**
	 * Keys affected by a comment change.
	 *
	 * @param \WP_Comment $comment Comment.
	 * @return string[]
	 */
	public function for_comment( \WP_Comment $comment ): array {
		$post_id = (int) $comment->comment_post_ID;
		return $post_id > 0 ? array( 'post-' . $post_id ) : array();
	}

	/**
	 * Applies the post keys filter.
	 *
	 * @param string[] $keys Keys.
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	private function filter( array $keys, \WP_Post $post ): array {
		/**
		 * Filters the keys purged when a post changes.
		 *
		 * @param string[] $keys Keys.
		 * @param \WP_Post $post Post.
		 */
		return array_values( array_unique( (array) apply_filters( 'edge_cache_tags_post_purge_keys', $keys, $post ) ) );
	}
}
