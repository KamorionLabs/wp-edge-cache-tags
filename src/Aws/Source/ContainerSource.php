<?php
/**
 * ECS task role / EKS Pod Identity credentials.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws\Source;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\CredentialSource;
use KamorionLabs\EdgeCacheTags\Http\HttpClient;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Support\Environment;

/**
 * Container credentials endpoint (AWS_CONTAINER_CREDENTIALS_FULL_URI / _RELATIVE_URI).
 */
final class ContainerSource implements CredentialSource {

	private const ECS_HOST = 'http://169.254.170.2';

	/**
	 * Hosts allowed over plain HTTP (same rules as the AWS SDKs).
	 */
	private const ALLOWED_HTTP_HOSTS = array( '169.254.170.2', '169.254.170.23', 'fd00:ec2::23', '[fd00:ec2::23]', 'localhost' );

	/**
	 * Constructor.
	 *
	 * @param Environment $env  Environment.
	 * @param HttpClient  $http HTTP client.
	 */
	public function __construct( private Environment $env, private HttpClient $http ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'container';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return null !== $this->endpoint();
	}

	/**
	 * Endpoint URL from the environment.
	 */
	private function endpoint(): ?string {
		$relative = $this->env->env( 'AWS_CONTAINER_CREDENTIALS_RELATIVE_URI' );
		if ( null !== $relative ) {
			return self::ECS_HOST . '/' . ltrim( $relative, '/' );
		}
		return $this->env->env( 'AWS_CONTAINER_CREDENTIALS_FULL_URI' );
	}

	/**
	 * Whether a full URI is allowed.
	 *
	 * @param string $url URL.
	 */
	public static function is_allowed_endpoint( string $url ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class.
		$parts  = parse_url( $url );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( '' === $host ) {
			return false;
		}
		if ( 'https' === $scheme ) {
			return true;
		}
		if ( 'http' !== $scheme ) {
			return false;
		}
		if ( in_array( $host, self::ALLOWED_HTTP_HOSTS, true ) || '::1' === trim( $host, '[]' ) ) {
			return true;
		}
		return 1 === preg_match( '/^127\.\d{1,3}\.\d{1,3}\.\d{1,3}$/', $host );
	}

	/**
	 * Authorization token (file takes precedence, as in the SDKs).
	 *
	 * @throws CredentialsException When the token file is unreadable.
	 */
	private function token(): ?string {
		$file = $this->env->env( 'AWS_CONTAINER_AUTHORIZATION_TOKEN_FILE' );
		if ( null !== $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local token file.
			$token = is_readable( $file ) ? file_get_contents( $file ) : false;
			if ( false === $token ) {
				throw new CredentialsException( 'Cannot read AWS_CONTAINER_AUTHORIZATION_TOKEN_FILE.' );
			}
			return trim( $token );
		}
		return $this->env->env( 'AWS_CONTAINER_AUTHORIZATION_TOKEN' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws CredentialsException On failure.
	 */
	public function resolve(): Credentials {
		$url = $this->endpoint();
		if ( null === $url ) {
			throw new CredentialsException( 'Container credentials endpoint is not configured.' );
		}
		if ( ! self::is_allowed_endpoint( $url ) ) {
			throw new CredentialsException( 'AWS_CONTAINER_CREDENTIALS_FULL_URI must use HTTPS or a loopback/link-local container host.' );
		}
		$headers = array( 'Accept' => 'application/json' );
		$token   = $this->token();
		if ( null !== $token && '' !== $token ) {
			$headers['Authorization'] = $token;
		}
		try {
			$response = $this->http->request( 'GET', $url, $headers, '', 2.0 );
		} catch ( HttpException $e ) {
			throw new CredentialsException( 'Container credentials endpoint unreachable: ' . $e->getMessage(), 0, $e );
		}
		if ( ! $response->is_success() ) {
			throw new CredentialsException( sprintf( 'Container credentials endpoint returned HTTP %d.', $response->status ) );
		}
		return JsonCredentials::parse( $response->body, $this->name() );
	}
}
