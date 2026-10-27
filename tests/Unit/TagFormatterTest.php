<?php
/**
 * Namespace derivation and tag format.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Unit;

use KamorionLabs\EdgeCacheTags\Config;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;
use KamorionLabs\EdgeCacheTags\Tests\Support\FakeEnvironment;
use PHPUnit\Framework\TestCase;

final class TagFormatterTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function hosts(): array {
		return array(
			'www'       => array( 'www.acme.example', 'www-acme-example' ),
			'upper'     => array( 'WWW.Acme.Example', 'www-acme-example' ),
			'idn'       => array( 'xn--caf-dma.acme.example', 'xn--caf-dma-acme-example' ),
			'odd chars' => array( 'shop_.acme..example.', 'shop-acme-example' ),
			'empty'     => array( '', 'wp' ),
			'ip'        => array( '10.0.0.1', '10-0-0-1' ),
		);
	}

	/**
	 * @dataProvider hosts
	 */
	public function test_derive_namespace( string $host, string $expected ): void {
		$this->assertSame( $expected, TagFormatter::derive_namespace( $host ) );
	}

	public function test_namespace_is_bounded(): void {
		$namespace = TagFormatter::derive_namespace( str_repeat( 'a.', 300 ) . 'example' );
		$this->assertLessThanOrEqual( TagFormatter::MAX_NAMESPACE_LENGTH, strlen( $namespace ) );
		$this->assertMatchesRegularExpression( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $namespace );
	}

	public function test_tags_are_sanitized_and_deduplicated(): void {
		$formatter = new TagFormatter( 'www-acme-example' );
		$this->assertSame(
			array( 'www-acme-example:post-1', 'www-acme-example:archive-my_cpt', 'www-acme-example:a-b' ),
			$formatter->tags( array( 'post-1', 'POST-1', 'archive-my_cpt', 'a*b', '', '***' ) )
		);
		$this->assertSame( 'www-acme-example:site', $formatter->site_tag() );
	}

	public function test_tag_length_limit(): void {
		$formatter = new TagFormatter( str_repeat( 'n', 200 ) );
		$this->assertNull( $formatter->tag( str_repeat( 'k', 56 ) ) );
		$this->assertNotNull( $formatter->tag( str_repeat( 'k', 55 ) ) );
	}

	public function test_strict_validation(): void {
		$this->assertTrue( TagFormatter::is_valid_tag( 'www-acme-example:post-1' ) );
		foreach ( array( '/*', '*', 'ns:*', 'ns:post 1', 'NS:post', 'ns:', ':post', 'ns:post,ns:home', '#ns:post', 'ns:a:b' ) as $tag ) {
			$this->assertFalse( TagFormatter::is_valid_tag( $tag ), $tag );
		}
	}

	public function test_config_defaults_and_overrides(): void {
		$config = Config::from_environment( new FakeEnvironment(), 'https://www.acme.example/blog/' );
		$this->assertSame( 'null', $config->provider );
		$this->assertSame( 'www-acme-example', $config->tag_namespace );
		$this->assertSame( 'home_url', $config->namespace_origin );
		$this->assertSame( 'x-cache-tags', $config->header_name );

		$config = Config::from_environment(
			new FakeEnvironment(
				array(
					'EDGE_CACHE_TAGS_CLOUDFRONT_DISTRIBUTION_ID' => 'e2example123',
					'EDGE_CACHE_TAGS_HEADER' => 'X-My-Tags',
				),
				array(
					'EDGE_CACHE_TAGS_NAMESPACE'      => 'Shop.Acme',
					'EDGE_CACHE_TAGS_MAX_PURGE_TAGS' => '20',
					'EDGE_CACHE_TAGS_HEADER'         => 'ignored-env-value',
				)
			),
			'https://www.acme.example/'
		);
		$this->assertSame( 'cloudfront', $config->provider );
		$this->assertSame( 'E2EXAMPLE123', $config->distribution_id );
		$this->assertSame( 'shop-acme', $config->tag_namespace );
		$this->assertSame( 'setting', $config->namespace_origin );
		$this->assertSame( 'x-my-tags', $config->header_name, 'constant wins over env' );
		$this->assertSame( 20, $config->max_purge_tags );
	}

	public function test_invalid_header_falls_back_to_default(): void {
		$config = Config::from_environment( new FakeEnvironment( array( 'EDGE_CACHE_TAGS_HEADER' => "x-bad\r\nset-cookie: a" ) ), 'https://acme.example/' );
		$this->assertSame( 'x-cache-tags', $config->header_name );
	}
}
