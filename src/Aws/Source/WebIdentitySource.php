<?php
/**
 * IRSA: STS AssumeRoleWithWebIdentity.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws\Source;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\CredentialSource;
use KamorionLabs\EdgeCacheTags\Http\HttpClient;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Support\Clock;
use KamorionLabs\EdgeCacheTags\Support\Environment;

/**
 * Exchanges AWS_WEB_IDENTITY_TOKEN_FILE for temporary credentials of AWS_ROLE_ARN (unsigned call).
 */
final class WebIdentitySource implements CredentialSource {

	/**
	 * Constructor.
	 *
	 * @param Environment $env   Environment.
	 * @param HttpClient  $http  HTTP client.
	 * @param Clock       $clock Clock.
	 */
	public function __construct( private Environment $env, private HttpClient $http, private Clock $clock ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'web-identity';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return null !== $this->env->env( 'AWS_WEB_IDENTITY_TOKEN_FILE' ) && null !== $this->env->env( 'AWS_ROLE_ARN' );
	}

	/**
	 * STS endpoint: regional when a region is known, global otherwise.
	 */
	public function endpoint(): string {
		$region = $this->env->env( 'AWS_REGION' ) ?? $this->env->env( 'AWS_DEFAULT_REGION' );
		if ( null === $region || 1 !== preg_match( '/^[a-z0-9-]+$/', $region ) ) {
			return 'https://sts.amazonaws.com/';
		}
		$suffix = str_starts_with( $region, 'cn-' ) ? 'amazonaws.com.cn' : 'amazonaws.com';
		return 'https://sts.' . $region . '.' . $suffix . '/';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws CredentialsException On failure.
	 */
	public function resolve(): Credentials {
		$file = (string) $this->env->env( 'AWS_WEB_IDENTITY_TOKEN_FILE' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local projected token.
		$token = is_readable( $file ) ? file_get_contents( $file ) : false;
		if ( false === $token || '' === trim( $token ) ) {
			throw new CredentialsException( 'Cannot read AWS_WEB_IDENTITY_TOKEN_FILE.' );
		}
		$session = $this->env->env( 'AWS_ROLE_SESSION_NAME' ) ?? ( 'edge-cache-tags-' . $this->clock->now()->getTimestamp() );

		$body = http_build_query(
			array(
				'Action'           => 'AssumeRoleWithWebIdentity',
				'Version'          => '2011-06-15',
				'RoleArn'          => (string) $this->env->env( 'AWS_ROLE_ARN' ),
				'RoleSessionName'  => $session,
				'WebIdentityToken' => trim( $token ),
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);

		try {
			$response = $this->http->request(
				'POST',
				$this->endpoint(),
				array(
					'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
					'Accept'       => 'application/xml',
				),
				$body,
				5.0
			);
		} catch ( HttpException $e ) {
			throw new CredentialsException( 'STS unreachable: ' . $e->getMessage(), 0, $e );
		}

		if ( ! $response->is_success() ) {
			$code = self::xml_value( $response->body, 'Code' ) ?? 'unknown';
			throw new CredentialsException( sprintf( 'STS AssumeRoleWithWebIdentity failed: HTTP %d %s.', $response->status, $code ) );
		}

		$key     = self::xml_value( $response->body, 'AccessKeyId' );
		$secret  = self::xml_value( $response->body, 'SecretAccessKey' );
		$session = self::xml_value( $response->body, 'SessionToken' );
		$expiry  = self::xml_value( $response->body, 'Expiration' );
		if ( null === $key || null === $secret || null === $session ) {
			throw new CredentialsException( 'Unexpected STS response.' );
		}
		$expires = null === $expiry ? false : strtotime( $expiry );

		return new Credentials( $key, $secret, $session, false === $expires ? null : $expires, $this->name() );
	}

	/**
	 * Extracts the text of the first element with the given name.
	 *
	 * @param string $xml  XML document.
	 * @param string $name Element name.
	 */
	public static function xml_value( string $xml, string $name ): ?string {
		if ( 1 !== preg_match( '#<' . preg_quote( $name, '#' ) . '>([^<]*)</' . preg_quote( $name, '#' ) . '>#', $xml, $m ) ) {
			return null;
		}
		return html_entity_decode( trim( $m[1] ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
