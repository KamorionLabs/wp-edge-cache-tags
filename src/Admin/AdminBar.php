<?php
/**
 * Admin bar purge buttons.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Admin;

use KamorionLabs\EdgeCacheTags\Plugin;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * "Purge this page" / "Purge this post" / "Purge this site".
 */
final class AdminBar {

	public const ACTION = 'edge_cache_tags_purge';
	public const NONCE  = 'edge_cache_tags_purge';
	public const RESULT = 'edge_cache_tags_purged';

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'admin_bar_menu', array( $this, 'menu' ), 100 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Capability required to purge.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability required to purge from the admin bar and status page.
		 *
		 * @param string $capability Capability.
		 */
		return (string) apply_filters( 'edge_cache_tags_purge_capability', 'manage_options' );
	}

	/**
	 * Nonce-protected purge URL.
	 *
	 * @param array<string, string|int> $args Query args.
	 */
	public static function purge_url( array $args ): string {
		$args['action'] = self::ACTION;
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::NONCE );
	}

	/**
	 * Adds the nodes.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public function menu( $bar ): void {
		if ( ! $bar instanceof \WP_Admin_Bar || ! current_user_can( self::capability() ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'edge-cache-tags',
				'title' => esc_html__( 'Edge Cache', 'edge-cache-tags' ),
				'href'  => admin_url( 'tools.php?page=' . StatusPage::SLUG ),
			)
		);

		if ( ! is_admin() ) {
			$resolution = $this->plugin->emitter()->last_resolution();
			if ( null !== $resolution && array() !== $resolution->page_purge_keys() ) {
				$bar->add_node(
					array(
						'parent' => 'edge-cache-tags',
						'id'     => 'edge-cache-tags-page',
						'title'  => esc_html__( 'Purge this page', 'edge-cache-tags' ),
						'href'   => self::purge_url(
							array(
								'scope' => 'page',
								'keys'  => implode( ',', $resolution->page_purge_keys() ),
							)
						),
					)
				);
			}
		} else {
			$post_id = $this->edited_post_id();
			if ( $post_id > 0 ) {
				$bar->add_node(
					array(
						'parent' => 'edge-cache-tags',
						'id'     => 'edge-cache-tags-post',
						'title'  => esc_html__( 'Purge this post', 'edge-cache-tags' ),
						'href'   => self::purge_url(
							array(
								'scope' => 'post',
								'post'  => $post_id,
							)
						),
					)
				);
			}
		}//end if

		$bar->add_node(
			array(
				'parent' => 'edge-cache-tags',
				'id'     => 'edge-cache-tags-site',
				'title'  => esc_html__( 'Purge this site', 'edge-cache-tags' ),
				'href'   => self::purge_url( array( 'scope' => 'site' ) ),
			)
		);
	}

	/**
	 * Post being edited in wp-admin, if any.
	 */
	private function edited_post_id(): int {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return 0;
		}
		$screen = get_current_screen();
		if ( null === $screen || 'post' !== $screen->base ) {
			return 0;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, used to build a nonce URL.
		return isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	}

	/**
	 * Keys for a purge request.
	 *
	 * @param string $scope Scope.
	 * @return string[]
	 */
	public function keys_for_request( string $scope ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in handle().
		switch ( $scope ) {
			case 'site':
				return array( TagFormatter::SITE_KEY );
			case 'post':
				$post = get_post( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
				return $post instanceof \WP_Post ? $this->plugin->keys()->for_post( $post ) : array();
			case 'page':
				$raw = isset( $_GET['keys'] ) ? sanitize_text_field( wp_unslash( $_GET['keys'] ) ) : '';
				return array_values( array_filter( array_map( array( TagFormatter::class, 'sanitize_key' ), explode( ',', $raw ) ) ) );
		}
		// phpcs:enable
		return array();
	}

	/**
	 * Handles admin-post.php?action=edge_cache_tags_purge.
	 */
	public function handle(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to purge the cache.', 'edge-cache-tags' ), 403 );
		}
		check_admin_referer( self::NONCE );

		$scope   = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '';
		$keys    = $this->keys_for_request( $scope );
		$success = false;
		if ( array() !== $keys ) {
			$success = $this->plugin->purger()->purge( $keys, 'admin-bar' )->success();
		}

		$referer = wp_get_referer();
		$target  = false === $referer ? admin_url( 'tools.php?page=' . StatusPage::SLUG ) : $referer;
		wp_safe_redirect( add_query_arg( self::RESULT, $success ? '1' : '0', $target ) );
		exit;
	}

	/**
	 * Result notice in wp-admin.
	 */
	public function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET[ self::RESULT ] ) || ! current_user_can( self::capability() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$ok = '1' === sanitize_text_field( wp_unslash( $_GET[ self::RESULT ] ) );
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
			esc_attr( $ok ? 'success' : 'error' ),
			esc_html( $ok ? __( 'Edge cache purge requested.', 'edge-cache-tags' ) : __( 'Edge cache purge failed.', 'edge-cache-tags' ) ),
			esc_url( admin_url( 'tools.php?page=' . StatusPage::SLUG ) ),
			esc_html__( 'See the purge log.', 'edge-cache-tags' )
		);
	}
}
