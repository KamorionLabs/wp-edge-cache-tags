<?php
/**
 * Queue dedupe, collapse, batching, retries and the no-wildcard guarantee.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Unit;

use KamorionLabs\EdgeCacheTags\Provider\PurgeResult;
use KamorionLabs\EdgeCacheTags\Purge\PendingPurges;
use KamorionLabs\EdgeCacheTags\Purge\PurgeLog;
use KamorionLabs\EdgeCacheTags\Purge\PurgeQueue;
use KamorionLabs\EdgeCacheTags\Purge\Purger;
use KamorionLabs\EdgeCacheTags\Purge\RetryPolicy;
use KamorionLabs\EdgeCacheTags\Support\FixedClock;
use KamorionLabs\EdgeCacheTags\Support\MemoryStore;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;
use KamorionLabs\EdgeCacheTags\Tests\Support\RecordingScheduler;
use KamorionLabs\EdgeCacheTags\Tests\Support\ScriptedProvider;
use PHPUnit\Framework\TestCase;

final class PurgerTest extends TestCase {

	private TagFormatter $formatter;
	private ScriptedProvider $provider;
	private FixedClock $clock;
	private MemoryStore $store;
	private PurgeLog $log;
	private RecordingScheduler $scheduler;

	protected function setUp(): void {
		$this->formatter = new TagFormatter( 'www-acme-example' );
		$this->provider  = new ScriptedProvider( $this->formatter );
		$this->clock     = new FixedClock( '2026-10-27T12:00:00Z' );
		$this->store     = new MemoryStore();
		$this->log       = new PurgeLog( $this->store, $this->clock, 3 );
		$this->scheduler = new RecordingScheduler();
	}

	private function purger( int $max = 100 ): Purger {
		return new Purger( $this->provider, $this->formatter, $this->log, $max );
	}

	private function queue( float $elapsed = 0.1, int $max = 100 ): PurgeQueue {
		return new PurgeQueue( $this->purger( $max ), $this->scheduler, static fn() => $elapsed, 20.0 );
	}

	public function test_queue_deduplicates_and_flushes_once(): void {
		$queue = $this->queue();
		$queue->add( array( 'post-1', 'home', 'term-3' ) );
		$queue->add( 'post-1' );
		$queue->add( array( 'HOME', 'www-acme-example:term-3' ) );

		$outcome = $queue->flush();

		$this->assertNotNull( $outcome );
		$this->assertCount( 1, $this->provider->calls );
		$this->assertSame( array( 'www-acme-example:post-1', 'www-acme-example:home', 'www-acme-example:term-3' ), $this->provider->calls[0] );
		$this->assertNull( $queue->flush(), 'queue is empty after flush' );
		$this->assertCount( 1, $this->provider->calls );
	}

	public function test_site_key_collapses_everything(): void {
		$queue = $this->queue();
		$queue->add( array( 'post-1', 'site', 'home' ) );
		$outcome = $queue->flush();
		$this->assertTrue( $outcome->collapsed );
		$this->assertSame( array( array( 'www-acme-example:site' ) ), $this->provider->calls );
	}

	public function test_overflow_falls_back_to_site_tag_never_wildcard(): void {
		$queue = $this->queue( 0.1, 10 );
		for ( $i = 0; $i < 11; $i++ ) {
			$queue->add( 'post-' . $i );
		}
		$outcome = $queue->flush();
		$this->assertTrue( $outcome->collapsed );
		$this->assertSame( array( array( 'www-acme-example:site' ) ), $this->provider->calls );
	}

	public function test_garbage_keys_never_reach_the_provider(): void {
		$queue = $this->queue();
		$queue->add( array( '/*', '*', '', 'other-namespace:post-1' ) );
		$queue->flush();
		foreach ( $this->provider->calls as $call ) {
			foreach ( $call as $tag ) {
				$this->assertTrue( TagFormatter::is_valid_tag( $tag ), $tag );
				$this->assertStringNotContainsString( '*', $tag );
				$this->assertStringStartsWith( 'www-acme-example:', $tag );
			}
		}
		$this->assertSame( array( array( 'www-acme-example:other-namespace-post-1' ) ), $this->provider->calls );
	}

	public function test_batches_respect_provider_limit(): void {
		$this->provider = new ScriptedProvider( $this->formatter, 4 );
		$keys           = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$keys[] = 'post-' . $i;
		}
		$outcome = $this->purger()->purge( $keys, 'test' );
		$this->assertSame( array( 4, 4, 2 ), array_map( 'count', $this->provider->calls ) );
		$this->assertCount( 3, $outcome->results );
		$this->assertTrue( $outcome->success() );
	}

	public function test_retryable_failure_is_handed_to_cron_with_backoff(): void {
		$this->provider->script = static fn( array $tags ) => PurgeResult::failed( $tags, 'HTTP 503', true );
		$queue                  = $this->queue();
		$queue->add( array( 'post-1', 'home' ) );
		$outcome = $queue->flush();

		$this->assertFalse( $outcome->success() );
		$this->assertSame(
			array(
				array(
					'keys'    => array( 'post-1', 'home' ),
					'attempt' => 1,
					'delay'   => 60,
				),
			),
			$this->scheduler->deferred
		);
		$entry = $this->log->entries()[0];
		$this->assertFalse( $entry['ok'] );
		$this->assertSame( 'HTTP 503', $entry['error'] );
	}

	public function test_non_retryable_failure_is_only_logged(): void {
		$this->provider->script = static fn( array $tags ) => PurgeResult::failed( $tags, 'HTTP 403 AccessDenied', false );
		$queue                  = $this->queue();
		$queue->add( 'post-1' );
		$queue->flush();
		$this->assertSame( array(), $this->scheduler->deferred );
	}

	public function test_long_request_hands_off_without_calling_cdn(): void {
		$queue = $this->queue( 25.0 );
		$queue->add( array( 'post-1', 'post-1', 'home' ) );
		$this->assertNull( $queue->flush() );
		$this->assertSame( array(), $this->provider->calls );
		$this->assertSame( array( 'post-1', 'home' ), $this->scheduler->deferred[0]['keys'] );
		$this->assertSame( 0, $this->scheduler->deferred[0]['delay'] );
	}

	public function test_pending_purges_retry_then_give_up(): void {
		$scheduled              = array();
		$pending                = new PendingPurges(
			$this->store,
			$this->clock,
			static function ( int $timestamp ) use ( &$scheduled ): void {
				$scheduled[] = $timestamp;
			}
		);
		$this->provider->script = static fn( array $tags ) => PurgeResult::failed( $tags, 'throttled', true );

		$pending->defer( array( 'post-1' ), 1, 60 );
		$pending->defer( array( 'post-2', 'post-1' ), 1, 600 );
		$state = $pending->state();
		$this->assertSame( array( 'post-1', 'post-2' ), $state['keys'] );
		$this->assertSame( $this->clock->now()->getTimestamp() + 60, $state['run_at'], 'earliest run wins' );

		for ( $attempt = 1; $attempt <= RetryPolicy::MAX_ATTEMPTS; $attempt++ ) {
			$pending->process( $this->purger() );
		}
		$this->assertSame(
			array(
				'keys'    => array(),
				'attempt' => 0,
				'run_at'  => 0,
			),
			$pending->state()
		);
		$this->assertCount( RetryPolicy::MAX_ATTEMPTS, $this->provider->calls );
		$this->assertStringContainsString( 'Giving up after 5 attempts', (string) $this->log->entries()[0]['error'] );
		$this->assertNull( $pending->process( $this->purger() ) );
	}

	public function test_backoff(): void {
		$this->assertSame( array( 0, 60, 120, 240, 480, 960 ), array_map( array( RetryPolicy::class, 'delay' ), array( 0, 1, 2, 3, 4, 5 ) ) );
		$this->assertSame( RetryPolicy::MAX_DELAY, RetryPolicy::delay( 30 ) );
	}

	public function test_log_is_capped_newest_first(): void {
		$purger = $this->purger();
		foreach ( array( 'post-1', 'post-2', 'post-3', 'post-4' ) as $key ) {
			$purger->purge( array( $key ), 'test' );
		}
		$entries = $this->log->entries();
		$this->assertCount( 3, $entries );
		$this->assertSame( array( 'www-acme-example:post-4' ), $entries[0]['tags'] );
		$this->assertSame( 'I4', $entries[0]['id'] );
	}

	public function test_provider_exception_is_contained(): void {
		$this->provider->script = static function (): PurgeResult {
			throw new \RuntimeException( 'boom' );
		};
		$outcome                = $this->purger()->purge( array( 'post-1' ), 'test' );
		$this->assertFalse( $outcome->success() );
		$this->assertSame( array(), $outcome->retry_keys );
		$this->assertStringContainsString( 'boom', $outcome->errors()[0] );
	}
}
