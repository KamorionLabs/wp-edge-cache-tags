=== Edge Cache Tags ===
Contributors: kamorionlabs
Tags: cdn, cache, cloudfront, cache tags, invalidation
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tags responses with CDN cache tags and purges by tag when content changes. CloudFront first, other CDNs pluggable.

== Description ==

Path invalidations on a CDN distribution shared by several sites hit every hostname: `/blog/*` is purged on all of them. Edge Cache Tags labels each response with the content it depends on (`x-cache-tags: www-acme-example:site,www-acme-example:post-12`) and, when content changes, invalidates only the objects carrying the matching tags, on that site only.

* Tags derived from the main query: posts, terms, authors, post type archives, home, front page, feeds, search, 404, and REST API responses.
* Purges on publish, update, unpublish, trash and delete of posts and attachments, term changes, approved comments, menus, customizer, theme switch and site settings.
* One deduplicated purge per request at shutdown, WP-Cron retries with backoff, never a wildcard path: overflow purges the site tag.
* Amazon CloudFront provider with a built-in SigV4 signer (no AWS SDK) and the usual credentials chain: constants, environment, EKS Pod Identity / ECS, IRSA, EC2 IMDSv2.
* WP-CLI: `wp edge-cache purge|tags|status|log|invalidation|process-pending`.
* Admin bar: purge this page, this post or this site. Read-only status page under Tools.
* Pluggable providers (Fastly, Cloudflare, Varnish and Bunny planned).

Configuration is done with constants in wp-config.php (or environment variables). See the README in the repository for the full reference, the IAM policy and the CloudFront distribution prerequisites.

Tag generation and purge events are inspired by Pantheon Advanced Page Cache (GPL-2.0-or-later).

== Installation ==

1. Upload the plugin to `wp-content/plugins/edge-cache-tags/` and activate it, or install it as a mu-plugin with a one-line loader: `require WPMU_PLUGIN_DIR . '/edge-cache-tags/edge-cache-tags.php';`
2. In wp-config.php: `define( 'EDGE_CACHE_TAGS_CLOUDFRONT_DISTRIBUTION_ID', 'E2EXAMPLE123' );`
3. Give the site an AWS role allowed to call `cloudfront:CreateInvalidation`, `cloudfront:GetInvalidation` and `cloudfront:ListInvalidations` on the distribution.
4. Enable cache tags on the distribution with the same header name (`x-cache-tags` by default). Include `Host` in the cache key if several sites share it.
5. Check with `wp edge-cache status` and `wp edge-cache tags https://www.acme.example/`.

== Frequently Asked Questions ==

= Can I see which tags CloudFront stored for a URL? =

No, CloudFront has no API for that. `wp edge-cache tags <url>` shows the tags the site emits for the URL by running the query locally.

= What happens when a page would need more than 50 tags? =

Per-post tags of a listing are replaced by the coarse `archive-<post_type>` tag, which is purged by the same events. The `edge_cache_tags_degraded` action fires.

= Does it work with a static page cache? =

Only if that cache stores and replays the tag header. Caches that serve HTML without PHP return the headers they stored.

== Changelog ==

= 0.1.0 =
* First release: CloudFront provider, tag generation, purge events, queue with WP-Cron retries, WP-CLI, admin bar, purge log.
