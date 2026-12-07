# Edge Cache Tags for WordPress

Tag every WordPress response with CDN **cache tags** and **purge by tag** when content changes.
Amazon CloudFront is the first provider; the provider layer is designed so Fastly (Surrogate-Key),
Cloudflare Enterprise (Cache-Tag), Varnish (xkey) and Bunny can be added without touching the core.

- No AWS SDK: a ~200-line SigV4 signer and `wp_remote_post()`.
- Works as a regular plugin or a mu-plugin; configured from `wp-config.php` constants or environment variables (infrastructure-managed).
- PHP 8.1+, WordPress 6.4+. License GPL-2.0-or-later.

## Why

A CloudFront distribution is often shared by several sites (one hostname each, `Host` in the cache key).
A **path invalidation** such as `/blog/*` has no notion of hostname: it invalidates `/blog/*` on **every**
site of the distribution, and a "purge everything" (`/*`) empties the cache of all of them.

Cache tags fix that. Each response carries a header listing what it depends on:

```
x-cache-tags: www-acme-example:site,www-acme-example:term-7,www-acme-example:post-12,www-acme-example:post-15
```

When post 12 changes, the plugin invalidates `#www-acme-example:post-12` (plus the listings it appears in).
Only objects carrying that tag are evicted, on that site only. The tag **namespace** (derived from the site
host) keeps sites sharing a distribution isolated, and "purge this site" is the `site` tag of that
namespace, never a wildcard path.

## How it works

1. **Tagging.** On the `wp` action (after the main query ran) the plugin derives keys from the main
   `WP_Query` and sends `<header>: <namespace>:<key>,...`. REST API responses are tagged in
   `rest_post_dispatch` with the same keys. Admin, login, previews, password-protected posts, logged-in
   users, non-GET requests, `DONOTCACHEPAGE` and responses with `Cache-Control: no-cache|no-store|private`
   are never tagged.
2. **Limits.** CloudFront keeps at most 50 tags per object (256 characters per tag). When a listing would
   exceed the count or the header byte budget, the per-post keys are replaced by coarse
   `archive-<post_type>` keys, which are purged by the same events. Nothing is silently truncated:
   the `edge_cache_tags_degraded` action fires, and `wp edge-cache tags <url>` shows it.
3. **Purging.** Content events queue keys during the request. At `shutdown` the queue is deduplicated and
   flushed in one `CreateInvalidation` call (batched to the provider limit). If the flush fails with a
   retryable error, or the request already ran longer than 20 s, the keys are handed to WP-Cron with
   exponential backoff (60 s, 120 s, ... 5 attempts). A request containing `site`, or more keys than
   `EDGE_CACHE_TAGS_MAX_PURGE_TAGS`, collapses to a single `#<namespace>:site` item.
   **A wildcard path is never sent.**

## Tags

Format: `<namespace>:<key>`. Namespace: lowercase `[a-z0-9-]`, default derived from the `home_url()` host
(`www.acme.example` becomes `www-acme-example`; every run of other characters becomes one dash).

| Key | Emitted on | Purged by |
|-----|------------|-----------|
| `site` | every response | menu update, customizer save, theme switch, site options (title, permalinks, reading settings, widgets...), `--site` |
| `post-<id>` | singular pages; every post of a listing (detail) | that post (or attachment) changes, comment approved/changed on it |
| `term-<id>` | category/tag/taxonomy archives | term edited/deleted, a post of that term published/updated/unpublished, term added/removed on a published post |
| `author-<id>` | author archives | a post of that author changes, author profile updated |
| `archive-<post_type>` | post type archives, blog index, date archives, overflow fallback of listings | any post of that type changes |
| `home` / `front` | blog index / front page | any post change |
| `feed`, `search`, `404` | feeds, search results, 404 pages | any post change |
| `rest` | every REST response | (manual) |
| `taxonomy-<taxonomy>` | REST term collections | term created/edited/deleted |

REST responses reuse `post-<id>`, `term-<id>`, `author-<id>` and `archive-<post_type>`, so a content change
purges pages and API responses with the same invalidation paths.

## Install

Regular plugin: copy the directory to `wp-content/plugins/edge-cache-tags/` and activate it.

mu-plugin: copy the directory to `wp-content/mu-plugins/edge-cache-tags/` and add a one-line loader:

```php
<?php // wp-content/mu-plugins/edge-cache-tags-loader.php
require WPMU_PLUGIN_DIR . '/edge-cache-tags/edge-cache-tags.php';
```

Loading it both ways is harmless: the second copy is ignored.

## Configuration

Constants in `wp-config.php` win; environment variables with the same name are the fallback.

| Setting | Default | Description |
|---------|---------|-------------|
| `EDGE_CACHE_TAGS_PROVIDER` | `cloudfront` if a distribution id is set, else `null` | `cloudfront`, or `null` (emit tags, only log purges: local dev) |
| `EDGE_CACHE_TAGS_CLOUDFRONT_DISTRIBUTION_ID` | - | e.g. `E2EXAMPLE123` |
| `EDGE_CACHE_TAGS_NAMESPACE` | from `home_url()` host | must be unique per site sharing a distribution |
| `EDGE_CACHE_TAGS_HEADER` | `x-cache-tags` | response header name, must match the distribution `CacheTagConfig.HeaderName` |
| `EDGE_CACHE_TAGS_MAX_PURGE_TAGS` | `100` | above this many keys in one flush, purge `site` instead (each tag is one billable invalidation path) |
| `EDGE_CACHE_TAGS_MAX_HEADER_BYTES` | `4000` | byte budget of the header value (proxy buffers, see Limits) |
| `EDGE_CACHE_TAGS_LOG_SIZE` | `50` | purge log entries kept |
| `EDGE_CACHE_TAGS_AWS_ACCESS_KEY_ID` / `_SECRET_ACCESS_KEY` / `_SESSION_TOKEN` | - | explicit credentials (prefer a role, see below) |

```php
define( 'EDGE_CACHE_TAGS_CLOUDFRONT_DISTRIBUTION_ID', 'E2EXAMPLE123' );
define( 'EDGE_CACHE_TAGS_NAMESPACE', 'www-acme-example' );
```

### AWS credentials

Resolved in this order, first configured source wins:

1. `edge_cache_tags_aws_credentials` filter (return a `Credentials` object or an array).
2. Constants `EDGE_CACHE_TAGS_AWS_ACCESS_KEY_ID`, `EDGE_CACHE_TAGS_AWS_SECRET_ACCESS_KEY`, `EDGE_CACHE_TAGS_AWS_SESSION_TOKEN`.
3. Environment `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_SESSION_TOKEN`.
4. Container credentials: EKS Pod Identity and ECS task roles (`AWS_CONTAINER_CREDENTIALS_FULL_URI` or
   `_RELATIVE_URI`, token from `AWS_CONTAINER_AUTHORIZATION_TOKEN_FILE` or `_TOKEN`). Plain HTTP is only
   accepted for loopback and the link-local container hosts, as in the AWS SDKs.
5. IRSA: `AWS_WEB_IDENTITY_TOKEN_FILE` + `AWS_ROLE_ARN` (+ `AWS_ROLE_SESSION_NAME`) exchanged with an
   unsigned STS `AssumeRoleWithWebIdentity` call (regional endpoint when `AWS_REGION` is set).
6. EC2 instance metadata, IMDSv2 only (disable with `AWS_EC2_METADATA_DISABLED=true`).

Temporary credentials are cached until 5 minutes before expiry in the object cache. Without a persistent
object cache they are kept for the current request only, unless the
`edge_cache_tags_cache_credentials_in_transient` filter returns `true` (transients would store them in
`wp_options`). The source order can be changed with `edge_cache_tags_credential_sources`.

**php-fpm:** `clear_env = yes` (the default) hides the container environment (`AWS_CONTAINER_*`,
`AWS_WEB_IDENTITY_TOKEN_FILE`, ...) from PHP. Set `clear_env = no` in the pool, or pass the variables with
`env[NAME] = $NAME`. `wp edge-cache status` shows which source was detected.

### IAM

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": [
        "cloudfront:CreateInvalidation",
        "cloudfront:GetInvalidation",
        "cloudfront:ListInvalidations"
      ],
      "Resource": "arn:aws:cloudfront::111122223333:distribution/E2EXAMPLE123"
    }
  ]
}
```

### CloudFront distribution prerequisites

- Enable cache tags on the distribution with `CacheTagConfig.HeaderName` set to **the same header** as
  `EDGE_CACHE_TAGS_HEADER` (default `x-cache-tags`).
- When several sites share the distribution, the **cache key must include `Host`** (cache policy), and each
  site needs its own namespace (the default, derived from the host, already is).
- The plugin does not set `Cache-Control`: TTLs stay under the control of your cache policy and origin.
- Tags are visible in origin responses. If you do not want viewers to see them, check how your distribution
  forwards the header and remove it with a response headers policy if needed.

## WP-CLI

```bash
wp edge-cache purge --tag=post-12,home        # keys (or full tags of this namespace)
wp edge-cache purge --post=12                 # everything a change of post 12 would purge
wp edge-cache purge --page=https://www.acme.example/category/news/   # most specific tag of that page
wp edge-cache purge --site                    # the site tag, never /*
wp edge-cache purge --post=12 --dry-run
wp edge-cache tags https://www.acme.example/category/news/   # tags the site emits for a URL
wp edge-cache status [--resolve]              # config + credentials source, secrets never printed
wp edge-cache log [--limit=20]
wp edge-cache invalidation I2J0I21PCUYOIK     # GetInvalidation status
wp edge-cache process-pending                 # run retries now instead of waiting for WP-Cron
```

`wp edge-cache tags` runs the query WordPress would run for that URL locally. CloudFront has no API to
list the tags stored with a cached object, so this is what the site emits, not what the edge holds.

## Admin

Users with `manage_options` (filter `edge_cache_tags_purge_capability`) get an **Edge Cache** admin bar
menu: *Purge this page* (front end, most specific tag of the page), *Purge this post* (edit screen) and
*Purge this site*, all nonce-protected. **Tools > Edge Cache Tags** shows the configuration, the detected
credentials source, pending retries and the last purges.

## Hooks

| Hook | Type | Use |
|------|------|-----|
| `edge_cache_tags_query_keys` | action (`TagBuilder`, `WP_Query`) | add keys to a page, e.g. a widget listing products: `$builder->add( 'archive-product' )` |
| `edge_cache_tags_rest_keys` | action (`TagBuilder`, request, response) | same for REST |
| `edge_cache_tags_post_purge_keys` / `edge_cache_tags_term_purge_keys` | filter | keys purged for a post / term |
| `edge_cache_tags_site_options` | filter | options whose update purges `site` |
| `edge_cache_tags_should_tag` / `edge_cache_tags_should_tag_rest` | filter | veto tagging |
| `edge_cache_tags_max_tags` | filter | lower the per-response tag cap |
| `edge_cache_tags_namespace` | filter | namespace override |
| `edge_cache_tags_provider` | filter | supply a custom `Provider` |
| `edge_cache_tags_degraded` | action (`TagResolution`) | listing fell back to coarse tags |
| `edge_cache_tags_max_sync_seconds` | filter | request duration above which the flush goes to WP-Cron |

`edge_cache_tags_purge( 'post-12' )` queues keys from your own code.

## Limits and caveats

- **Static page caches.** Tags are added by PHP. A page cache that serves HTML without running PHP
  (advanced-cache.php drop-ins, Nginx fastcgi cache, static files) returns whatever headers it stored: make
  sure it stores and replays the tag header, or the CDN receives untagged objects that only expire by TTL.
- **Header size.** 50 tags with a long namespace can reach several KB. Nginx/ALB/proxy buffers (often 4-8 KB
  for all headers) can turn that into a 502. `EDGE_CACHE_TAGS_MAX_HEADER_BYTES` (default 4000) bounds it.
- **Coverage trade-offs.** Singular pages are tagged with `post-<id>` only, not with their terms or author:
  otherwise every post update would purge every sibling post. Renaming a term therefore does not refresh
  single posts that display it (TTL or `--site` does). Listings beyond the limits rely on `archive-<type>`.
- **REST embeds** (`?_embed`) are not tagged with the embedded objects in v0.1.
- **Cost.** Each tag item is one invalidation path. A post update typically purges about 10 tags. The
  `EDGE_CACHE_TAGS_MAX_PURGE_TAGS` cap turns mass updates (imports) into one `site` purge.
- **Multisite.** v0.1 targets single sites. The namespace already follows the current blog `home_url()`;
  per-blog switching during purges is planned for v0.2.

## Providers and roadmap

A provider implements `KamorionLabs\EdgeCacheTags\Provider\Provider`: header name and separator, max tags
per object, max tags per purge call, `purge( array $tags )` and `purge_all()` (the site tag). Register it with:

```php
add_filter( 'edge_cache_tags_provider', function ( $provider, $config, $formatter ) {
	return new My_Fastly_Provider( $formatter, 'Surrogate-Key' );
}, 10, 3 );
```

Planned: Fastly (`Surrogate-Key`, space separated, purge by surrogate key), Cloudflare Enterprise
(`Cache-Tag`, purge by tags), Varnish (`xkey` VMOD, `xkey` header and purge requests), Bunny CDN (cache tag purge).

## Development

Everything runs in Docker (no local PHP or Composer):

```bash
make install            # composer install (vendor/ is a Docker volume)
make lint phpcs phpstan # php -l, WordPress Coding Standards, PHPStan level 8
make test-unit          # PHPUnit, no WordPress
make test-integration   # WordPress test suite + MariaDB container
make check              # all of the above
PHP_VERSION=8.1 make install test-unit
```

## Releasing

1. Bump the version in the plugin header, `EDGE_CACHE_TAGS_VERSION` and the `Stable tag` of `readme.txt`, and move the `Unreleased` entries of `CHANGELOG.md` under `## [x.y.z] - YYYY-MM-DD`.
2. Merge to `main`, then tag that commit: `git tag vx.y.z && git push origin vx.y.z`.

The `Release` workflow checks that the four versions match the tag and that the tag is on `main`, runs the CI, and publishes a GitHub release with `edge-cache-tags-x.y.z.zip` (built by `git archive`, so without the `export-ignore` paths), its SHA-256 and the changelog section as notes.

## Credits

The mapping from `WP_Query` to keys and the list of purge events are inspired by
[Pantheon Advanced Page Cache](https://github.com/pantheon-systems/pantheon-advanced-page-cache)
(GPL-2.0-or-later). Thanks to its authors.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
