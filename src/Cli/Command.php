<?php
/**
 * WP-CLI commands.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Cli;

use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Plugin;
use KamorionLabs\EdgeCacheTags\Provider\CloudFrontProvider;
use KamorionLabs\EdgeCacheTags\Purge\PurgeOutcome;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;
use WP_CLI;

/**
 * Purge and inspect CDN cache tags.
 */
final class Command {

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
	}

	/**
	 * Purges by tag key, post, page URL or the whole site.
	 *
	 * `--url` is a WP-CLI global parameter, hence `--page=<url>`.
	 *
	 * ## OPTIONS
	 *
	 * [--tag=<keys>]
	 * : Comma-separated keys (post-12,home) or full tags of this site's namespace.
	 *
	 * [--post=<id>]
	 * : Purge every key a change of this post would purge.
	 *
	 * [--page=<url>]
	 * : Purge the most specific tag of the page at this URL.
	 *
	 * [--site]
	 * : Purge the site tag (everything of this site, never a wildcard path).
	 *
	 * [--dry-run]
	 * : Show the tags without calling the CDN.
	 *
	 * ## EXAMPLES
	 *
	 *     wp edge-cache purge --tag=post-12,home
	 *     wp edge-cache purge --post=12
	 *     wp edge-cache purge --page=https://www.acme.example/blog/
	 *     wp edge-cache purge --site
	 *
	 * @param string[]                   $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Options.
	 */
	public function purge( $args, $assoc_args ): void {
		unset( $args );
		$keys = array();
		if ( isset( $assoc_args['tag'] ) ) {
			$keys = array_merge( $keys, array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['tag'] ) ) ) );
		}
		if ( isset( $assoc_args['post'] ) ) {
			$post = get_post( absint( $assoc_args['post'] ) );
			if ( ! $post instanceof \WP_Post ) {
				WP_CLI::error( 'Post not found.' );
				return;
			}
			$keys = array_merge( $keys, $this->plugin->keys()->for_post( $post ) );
		}
		if ( isset( $assoc_args['page'] ) ) {
			$keys = array_merge( $keys, $this->resolve_url( (string) $assoc_args['page'] )->page_purge_keys() );
		}
		if ( ! empty( $assoc_args['site'] ) ) {
			$keys[] = TagFormatter::SITE_KEY;
		}
		if ( array() === $keys ) {
			WP_CLI::error( 'Nothing to purge: use --tag, --post, --page or --site.' );
			return;
		}

		$purger = $this->plugin->purger();
		$plan   = $purger->plan( $keys );
		$tags   = $this->plugin->formatter()->tags( $plan['keys'] );
		if ( $plan['collapsed'] ) {
			WP_CLI::warning( 'Collapsed to the site tag (site requested or more than ' . $this->plugin->config()->max_purge_tags . ' keys).' );
		}
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			WP_CLI::log( 'Would purge: ' . implode( ', ', $tags ) );
			return;
		}
		$this->report( $purger->purge( $keys, 'cli' ) );
	}

	/**
	 * Shows the tags this site emits for a URL (runs the query locally; the CDN cannot list stored tags).
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Absolute URL of this site, or a path.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - list
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp edge-cache tags https://www.acme.example/category/news/
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function tags( $args, $assoc_args ): void {
		$resolution = $this->resolve_url( (string) ( $args[0] ?? '/' ) );
		$format     = $assoc_args['format'] ?? 'table';
		if ( 'list' === $format ) {
			foreach ( $resolution->tags as $tag ) {
				WP_CLI::line( $tag );
			}
			return;
		}
		$rows = array();
		foreach ( $resolution->keys as $i => $key ) {
			$rows[] = array(
				'key'     => $key,
				'tag'     => $resolution->tags[ $i ] ?? '',
				'primary' => $key === $resolution->primary ? 'yes' : '',
			);
		}
		WP_CLI\Utils\format_items( $format, $rows, array( 'key', 'tag', 'primary' ) );
		if ( 'table' === $format ) {
			$provider = $this->plugin->provider();
			WP_CLI::log( sprintf( '%d tags, header %d bytes: %s', count( $resolution->tags ), strlen( $resolution->header_value( $provider->header_separator() ) ), $provider->header_name() ) );
			if ( $resolution->degraded ) {
				WP_CLI::warning( 'Limits reached: fine-grained keys replaced by coarse ones. Dropped: ' . implode( ', ', $resolution->dropped ) );
			}
		}
	}

	/**
	 * Shows configuration and the detected AWS credentials source (secrets are never printed).
	 *
	 * ## OPTIONS
	 *
	 * [--resolve]
	 * : Actually fetch credentials (network call to STS/IMDS/container endpoint) and show the masked key and expiry.
	 *
	 * @param string[]            $args       Positional arguments.
	 * @param array<string, bool> $assoc_args Options.
	 */
	public function status( $args, $assoc_args ): void {
		unset( $args );
		$plugin = $this->plugin;
		$rows   = array_merge( $plugin->config()->to_array(), $plugin->provider()->describe() );

		$rows['site_tag'] = $plugin->formatter()->site_tag();
		$pending          = $plugin->pending()->state();
		$rows['pending']  = array() === $pending['keys'] ? 'none' : count( $pending['keys'] ) . ' keys, attempt ' . $pending['attempt'];

		$provider = $plugin->provider();
		if ( ! empty( $assoc_args['resolve'] ) && $provider instanceof CloudFrontProvider ) {
			try {
				$credentials                    = $provider->credentials()->resolve();
				$rows['credentials_resolved']   = $credentials->source;
				$rows['credentials_access_key'] = $credentials->masked_access_key_id();
				$rows['credentials_expires']    = null === $credentials->expires_at ? 'never (static)' : gmdate( 'Y-m-d H:i:s', $credentials->expires_at ) . ' UTC';
			} catch ( CredentialsException $e ) {
				$rows['credentials_error'] = $e->getMessage();
			}
		}

		$items = array();
		foreach ( $rows as $name => $value ) {
			$items[] = array(
				'setting' => $name,
				'value'   => null === $value ? '' : (string) $value,
			);
		}
		WP_CLI\Utils\format_items( 'table', $items, array( 'setting', 'value' ) );
		$warning = $plugin->warning();
		if ( null !== $warning ) {
			WP_CLI::warning( $warning );
		}
	}

	/**
	 * Shows the purge log.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : Entries to show.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format (table, json, csv).
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function log( $args, $assoc_args ): void {
		unset( $args );
		$rows = array();
		foreach ( array_slice( $this->plugin->log()->entries(), 0, max( 1, (int) ( $assoc_args['limit'] ?? 20 ) ) ) as $entry ) {
			$rows[] = array(
				'time'   => gmdate( 'Y-m-d H:i:s', $entry['time'] ),
				'source' => $entry['source'],
				'ok'     => $entry['ok'] ? 'yes' : 'no',
				'id'     => (string) $entry['id'],
				'error'  => (string) $entry['error'],
				'tags'   => implode( ',', $entry['tags'] ),
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'time', 'source', 'ok', 'id', 'error', 'tags' ) );
	}

	/**
	 * Shows the status of a CloudFront invalidation (GetInvalidation).
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Invalidation id from the purge log.
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function invalidation( $args ): void {
		$provider = $this->plugin->provider();
		if ( ! $provider instanceof CloudFrontProvider ) {
			WP_CLI::error( 'Only available with the cloudfront provider.' );
			return;
		}
		$result = $provider->get_invalidation( (string) ( $args[0] ?? '' ) );
		if ( null !== $result['error'] ) {
			WP_CLI::error( $result['error'] );
			return;
		}
		WP_CLI::log( sprintf( 'Status: %s (created %s)', (string) $result['status'], (string) $result['create_time'] ) );
	}

	/**
	 * Processes pending (retried / handed-off) purges now instead of waiting for WP-Cron.
	 *
	 * @subcommand process-pending
	 */
	public function process_pending(): void {
		$outcome = $this->plugin->pending()->process( $this->plugin->purger() );
		if ( null === $outcome ) {
			WP_CLI::success( 'Nothing pending.' );
			return;
		}
		$this->report( $outcome );
	}

	/**
	 * Resolves a URL to its tags.
	 *
	 * @param string $url URL.
	 * @throws \InvalidArgumentException Never in practice: WP_CLI::error() exits first.
	 */
	private function resolve_url( string $url ): \KamorionLabs\EdgeCacheTags\Tags\TagResolution {
		try {
			$query = $this->plugin->url_resolver()->resolve( $url );
		} catch ( \InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
			throw $e;
		}
		return $this->plugin->emitter()->resolve_query( $query );
	}

	/**
	 * Prints a purge outcome.
	 *
	 * @param PurgeOutcome $outcome Outcome.
	 */
	private function report( PurgeOutcome $outcome ): void {
		if ( $outcome->success() ) {
			WP_CLI::success( sprintf( 'Purged %s (%s).', implode( ', ', $outcome->tags ), implode( ', ', $outcome->ids() ) ) );
			return;
		}
		WP_CLI::error( 'Purge failed: ' . implode( '; ', $outcome->errors() ) );
	}
}
