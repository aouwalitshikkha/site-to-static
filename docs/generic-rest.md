# Generic REST deployment target

The Generic REST target sends a finished export to an HTTP endpoint you own. It is off by default and is separate from deployment webhooks: this target delivers the artifact, webhooks send event messages.

## Settings

Open Deploy > Generic REST API.

| Field | Meaning |
|---|---|
| Endpoint URL | `https://` endpoint. HTTP is accepted only for `localhost` and `127.0.0.1`. A URL with a username or password is refused. |
| Method | `POST` or `PUT`. |
| Authentication | None, Bearer token, Basic auth, or a custom `Authorization` value. |
| Custom headers | One `Name: value` per line, up to 20. |
| Payload | JSON manifest, multipart ZIP, or a custom JSON body. |
| Success codes | Comma-separated, default `200,201,202,204`. |
| Timeout / retries | 1 to 300 seconds; 0 to 5 retries. |
| ZIP limit | 1 to 100 MB for multipart mode. |
| Manifest limit | 1 to 200 MB for JSON manifests. The deployment stops before the manifest array and JSON body exceed server memory. |
| Private hosts | Explicit opt-in for endpoints that resolve to a private address. |

Credentials are encrypted with the same sodium or OpenSSL helper as the other targets. A blank field keeps the stored value; the clear checkbox removes it. The value is never rendered, logged or written to the job.

## Payload modes

### JSON manifest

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

The manifest is built from the finished export folder. The target never re-crawls. The manifest is capped by the Manifest limit setting; if the estimated JSON would exceed it, the deployment stops with a clear error before the full array and body are kept in memory.

A multipart ZIP upload also checks the free PHP memory first. The archive and the multipart body both exist in memory, so the target refuses an archive that would need more than about 80 percent of the free memory and tells you to raise the limit or use the JSON manifest.

### Multipart ZIP

The finished ZIP is sent as one `file` part with `Content-Type: multipart/form-data`. The request is refused before upload when the ZIP is larger than the configured limit.

### Custom JSON

Placeholders: `{job_id}`, `{files}`, `{zip_url}`, `{site_url}`, `{zip_path}`. `{files}` is the JSON array above. Unknown placeholders are rejected on save. The body is not PHP and cannot run code.

## Security

- Only `http` and `https` URLs are accepted. `file://`, `gopher://` and other schemes are refused.
- HTTP is limited to localhost. A public endpoint must use HTTPS.
- A hostname that resolves to a private or reserved address is refused unless "Allow private, non-public endpoints" is on.
- Redirects are disabled, so the Authorization header can never follow a redirect to another host.
- Failure messages contain the HTTP status and at most 300 characters of the response body.

## Test and deploy

Use **Test saved settings** on the Deploy screen, `wp aouwal-static-site-export deploy --target=rest`, or the REST API route `POST /exports/{id}/deploy` with `{"target":"rest"}`.

A test sends `{"test":true,"event":"aouwal.rest.test",...}` with no file list. A deployment sends the configured payload. Both report the HTTP status; a failed deployment keeps the local ZIP and records the result on the job.

## Minimal receiver

```php
<?php
$body = file_get_contents( 'php://input' );
$data = json_decode( $body, true );

if ( empty( $data['job_id'] ) || ! isset( $data['files'] ) ) {
    http_response_code( 400 );
    echo 'Invalid manifest';
    exit;
}

// The endpoint owns validation, storage and file transfer.
file_put_contents( '/var/lib/static-deploy/manifest.json', $body );
http_response_code( 202 );
echo 'Accepted';
```

Return one of the configured success codes only after the manifest or ZIP is stored. The plugin treats any other code as a failure.
