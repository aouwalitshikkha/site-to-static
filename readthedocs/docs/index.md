# Aouwal Static Site Export

A WordPress plugin that crawls your site over HTTP, rewrites links and assets, and packages it as a portable static site you can host anywhere — GitHub Pages, Cloudflare Pages, Netlify, S3, nginx, Apache, or any static host.

## What you get

- Pages, archives, pagination, authors and feeds discovered from WordPress.
- Localized CSS, JS, images and fonts with relative links.
- SEO plugin head tags (Yoast SEO, Rank Math and others) preserved exactly: robots meta including `noindex`, canonical, hreflang, Open Graph, Twitter and JSON-LD.
- Generated `404.html`, `sitemap.xml`, `robots.txt`, `llms.txt`, `_headers` and optional `.htaccess`.
- Audit with a **Compatibility report** that flags dynamic features before you publish.
- Optional Static mode (serve the export from WordPress), scheduled exports, changed-only exports and one-click deployments with live progress, result messages and rollback.
- WP-CLI, a REST API and webhooks for automation.

These docs describe plugin version **2.5.0** (see [Release notes](release-notes.md)).

## Requirements

| Item | Minimum | Tested to |
|---|---|---|
| WordPress | 6.0 | 7.2 |
| PHP | 7.4 | 8.6 |
| PHP extensions | `zip`, `dom`; `mbstring` recommended; `curl` for reliable HTTP | — |

## Install and first export

1. Install **Aouwal Static Site Export** from the WordPress plugin directory, or upload the ZIP under *Plugins → Add New → Upload Plugin*.
2. Open **Static Export** in the admin menu.
3. Check **Diagnostics**, then open **Export** and press **Start static export**.
4. When the phase reads *Export complete*, download the ZIP or deploy it from the **Deploy** screen.

## Screens

Each screen has its own page with a screenshot and a description of every card and control.

- [Overview](screens/overview.md)
- [Export](screens/export.md)
- [Compare](screens/compare.md)
- [Log](screens/log.md)
- [History](screens/history.md)
- [Settings](screens/settings.md)
- [Deploy](screens/deploy.md)
- [Diagnostics](screens/diagnostics.md)
- [Help](screens/help.md)

## Guides

- [Deployment APIs and credentials](guides/deployment-api.md) — how to get tokens for GitHub, Cloudflare Pages, Netlify and your own REST endpoint, which options to enable, webhooks, and the plugin's REST/CLI deploy calls.
- [Export lifecycle](guides/export-lifecycle.md) — phases, batching, pause/resume/cancel, retry, verify/audit, history and locking.
- [Changed-only exports](guides/changed-only.md) — fingerprints, conditional requests, fallbacks and orphans.
- [Static mode](guides/static-mode.md) — serving the export from WordPress, headers, TTL and purge.
- [Automatic exports](guides/automatic-exports.md) — publish debounce, schedules, retention and locking.
- [WP-CLI](guides/cli.md) — every command and flag, exit codes, cron and CI examples.
- [REST API](guides/rest-api.md) — routes, authentication, batch loop, deploy and rollback, errors.
- [Generated files](guides/generated-files.md) — sitemap, robots, llms.txt, headers, redirects, 404.
- [Content processing](guides/content-processing.md) — links, SEO plugin tags, comments, search, API link stripping, images, external assets, WooCommerce, URL rules.
- [Network and security](guides/network-security.md) — HTTP API, SSRF guard, retries, TLS, Basic Auth, secret storage.
- [Hooks and filters](guides/hooks-filters.md) — actions and filters for extensions.
- [Compatibility](guides/compatibility.md) — WordPress 7.2, PHP 8.6, supported features.
- [Compatibility report](guides/compatibility-report.md) — Audit findings for dynamic features, certainty levels, CLI and REST output.
- [Troubleshooting](guides/troubleshooting.md) — common symptoms and fixes.
- [FAQ](guides/faq.md) — short answers to common questions.
- [Data and uninstall](guides/data-uninstall.md) — options, tables, files and cleanup.
- [Release notes](release-notes.md) — what changed in each plugin version.

## Developer

- [Developer guide](guides/developer-guide.md) — architecture, classes, data model, invariants, tests, CI, docs and release process.
