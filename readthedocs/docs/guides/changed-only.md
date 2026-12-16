# Changed-only exports

Changed-only mode starts each run from the previous finished export instead of an empty folder. It is opt-in on **Settings → Export mode** and can be overridden per run with WP-CLI `--changed-only` / `--full`.

## How it works

- A state table (`{prefix}aouwal_export_state`) stores one row per exported page and asset with a fingerprint:
  - **Pages**: `post_modified_gmt` for singular content; `count:SUM(UNIX_TIMESTAMP(post_modified))` for taxonomy, author and date archives. Archive pagination inherits the parent archive's fingerprint.
  - **Always-fresh URLs** (home page, posts page, home pagination, feeds, additional URLs) carry an empty fingerprint and are never pre-skipped, because a new post changes them without touching any page's modification date.
  - **Assets**: conditional GET with `If-None-Match` / `If-Modified-Since`. A `304 Not Modified` keeps the copied file.
- A matched fingerprint marks the row **skipped** and copies the file from the baseline instead of fetching it.
- Everything else is crawled and rewritten as in a full export.

## When it falls back to a full export

One signature invalidates the baseline when any of these change:

- plugin, WordPress or theme version;
- home URL, site URL or permalink structure;
- the front page / posts page;
- any output-affecting setting (post types, URL rules, uploads path, 404 mode, minify, gzip, static search, Pagefind, `strip_wp_links`, `generate_llms`, …);
- a missing or unreadable baseline folder, or a failed copy.

The fallback is automatic; the run simply crawls everything again.

## Orphans and failed items

- Files in the baseline that are no longer part of the site are removed from the new export, and their state rows are deleted.
- An errored URL keeps its previous fingerprint until it is exported successfully, and failed assets from the baseline are re-queued automatically at the start of the next run.
- `prune_old_jobs()` always keeps the baseline job folder even after its job row leaves the history.

## Notes

- Only assets use conditional request headers; pages are always re-fetched when their fingerprint changes, so a stale 304 can never keep old markup.
- For a site with many unchanged pages, changed-only is fastest when combined with a larger batch size.
- The export mode is shown per row in **History** (`Changed` vs `Full`).
