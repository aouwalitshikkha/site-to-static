# Export

The **Export** tab is where you start a build, watch it run, check what failed, and manage finished builds.

![The Export tab](../images/export.png)

*The Export tab: Run export, Crawl health, Compare builds, Export log and the Previous exports table.*

## Run export

The main card starts a build.

| Element | What it does |
|---|---|
| Description | Explains the flow: crawl every page, download and localize assets, package a ZIP. |
| Mode line | Says whether the run is **Full export** (*every page and asset is crawled again on each run*) or **Changed-only** (*reuse the previous export, re-export what changed*). Change it in Settings → Export mode. |
| **Start static export** | Asks for confirmation, then starts the job. The button is disabled until the run finishes. |
| **Download latest ZIP** | Downloads the ZIP of the active finished build. |
| Latest build line | `#29cb7177 · 2026-12-15 12:18:41 · 1 MB` — the job id, finish time and ZIP size. |

### While a run is in progress

The card switches to a progress panel:

- A progress bar and the counters **Phase**, **Processed**, **Total** and **Errors**.
- **Phase** moves through *Discovering URLs…*, *Processing* (crawl), *Packaging export…* (finalize and ZIP) and ends with *Export complete.*
- **Pause export** stops at the next batch boundary and keeps everything written so far; the button becomes **Resume export**.
- **Cancel export** stops and deletes the partial output and ZIP, keeps a history row with the last processed URL, and re-enables Start.
- **Start static export** stays disabled while a job is running.

The browser drives the build one batch per request, so keep the tab open while it runs. For unattended builds use WP-CLI or the scheduler.

## Crawl health

A one-line summary of the last export: **N exported, N skipped, N failed.** Click **Inspect** (or **Audit** where shown) to open the build report:

- Failed items grouped by reason (for example `HTTP 404`, `HTTP 503`, `timeout`), each with the URL, how many attempts were made and the page that referenced the asset.
- **Retry failed (N)** re-queues only the failed rows, reuses the output folder and rebuilds the ZIP.
- **Audit** walks the exported HTML and reports broken internal links, wrong canonical hosts, invalid JSON-LD, sitemap/redirect/header issues and a **Compatibility** table of dynamic features that stop working on a static host (Page, Kind, Certainty, What to do). The summary line includes the compatibility count, for example `1 compatibility finding(s)`. See the [Compatibility report](../guides/compatibility-report.md) guide.
- **Verify** compares the ZIP with the files on disk.

## Compare builds

Shortcut to the **Compare** tab: file differences between two exports and a side-by-side preview of the same page at desktop, tablet or mobile width.

## Export log

Shortcut to the **Log** tab: the live log of the current session, the stored notices and the per-URL report (CSV and JSON downloads are also available from each history row).

## Previous exports

The table lists stored builds, newest first. The note above it explains that the newest finished export is active; a restored older build is served instead until you choose **Use newest export**.

| Column | Meaning |
|---|---|
| EXPORT | Job id (link-style code, for example `#29cb7177`). |
| FINISHED | Finish date and time. |
| MODE | **Full** or **Changed**. |
| PAGES | Done and failed counts, for example `23 done, 0 failed`. |
| SIZE | Size on disk of the export folder. |
| STATUS | **DONE**, **PAUSED**, **CANCELLED** or **ACTIVE** for a restored snapshot. |
| ACTIONS | One button or link per action below. |

| Action | What it does |
|---|---|
| **ZIP** | Downloads that build's ZIP. |
| **Restore** | Makes an older finished build the active snapshot (served by Static mode, used by Deploy) without crawling again. The newest export also offers **Use newest export** to undo it. |
| **Verify** | Runs the integrity check (ZIP entries vs files on disk) and shows the result in the inspect panel. |
| **Audit** | Runs the health, SEO and compatibility checks and shows the result in the inspect panel. |
| **CSV / JSON** | Downloads the per-URL report for that build. |
| **Delete** | Removes that export and its files. |
| **Delete old exports** | Removes every stored export except the active snapshot and the changed-only baseline. |

## Common tasks

- **Build the site** → *Start static export*, then wait for *Export complete.*
- **Pause or stop** → *Pause export* / *Cancel export*.
- **Retry failures** → *Inspect* under Crawl health, then *Retry failed (N)*.
- **Roll back to an earlier build** → *Restore* on its row.
- **Check a build before publishing** → *Verify*, then *Audit*.
