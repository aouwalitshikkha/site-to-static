# Compatibility and requirements

## Requirements

| Item | Minimum | Tested to |
|---|---|---|
| WordPress | 6.0 | 7.2 |
| PHP | 7.4 | 8.6 |
| PHP extensions | `zip`, `dom`; `mbstring` recommended; `curl` for reliable HTTP | — |
| Memory | 256 MB for small sites, 512 MB comfortable for large ones | — |

## WordPress 7.2

- `readme.txt` declares `Tested up to: 7.2`.
- The admin scripts avoid the jQuery APIs removed in jQuery 4 (`jQuery.isArray`, `jQuery.trim`, `$.bind`, `$.delegate`, `$.parseJSON`, shorthand events) and do not trip jQuery Migrate 3.6 that ships with WordPress 7.2.
- Client-side media processing affects the Media Library upload path, not the export's asset handling.
- The plugin registers no block editor components, abilities or Interactivity API directives; its REST routes are plugin-owned and do not extend core revision, comment or CORS behaviour.
- The admin menu keeps a Dashicons icon, so core's inline SVG menu change does not affect it.

## PHP 8.6

- PHPCS runs with `testVersion 7.4-8.6`; the CI lint matrix covers PHP 7.4, 8.2, 8.4 and 8.6.
- PHP 7.4 syntax only — no PHP 8-only features in the shipped code.

## WordPress features

| Area | Supported |
|---|---|
| Custom post types | Yes, public types appear in **Post types**. |
| Elementor / page builders | Yes; generated CSS and responsive layout are preserved as normal assets. |
| WooCommerce | Detected; recommended exclusions keep cart, checkout, account, order confirmation and product search dynamic. |
| Multisite | Per site: each site has its own settings and exports. |
| Translations | The `.pot` ships in `languages/`; no `load_plugin_textdomain` call (auto-loaded since WP 4.6). |
| Pagefind | Optional external binary; not bundled. |
| Hosted comments | Disqus, Giscus, utterances, Isso or a custom embed. |

## Compatibility report

Audit includes a **Compatibility report** that flags dynamic features in the exported HTML before publishing (forms posting to WordPress, search forms without an index, WooCommerce and login links, AJAX/REST references, third-party embeds and external scripts/styles), with a **Confirmed** or **Possible** certainty and a suggestion. It is available in the admin Audit panel, `wp aouwal-static-export audit --format=json|csv`, `status --format=json|csv`, the JSON/CSV downloads and REST `/verify/{id}`. See the [Compatibility report](compatibility-report.md) guide.

## Browser support

The admin screens use standard WordPress admin markup and vanilla/jQuery code that works in current Chrome, Firefox, Edge and Safari. The side-by-side preview uses same-origin iframes.

## QA

The plugin's own QA gate runs on every pull request: PHP lint (7.4/8.2/8.4/8.6), PHPCS (WordPress + WordPress-Extra), Plugin Check, PHPUnit unit and integration tests (WordPress 6.0 and latest, PHP 7.4/8.0/8.2/8.4), ESLint, Jest and a function-inventory/coverage-reference check. See the [Developer guide](developer-guide.md).
