<?php
/**
 * Minimal AWS Signature Version 4 signer.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

/**
 * Signs requests with AWS SigV4 (header-based authorization).
 *
 * @see https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html
 */
final class SigV4Signer {

	private const ALGORITHM = 'AWS4-HMAC-SHA256';

	/**
	 * Returns the request headers with Host, X-Amz-Date, X-Amz-Security-Token and Authorization added.
	 *
	 * @param string                $method      HTTP method.
	 * @param string                $url         Absolute URL.
	 * @param array<string, string> $headers     Headers to sign and send.
	 * @param string                $body        Request body.
	 * @param Credentials           $credentials Credentials.
	 * @param string                $region      Region (us-east-1 for CloudFront).
	 * @param string                $service     Service name (cloudfront, sts...).
	 * @param \DateTimeImmutable    $now         Signing time.
	 * @return array<string, string>
	 * @throws \InvalidArgumentException When the URL has no host.
	 */
	public function sign( string $method, string $url, array $headers, string $body, Credentials $credentials, string $region, string $service, \DateTimeImmutable $now ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class, no WordPress dependency.
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			throw new \InvalidArgumentException( 'Cannot sign a URL without host.' );
		}

		$utc        = $now->setTimezone( new \DateTimeZone( 'UTC' ) );
		$amz_date   = $utc->format( 'Ymd\THis\Z' );
		$short_date = $utc->format( 'Ymd' );

		$host = $parts['host'];
		if ( isset( $parts['port'] ) ) {
			$host .= ':' . $parts['port'];
		}

		$headers = $this->without( $headers, array( 'authorization', 'x-amz-date', 'x-amz-security-token' ) );
		if ( ! $this->has( $headers, 'host' ) ) {
			$headers = array( 'Host' => $host ) + $headers;
		}
		$headers['X-Amz-Date'] = $amz_date;
		if ( null !== $credentials->session_token && '' !== $credentials->session_token ) {
			$headers['X-Amz-Security-Token'] = $credentials->session_token;
		}

		$canonical_headers = array();
		foreach ( $headers as $name => $value ) {
			$canonical_headers[ strtolower( trim( (string) $name ) ) ] = (string) preg_replace( '/\s+/', ' ', trim( (string) $value ) );
		}
		ksort( $canonical_headers, SORT_STRING );
		$signed_headers = implode( ';', array_keys( $canonical_headers ) );

		$header_block = '';
		foreach ( $canonical_headers as $name => $value ) {
			$header_block .= $name . ':' . $value . "\n";
		}

		$canonical_request = implode(
			"\n",
			array(
				strtoupper( $method ),
				self::canonical_uri( $parts['path'] ?? '/' ),
				self::canonical_query( $parts['query'] ?? '' ),
				$header_block,
				$signed_headers,
				hash( 'sha256', $body ),
			)
		);

		$scope          = $short_date . '/' . $region . '/' . $service . '/aws4_request';
		$string_to_sign = implode(
			"\n",
			array(
				self::ALGORITHM,
				$amz_date,
				$scope,
				hash( 'sha256', $canonical_request ),
			)
		);

		$signing_key = self::signing_key( $credentials->secret_access_key, $short_date, $region, $service );
		$signature   = hash_hmac( 'sha256', $string_to_sign, $signing_key );

		$headers['Authorization'] = sprintf(
			'%s Credential=%s/%s, SignedHeaders=%s, Signature=%s',
			self::ALGORITHM,
			$credentials->access_key_id,
			$scope,
			$signed_headers,
			$signature
		);

		return $headers;
	}

	/**
	 * Derives the binary signing key.
	 *
	 * @param string $secret     Secret access key.
	 * @param string $short_date Date as Ymd.
	 * @param string $region     Region.
	 * @param string $service    Service.
	 */
	public static function signing_key( string $secret, string $short_date, string $region, string $service ): string {
		$k_date    = hash_hmac( 'sha256', $short_date, 'AWS4' . $secret, true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );
		return hash_hmac( 'sha256', 'aws4_request', $k_service, true );
	}

	/**
	 * Canonical URI: each path segment RFC 3986 encoded.
	 *
	 * @param string $path URL path.
	 */
	public static function canonical_uri( string $path ): string {
		if ( '' === $path ) {
			return '/';
		}
		$segments = explode( '/', $path );
		foreach ( $segments as $i => $segment ) {
			$segments[ $i ] = rawurlencode( rawurldecode( $segment ) );
		}
		return implode( '/', $segments );
	}

	/**
	 * Canonical query string: encoded pairs sorted by name then value.
	 *
	 * @param string $query Raw query string.
	 */
	public static function canonical_query( string $query ): string {
		if ( '' === $query ) {
			return '';
		}
		$pairs = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$kv      = explode( '=', $pair, 2 );
			$pairs[] = array(
				rawurlencode( rawurldecode( $kv[0] ) ),
				rawurlencode( rawurldecode( $kv[1] ?? '' ) ),
			);
		}
		usort(
			$pairs,
			static function ( array $a, array $b ): int {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);
		return implode(
			'&',
			array_map(
				static function ( array $p ): string {
					return $p[0] . '=' . $p[1];
				},
				$pairs
			)
		);
	}

	/**
	 * Case-insensitive header presence check.
	 *
	 * @param array<string, string> $headers Headers.
	 * @param string                $name    Lower-case header name.
	 */
	private function has( array $headers, string $name ): bool {
		foreach ( array_keys( $headers ) as $key ) {
			if ( strtolower( (string) $key ) === $name ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Removes headers by lower-case name.
	 *
	 * @param array<string, string> $headers Headers.
	 * @param string[]              $names   Lower-case names to remove.
	 * @return array<string, string>
	 */
	private function without( array $headers, array $names ): array {
		foreach ( array_keys( $headers ) as $key ) {
			if ( in_array( strtolower( (string) $key ), $names, true ) ) {
				unset( $headers[ $key ] );
			}
		}
		return $headers;
	}
}
