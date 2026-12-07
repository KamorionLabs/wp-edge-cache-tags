# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] - 2026-12-07

### Added
- Cache tag header (`x-cache-tags` by default) on front-end responses (`wp` action) and REST responses (`rest_post_dispatch`).
- Keys: `site`, `post-<id>`, `term-<id>`, `author-<id>`, `archive-<post_type>`, `home`, `front`, `feed`, `search`, `404`, plus `rest` and `taxonomy-<taxonomy>` for REST.
- Provider limits honored (50 tags per object for CloudFront, header byte budget) with coarse fallback instead of truncation.
- Purge on post/attachment publish, update, unpublish, trash and delete, term changes, comments, menus, customizer, theme switch and site options.
- Request queue flushed once at shutdown, WP-Cron hand-off and retries with exponential backoff, overflow collapsed to the `site` tag, wildcard paths impossible.
- `Provider` interface, CloudFront provider (CreateInvalidation, GetInvalidation) with a built-in SigV4 signer, null provider for local development.
- AWS credentials chain: filter, constants, environment, container (EKS Pod Identity / ECS), IRSA web identity, EC2 IMDSv2, with caching of temporary credentials.
- WP-CLI `wp edge-cache purge|tags|status|log|invalidation|process-pending`.
- Admin bar purge items, read-only Tools status page, capped purge log.
