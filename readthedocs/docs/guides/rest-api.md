# REST API

Base namespace: `/wp-json/aouwal-static-export/v1`.

Every route requires the `manage_options` capability. There is no public endpoint. Wordpress Application Passwords and cookie authentication with an `X-WP-Nonce` header both work.

## Authentication

**Application Password (recommended for CI):** WordPress → Users → Profile → Application Passwords → create one, then send it as HTTP Basic auth. It requires HTTPS, or `WP_ENVIRONMENT_TYPE=local` on a development site.

```bash
curl -u 'admin:xxxx xxxx xxxx xxxx xxxx xxxx' \
  https://example.com/wp-json/aouwal-static-export/v1/status
```

**Cookie + nonce:** send the logged-in cookies with an `X-WP-Nonce` header.

## Routes

| Method | Path | Body | Purpose |
|---|---|---|---|
| `POST` | `/export` | `{"mode":"full"}` or `{"mode":"changed"}` | Start an export. Returns `202` with `job_id`, `status_url`, `batch_url`. |
| `POST` | `/export/{id}/batch` | `{"batch":20}` (1–50) | Advance one batch. Returns `202` while work remains and `200` when finished. |
| `GET` | `/status` | — | Current phase, counts, progress, active job and last result. |
| `POST` | `/export/{id}/pause` | — | Pause at the next batch boundary. |
| `POST` | `/export/{id}/resume` | — | Resume a paused job. |
| `POST` | `/export/{id}/cancel` | — | Cancel, delete the partial output, keep a log row. |
| `GET` | `/exports?limit=20` | — | Recent exports with phase, mode, counts and size (no filesystem paths). |
| `POST` | `/exports/{id}/deploy` | `{"target":"github"}`; omit `target` for every enabled target | Deploy a finished export. |
| `POST` | `/exports/{id}/rollback` | `{"target":"github","publication":"<id>"}` | Roll back a publication. |
| `GET` | `/verify/{id}` | — | Integrity report, crawl health and compatibility findings for the export. |

`{id}` is the 20-character job id. `target` is `github`, `cloudflare`, `netlify` or `rest`.

## Start an export

```bash
curl -u 'admin:APP PASSWORD' -X POST \
  -H 'Content-Type: application/json' \
  -d '{"mode":"changed"}' \
  https://example.com/wp-json/aouwal-static-export/v1/export
```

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

## Deploy and roll back

```bash
curl -u 'admin:APP PASSWORD' -X POST \
  -H 'Content-Type: application/json' \
  -d '{"target":"github"}' \
  https://example.com/wp-json/aouwal-static-export/v1/exports/JOB_ID/deploy
```

```json
{
  "ok": true,
  "job_id": "0123456789abcdef0123",
  "results": [
    {"target": "github", "ok": true, "message": "Pushed 192 file(s) to user/repo@gh-pages in commit 39dfea0.", "commit": "39dfea0"}
  ]
}
```

```bash
curl -u 'admin:APP PASSWORD' -X POST \
  -H 'Content-Type: application/json' \
  -d '{"target":"github","publication":"<20-char id>"}' \
  https://example.com/wp-json/aouwal-static-export/v1/exports/JOB_ID/rollback
```

## Compatibility findings

`GET /verify/{id}` returns `integrity` and `health`. The `health` object includes `compat` (one row per page and kind: `type`, `path`, `url`, `certainty`, `message`, `count`) and `compat_by_type` (row counts per kind). Example:

```json
{
  "health": {
    "issues": [],
    "ok": true,
    "compat": [
      {
        "type": "form_wp",
        "path": "contact/index.html",
        "url": "https://example.com/contact/",
        "certainty": "Confirmed",
        "message": "A form posts to a WordPress endpoint ...",
        "count": 1
      }
    ],
    "compat_by_type": { "form_wp": 1 }
  }
}
```

See the [Compatibility report](compatibility-report.md) guide for the full list of kinds and rules.

## Errors

| Status | Code | Cause |
|---|---|---|
| `400` | `target_not_enabled` | The target is not enabled in the Deploy tab. |
| `404` | `job_not_found` | Unknown job id. |
| `409` | `job_not_finished` | Only a finished export can be deployed. |
| `409` | `no_target` | No deployment target is enabled. |
| `400` | `invalid_publication` | Publication id is not 20 hex characters. |
| `401` / `403` | — | Missing or insufficient authentication / capability. |

## Related

- [WP-CLI](cli.md) — the same operations from the command line.
- [Deployment APIs and credentials](deployment-api.md) — provider tokens and the deploy endpoints.
