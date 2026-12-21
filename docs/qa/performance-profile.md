# Export performance profile (2.5.0)

Issue #153: profile and reduce PHP memory consumption and database overhead across the
export lifecycle without changing output, resumability or safety.

## Methodology

- **Environment:** WordPress 7.2, PHP 8.0.30 (XAMPP), MySQL 10.4.32, `memory_limit` 512 MB,
  Windows host, loopback HTTP through Apache.
- **Workload:** 150 synthetic posts (8 paragraphs each, internal previous/next links) added to
  the existing test site; `post_types = ['post']`, taxonomies/authors/dates/feeds/attachments off,
  `minify_html = 1`, `generate_sitemap/robots/llms = 1`, `generate_headers/htaccess = 0`,
  `export_mode = full`, `show_credit = 0`, `retry_count = 0`, `public_url = https://example.test`.
  Result: 184 URLs (posts, home pagination, generated pages), 189 output files, 0 errors.
- **Run loop:** `start()` then `process_batch( $job_id, 5 )` until done, then `finalize()` until
  done, matching the WP-CLI batch loop. Each call records duration, `$wpdb->num_queries` delta,
  `memory_get_usage(true)` start/end and `memory_get_peak_usage(true)`.
- **Fixture infrastructure:** the repository's stress test (`tests/stress/LargeSiteTest.php`,
  issue #108) is the synthetic large-site benchmark. The local harness mirrored its workload
  (post count, disabled archives/feeds, minify on) against the real local HTTP/MySQL stack so
  before/after could be measured on the same site without redeploying the test library.
- **Repeatability:** the same fixture, settings and batch size were used before and after; no
  production data or credentials were involved. The temporary harness scripts were removed after
  measuring.

## Before / after

| Area | Before | After | Change |
|---|---|---|---|
| Total queries | 1,681 | 1,040 | −38% |
| Discovery queries (3 calls, 150 posts) | 192 | 27 | −86% |
| Crawl queries (37 batches of 5) | 1,323 | 922 | −30% |
| Queries per crawl batch (5 pages) | 36–39 | 25–26 | — |
| Finalize queries | 151 | 76 | −50% |
| Finalize time | 1,409 ms | 1,039 ms | −26% |
| Peak PHP memory | 62,914,560 B (60 MB) | 62,914,560 B (60 MB) | unchanged |
| Done / error / files | 184 / 0 / 189 | 184 / 0 / 189 | identical |
| `aouwal_jobs` autoload | `auto` | `off` | — |
| `aouwal_jobs` size | 17.5 KB | 25.2 KB (extra history) | — |

Wall-clock time for the crawl is dominated by loopback HTTP requests to the theme (each page
is rendered by WordPress over HTTP) and varied between runs (176 s before, 207 s after on the
same fixture); it is not a reliable signal for the database/cache changes and is not claimed as
an improvement. The query counts, finalize time and discovery query drop are directly attributable
to the changes above.

### Query log highlights (before → after)

Per crawl batch of 5 pages, before:

- 9 × `SELECT option_name, option_value FROM wp_options WHERE autoload IN (...)` (full
  autoloaded-options reload after every `wp_cache_delete('alloptions')`);
- 2 × `UPDATE wp_options ... aouwal_jobs` (writer stats save + heartbeat save);
- 2 × `SHOW FULL COLUMNS` (`$wpdb->update()` / `$wpdb->replace()` table charset lookup);
- 5 × `SELECT ... aouwal_export_lock` (duplicate `ensure_lock()` at entry and item 0);

Per discovery chunk of 150 posts, before: 150 × `SELECT * FROM wp_posts WHERE ID = N` from
`get_permalink()` on unprimed posts returned by `get_posts( fields => 'ids' )`.

## Changes

1. **Discovery cache priming** — `AOUWAL_URL_Discovery::discover_chunk()` calls
   `_prime_post_caches( $ids, false, true )` after reading the ID list, so `get_permalink()`
   uses primed post objects instead of one query per post. Observed discovery 192 → 27 queries.
2. **Targeted option cache invalidation** — `AOUWAL_Exporter::forget_option_cache( $option )`
   deletes the per-option cache entry and `notoptions`, and clears `alloptions` only when that
   option is actually present in the cached alloptions array. Used by `forget_lock_cache()`,
   `forget_jobs_cache()`, `update_lock_if()`, `delete_lock_if()` and the conditional path of
   `save_job()`. Removes all 9 full `alloptions` reloads per batch on sites where the plugin
   options are non-autoloaded.
3. **Autoload off for large options** — `aouwal_disable_option_autoload()` runs in
   `aouwal_install_schema()` (activation and DB version 4 upgrade) for `aouwal_jobs`,
   `aouwal_publications`, `aouwal_deploy_checks` and `aouwal_export_baseline`; activation
   creates `aouwal_jobs` with `autoload = 'no'` and `save_job()` calls
   `update_option( ..., false )`. Front-end requests no longer load the job history (audit
   reports, notices, deploy results) on every page view.
4. **One job write per batch** — `process_batch()` reads the writer and image optimizer stat
   deltas once, fetches the fresh job row (cross-request pause/cancel check), applies
   `apply_writer_stats()` / `apply_image_stats()` and writes with the heartbeat in a single
   conditional `save_job()` (compare-and-swap on the expected serialized value). Finalize merges
   stats once at the end, and `save_job()` caches the value it wrote so the following
   `get_job()` is a cache hit. Paused batches still persist their stats via `save_job_safe()`.
5. **Lock refresh throttling** — the crawl loop no longer calls `ensure_lock()` twice on the
   first item of a batch (entry check is enough; refresh remains every 5 items after the first
   and every 60 s). Finalize verifies the lock on entry and re-checks only when a request has
   been running for 60 s; the finalize budget (default 15 s) keeps a normal request far inside
   the 20-minute stale window. Lock CAS semantics and stale takeover are unchanged.
6. **Direct prepared writes** — `AOUWAL_Exporter::mark()` uses a prepared `UPDATE` on the queue
   table and `AOUWAL_Export_State::save()` uses a prepared `REPLACE INTO` on the state table.
   Both were functionally identical to `$wpdb->update()` / `$wpdb->replace()` but those methods
   ran `SHOW FULL COLUMNS` once per table per request (two extra metadata queries and ~15 ms per
   crawl batch). Values remain prepared; no cache was added because the queue changes every batch.
7. **Deployment progress writes** — `AOUWAL_Deploy::set_progress()` throttles transient writes to
   at most one per 0.4 s per job (stage changes force a write), so a deployment with thousands of
   files does not write an option per file.

## Database schema / index audit

No schema change or new index was required; the measurements show the existing indexes already
serve every hot query:

| Table | Index | Query it serves |
|---|---|---|
| `{prefix}aouwal_job_items` | `PRIMARY (id)` | `mark()` update by id; pending items fetched then updated by id. |
| `{prefix}aouwal_job_items` | `KEY job_status (job_id, status)` | `SELECT ... WHERE job_id = %s AND status = 'pending' ORDER BY ... LIMIT %d`; `counts()` `GROUP BY status`; `delete_queue()` by job_id; `health()` error rows by job_id + status. |
| `{prefix}aouwal_job_items` | `UNIQUE KEY job_url (job_id, url_hash)` | `INSERT IGNORE` deduplication of pages/assets per job. |
| `{prefix}aouwal_export_state` | `UNIQUE KEY url_hash (url_hash)` | `save()` REPLACE keyed by `url_hash`; `get()`/`get_many()` lookups. |
| `{prefix}aouwal_export_state` | `KEY job_type (job_id, item_type)` | `rows_for_job()`, `adopt()` and `cleanup_orphans()` by job_id. |

State rows are keyed by `url_hash` (unique), so the state table stays bounded by the number of
pages and assets rather than by the number of exports. `aouwal_jobs` is pruned to
`keep_exports` (default 5) plus active snapshot, changed-only baseline and rollback candidates
by `prune_old_jobs()` / `save_job()`.

## Retention / memory observations

- Peak memory stayed flat at 60 MB across the whole export and both runs (the test site's theme
  and WordPress bootstrap dominate the baseline); no per-batch growth was observed in
  `memory_get_usage(true)` (stayed at 62,914,560 B after the initial bootstrap).
- ZIP creation is already chunked (`zip_chunk()`/manifest on disk); discovery and the queue use
  per-chunk inserts (100 tuples per `INSERT IGNORE`); the state table is read by chunk.
- No unbounded `get_posts()`/SQL result set was found in the export path; the only large
  all-options read was the autoloaded `aouwal_jobs` row now moved to autoload off.

## Follow-ups / not changed

- Wall-clock crawl time is HTTP-bound on the local loopback; profiling on a production-like
  front end would be needed to judge HTTP-side optimizations.
- `finalize_post()` still stores the complete audit report on the job row (by design, so
  `status` can show it); with autoload off it no longer costs front-end requests.
