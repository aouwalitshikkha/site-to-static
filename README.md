# Aouwal Static Site Export – Static Site Generator

**By [Abdul Aouwal](https://abdulaouwal.com) - Technical SEO Consultant**

[![WordPress.org](https://img.shields.io/badge/WordPress.org-Aouwal%20Static%20Site%20Export-21759b?logo=wordpress&logoColor=white)](https://wordpress.org/plugins/aouwal-static-site-export/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/gpl-2.0.html)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)](https://www.php.net/)
[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759b?logo=wordpress&logoColor=white)](https://wordpress.org/)

Also on the WordPress plugin directory: **<https://wordpress.org/plugins/aouwal-static-site-export/>**

A WordPress static site generator that crawls your own site, localizes every asset, writes a portable static HTML build, and deploys it to Netlify, Cloudflare Pages or GitHub Pages without leaving the admin.

---

## What's new in 2.6.0 (in development)

- **Multilingual export (WPML, Polylang, TranslatePress)**: exports every active language with the live path prefixes (`/de/`, `/fr/`), keeps translated slugs where the plugin provides them, writes one sitemap entry per language URL, and points hreflang alternates at the exported public URLs instead of localhost. Language switcher links work offline.
- **Multisite support**: a Network Admin **Static Export** screen exports any subsite in its own blog context (correct domain, uploads folder and settings) or runs a **Network export** that puts every site in its own `site-<blog id>` subfolder with a combined `export-log.txt` / `export-log.json` and one downloadable ZIP. Subsite exports need `manage_options` on that site; network exports need `manage_network`. Single-site installs are unchanged.

## What's new in 2.5.0

- **SEO plugin tags preserved exactly**: Yoast SEO, Rank Math and other plugins' robots meta (including `noindex`), canonical, hreflang, Open Graph, Twitter and JSON-LD are exported as written.
- **Deploy progress and results**: a live progress bar and stage messages while deploying, then a clear **Deployment complete** or **Deployment failed** result per target with a **View commit** link.
- **Compatibility report**: Audit lists forms, search, WooCommerce/login links, AJAX/REST references, embeds and external scripts that may stop working on a static host, marked Confirmed or Possible, in the admin, CLI and REST API.
- **Faster exports**: 38% fewer database queries on the 2.5.0 benchmark (discovery 192 → 27, finalize 151 → 76) with identical output.

## What's new

- **Rebuilt admin**: nine screens (Overview, Export, Compare, Log, History, Settings, Deploy, Diagnostics, Help) built around cards, with a working Overview hub.
- **Diagnostics**: one button runs read-only pre-flight checks for loopback, permalinks, uploads, PHP limits and plugin conflicts, and the same result appears in Site Health.
- **History tab**: every stored export and every publication in one place, with ZIP download, restore and rollback.
- **Verified deployment setup**: each host asks for credentials first, proves them, then reveals the destination settings. A rejected token turns the host card to *Bad configuration* and hides the destination until it is fixed.
- **Export operations**: restore, integrity verify, audit and side-by-side compare, from the admin and from WP-CLI.
- **Publication rollback** per host: restores the previous live deployment without crawling again.

## Why you need a static site generator

WordPress renders every page with PHP and a database query. A static site generator turns those pages into finished HTML files once, so a request becomes a file read on a CDN.

- **Speed**: no PHP, no database, no plugin stack per request. Pages arrive as pre-built HTML with local assets.
- **Security**: the published site has no login form, no REST API, no database and no plugin attack surface. Compromising a static file is not a thing.
- **Cost**: static hosting is free or near-free on Netlify, Cloudflare Pages and GitHub Pages, and needs far less server than WordPress.
- **Reliability**: there is nothing to crash under load. Traffic spikes are the CDN's problem, not yours.
- **Reversibility**: every deployment is recorded, so a bad publish rolls back to the previous publication in one click.

You keep WordPress as the editing tool and publish the result as a static site. That is the whole idea.

## What the plugin does

| Capability | Available | What it does |
| --- | --- | --- |
| Full export | Yes | Crawls every page and asset into static HTML. |
| Changed-only export | Yes | Re-exports only modified posts, their archives and changed assets. |
| URL discovery | Yes | Posts, pages, CPTs, taxonomy, author and date archives, extra URLs. |
| Multilingual export | Yes | WPML, Polylang and TranslatePress: every language, live path prefixes, per-language sitemap entries, public hreflang alternates and offline language switcher links. |
| Multisite export | Yes | Export any subsite from Network Admin, or run a network export with each site in its own subfolder, a combined log and one ZIP. |
| Asset localization | Yes | Downloads CSS, JS, images and fonts, rewrites `url()`, `@import` and `srcset`. |
| Uploads path rewrite | Yes | Serves media from a shorter folder instead of `/wp-content/uploads/`. |
| HTML cleanup | Yes | Removes API links, generator tags, comment forms, disabled archive and feed links. |
| 404 page | Yes | Theme 404 or a built-in page, both with `noindex` and a working base path. |
| `sitemap.xml` / `robots.txt` | Yes | Written from the URLs that were actually exported. |
| `llms.txt` | Yes | AI-readable index of the exported pages. |
| Custom `_headers` | Yes | `_headers` syntax merged ahead of the generated cache rules. |
| `.htaccess` and nginx rules | Yes | Apache file in the ZIP plus a copyable nginx snippet for 404, cache and compression. |
| Redirection import | Yes | Enabled rules from the Redirection plugin are written into `_redirects`, `.htaccess` and nginx. |
| Minify and gzip | Yes | Conservative HTML minifier and `.gz` sidecars for static hosting. |
| Deploy to GitHub | Yes | Verified setup, one commit per deployment, optional prune. |
| Deploy to Cloudflare Pages | Yes | Direct upload, only changed assets, optional zone cache purge. |
| Deploy to Netlify | Yes | Digest deploy, uploads only what Netlify does not already have. |
| Rollback | Yes | Restores an earlier publication on its host. |
| Export history | Yes | Every kept export with its ZIP and status. |
| Restore | Yes | Makes an older export the active snapshot without crawling. |
| Verify | Yes | Checks the output folder against the ZIP manifest. |
| Audit | Yes | Reports broken links, missing assets and redirect problems. |
| Compare | Yes | File diff and side-by-side browser preview of two exports. |
| Diagnostics | Yes | Read-only pre-flight checks for loopback, permalinks, uploads, PHP limits and plugin conflicts, plus a Site Health test. |
| Scheduled exports | Yes | Publish-triggered, hourly, twice daily, daily or every 1-168 hours. |
| Static mode | Yes | Serves the last export from WordPress itself, with a TTL. |
| Pause, resume, cancel | Yes | Stops and continues a crawl without losing finished pages. |
| Retry failed items | Yes | Re-queues the URLs that failed in the last run. |
| WP-CLI | Yes | Full export, history, integrity and deployment automation. |

## Requirements

- WordPress 6.0 or newer.
- PHP 7.4 or newer with `zip`, `dom`, `mbstring` and `curl`.
- Enough memory for the largest page you export; 256 MB is a safe floor on large sites.
- An API token only if you deploy: fine-grained or classic GitHub token, a Cloudflare API token with *Pages: Edit*, or a Netlify personal access token.

## Installation

1. In WordPress, go to **Plugins > Add New** and search for **Aouwal Static Site Export**.
2. Install and activate it.
3. Open **Static Export > Overview** and run your first export.

From a ZIP: **Plugins > Add New > Upload Plugin**, choose the archive, install and activate.

From Git:

```bash
cd wp-content/plugins
git clone https://github.com/aouwalitshikkha/site-to-static.git aouwal-static-site-export
```

## Quick start

1. **Overview > Run export.** The crawl works through your pages in batches; progress, log and per-URL results are one click away.
2. **Download ZIP**, or keep the build for deploy and static mode.
3. **Deploy**: configure a host, prove the credentials, pick the destination, save and deploy.

## Admin screens

| Tab | What it is for |
| --- | --- |
| **Overview** | The hub: last export, export and deploy actions, latest deployments, publication history, recent builds. |
| **Export** | Start, pause, resume, cancel, retry; progress, crawl health and the previous exports table. |
| **Compare** | File diff between two exports, plus a side-by-side browser preview. |
| **Log** | The live export log, notices and the per-URL build report. |
| **History** | Every kept export (ZIP, restore) and every publication (status, rollback). |
| **Settings** | Export mode, assets and URLs, paths, network, performance, cleanup and output, automated exports, static mode. |
| **Deploy** | Your last export and one card per host, each with its own configuration page. |
| **Help** | Server rules, hosting guides and setup notes for the exported site. |
| **Network Admin** | Multisite only: export any site in the network, or export all sites into separate subfolders with a combined log and one network ZIP. |

## Deploying

Each host is configured in two steps on its own page:

1. **Credentials**: the token (and account, for Cloudflare). *Check connection* proves it against the API.
2. **Destination**: repository or project, branch, folder, options. The step only appears once the credentials pass, and a passing check saves the form for you.

| Host | Credential | Destination | Notes |
| --- | --- | --- | --- |
| GitHub | Fine-grained or classic token with contents write | Repository, branch, folder, commit message | One commit per deployment; prune is opt-in. |
| Cloudflare Pages | API token with *Pages: Edit* | Account ID, project, branch, message, optional zone purge | Direct upload projects only. |
| Netlify | Personal access token | Site ID or domain | Atomic deploys; SSO-protected sites reject API deploys. |

A token that expires or is revoked is reported as such, the host card switches to **Bad configuration**, and the destination step hides until the connection is proven again. Deployments that change nothing create no publication.

## History, restore, verify, audit, compare

- **History** lists every export the retention setting keeps and every publication the plugin remembers, with status badges.
- **Restore** makes an older export the active snapshot without crawling the site again.
- **Verify** compares the output folder with the ZIP manifest and reports missing or altered files.
- **Audit** scans an export for broken internal links, missing assets and redirect problems.
- **Compare** shows a file-level diff and a side-by-side preview of two builds.
- **Rollback** republishes an earlier publication on its host; pages added after that build disappear, because the deployment tree is replaced.

## WP-CLI

```bash
wp aouwal-static-export run --batch=10
wp aouwal-static-export run --changed-only --format=json
wp aouwal-static-export status
wp aouwal-static-export cancel
wp aouwal-static-export resume --batch=10
wp aouwal-static-export retry
wp aouwal-static-export history
wp aouwal-static-export restore <job-id>
wp aouwal-static-export verify <job-id>
wp aouwal-static-export audit <job-id>
wp aouwal-static-export compare <job-a> <job-b>
wp aouwal-static-export publications
wp aouwal-static-export rollback <publication-id>
wp aouwal-static-export deploy
wp aouwal-static-export delete <job-id>
```

`run` accepts `--format=json|porcelain`, `--output-dir`, `--zip`, `--force`, `--timeout`, `--delay` and `--origin`. Exit codes: `0` clean, `1` finished with failed items or cancelled, `2` could not start.

A cron job that publishes the site:

```bash
wp aouwal-static-export run --batch=10 --zip=/var/www/static/site.zip && unzip -o /var/www/static/site.zip -d /var/www/static/html
```

## Settings reference

| Setting | Default | Description |
| --- | --- | --- |
| Export mode | Full | Full re-crawls everything; changed-only reuses the previous export. |
| Post types | Posts and pages | Which post types are exported. |
| Archives | On | Taxonomy, author and date archives, and RSS feeds. |
| Additional URLs / Exclusions | Empty | Extra pages to include, or paths to skip. |
| Public URL | Empty | Base URL written into the export when it differs from the site URL. |
| Batch size | 5 | URLs crawled per request, 1-50. |
| Request timeout | 60 s | Per-request timeout, 1-120. |
| Request delay | 0 ms | Pause between requests, 0-3000. |
| Retries | 2 | Retries for timeouts, 408, 425, 429 and 5xx, 0-5. |
| Maximum asset size | 25 MB | Larger assets fail instead of being written. |
| Uploads path rewrite | Off | Serves media from a shorter folder. |
| Minify HTML | Off | Conservative minifier; `<pre>`, `<textarea>` and scripts untouched. |
| Gzip static | Off | Writes `.gz` sidecars for HTML, CSS, JS, JSON, SVG and XML. |
| Custom `_headers` | Empty | Merged ahead of the generated cache rules. |
| Generate `.htaccess` | Off | Apache rules for 404, cache and compression. |
| Generate `llms.txt` | On | AI-readable page index. |
| 404 page | Theme | Theme 404 or the built-in page. |
| Keep last exports | 5 | Exports kept on disk, plus the active snapshot and rollback candidates. |
| Exports on Overview | 3 | Rows in the Overview export list. |
| Publications on Overview | 3 | Rows in the Overview publication list. |
| Keep last publications | 10 | Publications remembered per host for rollback. |
| Schedule | Off | Publish-triggered, hourly, twice daily, daily, or 1-168 hours. |
| Static mode | Off | Serve the last export from WordPress, with a TTL of 1-720 hours. |
| Credit link | Off | Optional footer credit. |

## Large sites

Discovery, crawl and ZIP packaging run in resumable chunks, so a 10,000-page site does not need one long request. Use changed-only exports after the first run, keep the batch size at 5-10 on shared hosting, and run from WP-CLI on a server with 512 MB or more.

## Not suitable for

- Sites that need real-time data: shops with carts, logged-in areas, comments, memberships.
- Sites whose URLs are generated per visitor, or that depend on cookies and sessions.
- Sites that rely on a plugin rendering content only at request time with no static fallback.

## FAQ

**How do I export WordPress to static HTML?**
Open Static Export > Export, run the crawl, then download the ZIP or deploy it. The export contains `path/index.html` files plus localized assets.

**Can I deploy to Netlify or Cloudflare Pages?**
Yes. Deploy > Configure host > prove the token > pick the site or project. Both upload only what the host is missing.

**What is a static site generator?**
A tool that renders your pages to HTML once, ahead of time, so they can be served as files instead of being built on every request.

**Does it work for large sites?**
Yes. Discovery, crawl and packaging are chunked and resumable; the readme on WordPress.org covers the numbers.

**How do I roll back a bad deployment?**
History > Rollback on the publication you want live. No crawl is involved.

**Does it work with page builders like Elementor?**
The plugin exports the rendered HTML, so builder output is included. Test your templates once; some widgets inject markup at runtime.

**Does it work with WPML, Polylang or TranslatePress?**
Yes. Every active language is discovered with the same path prefixes as the live site (`/de/`, `/fr/`), translated slugs are used where the plugin provides them, hreflang alternates point at the exported public URLs, and language switcher links work offline because the other-language pages are exported too. Sites without a multilingual plugin behave exactly as before.

**Can I export a subsite or the whole multisite network?**
Yes. In Network Admin open **Static Export**: **Export this site** runs a normal export for that subsite in its own blog context (its domain, uploads folder and settings) and shows live progress and a ZIP link; **Export all sites** needs `manage_network` and writes each site to `site-<blog id>/` inside one network folder with a combined log and ZIP. Single-site installs are untouched.

## Development

- PHP 7.4+ only, no build step, no Composer dependency for the shipped plugin.
- GitHub Actions run PHP lint (7.4, 8.2, 8.4), PHPCS with the WordPress rulesets, and Plugin Check on every push.
- Text domain `aouwal-static-site-export`; the `.pot` lives in `languages/`.

```bash
php -l aouwal-static-site-export.php
vendor/bin/phpcs --standard=phpcs.xml.dist .
```

### Project structure

```
aouwal-static-site-export.php   Bootstrap, activation, schema
admin/                          Screens, views, assets (8 tabs) plus the multisite network screen
cli/                            WP-CLI commands
includes/
  class-exporter.php            Job state machine (discover, crawl, finalize)
  class-url-discovery.php       URL set and pagination
  class-multilingual.php        WPML, Polylang and TranslatePress language URLs
  class-multisite.php           Subsite and network export orchestration
  class-crawler.php             Loopback HTTP with SSRF guard and retries
  class-html-processor.php      DOM rewrite and cleanup
  class-asset-processor.php     Asset download and CSS recursion
  class-writer.php              Permalink to path, ZIP, copy
  class-deploy.php              GitHub, Cloudflare Pages, Netlify, rollback
  class-export-state.php        Changed-only fingerprints and baseline
  class-static-server.php       Serve the export from WordPress
  class-scheduler.php           Cron and publish debounce
  class-server-rules.php        .htaccess and nginx rules
  class-network.php             Timeouts, origin, TLS, credentials
languages/                      Translation template
```

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Author

**Abdul Aouwal**, Technical SEO consultant.
Website: <https://abdulaouwal.com>
Plugin: <https://wordpress.org/plugins/aouwal-static-site-export/>
Issues: <https://github.com/aouwalitshikkha/site-to-static/issues>
