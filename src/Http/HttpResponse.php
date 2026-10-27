<?php
/**
 * HTTP response value object.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Http;

/**
 * Immutable HTTP response.
 */
final class HttpResponse {

	/**
	 * Constructor.
	 *
	 * @param int                   $status  Status code.
	 * @param string                $body    Body.
	 * @param array<string, string> $headers Lower-cased response headers.
	 */
	public function __construct(
		public readonly int $status,
		public readonly string $body = '',
		public readonly array $headers = array()
	) {
	}

	/**
	 * Whether the status is 2xx.
	 */
	public function is_success(): bool {
		return $this->status >= 200 && $this->status < 300;
	}
}
