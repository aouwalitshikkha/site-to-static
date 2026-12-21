# Export lifecycle

Every export is a job that moves through phases. Each admin request, CLI batch or REST call does a bounded amount of work and returns, so large sites never depend on one long request.

## Phases

| Phase | What happens |
|---|---|
| **Discover** | WordPress lists posts, pages, custom post types, taxonomy and author archives, optional date archives and feeds, and the URLs from URL rules. Large sets are paged, so the URL list is built in chunks. |
| **Crawl** | Each URL is fetched over HTTP, HTML is rewritten (links, assets, srcset, canonical, meta), and assets are downloaded and localized, including `url()` and `@import` inside CSS. |
| **Finalize** | Generated files are written in stages: `404.html` → sitemap → robots → `llms.txt` → search index → Pagefind (optional) → redirects → headers → ZIP chunks. |
| **Post** | Notices, crawl health, changed-only cleanup, baseline update, optional deployment, then the job is marked **done**. |

## Batching and concurrency

- **Settings → Network → Batch size** sets how many items one request processes (1–50, default 5). WP-CLI defaults to 10.
- Discovery and ZIP packaging are chunked automatically and do not use the batch size.
- Higher values finish faster but use more memory per request; lower them on tight PHP limits or rate-limiting origins.

## Pause, resume and cancel

All three act at a batch boundary, because one batch is one request.

- **Pause** keeps the queue and the files written so far. The job shows **paused**; **Resume** continues from the next pending row.
- **Cancel** deletes the partial export and its ZIP, releases the lock, and keeps a history row with a notice naming the last processed URL. A paused or cancelled job never packages itself.
- A reload while paused restores the paused state; the UI never auto-resumes a job.

## Retry failed

When a finished export has failed items, **Retry failed (N)** (Export screen, CLI `retry`) re-queues only the error rows, resets their attempts, reuses the output folder and rebuilds the ZIP. Items that failed with a permanent reason (for example 404) keep failing unless the cause is fixed; blocked refusals are never retried automatically.

## Verify and audit

- **Verify** compares the ZIP entries against the files on disk and reports missing or extra entries.
- **Audit** walks every exported HTML page and reports broken internal links, canonical pointing at another host, invalid JSON-LD, duplicate or missing sitemap entries, redirect/headers targets that do not exist, missing generated files, and a **Compatibility** table of dynamic features (see [Compatibility report](compatibility-report.md)).
- **Crawl health** groups failed URLs by reason with the referencing page and attempt count.

## History and restore

Finished exports are listed in **History** and on the Export tab.

- **Restore** makes an older finished build the active snapshot (served by Static mode and used by Deploy) without crawling again; **Use newest export** undoes it.
- **Delete** removes one export and its files; **Delete old exports** keeps only the active snapshot and the changed-only baseline.
- Retention is controlled by **Keep last exports** (default 5).

## Locking

Only one export runs at a time.

- A second process gets a clear "another export is already running" message; WP-CLI exits 2.
- A lock older than 20 minutes without a heartbeat is taken over safely.
- Batch and finalize requests refresh the lock before writing, so a long build does not go stale.
- A cancelled job is never overwritten by a late batch.

## Automation entry points

- **Browser**: Export tab; keep the tab open while it runs.
- **WP-CLI**: `wp aouwal-static-export run` (see [WP-CLI](cli.md)).
- **REST API**: `POST /export` then `POST /export/{id}/batch` (see [REST API](rest-api.md)).
- **Scheduler**: publish, hourly, twice daily, daily or custom interval (see [Automatic exports](automatic-exports.md)).
