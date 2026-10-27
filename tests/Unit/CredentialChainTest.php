<?php
/**
 * Credential chain with mocked HTTP.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Unit;

use KamorionLabs\EdgeCacheTags\Aws\CredentialChain;
use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\MemoryCredentialCache;
use KamorionLabs\EdgeCacheTags\Aws\Source\CallbackSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\ContainerSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\ImdsSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\StaticSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\WebIdentitySource;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Http\HttpResponse;
use KamorionLabs\EdgeCacheTags\Support\FixedClock;
use KamorionLabs\EdgeCacheTags\Tests\Support\FakeEnvironment;
use KamorionLabs\EdgeCacheTags\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class CredentialChainTest extends TestCase {

	private FakeEnvironment $env;
	private FakeHttpClient $http;
	private FixedClock $clock;
	private MemoryCredentialCache $cache;

	/**
	 * @var string[]
	 */
	private array $files = array();

	protected function setUp(): void {
		$this->env   = new FakeEnvironment();
		$this->http  = new FakeHttpClient();
		$this->clock = new FixedClock( '2026-10-27T12:00:00Z' );
		$this->cache = new MemoryCredentialCache( $this->clock );
	}

	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
	}

	private function file( string $contents ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'ect' );
		file_put_contents( $file, $contents );
		$this->files[] = $file;
		return $file;
	}

	private function chain( ?callable $filter = null ): CredentialChain {
		return new CredentialChain(
			array(
				new CallbackSource( $filter ?? static fn() => null ),
				StaticSource::constants( $this->env ),
				StaticSource::environment( $this->env ),
				new ContainerSource( $this->env, $this->http ),
				new WebIdentitySource( $this->env, $this->http, $this->clock ),
				new ImdsSource( $this->env, $this->http ),
			),
			$this->cache,
			$this->clock
		);
	}

	private static function json_credentials( string $key, string $expiration ): HttpResponse {
		return new HttpResponse(
			200,
			(string) json_encode(
				array(
					'AccessKeyId'     => $key,
					'SecretAccessKey' => 'secret-' . $key,
					'Token'           => 'token-' . $key,
					'Expiration'      => $expiration,
				)
			)
		);
	}

	public function test_constants_win_over_everything(): void {
		$this->env->constants = array(
			'EDGE_CACHE_TAGS_AWS_ACCESS_KEY_ID'     => 'AKIACONSTANT0001',
			'EDGE_CACHE_TAGS_AWS_SECRET_ACCESS_KEY' => 'constant-secret',
		);
		$this->env->env       = array(
			'AWS_ACCESS_KEY_ID'     => 'AKIAENV',
			'AWS_SECRET_ACCESS_KEY' => 'env-secret',
		);
		$credentials          = $this->chain()->resolve();
		$this->assertSame( 'constants', $credentials->source );
		$this->assertSame( 'AKIACONSTANT0001', $credentials->access_key_id );
		$this->assertNull( $credentials->expires_at );
		$this->assertSame( 'AKIA********0001', $credentials->masked_access_key_id() );
		$this->assertSame( array(), $this->http->requests );
	}

	public function test_filter_overrides_chain(): void {
		$this->env->env = array(
			'AWS_ACCESS_KEY_ID'     => 'AKIAENV',
			'AWS_SECRET_ACCESS_KEY' => 'env-secret',
		);
		$credentials    = $this->chain( static fn() => new Credentials( 'AKIAFILTER', 's', null, null, 'filter' ) )->resolve();
		$this->assertSame( 'AKIAFILTER', $credentials->access_key_id );
	}

	public function test_environment_variables_with_session_token(): void {
		$this->env->env = array(
			'AWS_ACCESS_KEY_ID'     => 'ASIAENV',
			'AWS_SECRET_ACCESS_KEY' => 'env-secret',
			'AWS_SESSION_TOKEN'     => 'env-token',
		);
		$credentials    = $this->chain()->resolve();
		$this->assertSame( 'env', $credentials->source );
		$this->assertSame( 'env-token', $credentials->session_token );
	}

	public function test_half_configured_static_source_fails_loudly(): void {
		$this->env->env = array( 'AWS_ACCESS_KEY_ID' => 'AKIAENV' );
		$this->expectException( CredentialsException::class );
		$this->chain()->resolve();
	}

	public function test_pod_identity_container_credentials_are_cached(): void {
		$token_file     = $this->file( "pod-identity-jwt\n" );
		$this->env->env = array(
			'AWS_CONTAINER_CREDENTIALS_FULL_URI'     => 'http://169.254.170.23/v1/credentials',
			'AWS_CONTAINER_AUTHORIZATION_TOKEN_FILE' => $token_file,
		);
		$this->http->on( 'GET', 'http://169.254.170.23/v1/credentials', self::json_credentials( 'ASIAPOD', '2026-10-27T18:00:00Z' ) );

		$chain = $this->chain();
		$this->assertSame( 'container', $chain->detect()?->name() );
		$credentials = $chain->resolve();
		$this->assertSame( 'ASIAPOD', $credentials->access_key_id );
		$this->assertSame( 'token-ASIAPOD', $credentials->session_token );
		$this->assertSame( strtotime( '2026-10-27T18:00:00Z' ), $credentials->expires_at );
		$this->assertSame( 'pod-identity-jwt', $this->http->requests[0]['headers']['Authorization'] );

		// A fresh chain (next request) reuses the cache without HTTP.
		$this->chain()->resolve();
		$this->assertCount( 1, $this->http->requests );

		// Shortly before expiry the credentials are refreshed.
		$this->clock->advance( 6 * 3600 - CredentialChain::REFRESH_MARGIN + 1 );
		$this->http->on( 'GET', 'http://169.254.170.23/v1/credentials', self::json_credentials( 'ASIAPOD2', '2026-10-28T00:00:00Z' ) );
		$this->assertSame( 'ASIAPOD2', $this->chain()->resolve()->access_key_id );
	}

	public function test_ecs_relative_uri(): void {
		$this->env->env = array( 'AWS_CONTAINER_CREDENTIALS_RELATIVE_URI' => '/v2/credentials/abc' );
		$this->http->on( 'GET', 'http://169.254.170.2/v2/credentials/abc', self::json_credentials( 'ASIAECS', '2026-10-27T18:00:00Z' ) );
		$this->assertSame( 'ASIAECS', $this->chain()->resolve()->access_key_id );
	}

	public function test_container_full_uri_must_be_safe(): void {
		$this->assertTrue( ContainerSource::is_allowed_endpoint( 'http://169.254.170.23/v1/credentials' ) );
		$this->assertTrue( ContainerSource::is_allowed_endpoint( 'http://127.0.0.1:8080/creds' ) );
		$this->assertTrue( ContainerSource::is_allowed_endpoint( 'https://creds.acme.example/' ) );
		$this->assertFalse( ContainerSource::is_allowed_endpoint( 'http://creds.acme.example/' ) );
		$this->assertFalse( ContainerSource::is_allowed_endpoint( 'file:///etc/passwd' ) );

		$this->env->env = array( 'AWS_CONTAINER_CREDENTIALS_FULL_URI' => 'http://evil.acme.example/' );
		$this->expectException( CredentialsException::class );
		$this->chain()->resolve();
	}

	public function test_irsa_web_identity(): void {
		$this->env->env = array(
			'AWS_WEB_IDENTITY_TOKEN_FILE' => $this->file( 'irsa-jwt' ),
			'AWS_ROLE_ARN'                => 'arn:aws:iam::111122223333:role/edge-cache-tags',
			'AWS_REGION'                  => 'eu-west-1',
		);
		$xml            = '<AssumeRoleWithWebIdentityResponse xmlns="https://sts.amazonaws.com/doc/2011-06-15/"><AssumeRoleWithWebIdentityResult>'
			. '<Credentials><AccessKeyId>ASIAIRSA</AccessKeyId><SecretAccessKey>irsa-secret</SecretAccessKey>'
			. '<SessionToken>irsa-token</SessionToken><Expiration>2026-10-27T13:00:00Z</Expiration></Credentials>'
			. '</AssumeRoleWithWebIdentityResult></AssumeRoleWithWebIdentityResponse>';
		$this->http->on( 'POST', 'https://sts.eu-west-1.amazonaws.com/', new HttpResponse( 200, $xml ) );

		$credentials = $this->chain()->resolve();
		$this->assertSame( 'web-identity', $credentials->source );
		$this->assertSame( 'irsa-token', $credentials->session_token );

		$request = $this->http->requests[0];
		$this->assertArrayNotHasKey( 'Authorization', $request['headers'], 'AssumeRoleWithWebIdentity is unsigned' );
		parse_str( $request['body'], $params );
		$this->assertSame( 'AssumeRoleWithWebIdentity', $params['Action'] );
		$this->assertSame( 'irsa-jwt', $params['WebIdentityToken'] );
		$this->assertSame( 'arn:aws:iam::111122223333:role/edge-cache-tags', $params['RoleArn'] );
	}

	public function test_irsa_sts_error(): void {
		$this->env->env = array(
			'AWS_WEB_IDENTITY_TOKEN_FILE' => $this->file( 'irsa-jwt' ),
			'AWS_ROLE_ARN'                => 'arn:aws:iam::111122223333:role/x',
		);
		$this->http->on( 'POST', 'https://sts.amazonaws.com/', new HttpResponse( 403, '<ErrorResponse><Error><Code>AccessDenied</Code></Error></ErrorResponse>' ) );
		$this->expectExceptionMessage( 'HTTP 403 AccessDenied' );
		$this->chain()->resolve();
	}

	public function test_imds_v2(): void {
		$this->http
			->on( 'PUT', 'http://169.254.169.254/latest/api/token', new HttpResponse( 200, 'imds-session' ) )
			->on( 'GET', 'http://169.254.169.254/latest/meta-data/iam/security-credentials/', new HttpResponse( 200, "web-role\n" ) )
			->on(
				'GET',
				'http://169.254.169.254/latest/meta-data/iam/security-credentials/web-role',
				new HttpResponse(
					200,
					'{"Code":"Success","AccessKeyId":"ASIAIMDS","SecretAccessKey":"imds-secret","Token":"imds-token","Expiration":"2026-10-27T18:00:00Z"}'
				)
			);
		$credentials = $this->chain()->resolve();
		$this->assertSame( 'imds', $credentials->source );
		$this->assertSame( 'imds-session', $this->http->requests[1]['headers']['X-aws-ec2-metadata-token'] );
		$this->assertSame( '21600', $this->http->requests[0]['headers']['X-aws-ec2-metadata-token-ttl-seconds'] );
	}

	public function test_imds_unreachable(): void {
		$this->http->on( 'PUT', 'http://169.254.169.254/latest/api/token', new HttpException( 'timeout' ) );
		$this->expectExceptionMessage( 'Instance metadata service unreachable' );
		$this->chain()->resolve();
	}

	public function test_nothing_configured(): void {
		$this->env->env = array( 'AWS_EC2_METADATA_DISABLED' => 'true' );
		$this->assertNull( $this->chain()->detect() );
		$this->expectExceptionMessage( 'No AWS credentials source is configured' );
		$this->chain()->resolve();
	}

	public function test_secrets_hidden_from_debug_output(): void {
		$dump = print_r( new Credentials( 'AKIAABCDEFGH1234', 'top-secret', 'top-token' ), true );
		$this->assertStringNotContainsString( 'top-secret', $dump );
		$this->assertStringNotContainsString( 'top-token', $dump );
	}
}
