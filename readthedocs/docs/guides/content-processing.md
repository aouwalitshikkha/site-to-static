# Content processing

How the crawler and HTML processor turn WordPress pages into static HTML.

## Links

- Internal links become **relative** (`url_style = relative`) or **root-absolute** (`/…`, `url_style = root`).
- URL fragments are kept (for example `sprite.svg#icon`).
- External links are left untouched.
- Links removed by a rule (`exclude prefix /private/`) or by a disabled archive type are stripped with their anchor (or just unwrapped), so the static site has no dead links to pages it does not contain.

## Comments

With **Remove comment forms and comment sections** (`strip_comments`, on by default), the comment form and the comment area are removed, including:

- `#comments`, `#respond`, `comment-respond`, `comment-form`, `comment-list` / `commentlist`, `comments-area`, `comments-wrapper`, `comments-container`, `comments-box`, `comments-title`, `comments-header`, `#comment-wrap`, `#commentbox`, `#comment-box`, exact `.comments` / `.comment` class tokens;
- `Leave a comment` / `Post a comment` / `Leave a Reply` anchors and `.comments-link`.

The match is deliberately narrow so content such as `.comments-count` or `.commentary` is kept. Existing comment content inside the page is not touched.

A hosted comments provider (Disqus, Giscus, utterances, Isso or custom embed) can replace native comments on exported posts (see [Settings → Comments embed](../screens/settings.md#comments-embed)).

## Search

- With `strip_search` on, server-side search forms are removed.
- **Built-in JSON index**: writes `search-index.json` from exported pages only (URL rules, excluded post types and unpublished content stay out) and injects a dependency-free script and stylesheet. Works offline.
- **Pagefind**: runs the separate Pagefind binary in a temporary folder against the finished pages and replaces the index only on success; a failed rebuild keeps the previous index. A missing binary or disabled process functions are logged and never fail the export.
- When search is off, no index is written and search forms stay removed.

## WordPress API and discovery links

With `strip_wp_links` on (default):

- removes `<link>` tags for `wp-json`/REST, oEmbed, EditURI, wlwmanifest, pingback and shortlink;
- unwraps body anchors to `wp-json` or `rest_route=` (text kept);
- in Static mode, removes `X-Pingback` and only the WordPress API `Link` entries while keeping preload, feed, canonical and hreflang entries.

Canonical, hreflang, prev/next, author and feed links are kept.

## SEO plugin tags

Head tags written by SEO plugins (Yoast SEO, Rank Math and any other plugin) are copied **exactly as the plugin emitted them**:

- `<meta name="robots">` is kept, including `noindex` and directives such as `max-image-preview:large` or `max-snippet:-1`;
- `<link rel="canonical">`, `<link rel="prev">`, `<link rel="next">`, `<link rel="author">` and `<link rel="alternate" hreflang="…">` keep their exact `href` values, including the absolute URL and trailing slash the SEO plugin wrote;
- Open Graph (`og:*`), Twitter card (`twitter:*`) and JSON-LD (`application/ld+json`) blocks are not rewritten;
- `strip_wp_links` does not remove or edit canonical, hreflang, prev/next or author links.

Body links are still rewritten to relative (or root-absolute) URLs for a portable static site.

**URL host:** the export does not change the host inside these SEO tags. Yoast, Rank Math and WordPress build those URLs from the WordPress Site Address, so set **Settings → General → Site Address** to the production URL (or export from the production site) before exporting. A canonical that still points at `localhost` or a staging host is reported by **Audit** (`canonical_localhost` / `canonical_host`) so you can catch it before publishing.

## Feeds and date archives

- Unchecking **RSS feeds** removes feed files and every feed link and autodiscovery tag.
- Unchecking **Date archives** removes `/YYYY/` and `/YYYY/MM/` archives (not a post under a date permalink such as `/2026/11/post/`), plus links to them.

## Uploads path

`rewrite_uploads_path` moves `/wp-content/uploads/` files and references to a short folder (for example `uploads/`). Old `/wp-content/uploads/` links are redirected when `_redirects`, `.htaccess` or the nginx rules are enabled. It changes URLs only and does not remove other WordPress fingerprints.

## Image optimization

Three modes (`image_optimization`):

| Mode | Result |
|---|---|
| `off` | Original files, byte-identical. |
| `compress` | Re-encode JPEG and PNG in place (same file name and format). |
| `webp` | Write `.webp` siblings and rewrite `img`, `srcset` and `picture` sources; the original stays in the ZIP as a fallback for CSS and older browsers. |

Uses the WordPress image editor (GD or Imagick). Quality (30–100, default 82), largest file in MB (default 10) and a time budget per request (default 20 s) can stop a file; the original is kept and the report lists why. SVG, GIF, PDF, video and already-WebP files are skipped; CSS `url()` images are not converted.

## External assets

`mirror_external_assets` (off by default) downloads CSS, JS, images and fonts from the allowlisted hosts (`external_asset_hosts`, default list of common CDNs/Google Fonts/Gravatars), follows CSS `@import` and `url()`, and rewrites references locally. Every request uses the same timeout, HTTP API, SSRF guard and asset size cap. A host outside the list is never fetched. A failed download leaves the original URL and a warning in crawl health.

## WooCommerce

Cart, checkout, my account, order confirmation and product search cannot work on a static host. The plugin detects WooCommerce, shows a notice on the Settings screen with a one-click **Apply recommended exclusions**, and keeps those pages dynamic in Static mode. The preset is applied to the active environment only.

## HTML5 safety

The HTML processor is libxml2-based (an HTML4 parser), so it:

- protects `<script>`/`<style>` bodies before parsing,
- normalises void elements (`source`, `track`, `wbr`, `embed`, `keygen`, `menuitem`) so following elements are not nested inside them,
- strips stray end tags for void elements,
- keeps the contents of `<template>` and custom elements,
- leaves comments that are conditional comments or the optional credit comment.

## URL rules (include/exclude)

`url_rules` is an ordered list; the first matching rule wins, and a URL that matches no rule is exported. Rule format: `include` or `exclude`, then a type, then a value.

| Type | Example | Matches |
|---|---|---|
| `exact` | `exclude exact /about/` | One path, with or without trailing slash. |
| `prefix` | `exclude prefix /private/` | Every path under a folder. |
| `glob` | `exclude glob /docs/draft-*` | A path pattern (`*`, `?`). |
| `regex` | `exclude regex #^/tag/#i` | A full regular expression with delimiters. |
| `query` | `exclude query utm_*` | A query key pattern, a bare key or `key=value`. |
| `ext` | `exclude ext .pdf` | A file extension. |
| `host` | `exclude host cdn.example.com` | A host, exact or with a leading `*.`. |
| `contains` | `include contains /kept/` | A plain substring (for exceptions). |

The old **Additional URLs** and **Exclude URLs** lists are converted into rules on the first save. The Settings screen has a **Test rules** box that checks a URL against the unsaved rules and shows the last export's rule summary.
