<?php
/**
 * WP-CLI command logic (with a WP_CLI test double).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Integration;

use KamorionLabs\EdgeCacheTags\Cli\Command;

require_once dirname( __DIR__ ) . '/Support/wp-cli-double.php';

final class CliCommandTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		\WP_CLI::reset();
		$this->set_permalink_structure( '/%postname%/' );
	}

	private function command(): Command {
		return new Command( $this->plugin() );
	}

	/**
	 * @return string[]
	 */
	private function messages( string $type ): array {
		return array_values(
			array_map(
				static fn( $entry ) => $entry[1],
				array_filter( \WP_CLI::$output, static fn( $entry ) => $type === $entry[0] )
			)
		);
	}

	public function test_purge_tags_and_site(): void {
		$this->command()->purge( array(), array( 'tag' => 'post-12, home,www-acme-example:term-3' ) );
		$this->assertSame( array( array( 'www-acme-example:post-12', 'www-acme-example:home', 'www-acme-example:term-3' ) ), $this->provider->purged );
		$this->assertStringStartsWith( 'Purged ', $this->messages( 'success' )[0] );

		$this->command()->purge( array(), array( 'site' => true ) );
		$this->assertSame( array( 'www-acme-example:site' ), end( $this->provider->purged ) );
		$this->assertSame( 'cli', $this->plugin()->log()->entries()[0]['source'] );
	}

	public function test_purge_post_dry_run_does_not_call_provider(): void {
		$post_id = self::factory()->post->create();
		$this->plugin()->queue()->clear();
		$this->command()->purge(
			array(),
			array(
				'post'    => (string) $post_id,
				'dry-run' => true,
			)
		);
		$this->assertSame( array(), $this->provider->purged );
		$this->assertStringContainsString( 'www-acme-example:post-' . $post_id, $this->messages( 'log' )[0] );
	}

	public function test_purge_page_uses_most_specific_tag(): void {
		$category = self::factory()->category->create( array( 'slug' => 'news' ) );
		self::factory()->post->create( array( 'post_category' => array( $category ) ) );
		$this->command()->purge( array(), array( 'page' => get_category_link( $category ) ) );
		$this->assertSame( array( array( 'www-acme-example:term-' . $category ) ), $this->provider->purged );
	}

	public function test_purge_without_target_errors(): void {
		$this->expectExceptionMessage( 'Nothing to purge' );
		$this->command()->purge( array(), array() );
	}

	public function test_tags_lists_keys_for_url(): void {
		$post_id = self::factory()->post->create();
		$this->command()->tags( array( get_permalink( $post_id ) ), array( 'format' => 'json' ) );
		$items = json_decode( $this->messages( 'items:json' )[0], true )['items'];
		$this->assertSame( array( 'site', 'post-' . $post_id ), array_column( $items, 'key' ) );
		$this->assertSame( 'yes', $items[1]['primary'] );
	}

	public function test_status_never_prints_secrets(): void {
		putenv( 'AWS_ACCESS_KEY_ID=AKIAIOSFODNN7EXAMPLE' );
		putenv( 'AWS_SECRET_ACCESS_KEY=super-secret-value' );
		add_filter(
			'edge_cache_tags_provider',
			function () {
				return new \KamorionLabs\EdgeCacheTags\Provider\CloudFrontProvider(
					$this->plugin()->formatter(),
					'x-cache-tags',
					'E2EXAMPLE123',
					$this->plugin()->credentials(),
					new \KamorionLabs\EdgeCacheTags\Http\WpHttpClient(),
					new \KamorionLabs\EdgeCacheTags\Support\SystemClock()
				);
			},
			30
		);
		$this->plugin()->reset();
		try {
			$this->command()->status( array(), array( 'resolve' => true ) );
		} finally {
			putenv( 'AWS_ACCESS_KEY_ID' );
			putenv( 'AWS_SECRET_ACCESS_KEY' );
			remove_all_filters( 'edge_cache_tags_provider', 30 );
		}
		$output = (string) json_encode( \WP_CLI::$output );
		$this->assertStringNotContainsString( 'super-secret-value', $output );
		$this->assertStringNotContainsString( 'AKIAIOSFODNN7EXAMPLE', $output );
		$this->assertStringContainsString( 'AKIA************MPLE', $output );
		$rows = array_column( json_decode( $this->messages( 'items:table' )[0], true )['items'], 'value', 'setting' );
		$this->assertSame( 'env', $rows['credentials_source'] );
		$this->assertSame( 'never (static)', $rows['credentials_expires'] );
	}
}
