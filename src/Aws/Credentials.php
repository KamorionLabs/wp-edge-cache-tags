<?php
/**
 * AWS credentials value object.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

/**
 * Access key, secret, optional session token and expiration.
 */
final class Credentials {

	/**
	 * Constructor.
	 *
	 * @param string  $access_key_id     Access key id.
	 * @param string  $secret_access_key Secret access key.
	 * @param ?string $session_token     Session token for temporary credentials.
	 * @param ?int    $expires_at        Unix timestamp of expiry, null for long-lived keys.
	 * @param string  $source            Name of the source that produced them.
	 */
	public function __construct(
		public readonly string $access_key_id,
		public readonly string $secret_access_key,
		public readonly ?string $session_token = null,
		public readonly ?int $expires_at = null,
		public readonly string $source = 'unknown'
	) {
	}

	/**
	 * Whether the credentials expire within the given margin.
	 *
	 * @param int $now            Current unix time.
	 * @param int $margin_seconds Refresh margin.
	 */
	public function expires_within( int $now, int $margin_seconds ): bool {
		return null !== $this->expires_at && $this->expires_at - $margin_seconds <= $now;
	}

	/**
	 * Access key id with the middle masked, safe to display.
	 */
	public function masked_access_key_id(): string {
		$length = strlen( $this->access_key_id );
		if ( $length <= 8 ) {
			return str_repeat( '*', $length );
		}
		return substr( $this->access_key_id, 0, 4 ) . str_repeat( '*', $length - 8 ) . substr( $this->access_key_id, -4 );
	}

	/**
	 * Serializes for caching.
	 *
	 * @return array{access_key_id: string, secret_access_key: string, session_token: ?string, expires_at: ?int, source: string}
	 */
	public function to_array(): array {
		return array(
			'access_key_id'     => $this->access_key_id,
			'secret_access_key' => $this->secret_access_key,
			'session_token'     => $this->session_token,
			'expires_at'        => $this->expires_at,
			'source'            => $this->source,
		);
	}

	/**
	 * Restores from a cached array.
	 *
	 * @param mixed $data Cached data.
	 */
	public static function from_array( $data ): ?self {
		if ( ! is_array( $data ) || empty( $data['access_key_id'] ) || empty( $data['secret_access_key'] ) ) {
			return null;
		}
		return new self(
			(string) $data['access_key_id'],
			(string) $data['secret_access_key'],
			isset( $data['session_token'] ) ? (string) $data['session_token'] : null,
			isset( $data['expires_at'] ) ? (int) $data['expires_at'] : null,
			isset( $data['source'] ) ? (string) $data['source'] : 'cache'
		);
	}

	/**
	 * Prevents secrets from leaking through var_dump()/print_r().
	 *
	 * @return array<string, mixed>
	 */
	public function __debugInfo(): array {
		return array(
			'access_key_id' => $this->masked_access_key_id(),
			'expires_at'    => $this->expires_at,
			'source'        => $this->source,
		);
	}
}
