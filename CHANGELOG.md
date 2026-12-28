# Changelog

All notable changes to Repo Bridge Forge are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

Nothing yet. Planned work is tracked on the [roadmap](README.md#roadmap).

## [0.3.3] - 2026-12-28

### Fixed

- With the Trash option on, an incomplete or unreadable file list from GitHub no longer sends synced posts to the trash.
- Backslashes in your Markdown, such as Windows paths and code, are kept.
- Two spaces at the end of a line now make a line break.

## [0.3.2] - 2026-12-10

### Fixed

- Moved the "Tested up to" value out of the main plugin file. It now lives only in readme.txt, as WordPress.org requires. No feature changes.

## [0.3.1] - 2026-12-10

### Fixed

- The Markdown converter no longer gets stuck on files that contain certain control characters, which could stall a sync.

## [0.3.0] - 2026-12-10

### Added

- `featured_image` front matter key. It takes a full `http://` or `https://` URL, or a path to an image in the repository, relative to the Markdown file's folder (`../` works) or from the repository root with a leading `/`. The synced post gets that featured image.

### Changed

- Featured images are downloaded again only when the source or its Git checksum changes. Repository images can be up to 1 MB (the GitHub Contents API limit), and only image files are accepted.
- If an image can't be fetched, the reason is written to the activity log and the post still syncs without it. Files without `featured_image` keep their current featured image and sync exactly as before.

## [0.2.1] - 2026-10-28

### Changed

- Tested and confirmed compatible with WordPress 7.1.4.

## [0.2.0] - 2026-10-22

### Added

- GitHub push webhook at `/wp-json/repobridgeforge/v1/webhook`. Set a secret in Settings and add a webhook in your repository, and every push syncs right away instead of waiting for the next scheduled run. Requests are verified with an HMAC-SHA256 signature, and a GitHub "ping" is answered so you can confirm the hook from GitHub's UI.

## [0.1.2] - 2026-09-20

### Fixed

- Corrected the documented settings location: the screen lives under the top-level **Repo Bridge Forge** admin menu, not under Tools. Updated `readme.txt`, the README, and the contributor guide. No code changes.

## [0.1.1] - 2026-09-20

### Changed

- Replaced the bundled Parsedown library with a small built-in Markdown converter, removing the only third-party dependency. Raw HTML in synced files is escaped.

## [0.1.0] - 2026-09-02

First public release.

### Added

- One-directional sync that pulls Markdown files from a GitHub repository and publishes them as WordPress posts.
- YAML front matter mapping for title, slug, status, post type, categories, tags, excerpt, and date.
- Markdown to HTML conversion via a bundled Parsedown parser, with a `wpautop` fallback.
- Per-file change detection using the Git blob checksum, so unchanged files are skipped.
- Personal access token authentication, with the token stored encrypted at rest.
- Manual sync plus scheduled sync through WP-Cron (every 15 minutes, hourly, twice daily, or daily).
- Connection test against the GitHub API before syncing.
- Configurable behavior when a source file is deleted: leave the post in place, or move it to Trash.
- Activity log on the settings screen.
- Support and author links on the plugin's row on the Plugins page.

[Unreleased]: https://github.com/gunjanjaswal/RepoBridgeForge/compare/v0.3.0...HEAD
[0.3.0]: https://github.com/gunjanjaswal/RepoBridgeForge/releases/tag/v0.3.0
[0.2.1]: https://github.com/gunjanjaswal/RepoBridgeForge/releases/tag/v0.2.1
[0.1.2]: https://github.com/gunjanjaswal/RepoBridgeForge/releases/tag/v0.1.2
[0.1.1]: https://github.com/gunjanjaswal/RepoBridgeForge/releases/tag/v0.1.1
[0.1.0]: https://github.com/gunjanjaswal/RepoBridgeForge/releases/tag/v0.1.0
