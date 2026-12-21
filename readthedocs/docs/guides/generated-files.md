# Generated files

Besides the pages and assets, the export writes a set of root files. Each one is controlled from **Settings → Cleanup & output → Generated files** (see [Settings](../screens/settings.md#generated-files)).

| File | Controlled by | Purpose |
|---|---|---|
| `index.html`, `path/index.html` | always | Pages, with relative or root-absolute links. |
| `404.html` | always; source from **404 page** (`theme` or `builtin`) | Theme 404 template or the built-in page. Both get `noindex` and a `<base>` URL so relative CSS works at any depth. |
| `sitemap.xml` | `generate_sitemap` (on) | Sitemap index plus child sitemaps above 50,000 URLs or 50 MB uncompressed. Archive pagination is skipped, matching core sitemaps. |
| `robots.txt` | `generate_robots` (on) | Crawl rules and a `Sitemap:` reference. |
| `llms.txt` | `generate_llms` (on) | Markdown index of exported pages and posts, grouped by post type, with title and a ~30-word excerpt. Only exported URLs are listed; links use the public URL or the site URL. |
| `_headers` | `generate_headers` (on) | Cloudflare Pages / Netlify cache rules. Custom rules from **Custom _headers** are written before the defaults, so a matching path can override them. |
| `.htaccess` | `generate_htaccess` (off) | Optional Apache rules: pretty 404, cache, compression, dotfile protection. Only written into the ZIP when enabled. |
| `_redirects` | `preserve_redirects` (on) | Redirect rules for Cloudflare Pages and Netlify. |
| nginx snippet | shown on the **Help** tab (and Deploy) | Copyable `location` block with `try_files`, uploads rewrite, 404, gzip static and cache rules. |
| `file.ext.gz` | `gzip_static` (off) | Pre-compressed sidecars for HTML/CSS/JS/MJS/JSON/SVG/XML. |
| `search-index.json` + assets | `search_engine = builtin` | Offline JSON search index and dependency-free script/style injected into pages. |
| `pagefind/` | `search_engine = pagefind` | Pagefind bundle written by the separate binary; the built-in JSON index is not written. |

## Redirects

Redirects come from three sources:

1. Built-in redirects for URLs that moved (old slugs, `preserve_redirects`), unless **Disable built-in redirects** is on.
2. Imported rules from the Redirection plugin (`import_redirection`) and old slugs from post meta (`import_old_slugs`).
3. **Custom redirects**, one per line:

   ```text
   /old-page/ /new-page/ 301
   /old-blog/* /blog/:splat 301
   ```

   Status defaults to 301 and accepts 301, 302, 303, 307 and 308. Lines starting with `#` are comments. Duplicate sources are skipped. Wildcards (`*`, `:splat`) work on Cloudflare Pages and Netlify; `.htaccess` and nginx convert them. Redirects are written after the built-in ones.

## 404 page

- **Theme template** uses the active theme's 404 page.
- **Built-in page** is self-contained, styled, has a clear message, a link home and no search box or widgets.

Both modes add `noindex` (without duplicating an existing tag) and a `<base href="/">` (or the public URL path) so relative CSS and menus work when the static 404 is served at a deep URL like `/2026/11/`.

## Where files live

Everything is stored under `wp-content/uploads/aouwal-static-site-export/<job-id>/`:

```text
<job-id>/
  site/        # the static site (index.html, about/index.html, assets…)
  export.zip   # the packaged archive at <job-id>.zip next to the folder
```

The folder is protected with `index.php` and, on Apache, an `.htaccess` deny rule. The ZIP is downloadable only through the signed link on the Export screen, which expires and stops working when the job is pruned.
