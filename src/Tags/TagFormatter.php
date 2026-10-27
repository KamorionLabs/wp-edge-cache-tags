<?php
/**
 * Tag naming rules shared by the emitter and the purger.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

/**
 * Formats `<namespace>:<key>` tags.
 */
final class TagFormatter {

	public const MAX_TAG_LENGTH       = 256;
	public const MAX_NAMESPACE_LENGTH = 200;
	public const SITE_KEY             = 'site';

	/**
	 * Constructor.
	 *
	 * @param string $tag_namespace Sanitized namespace.
	 */
	public function __construct( private string $tag_namespace ) {
	}

	/**
	 * Namespace in use.
	 */
	public function namespace(): string {
		return $this->tag_namespace;
	}

	/**
	 * Default namespace from a host name: www.acme.example → www-acme-example.
	 *
	 * @param string $host Host name.
	 */
	public static function derive_namespace( string $host ): string {
		$namespace = self::sanitize_namespace( $host );
		return '' === $namespace ? 'wp' : $namespace;
	}

	/**
	 * Lower-case `[a-z0-9-]`: every run of other characters (dots included)
	 * becomes one dash, no leading/trailing dash, bounded length. Existing
	 * double dashes are kept (punycode `xn--`).
	 *
	 * @param string $value Raw namespace.
	 */
	public static function sanitize_namespace( string $value ): string {
		$value = strtolower( $value );
		$value = (string) preg_replace( '/[^a-z0-9-]+/', '-', $value );
		$value = trim( $value, '-' );
		return trim( substr( $value, 0, self::MAX_NAMESPACE_LENGTH ), '-' );
	}

	/**
	 * Lower-case `[a-z0-9_-]` key.
	 *
	 * @param string $key Raw key.
	 */
	public static function sanitize_key( string $key ): string {
		$key = strtolower( $key );
		$key = (string) preg_replace( '/[^a-z0-9_-]+/', '-', $key );
		$key = (string) preg_replace( '/-{2,}/', '-', $key );
		return trim( $key, '-' );
	}

	/**
	 * Full tag for a key, or null if the key is empty/too long.
	 *
	 * @param string $key Key.
	 */
	public function tag( string $key ): ?string {
		$key = self::sanitize_key( $key );
		if ( '' === $key ) {
			return null;
		}
		$tag = $this->tag_namespace . ':' . $key;
		return strlen( $tag ) <= self::MAX_TAG_LENGTH ? $tag : null;
	}

	/**
	 * Tags for keys, deduplicated, order preserved.
	 *
	 * @param string[] $keys Keys.
	 * @return string[]
	 */
	public function tags( array $keys ): array {
		$tags = array();
		foreach ( $keys as $key ) {
			$tag = $this->tag( (string) $key );
			if ( null !== $tag ) {
				$tags[ $tag ] = true;
			}
		}
		return array_map( 'strval', array_keys( $tags ) );
	}

	/**
	 * Site-wide tag.
	 */
	public function site_tag(): string {
		return $this->tag_namespace . ':' . self::SITE_KEY;
	}

	/**
	 * Strict validation of a full tag (exact value sent to the CDN).
	 *
	 * @param string $tag Tag.
	 */
	public static function is_valid_tag( string $tag ): bool {
		return strlen( $tag ) <= self::MAX_TAG_LENGTH && 1 === preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?:[a-z0-9_-]+$/', $tag );
	}
}
