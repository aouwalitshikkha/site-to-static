# REST API

Base namespace: `/wp-json/aouwal-static-export/v1`

Every route requires the `manage_options` capability. WordPress application passwords and cookie authentication with an `X-WP-Nonce` header both work. There is no public endpoint.

```bash
curl -u 'admin:xxxx xxxx xxxx xxxx xxxx xxxx' \
  https://example.com/wp-json/aouwal-static-export/v1/status
```

Application passwords need HTTPS, or `WP_ENVIRONMENT_TYPE=local` on a development site.

## Routes

| Method | Path | Purpose |
|---|---|---|
| `POST` | `/export` | Start an export. Body: `{"mode":"full"}` or `{"mode":"changed"}`. Returns `202` with `job_id` and a `batch_url`. |
| `POST` | `/export/{id}/batch` | Advance one batch. Body: `{"batch":20}` (1 to 50). Repeat until `job.phase` is `done`. Returns `202` while work remains and `200` when finished. |
| `GET` | `/status` | Current phase, counts, progress, active job and last result. |
| `POST` | `/export/{id}/pause` | Pause at the next batch boundary. |
| `POST` | `/export/{id}/resume` | Resume a paused job. |
| `POST` | `/export/{id}/cancel` | Cancel, delete the partial output and keep a log row. |
| `GET` | `/exports?limit=20` | Recent exports with phase, mode, counts and size. No filesystem paths. |
| `POST` | `/exports/{id}/deploy` | Deploy a finished export. Body: `{"target":"github"}`; omit `target` for every enabled target. |
| `POST` | `/exports/{id}/rollback` | Roll back a publication. Body: `{"target":"github","publication":"..."}`. |
| `GET` | `/verify/{id}` | Integrity report plus crawl health for the export. |

## Start an export

```bash
curl -u 'admin:APP PASSWORD' -X POST \
  -H 'Content-Type: application/json' \
  -d '{"mode":"changed"}' \
  https://example.com/wp-json/aouwal-static-export/v1/export
```

Response:

```json
{
  "job_id": "0123456789abcdef0123",
  "phase": "discover",
  "counts": {"pending": 0, "done": 0, "error": 0, "skipped": 0, "total": 0},
  "status_url": "https://example.com/wp-json/aouwal-static-export/v1/status",
  "batch_url": "https://example.com/wp-json/aouwal-static-export/v1/export/0123456789abcdef0123/batch"
}
```

## Advance and finish

Each `batch` call processes one bounded chunk. Discovery, crawl and finalize all advance through the same route, so a client never needs to know the internal phase.

```bash
while [ "$(curl -s -u 'admin:APP PASSWORD' \
  https://example.com/wp-json/aouwal-static-export/v1/status | jq -r .phase)" != "done" ]; do
  curl -s -u 'admin:APP PASSWORD' -X POST \
    -H 'Content-Type: application/json' \
    -d '{"batch":20}' \
    https://example.com/wp-json/aouwal-static-export/v1/export/JOB_ID/batch > /dev/null
done
```

The export lock still applies. A second start while a job is active returns the exporter error with status `409` or the existing lock message.

## Errors

Errors use WordPress `WP_Error` JSON with a stable `code` and an HTTP status:

| Code | Status | Meaning |
|---|---|---|
| `rest_forbidden` | 401/403 | Not logged in or missing `manage_options`. |
| `aouwal_rest_job_not_found` | 404 | Unknown job ID. |
| `aouwal_rest_job_not_finished` | 409 | Deploy requested before the export finished. |
| `aouwal_rest_target_not_enabled` | 400 | The named deployment target is off. |
| `aouwal_rest_no_target` | 409 | No deployment target is enabled. |
| `aouwal_rest_invalid_publication` | 400 | The publication ID is not valid. |

## Limits

- One batch per request. Lower `batch` on slow hosting; raise it up to 50 on a fast server.
- `deploy` still runs in one request. For the first push of a very large site, use WP-CLI (`wp aouwal-static-export deploy`) until resumable deployments ship.
- Responses never include tokens, filesystem paths, ZIP contents or full file lists.
