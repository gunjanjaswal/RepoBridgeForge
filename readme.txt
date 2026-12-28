=== Repo Bridge Forge ===
Contributors: gunjanjaswal
Donate link: https://ko-fi.com/gunjanjaswal
Tags: github, markdown, sync, content, deployment
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish WordPress content straight from a GitHub repository. Write Markdown with front matter, and your posts stay in sync from the branch you pick.

== Description ==

Repo Bridge Forge lets you keep your content in a GitHub repository and have it appear as WordPress posts. Point the plugin at a repo, a branch, and a folder, and every Markdown file there becomes a post. Edit the file in GitHub, and the post updates on your next sync.

It is built for people who like writing in Markdown, want their content under version control, or manage docs and changelogs in a repo and need them mirrored onto a WordPress site.

**How it works**

* You add a repository owner, name, branch, and an optional sub-folder.
* You provide a fine-grained personal access token with read-only access to that repo.
* Each Markdown file is read, its YAML front matter maps to the post title, slug, status, type, date, categories, tags, and featured image, and the body is converted to HTML.
* The plugin tracks each file by its Git blob checksum, so unchanged files are skipped and only real changes trigger an update.

**One-directional by design**

Your repository is the source of truth. WordPress is the place it gets published. The plugin only reads from GitHub, it never writes back, so there is nothing to reconcile and no risk of the plugin changing your repo.

**Example file**

`
---
title: "Getting Started"
slug: getting-started
status: publish
type: post
categories: [Guides]
tags: [setup, intro]
date: 2026-08-14
featured_image: images/getting-started.png
---

# Getting Started

Your **Markdown** body goes here.
`

**Featured images**

Add `featured_image` to the front matter to set the post's featured image. It can be:

* A full `http://` or `https://` URL. The image is downloaded into your media library.
* A path to an image in the repository, relative to the Markdown file's folder. `../` works, and a path starting with `/` is read from the repository root, for example `/assets/cover.jpg`.

Repository images must be 1 MB or smaller, because that is the most GitHub returns through its Contents API. Only image files are accepted. The image is downloaded again only when its source or its Git checksum changes. If an image can't be fetched, the reason is written to the activity log and the post still syncs without it. Files without `featured_image` keep whatever featured image they already have.

== External services ==

This plugin connects to the GitHub REST API (https://api.github.com) to read files from the repository you configure. It sends requests only after you enter a repository and an access token and only to fetch the repository details, its file tree, the contents of Markdown files in it, and any images those files name as `featured_image`. No request is made until you save a configuration, and nothing is sent anywhere else.

If a file's `featured_image` is a full URL instead of a repository path, WordPress downloads that image from the address you wrote. The plugin sends nothing to that host beyond the normal download request.

* GitHub Terms of Service: https://docs.github.com/site-policy/github-terms/github-terms-of-service
* GitHub Privacy Statement: https://docs.github.com/site-policy/privacy-policies/github-privacy-statement

The plugin does not collect analytics, does not phone home, and stores your token encrypted in your own database.

== Installation ==

1. Upload the `repobridgeforge` folder to `/wp-content/plugins/`, or install the plugin through the WordPress plugins screen.
2. Activate the plugin.
3. Open the Repo Bridge Forge menu in your WordPress admin sidebar.
4. Enter the repository owner, name, branch, and optional folder path.
5. Paste a fine-grained personal access token with read-only Contents permission for that repository.
6. Use Test connection to confirm access, then Sync now, or set an automatic schedule.

== Frequently Asked Questions ==

= Does it write my WordPress posts back to GitHub? =

No. Version 0.1 is read-only from GitHub to WordPress. Your repository is never modified.

= What token does it need? =

A fine-grained personal access token scoped to the single repository, with read-only access to Contents. That is the least access the plugin can work with.

= What happens when I delete a file from the repo? =

By default the matching post is left untouched and the event is logged. You can switch to moving that post to Trash in the settings.

= Does it work with page builders? =

Content is stored as HTML in the post body, which any theme and the block editor read. Builders that store their own layout data, such as Elementor or WPBakery, own the editing surface for a page, so synced HTML shows as standard content rather than editable builder modules.

= Where is development happening? =

Source code and issues live on GitHub at https://github.com/gunjanjaswal/RepoBridgeForge.

== Screenshots ==

1. The Repo Bridge Forge settings screen.
2. The activity log after a sync.

== Changelog ==

= 0.3.3 =
* Fix: with the Trash option on, an incomplete or unreadable file list from GitHub no longer sends synced posts to the trash.
* Fix: backslashes in your Markdown, such as Windows paths and code, are kept.
* Fix: two spaces at the end of a line now make a line break.

= 0.3.2 =
* Moved the "Tested up to" value out of the main plugin file. It now lives only in readme.txt, as WordPress.org requires. No feature changes.

= 0.3.1 =
* Fix: the Markdown converter no longer gets stuck on files that contain certain control characters, which could stall a sync.

= 0.3.0 =
* New: `featured_image` front matter key. Give it a full URL or a path to an image in your repository (relative to the Markdown file, or from the repo root with a leading `/`) and the synced post gets that featured image.
* Images are only downloaded again when the source or its Git checksum changes. Repository images can be up to 1 MB, and only image files are accepted.
* If an image can't be fetched, the reason goes to the activity log and the post still syncs. Files without the key sync exactly as before.

= 0.2.1 =
* Tested and confirmed compatible with WordPress 7.1.4.

= 0.2.0 =
* New: GitHub push webhook. Set a secret in Settings and add a webhook in your repository pointing at the plugin's endpoint, and every push syncs instantly instead of waiting for the next scheduled run. The request is verified with an HMAC-SHA256 signature, and a GitHub "ping" is answered so you can confirm the hook from GitHub's UI.

= 0.1.2 =
* Documentation: corrected the settings location to the top-level Repo Bridge Forge menu, and refreshed the contributor guide. No code changes.

= 0.1.1 =
* Markdown is now converted by a small built-in converter, so the plugin no longer bundles a third-party library.

= 0.1.0 =
* First release: one-directional pull from GitHub, Markdown with YAML front matter, manual and scheduled sync, per-file change detection, connection test, and an activity log.

== Upgrade Notice ==

= 0.3.3 =
Stops synced posts being trashed when GitHub sends an incomplete file list.

= 0.3.2 =
Housekeeping release with no feature changes.

= 0.3.1 =
Security fix release. Please update.

= 0.3.0 =
Adds a `featured_image` front matter key that sets the post's featured image from a URL or an image in your repository. Files without it sync as before.

= 0.2.0 =
Adds a GitHub push webhook so every push syncs instantly, verified with an HMAC-SHA256 signature. Scheduled and manual sync are unchanged.

= 0.1.0 =
First release.
