# Compatibility report

The **Compatibility report** is part of **Audit** (Export → Crawl health → **Audit**, or History → **Audit** on any finished build). It lists dynamic features in the exported HTML that may stop working on a static host, page by page, before you publish.

It is read-only: findings live in a separate `compat` array and never change the audit verdict (`ok`) or the existing link and SEO issue list.

## How to run it

- **Admin**: Export → Crawl health → **Audit**, or History → **Audit**. The audit summary shows the compatibility count (for example `1 compatibility finding(s)`) above the issues table, followed by a **Compatibility** table with **Page**, **Kind**, **Certainty** and **What to do**. A row also shows how many times that kind occurs on the page.
- **WP-CLI**:

  ```bash
  wp aouwal-static-export audit                 # human output includes compatibility warnings
  wp aouwal-static-export audit --format=json   # full report including compat and compat_by_type
  wp aouwal-static-export audit --format=csv    # issue rows followed by compatibility rows
  wp aouwal-static-export status                # shows Audit and Compat lines when an audit was recorded
  wp aouwal-static-export status --format=json  # state plus the stored audit report and compat rows
  wp aouwal-static-export status --format=csv   # compatibility rows as CSV
  ```

- **REST**: `GET /wp-json/aouwal-static-export/v1/verify/{id}` returns the crawl health report under `health`; it includes `compat` and `compat_by_type`.
- **Downloads**: the Audit **Download JSON** and **Download CSV** links include the compatibility rows.

## Findings

| Kind | Certainty | Trigger in the exported page | Suggestion |
|---|---|---|---|
| `form_wp` | Confirmed | `<form action>` posts to `admin-ajax.php`, `wp-login.php`, `xmlrpc.php` or under `/wp-admin/` | Replace it with a static form service or a hosted endpoint. |
| `form_site` | Confirmed | `<form action>` is relative or points at the site itself | The static host cannot answer it; replace it with a static form service or hosted endpoint. |
| `search` | Confirmed | `<form>` with `role="search"`, a search class, an input of type `search` or an input named `s`, while no search index is enabled | Keep search disabled, or enable the built-in index or Pagefind. |
| `woocommerce` | Confirmed | Link to `/cart/`, `/checkout/`, `/my-account/` or a `wc-ajax` reference | Keep those pages on WordPress and apply the recommended WooCommerce exclusions. |
| `login` | Confirmed | Link to `wp-login.php` or under `/wp-admin/` | Keep login on WordPress or use a hosted members service. |
| `ajax` | Possible | Inline script or `src` mentioning `admin-ajax.php`, `wp-json`, `rest_route`, `wc-ajax` or `wp-api-fetch` | Confirm the feature degrades gracefully; remove the script if not. |
| `embed` | Possible | `<iframe>` whose host is not the site | Verify the embed works without cookies or login and is allowed on the new host. |
| `external_asset` | Possible | `<script src>` or `<link rel="stylesheet">` from an external host (listed once per page) | Confirm the host allows embedding and is not rate-limited. |

## Rules

- One row per page and kind; repeated occurrences increment the row's `count` (shown as `(2)` next to the message in the screen table).
- At most 10 rows per page.
- Form actions that point at an external host other than the site (newsletter services, Formspree) are ignored because they usually keep working.
- The generated `404.html` is skipped.
- The report scans the exported HTML, so anything already removed by `strip_comments`, `strip_search`, `strip_wp_links` or the WooCommerce preset is not counted.
- Same-origin missing assets stay in **Crawl health** and the audit issues list, not in the compatibility list.

## JSON fields

Each item in `compat` has:

```json
{
  "type": "form_wp",
  "path": "contact/index.html",
  "url": "https://example.com/contact/",
  "certainty": "Confirmed",
  "message": "A form posts to a WordPress endpoint (admin-ajax.php, wp-login.php or wp-admin). Replace it with a static form service or a hosted endpoint.",
  "count": 1
}
```

`compat_by_type` counts rows per kind for a quick summary. `ok` remains the verdict for link and SEO issues only.

## Related

- [Content processing](content-processing.md) — what the HTML pass removes or keeps.
- [WP-CLI](cli.md) — `audit` and `status` formats.
- [REST API](rest-api.md) — `/verify/{id}` response.
