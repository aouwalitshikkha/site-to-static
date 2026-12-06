# Signed webhooks

Webhooks send a signed JSON message to a service you own when an export or a deployment changes state. They are off by default. Endpoints live in their own option, `aouwal_webhooks`, and delivery runs on WP-Cron, so a slow receiver never blocks an export.

Open Deploy > Webhooks and use **Add endpoint**.

## Events

| Event | When it is sent |
|---|---|
| `export.started` | A new export begins its first batch. |
| `export.completed` | The export finished with no failed items. |
| `export.failed` | The export finished with at least one failed item. |
| `export.skipped` | A scheduled run skipped because an export was running or paused. |
| `export.paused` | An operator paused the running export. |
| `export.cancelled` | An operator cancelled the running export. |
| `deploy.succeeded` | A deployment target accepted the finished export. |
| `deploy.failed` | A deployment target refused or failed the upload. |
| `deploy.rolled_back` | A previous publication was restored on its target. |

## Payload

```json
{
  "event": "export.completed",
  "id": "4b1c0b0c9d6f4f2f9a8c2f5d1e3a7b60",
  "timestamp": "2026-12-05T10:00:00+00:00",
  "site": "https://example.com/",
  "job_id": "0123456789abcdef0123",
  "mode": "full",
  "counts": {
    "pending": 0,
    "done": 154,
    "error": 0,
    "skipped": 3,
    "total": 157
  },
  "bytes": 1843200
}
```

Deployment events add `target` and a `deployment` object with `ok` and `message`. A rollback event carries `target` and the same `deployment` object. The `id` is unique per delivery, so a receiver can deduplicate.

## Signature

Every request carries:

```
X-Aouwal-Signature: sha256=<hex HMAC of the raw request body>
```

The HMAC key is the endpoint's signing secret. Verify the raw body before parsing JSON, then compare in constant time.

PHP:

```php
$raw       = file_get_contents( 'php://input' );
$expected  = 'sha256=' . hash_hmac( 'sha256', $raw, getenv( 'AOUWAL_WEBHOOK_SECRET' ) );
$received  = isset( $_SERVER['HTTP_X_AOUWAL_SIGNATURE'] ) ? $_SERVER['HTTP_X_AOUWAL_SIGNATURE'] : '';

if ( ! hash_equals( $expected, $received ) ) {
    http_response_code( 401 );
    exit;
}

$event = json_decode( $raw, true );
```

Node:

```js
const crypto = require('crypto');

app.post('/hooks/aouwal', express.raw({ type: 'application/json' }), (req, res) => {
  const expected = 'sha256=' + crypto
    .createHmac('sha256', process.env.AOUWAL_WEBHOOK_SECRET)
    .update(req.body)
    .digest('hex');

  const received = req.get('X-Aouwal-Signature') || '';
  const ok = expected.length === received.length &&
    crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(received));

  if (!ok) return res.status(401).send('bad signature');

  const event = JSON.parse(req.body.toString('utf8'));
  // handle event.event
  res.status(204).end();
});
```

Without a secret the header is omitted, so a receiver that requires a signature should also require a secret.

## Delivery

- Method `POST` or `PUT`, content type `application/json`.
- Timeout 1 to 60 seconds, retries 0 to 5.
- Transport errors, `408`, `425`, `429` and `5xx` responses are retried with a short backoff (500 ms, 1 s, 1.5 s). Any other `4xx` is final.
- Redirects are disabled, so the signature and custom headers can never follow a redirect to another host.
- The last delivery is stored on the endpoint (event, HTTP status, time, and up to 300 characters of an error body). The secret is never stored there.
- Delivery is queued with `wp_schedule_single_event()`. On a low-traffic site, configure a real WP-Cron runner so events are not delayed.

## Security

- HTTPS is required. HTTP is accepted only for `localhost` and `127.0.0.1`.
- A URL with a username or password is refused.
- A hostname that resolves to a private or reserved address is refused unless **Allow private hosts** is on.
- The signing secret is encrypted at rest with the same key helper as deployment tokens. A blank field keeps the stored secret; **Remove stored secret** clears it.
- Custom headers: one `Name: value` per line, up to 20. Header names are validated and line breaks are stripped from values.
- The endpoint is revalidated before every delivery and every test, not only when it is saved. A hostname that later resolves to a private, loopback, link-local or metadata address is refused.
- When cURL is available, the request is pinned with `CURLOPT_RESOLVE` to the address that was validated, so a second DNS answer cannot move the connection. TLS still verifies the original hostname. The streams transport has no equivalent pin, so revalidation remains the gate there.

## Test

**Send test event** on the endpoint screen, or `Test saved` on the list. A test sends `{"event":"webhook.test",...}` through the same signing path and records the result.
