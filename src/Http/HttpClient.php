<?php
/**
 * HTTP client abstraction.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Http;

/**
 * Minimal HTTP client contract (wp_remote_request in production, fakes in tests).
 */
interface HttpClient {

	/**
	 * Sends a request.
	 *
	 * @param string                $method  HTTP method.
	 * @param string                $url     Absolute URL.
	 * @param array<string, string> $headers Request headers.
	 * @param string                $body    Request body.
	 * @param float                 $timeout Timeout in seconds.
	 * @throws HttpException On transport errors (DNS, timeout, connection refused).
	 */
	public function request( string $method, string $url, array $headers = array(), string $body = '', float $timeout = 5.0 ): HttpResponse;
}
