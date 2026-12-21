# Data and uninstall

## Options

| Option | Contents |
|---|---|
| `aouwal_settings` | All export, network, output, automation and Static mode settings. |
| `aouwal_deploy` | Deployment targets and encrypted tokens (separate from export settings so saving settings cannot drop credentials). |
| `aouwal_environments` | Enabled flag and active environment (production/staging) for the two-profile mode. |
| `aouwal_publications` | Publication history per target for rollback. |
| `aouwal_jobs` | Stored export jobs (phase, counts, notices, audit report, ZIP path, stats, deploy results). Stored with **autoload off** since DB version 4. |
| `aouwal_active_job` | The restored active snapshot, if any. |
| `aouwal_export_lock` | The export lock (job id, time, pid). |
| `aouwal_publications` | Publication history per target; autoload off. |
| `aouwal_deploy_checks` | Last connection test result per target; autoload off. |
| `aouwal_export_baseline` | Baseline job id for changed-only exports; autoload off. |
| `aouwal_db_version` | Upgrade version for `aouwal_maybe_upgrade()` (current: 4). |

Transient `aouwal_deploy_progress_<job>` rows hold the live deployment progress for up to 15 minutes and expire on their own.

## Database tables

| Table | Purpose |
|---|---|
| `{prefix}aouwal_job_items` | The crawl queue: one row per page or asset (status, attempts, failure reason, origin URL). |
| `{prefix}aouwal_export_state` | Changed-only fingerprints: one row per exported page/asset keyed by `url_hash`, with job id, local path, fingerprint, ETag, Last-Modified, bytes. |

Schema changes ship through `aouwal_maybe_upgrade()` on `plugins_loaded` keyed on `aouwal_db_version`, so updates reach existing sites without reactivation. The version bump to 4 only turns autoload off for the large plugin options (`aouwal_disable_option_autoload()`); it does not change tables or delete data.

## Files on disk

```
wp-content/uploads/aouwal-static-site-export/
  .htaccess                 # Apache deny rule
  index.php                 # silence is golden
  <job-id>/
    site/                   # the static site
  <job-id>.zip              # the ZIP for the job
```

- The folder is protected from browsing; the ZIP is downloadable only through the signed link on the Export tab (expires, and stops working when the job is pruned).
- Retention: **Keep last exports** (default 5) removes older jobs and ZIPs after a new export finishes, always keeping the active snapshot, the changed-only baseline and rollback candidates.

## Legacy cleanup

Activation migrates old `sts_*` settings/jobs and renames the job table, and removes leftover `wse_*` options and the `wpstatic_job_items` table.

## Uninstall

Deleting the plugin from wp-admin:

- does **not** delete the export files in `uploads/` — remove the folder manually if you no longer need them;
- runs `uninstall.php`, which deletes the plugin options (`aouwal_settings`, `aouwal_deploy`, `aouwal_environments`, `aouwal_publications`, `aouwal_jobs`, `aouwal_active_job`, `aouwal_export_lock`, `aouwal_export_baseline`, `aouwal_db_version`) and drops `{prefix}aouwal_job_items` and `{prefix}aouwal_export_state`.

Deactivation clears the plugin cron hooks (`aouwal_scheduled_export`, `aouwal_debounce_export`, `aouwal_refresh_static`) and releases the lock.
