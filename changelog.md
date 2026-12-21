# Changelog

Every release of Aouwal Static Site Export, newest first. The `readme.txt` changelog keeps the current and previous release; this file keeps the full history.

## 2.5.0

* New: SEO plugin head tags are preserved exactly as written. Yoast SEO, Rank Math and other plugins' robots meta (including `noindex`), canonical, prev/next/author and hreflang alternate links keep their exact absolute URLs; Open Graph, Twitter and JSON-LD blocks are untouched. Body links are still rewritten for a portable static export. Previously `noindex` robots meta was removed and canonical and hreflang links were rewritten to relative paths.
* New: the Deploy screen shows a live progress bar and status line while a deployment runs (GitHub, Cloudflare Pages, Netlify), then a clear **Deployment complete** or **Deployment failed** result with one row per target, the provider message and a **View commit** link. Works on the Deploy tab, target configuration screens and the Overview deploy panel. A new `aouwal_deploy_progress` AJAX endpoint serves the progress while the deploy request runs; progress writes are throttled and the final state always comes from the deploy response.
* New: Audit includes a **Compatibility report** listing dynamic features that stop working on a static host: forms posting to WordPress or the site, search forms without an index, WooCommerce and login links, AJAX/REST references, third-party embeds and external scripts/styles. Each row has a certainty (Confirmed or Possible), a suggestion and the exported page URL; findings are deduplicated per page and kind, capped at 10 per page, and skip the generated `404.html` and external form actions. The summary shows the compatibility count, and the findings are included in the Audit JSON/CSV downloads, CLI `audit --format=table|json|csv`, `status --format=table|json|csv`, `verify --format=table|json|csv` and REST `/verify/{id}`.
* Performance: URL discovery primes the post cache once per chunk instead of running one `SELECT` per permalink (discovery queries 192 → 27 in the 2.5.0 profile). Cross-request cache invalidation clears only the changed plugin option instead of reloading all autoloaded options (previously 9 full `alloptions` reloads per crawl batch). `aouwal_jobs` and the other large plugin options are stored with autoload off (database version 4 upgrade; no table or data change). A crawl batch writes the job row once with stats and heartbeat merged, finalize merges stats once, lock refreshes are throttled, and queue/state writes use direct prepared SQL so `wpdb` no longer runs a `SHOW FULL COLUMNS` lookup per table per batch. Total queries dropped 1,681 → 1,040 (−38%) and finalize 151 → 76 queries on the same 184-URL benchmark, with identical output and peak memory.
* Docs: the Read the Docs site is updated for every 2.5.0 change, including a Compatibility report guide, a Release notes page, SEO plugin tags, deploy progress, CLI/REST output and the performance profile.

## 2.4.0

* Compatibility: tested with WordPress 7.2 and PHP 8.6. The admin scripts no longer use `jQuery.isArray` or `jQuery.trim`, both removed in jQuery 4, and `readme.txt` declares `Tested up to: 7.2`.
* Fix: the export audit resolved relative links one segment too far and reported paginated archive links as broken. It now resolves each path segment once.
* Fix: a job could remain in the finalize post stage when two finalize requests overlapped. Finalize now repairs a finished post stage to done, releases the lock, and refuses to move a done job back into finalize.
* Fix: the restore notice no longer claims Static mode serves the snapshot when Static mode is off.
* New: automated QA. Unit, WordPress integration and JavaScript suites, a 937-entry function inventory checked at generation time, and a single `QA gate` workflow with lint (PHP 7.4-8.6), PHPCS, Plugin Check, unit, integration (WordPress 6.0 and latest), ESLint, Jest and the inventory check.

## 2.3.0

* New: optional Pagefind search. Install the Pagefind binary on the server, select Pagefind in Settings > Cleanup & output > Search, and the export runs it against the finished pages to build a compressed local index with its own UI. The built-in JSON index and Pagefind are mutually exclusive. A missing binary, disabled PHP process functions or a failed build is reported in the export log and never fails the export: partial output is deleted and, when no index exists, the injected asset tags are removed again. A rebuild runs in a temporary folder and only replaces `pagefind/` after it succeeds, so a failed rebuild keeps the previous working index and its references. The 404 page is excluded from the index, and `wp aouwal-static-export pagefind` builds the index later and adds the UI to pages exported without it. The plugin does not bundle the binary or any Node package.
* New: sitemap.xml is split into protocol-compliant child sitemaps when an export exceeds 50,000 URLs or 50 MB uncompressed. sitemap.xml becomes a sitemapindex, each child keeps its lastmod values, rows are read in bounded batches, and Static mode serves the child files. The byte budget counts the XML declaration and the credit comment, so the written file, not just the URL lines, stays within the limit, and deduplication is per child so memory is bounded by one sitemap instead of the whole site.
* Fix: Static mode ETags are derived from the bytes of the selected representation (xxh128 or sha1), so a same-size overwrite within the same second changes the validator instead of returning a stale 304. A file that cannot be read gets no validator and is never answered with 304, so the old mtime-plus-size fallback can no longer collide.
* Fix: outbound webhook and REST requests pin the exact address that was validated, verify that WordPress actually selected the cURL transport before sending, and refuse a non-loopback request when pinning cannot be guaranteed. IPv4-mapped IPv6 addresses are normalised, so `::ffff:a9fe:a9fe` cannot reach 169.254.169.254, and the Alibaba (100.100.100.200) and AWS IPv6 (fd00:ec2::254) metadata endpoints are blocked even when private hosts are allowed.
* Fix: the ZIP manifest is written while the tree is walked instead of building a full path array and a second joined string in memory.
* Fix: the export lock uses compare-and-swap for heartbeat, stale-lock removal and release, so a lock cannot be refreshed or deleted after another request took it over. A batch or finalize request that cannot prove lock ownership stops instead of writing. Batches refresh the lock every few items and before saving progress, and finalize refreshes it before every packaging step, so a long batch or ZIP build cannot go stale.
* Fix: finalize and discovery steps write the job with a compare-and-swap and refuse to overwrite a pause or cancel that landed while the step was running. Pause and resume do the same, and a cancelled job can never be turned back into a paused or running one.
* Fix: the Generic REST manifest is encoded while the tree is walked, so the complete file array is never held in memory. The size limit and the memory budget count the real encoded body, and when PHP reports unlimited memory the budget subtracts the memory the request already holds.

## 2.2.0

* Fix: Retry-After is honored in both the delta-seconds and HTTP-date forms, for the crawler and for GitHub, Cloudflare Pages and Netlify deployment retries.
* New: `wp aouwal-static-export deploy --target=github,cloudflare` deploys only the selected targets. An unknown or disabled target exits 2 before any request.
* Fix: Static mode sends an ETag and Last-Modified and answers If-None-Match and If-Modified-Since with 304. The ETag is per representation, so gzip and identity responses do not collide, and an expired file still falls through to WordPress.
* New: sitemap.xml includes lastmod for posts, pages, archives and the home page, from post_modified_gmt, so search engines can prioritize updated content.
* Fix: changed-only exports and Static mode now react to menu, widget, Customizer, theme and plugin changes. The export signature includes menus, widget options, theme mods and site identity, and Static mode purges the served copy and schedules a rebuild on those changes.
* New: custom redirect rules in Settings, a toggle to disable the built-in redirects, and an import of old post slugs as 301s. Rules validate per line with the line number, apply to _redirects, .htaccess and the nginx snippet, and duplicate sources are skipped.
* New: a documented REST API under `aouwal-static-export/v1` for starting and advancing exports, status, history, deploy, rollback and verify, authenticated with application passwords or a REST nonce.
* New: developer documentation for every hook and filter, a custom deployment target example, and new filters for deployment targets, discovered items, static serving and a finished-export action.
* New: an optional comments embed for exported posts: Disqus, Giscus, utterances, Isso or custom code, lazily loaded, with native comments still removed.
* New: Elementor compatibility documentation and a tested fixture covering global styles, responsive layout and localized Elementor assets. No behavior changes for sites without Elementor.
* New: WooCommerce compatibility guidance and a one-click preset that enables the product post type and excludes cart, checkout, account, order and search pages.
* New: a Generic REST deployment target that sends a JSON manifest, the finished ZIP or a custom JSON body to your own endpoint, with encrypted credentials, custom headers, success codes, retries and a test request.
* New: signed webhooks for export and deployment events, with one screen per endpoint, HMAC-SHA256 signatures, custom headers, timeouts, retries, a test event and the last delivery status. Delivery runs on WP-Cron so a slow receiver never blocks an export.
* New: ordered URL rules with include and exclude actions for exact URLs, prefixes, globs, regular expressions, query strings, hosts and file extensions. The first match wins, a test box explains the match, the last export shows included, excluded, duplicate and per-rule counts, and the old Additional URLs and Exclude URLs lists migrate into rules.
* New: staging and production environments with separate public URL, crawl origin, network, auth, Static mode and deployment credentials. The active environment controls exports, Static mode and the Deploy tab; builds record their environment; a staging build can be promoted to production without crawling, with the staging noindex tag removed and the public URL rewritten, optionally deploying in the same step.
* New: optional external asset mirroring for an allowlist of hosts (Google Fonts, jsDelivr, cdnjs and Gravatar by default), with query-safe local filenames, CSS @import and url() recursion, browser user-agent for Google Fonts woff2, per-file extension inference, failed-download URL restoration and host-level failure reporting.
* New: optional image optimization with WordPress-native GD/Imagick handling. Compress JPEG/PNG in place at a configurable quality, or write WebP siblings and rewrite img, srcset and picture sources while keeping the originals. SVG, GIF, oversized, already-WebP and non-smaller results are skipped, conversions respect a per-request time and memory budget, and the report shows converted files, bytes saved and skip reasons.
* New: optional static search. The export writes search-index.json from exported pages only, copies a dependency-free local script and stylesheet, and injects a search box into every page. URL rules and post types are respected, no external request is made, and the index stops at a configurable size without failing the export.
* Fix: hosts that disable `getmypid()` no longer fatal when an export starts; the lock PID falls back to 0.
* Fix: export AJAX failures now show the server message, HTTP status and failed action instead of a generic error, and never print a raw HTML error page.
* Fix: WordPress home paths are stripped only on a path boundary, so `/wp2/` and `/wp-admin/` are no longer treated as `/wp` in the crawler, pagination, sitemap, llms.txt and URL rules.
* Fix: promotion checks every ZIP entry and the archive close, then verifies the finished archive before reporting success.
* Fix: the ZIP manifest is streamed, the search index and llms.txt are built in chunks, and Generic REST manifests have a size limit, so large exports do not hold whole-site arrays in memory.
* Fix: Generic REST ZIP uploads check free PHP memory before reading the archive and fail with a clear message instead of exhausting memory.
* Fix: the export lock is acquired atomically, pause and cancel win over an in-flight batch, and webhook/REST destinations are revalidated and pinned to the validated IP.
* Fix: the Deploy tab shows the last deployment result per target, with the commit link and time, so a finished run is visible without reloading the job. A deployment that times out releases its lock, retries when the branch moved under it, and no longer reports "already running" with nothing behind it.
* Fix: the Comments embed settings render once, with only the fields for the selected provider, instead of a duplicated block that overwrote its own values. The Environments card uses a flat, evenly spaced table.
* Fix: Generic REST API no longer appears twice on the Deploy tab; it was listed as both an available target and a planned one.
* New: staging and production environments. The public URL, crawl origin, network, auth and Static mode are stored per environment, deployment credentials use a separate option, a header switch changes the active environment, builds record it in history and compare, staging pages carry noindex, and Promote to production copies a finished build without crawling, rewrites the public URL, removes the noindex tag and can deploy it.

## 2.1.1

* Fix: the Redirection import writes only plain URL redirects. Rules with the pass, error, random or nothing action type are skipped instead of being turned into 301s, and the Settings row shows how many enabled rules are ready and how many will be skipped.
* Fix: Static mode strips the WordPress home path only on a path boundary. A request to /wp2/ is no longer treated as /wp, and /wp-admin/ no longer becomes p-admin/.
* Fix: a first deployment no longer creates an orphan branch when the repository default branch cannot be read. A missing default branch is treated as an empty repository, while permission, rate-limit and network errors stop the deployment with the original error.
* Fix: a GitHub rate-limited 403 is reported as a rate limit with the reset time, not as a missing permission. A short secondary limit is retried inside the request; a reset further out stops the request without replacing the saved connection check.

## 2.1.0

* New: the Deploy screen lists Amazon S3, Amazon CloudFront, Cloudflare R2, Bunny Storage, Vercel, SFTP and a generic REST API as Coming soon, disabled until each is implemented.
* New: compatible with the Redirection plugin. An optional import writes its enabled rules into `_redirects`, `.htaccess` and the nginx rules. The plugin's data is read-only; regex and wildcard rules are skipped.
* New: Diagnostics tab runs read-only pre-flight checks before an export: loopback request with timing, permalink structure, uploads folder and export folder protection, PHP zip, DOM and mbstring extensions, memory and execution limits, a batch size suggestion, and plugin categories (static generators, page cache, forms, shop, membership). Each failed check carries a fix hint, and Site Health shows the same result.

* Fix: GitHub pruning is limited to a repository folder. Saving with removal on and no folder set now turns removal off with a notice, and the deployment repeats the check for older settings and WP-CLI. The repository root is never pruned, so a README, workflow or source file cannot be deleted by an export.
* Fix: rolling a GitHub target back with a repository folder set restores that folder only. Paths outside it keep their current content, and the folder is stored on the publication so changing the setting later cannot move the rollback.
* Fix: the GitHub connection check proves write access with a single throwaway blob. A read-only token is now reported as a configuration error that names the missing permission, instead of connected.
* Fix: a very large repository keeps change detection. When GitHub truncates the file listing, the configured folder subtree is compared instead, so changed files upload as usual. At the repository root the full upload still happens, says so, and removes nothing.
* Fix: with "Rewrite uploads path" on, old /wp-content/uploads/ URLs now redirect to the new folder in _redirects, .htaccess and the nginx rules, including subdirectory installs.
* Fix: the nginx snippet points its 404 page and internal location at the configured base path, so a subdirectory install matches the generated .htaccess.
* Fix: WordPress speculation-rules script tags are removed from exported pages. They prerender dynamic paths that do not exist on a static host and left stale wp-content/uploads strings in the markup.
* Fix: deployment requests retry transient failures. Network errors, 408, 425, 429 and 5xx responses are retried twice with a short backoff that honours Retry-After, for GitHub, Cloudflare Pages and Netlify. Other 4xx responses stay final.
* Fix: a URL refused by the safety checks is not retried when the admin language is not English. The retry decision now uses a flag from the guard instead of looking for the English word "blocked" in the message.
* Fix: the deployment lock is refreshed while a deployment runs, so a large export cannot lose exclusivity halfway through and be deployed twice at the same time.
* Fix: the GitHub "Delete repository files that are no longer in the export" checkbox is disabled until a repository folder is set, instead of accepting a tick and reverting it on save.
* New: "Test saved settings" on a verified host, so an expired token can be checked without reopening the token fields.
* Fix: Test saved settings checks the stored configuration, not values typed into the form but not saved.
* Fix: the Export screen no longer reports a long packaging or deployment step as interrupted. It follows finalize progress and leaves the decision to the server heartbeat instead of counting only processed items.
* Fix: Netlify connection results appear in the Netlify card instead of the first result box on the page.
* Fix: a Netlify deployment is recorded as live only when Netlify reports it ready. A deploy that is still processing is accepted with a message that says so, and it no longer replaces the previous publication in the history.
* Fix: publication history shows the repository folder a GitHub deployment used.
* Fix: GitHub publications created before 2.0.1 show "Folder not recorded" instead of nothing, and the deploy card shows how long ago the connection was verified.
* Fix: Overview shows publish mode as "On publish" instead of "Not scheduled", and no longer warns about a missing WP-Cron run in that mode.
* Fix: uninstalling the plugin deletes the export lock option as well.
* Internal: the writer and the generated _headers file read the uploads folder from the same helper as the redirects and server rules.
* Internal: deployment retries skip the pause when the host disables usleep(), and repeated connection tests reuse one content-addressed probe blob instead of adding objects.
* Internal: admin.css is plain UTF-8 without a BOM, and the accordion toggle uses a CSS escape for the minus sign.

## 2.0.0

* New: rebuilt admin with eight screens (Overview, Export, Compare, Log, History, Settings, Deploy, Help), full-width cards and toast notices.
* New: Overview is a working hub. Run an export with the saved settings, deploy to any configured host, and see the latest deployments, publication history and recent builds.
* New: History tab lists every kept export (ZIP, restore) and every publication (status, rollback).
* New: verified two-step deployment for GitHub, Cloudflare Pages and Netlify. Credentials are proven first, then the destination appears; a passing check saves the settings.
* New: export operations in the admin and WP-CLI: restore, integrity verify, audit, compare and publication rollback.
* New: settings for 'Exports on Overview', 'Publications on Overview' and 'Keep last publications'.
* Improved: export progress counts skipped items, Resume is offered after 90 seconds without progress, and the completion notice appears once per run.
* Fixed: automatic deployments are recorded in the publication history, and deployments that change nothing no longer create entries.
* Fixed: a failed repository tree read reported an error instead of uploading the whole export again.
* Fixed: an expired or revoked token is explained, marks the host 'Bad configuration' and hides the destination step until it is proven again.
* Fixed: consistent spacing between cards on every screen.
* Readme, README and the translation template updated.
## 1.17.0
* New: custom `_headers` rules. Enter `_headers` syntax in Settings and it is merged before the generated cache rules, so a matching path can override cache, add security headers, `X-Robots-Tag`, CSP or CORS. Invalid input is rejected with a notice and the previous value is kept.
* New: custom automatic export interval from 1 to 168 hours, in addition to hourly, twice daily and daily. Changing the number reschedules the WP-Cron event.
* New: Apache `.htaccess` generation for static hosting, optional in the ZIP, with pretty 404, cache headers, compression and dotfile protection.
* New: copyable Apache and nginx server rules on the Deploy tab. nginx ignores `.htaccess`, so the separate snippet is shown.
* Readme, README, settings help, changelog, upgrade notice and `.pot` updated.

## 1.16.0
* Large-site reliability: URL discovery now runs in chunks and saves a cursor, so a 10,000-post site no longer needs one huge discovery request. The queue is filled as URLs are found and an interrupted discovery resumes.
* Finalize is staged: 404, sitemap, robots.txt, llms.txt, redirects and headers are written one stage at a time, then the ZIP is packed in chunks from a manifest. A timeout during packaging resumes at the next chunk, and duplicate ZIP entries are skipped on retry.
* The export screen and WP-CLI now show "Discovering URLs", "Processing" and "Packing X of Y files"; pause, resume and cancel work in all three phases.
* Status output reports discovery and finalize progress.
* Readme large-site section, FAQ, settings help, changelog and upgrade notice updated.

## 1.15.0
* New: optional `llms.txt` for AI crawlers, on by default under Settings > Cleanup & output > Generated files. It lists exported pages, posts and other selected post types as Markdown with absolute URLs and short excerpts, grouped by type.
* Only URLs that were actually exported are listed, so drafts, excluded URLs and disabled post types stay out. Links use the Public URL setting when set, otherwise the site URL.
* The export log reports how many links `llms.txt` contains, and the file is included in the ZIP.
* New: "Remove WordPress API and discovery links" cleanup setting, on by default. It removes wp-json/REST, oEmbed, EditURI/RSD, wlwmanifest, pingback and shortlink link tags from exported HTML.
* Static mode now strips the matching `Link` response headers (`rel="https://api.w.org/"`, REST JSON alternate, shortlink, EditURI, wlwmanifest) and `X-Pingback`, so a static response no longer advertises wp-json endpoints. Canonical, hreflang, prev/next, author and feed links, plus preload/prefetch Link headers, are kept.
* Body anchors that point at `/wp-json/` or `?rest_route=` are unwrapped instead of becoming dead `#` links. A post slug that merely contains "wp-json" is not affected.
* The setting is part of the changed-only signature, so toggling it forces a full export.
* Default on preserves the previous export output; turning it off keeps the links.

## 1.14.0
* New: optional on-server static mode (Settings > Static mode). The last finished export is served to anonymous GET and HEAD requests from disk, without rendering a template, so a site gets static delivery without moving hosting.
* Bypass list: logged-in users, POST, REST, XML-RPC, previews, customizer, admin, AJAX, feeds, embeds, password-protected posts, WooCommerce cart/checkout/account, 404s, range requests and any request with a query string always use WordPress.
* Maximum age setting (1 to 720 hours, 24 by default). An expired file is not served: WordPress renders that request and a WP-Cron rebuild refreshes the export in batches.
* Publishing or updating a post deletes its page, the home page and the posts page immediately and schedules a rebuild.
* "Purge static cache" on the Settings screen removes the served copy and schedules a rebuild. The downloaded ZIP is kept.
* The Static mode section shows the last export, its page count and size on disk.
* New: automatic exports (Settings > Automatic exports). Choose off (default), after a post is published, updated or deleted, or an hourly, twice-daily or daily schedule.
* Publish mode is debounced: changes within a couple of minutes share one export. Automatic runs reuse the chunked exporter and the export lock, so two runs never overlap and a paused export is left untouched.
* The recurring event is recreated when the plugin is activated again and removed on deactivation.
* The crawler sends a marker header so the exporter's own loopback requests always read live WordPress output instead of the old static file.
* Pre-compressed `.gz` copies are served with `Content-Encoding: gzip` when the browser accepts gzip.
* No rewrite rules are added. Disabling the mode restores normal WordPress behavior at once.
* Off by default; the export workflow is unchanged for existing users.
* Readme, FAQ and `.pot` updated.

## 1.13.0
* New: optional HTML minification. Removes whitespace between tags and normal comments; text spacing, conditional comments, the credit comment and `pre`/`textarea`/`script`/`style` bodies stay byte-identical.
* New: optional pre-compressed `.gz` sidecars for HTML, CSS, JS, JSON, SVG and XML, for nginx `gzip_static`. Off by default; hidden when PHP has no zlib extension.
* Both settings are part of the changed-only signature, so toggling either forces a full export and never leaves a mixed tree.
* The export log reports original and minified HTML sizes and the number/size of `.gz` files; the WP-CLI JSON summary gains a `stats` object.
* Removing a page or asset also removes its `.gz` sidecar.
* Readme/FAQ, settings table and `.pot` updated.

## 1.12.0
* New: `wp aouwal-static-export run --format=json` prints one JSON object on stdout and sends log lines to stderr. It includes job ID, counts, output directory, ZIP path, bytes, duration, timestamps and deployment results. `--porcelain` is an alias.
* New: `--output-dir=<path>` and `--zip=<path>` copy the finished export to a stable path for cron and CI. Both are validated before the crawl; a non-empty folder or existing ZIP needs `--force`.
* New: an export lock stops two cron or web runs from overlapping. The second process exits 2 with the running job ID and start time, and the lock is released on finish, pause or cancel. A stale lock is ignored after 20 minutes without a batch.
* Documented exit codes: 0 success, 1 completed with failed items or cancelled, 2 could not start.
* Readme: cron and CI examples for JSON output, stable ZIP/output paths and the exit-code contract.

## 1.11.0
* New: direct deployment to Cloudflare Pages. Add the account ID, Pages project name and an API token with Pages Edit access, then push the finished export from the Deploy tab. Off by default and hidden until enabled.
* Files are hashed and checked against the project: only missing assets are uploaded, and one deployment is created with the full manifest. Unchanged files are reused on later runs.
* `_headers` and `_redirects` are sent as Pages configuration, so caching and redirect rules work after a direct upload.
* Optional branch field for a preview deployment; blank uses the production branch.
* Test connection reads the project before uploading. Failures report the Cloudflare error text and keep the local ZIP and export folder.
* Per-target automatic deployment: GitHub and Cloudflare Pages can each deploy after a successful export, independently.
* "Test connection" now tests every enabled target and lists each result. "Deploy last export" deploys to every enabled target.
* New: direct deployment to Netlify. Add the Project ID and a personal access token, then push the export. Only missing SHA1 hashes are uploaded, Netlify publishes the deploy atomically, and removed content disappears.
* Per-target deploy buttons: deploy to GitHub, Cloudflare Pages or Netlify on its own, or use "Deploy all enabled". Results are merged per target instead of replacing the whole last-run table.
* Optional Cloudflare cache purge after a successful deployment: set the zone ID and tick the option; the token then also needs Zone > Cache Purge permission.
* Refactor: a single target registry drives labels, configuration checks, test and deploy methods for all targets.
* Enforced Cloudflare limits (20,000 files, 25 MB per file) with a clear message before the upload starts.
* Fix: when an archive type is disabled, links to it are removed instead of staying broken. Date archive links (`/2026/` and `/2026/11/`) disappear when date archives are off, and `feed/index.xml`, feed directories and every feed link disappear when RSS feeds are off.
* Fix: a fallback 404 page is now self-contained and styled, with a clear message, a home link and a `noindex` robots tag. Themed 404 pages also get `noindex` when they do not already have it.
* New 404 page setting: use the theme template or a built-in page that looks the same on every theme and has no search box or archive widgets. Both modes add a base URL so relative CSS and menu links keep working when the 404 is served at `/2026/11/` or any other depth.
* Cloudflare token encrypted at rest, never rendered, never logged, and removed on uninstall with the rest of the deployment option.
* Fix: when comment forms are removed, "Leave a comment" links and leftover comment wrappers (`comments-area`, `comment-respond`, `comment-list`, `comments-wrapper` and similar) are removed too. Tested with Twenty Twenty-Five, Twenty Twenty-Four, Twenty Twenty-Three, Astra, Kadence, OceanWP and GeneratePress.

## 1.10.0
* New: direct GitHub deployment from the Deploy tab. Add a repository owner, repository name, branch, optional folder and a personal access token, then push the finished export with one commit. Off by default and hidden until enabled.
* Only changed files are uploaded: each exported file is hashed as a git blob and compared with the branch tree, so unchanged files are skipped.
* A missing branch is created from the default branch on the first deployment. An optional setting removes repository files that are no longer in the export; it is off by default and limited to the selected folder.
* The token is encrypted at rest with sodium or OpenSSL, never rendered back, never written to the export or the log, and cleared when the option is removed on uninstall.
* "Test connection" verifies the token, repository and branch before a push. Failures report the GitHub error text and leave the local ZIP and export folder untouched.
* New "Deploy automatically after every successful export" option, a "Deploy last export" button, and `wp aouwal-static-export deploy`.
* Deployment results are stored on the export job and shown in the Deploy tab.

## 1.9.0
* New: changed-only export. Settings > Export mode adds a second mode that starts from the last export and re-exports only what changed, while full export stays the default.
* Posts and pages are tracked by `post_modified`, so an unchanged page is not requested at all and its copied file is kept.
* Taxonomy, author and date archives use a count plus modification-time sum, so editing, adding or removing a post re-exports every archive that contains it. The homepage, the posts page, feeds and additional URLs are always rebuilt.
* Assets are revalidated with a conditional request (`If-None-Match` / `If-Modified-Since`). A 304 Not Modified keeps the copied file, so a replaced image with an unchanged URL is still picked up.
* Files for deleted posts are removed from the new export and the log reports how many were dropped.
* A run falls back to a full export automatically when the previous files cannot be trusted: a plugin, WordPress or theme update, a permalink or site URL change, or any output setting change. A missing or unreadable previous folder also forces a full export.
* New WP-CLI flags `--changed-only` and `--full` for a single run without changing the saved setting. `status` now prints the export mode.
* New database table `{prefix}aouwal_export_state` storing one fingerprint row per page and asset, with an automatic schema upgrade on update. The table is dropped on uninstall.
* Fix: response headers are now read correctly, so content-type detection and asset validators see the real header values.

## 1.8.0
* New: transient crawl failures are retried automatically. Timeouts, HTTP 408, 425, 429 and 5xx responses are retried with a short backoff (0.25 s, 0.5 s, 1 s), honouring Retry-After when the server sends it.
* The retry count is configurable in Settings > Network (0 to 5, default 2). Zero restores the old single-attempt behaviour.
* Permanent errors such as 401, 403 or 404 are never retried, and a URL refused by the safety checks is not retried either.
* New Crawl health report on the Export screen: exported, skipped and failed counts, the reason for each failure, the number of attempts, and the page or stylesheet that referenced a failed asset.
* New "Retry failed" button reprocesses only the failed items of the last export, reuses the files already written and rebuilds the ZIP in place.
* New WP-CLI command `wp aouwal-static-export retry [--batch=<n>]`. `status` now prints failure reasons and the failed URLs.
* Retry attempts appear in the log, and the final notice lists the failure reasons.
* Database: job items now store the origin URL and the attempt count, with an automatic schema upgrade on update.

## 1.7.0
* New: optional path rewrite for uploaded media. Settings > Paths can move /wp-content/uploads/ to a shorter folder such as /uploads/ or /media/ in the export.
* When enabled, every reference and file uses the new folder: HTML attributes, CSS url() and @import, srcset variants, manifest icons, the file layout and the ZIP, plus the _headers cache rule.
* Off by default, so the export keeps the live /wp-content/uploads/ structure byte for byte when it is disabled.
* The change is URL-only: it does not remove other WordPress fingerprints such as generator meta tags or already-localized script paths.
* Trade-off at the time: old /wp-content/uploads/ links stopped working unless you added redirects. The generated _redirects, .htaccess and nginx rules now do that for you.
* Sanitizes the target folder to a safe relative path and ignores an empty or invalid value.

## 1.6.0
* New: Pause, Resume and Cancel controls on the Export screen. A long export can be stopped at a batch boundary without losing progress, and a wrong export can be aborted.
* Pause keeps the output folder, the ZIP is not built, and Resume continues from the next pending URL. Pages exported before the pause stay in the final site.
* Cancel deletes the partial output folder, the ZIP and the remaining queue rows, records the last processed URL in the log, and leaves the Start button ready for a new export.
* The export phase is stored on the server (`crawl`, `paused`, `done`, `cancelled`), so reloading the screen restores the paused export with its Resume and Cancel buttons. The loop never resumes on its own.
* A job that stopped making progress is marked as interrupted after five minutes without a written file, and the screen offers Resume or Cancel instead of showing a stalled crawl.
* A batch or a finalize request that reaches the server after a cancel repeats the cleanup, so no file written by the in-flight batch survives.
* New AJAX actions for pause, resume, cancel and status, so the controls act without reloading the screen.
* New WP-CLI commands: `wp aouwal-static-export status`, `cancel` and `resume --batch=<n>`. `cancel` exits with 1 so a cron script stops before pushing a partial build.
* The `_redirects`, `_headers`, `robots.txt` and `sitemap.xml` files are only written by a completed export, never by a paused or cancelled one.

## 1.5.0
* New Network settings section: request timeout, delay between requests, crawl concurrency, custom crawl origin, TLS verification and HTTP Basic Auth.
* HTTP Basic Auth support for protected and staging sites. Credentials are sent only to the site's own hosts, never to external asset hosts, and never after a redirect to another domain.
* The Basic Auth password is encrypted at rest with sodium or OpenSSL, keyed from your WordPress salts. It is never rendered back into the settings page and never written to the export log.
* Custom crawl origin: crawl through a container name or reverse proxy while links, canonical URLs and sitemap entries keep the site URL. Link-local and cloud metadata addresses stay blocked.
* TLS verification modes: verify everywhere, verify except on local hosts (previous behavior, still the default), or verify against a custom CA bundle.
* Request timeout is now a setting (60 seconds by default, up to 120) instead of a hard-coded value, and the delay between requests can be set from 0 to 3000 milliseconds.
* WP-CLI: `wp aouwal-static-export run` accepts `--timeout`, `--delay` and `--origin` for a single run without saving them.
* Defaults reproduce the previous behavior exactly, so an untouched install crawls the same way as before.

## 1.4.1
* Documentation: new "Automate exports with WP-CLI and cron" section with a cron, unzip, commit and push recipe.
* Documentation: the large-site FAQ now lists the real batch size range (1 to 50, default 5), explains that each batch is one request, and adds memory guidance.
* Documentation: new FAQ about scheduling exports and publishing to Netlify, Cloudflare Pages or S3 automatically.
* No code changes in this release.

## 1.4.0
* New display name: Aouwal Static Site Export – Static Site Generator, with a clearer short description and tags. The plugin directory slug is unchanged, so updates keep working as usual.
* Archive pagination is now exported. The blog index, category, tag, custom taxonomy, author and date archives include page 2 and later, so older posts stay reachable in the static site.
* Pagination follows your site settings: posts per page, the pagination base and the permalink style. Sites with plain permalinks skip pagination, because a static file server cannot serve ?paged=2 as its own page.
* Paginated archive URLs are left out of sitemap.xml, matching WordPress core sitemap behaviour.
* HTML5 markup is kept intact. `<picture>` and `<source>`, `<video>` and `<track>`, `<template>` blocks and custom elements survive the export without being re-nested.
* Inline scripts that build HTML are no longer truncated by the parser.
* SVG sprite references keep their fragment, so `sprite.svg#icon` icons keep working after asset localization.
* New: automated checks on GitHub Actions for PHP syntax (7.4, 8.2, 8.4), PHP_CodeSniffer with the WordPress and WordPress-Extra rulesets, and Plugin Check.
* New: the plugin ships a translation template at `languages/aouwal-static-site-export.pot`.
* The codebase passes PHP_CodeSniffer WordPress and WordPress-Extra with no errors and no warnings.

## 1.3.0
* Files that cannot be written (permissions, full disk, WP_Filesystem unavailable) are now reported. The page or asset is marked as an error instead of "done", the log names the path, and the export finishes with a warning that counts the failures.
* The generated files (404.html, sitemap.xml, robots.txt, _redirects, _headers) are checked the same way, and the log lists any that could not be written.
* WP-CLI exits with a non-zero status when items fail, so automated exports stop reporting success for an incomplete site.
* 404.html is only taken from the theme when the site actually answers 404 for unknown URLs. Sites that serve the homepage (or a 200 status) get the built-in 404 page and a note in the log. Settings > Cleanup &amp; output > 404 page lets you choose the built-in page on purpose: it has no search box or archive widgets, a home link and works at any URL depth.
* New "Maximum asset size" setting (25 MB by default). Larger files are skipped with a clear error instead of being loaded into memory. HTML pages are never truncated.
* Security: every redirect hop is validated by the SSRF guard, so a public URL cannot redirect the request to localhost, a private range or a link-local address.
* Security: the guard resolves both A and AAAA records and validates every address. IPv6-only hosts now work, and IPv4-mapped IPv6 addresses cannot bypass the private-range checks. DNS results are cached per request.
* The previous ZIP file is removed through WP_Filesystem instead of raw unlink(), with a clear error when it cannot be removed.
* Documented the one deliberate WP_Filesystem exception (ZipArchive and the directory iterator used to build the archive).

## 1.2.0
* Settings now control what the export actually does:
* "Remove comment forms and comment sections" now removes comment markup, the comment reply script, comment feed links and the unused block stylesheet.
* "Cloudflare Pages _redirects file" now controls whether that file is written.
* New "Cloudflare Pages _headers file" setting. The file is no longer written unconditionally.
* The RSS feeds setting now also removes the feed rules from _redirects.
* Fixed the nested feed rewrite rule, which used invalid Cloudflare Pages syntax. It is now `/*/feed/ /:splat/feed/index.xml 200`.
* Page URLs with dots in the slug, such as /v1.2/, are exported as v1.2/index.html instead of a file named "v1.2".
* /index.php is exported as index.html, and other .php pages as .html, instead of nested folders.
* Sites installed in a subdirectory no longer treat sibling paths such as /w2/ as internal, and no longer strip their prefix.
* The base element is removed from exported pages, because every URL is rewritten.
* Images that use data-lazy-src with a URL the export does not download no longer lose their src attribute.
* The "Strip cache-busting query strings" setting was removed. Query strings are always stripped, because a static file server cannot serve style.css?ver=1.2 differently from style.css.
* Documentation, the settings table and the Deploy tab now describe the optional cleanup and generated files accurately.
* Removed an unused deactivation cron hook and an undocumented WP-CLI --keep-zip option.

## 1.1.2
* The PHP zip extension is now checked when the export starts, before any page is crawled, instead of after a full export.
* The Export tab shows a clear message and disables the start button when the zip extension is missing.

## 1.1.1
* Removed the unused localized AOUWAL.batch value. The batch size is read server-side on every request, so exports always use the current setting.
* Corrected the project structure tree in the README so it matches the actual file layout.

## 1.1.0
* Security: export ZIP downloads now use a signed, expiring admin link instead of a permanent public URL. A shared or leaked link stops working when the nonce expires and when the job is pruned.
* Security: the export folder is protected from direct browsing with an index.php guard and, on Apache, a .htaccess deny rule.
* New aouwal_export_dir filter to store export files outside the web root (recommended on Nginx).
* The Deploy tab shows a ready-to-paste Nginx deny rule when the server runs Nginx.
* WP-CLI prints the local ZIP path instead of a public URL.
* Fixed the Deploy tab and README instructions for exports that have no wrapper folder.

## 1.0.3
* Fixed link hint tags (preconnect, dns-prefetch, prerender, profile) being downloaded and rewritten to broken local files.
* Fixed multi-token rel values (for example "preconnect dns-prefetch") being misclassified.
* Localize web app manifest icon and shortcut URLs so they work on the static site.

## 1.0.2
* Removed the non-HTTP-API remote fetch fallback from the crawler; all remote requests now use the WordPress HTTP API (`wp_remote_get`) exclusively.

## 1.0.1
* Renamed to "Aouwal Static Site Export" (aouwal_) with a distinctive slug. Previous sts_ settings and job table are migrated automatically on activation.
* Export output is written via WP_Filesystem only, inside the plugin's own uploads directory.
* Server-side fetching is restricted to the site's own hosts and public IPs (SSRF hardening).

## 1.0.0
* Initial release.
* Renamed from the pre-release "WP Static Export" (wse_) to "Site to Static" (sts_). Leftover pre-release options and database table are removed automatically on activation.
