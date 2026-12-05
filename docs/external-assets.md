# External asset mirroring

By default, external CSS, JS, images and fonts are left on their original hosts. **Mirror external assets** copies allowlisted ones into the export so the static site does not depend on a third party at runtime.

Enable it in Settings > Assets & URLs > External assets. It is off by default and changes nothing until you enable it.

## Allowlist

One host per line. Leave the field blank to use the default list:

```
fonts.googleapis.com
fonts.gstatic.com
cdn.jsdelivr.net
cdnjs.cloudflare.com
secure.gravatar.com
```

`*.example.com` is accepted and matches the apex and every subdomain. A URL with a path is reduced to its host. The allowlist is the only gate:

- A host outside the list is never fetched or rewritten.
- Every request still goes through the crawler's HTTP API path, timeout, TLS policy, redirect validation and SSRF guard. The allowlist does not relax the private-address check.
- `max_asset_mb` applies to every external download, the same as an internal asset.

## What is mirrored

- `<link rel="stylesheet">`, `<script src>`, `<img>`, `srcset`, `<source>`, fonts, media and other asset attributes.
- `url()` and `@import` references inside mirrored CSS, recursively.
- Google Fonts CSS and the font files it points at.
- Gravatars referenced by `<img src>`.

The HTML and CSS references are rewritten to relative local files, and the files are written under `assets/<host>/...`. Two Google Fonts requests that share a path but differ in query string get different files, because the query is hashed into the filename. Extensions are added for the hosts that serve extensionless files: `/css2` on `fonts.googleapis.com` becomes `.css`, `/l/font` on `fonts.gstatic.com` becomes `.woff2`, and a Gravatar avatar becomes `.jpg`.

Google Fonts serves woff2 only to a browser-like client, so allowlisted external asset requests use a normal browser user-agent. Internal requests keep the plugin identifier.

## Failure behaviour

A failed external download never stops the export:

- The page is written first and the asset is fetched later, so a failure would leave a dead local link. Before packaging, the exporter finds failed allowlisted assets and restores their original URLs in the HTML and CSS files. Gzip sidecars are regenerated from those files.
- The failure stays in the crawl health report with the asset URL, which includes the host.
- The final log adds a line such as `2 external assets could not be mirrored (fonts.gstatic.com). Their original URLs were kept.`

## Gravatar privacy and cache freshness

Mirroring a Gravatar removes a request from every visitor to `secure.gravatar.com`, which avoids leaking visitor IP addresses and referrers for that image. The trade-off is freshness: the avatar is frozen at export time. A user who changes their avatar sees the old one until the next export that processes that image. This is the same trade-off as any other mirrored image, and it is the reason Gravatar mirroring is opt-in rather than automatic.

## Off by default

With the option off:

- external URLs stay exactly as they are in the HTML;
- no external host is contacted;
- the output for internal assets is unchanged.

Turning it on only affects URLs whose host is on the list. Other external URLs are still left untouched.
