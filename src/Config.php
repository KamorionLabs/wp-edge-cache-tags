<?php
/**
 * Plugin configuration (constants first, environment variables as fallback).
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags;

use KamorionLabs\EdgeCacheTags\Support\Environment;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;

/**
 * Immutable resolved configuration.
 */
final class Config {

	public const DEFAULT_HEADER           = 'x-cache-tags';
	public const DEFAULT_MAX_PURGE_TAGS   = 100;
	public const DEFAULT_MAX_HEADER_BYTES = 4000;
	public const DEFAULT_LOG_SIZE         = 50;

	/**
	 * Constructor.
	 *
	 * @param string  $provider         Provider id (cloudfront, null...).
	 * @param string  $tag_namespace    Tag namespace.
	 * @param string  $namespace_origin Where the namespace came from (setting or home_url).
	 * @param string  $header_name      Response header name.
	 * @param ?string $distribution_id  CloudFront distribution id.
	 * @param int     $max_purge_tags   Above this many tags in one flush, purge the site tag instead.
	 * @param int     $max_header_bytes Byte budget of the tag header value.
	 * @param int     $log_size         Number of purge log entries kept.
	 */
	public function __construct(
		public readonly string $provider,
		public readonly string $tag_namespace,
		public readonly string $namespace_origin,
		public readonly string $header_name,
		public readonly ?string $distribution_id,
		public readonly int $max_purge_tags = self::DEFAULT_MAX_PURGE_TAGS,
		public readonly int $max_header_bytes = self::DEFAULT_MAX_HEADER_BYTES,
		public readonly int $log_size = self::DEFAULT_LOG_SIZE
	) {
	}

	/**
	 * Builds the configuration from constants / environment variables.
	 *
	 * @param Environment $env      Environment.
	 * @param string      $home_url Site home URL (namespace default).
	 */
	public static function from_environment( Environment $env, string $home_url ): self {
		$distribution = $env->setting( 'EDGE_CACHE_TAGS_CLOUDFRONT_DISTRIBUTION_ID' );
		if ( null !== $distribution ) {
			$distribution = strtoupper( $distribution );
		}

		$provider = $env->setting( 'EDGE_CACHE_TAGS_PROVIDER' );
		if ( null === $provider ) {
			$provider = null !== $distribution ? 'cloudfront' : 'null';
		}
		$provider = strtolower( $provider );

		$namespace_setting = $env->setting( 'EDGE_CACHE_TAGS_NAMESPACE' );
		if ( null !== $namespace_setting && '' !== TagFormatter::sanitize_namespace( $namespace_setting ) ) {
			$namespace = TagFormatter::sanitize_namespace( $namespace_setting );
			$origin    = 'setting';
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- also used outside WordPress in unit tests.
			$host      = (string) parse_url( $home_url, PHP_URL_HOST );
			$namespace = TagFormatter::derive_namespace( $host );
			$origin    = 'home_url';
		}

		$header = strtolower( (string) $env->setting( 'EDGE_CACHE_TAGS_HEADER' ) );
		if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9-]*$/', $header ) ) {
			$header = self::DEFAULT_HEADER;
		}

		return new self(
			$provider,
			$namespace,
			$origin,
			$header,
			$distribution,
			self::positive_int( $env->setting( 'EDGE_CACHE_TAGS_MAX_PURGE_TAGS' ), self::DEFAULT_MAX_PURGE_TAGS ),
			self::positive_int( $env->setting( 'EDGE_CACHE_TAGS_MAX_HEADER_BYTES' ), self::DEFAULT_MAX_HEADER_BYTES ),
			self::positive_int( $env->setting( 'EDGE_CACHE_TAGS_LOG_SIZE' ), self::DEFAULT_LOG_SIZE )
		);
	}

	/**
	 * Parses a strictly positive integer setting.
	 *
	 * @param ?string $value         Raw value.
	 * @param int     $default_value Default.
	 */
	private static function positive_int( ?string $value, int $default_value ): int {
		if ( null === $value || ! ctype_digit( $value ) || (int) $value < 1 ) {
			return $default_value;
		}
		return (int) $value;
	}

	/**
	 * Display-safe summary (no secrets involved).
	 *
	 * @return array<string, string|int|null>
	 */
	public function to_array(): array {
		return array(
			'provider'         => $this->provider,
			'namespace'        => $this->tag_namespace,
			'namespace_origin' => $this->namespace_origin,
			'header'           => $this->header_name,
			'distribution_id'  => $this->distribution_id,
			'max_purge_tags'   => $this->max_purge_tags,
			'max_header_bytes' => $this->max_header_bytes,
			'log_size'         => $this->log_size,
		);
	}
}
