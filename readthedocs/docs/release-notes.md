# Release notes

What changed in each plugin release. The full history is in `changelog.md` in the plugin repository; `readme.txt` keeps the current and previous release.

## 2.5.0

### SEO plugin tags are preserved exactly

Head tags written by SEO plugins (Yoast SEO, Rank Math and others) are now copied exactly as the plugin emitted them:

- `<meta name="robots">` is kept, including `noindex`;
- canonical, prev/next, author and hreflang alternate `<link>` tags keep their exact `href` (no longer rewritten to relative paths);
- Open Graph (`og:*`), Twitter and JSON-LD blocks are untouched;
- body links are still rewritten for a portable static site.

See [Content processing → SEO plugin tags](guides/content-processing.md#seo-plugin-tags).

### Deployment progress and clear result messages

The Deploy screen (main Deploy tab, target screen and the Overview deploy panel) now shows a progress bar and live status while a deployment runs, then a clear result:

- stages for GitHub, Cloudflare Pages and Netlify (scanning, comparing, uploading *N of M*, creating the commit, waiting for the provider);
- a green **Deployment complete** state with a ✓ row per target, the provider message and a **View commit** link;
- a red **Deployment failed** state with a ✗ row and the provider's error text.

See [Deploy screen → Deployment progress and result](screens/deploy.md#deployment-progress-and-result).

### Compatibility report in Audit

Audit now includes a **Compatibility** table that flags dynamic features before publishing — forms posting to WordPress, search forms without an index, WooCommerce and login links, AJAX/REST references, third-party embeds and external scripts/styles — each marked **Confirmed** or **Possible**, with a one-line suggestion. The report is also in CLI `audit --format=json|csv`, `status --format=json|csv`, the JSON/CSV downloads and REST `/verify/{id}`.

See [Compatibility report](guides/compatibility-report.md).

### Performance and database efficiency

- URL discovery primes the post cache in one query instead of one `SELECT` per post.
- Cross-request cache invalidation clears only the plugin option being changed instead of reloading every autoloaded option on the site.
- `aouwal_jobs` and the other large plugin options are stored with autoload off (database version 4 upgrade step).
- A crawl batch writes the job row once (stats merged with the heartbeat) and the lock is refreshed once per batch instead of twice.
- Progress writes during deployment are throttled.
- Item status updates and changed-only state writes use direct prepared statements and avoid `wpdb`'s per-table column lookup on every batch.

### Upgrade notes

- Database version changes from 3 to 4. The `plugins_loaded` upgrade routine only updates the schema version and turns autoload off for the large plugin options; no table is dropped and no export, setting or history row is removed.
- No settings change and no manual action is needed.

## 2.4.0

- Read the Docs documentation site at <https://aouwal-static-site-export.readthedocs.io/>.
- Earlier 2.x releases added Pagefind search, sitemap splitting, ETags in Static mode, the generic REST deployment target, SSRF/IP pinning rules, concurrency fixes and the compatibility report groundwork.
