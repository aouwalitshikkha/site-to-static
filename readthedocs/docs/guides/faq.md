# FAQ

## Getting started

**What does the plugin actually do?**
It crawls your WordPress site over HTTP, localizes assets, rewrites links and packages a ZIP you can host anywhere. It also writes `sitemap.xml`, `robots.txt`, `llms.txt`, a static 404, `_headers` and optional `.htaccess`.

**What are the requirements?**
WordPress 6.0+, PHP 7.4+ (tested to 8.6), and the `zip`, `dom` and (recommended) `mbstring` PHP extensions. No Composer or build step.

**Does it export custom post types, Elementor and WooCommerce?**
Yes. Public custom post types appear as checkboxes. Elementor pages keep their generated CSS and layout. WooCommerce is detected and a preset excludes cart, checkout, account, order confirmation and product search, keeping them dynamic on WordPress.

**Where do exports live?**
Under `wp-content/uploads/aouwal-static-site-export/<job-id>/` with `site/` (the static site) and the ZIP next to it, protected by `index.php` and an `.htaccess` deny rule.

## Exporting

**Does it work on large sites?**
Yes. Discovery, crawl and ZIP packaging are chunked: each request handles one bounded batch. Use a batch size of 5–20, 256–512 MB of memory and WP-CLI or cron for unattended builds. Database work is kept flat: discovery primes the post cache in one query, a crawl batch writes the job row once, the lock is refreshed once per batch, and the large job history option is stored with autoload off so it is not loaded on every front-end request.

**How long does an export take?**
Depends on page count, theme weight and host. A 200-page site with a typical theme takes a few minutes at batch size 5. Lower the batch size or add a request delay on slow shared hosting.

**What happens if a request fails?**
Transient failures (timeouts, 408/425/429/5xx) are retried up to **Retries** (default 2) with short backoff and `Retry-After`. Permanent errors (404, 401, blocked URLs) are recorded once. Failed rows show in Crawl health; **Retry failed (N)** re-queues only those rows.

**Can I pause or cancel an export?**
Yes. Pause stops at the next batch boundary and keeps the files written so far; Resume continues. Cancel stops, deletes the partial output and ZIP, and records the last processed URL in a notice. Both act at batch boundaries because one batch is one request.

**Can I run an export from a terminal or CI?**
Yes, with WP-CLI (`wp aouwal-static-export run --format=json --output-dir=… --zip=…`) or the REST API (`POST /export`, repeat `POST /export/{id}/batch`). Exit codes: 0 clean, 1 with failures, 2 could not start.

**Can I export only changed pages?**
Yes. **Settings → Export mode → Changed-only** starts from the last export and re-exports edited posts, affected archives, the home page and changed assets. It falls back to a full export after updates, theme/permalink changes or output-affecting setting changes.

**Can I keep some URLs out or add extra ones?**
Yes. **URL rules** are ordered include/exclude rules (`exact`, `prefix`, `glob`, `regex`, `query`, `ext`, `host`, `contains`), first match wins. **Additional URLs** and **Exclude URLs** are still available and are converted into rules. Use **Test rules** to check a URL before saving.

**Can I shorten the uploads path?**
Yes. **Settings → Paths → Rewrite uploads path** moves `/wp-content/uploads/` files and references to a short folder (default `uploads`). Old links redirect when `_redirects`/`.htaccess`/nginx rules are enabled. It changes URLs only.

**Is there a credit?**
It is off by default (`show_credit`) and only adds an invisible HTML comment when enabled. There is no forced or hidden credit.

## Features that stop working on a static host

**Do comments and search work?**
Server-side comments and search do not work on a static host, so the plugin removes their forms. You can enable the **built-in JSON search index**, **Pagefind**, or a hosted **comments embed** (Disqus, Giscus, utterances, Isso, custom). WooCommerce cart/checkout/account stay on WordPress and are linked from the static site.

**Why do forms stop working?**
A form posting to WordPress (Contact Form 7, WPForms, a theme form) needs PHP. Use a static form service or a hosted endpoint; forms posting directly to an external service still work.

**How do I find features that will break before publishing?**
Run **Diagnostics** before the export and **Audit** after it. Audit reports broken links, canonical hosts, sitemap/generated file problems and a **Compatibility** table listing dynamic features page by page: forms posting to WordPress or the site, search forms without an index, WooCommerce and login links, AJAX/REST references, third-party embeds and external scripts/styles. Each row is marked **Confirmed** (only WordPress can answer it) or **Possible** (a reference that may be harmless) with a one-line suggestion. The same findings are in `wp aouwal-static-export audit --format=json|csv`, `status --format=json|csv`, the JSON/CSV downloads and REST `/verify/{id}`. Crawl health lists every URL and asset that failed. See [Compatibility report](compatibility-report.md).

**Does the export keep my SEO plugin tags (Yoast SEO, Rank Math)?**
Yes — exactly as the plugin wrote them. `<meta name="robots">` is kept including `noindex`; canonical, prev/next, author and hreflang alternate `<link>` tags keep their exact absolute URLs; Open Graph, Twitter and JSON-LD blocks are not rewritten. Body links are still made relative. Because the URL host comes from the SEO plugin (built from the WordPress Site Address), set the Site Address to the production URL, or export from the production site; Audit warns if a canonical still points at `localhost` or another host. See [Content processing → SEO plugin tags](content-processing.md#seo-plugin-tags).

## Static mode

**What is Static mode?**
An opt-in setting that lets WordPress serve the last finished export to anonymous visitors while keeping admin, forms and WooCommerce on WordPress. Only `GET`/`HEAD` with no query string are served; everything else falls through.

**What is the difference between Static mode and deploying?**
Static mode serves the build from the same WordPress install. Deploying pushes it to a static host. They can be used together.

**How does freshness work?**
`serve_static_ttl` (hours, default 24): older files are not served, WordPress renders the page and a WP-Cron rebuild is scheduled. **Purge static cache** removes the served copy and keeps the ZIP.

## Deploying

**Which hosts can I deploy to?**
GitHub, Cloudflare Pages, Netlify, a Generic REST endpoint, and event webhooks. S3, CloudFront, R2, Bunny, Vercel and SFTP are listed as coming soon. Every target is off by default.

**Where do tokens come from and what permissions do they need?**
See the [Deployment APIs and credentials](deployment-api.md) guide: GitHub fine-grained token with Contents read/write; Cloudflare API token with Account → Cloudflare Pages → Edit (plus Cache Purge for purge); Netlify personal access token and Site ID.

**Are credentials safe?**
They are stored encrypted in a separate option (`aouwal_deploy`), never rendered back, never logged and never written into a job or the export. Leave a token field blank to keep the stored value, or tick Clear to remove it.

**Can I deploy automatically after an export?**
Yes — per-target **Deploy after export**. Manual deploys and rollbacks stay available.

**Can I see whether a deployment is running or finished?**
Yes. When you deploy from the Deploy tab, a target screen or the Overview deploy panel, a progress bar and live status line show the current stage (scanning, comparing, uploading *N of M* files, creating the commit). When it ends, the bar turns green with **Deployment complete** and a ✓ row per target with the provider message and a **View commit** link, or red with **Deployment failed** and the provider's error text. Reloading the page shows the same result in the target's **Last deploy** line.

**Can I roll back?**
Yes. Every successful deployment is a publication with a **Rollback** action in **History → All publications**. GitHub creates a forward commit whose tree is the old export (or re-pushes the files when no tree was stored), Cloudflare Pages uses its deployment rollback or re-uploads, Netlify restores the previous deploy.

**Can I trigger deployments from CI?**
Yes: `POST /wp-json/aouwal-static-export/v1/exports/{id}/deploy` with `{"target":"github"}` (or omit `target` for all enabled targets), authenticated with an Application Password. WP-CLI: `wp aouwal-static-export deploy --target=github`.

## Scheduling and automation

**Can I schedule exports?**
Yes: on publish/update/delete (debounced 120 s), hourly, twice daily, daily, or a custom interval of 1–168 hours. WP-Cron must be able to run; on production use a real cron or WP-CLI from system cron.

**Does it work with a reverse proxy or Docker?**
Set **Custom crawl origin** to the internal address and keep the public URL as the real domain. Choose **TLS verification** strict, auto or a custom CA bundle.

**Is there an API?**
Yes: a REST namespace requiring `manage_options`, and WP-CLI. See [REST API](rest-api.md) and [WP-CLI](cli.md).

**Can I hook into it?**
Yes. Actions and filters cover exports, deployments, webhooks, discovery chunks, finalize budgets, ZIP chunks, sitemap limits and Static mode. See [Hooks and filters](hooks-filters.md).

## Data and maintenance

**Where are settings stored?**
In options (`aouwal_settings`, `aouwal_deploy`, `aouwal_environments`, `aouwal_publications`, `aouwal_jobs`, …) and two tables (`{prefix}aouwal_job_items`, `{prefix}aouwal_export_state`).

**What happens when I uninstall?**
Deleting the plugin leaves exports on disk. `uninstall.php` removes the options and the two tables; delete the uploads folder manually if no longer needed.

**Does it work on multisite?**
Yes, per site: each site has its own settings and exports.
