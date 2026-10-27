<?php
/**
 * Amazon CloudFront cache tag invalidation.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Provider;

use KamorionLabs\EdgeCacheTags\Aws\CredentialChain;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\SigV4Signer;
use KamorionLabs\EdgeCacheTags\Aws\Source\WebIdentitySource;
use KamorionLabs\EdgeCacheTags\Http\HttpClient;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Http\HttpResponse;
use KamorionLabs\EdgeCacheTags\Support\Clock;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * CreateInvalidation with `#<tag>` path items (exact tag match).
 */
final class CloudFrontProvider extends AbstractProvider {

	public const ENDPOINT       = 'https://cloudfront.amazonaws.com/2020-05-31';
	public const XMLNS          = 'http://cloudfront.amazonaws.com/doc/2020-05-31/';
	public const MAX_TAGS       = 50;
	public const MAX_PATHS      = 3000;
	private const REGION        = 'us-east-1';
	private const SERVICE       = 'cloudfront';
	private const RETRYABLE_4XX = array( 'Throttling', 'ThrottlingException', 'TooManyInvalidationsInProgress', 'ExpiredToken', 'RequestExpired', 'ServiceUnavailable' );

	/**
	 * Caller reference generator.
	 *
	 * @var callable(): string
	 */
	private $caller_reference;

	/**
	 * Constructor.
	 *
	 * @param TagFormatter    $formatter        Formatter.
	 * @param string          $header_name      Header name.
	 * @param ?string         $distribution_id  Distribution id.
	 * @param CredentialChain $credentials      Credentials chain.
	 * @param HttpClient      $http             HTTP client.
	 * @param Clock           $clock            Clock.
	 * @param ?callable       $caller_reference Caller reference generator (tests).
	 */
	public function __construct(
		TagFormatter $formatter,
		string $header_name,
		private ?string $distribution_id,
		private CredentialChain $credentials,
		private HttpClient $http,
		private Clock $clock,
		?callable $caller_reference = null
	) {
		parent::__construct( $formatter, $header_name );
		$this->caller_reference = $caller_reference ?? static function (): string {
			return 'edge-cache-tags-' . bin2hex( random_bytes( 12 ) );
		};
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'cloudfront';
	}

	/**
	 * {@inheritDoc}
	 */
	public function max_tags_per_object(): int {
		return self::MAX_TAGS;
	}

	/**
	 * {@inheritDoc}
	 */
	public function max_tags_per_purge(): int {
		return self::MAX_PATHS;
	}

	/**
	 * Invalidation path items for tags: `#<tag>`.
	 *
	 * @param string[] $tags Tags.
	 * @return string[]
	 * @throws \LogicException If an item could ever be a wildcard or a plain path.
	 */
	public static function paths( array $tags ): array {
		$paths = array();
		foreach ( $tags as $tag ) {
			$path = '#' . $tag;
			if ( str_contains( $path, '*' ) || ! str_starts_with( $path, '#' ) || ! TagFormatter::is_valid_tag( $tag ) ) {
				throw new \LogicException( 'Refusing to build a non-tag invalidation path.' );
			}
			$paths[] = $path;
		}
		return $paths;
	}

	/**
	 * CreateInvalidation XML body.
	 *
	 * @param string[] $tags             Tags.
	 * @param string   $caller_reference Unique caller reference.
	 */
	public static function invalidation_body( array $tags, string $caller_reference ): string {
		$items = '';
		$paths = self::paths( $tags );
		foreach ( $paths as $path ) {
			$items .= '<Path>' . htmlspecialchars( $path, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</Path>';
		}
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<InvalidationBatch xmlns="' . self::XMLNS . '">'
			. '<Paths><Quantity>' . count( $paths ) . '</Quantity><Items>' . $items . '</Items></Paths>'
			. '<CallerReference>' . htmlspecialchars( $caller_reference, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</CallerReference>'
			. '</InvalidationBatch>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $tags Tags.
	 */
	public function purge( array $tags ): PurgeResult {
		$tags = array_values( $tags );
		$this->assert_tags( $tags );

		if ( null === $this->distribution_id || 1 !== preg_match( '/^[A-Z0-9]+$/', $this->distribution_id ) ) {
			return PurgeResult::failed( $tags, 'EDGE_CACHE_TAGS_CLOUDFRONT_DISTRIBUTION_ID is missing or invalid.', false );
		}

		$url  = self::ENDPOINT . '/distribution/' . rawurlencode( $this->distribution_id ) . '/invalidation';
		$body = self::invalidation_body( $tags, (string) call_user_func( $this->caller_reference ) );

		try {
			$response = $this->send( 'POST', $url, $body );
		} catch ( CredentialsException $e ) {
			return PurgeResult::failed( $tags, 'AWS credentials: ' . $e->getMessage(), true );
		} catch ( HttpException $e ) {
			return PurgeResult::failed( $tags, 'CloudFront unreachable: ' . $e->getMessage(), true );
		}

		if ( 201 === $response->status || 200 === $response->status ) {
			return PurgeResult::ok( $tags, WebIdentitySource::xml_value( $response->body, 'Id' ) );
		}

		$code    = WebIdentitySource::xml_value( $response->body, 'Code' ) ?? 'Unknown';
		$message = WebIdentitySource::xml_value( $response->body, 'Message' ) ?? '';
		if ( in_array( $code, array( 'ExpiredToken', 'InvalidClientTokenId' ), true ) ) {
			$this->credentials->forget();
		}
		$retryable = $response->status >= 500 || 429 === $response->status || in_array( $code, self::RETRYABLE_4XX, true );

		return PurgeResult::failed( $tags, trim( sprintf( 'HTTP %d %s: %s', $response->status, $code, $message ) ), $retryable );
	}

	/**
	 * GetInvalidation status (InProgress / Completed).
	 *
	 * @param string $invalidation_id Invalidation id.
	 * @return array{status: ?string, create_time: ?string, error: ?string}
	 */
	public function get_invalidation( string $invalidation_id ): array {
		if ( null === $this->distribution_id || 1 !== preg_match( '/^[A-Z0-9]+$/', $invalidation_id ) ) {
			return array(
				'status'      => null,
				'create_time' => null,
				'error'       => 'Invalid distribution or invalidation id.',
			);
		}
		$url = self::ENDPOINT . '/distribution/' . rawurlencode( $this->distribution_id ) . '/invalidation/' . rawurlencode( $invalidation_id );
		try {
			$response = $this->send( 'GET', $url, '' );
		} catch ( \RuntimeException $e ) {
			return array(
				'status'      => null,
				'create_time' => null,
				'error'       => $e->getMessage(),
			);
		}
		return array(
			'status'      => WebIdentitySource::xml_value( $response->body, 'Status' ),
			'create_time' => WebIdentitySource::xml_value( $response->body, 'CreateTime' ),
			'error'       => $response->is_success() ? null : sprintf( 'HTTP %d %s', $response->status, WebIdentitySource::xml_value( $response->body, 'Code' ) ?? '' ),
		);
	}

	/**
	 * Signs and sends a request.
	 *
	 * @param string $method Method.
	 * @param string $url    URL.
	 * @param string $body   Body.
	 * @throws CredentialsException When credentials cannot be resolved.
	 * @throws HttpException On transport errors.
	 */
	private function send( string $method, string $url, string $body ): HttpResponse {
		$headers = '' === $body ? array() : array( 'Content-Type' => 'application/xml' );
		$signed  = ( new SigV4Signer() )->sign( $method, $url, $headers, $body, $this->credentials->resolve(), self::REGION, self::SERVICE, $this->clock->now() );
		return $this->http->request( $method, $url, $signed, $body, 10.0 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function describe(): array {
		$source = $this->credentials->detect();
		return array(
			'provider'           => 'cloudfront',
			'distribution_id'    => $this->distribution_id,
			'credentials_source' => null === $source ? 'none' : $source->name(),
			'credentials_chain'  => implode( ' > ', $this->credentials->source_names() ),
		);
	}

	/**
	 * Credentials chain (status command).
	 */
	public function credentials(): CredentialChain {
		return $this->credentials;
	}
}
