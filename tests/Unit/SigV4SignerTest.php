<?php
/**
 * SigV4 signer against the AWS test suite and botocore-generated references.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Unit;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\SigV4Signer;
use KamorionLabs\EdgeCacheTags\Provider\CloudFrontProvider;
use PHPUnit\Framework\TestCase;

final class SigV4SignerTest extends TestCase {

	private const KEY    = 'AKIDEXAMPLE';
	private const SECRET = 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY';

	private function sign( string $method, string $url, array $headers, string $body, string $service, string $when, ?string $token = null ): array {
		return ( new SigV4Signer() )->sign(
			$method,
			$url,
			$headers,
			$body,
			new Credentials( self::KEY, self::SECRET, $token ),
			'us-east-1',
			$service,
			new \DateTimeImmutable( $when, new \DateTimeZone( 'UTC' ) )
		);
	}

	/**
	 * Vectors of the AWS SigV4 test suite (aws-sig-v4-test-suite), date 20150830T123600Z.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function suite_vectors(): array {
		return array(
			'get-vanilla'                      => array( 'GET', 'https://example.amazonaws.com/', '5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31' ),
			'post-vanilla'                     => array( 'POST', 'https://example.amazonaws.com/', '5da7c1a2acd57cee7505fc6676e4e544621c30862966e37dddb68e92efbe5d6b' ),
			'get-vanilla-query-order-key-case' => array( 'GET', 'https://example.amazonaws.com/?Param2=value2&Param1=value1', 'b97d918cfa904a5beff61c982a1b6f458b799221646efd99d3219ec94cdf2500' ),
		);
	}

	/**
	 * @dataProvider suite_vectors
	 */
	public function test_aws_test_suite_vectors( string $method, string $url, string $signature ): void {
		$headers = $this->sign( $method, $url, array(), '', 'service', '2015-08-30T12:36:00Z' );

		$this->assertSame(
			'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/service/aws4_request, SignedHeaders=host;x-amz-date, Signature=' . $signature,
			$headers['Authorization']
		);
		$this->assertSame( '20150830T123600Z', $headers['X-Amz-Date'] );
		$this->assertSame( 'example.amazonaws.com', $headers['Host'] );
	}

	public function test_iam_documentation_example(): void {
		$headers = $this->sign(
			'GET',
			'https://iam.amazonaws.com/?Action=ListUsers&Version=2010-05-08',
			array( 'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8' ),
			'',
			'iam',
			'2015-08-30T12:36:00Z'
		);
		$this->assertStringEndsWith( 'SignedHeaders=content-type;host;x-amz-date, Signature=5d672d79c15b13162d9279b0855cfba6789a8edb4c82c400e06b5924a6f2b5d7', $headers['Authorization'] );
	}

	public function test_signing_key_derivation(): void {
		$this->assertSame(
			'c4afb1cc5771d871763a393e44b703571b55cc28424d1a5e86da6ed3c154a4b9',
			bin2hex( SigV4Signer::signing_key( self::SECRET, '20150830', 'us-east-1', 'iam' ) )
		);
	}

	/**
	 * Reference values computed with botocore's SigV4Auth for the exact same request.
	 */
	public function test_cloudfront_create_invalidation_matches_botocore(): void {
		$body = CloudFrontProvider::invalidation_body( array( 'www-acme-example:post-42', 'www-acme-example:home' ), 'ref-123' );
		$url  = 'https://cloudfront.amazonaws.com/2020-05-31/distribution/E2EXAMPLE123/invalidation';

		$headers = $this->sign( 'POST', $url, array( 'Content-Type' => 'application/xml' ), $body, 'cloudfront', '2026-10-27T12:00:00Z' );
		$this->assertSame(
			'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20261027/us-east-1/cloudfront/aws4_request, SignedHeaders=content-type;host;x-amz-date, Signature=248a07510b6336d50b593563c643668f65fa0182cff123233a489d5bd534c240',
			$headers['Authorization']
		);

		$headers = $this->sign( 'POST', $url, array( 'Content-Type' => 'application/xml' ), $body, 'cloudfront', '2026-10-27T12:00:00Z', 'SESSIONTOKENEXAMPLE' );
		$this->assertSame( 'SESSIONTOKENEXAMPLE', $headers['X-Amz-Security-Token'] );
		$this->assertSame(
			'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20261027/us-east-1/cloudfront/aws4_request, SignedHeaders=content-type;host;x-amz-date;x-amz-security-token, Signature=d66ac0c88f628b6351110c0f880f06cd1599d1c5e07444659e740d977cbaa608',
			$headers['Authorization']
		);
	}

	public function test_canonical_helpers(): void {
		$this->assertSame( '/', SigV4Signer::canonical_uri( '' ) );
		$this->assertSame( '/example%20space/', SigV4Signer::canonical_uri( '/example space/' ) );
		$this->assertSame( 'a=1&b=&b=2', SigV4Signer::canonical_query( 'b=2&a=1&b' ) );
	}

	public function test_replaces_caller_supplied_auth_headers(): void {
		$headers = $this->sign(
			'GET',
			'https://example.amazonaws.com/',
			array(
				'authorization' => 'forged',
				'X-AMZ-DATE'    => 'x',
			),
			'',
			'service',
			'2015-08-30T12:36:00Z'
		);
		$this->assertArrayNotHasKey( 'authorization', $headers );
		$this->assertArrayNotHasKey( 'X-AMZ-DATE', $headers );
		$this->assertStringEndsWith( '5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31', $headers['Authorization'] );
	}
}
