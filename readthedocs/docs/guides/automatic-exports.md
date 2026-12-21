# Automatic exports

**Settings → Automatic exports → Schedule** runs the export without a manual click.

![Settings → Automatic exports](../images/settings-automatic-exports.png)

*Settings → Automatic exports: schedule, custom interval, retention and Overview list sizes.*

| Mode | Behaviour |
|---|---|
| **Off** | Manual only (default). |
| **After a post is published, updated or deleted** | Queues a debounced run 120 seconds after the last change; a burst of edits produces one export. |
| **Hourly / Twice daily / Daily** | A recurring WP-Cron event. |
| **Custom interval** | Recurring event every N hours (1–168), stored as `aouwal_custom_<N>h`; changing N reschedules. |

## How scheduled runs behave

- `AOUWAL_Scheduler::sync()` runs on `init` and creates, updates or removes the recurring event, so reactivating the plugin restores the schedule without saving settings.
- **Only one export runs at a time.** If another export holds the lock, the run is skipped and retried about 5 minutes later; if a job is paused, it waits an hour. Both cases emit the `aouwal_export_skipped` action and a `WP_DEBUG` log line.
- With **Static mode** on, Static mode owns rebuilds: a publish/update/delete removes the affected pages and schedules the rebuild, and the debounce hook is skipped so a change never queues two exports.
- Time-based schedules use WP-Cron. The first run starts about five minutes after saving. On production sites, point a real cron at `wp-cron.php` (or use `wp cron event run --due-now`) so schedules fire on time.
- When a schedule is active, Settings shows **Next scheduled run** and, for publish mode, **Queued after the last change**.

## Retention

| Setting | Default | Meaning |
|---|---|---|
| **Keep last exports** (`keep_exports`) | 5 | Older exports and ZIPs are deleted after a new export finishes (1–50). The active snapshot, changed-only baseline and rollback candidates are always kept. |
| **Exports on Overview** (`history_show`) | 3 | Rows shown on the Overview card (1–20). |
| **Publications on Overview** (`publications_show`) | 3 | Publication rows shown on Overview (1–20). |
| **Keep last publications** (`publications_keep`) | 10 | Publications kept per host for rollback (1–100). |

## Deactivation

`aouwal_deactivate()` clears all three plugin cron hooks (`aouwal_scheduled_export`, `aouwal_debounce_export`, `aouwal_refresh_static`).

## Related

- [Static mode](static-mode.md) — serving the newest export from WordPress.
- [WP-CLI](cli.md) — running exports from system cron when WP-Cron is not reliable.
