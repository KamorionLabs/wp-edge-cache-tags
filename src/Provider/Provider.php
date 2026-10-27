<?php
/**
 * CDN provider contract.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Provider;

/**
 * A CDN able to store objects with tags and invalidate them by tag.
 *
 * Tags passed to purge() are full `<namespace>:<key>` tags already validated
 * and batched by the caller to at most max_tags_per_purge().
 */
interface Provider {

	/**
	 * Provider id (cloudfront, null, ...).
	 */
	public function id(): string;

	/**
	 * Response header carrying the tags (e.g. x-cache-tags, Surrogate-Key, Cache-Tag).
	 */
	public function header_name(): string;

	/**
	 * Separator between tags in the header (`,` for CloudFront/Cloudflare, space for Fastly/xkey).
	 */
	public function header_separator(): string;

	/**
	 * Max tags the CDN keeps per cached object.
	 */
	public function max_tags_per_object(): int;

	/**
	 * Max tags per purge API call.
	 */
	public function max_tags_per_purge(): int;

	/**
	 * Invalidates every object carrying one of the tags.
	 *
	 * @param string[] $tags Full tags.
	 */
	public function purge( array $tags ): PurgeResult;

	/**
	 * Invalidates the whole site (its `site` tag, never a wildcard path).
	 */
	public function purge_all(): PurgeResult;

	/**
	 * Display-safe description for status screens.
	 *
	 * @return array<string, string|int|null>
	 */
	public function describe(): array;
}
