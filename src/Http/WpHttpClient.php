<?php
/**
 * HTTP client backed by the WordPress HTTP API.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Http;

/**
 * Uses wp_remote_request().
 */
final class WpHttpClient implements HttpClient {

	/**
	 * {@inheritDoc}
	 *
	 * @param string                $method  HTTP method.
	 * @param string                $url     Absolute URL.
	 * @param array<string, string> $headers Request headers.
	 * @param string                $body    Request body.
	 * @param float                 $timeout Timeout in seconds.
	 * @throws HttpException On transport errors.
	 */
	public function request( string $method, string $url, array $headers = array(), string $body = '', float $timeout = 5.0 ): HttpResponse {
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => 0,
			'user-agent'  => 'edge-cache-tags/' . ( defined( 'EDGE_CACHE_TAGS_VERSION' ) ? EDGE_CACHE_TAGS_VERSION : 'dev' ),
		);
		if ( '' !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new HttpException( $response->get_error_message() );
		}
		$headers = array();
		foreach ( (array) wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		return new HttpResponse(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response ),
			$headers
		);
	}
}
