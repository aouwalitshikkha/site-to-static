# Network and security

The options described here live on **Settings → Network**.

![Settings → Network](../images/settings-network.png)

*Settings → Network: timeout, delay, retries, batch size, crawl origin, TLS verification, CA bundle and HTTP Basic Auth.*

## How requests are made

- Every crawl and asset request goes through the WordPress HTTP API (`wp_remote_get`). No direct sockets, `file_get_contents` or stream contexts.
- Redirects are followed manually (`redirection => 0`), up to 5 hops (301/302/303/307/308), and **every hop** is re-validated by the SSRF guard. Transport-level redirects are never used.
- Asset downloads are capped by **Maximum asset size** (`max_asset_mb`, default 25 MB, clamp 1–1024) with `limit_response_size` set to the limit plus one. Pages are not capped.
- Crawl requests carry `X-Aouwal-Crawl: 1` on every hop so Static mode never serves the old export to the crawler.

## SSRF guard

- The host is resolved for both A and AAAA records; failures are cached per request.
- Every resolved address is checked: private, loopback, link-local, multicast, reserved and cloud metadata ranges (including `169.254.169.254`, `100.100.100.200`, `fd00:ec2::254`, `::ffff:` IPv4-mapped IPv6 unwrapped) are refused.
- Bracketed IPv6 literals are trimmed before checking.
- The custom crawl origin is exempt from the public-IP check only for the configured trusted host, and link-local/metadata addresses are still refused.
- A refusal is final: retries never re-attempt a blocked URL.
- Residual limitation: DNS-rebinding TOCTOU and the missing per-lookup DNS timeout cannot be fixed through the WordPress HTTP API.

## Retries and timeouts

- **Request timeout** (`request_timeout`, default 60 s, 1–120).
- **Delay between requests** (`request_delay`, default 0 ms, 0–3000).
- **Retries for transient failures** (`retry_count`, default 2, clamp 0–5): timeouts (`status 0`), HTTP 408, 425, 429 and every 5xx. Backoff is 250 ms × 2^(n-1); `Retry-After` on 429/503 wins; total sleep is capped at 5 s per item. Other 4xx and blocked refusals are never retried.
- Every retry path goes through `AOUWAL_Crawler::fetch_with_retry()`; attempts are stored per row and shown in crawl health.

## TLS

`tls_mode`:

| Mode | Behaviour |
|---|---|
| `auto` | Verify certificates, except for `localhost`, `127.0.0.1`, `::1`, `*.local` and `*.test`. |
| `strict` | Always verify certificates. |
| `ca` | Verify against the PEM bundle at `tls_ca_file`; an unreadable bundle falls back to the system store. |

## HTTP Basic Auth

- `auth_user` / `auth_pass` are sent only to the site's own hosts and the crawl origin.
- The `Authorization` header is rebuilt on **every redirect hop**, never carried across hosts.
- The password is encrypted at rest with `sodium_crypto_secretbox` (`s1` prefix) or OpenSSL AES-256-GCM (`o1`), keyed from `AUTH_KEY` and `SECURE_AUTH_KEY`.
- The plain value is never rendered, logged or stored in a job; the form shows `Saved` and a clear checkbox. A blank field keeps the stored password.
- Only HTTP Basic is supported; cookie-based protection and "site password" plugins are not.

## Credentials and secrets

- Deployment tokens (GitHub, Cloudflare, Netlify, Generic REST, webhooks) are stored in the `aouwal_deploy` option, separate from export settings, encrypted with the same helper.
- Tokens are never rendered back to the browser, never logged, and never written into a job record or the export.
- A rejected token returns the provider's error text (for example `Bad credentials`) without echoing the token.
- `uninstall.php` deletes `aouwal_deploy` as well.

## Capabilities and nonces

- Every admin-ajax action checks `manage_options` and the nonce inline in the method.
- Every REST route requires `manage_options`.
- Admin-post actions use nonces; downloads use expiring signed URLs.
- Settings are sanitized on save; invalid input keeps the previous value and shows an inline error.
- `custom_headers` is syntax-validated and capped at 20 KB.

## Filesystem safety

- All writes and deletes go through `WP_Filesystem` (`AOUWAL_Writer`).
- Paths are confined to the export storage directory; traversal (`..`), NUL bytes and symlinks are rejected or skipped.
- The export folder is protected with `index.php` and `.htaccess`; the ZIP is downloadable only through a signed, expiring link.
- The Generic REST target and webhooks accept `https` only, or `http` for `localhost`/`127.0.0.1`; private-address endpoints require explicit opt-in; redirects are disabled so an `Authorization` header cannot follow a redirect to another host.
- Webhook requests are signed (`X-Aouwal-Signature: sha256=…`, HMAC-SHA256 of the raw body with the endpoint's secret).
