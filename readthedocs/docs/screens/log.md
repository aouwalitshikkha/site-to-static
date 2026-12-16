# Log

The **Log** tab reads the output of the last export: the live session log, the notices written by the last run, and a per-URL build report with CSV and JSON downloads.

![The Log tab](../images/log.png)

*The Log tab: live output for the current job, the last export notices and the per-URL report.*

## Live output — Export log

The black panel is the **Export log** for the job shown in the corner badge (`#29cb7177`).

- Lines are captured from the **current browser session** while an export runs. Start an export on the Export tab and return here to read them.
- The line format is `[type] URL -> local/path` for pages and assets, plus phase messages such as *Discovering URLs…*, *Exporting…* and *Export complete.*
- Opening this screen in a new tab or after a reload starts with an empty log; the stored notices and the build report below remain.

For unattended logs use WP-CLI: `wp aouwal-static-export run` prints the same lines to STDOUT (and to STDERR in `--format=json` mode).

## Last export notices

The summary of everything the last run wanted to tell you, for example:

- `llms.txt lists 13 pages for AI crawlers.`
- `HTML minified: 1 MB → 1 MB (1% smaller).` when minification is on.
- `URL rules: 20 included, 0 excluded, 0 duplicate(s).`
- A deployment result, for example *Deployed 21 file(s) to Cloudflare Pages project … 6 unchanged. <deployment URL>*, and any warning from a follow-up step such as a cache purge failure with the provider's error text.

Notices are stored on the job, so they survive a reload and appear in the History row's JSON report.

## Per-URL results — Build report

The **Build report** table lists every row of the export queue:

| Column | Meaning |
|---|---|
| **URL** | The full source URL that was crawled. |
| **TYPE** | `page` or `asset`. |
| **STATUS** | `DONE`, `SKIPPED` (changed-only reuse), `ERROR`, or `PENDING`/`CANCELLED` for an unfinished job. |
| **HTTP** | The response status, for example `200`, `404`, `503`. |
| **MESSAGE** | The failure reason when the status is `ERROR` (timeout, blocked, HTTP error). |
| **TRIES** | How many attempts the row took (`1` with retries off or on the first try). |

Buttons:

- **Download CSV** — the same rows as a CSV file.
- **Download JSON** — the same rows plus job metadata as JSON.
- **Go to export** — back to the Export tab, where Crawl health groups the failed rows by reason and offers **Retry failed (N)**.

## Tips

- A `SKIPPED` row is normal in a changed-only export: the file was reused from the previous build because its fingerprint matched.
- An asset row with `ERROR` and the page URL that referenced it is shown in Crawl health on the Export tab; the Log table shows the asset's own URL.
- The report is stored per job, so you can compare it with an older build from **History**.
