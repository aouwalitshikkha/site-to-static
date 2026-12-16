# Hooks and filters

The plugin exposes WordPress actions and filters so other code can react to exports and change defaults without editing the plugin. Settings can also be overridden per request with `AOUWAL_Settings::set_runtime()` (used by WP-CLI flags; never written to the database).

## Actions

| Action | Arguments | When it fires |
|---|---|---|
| `aouwal_export_started` | `$job_id`, `$job` | A new export job is created (after the queue row and lock exist). |
| `aouwal_export_finished` | `$job_id`, `$job`, `$deploy` | The export finished (the deploy results array, empty when no target ran). |
| `aouwal_export_paused` | `$job_id` | An export was paused. |
| `aouwal_export_cancelled` | `$job_id` | An export was cancelled. |
| `aouwal_export_skipped` | `$job_id` / reason | A scheduled run was skipped (lock held or job paused). |
| `aouwal_deploy_finished` | `$job_id`, `$results` | A deployment finished (manual or automatic). |
| `aouwal_rollback_finished` | `$target`, `$publication_id`, `$result` | A publication rollback finished. |

Example: notify a Slack channel after every finished export.

```php
add_action(
	'aouwal_export_finished',
	function ( $job_id, $job, $deploy ) {
		// $job['notice'] holds the notices; $deploy the target results.
	},
	10,
	3
);
```

## Filters

| Filter | Default | Purpose |
|---|---|---|
| `aouwal_export_dir` | `uploads/aouwal-static-site-export` | Change the export storage directory (must stay under uploads and be writable). |
| `aouwal_discovery_chunk_size` | built-in | URLs discovered per discovery chunk. |
| `aouwal_finalize_budget` | 15 | Seconds of finalize work per request. |
| `aouwal_zip_chunk_limit` | built-in | Files added per ZIP chunk request. |
| `aouwal_zip_chunk_error` | — | Filter the error returned when a ZIP chunk fails. |
| `aouwal_sitemap_max_urls` | 50000 | URLs per sitemap before splitting. |
| `aouwal_sitemap_max_bytes` | 50 MB | Uncompressed bytes per sitemap before splitting. |
| `aouwal_manifest_unlimited_memory_budget` | built-in | Memory budget used when PHP reports an unlimited memory limit for the REST manifest. |
| `aouwal_gzip_available` | zlib check | Force gzip support on or off (tests, restricted hosts). |
| `aouwal_serve_static` | `null` | Short-circuit Static mode serving for a request (return `true`/`false` to force). |
| `aouwal_deploy_targets` | registry | Add or modify deployment targets (label, configured callback, test and deploy methods). |
| `aouwal_deploy_timeout` | 30 | HTTP timeout in seconds for provider API calls. |

Example: add a custom deploy target or change the timeout.

```php
add_filter( 'aouwal_deploy_timeout', fn() => 60 );
```

## Settings helpers

- `AOUWAL_Settings::get( $key, $default )` — merged setting value for the current request.
- `AOUWAL_Settings::all()` — all settings merged with defaults and the active environment.
- `AOUWAL_Settings::set_runtime( array $overrides )` — per-request override (CLI flags).
- `AOUWAL_Network::credentials()`, `AOUWAL_Deploy::enabled_targets()`, `AOUWAL_Exporter::status()` — read-only state accessors safe to call from other plugins.

## Deploy target registry

`AOUWAL_Deploy::targets()` is the registry used for ordering, labels, configured checks, connection tests and deploy methods. `aouwal_deploy_targets` lets an extension add a target without touching the plugin; every loop (enabled/auto/test/deploy) iterates the registry.
