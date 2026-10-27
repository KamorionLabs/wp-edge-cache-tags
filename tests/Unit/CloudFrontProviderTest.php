<?php
/**
 * CloudFront CreateInvalidation request and response handling.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Unit;

use KamorionLabs\EdgeCacheTags\Aws\CredentialChain;
use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\MemoryCredentialCache;
use KamorionLabs\EdgeCacheTags\Aws\Source\CallbackSource;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Http\HttpResponse;
use KamorionLabs\EdgeCacheTags\Provider\CloudFrontProvider;
use KamorionLabs\EdgeCacheTags\Support\FixedClock;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;
use KamorionLabs\EdgeCacheTags\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class CloudFrontProviderTest extends TestCase {

	private const URL = 'https://cloudfront.amazonaws.com/2020-05-31/distribution/E2EXAMPLE123/invalidation';

	private FakeHttpClient $http;

	protected function setUp(): void {
		$this->http = new FakeHttpClient();
	}

	private function provider( ?string $distribution = 'E2EXAMPLE123', ?string $token = null ): CloudFrontProvider {
		$clock = new FixedClock( '2026-10-27T12:00:00Z' );
		$chain = new CredentialChain(
			array( new CallbackSource( static fn() => new Credentials( 'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', $token ) ) ),
			new MemoryCredentialCache( $clock ),
			$clock
		);
		return new CloudFrontProvider( new TagFormatter( 'www-acme-example' ), 'x-cache-tags', $distribution, $chain, $this->http, $clock, static fn() => 'ref-123' );
	}

	public function test_create_invalidation_request_matches_botocore_reference(): void {
		$this->http->on( 'POST', self::URL, new HttpResponse( 201, '<Invalidation><Id>I2J0I21PCUYOIK</Id><Status>InProgress</Status></Invalidation>' ) );

		$result = $this->provider()->purge( array( 'www-acme-example:post-42', 'www-acme-example:home' ) );

		$this->assertTrue( $result->success );
		$this->assertSame( 'I2J0I21PCUYOIK', $result->id );
		$request = $this->http->requests[0];
		$this->assertSame( 'POST', $request['method'] );
		$this->assertStringContainsString( '<Quantity>2</Quantity><Items><Path>#www-acme-example:post-42</Path><Path>#www-acme-example:home</Path></Items>', $request['body'] );
		$this->assertStringContainsString( '<CallerReference>ref-123</CallerReference>', $request['body'] );
		$this->assertStringEndsWith( 'Signature=248a07510b6336d50b593563c643668f65fa0182cff123233a489d5bd534c240', $request['headers']['Authorization'] );
	}

	public function test_session_token_is_sent_and_signed(): void {
		$this->http->on( 'POST', self::URL, new HttpResponse( 201, '<Invalidation><Id>X</Id></Invalidation>' ) );
		$this->provider( 'E2EXAMPLE123', 'SESSIONTOKENEXAMPLE' )->purge( array( 'www-acme-example:post-42', 'www-acme-example:home' ) );
		$headers = $this->http->requests[0]['headers'];
		$this->assertSame( 'SESSIONTOKENEXAMPLE', $headers['X-Amz-Security-Token'] );
		$this->assertStringEndsWith( 'Signature=d66ac0c88f628b6351110c0f880f06cd1599d1c5e07444659e740d977cbaa608', $headers['Authorization'] );
	}

	public function test_never_builds_wildcard_or_plain_paths(): void {
		foreach ( array( '/*', '*', 'www-acme-example:*', '/index.html', '' ) as $bad ) {
			try {
				$this->provider()->purge( array( $bad ) );
				$this->fail( 'Accepted ' . $bad );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertSame( 'Invalid cache tag.', $e->getMessage() );
			}
			try {
				CloudFrontProvider::paths( array( $bad ) );
				$this->fail( 'Built a path for ' . $bad );
			} catch ( \LogicException $e ) {
				$this->assertStringContainsString( 'non-tag', $e->getMessage() );
			}
		}
		$this->assertSame( array(), $this->http->requests );
		$this->assertSame( array( '#ns:site' ), CloudFrontProvider::paths( array( 'ns:site' ) ) );
	}

	public function test_purge_all_is_the_site_tag(): void {
		$this->http->on( 'POST', self::URL, new HttpResponse( 201, '<Invalidation><Id>ALL</Id></Invalidation>' ) );
		$result = $this->provider()->purge_all();
		$this->assertSame( array( 'www-acme-example:site' ), $result->tags );
		$this->assertStringContainsString( '<Path>#www-acme-example:site</Path>', $this->http->requests[0]['body'] );
		$this->assertStringNotContainsString( '*', $this->http->requests[0]['body'] );
	}

	public function test_error_classification(): void {
		$this->http->on(
			'POST',
			self::URL,
			new HttpResponse( 403, '<ErrorResponse><Error><Code>AccessDenied</Code><Message>User is not authorized</Message></Error></ErrorResponse>' ),
			new HttpResponse( 400, '<ErrorResponse><Error><Code>TooManyInvalidationsInProgress</Code><Message>slow down</Message></Error></ErrorResponse>' ),
			new HttpResponse( 503, '' ),
			new HttpException( 'Connection timed out' )
		);
		$provider = $this->provider();
		$tags     = array( 'www-acme-example:post-1' );

		$denied = $provider->purge( $tags );
		$this->assertFalse( $denied->success );
		$this->assertFalse( $denied->retryable );
		$this->assertSame( 'HTTP 403 AccessDenied: User is not authorized', $denied->error );

		$this->assertTrue( $provider->purge( $tags )->retryable );
		$this->assertTrue( $provider->purge( $tags )->retryable );
		$timeout = $provider->purge( $tags );
		$this->assertTrue( $timeout->retryable );
		$this->assertStringContainsString( 'Connection timed out', (string) $timeout->error );
	}

	public function test_missing_distribution_is_not_retryable(): void {
		$result = $this->provider( null )->purge( array( 'www-acme-example:post-1' ) );
		$this->assertFalse( $result->success );
		$this->assertFalse( $result->retryable );
		$this->assertSame( array(), $this->http->requests );
	}

	public function test_batch_size_is_enforced(): void {
		$tags = array();
		for ( $i = 0; $i <= CloudFrontProvider::MAX_PATHS; $i++ ) {
			$tags[] = 'www-acme-example:post-' . $i;
		}
		$this->expectException( \InvalidArgumentException::class );
		$this->provider()->purge( $tags );
	}

	public function test_get_invalidation(): void {
		$this->http->on( 'GET', self::URL . '/I2J0I21PCUYOIK', new HttpResponse( 200, '<Invalidation><Id>I2J0I21PCUYOIK</Id><Status>Completed</Status><CreateTime>2026-10-27T12:00:00Z</CreateTime></Invalidation>' ) );
		$status = $this->provider()->get_invalidation( 'I2J0I21PCUYOIK' );
		$this->assertSame( 'Completed', $status['status'] );
		$this->assertNull( $status['error'] );
		$this->assertArrayNotHasKey( 'Content-Type', $this->http->requests[0]['headers'] );
	}
}
