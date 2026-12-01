# Aouwal Static Site Export – Static Site Generator

**By [Abdul Aouwal](https://abdulaouwal.com) — Technical SEO Consultant**

[![WordPress.org](https://img.shields.io/badge/WordPress.org-Aouwal%20Static%20Site%20Export-21759b?logo=wordpress&logoColor=white)](https://wordpress.org/plugins/aouwal-static-site-export/)

Also available on the WordPress plugin directory: **<https://wordpress.org/plugins/aouwal-static-site-export/>**

Turn WordPress into a fast static HTML site. Export pages, CSS, JS, images, fonts and sitemap.xml, with every asset localized, ready for Cloudflare Pages, GitHub Pages or Netlify.

The plugin crawls your site over loopback HTTP, captures the fully rendered HTML of every page (theme, plugins and all), downloads and localizes assets, rewrites links to be portable, strips server-side features, and packages everything into a downloadable ZIP.

## Export WordPress to static HTML

1. **Discover** — enumerates posts, pages, custom post types, taxonomy archives, author archives, date archives and feeds in resumable chunks.
2. **Crawl** — requests each URL so the exact rendered HTML WordPress serves is captured, in configurable batches.
3. **Process HTML** — rewrites internal links to relative paths, localizes `src`/`srcset`/inline `url()`, and removes the admin bar, `wp-json` links, nonces, staging `noindex` tags and (unless disabled) comment and search forms.
4. **Download assets** — CSS, JS, images and fonts are copied locally, with recursive CSS `url()` and `@import` handling.
5. **Write output** — mirror of your permalink structure (`/about/index.html`, `/blog/post/index.html`), plus `404.html` and, when enabled, `sitemap.xml`, `robots.txt`, `llms.txt` and the Cloudflare Pages `_redirects` / `_headers` files.
6. **Package** — extras are written stage by stage and the ZIP is packed in file chunks.

Export runs in **resumable phases**: discovery, crawl and packaging. Each phase has its own progress text and can be paused, resumed or cancelled without losing completed work.

## WordPress static site generator features

- Posts, pages, custom post types, categories, tags, custom taxonomies, author archives and date archives, including archive pagination (`/page/2/` and later) so older posts stay reachable.
- Keeps HTML5 markup intact: `<picture>`/`<source>`, `<video>`/`<track>`, `<template>` blocks and custom elements survive the parse, and inline scripts that build HTML are not truncated.
- Downloads and localizes all assets, recursing into CSS `url()` and `@import` references.
- Rewrites internal links to portable relative (or root-absolute) URLs.
- Removes server-side features that cannot work statically (search forms, comment forms, comment area wrappers, "Leave a comment" links, comment feeds). Each step can be turned off in Settings.
- Strips WordPress version tags and staging `noindex` robots meta so the exported site is indexable.
- Optional, invisible source-code credit (off by default) that can be enabled in Settings. It never shows in the browser.
- Generates `404.html` and, when enabled, `sitemap.xml`, `robots.txt` and Cloudflare Pages `_redirects` / `_headers` files.
- Stores exports in a protected uploads subfolder and serves the ZIP only through a signed, expiring admin link. Use the `aouwal_export_dir` filter to relocate exports outside the web root.
- Caps single assets (25 MB by default) so one large video or archive cannot exhaust PHP memory, and reports any page or asset that could not be written instead of marking it done.
- Optional path rewrite: move /wp-content/uploads/ to a shorter folder such as /uploads/ or /media/ in the export. Off by default; when enabled, every reference and file uses the new path. Does not remove other WordPress fingerprints.
- Fetches only public URLs: the SSRF guard validates every redirect hop and both A and AAAA records.
- Resumable, timeout-safe export: discovery stores a cursor, the crawl runs in batches, and ZIP packaging writes in file chunks. Pause, resume and cancel work in all three phases.
- Optional `llms.txt` for AI crawlers, on by default: exported pages and posts with absolute URLs and short excerpts.
- Optional Static mode: serve the last export from WordPress itself to anonymous visitors, with a maximum age and a purge action.
- Optional automatic exports: after publish/update/delete, or hourly, twice daily or daily, using WP-Cron.
- Pause, Resume and Cancel controls. Pause keeps every file already written, Cancel deletes the partial output and the ZIP, and the log records the last processed URL.
- Optional changed-only export: start from the last export, keep every unchanged file, and re-export only edited posts, the archives that contain them, the homepage and assets whose ETag or Last-Modified changed. Full export stays the default.
- Optional direct deployment to GitHub: token-only setup, one commit per deployment, only changed files uploaded. Off by default.
- Optional direct deployment to Cloudflare Pages: hash-based upload of changed files to a Pages project with an API token. Off by default.
- Optional direct deployment to Netlify: SHA1 digest deploy, only missing files uploaded, atomic replacement. Off by default.
- Optional custom `_headers` rules (security, cache overrides) merged before the generated defaults, plus an optional Apache `.htaccess` in the ZIP and copyable nginx rules on the Deploy tab.
- Custom automatic export interval from 1 to 168 hours, in addition to hourly, twice daily and daily.
- Optional HTML minification and pre-compressed `.gz` sidecars for nginx `gzip_static`. Both off by default; protected blocks stay byte-identical.
- Optional WP-CLI command: `wp aouwal-static-export run`. It exits non-zero when items fail, so CI catches incomplete exports. `status`, `cancel` and `resume` cover a crawl that is already running.

## Requirements

- WordPress 6.0 or newer
- PHP 7.4 or newer with the `zip`, `dom` and `mbstring` extensions

## Installation

**From the WordPress plugin directory:**
1. Search for **Aouwal Static Site Export – Static Site Generator** under *Plugins → Add New*, or install it directly from <https://wordpress.org/plugins/aouwal-static-site-export/>.
2. Click *Install Now*, then *Activate*.

**From a ZIP:**
1. Download/clone this repository.
2. Copy the `aouwal-static-site-export` folder into `wp-content/plugins/`.
3. Activate **Aouwal Static Site Export – Static Site Generator** under *Plugins*.

**With git:**
```bash
cd wp-content/plugins
git clone https://github.com/aouwalitshikkha/site-to-static.git
```
Then activate the plugin in the WordPress admin.

## Usage

### Admin UI

Open **Static Export** in the WordPress admin menu. Three tabs:

- **Settings** — choose post types, archives, asset handling, URL style, cleanup and generated files.
- **Export** — click *Start static export*, watch the live progress bar and log, then download the ZIP. While an export runs, *Pause* stops it at the next batch boundary and keeps the files already written, *Resume* continues from the next pending URL, and *Cancel* stops it and deletes the partial output folder and ZIP. The state is stored on the server, so a reload brings the paused export back with its Resume and Cancel buttons.
- **Deploy** - push the latest export to GitHub, Cloudflare Pages or Netlify, test the connections, or download the ZIP and follow the manual GitHub + Cloudflare Pages guide.

### WP-CLI

```bash
wp aouwal-static-export run --batch=10
```
Runs a full export and prints the resulting ZIP path. Add `--changed-only` to reuse the last export and re-export only what changed, or `--full` to force a full crawl for one run without touching the saved setting.

For cron and CI:

```bash
wp aouwal-static-export run --batch=10 --format=json --zip=/var/www/builds/site.zip > /tmp/export.json
wp aouwal-static-export run --output-dir=/var/www/static --force
```

`--format=json` (or `--porcelain`) prints one JSON object on stdout and sends logs to stderr. It contains `job_id`, `mode`, `counts`, `output_dir`, `zip`, `bytes`, `duration`, timestamps and deployment results. `--output-dir` and `--zip` copy the finished result to a stable path; both require the target to be missing or empty unless `--force` is used.

Exit codes: `0` success, `1` completed with failed items or cancelled, `2` could not start (lock, invalid flag/path, missing zip extension). The export lock stops two cron runs from overlapping.

```bash
wp aouwal-static-export status          # phase, mode, processed/pending counts, last URL
wp aouwal-static-export cancel          # stop the newest export and delete its files
wp aouwal-static-export resume --batch=10
wp aouwal-static-export deploy          # push the newest finished export
```
`status` is useful in a cron log, and `cancel` exits with 1 so a script stops before pushing a partial build.

## Settings reference

| Setting | Description |
|---|---|
| Export mode | `Full export` (default) re-crawls every URL. `Changed-only export` starts from the last export and re-exports only changed pages, archives and assets. Falls back to a full export after a plugin, WordPress, theme, permalink or output-setting change. |
| Post types | Which post types to export (posts, pages, CPTs). |
| Archives | Include taxonomy, author and/or date archives and RSS feeds. Turning RSS feeds off removes `feed/index.xml`, the feed directory, feed links and the feed rules from `_redirects`. Turning date archives off removes date archive links too. |
| Asset handling | Download and localize assets. Query strings are always stripped, because a static file server cannot serve `style.css?ver=1.2` differently from `style.css`. |
| Maximum asset size | Assets larger than this (default 25 MB) are skipped with an error in the log, so a single large file cannot run the export out of memory. |
| URL style | `Relative` (portable, works in a subdirectory) or `Root-absolute` (best for a Cloudflare Pages root domain). |
| Public site URL | Used for `sitemap.xml` / `robots.txt`. Leave blank to use the current site URL. |
| Additional URLs | Extra URLs to export, one per line. |
| Exclude URLs | Patterns to skip; plain text matches a substring, `/regex/` for a regular expression. |
| Remove dynamic features | Strip comment sections/forms and search forms (both on by default). |
| Generated files | Toggle `sitemap.xml`, `robots.txt`, `llms.txt`, the Cloudflare Pages `_redirects` and `_headers` files, and an optional Apache `.htaccess` for static hosting. |
| Custom `_headers` | Optional `_headers` syntax merged before the generated cache rules. Put a path on its own line, then indented `Name: value` lines. |
| Automatic exports | Off (default), after a post is published/updated/deleted, hourly, twice daily, daily, or a custom interval of 1 to 168 hours. Publish runs are debounced; automatic runs share the export lock. |
| Static mode | Off by default. Serves the last finished export to anonymous visitors, with a maximum age and a Purge static cache action. Logged-in users, POST, REST, AJAX, previews, feeds and WooCommerce account pages always use WordPress. |
| 404 page | `Theme template` (default) uses the active theme's 404. `Built-in page` uses a clean standalone page with a home link and no search box or archive widgets. Both add `noindex` and a base URL so CSS works at any 404 depth. |
| HTML minification | Off by default. Removes whitespace between tags and normal comments; protected blocks stay byte-identical. |
| Pre-compressed files | Off by default. Writes `.gz` sidecars for HTML, CSS, JS, JSON, SVG and XML for nginx `gzip_static`. Hidden when PHP has no zlib. |
| Batch size | URLs processed per crawl request (1 to 50, default 5). Discovery and ZIP packaging are separate chunked phases, so this is not a per-site limit. |
| Rewrite uploads path | Off by default. When on, /wp-content/uploads/ is written and linked as /<folder>/ (default "uploads"). Changes URLs only; old /wp-content/uploads/ links stop working unless you add redirects. |
| Uploads folder | Target folder used when "Rewrite uploads path" is on. Safe relative path; defaults to "uploads". |
| GitHub deployment | Off by default. Enable it, then set the repository owner, repository name, branch, optional folder, commit message and a personal access token. The token is encrypted at rest and never rendered back. |
| Cloudflare Pages | Off by default. Enable it, then set the 32-character account ID, the Pages project name, an API token with Pages Edit access, an optional branch and a deployment message. Add a zone ID and tick cache purge to clear the edge cache after each deploy (token also needs Zone > Cache Purge). The token is encrypted at rest. |
| Netlify | Off by default. Enable it, then set the Project ID (also called Site ID) and a personal access token from Applications > Personal access tokens. The token is encrypted at rest. |
| Deploy automatically | Per target: deploy every successful export to GitHub and/or Cloudflare Pages after the ZIP is built. Off by default. |
| Remove stale files | Delete repository files that are no longer in the export. Off by default and limited to the selected folder. GitHub only. |

## Deploy from WordPress

The Deploy tab can push a finished export to GitHub, Cloudflare Pages or Netlify without downloading, unzipping and pushing by hand. Every target is off by default. Each enabled target gets its own **Deploy to …** button, and **Deploy all enabled** runs every one.

### GitHub

The Deploy tab can push a finished export to a repository with one commit per run.

1. Create a personal access token with contents read and write access for the repository. A fine-grained token limited to that repository is enough.
2. Open **Deploy**, tick **Enable direct deployment to GitHub**, and fill in the owner, repository, branch and optional target folder.
3. Paste the token. It is stored encrypted with sodium or OpenSSL, never shown again and never written to the export or the log.
4. Press **Save deployment settings**, then **Test connection**.
5. Press **Deploy last export**, or enable **Deploy automatically after every successful export**.

Only changed files are uploaded: each file is hashed as a git blob and compared with the branch tree. A missing branch is created from the default branch on the first push. A failed deployment reports the GitHub error text and keeps the local ZIP, so it can be retried without re-running the export.

### Cloudflare Pages (direct upload)

Use this for a Pages project that is **not** connected to Git. If the project builds from GitHub, use the GitHub target and let Pages rebuild from the commit.

1. Create an API token with the **Cloudflare Pages: Edit** permission.
2. Find the 32-character account ID in the dashboard URL or the account overview.
3. Open **Deploy**, tick **Enable direct deployment to Cloudflare Pages**, and fill in the account ID, project name and token.
4. Press **Save deployment settings**, then **Test connection**.
5. Press **Deploy last export**, or enable automatic deployment.

The plugin hashes every file, asks Pages which hashes are missing, uploads only those files, and creates one deployment with the full manifest. `_headers` and `_redirects` are sent as Pages configuration. Limits: 20,000 files and 25 MB per file, checked before the upload starts.

Optional cache purge: set the zone ID and tick **Purge the zone cache after every Cloudflare deployment**. The token also needs **Zone > Cache Purge**. The purge runs after a successful deploy, so removed files stop being served from edge cache.

### Netlify (file digest)

1. Open **Netlify → Applications → Personal access tokens → New access token** and copy it.
2. Copy the **Project ID** from **Project configuration → General → Project details → Project information**.
3. Open **Deploy**, tick **Enable direct deployment to Netlify**, and fill in the Project ID and token.
4. Press **Save deployment settings**, then **Test connection**.
5. Press **Deploy last export**, or enable automatic deployment.

The plugin sends a SHA1 manifest, uploads only the hashes Netlify reports as missing, and lets Netlify publish the deploy atomically. Removed files disappear because each deploy replaces the previous file set. If the site returns 401 or a login page, turn off team SSO or the site password for that Netlify project.

### Server rules for Apache and nginx

The Deploy tab shows copyable Apache `.htaccess` and nginx snippets with pretty 404, cache headers, compression and dotfile protection. The `.htaccess` can also be written into the ZIP from **Settings → Cleanup & output → Generated files**. nginx ignores `.htaccess`, so use the nginx snippet instead.

## Deploy to Cloudflare Pages

1. Download the export and unzip it into a new folder.
2. Push the files to a GitHub repository:
   ```bash
   # from inside the folder where you unzipped the export
   git init
   git add .
   git commit -m "Initial static export"
   git branch -M main
   git remote add origin https://github.com/USERNAME/REPO.git
   git push -u origin main
   ```
3. In the Cloudflare dashboard go to **Workers & Pages → Create → Pages → Connect to Git**.
4. Select the repository. Leave the build command blank and set the build output directory to `/` (repository root).
5. Click **Save and Deploy**. Every future push redeploys automatically.

The export includes, when enabled in Settings, a `_redirects` file (`/index.php` cleanup plus feed rewrites when RSS feeds are on) and a `_headers` file for caching.

## Not suitable for

A static site has no PHP and no database, so anything that needs a server stops working after the export:

- E-commerce stores: cart, checkout, payment and order confirmation need WooCommerce and a database.
- Membership sites and sites that require user logins: no sessions, accounts or password reset on a static host.
- Real-time data: live stock levels, prices, dashboards or feeds that change by the minute.
- Heavy AJAX functionality: live search, AJAX filtering, infinite scroll endpoints, form submissions.
- Built-in forms, site search, comments and "add to cart" buttons.

Keep the dynamic WordPress site for those features, or replace them with third-party services (a hosted form endpoint, a static search service, a hosted checkout). Static export fits content sites: blogs, documentation, portfolios, marketing pages and company websites.

## FAQ

### Does it work on large sites?

Yes. Discovery, crawl and ZIP packaging are resumable phases. Posts and attachments are discovered in chunks; the ZIP is packed in file chunks. A 30-second PHP limit applies to one request, not to the whole site.

### Can I serve the static site without moving hosting?

Yes. Enable **Settings → Static mode** to serve the last finished export to anonymous visitors, with a maximum age and a purge action. Logged-in users, forms, REST, AJAX and WooCommerce account pages always use WordPress.

### How do updates reach the exported site?

Publishing or updating a post deletes the affected files immediately and schedules a rebuild. **Settings → Automatic exports** can also run on publish/update/delete, hourly, twice daily or daily. For strict timing, run `wp aouwal-static-export run` from a system cron entry.

## Large sites (1,000+ pages)

An export runs in three resumable phases:

- **Discovery** enumerates pages, attachments, archives, authors, dates, feeds and additional URLs in chunks. The queue is filled as URLs are found, so a 10,000-post site does not need one huge discovery request.
- **Crawl** fetches pages and assets in batches. Batch size is 1 to 50 (default 5), and one batch is one PHP request.
- **Finalize** writes `404.html`, `sitemap.xml`, `robots.txt`, `llms.txt`, `_redirects` and `_headers` one stage at a time, then packs the ZIP in file chunks.

The Export screen shows `Discovered X URLs`, `Processing` and `Packing X of Y files`; pause, resume and cancel work in every phase. For large or scheduled exports, use WP-CLI:

```bash
wp aouwal-static-export run --batch=10
```

Memory: 256 MB is the practical minimum and 512 MB is comfortable with large media libraries. If a phase still times out, lower the batch size, exclude heavy post types, raise `max_execution_time` temporarily, or use WP-CLI. Changed-only export skips unchanged fetches but still performs discovery.

## Known limitations

- Sites that depend on client-side JavaScript for core features (WooCommerce cart and checkout, membership areas, heavy AJAX) will not work fully once static.
- Forms need an external endpoint (e.g. Formspree, Web3Forms); server-side WordPress forms will not function.
- Server-side search and comments are removed by default; both can be kept from Settings.
- Cloudflare Pages cannot redirect by query string (`/?p=123`); use pretty permalinks.
- Archive pagination is only exported with pretty permalinks. With plain permalinks (`?p=123`) page 2 onward would collide with page 1, so it is skipped.
- The path rewrite only affects /wp-content/uploads/. Other WordPress paths (themes, plugins, wp-includes) are not relocated, and old /wp-content/uploads/ links stop working unless you add redirects.
- Pause and Cancel take effect at phase or batch boundaries. A batch or ZIP chunk already running finishes first, so a cancel can take a few seconds on a slow host. Completed files are kept on pause; cancel repeats cleanup on the next request so nothing is left behind.
- Discovery of posts and attachments is chunked, but taxonomy/author/date URL generation still uses one aggregate pass. Very large term/user sets can still be heavy; exclude unused archives if needed.
- `404.html` uses your theme's 404 template only when the site answers a 404 status for unknown URLs. Sites that return the homepage for every path get a generic 404 page instead, with a note in the export log.
- The DNS-rebinding window between the SSRF guard's lookup and the actual request cannot be closed through the WordPress HTTP API, which does not expose per-request IP pinning. Every redirect hop is validated, which limits the exposure.

## Development

### Continuous integration

Three GitHub Actions workflows run on every push and pull request:

| Workflow | What it checks |
|---|---|
| `.github/workflows/lint.yml` | `php -l` on every PHP file, on PHP 7.4 (minimum), 8.2 and 8.4. |
| `.github/workflows/phpcs.yml` | PHP_CodeSniffer with the `WordPress` and `WordPress-Extra` rulesets, configured in `phpcs.xml.dist`. |
| `.github/workflows/plugin-check.yml` | WordPress Plugin Check, which must report no errors. |

To run the coding-standards check locally:

```bash
composer global config --no-plugins allow-plugins.dealerdirect/phpcodesniffer-composer-installer true
composer global require squizlabs/php_codesniffer wp-coding-standards/wpcs phpcompatibility/phpcompatibility-wp dealerdirect/phpcodesniffer-composer-installer
phpcs
```

`phpcs.xml.dist` and `.github/` are development-only: they are marked `export-ignore` in `.gitattributes`, so they never ship in a release ZIP or the WordPress.org SVN tree.

### Translations

`languages/aouwal-static-site-export.pot` is the translation template. Regenerate it after changing any translatable string:

```bash
wp i18n make-pot . languages/aouwal-static-site-export.pot --domain=aouwal-static-site-export --package-name="Aouwal Static Site Export – Static Site Generator"
```

## Project structure

```
aouwal-static-site-export/
├── aouwal-static-site-export.php          # bootstrap + activation
├── uninstall.php                 # cleanup on uninstall
├── readme.txt                    # WordPress.org-style readme
├── README.md                     # this file
├── LICENSE                       # GPL-2.0-or-later
├── phpcs.xml.dist                # coding-standards config (dev only)
├── .github/workflows/            # lint, PHPCS and Plugin Check (dev only)
├── languages/
│   └── aouwal-static-site-export.pot
├── includes/
│   ├── class-brand.php
│   ├── class-settings.php
│   ├── class-writer.php          # permalink → path mapping, relative links
│   ├── class-export-state.php    # cross-run fingerprints for changed-only exports
│   ├── class-url-discovery.php   # URL enumeration
│   ├── class-crawler.php         # loopback HTTP fetch
│   ├── class-html-processor.php  # link rewriting + markup cleanup
│   ├── class-asset-processor.php # asset download + CSS recursion
│   ├── class-exporter.php        # chunked job state machine + extras
│   ├── class-network.php         # timeout, delay, origin, TLS and Basic Auth
│   ├── class-deploy.php          # deployment targets (GitHub, Cloudflare Pages, Netlify)
│   └── class-zip.php
├── admin/
│   ├── class-admin.php
│   ├── views/                    # settings, export, deploy
│   └── assets/                   # admin.css, export.js, deploy.js
└── cli/class-cli.php             # WP-CLI command
```

## License

[GPL-2.0-or-later](LICENSE).

## Author

**Abdul Aouwal** — Technical SEO Consultant & Specialist for indexing, crawl & AI visibility.

- Website: [abdulaouwal.com](https://abdulaouwal.com)
- WordPress.org: [Aouwal Static Site Export – Static Site Generator](https://wordpress.org/plugins/aouwal-static-site-export/)
- GitHub: [@aouwalitshikkha](https://github.com/aouwalitshikkha)
- LinkedIn: [aouwalitshikkha](https://www.linkedin.com/in/aouwalitshikkha/)
- Instagram: [@aouwalcmc](https://www.instagram.com/aouwalcmc)
- Facebook: [itshikkha](https://www.facebook.com/itshikkha/)
- Pinterest: [aouwalitshikkha](https://www.pinterest.com/aouwalitshikkha/)
