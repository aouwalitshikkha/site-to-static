# WP-CLI

All commands are under `wp aouwal-static-export`. Exit codes: **0** clean, **1** completed with failed items or cancelled, **2** could not start (lock, invalid flag or path, missing ZIP).

## Commands

| Command | Purpose |
|---|---|
| `run` | Run a full or changed-only export from start to finish. |
| `status` | Show the current job phase, counts, mode, last result, stored audit and health. Supports `--format=table\|json\|csv`; JSON and CSV include the compatibility rows. |
| `retry` | Retry the failed rows of the last finished export. |
| `cancel` | Cancel the running or paused export (exits 1 so a pipeline stops). |
| `resume` | Resume a paused export. |
| `deploy` | Deploy a finished export to enabled targets. |
| `rollback` | Roll back a publication. |
| `publications` | List kept publications. |
| `history` | List stored exports. |
| `restore` | Make a finished export the active snapshot. |
| `verify` | Integrity check of an export (ZIP vs files). |
| `audit` | Health, SEO and link audit of an export plus the compatibility findings. Supports `--format=table\|json\|csv`. |
| `compare` | File differences between two exports. |
| `pagefind` | Build the Pagefind index for the latest export. |
| `delete` | Delete exports and their files. |

## `run` options

| Flag | Meaning |
|---|---|
| `--batch=<n>` | Items per batch (1–50, default 10 for CLI). |
| `--changed-only` / `--full` | Override the export mode for this run only (not saved). |
| `--timeout=<seconds>` | Override the request timeout (1–120). |
| `--delay=<milliseconds>` | Override the delay between requests (0–3000). |
| `--origin=<url>` | Override the crawl origin. |
| `--format=<format>` | `table` (default), `json` or `porcelain`. JSON writes exactly one object to STDOUT and all logs/warnings to STDERR; `porcelain` prints only the ZIP path. |
| `--output-dir=<path>` | Copy the finished site to a validated absolute path. |
| `--zip=<path>` | Copy the finished ZIP to a validated absolute path (must end in `.zip`). |
| `--force` | Replace an existing target. |

Path rules: absolute and normalized, no `..`, not `ABSPATH` or `WP_CONTENT_DIR`, must not overlap the source; existing targets need `--force`. Overrides are copied after finalize, so the changed-only baseline and cleanup stay intact.

## Other options

| Command | Options |
|---|---|
| `resume` | `--batch=<n>` |
| `deploy` | `[<job>]` (defaults to latest finished), `--target=<github,cloudflare,netlify,rest>` (default: all enabled) |
| `status` | `--format=table\|json\|csv` (JSON includes the stored audit report and compatibility rows) |
| `publications` / `history` | `--format=table\|json\|csv` |
| `restore` | `[<job>]`, `--latest` |
| `verify` / `audit` / `compare` | `--format=table\|json\|csv` (`audit` JSON/CSV include the compatibility findings) |
| `delete` | `[<job>]`, `--all-except-active`, `--force` |
| `rollback` | `--target=<target>`, `--to=<publication-id>` or `--previous` |

`audit --format=json` prints the full report as one JSON object (`issues`, `by_type`, `compat`, `compat_by_type`, `ok`). `audit --format=csv` prints the issue rows followed by the compatibility rows. The human `audit` output prints a summary count (`N issue(s), N compatibility finding(s)`) and one warning per issue and compatibility finding. In JSON/CSV mode nothing else is written to STDOUT, so the output can be piped to `jq` or saved as a file. Exit code 1 still means `ok` is false (link/SEO issues); compatibility findings alone do not fail the audit.

## Examples

```bash
# Simple run
wp aouwal-static-export run

# Faster changed-only run
wp aouwal-static-export run --batch=20 --changed-only

# CI: one JSON object on STDOUT, logs on STDERR, stable output paths
wp aouwal-static-export run --format=json --output-dir=/srv/www/static --zip=/srv/www/static.zip --force

# Deploy the latest export to GitHub and Cloudflare
wp aouwal-static-export deploy --target=github,cloudflare

# Roll back the last GitHub publication
wp aouwal-static-export rollback --target=github --previous

# Audit in CI: save JSON and CSV reports including compatibility findings
wp aouwal-static-export audit --format=json > audit.json
wp aouwal-static-export audit --format=csv > audit.csv

# Status as JSON (stored audit report and compatibility rows included)
wp aouwal-static-export status --format=json | jq '.compat'
```

System cron example (avoids browser-driven builds):

```bash
*/30 * * * * cd /var/www/html && wp aouwal-static-export run --quiet --format=porcelain > /srv/static/current.zip.tmp \
  && unzip -o /srv/static/current.zip.tmp -d /srv/static && mv /srv/static/current.zip.tmp /srv/static/current.zip
```

CI pattern: run the command, fail the job on exit code 1 or 2, publish the artifact path printed by `--format=porcelain` (or read `zip` from the JSON object).
