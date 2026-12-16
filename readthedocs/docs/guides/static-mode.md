# Static mode

Static mode lets WordPress itself serve the last finished export to anonymous visitors. WordPress keeps running for everything else (admin, forms, logged-in users, WooCommerce flows).

Enable it on **Settings → Static mode → Serve anonymous page requests from the last finished export** (`serve_static`).

![Settings → Static mode](../images/settings-static-mode.png)

*Settings → Static mode: serve switch, maximum age and the last export being served.*

## What is served

Only `GET` and `HEAD` requests with:

- no query string (`$_GET` empty),
- not logged in,
- not an admin, AJAX, cron, REST, XML-RPC or preview request,
- not a feed, embed, customizer or 404 request,
- not a password-protected singular,
- not WooCommerce cart, checkout or account,
- no `Range` header,
- no `X-Aouwal-Crawl` header (the plugin's own crawler always gets live WordPress).

The serving code runs on `template_redirect` so canonical redirects and WordPress headers have already happened.

## How a request is served

1. The URL path is mapped relative to `home_url()`, so subfolder installs work.
2. `..`, NUL bytes and backslashes are rejected; `realpath()` must stay inside the export root.
3. Directory requests resolve only with a trailing slash (`/about/` → `about/index.html`).
4. The file is served with an explicit content-type map (never `wp_check_filetype()` without a mime map, which is empty for anonymous users).
5. Generated root files (`llms.txt`, `robots.txt`, `sitemap.xml`, `404.html`) are served even when WordPress would 404 the path. Deleted content still falls through to the WordPress 404.
6. A missing file falls through to WordPress; if the file is older than `serve_static_ttl` (hours, 1–720, default 24), it is **not** served, WordPress renders the page and a WP-Cron rebuild is scheduled.

## Headers

- `ETag` derived from the bytes of the selected representation, `Last-Modified`.
- `If-None-Match` → `304 Not Modified` when it matches.
- `Vary: Cookie, Accept-Encoding, User-Agent`.
- `.gz` sidecars are served with `Content-Encoding: gzip` when `gzip_static` is on and the client accepts gzip.
- When `strip_wp_links` is on, `X-Pingback` and only the WordPress API `Link` entries (api.w.org, REST JSON alternate, shortlink, EditURI, wlwmanifest, rest_route) are removed; preload, feed, canonical and hreflang entries are kept and re-added as one header.

## Cache invalidation and purge

- Publishing, updating or deleting a post removes the post page, home and posts page from the served copy and schedules a rebuild.
- **Purge static cache** (Settings → Static mode, or the admin-post action) deletes the served copy and keeps the ZIP. Until the rebuild finishes, WordPress renders pages.
- The newest finished export is always the one served; deactivating the old copy never falls back to an older build.

## Crawl marker

Every crawl request carries `X-Aouwal-Crawl: 1` on every hop, so a re-export always reads live WordPress instead of the static copy.
