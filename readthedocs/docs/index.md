# Aouwal Static Site Export

A WordPress plugin that crawls your site over HTTP, rewrites links and assets, and packages it as a portable static site you can host anywhere — GitHub Pages, Cloudflare Pages, Netlify, S3, nginx, Apache, or any static host.

## What you get

- Pages, archives, pagination, authors and feeds discovered from WordPress.
- Localized CSS, JS, images and fonts with relative links.
- Generated `404.html`, `sitemap.xml`, `robots.txt`, `llms.txt`, `_headers` and optional `.htaccess`.
- Optional Static mode (serve the export from WordPress), scheduled exports, changed-only exports and one-click deployments with rollback.
- WP-CLI and a REST API for automation.

## Requirements

| Item | Minimum |
|---|---|
| WordPress | 6.0 (tested to 7.2) |
| PHP | 7.4 (tested to 8.6) |
| PHP extensions | `zip`, `dom`, `mbstring` recommended, `curl` for reliable HTTP |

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
