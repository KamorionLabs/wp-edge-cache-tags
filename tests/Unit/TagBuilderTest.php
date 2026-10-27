<?php
/**
 * Limits and coarse fallback.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Unit;

use KamorionLabs\EdgeCacheTags\Tags\TagBuilder;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;
use PHPUnit\Framework\TestCase;

final class TagBuilderTest extends TestCase {

	private TagFormatter $formatter;

	protected function setUp(): void {
		$this->formatter = new TagFormatter( 'www-acme-example' );
	}

	private function listing( int $posts ): TagBuilder {
		$builder = ( new TagBuilder() )->set_primary( 'term-7' );
		for ( $i = 1; $i <= $posts; $i++ ) {
			$builder->add_detail( 'post-' . $i, 0 === $i % 2 ? 'archive-post' : 'archive-product' );
		}
		return $builder;
	}

	public function test_site_is_always_first(): void {
		$resolution = ( new TagBuilder() )->add( 'home' )->resolve( $this->formatter, 50, 4000 );
		$this->assertSame( array( 'www-acme-example:site', 'www-acme-example:home' ), $resolution->tags );
		$this->assertSame( 'www-acme-example:site,www-acme-example:home', $resolution->header_value() );
		$this->assertFalse( $resolution->degraded );
	}

	public function test_listing_within_limit_keeps_every_post(): void {
		$resolution = $this->listing( 10 )->resolve( $this->formatter, 50, 4000 );
		$this->assertCount( 12, $resolution->tags );
		$this->assertContains( 'post-10', $resolution->keys );
		$this->assertNotContains( 'archive-post', $resolution->keys, 'fallback keys only appear on overflow' );
		$this->assertFalse( $resolution->degraded );
	}

	public function test_listing_over_limit_falls_back_to_archive_tags(): void {
		$resolution = $this->listing( 60 )->resolve( $this->formatter, 50, 4000 );
		$this->assertTrue( $resolution->degraded );
		$this->assertSame( array( 'site', 'term-7', 'archive-product', 'archive-post' ), $resolution->keys );
		$this->assertCount( 60, $resolution->dropped );
	}

	public function test_byte_budget_triggers_fallback(): void {
		$resolution = $this->listing( 10 )->resolve( $this->formatter, 50, 200 );
		$this->assertTrue( $resolution->degraded );
		$this->assertLessThanOrEqual( 200, strlen( $resolution->header_value() ) );
		$this->assertContains( 'archive-post', $resolution->keys );
	}

	public function test_last_resort_keeps_site(): void {
		$builder = new TagBuilder();
		for ( $i = 0; $i < 10; $i++ ) {
			$builder->add( 'essential-' . $i );
		}
		$resolution = $builder->resolve( $this->formatter, 3, 4000 );
		$this->assertTrue( $resolution->degraded );
		$this->assertSame( array( 'site', 'essential-0', 'essential-1' ), $resolution->keys );
		$this->assertSame( 'site', ( new TagBuilder() )->resolve( $this->formatter, 1, 10 )->keys[0] );
	}

	public function test_never_exceeds_limits(): void {
		foreach ( array( 1, 5, 49, 50, 51, 500 ) as $posts ) {
			foreach ( array( array( 50, 4000 ), array( 10, 4000 ), array( 50, 300 ) ) as $limits ) {
				$resolution = $this->listing( $posts )->resolve( $this->formatter, $limits[0], $limits[1] );
				$this->assertLessThanOrEqual( $limits[0], count( $resolution->tags ) );
				$this->assertLessThanOrEqual( $limits[1], strlen( $resolution->header_value() ) );
				$this->assertSame( 'www-acme-example:site', $resolution->tags[0] );
			}
		}
	}

	public function test_page_purge_keys_prefer_primary_and_never_site(): void {
		$this->assertSame( array( 'term-7' ), $this->listing( 3 )->resolve( $this->formatter, 50, 4000 )->page_purge_keys() );
		$this->assertSame( array( 'feed' ), ( new TagBuilder() )->add( 'feed' )->resolve( $this->formatter, 50, 4000 )->page_purge_keys() );
		$this->assertSame( array(), ( new TagBuilder() )->resolve( $this->formatter, 50, 4000 )->page_purge_keys() );
	}

	public function test_numeric_keys_stay_strings(): void {
		$resolution = ( new TagBuilder() )->set_primary( '404' )->resolve( $this->formatter, 50, 4000 );
		$this->assertSame( array( 'site', '404' ), $resolution->keys );
		$this->assertSame( array( '404' ), $resolution->page_purge_keys() );
	}
}
