=== Aouwal Static Site Export – Static Site Generator ===
Contributors: aouwal
Tags: static site generator, static html, cloudflare pages, jamstack, netlify
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Static site generator for WordPress: export pages, CSS, JS and images to static HTML, then deploy to Netlify, Cloudflare Pages or GitHub Pages.

== Description ==


Aouwal Static Site Export is a WordPress static site generator that converts a dynamic WordPress site into a static HTML site. It exports complete pages including CSS, JavaScript, images, fonts, sitemap.xml and robots.txt, ready for Netlify, Cloudflare Pages, GitHub Pages or any static web server.

The export is a plain folder of HTML files and assets. You can commit it to GitHub, upload it to a CDN, or serve it from WordPress itself. No WordPress, PHP or database is needed to serve it.

Author: [Abdul Aouwal](https://abdulaouwal.com), Technical SEO Consultant.

= Why you need a static site generator =

WordPress builds every page with PHP and a database query. A static site generator builds those pages once, ahead of time, so a visit becomes a file read on a CDN.

* **Speed.** No PHP, no database and no plugin stack per request. Pages arrive as finished HTML with local assets.
* **Security.** The published site has no login form, no REST API, no database and no plugin attack surface.
* **Cost.** Static hosting is free or near-free on Netlify, Cloudflare Pages and GitHub Pages, and needs far less server than WordPress.
* **Reliability.** There is nothing to crash under load. Traffic spikes are the CDN's problem, not yours.
* **Reversibility.** Every deployment is recorded, so a bad publish rolls back to the previous publication in one click.

You keep WordPress as the editing tool and publish the result as a static site.

= What the plugin does =

* **Full export**: Crawls every page and asset into static HTML.
* **Changed-only export**: Re-exports only modified posts, their archives and changed assets.
* **URL discovery**: Posts, pages, CPTs, taxonomy, author and date archives, extra URLs.
* **Asset localization**: Downloads CSS, JS, images and fonts, rewrites `url()` and `@import`.
* **HTML cleanup**: Removes API links, generator tags, comment forms, disabled archive and feed links.
* **404 page**: Theme 404 or a built-in page, both with `noindex`.
* **sitemap.xml and robots.txt**: Written from the URLs that were actually exported.
* **llms.txt**: AI-readable index of the exported pages.
* **Custom `_headers`**: Merged ahead of the generated cache rules.
* **`.htaccess` and nginx rules**: Apache file in the ZIP plus a copyable nginx snippet.
* **Redirect rules**: Write your own rules in Settings, import enabled Redirection rules, import old post slugs as 301s, and turn the built-in redirects off. Every rule goes into `_redirects`, `.htaccess` and the nginx snippet.
* **Comments embed**: Optional Disqus, Giscus, utterances, Isso or custom code on exported posts, loaded only near the viewport.
* **Minify and gzip**: Conservative HTML minifier and `.gz` sidecars.
* **Deploy to GitHub**: Verified setup, one commit per deployment, optional prune.
* **Deploy to Cloudflare Pages**: Direct upload, changed assets only, optional zone cache purge.
* **Deploy to Netlify**: Digest deploy, uploads only what Netlify lacks.
* **Deploy to your own endpoint**: Send a JSON manifest, the finished ZIP or custom JSON to a REST endpoint, with encrypted auth, custom headers, retries and a test.
* **Signed webhooks**: Notify your own service when an export starts, finishes, fails, pauses or is cancelled, or when a deployment succeeds or fails, with an HMAC-SHA256 signature.
* **More hosts, coming soon**: Amazon S3, Amazon CloudFront, Cloudflare R2, Bunny Storage, Vercel, SFTP and a generic REST API are listed on the Deploy tab as disabled cards.
* **Rollback**: Restores an earlier publication on its host.
* **Export history**: Every kept export with its ZIP and status.
* **Restore**: Makes an older export the active snapshot without crawling.
* **Verify**: Checks the output folder against the ZIP manifest.
* **Audit**: Reports broken links, missing assets and redirect problems.
* **Compare**: File diff and side-by-side preview of two exports.
* **Diagnostics**: Read-only pre-flight checks for loopback, permalinks, uploads, PHP limits and plugin conflicts, also shown in Site Health.
* **Scheduled exports**: Publish-triggered, hourly, twice daily, daily or every 1-168 hours.
* **Static mode**: Serves the last export from WordPress, with a maximum age.
* **Static search**: Optional offline search index with a local dependency-free script and a search box injected into exported pages.
* **Pagefind search**: Optional Pagefind integration for a smaller, compressed index. The plugin runs the binary against the finished export and injects the Pagefind UI; the binary is not bundled.
* **Staging and production**: Two profiles for the public URL, crawl origin, network, auth, Static mode and deployment targets, with a single active-environment switch and a promote step that copies a staging build to production without crawling.
* **Pause, resume, cancel**: Stops and continues a crawl without losing finished pages.
* **WP-CLI**: Full automation of export, history and deployment.
* **REST API**: Start, advance, pause, cancel, list, deploy, roll back and verify exports from `aouwal-static-export/v1` under `/wp-json/`.
* **Additional URLs**: Include pages that are not in the WordPress URL set.
* **URL exclusions**: Skip paths, prefixes or patterns.
* **URL rules**: Ordered include and exclude rules by exact URL, prefix, glob, regex, query string, host or file extension, with a test box and per-rule counts.
* **Redirect files**: `_redirects` and `_headers` for Cloudflare Pages and Netlify.
* **Manifest icons**: Web app manifest icons are localized like other assets.
* **Responsive images**: `srcset`, `sizes` and `picture`/`source` kept and rewritten.
* **Image optimization**: Optionally compress JPEG/PNG in place or write WebP siblings with rewritten `img`, `srcset` and `picture` sources.
* **External assets**: Optionally mirror Google Fonts, CDN files and Gravatars from an allowlist, with local CSS `@import` and `url()` recursion.
* **SEO tags kept**: Canonical, hreflang, Open Graph, Twitter cards and JSON-LD survive the export.
* **Export lock**: A second run cannot start while one is running.
* **Network controls**: Timeout, delay between requests, TLS mode, custom origin and Basic Auth.
* **SSRF guard**: Every redirect hop and resolved A/AAAA record is validated before a fetch.
* **File writing**: Every write is checked, so an unwritable page is reported, not marked done.

= Export WordPress to static HTML =

The plugin discovers every public URL, fetches each one through WordPress so theme templates, shortcodes and plugin output are included, downloads and localizes the assets, then rewrites internal links and packages the result into one ZIP.

You can export:

* Posts, pages and custom post types.
* Category, tag and custom taxonomy archives, author and date archives, including page 2 and later.
* RSS feeds (`feed/index.xml`), removable with one checkbox.
* A `404.html` page, plus `sitemap.xml` and `robots.txt`.
* An `llms.txt` index for AI crawlers: site title, tagline and exported pages grouped by type, each with an absolute URL and a short excerpt.
* Cloudflare Pages `_redirects` and `_headers` files.

Internal links become relative or root-absolute, so the site works on any domain or subfolder. HTML5 markup stays valid: `picture`, `source`, `video`, `track`, `template` and custom elements survive the export. Every write is checked, so an unwritable page is reported instead of being marked done.

= Deploy a static site to Netlify =

Netlify uses the file digest API. Enter the Project ID (also called Site ID) and a personal access token from Applications > Personal access tokens. Every file becomes a SHA1 entry in the manifest, Netlify returns the hashes it lacks, only those are uploaded, and the deploy replaces the previous file set atomically. Sites protected by Netlify SSO or a site password reject API deploys; that is a project setting, not a plugin error.

= Deploy to Cloudflare Pages =

Cloudflare Pages direct upload is the fastest path to a live static site. Use the 32-character account ID, the project name (not the `.pages.dev` hostname) and an API token with Pages Edit access. Only missing file hashes are uploaded, and `_headers` and `_redirects` are included.

Leave the branch blank for production, or enter a branch for a preview deployment. Cloudflare Pages accepts up to 20,000 files per deployment and 25 MB per file; the plugin stops with a clear message before uploading when the export exceeds either limit. A project connected to Git builds from the repository instead, so use the GitHub target for those.

Optional cache purge: set the 32-character zone ID and tick the purge option. The token then also needs Zone > Cache Purge permission, and the purge runs only after a successful deployment.

= Static site export to GitHub Pages =

GitHub needs the account or organisation, repository, branch, optional folder and a personal access token with contents write access. Only changed files are uploaded, one commit is created per run, and a missing branch is created from the default branch. Removing files that are no longer in the export is opt-in. For a first deployment of thousands of files, run `wp aouwal-static-export deploy` from the command line to avoid a web request timeout.

= Jamstack hosting and any static host =

The output is a plain folder of HTML files and assets, which fits any Jamstack workflow: Netlify, Cloudflare Pages, GitHub Pages, Amazon S3, Vercel, a CDN or any static hosting account.

= Automate exports =

Settings > Automatic exports runs an export after a post is published, updated or deleted, or hourly, twice daily, daily, or on a custom 1-168 hour interval. A publish run waits a couple of minutes, so a burst of edits produces one build. Automatic runs share the export lock and wait when an export is paused. The event is removed on deactivation and recreated on activation.

For full control, use WP-CLI with your own scheduler:

    wp aouwal-static-site-export run --batch=10 --format=json --zip=/var/www/builds/site.zip > /tmp/export.json

The JSON object contains `job_id`, `mode`, `counts` (`done`, `error`, `skipped`, `total`), `output_dir`, `zip`, `bytes`, `duration`, timestamps and deployment results; log lines go to stderr. Unzip the ZIP into the repository your host watches, or copy the tree with `--output-dir=/var/www/static-repo --force`, then commit and push.

Exit codes: `0` clean, `1` failed items or cancelled, `2` could not start (running export, invalid flag or path, missing PHP zip extension). Two runs cannot overlap: the second exits 2 with the running job ID, and a lock older than 20 minutes is ignored.

= Serve a static site from WordPress =

Settings > Static mode serves the last finished export to anonymous visitors while the admin keeps working. Logged-in users, POST, REST, previews, AJAX, feeds, WooCommerce cart/checkout/account, 404s and any query-string URL still use WordPress. Files expire after the maximum age (24 hours by default); an expired file triggers a WordPress render and a background rebuild. Publishing a post removes its page, the home page and the posts page and schedules the rebuild; purge cache removes the served copy. Static mode is a snapshot cache, not a page cache plugin: it does not vary by cookie, device or role.

= Pause, resume or cancel an export =

The Export screen has three controls next to Start, so a long crawl is never left running blind. **Pause** stops at the end of the batch and keeps every finished file and the queue. **Resume** continues from the next pending URL. **Cancel** deletes the partial folder and any ZIP, leaving a log line naming the last processed URL. All three take effect between batches, and the state lives on the server, so reloading shows the paused export with its buttons. WP-CLI has `status`, `cancel` and `resume --batch=<n>`; `cancel` exits 1 so a script stops before pushing a partial build.

= Changed-only export for large sites =

Settings > Export mode adds a second mode. **Changed-only** copies the previous export, then re-exports only posts whose `post_modified` changed, the archives that contain them, the home and posts page, and assets whose `ETag` or `Last-Modified` changed; a 304 keeps the copied file. Feeds, additional URLs, the sitemap, robots.txt, `_redirects`, `_headers` and 404.html are always rebuilt, and unchanged pages are not even requested. It falls back to a full export after a plugin, WordPress or theme update, a permalink or site change, or any output-affecting setting. Deleted content is removed from the new export. Run it once without changing the setting with `wp aouwal-static-export run --changed-only`.

= Large sites (1,000+ pages) =

Discovery, crawl and ZIP packaging are chunked and resumable. Batch size is 1 to 50, default 5; use WP-CLI for large sites. See the large-site FAQ for progress, memory, timeouts and changed-only caveats.

= What the export cleans up =

* Removes comment forms, comment sections, "Leave a comment" links and comment feeds (on by default). Leftover theme wrappers such as `comments-area`, `comment-respond` and `comment-list` are removed too, across classic and block themes.
* Removes search forms (on by default).
* Removes WordPress API and discovery links (on by default): wp-json/REST, oEmbed, EditURI/RSD, wlwmanifest, pingback and shortlink tags in the HTML, plus the matching `Link` and `X-Pingback` headers from Static mode responses. Canonical, hreflang, prev/next, author and feed links are kept.
* Strips WordPress version tags.
* Strips staging "noindex" robots meta so the exported site stays indexable.

= Not suitable for =

A static site has no PHP or database, so server-side features stop working:

* E-commerce: cart, checkout, payment and order confirmation.
* Membership sites and logins: no sessions, accounts or password reset.
* Real-time data such as stock levels, prices or dashboards.
* Live search, AJAX filtering, infinite scroll and form submissions.

Keep WordPress, or move those to hosted services first. Static export suits blogs, documentation, portfolios, marketing pages and company sites.

== Installation ==

1. Upload the `aouwal-static-site-export` folder to `/wp-content/plugins/`.
2. Activate the plugin in the Plugins screen.
3. Open the Static Export menu and configure the settings.
4. Run an export, then download the ZIP file.
5. Follow the Deploy tab to publish the site.

== Frequently Asked Questions ==

= How do I export WordPress to HTML? =

Install and activate the plugin, open Static Export, pick the post types and options, then run the export. The plugin crawls the site over loopback HTTP, localizes assets, rewrites links and packages a ZIP. It also writes sitemap.xml, robots.txt, a static 404 and llms.txt. Exports live under wp-content/uploads/aouwal-static-site-export/. Requirements are WordPress 6.0+, PHP 7.4+ and the zip, DOM and mbstring extensions.

= Does it support custom post types, Elementor and WooCommerce? =

Yes. Public custom post types appears in the post type list. Elementor pages keep their generated CSS and responsive layout. WooCommerce has a one-click preset that excludes cart, checkout and account pages.

= Does it export images, CSS and JavaScript? =

Yes. Assets are downloaded, rewritten to relative local paths and cached. CSS `url()` and `@import` references are followed, including fonts and responsive `srcset` images. Image optimization can also compress JPEG/PNG or write WebP siblings with rewritten references.

= Can I mirror Google Fonts, CDN files and Gravatars? =

Yes, opt-in. Settings > Assets & URLs > External assets has a host allowlist with Google Fonts, jsDelivr, cdnjs and Gravatar by default. Allowlisted files are downloaded and their CSS references followed, with the same timeout, SSRF guard and size cap as internal assets. A host outside the list is never fetched. A failed download keeps the original URL and appears in the health report. Gravatars are frozen at export time. 

= Can I include or exclude URLs with ordered rules? =

Yes. Settings > Assets & URLs > URL rules takes one rule per line: include or exclude, then exact, prefix, glob, regex, query, host, ext or contains. The first match wins, so put an include above a broader exclude. The Test rules box explains the match, and the last export reports included, excluded, duplicate and per-rule counts. Old Additional URLs and Exclude URLs lists migrate into rules.

= Can I export only changed pages or a large site? =

Yes. Changed-only mode copies the previous export and re-exports edited posts, the archives that contain them, the home page and changed assets; a 304 keeps the copied file. Large sites use chunked discovery and a resumable finalize, so one request never has to hold every URL or the whole ZIP in memory.

= Can I schedule exports and serve the static site from WordPress? =

Yes. Automatic exports can run on publish, hourly, twice daily, daily or every 1-168 hours. Static mode serves the newest finished export to anonymous visitors and bypasses logged-in users, REST, previews, forms and WooCommerce cart/checkout/account. An expired file falls through to WordPress and a background rebuild is queued.

= Can I deploy to GitHub, Cloudflare Pages, Netlify or my own endpoint? =

Yes. GitHub pushes one commit with only the changed files. Cloudflare Pages uses direct upload with the documented asset hash. Netlify uploads only missing file hashes. The Generic REST target sends a JSON manifest, the ZIP or custom JSON to an HTTPS endpoint with encrypted auth. Tokens are encrypted and never rendered.

= Can I keep staging and production separate? =

Yes. Enable environments in Settings to give staging and production their own public URL, crawl origin, network, auth, Static mode and deployment credentials. The active environment controls exports, the static server and the Deploy tab. Each build records its environment. A staging build cannot be deployed to production until Promote to production copies it without crawling, rewrites the public URL, removes staging noindex and optionally deploys it. 

= Can I send webhooks or use the REST API? =

Yes. Deploy > Webhooks sends signed JSON for export and deployment events with an HMAC-SHA256 signature, retries and a test event. The REST API under `aouwal-static-export/v1` starts and advances exports, reports status and history, deploys, rolls back and verifies, using application passwords or a REST nonce.

= What happens to search, comments and failed pages? =

Search forms and native comments are removed by default. Static search is opt-in: it builds search-index.json from exported pages and injects a local script and search box, so search works offline. The index respects URL rules and post types and stops at a size cap. Pagefind is the alternative: install the binary, select Pagefind in Settings, and the export runs it to build a smaller compressed index with its own UI. The two engines are mutually exclusive, and a missing Pagefind binary never fails the export. Comments can be replaced with Disqus, Giscus, utterances, Isso or custom code. A failed page or asset is reported in the crawl health report with its URL and reason; Retry failed re-queues only those items.


= Can I pause, resume or retry an export? =

Yes. Pause keeps the queue and finished files, Resume continues from the same job, and Cancel removes partial files and the ZIP. WP-CLI exposes status, cancel and resume for cron jobs. Use Retry failed to re-queue only failed pages and assets.

== Screenshots ==

1. Overview is the working hub: the last export, an export and deploy action, the latest deployments, publication history and recent builds.
2. Run an export and follow the live progress, then download the ZIP or go straight to Compare, Log and the previous exports.
3. History lists every stored export with ZIP and Restore, and every publication with its commit reference, status and rollback.
4. Deploy shows one card per host with its status, then a configuration page for GitHub, Cloudflare Pages or Netlify.
5. Each host is verified before its destination settings appear: the token is checked, the repository list loads and the form saves once the connection passes.
6. Settings covers export mode, assets and URLs, paths, network, performance, cleanup, automatic exports and static mode, including how much history is kept and shown.


1. Configure what to export: post types, archives, asset handling, URL style, cleanup options and generated files.
2. Run the export and follow the live progress log, then download the finished ZIP.
3. Deploy with the built-in GitHub and Cloudflare Pages steps, including the generated _redirects and _headers notes.

== Changelog ==

= 2.2.0 =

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
* Fix: the Deploy tab shows the last deployment result per target, with the commit link and time. A timed-out deployment releases its lock and retries when the branch moved under it.
* Fix: the Comments embed settings render once, with only the fields for the selected provider. Generic REST API no longer appears twice on the Deploy tab.
* New: staging and production environments. The public URL, crawl origin, network, auth and Static mode are stored per environment, deployment credentials use a separate option, a header switch changes the active environment, builds record it in history and compare, staging pages carry noindex, and Promote to production copies a finished build without crawling, rewrites the public URL, removes the noindex tag and can deploy it.

= 2.1.1 =

* Fix: the Redirection import writes only plain URL redirects. Rules with the pass, error, random or nothing action type are skipped instead of being turned into 301s, and the Settings row shows how many enabled rules are ready and how many will be skipped.
* Fix: Static mode strips the WordPress home path only on a path boundary. A request to /wp2/ is no longer treated as /wp, and /wp-admin/ no longer becomes p-admin/.
* Fix: a first deployment no longer creates an orphan branch when the repository default branch cannot be read. A missing default branch is treated as an empty repository, while permission, rate-limit and network errors stop the deployment with the original error.
* Fix: a GitHub rate-limited 403 is reported as a rate limit with the reset time, not as a missing permission. A short secondary limit is retried inside the request; a reset further out stops the request without replacing the saved connection check.

= 2.1.0 =

* New: the Deploy screen lists Amazon S3, Amazon CloudFront, Cloudflare R2, Bunny Storage, Vercel, SFTP and a generic REST API as Coming soon, disabled until each is implemented.
* New: compatible with the Redirection plugin. An optional import writes its enabled rules into `_redirects`, `.htaccess` and the nginx rules. The plugin's data is read-only; regex and wildcard rules are skipped.
* New: Diagnostics runs read-only pre-flight checks before an export: loopback request with timing, permalink structure, uploads folder and export folder protection, PHP zip, DOM and mbstring extensions, memory and execution limits, a batch size suggestion, and plugin categories. Each failed check carries a fix hint, and Site Health shows the same result.
* New: "Test saved settings" on a verified host checks the stored configuration, not values typed into the form but not saved.

* Fix: GitHub pruning is limited to a repository folder. Saving with removal on and no folder set turns removal off with a notice, the deployment repeats the check for older settings and WP-CLI, and the repository root is never pruned.
* Fix: rolling a GitHub target back with a repository folder set restores that folder only, and the folder is stored on the publication so changing the setting later cannot move the rollback.
* Fix: the GitHub connection check proves write access with a single throwaway blob, so a read-only token is reported as a configuration error that names the missing permission.
* Fix: a very large repository keeps change detection. When GitHub truncates the file listing, the configured folder subtree is compared instead, so changed files upload as usual. At the repository root the full upload still happens, says so, and removes nothing.
* Fix: with "Rewrite uploads path" on, old /wp-content/uploads/ URLs redirect to the new folder in _redirects, .htaccess and the nginx rules, including subdirectory installs. The nginx snippet points its 404 page and internal location at the configured base path.
* Fix: WordPress speculation-rules script tags are removed from exported pages, because they prerender dynamic paths that do not exist on a static host.
* Fix: deployment requests retry transient failures. Network errors, 408, 425, 429 and 5xx responses are retried twice with a short backoff that honours Retry-After, for GitHub, Cloudflare Pages and Netlify. Other 4xx responses stay final. The deployment lock is refreshed while a deployment runs.
* Fix: a URL refused by the safety checks is not retried when the admin language is not English.
* Fix: the GitHub "Delete repository files that are no longer in the export" checkbox is disabled until a repository folder is set.
* Fix: the Export screen no longer reports a long packaging or deployment step as interrupted. Netlify connection results appear in the Netlify card, and a Netlify deployment is recorded as live only when Netlify reports it ready.
* Fix: publication history shows the repository folder a GitHub deployment used. Publications created before 2.0.1 show "Folder not recorded", and the deploy card shows how long ago the connection was verified.
* Fix: Overview shows publish mode as "On publish" instead of "Not scheduled" and no longer warns about a missing WP-Cron run in that mode. Uninstalling the plugin deletes the export lock option.

* Older releases: see the full changelog at https://github.com/aouwalitshikkha/site-to-static/blob/main/changelog.md

== Upgrade Notice ==

= 2.2.0 =

Adds static search, staging and production environments, comments embeds, image optimization, external assets, URL rules, Generic REST, webhooks and a REST API. Large exports are memory-safe and Deploy shows the last run. Existing settings carry over.

= 2.1.1 =

Fixes the Redirection import to write only plain URL redirects, Static mode paths such as /wp2/, an orphan branch on a failed GitHub default-branch lookup, and GitHub rate-limit errors. Recommended for Redirection, Static mode and GitHub deployment users.

= 2.1.0 =

Adds a Diagnostics tab with pre-flight checks and a Site Health test, optional import of Redirection plugin rules into _redirects and server rules, and the GitHub deployment safety fixes. No action needed.

= 2.0.0 =

The admin is rebuilt around Overview, Export, History, Settings and Deploy. No action needed: settings, jobs and deployments carry over, there is no database change, and the new options default to the current behaviour.
= 1.17.0 =
Adds custom `_headers` rules, a custom 1-168 hour export interval, and Apache `.htaccess` / copyable nginx rules for static hosting. All new settings are opt-in; existing exports are unchanged.

= 1.16.0 =
Makes large exports reliable: discovery, crawl and ZIP packaging now run in resumable chunks. No action needed; existing jobs in progress continue, and no settings change.

= 1.15.0 =
Adds an optional llms.txt index for AI crawlers and a cleanup option that removes WordPress API and discovery links from exports and from Static mode response headers. Both are on by default; no action needed.

= 1.14.0 =
Adds an optional Static mode that serves the last export from WordPress itself, with a maximum age, purge and automatic background rebuild. Adds automatic exports after a publish, update or delete, or hourly, twice daily or daily. Both are off by default, so nothing changes until you enable them.

= 1.13.0 =
Adds optional HTML minification and pre-compressed .gz sidecars for nginx gzip_static. Both are off by default, so nothing changes until you enable them.

= 1.12.0 =
Adds machine-readable WP-CLI output, --output-dir/--zip overrides for cron and CI, documented exit codes and an export lock that prevents overlapping runs. Default output is unchanged.

= 1.11.0 =
Adds optional direct deployment to Cloudflare Pages and Netlify, with hash-based upload of changed files and per-target automatic deploy. Off by default, so nothing changes until you enable it.

= 1.10.0 =
Adds optional direct deployment to GitHub from the Deploy tab, with token-only setup, changed-file upload and automatic deploy after each export. Off by default, so nothing changes until you enable it.

= 1.9.0 =
Adds a changed-only export mode that reuses the previous export and re-exports only changed pages and assets, plus WP-CLI --changed-only and --full flags. Full export stays the default, so nothing changes until you switch modes. The database upgrade runs automatically.

= 1.8.0 =
Adds automatic retries for transient crawl failures, a crawl health report naming every failed URL and its reason, and a "Retry failed" action plus a WP-CLI retry command. No action needed.

= 1.7.0 =
Adds an optional path rewrite that moves /wp-content/uploads/ to a shorter folder such as /uploads/ or /media/ in the export. Off by default; existing exports are unchanged. No action needed.

= 1.6.0 =
Adds Pause, Resume and Cancel to the Export screen, so a long crawl can be stopped and continued without losing progress and a wrong export can be cleaned up. New WP-CLI status, cancel and resume commands. No action needed.

= 1.5.0 =
Adds a Network settings section: request timeout, delay, concurrency, custom crawl origin, TLS verification and HTTP Basic Auth for staging sites. Defaults keep the previous crawl behavior, so nothing changes until you edit the settings.

= 1.4.1 =
Documentation only: real batch size limits, a WP-CLI, cron and Git deployment recipe, and an answer on scheduling and automatic publishing. No action needed.

= 1.4.0 =
New name: Aouwal Static Site Export – Static Site Generator. Archives now export their pagination (page 2 and later), HTML5 markup such as picture, source, track and template survives, and SVG sprite fragments are kept. Adds automated checks and a translation template. No action needed.

= 1.3.0 =
Adds a Maximum asset size setting (25 MB default), reports failed file writes instead of marking them done, validates every redirect against the SSRF guard, resolves IPv6, and only uses your theme 404 template for real 404s. No action needed.

= 1.2.0 =
Several settings now work as described: comment removal, the _redirects file and the RSS feed rules are honoured, and a new setting controls the _headers file. Dotted slugs, .php URLs and subdirectory installs now export to the correct paths. Check the Generated files settings after updating.

= 1.1.2 =
Fixes a late failure on hosts without the PHP zip extension. The export is now refused up front with a clear message instead of after a full crawl. Update recommended.

= 1.1.1 =
Housekeeping release: removes unused localized admin data and corrects the README project structure. No behaviour change; update at your convenience.

= 1.1.0 =
Security release. Export ZIPs now download through signed, expiring links instead of a permanent public URL, and the export folder is protected from direct access. Recommended for every site.

= 1.0.3 =
Fixes link hint handling and localizes web app manifest icons in exports. Update recommended.

= 1.0.2 =
All remote requests now use the WordPress HTTP API. Update to stay secure and compliant with the WordPress.org plugin guidelines.
