# Settings

The **Settings** tab is where you choose what to export, how to crawl it, and how the static site behaves. It is split into an Environments card and a set of collapsible sections with a search box.

![Settings: environments](../images/settings.png)

*The top of the Settings screen: the Staging and production card.*

![Settings: export mode and sections](../images/settings-panels.png)

*The settings search, the Export mode card, and the collapsible sections above the Save Changes button.*

## Staging and production

The **Environments** card keeps separate values for the public URL, crawl origin, network and auth, Static mode and deployment targets, so a staging build cannot be pushed to production by accident.

| Control | What it does |
|---|---|
| **Use staging and production profiles** | Turns the two-environment mode on or off. |
| **Active environment** | **Production** or **Staging**. The settings fields edit the selected environment. |
| **Add a noindex meta tag to every staging page** | Marks every staging page with `noindex`; the tag is removed when the build is promoted to production. |
| **Save environments** | Saves this card separately from the settings below. |

With environments on, the Export/History screens show a **Promote** action for a finished staging build, and switching environments is recorded in the header. Deployment credentials are stored per environment.

## Search and section controls

| Control | What it does |
|---|---|
| **Search settings…** | Filters the sections below: only sections that match the text stay visible and open automatically. Clear it to show everything again. |
| **Expand all / Collapse all** | Opens or closes every section at once. |
| **Save Changes** | Saves every section on the page. Invalid values keep their previous value and show an inline error; a success toast confirms the save. |

## Export mode

| Choice | Meaning |
|---|---|
| **Full export** | Every page and asset is crawled again on each run. |
| **Changed-only export** | Starts from the last export and re-exports edited posts, the archives that contain them, the home page, and assets whose `ETag` or `Last-Modified` changed. It falls back to a full export automatically after a plugin or WordPress update, a theme change, a permalink change, or any setting that affects the output. |

## Sections

Click a section to open it. Each section maps to the settings reference in the plugin's README and to the same options used by WP-CLI.

| Section | What you configure |
|---|---|
| **Content** | Post types (`post`, `page`, custom types), taxonomy archives, author archives, date archives, feeds, attachment pages; removing comment and search forms; stripping WordPress API links. |
| **Assets & URLs** | Download assets, per-asset size cap, external asset mirroring and allowed hosts, relative or absolute links, additional URLs, excluded URLs, ordered URL rules, uploads path rewrite. |
| **Paths** | Public URL, 404 page source (theme template or built-in), and the short uploads folder when the rewrite is on. |
| **Network** | Batch size, request timeout, delay between requests, retry count, custom crawl origin, TLS mode and CA bundle, HTTP Basic Auth credentials. |
| **Performance** | HTML minification, pre-compressed `.gz` sidecars, image optimization (quality, max size, time budget), built-in JSON search index or Pagefind. |
| **Cleanup & output** | `sitemap.xml`, `robots.txt`, `llms.txt`, `_headers`, `.htaccess`, custom headers, redirects (including Redirection import), comments provider, retention (`keep_exports`, `publications_keep`), table sizes, and the optional credit comment. |
| **Automatic exports** | Schedule mode: off, on publish, hourly, twice daily, daily, or a custom interval in hours (1–168). |
| **Static mode** | Serve the newest export from WordPress, freshness TTL in hours (1–720), and the **Purge static cache** action. |

## Tips

- Changes are not saved until you press **Save Changes** (or **Save environments** for the top card). A bar at the bottom shows *Unsaved changes* while the form is dirty.
- The settings search only filters the view; it does not change values.
- Switching the active environment changes which values the fields show and which values an export uses, so check the active environment before saving.
- Some options invalidate a changed-only baseline (public URL, permalink structure, a new output-affecting setting); the next changed-only run then falls back to a full export automatically.
