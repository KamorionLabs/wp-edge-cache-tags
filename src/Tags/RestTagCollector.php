<?php
/**
 * Collects keys of the objects prepared for a REST response.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Hooks rest_prepare_* filters and maps routes to collection keys.
 *
 * Keys reuse the HTML ones (post-<id>, term-<id>, author-<id>) so a content
 * change purges pages and API responses with the same invalidation paths.
 * Collections add archive-<post_type> or taxonomy-<taxonomy>.
 */
final class RestTagCollector {

	/**
	 * Keys collected during the current dispatch, with optional fallback.
	 *
	 * @var array<string, ?string>
	 */
	private array $keys = array();

	/**
	 * Registers rest_prepare_* filters for public post types and taxonomies.
	 */
	public function register(): void {
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $post_type ) {
			if ( is_post_type_viewable( $post_type ) ) {
				add_filter( 'rest_prepare_' . $post_type->name, array( $this, 'collect_post' ), 10, 2 );
			}
		}
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $taxonomy ) {
			if ( is_taxonomy_viewable( $taxonomy ) ) {
				add_filter( 'rest_prepare_' . $taxonomy->name, array( $this, 'collect_term' ), 10, 2 );
			}
		}
		add_filter( 'rest_prepare_user', array( $this, 'collect_user' ), 10, 2 );
		add_filter( 'rest_prepare_comment', array( $this, 'collect_comment' ), 10, 2 );
	}

	/**
	 * Collects a post.
	 *
	 * @param mixed $response Response.
	 * @param mixed $post     Post.
	 * @return mixed
	 */
	public function collect_post( $response, $post ) {
		if ( $post instanceof \WP_Post ) {
			$this->keys[ 'post-' . $post->ID ] = 'archive-' . $post->post_type;
		}
		return $response;
	}

	/**
	 * Collects a term.
	 *
	 * @param mixed $response Response.
	 * @param mixed $term     Term.
	 * @return mixed
	 */
	public function collect_term( $response, $term ) {
		if ( $term instanceof \WP_Term ) {
			$this->keys[ 'term-' . $term->term_id ] = 'taxonomy-' . $term->taxonomy;
		}
		return $response;
	}

	/**
	 * Collects a user.
	 *
	 * @param mixed $response Response.
	 * @param mixed $user     User.
	 * @return mixed
	 */
	public function collect_user( $response, $user ) {
		if ( $user instanceof \WP_User ) {
			$this->keys[ 'author-' . $user->ID ] = null;
		}
		return $response;
	}

	/**
	 * Collects the post of a comment.
	 *
	 * @param mixed $response Response.
	 * @param mixed $comment  Comment.
	 * @return mixed
	 */
	public function collect_comment( $response, $comment ) {
		if ( $comment instanceof \WP_Comment ) {
			$this->keys[ 'post-' . (int) $comment->comment_post_ID ] = null;
		}
		return $response;
	}

	/**
	 * Builds the keys of a response and resets the collector.
	 *
	 * @param string $route Matched route (e.g. /wp/v2/posts).
	 */
	public function build( string $route ): TagBuilder {
		$builder    = new TagBuilder();
		$collection = $this->collection_key( $route );
		$builder->add( 'rest' );
		if ( null !== $collection ) {
			$builder->set_primary( $collection );
		}
		foreach ( $this->keys as $key => $fallback ) {
			if ( null !== $collection ) {
				$builder->add_detail( $key, $fallback );
			} else {
				$builder->add( $key );
			}
		}
		if ( null === $collection && 1 === count( $this->keys ) ) {
			$builder->set_primary( (string) array_key_first( $this->keys ) );
		}
		$this->keys = array();
		return $builder;
	}

	/**
	 * Resets collected keys.
	 */
	public function reset(): void {
		$this->keys = array();
	}

	/**
	 * Collection key for a route, or null for single-item routes.
	 *
	 * @param string $route Route.
	 */
	public function collection_key( string $route ): ?string {
		$route = '/' . trim( $route, '/' );
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $post_type ) {
			$base      = empty( $post_type->rest_base ) ? $post_type->name : $post_type->rest_base;
			$namespace = empty( $post_type->rest_namespace ) ? 'wp/v2' : $post_type->rest_namespace;
			if ( '/' . $namespace . '/' . $base === $route ) {
				return 'archive-' . $post_type->name;
			}
		}
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $taxonomy ) {
			$base      = empty( $taxonomy->rest_base ) ? $taxonomy->name : $taxonomy->rest_base;
			$namespace = empty( $taxonomy->rest_namespace ) ? 'wp/v2' : $taxonomy->rest_namespace;
			if ( '/' . $namespace . '/' . $base === $route ) {
				return 'taxonomy-' . $taxonomy->name;
			}
		}
		return null;
	}
}
