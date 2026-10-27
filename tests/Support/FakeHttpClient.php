<?php
/**
 * Scripted HTTP client recording requests.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tests\Support;

use KamorionLabs\EdgeCacheTags\Http\HttpClient;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Http\HttpResponse;

final class FakeHttpClient implements HttpClient {

	/**
	 * Recorded requests.
	 *
	 * @var array<int, array{method: string, url: string, headers: array<string, string>, body: string, timeout: float}>
	 */
	public array $requests = array();

	/**
	 * Routes: "METHOD url" => queue of responses (HttpResponse or HttpException).
	 *
	 * @var array<string, array<int, HttpResponse|HttpException>>
	 */
	private array $routes = array();

	/**
	 * Last response per route, replayed once the queue is exhausted.
	 *
	 * @var array<string, HttpResponse|HttpException>
	 */
	private array $last = array();

	public function on( string $method, string $url, HttpResponse|HttpException ...$responses ): self {
		$key = $method . ' ' . $url;
		foreach ( $responses as $response ) {
			$this->routes[ $key ][] = $response;
		}
		return $this;
	}

	public function request( string $method, string $url, array $headers = array(), string $body = '', float $timeout = 5.0 ): HttpResponse {
		$this->requests[] = compact( 'method', 'url', 'headers', 'body', 'timeout' );
		$key              = $method . ' ' . $url;
		if ( ! empty( $this->routes[ $key ] ) ) {
			$this->last[ $key ] = array_shift( $this->routes[ $key ] );
		}
		if ( ! isset( $this->last[ $key ] ) ) {
			throw new HttpException( 'No route for ' . $key );
		}
		$response = $this->last[ $key ];
		if ( $response instanceof HttpException ) {
			throw $response;
		}
		return $response;
	}
}
