<?php
/**
 * Decides whether the current response may carry cache tags.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Never tags admin, login, previews, logged-in users, non-GET or no-cache responses.
 */
final class RequestPolicy {

	/**
	 * Whether a front-end response should be tagged.
	 *
	 * @param ?\WP_Query $query Main query.
	 */
	public function should_tag_page( ?\WP_Query $query ): bool {
		$allowed = $this->base_checks();
		if ( $allowed && null !== $query ) {
			if ( $query->is_preview() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
				$allowed = false;
			} elseif ( $query->is_singular() ) {
				$post = $query->get_queried_object();
				if ( $post instanceof \WP_Post && ( post_password_required( $post ) || ( 'publish' !== get_post_status( $post ) && 'attachment' !== $post->post_type ) ) ) {
					$allowed = false;
				}
			}
		}
		/**
		 * Filters whether the current front-end response is tagged.
		 *
		 * @param bool           $allowed Decision.
		 * @param \WP_Query|null $query   Main query.
		 */
		return (bool) apply_filters( 'edge_cache_tags_should_tag', $allowed, $query );
	}

	/**
	 * Whether a REST response should be tagged.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public function should_tag_rest( \WP_REST_Request $request ): bool {
		$allowed = in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) && ! is_user_logged_in() && ! $this->no_cache_constant();
		/**
		 * Filters whether a REST response is tagged.
		 *
		 * @param bool             $allowed Decision.
		 * @param \WP_REST_Request $request Request.
		 */
		return (bool) apply_filters( 'edge_cache_tags_should_tag_rest', $allowed, $request );
	}

	/**
	 * Checks common to every front-end response.
	 */
	private function base_checks(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against a fixed list only.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return false;
		}
		if ( is_user_logged_in() || $this->no_cache_constant() ) {
			return false;
		}
		return ! self::has_no_cache_header( headers_list() );
	}

	/**
	 * DONOTCACHEPAGE convention shared by page cache plugins.
	 */
	private function no_cache_constant(): bool {
		return defined( 'DONOTCACHEPAGE' ) && (bool) constant( 'DONOTCACHEPAGE' );
	}

	/**
	 * Whether already-set headers forbid shared caching.
	 *
	 * @param string[] $headers Raw header lines.
	 */
	public static function has_no_cache_header( array $headers ): bool {
		foreach ( $headers as $line ) {
			if ( 1 === preg_match( '/^cache-control\s*:(.*)$/i', $line, $m ) && 1 === preg_match( '/\b(no-cache|no-store|private)\b/i', $m[1] ) ) {
				return true;
			}
		}
		return false;
	}
}
