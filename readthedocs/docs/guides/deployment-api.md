# Deployment APIs and credentials

To deploy from the plugin you need two things:

1. **Provider credentials** — a token (and IDs) for GitHub, Cloudflare Pages, Netlify or your own REST endpoint, entered on the **Deploy** tab. Each target is **off by default**; nothing is sent anywhere until you enable it, save credentials and pass **Check connection**.
2. **A way to trigger the deployment** — the **Deploy** tab, a **Deploy after export** switch, WP-CLI, or the plugin's own REST API (section 6) for CI.

Tokens are stored encrypted in the `aouwal_deploy` option (separate from export settings), never displayed again after saving, never logged and never written into a job or the export. Leave a token field blank to keep the stored value; tick **Clear** to remove it.

---

## 1. GitHub

### Create the token

**Option A — fine-grained token (recommended)**

1. GitHub → **Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token**.
2. **Resource owner**: your account or the organisation that owns the repository.
3. **Repository access**: *Only select repositories* → pick the deployment repository (it must already exist).
4. **Repository permissions**:
   - **Contents: Read and write** (required — the plugin creates blobs, trees, commits and updates the branch).
   - **Metadata: Read-only** (selected automatically).
5. Generate and copy the token.

**Option B — classic token**

GitHub → **Settings → Developer settings → Personal access tokens → Tokens (classic) → Generate new token**. Scope: `repo` (private repository) or `public_repo` (public repository only).

### Configure the target

**Deploy → Configure GitHub**:

| Field | What to enter | Required |
|---|---|---|
| GitHub username | Account or organisation that owns the repository. Leave blank to use the token's own account. | Optional |
| Repository | Filled from the list after **Check connection**. | Yes |
| Branch | Branch to push to, e.g. `gh-pages` or `main`. The plugin creates it on the first deployment if it does not exist. | Yes |
| Path | Subfolder inside the repository, blank for the repository root. | Optional |
| Access token | The token from above. Placeholder shows `Saved` once stored. | Yes |
| Prune | Delete files in the target branch/path that are not in the export. Off by default; only affects the configured path. | Optional |
| Deploy after export | Run this target automatically after every successful export. | Optional |
| Enabled | Turns the target on. | Yes |

Press **Check connection** first: it verifies read/write access and loads your repositories; the settings save when the check passes. Then **Save**.

![Configure GitHub](../images/deploy-github.png)

*Deploy → Configure GitHub: username, access token and Check connection.*

### Publish with GitHub Pages (optional)

In the repository: **Settings → Pages → Build and deployment → Source: Deploy from a branch**, choose the same branch (`gh-pages`) and `/ (root)`. The URL is `https://<user>.github.io/<repo>/`.

---

## 2. Cloudflare Pages

### Create the API token and find the Account ID

1. Cloudflare dashboard → **My Profile → API Tokens → Create Token → Create Custom Token**.
2. **Permissions**: `Account` → `Cloudflare Pages` → `Edit`.
   - If you want the optional cache purge after deploy, also add `Zone` → `Cache Purge` → `Purge`, and copy the zone ID from the domain's **Overview** page.
3. **Account resources**: include the account that owns the Pages project.
4. Create and copy the token.
5. **Account ID**: Cloudflare dashboard → **Workers & Pages** (or **Overview** → API) → copy the Account ID.

The Pages project must exist and must **not** be connected to Git (the plugin uses Direct Upload and refuses Git-connected projects). Create it under **Workers & Pages → Create → Pages → Direct Upload**.

### Configure the target

**Deploy → Configure Cloudflare Pages**:

| Field | What to enter | Required |
|---|---|---|
| Account ID | From the Cloudflare dashboard. | Yes |
| Project | Pages project name (loaded from the API after **Check connection**). | Yes |
| Branch | Production branch name, default `main`. | Yes |
| Commit message | Message attached to the deployment, default `QA deploy` or your text. | Optional |
| API token | Token with `Account → Cloudflare Pages → Edit`. | Yes |
| Zone ID | Only for the optional cache purge. | Optional |
| Purge cache | Call `purge_everything` after a successful deploy. A purge failure is reported but does not fail the deployment. | Optional |
| Deploy after export | Deploy automatically after each successful export. | Optional |
| Enabled | Turns the target on. | Yes |

**Check connection** verifies the token and lists projects. The published site is `https://<project>.pages.dev`.

![Configure Cloudflare Pages](../images/deploy-cloudflare.png)

*Deploy → Configure Cloudflare Pages: saved token, project, branch, optional zone and cache purge, deploy message and auto-deploy.*

---

## 3. Netlify

### Create the token and find the Site ID

1. Netlify → **User settings → Applications → Personal access tokens → New access token**. Give it a name and an expiry (personal tokens expire — set a reminder to rotate it); copy the token.
2. Open the site → **Site configuration → General → Site information** → copy the **Site ID** (also called API ID).

### Configure the target

**Deploy → Configure Netlify**:

| Field | What to enter | Required |
|---|---|---|
| Site ID | From Site configuration → General. | Yes |
| Access token | The personal access token. | Yes |
| Deploy after export | Deploy automatically after each successful export. | Optional |
| Enabled | Turns the target on. | Yes |

**Check connection** reads the site. Netlify deployments send only files whose SHA1 is missing on Netlify, then publish atomically. A site protected by SSO or a site password returns 401 — that is a site setting, not a plugin error.

![Configure Netlify](../images/deploy-netlify.png)

*Deploy → Configure Netlify: enable the target, paste the personal access token and Check connection to load the site list.*

---

## 4. Generic REST API

Deploy → **Configure Generic REST API** sends the export to an endpoint you own. It is separate from webhooks: this target delivers the artifact, webhooks send event messages.

| Field | Values |
|---|---|
| Endpoint URL | `https://` endpoint; `http://` accepted only for `localhost` and `127.0.0.1`. |
| Method | `POST` or `PUT`. |
| Authentication | None, Bearer token, Basic auth, or a custom `Authorization` value. |
| Custom headers | One `Name: value` per line, up to 20. |
| Payload | JSON manifest, multipart ZIP, or a custom JSON body. |
| Success codes | Comma-separated, default `200,201,202,204`. |
| Timeout / retries | 1–300 seconds; 0–5 retries. |
| ZIP limit | 1–100 MB for multipart mode. |
| Manifest limit | 1–200 MB for JSON manifests. |
| Allow private hosts | Opt-in for endpoints that resolve to a private address. |

Payload examples:

```json
{
  "job_id": "0123456789abcdef0123",
  "site_url": "https://example.com/",
  "generated": "2026-12-05T10:00:00+00:00",
  "files": [
    {"path": "index.html", "size": 12345, "sha256": "…", "type": "text/html"}
  ]
}
```

Multipart mode sends the finished ZIP as one `file` part (`Content-Type: multipart/form-data`). Custom JSON bodies support the placeholders `{job_id}`, `{files}`, `{zip_url}`, `{site_url}` and `{zip_path}`.

---

## 5. Webhooks

**Deploy → Configure webhooks → Add endpoint** sends a signed JSON event whenever an export or deployment changes state.

| Field | Values |
|---|---|
| Label | Name shown in the list. |
| Endpoint URL | `https://`; `http://` only for localhost. |
| Method | `POST` or `PUT`. |
| Enabled | Turns the endpoint on. |
| Allow private hosts | For local receivers. |
| Events | Export started, completed, finished with errors, skipped (lock or paused), paused, cancelled; deployment succeeded, failed; publication rolled back. |
| Signing secret | Used for the signature header. |
| Custom headers | Up to 20 `Name: value` lines. |
| Timeout / retries | 1–60 seconds; 0–5 retries. |

Every request carries `X-Aouwal-Signature: sha256=<hex>` — the HMAC-SHA256 of the raw request body with the signing secret. Verify it before trusting the payload:

```php
$raw = file_get_contents( 'php://input' );
$expected = 'sha256=' . hash_hmac( 'sha256', $raw, $signing_secret );
if ( ! hash_equals( $expected, $_SERVER['HTTP_X_AOUWAL_SIGNATURE'] ?? '' ) ) {
	http_response_code( 403 );
	exit;
}
$event = json_decode( $raw, true );
```

Delivery runs on WP-Cron, so a slow receiver never blocks an export.

![Webhook endpoint form](../images/webhook-form.png)

*Deploy → Configure webhooks → Add endpoint: endpoint URL, method, private-host toggle, events, signing secret, custom headers, timeout and retries.*

---

## 6. Triggering deployments with the plugin REST API

Base namespace: `/wp-json/aouwal-static-export/v1`. Every route requires the `manage_options` capability.

### Authentication

- **Application Passwords** (recommended for CI): WordPress → **Users → Profile → Application Passwords** → create one, then send it as Basic auth. Requires HTTPS, or `WP_ENVIRONMENT_TYPE=local` on a development site.
- **Cookie + nonce**: logged-in session with an `X-WP-Nonce` header.

### Routes

| Method | Path | Body | Purpose |
|---|---|---|---|
| `POST` | `/export` | `{"mode":"full"}` or `{"mode":"changed"}` | Start an export; returns `job_id` and `batch_url`. |
| `POST` | `/export/{id}/batch` | `{"batch":20}` (1–50) | Advance one batch until `phase` is `done`. |
| `GET` | `/status` | — | Phase, counts, active job. |
| `POST` | `/export/{id}/pause` / `resume` / `cancel` | — | Run controls. |
| `GET` | `/exports?limit=20` | — | Recent exports. |
| **`POST`** | **`/exports/{id}/deploy`** | `{"target":"github"}`; omit `target` for every enabled target | Deploy a finished export. |
| `POST` | `/exports/{id}/rollback` | `{"target":"github","publication":"<id>"}` | Roll back a publication. |
| `GET` | `/verify/{id}` | — | Integrity and crawl-health report. |

`target` is one of `github`, `cloudflare`, `netlify` or `rest`. The target must be enabled in the Deploy tab; otherwise the API returns `400 target_not_enabled`. A job that is not finished returns `409 job_not_finished`; with no enabled targets the call returns `409 no_target`.

### Example

```bash
curl -u 'admin:APP PASSWORD' -X POST \
  -H 'Content-Type: application/json' \
  -d '{"target":"github"}' \
  https://example.com/wp-json/aouwal-static-export/v1/exports/0123456789abcdef0123/deploy
```

Response:

```json
{
  "ok": true,
  "job_id": "0123456789abcdef0123",
  "results": [
    {"target": "github", "ok": true, "message": "Pushed 192 file(s) to user/repo@gh-pages in commit 39dfea0.", "commit": "39dfea0"}
  ]
}
```

Rollback:

```bash
curl -u 'admin:APP PASSWORD' -X POST \
  -H 'Content-Type: application/json' \
  -d '{"target":"github","publication":"<20-char publication id>"}' \
  https://example.com/wp-json/aouwal-static-export/v1/exports/0123456789abcdef0123/rollback
```

### WP-CLI equivalents

```bash
wp aouwal-static-export deploy --target=github
wp aouwal-static-export deploy <job-id> --target=github,cloudflare
wp aouwal-static-export publications
wp aouwal-static-export rollback --target=github --previous
```

---

## 7. Checklist: what to enable

1. **Create the provider token** with the permissions above (GitHub: Contents read/write; Cloudflare: Account → Cloudflare Pages → Edit; Netlify: personal access token).
2. **Deploy → Configure …** for the target: paste token and IDs, press **Check connection**, fix any error it shows, then **Save**.
3. Tick **Enabled** on the target (and **Deploy after export** if it should run automatically after each export).
4. **Deploy** the latest finished export from the Deploy tab, or call `POST /exports/{id}/deploy` / `wp aouwal-static-export deploy`.
5. Check the **Last deploy** block on the target card and **History → All publications**; **Rollback** is available on superseded publications.
6. For CI deployments, create an Application Password and call the REST routes in section 6.

Nothing leaves the site until a target is enabled and saved. Credentials are encrypted at rest; the token never appears in the export, the log or a job record.
