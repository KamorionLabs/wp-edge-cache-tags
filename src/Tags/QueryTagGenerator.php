<?php
/**
 * Derives cache keys from a WP_Query.
 *
 * Logic inspired by Pantheon Advanced Page Cache (GPL-2.0-or-later).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Maps the main query to keys.
 *
 * Singular: post-<id>. Archives: term-<id> / author-<id> / archive-<post_type>.
 * Listings: post-<id> of every listed post as detail keys, archive-<post_type>
 * as their coarse fallback. Page types: home, front, feed, search, 404.
 */
final class QueryTagGenerator {

	/**
	 * Builds the keys of a query.
	 *
	 * @param \WP_Query $query Query (already executed).
	 */
	public function generate( \WP_Query $query ): TagBuilder {
		$builder = new TagBuilder();

		if ( $query->is_404() ) {
			$builder->set_primary( '404' );
			return $this->filter( $builder, $query );
		}

		if ( $query->is_feed() ) {
			$builder->add( 'feed' );
		}
		if ( $query->is_search() ) {
			$builder->set_primary( 'search' );
		}
		if ( $query->is_front_page() ) {
			$builder->set_primary( 'front' );
		}
		if ( $query->is_home() ) {
			$builder->add( 'home' );
			$builder->add( 'archive-post' );
			if ( ! $query->is_front_page() ) {
				$builder->set_primary( 'home' );
			}
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page > 0 && 'page' === get_option( 'show_on_front' ) ) {
				$builder->add( 'post-' . $posts_page );
			}
		}

		$object = $query->get_queried_object();

		if ( $query->is_singular() ) {
			if ( $object instanceof \WP_Post ) {
				$builder->set_primary( 'post-' . $object->ID );
				if ( $query->is_front_page() ) {
					$builder->add( 'front' );
				}
			}
			foreach ( $query->posts ?? array() as $post ) {
				$id = $post instanceof \WP_Post ? $post->ID : (int) $post;
				if ( $id > 0 ) {
					$builder->add( 'post-' . $id );
				}
			}
			return $this->filter( $builder, $query );
		}

		if ( ( $query->is_category() || $query->is_tag() || $query->is_tax() ) && $object instanceof \WP_Term ) {
			$builder->set_primary( 'term-' . $object->term_id );
		} elseif ( $query->is_author() && $object instanceof \WP_User ) {
			$builder->set_primary( 'author-' . $object->ID );
		} elseif ( $query->is_post_type_archive() ) {
			$primary = null;
			foreach ( $this->query_post_types( $query ) as $post_type ) {
				$builder->add( 'archive-' . $post_type );
				$primary = $primary ?? 'archive-' . $post_type;
			}
			if ( null !== $primary ) {
				$builder->set_primary( $primary );
			}
		} elseif ( $query->is_date() ) {
			foreach ( $this->query_post_types( $query ) as $post_type ) {
				$builder->add( 'archive-' . $post_type );
			}
		}

		foreach ( $query->posts ?? array() as $post ) {
			if ( $post instanceof \WP_Post ) {
				$builder->add_detail( 'post-' . $post->ID, 'archive-' . $post->post_type );
			} elseif ( is_numeric( $post ) && (int) $post > 0 ) {
				$post_type = get_post_type( (int) $post );
				$builder->add_detail( 'post-' . (int) $post, false === $post_type ? null : 'archive-' . $post_type );
			}
		}

		return $this->filter( $builder, $query );
	}

	/**
	 * Post types targeted by an archive query.
	 *
	 * @param \WP_Query $query Query.
	 * @return string[]
	 */
	private function query_post_types( \WP_Query $query ): array {
		$post_types = $query->get( 'post_type' );
		if ( empty( $post_types ) || 'any' === $post_types ) {
			return array( 'post' );
		}
		return array_values( array_filter( array_map( 'strval', (array) $post_types ) ) );
	}

	/**
	 * Lets themes/plugins add keys (e.g. a widget listing a custom post type).
	 *
	 * @param TagBuilder $builder Builder.
	 * @param \WP_Query  $query   Query.
	 */
	private function filter( TagBuilder $builder, \WP_Query $query ): TagBuilder {
		/**
		 * Fires after keys have been derived from a query.
		 *
		 * @param TagBuilder $builder Add keys with $builder->add( 'key' ) or ->add_detail( 'key', 'fallback-key' ).
		 * @param \WP_Query  $query   The query.
		 */
		do_action( 'edge_cache_tags_query_keys', $builder, $query );
		return $builder;
	}
}
