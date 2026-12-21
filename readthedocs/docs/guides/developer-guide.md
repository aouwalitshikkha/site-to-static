# Developer guide

Architecture, code layout, data model, tests and release process for contributors.

## Repository layout

```text
aouwal-static-site-export.php   bootstrap, constants, activation/deactivation, schema
includes/                       30 classes — the engine
admin/                          screens, AJAX handlers, assets, views
cli/class-cli.php               WP-CLI commands
assets/search.js                public search runtime injected into exports
languages/*.pot                 translation template
readme.txt / README.md          plugin directory readme
docs/                           developer docs (export-ignored)
readthedocs/                    Read the Docs site sources
tests/                          PHPUnit unit + integration, Jest tests, QA generator
bin/install-wp-tests.sh         CI WordPress test library installer
```

## Main classes

| Class | File | Responsibility |
|---|---|---|
| `AOUWAL_Exporter` | `includes/class-exporter.php` | Job state machine: `start()`, `process_batch()`, `finalize()`, run controls, retry, restore, promote, verify, audit, records, health, status, lock. |
| `AOUWAL_Settings` | `includes/class-settings.php` | Defaults, sanitize, runtime overrides, search engine accessor. |
| `AOUWAL_Environment` | `includes/class-environment.php` | Two-profile mode (production/staging): option, scoped settings, job environment. |
| `AOUWAL_URL_Discovery` | `includes/class-url-discovery.php` | Discovers posts, archives, feeds, additional URLs; chunked `discovery_tasks()` / `discover_chunk()`; primes post caches once per chunk. |
| `AOUWAL_Crawler` | `includes/class-crawler.php` | Loopback HTTP, manual redirects, SSRF guard (`resolve_host`, `is_public_ip`), retries (`fetch_with_retry`), TLS/auth, `X-Aouwal-Crawl`. |
| `AOUWAL_HTML_Processor` | `includes/class-html-processor.php` | DOM rewrite: body links, assets, srcset, strip comments/search/API links, URL rules. SEO plugin head tags (robots incl. `noindex`, canonical, prev/next/author, hreflang alternates, Open Graph, Twitter, JSON-LD) are left exactly as emitted. |
| `AOUWAL_Asset_Processor` | `includes/class-asset-processor.php` | Downloads assets, CSS `url()`/`@import` recursion, conditional GET, size cap, status >= 400 failure. |
| `AOUWAL_External_Assets` | `includes/class-external-assets.php` | Allowlisted external host mirroring. |
| `AOUWAL_Writer` | `includes/class-writer.php` | WP_Filesystem writes, path mapping, minify/gzip sidecars, copy_dir, delete_local, stats. |
| `AOUWAL_Zip` | `includes/class-zip.php` | Manifest and chunked ZIP creation, verification, symlink skipping. |
| `AOUWAL_Export_State` | `includes/class-export-state.php` | Changed-only state table, fingerprints, signature, adopt/baseline, orphans. |
| `AOUWAL_Export_Inspector` | `includes/class-export-inspector.php` | `health()` audit including `compat_findings()` compatibility rows (`compat`, `compat_by_type`), `integrity()` verify, compare, scan, preview, job reports. |
| `AOUWAL_Static_Server` | `includes/class-static-server.php` | Static mode serving, ETag/304/gzip, TTL, purge, API header filtering. |
| `AOUWAL_Scheduler` | `includes/class-scheduler.php` | Automatic exports (publish debounce, recurring, custom), `run_export()`. |
| `AOUWAL_Deploy` | `includes/class-deploy.php` | Targets registry, GitHub/Cloudflare/Netlify/REST deploy, publications, rollback, credentials, live progress (`set_progress()`, `get_progress()`, `clear_progress()` + AJAX `aouwal_deploy_progress`). |
| `AOUWAL_Rest_Target` | `includes/class-rest-target.php` | Generic REST deployment payload/signing. |
| `AOUWAL_Webhooks` | `includes/class-webhooks.php` | Signed event delivery, endpoints, retries. |
| `AOUWAL_Network` | `includes/class-network.php` | Timeout, delay, origin, TLS, credentials, encryption. |
| `AOUWAL_Rest_Api` | `includes/class-rest-api.php` | The `/aouwal-static-export/v1` REST routes. |
| `AOUWAL_Redirects` | `includes/class-redirects.php` | Redirect normalization, Redirection import, target formats. |
| `AOUWAL_Url_Rules` | `includes/class-url-rules.php` | Ordered include/exclude rule engine and summaries. |
| `AOUWAL_Server_Rules` | `includes/class-server-rules.php` | `.htaccess` and nginx rule generation. |
| `AOUWAL_Pagefind` | `includes/class-pagefind.php` | Runs the Pagefind binary, temporary rebuilds. |
| `AOUWAL_Image_Optimizer` | `includes/class-image-optimizer.php` | Compress / WebP conversion with budgets. |
| `AOUWAL_Minifier` | `includes/class-minifier.php` | Conservative HTML minifier. |
| `AOUWAL_Comments` | `includes/class-comments.php` | Hosted comment providers (Disqus, Giscus, utterances, Isso, custom). |
| `AOUWAL_Diagnostics` | `includes/class-diagnostics.php` | Compatibility check. |
| `AOUWAL_WooCommerce` | `includes/class-woocommerce.php` | Detection and recommended preset. |
| `AOUWAL_Brand` | `includes/class-brand.php` | Optional credit (`should_include()`). |
| `AOUWAL_CLI` | `cli/class-cli.php` | WP-CLI commands. |

## Data model

- Options: `aouwal_settings`, `aouwal_deploy`, `aouwal_environments`, `aouwal_publications`, `aouwal_jobs`, `aouwal_active_job`, `aouwal_export_lock`, `aouwal_export_baseline`, `aouwal_db_version`.
- Large options that are only needed on plugin screens, WP-CLI and export requests (`aouwal_jobs`, `aouwal_publications`, `aouwal_deploy_checks`, `aouwal_export_baseline`) are stored with **autoload off** by `aouwal_disable_option_autoload()` on activation and upgrade. New installs pass `false` to `update_option()` for `aouwal_jobs`.
- Tables: `{prefix}aouwal_job_items` (queue) and `{prefix}aouwal_export_state` (changed-only fingerprints).
- Schema changes go through `aouwal_maybe_upgrade()` on `plugins_loaded`, keyed on `aouwal_db_version` (current 4; activation hooks do not fire on update).
- Transients: `aouwal_deploy_progress_<job>` for live deployment progress (15-minute TTL), plus the existing deployment lock and check keys.

See [Data and uninstall](../guides/data-uninstall.md) for the full list.

## Key invariants

- **HTTP API only** for remote requests (`wp_remote_get` / `wp_remote_request`); no direct sockets.
- **Manual redirects** in the crawler (`redirection => 0`), every hop re-validated by the SSRF guard; credential headers rebuilt per hop.
- **All writes and deletes** through `WP_Filesystem` (`AOUWAL_Writer`); the only documented exception is `ZipArchive` for packaging.
- **Nonces and `manage_options` inline** in every AJAX method and REST route.
- **One export at a time** via `aouwal_export_lock` (compare-and-swap refresh/release, 20-minute stale takeover).
- **Job phase** is the only run-control signal (`PHASE_DISCOVER`, `PHASE_CRAWL`, `PHASE_FINALIZE`, `PHASE_PAUSED`, `PHASE_DONE`, `PHASE_CANCELLED`).
- **Changed-only** state lives only in the state table; every output-affecting setting must be in `signature()`.
- **Secrets** encrypted at rest, never rendered, logged or stored in a job.
- **SEO plugin head tags** are never rewritten or stripped: robots meta (including `noindex`), canonical, prev/next, author, hreflang alternates, Open Graph, Twitter and JSON-LD stay byte-for-byte as emitted; only body links are rewritten.
- **Deployment progress** is throttled (at most one transient write per 0.4 s) and the final state always comes from the deploy response, never from a stale progress record.
- **Performance boundaries:** a crawl batch writes the job option once (stats + heartbeat merged), `ensure_lock()` runs at entry and at most every 5 items/60 s, `forget_option_cache()` clears only the plugin option being changed (and clears `alloptions` only if that option is actually autoloaded), item status updates and state writes use direct prepared SQL to avoid `wpdb`'s per-table `SHOW FULL COLUMNS` metadata query, and `discover_chunk()` primes post caches with `_prime_post_caches()` instead of one `SELECT` per permalink.

## Performance profile (2.5.0)

Measured on the local test environment (WordPress 7.2, PHP 8.0.30, MySQL 10.4.32, XAMPP loopback, 150 synthetic posts → 184 URLs, 189 output files, batch size 5, full export):

| Area | Before | After |
|---|---|---|
| Total queries | 1,681 | **1,040 (−38%)** |
| Discovery queries | 192 | **27 (−86%)** |
| Crawl queries | 1,323 | **922 (−30%)** |
| Finalize queries / time | 151 / 1,409 ms | **76 / 1,039 ms** |
| Peak memory | 60 MB | 60 MB |

Counts, files and errors were identical (184 done, 189 files, 0 errors) and `aouwal_jobs` moved from autoload `auto` to `off`. Wall-clock time is dominated by loopback HTTP requests to the theme and varied between runs (176 s vs 207 s), so it is not used as a regression signal. The harness records `$wpdb->num_queries`, `memory_get_peak_usage(true)`, `memory_get_usage(true)` and per-call timings for every `start()`, `process_batch()` and `finalize()` call.

## Testing

The QA gate runs on every pull request and pull request preview.

| Suite | Tool | Notes |
|---|---|---|
| Unit | PHPUnit (`tests/unit`) | Pure helpers, no WordPress bootstrap needed for many tests. |
| Integration | PHPUnit (`tests/integration`) | Real WordPress test library (`WP_TESTS_DIR`), custom tables, mocked HTTP. |
| JavaScript | Jest + jsdom (`tests/js`) | Admin scripts and `assets/search.js`; Istanbul coverage. |
| Lint / standards | `php -l` (7.4/8.2/8.4/8.6), PHPCS (WordPress + WordPress-Extra), Plugin Check, ESLint, `npm audit`. | 0 errors / 0 warnings. |
| QA docs | `tests/qa/generate-inventory.php` + `tests/qa/js-inventory.js` | Function inventory and coverage-reference validation; the committed inventory must match. |

Local commands:

```bash
# PHP unit
vendor/bin/phpunit -c phpunit.xml.dist

# Integration (needs the WordPress test library)
WP_TESTS_DIR=/path/to/wordpress-tests-lib vendor/bin/phpunit -c phpunit-integration.xml.dist

# JavaScript
npm install
npx eslint admin/assets assets tests/js --max-warnings=0
npx jest

# Standards (CI installs these via Composer)
phpcs --standard=phpcs.xml.dist .
```

### QA inventory

`tests/qa/coverage.json` maps every function/method to a specific test (or manual procedure). The generator verifies that every referenced test exists and asserts something, rejects duplicate or stale keys, and validates that named JavaScript functions and handlers execute in the Istanbul coverage run. CI fails when `docs/qa/function-inventory.md` or `tests/qa/js-inventory.json` are out of date.

## Continuous integration

`.github/workflows/qa.yml` is the single required check **QA gate**. It runs:

- PHP lint (7.4, 8.2, 8.4, 8.6), PHPCS, Plugin Check;
- PHPUnit unit and integration (WordPress 6.0 and latest; PHP 7.4/8.0/8.2/8.4, excluding WP 6.0 with PHP 8.2/8.4);
- JavaScript ESLint and Jest;
- QA docs job (inventory rebuild, Jest coverage, validation, diff check).

A separate `stress-tests.yml` runs large-site stress on a schedule.

## Building the documentation

The docs live in `readthedocs/` and are published from the dedicated repository `aouwalitshikkha/aouwal-static-site-export-docs`:

```bash
pip install -r readthedocs/requirements.txt
mkdocs serve -f readthedocs/mkdocs.yml
```

Pages are Markdown under `readthedocs/docs/`, images under `readthedocs/docs/images/` referenced as `../images/name.png` from `docs/screens/` pages. Add new pages to `nav` in `mkdocs.yml`.

## Release process

1. Work on a `fix/*` or `feature/*` branch; keep the plugin tree an exact mirror of the SVN trunk (plugin files only).
2. Bump `AOUWAL_VERSION`, the plugin header `Version:`, `readme.txt` `Stable tag`, the changelog and the upgrade notice; update `.pot`.
   Update the user documentation in `aouwalitshikkha/aouwal-static-site-export-docs` (and mirror it in `readthedocs/`) for every user-visible change, and add a `docs/release-notes.md` entry.
3. Verify: PHP lint, PHPCS, Plugin Check (static), unit/integration, `npm audit`/ESLint/Jest, export smoke test on a real WordPress site.
4. Merge to `main` through a pull request with a green QA gate.
5. Stage the `main` tree into the SVN working copy `trunk/`, hash-compare with `git archive main`, run Plugin Check and an export smoke test on that exact tree.
6. `svn commit trunk`, then `svn copy trunk tags/<version>`.
7. Sync the `wpdirectory` mirror branch and close fixed issues with the commit hash and release.

## Coding standards

- PHP 7.4 compatible only (no PHP 8-only syntax).
- WordPress Coding Standards (PHPCS config in `phpcs.xml.dist`), tabs, Yoda conditions, escaped output (`esc_html`, `esc_attr`, `esc_url`), text domain `aouwal-static-site-export`.
- Naming: `AOUWAL_*` classes/constants, lowercase `aouwal_*` functions/options/hooks, `aouwal-*` CSS/DOM ids, JS global `AOUWAL`.
- WordPress.org compliance: no `file_get_contents()` for remote URLs, no raw `unlink()`/`rmdir()`, no `load_plugin_textdomain()`, credit strictly opt-in.
