# Settings

The **Settings** tab is where you choose what to export, how to crawl it, and how the static site behaves. It is split into a Staging/Production card, an Export mode card and collapsible sections, with a search box to filter them. Every option from the code is listed below with its default and what it does.

![Settings: environments](../images/settings.png)

*The top of the Settings screen: the Staging and production card.*

![Settings: export mode and sections](../images/settings-panels.png)

*The settings search, the Export mode card, and the collapsible sections above the Save Changes button.*

## Staging and production

The **Environments** card keeps separate values for the public URL, crawl origin, network and auth, Static mode and deployment targets, so a staging build cannot be pushed to production by accident.

| Option | Default | What it does |
|---|---|---|
| **Use staging and production profiles** | off | Turns the two-environment mode on or off. |
| **Active environment** | Production | **Production** or **Staging**. The settings fields edit the selected environment, and exports use that environment's values. |
| **Add a noindex meta tag to every staging page** | on | Marks every staging page with `noindex`; the tag is removed when the build is promoted to production. |
| **Save environments** | — | Saves this card separately from the settings below. |

With environments on, a finished staging build shows **Promote** on the Export/History screens and deployment credentials are stored per environment.

## Search and section controls

| Control | What it does |
|---|---|
| **Search settings…** | Filters the sections: only sections that match the text stay visible and open automatically. Clear it to show everything again. |
| **Expand all / Collapse all** | Opens or closes every section at once. |
| **Save Changes** | Saves every section on the page. Invalid values keep their previous value and show an inline error; a success toast confirms the save. |

## Export mode

| Option | Default | What it does |
|---|---|---|
| **Full export** | on | Every page and asset is crawled again on each run. |
| **Changed-only export** | off | Starts from the last export and re-exports edited posts, the archives that contain them, the home page, and assets whose `ETag` or `Last-Modified` changed. It falls back to a full export automatically after a plugin or WordPress update, a theme change, a permalink change, or any setting that affects the output. |

## Content

| Option | Default | What it does |
|---|---|---|
| **Post types** | `post`, `page` | Checkboxes for each public post type (including custom post types and Elementor templates). Checked types are exported. |
| **Category / tag / taxonomy archives** (`include_taxonomies`) | on | Export taxonomy archive pages; when off, the archives and their links are removed. |
| **Author archives** (`include_authors`) | on | Export author archive pages; when off, the archives and their links are removed. |
| **Date archives (year / month)** (`include_dates`) | off | Export year/month archive pages; when off, date archive links are removed too. |
| **RSS feeds (feed/index.xml)** (`include_feeds`) | on | Export feed files; unchecking removes `feed/index.xml`, the feed directory and every feed link. |
| **Attachment pages** (`include_attachments`) | off | Export media attachment pages. |

## Assets & URLs

| Option | Default | What it does |
|---|---|---|
| **Download & localize all assets** (`download_assets`) | on | Download CSS, JS, images and fonts and rewrite their URLs to local files. |
| **Maximum asset size** (`max_asset_mb`) | 25 MB | Assets larger than this are skipped with an error in the log (1–1024 MB), so one large video cannot exhaust memory. |
| **URL style** | Relative | **Relative** produces portable links that work in a subdirectory. **Root-absolute** (`/`) is best for a domain root such as Cloudflare Pages. |
| **Public site URL** (`public_url`) | empty | Where the static site will live; used for `sitemap.xml` and absolute links. Blank uses the current site URL. |
| **Additional URLs** (`additional_urls`) | empty | Extra URLs to export, one per line, in addition to discovered content. |
| **Exclude URLs** (`exclude_urls`) | empty | Patterns to skip, one per line: plain text matches a substring, `/regex/` is a regular expression. On WooCommerce sites a button applies the recommended exclusions (cart, checkout, account, order confirmation, product search). |
| **URL rules** (`url_rules`) | empty | Ordered rules, one per line; first match wins, unmatched URLs are exported. Format: `include` or `exclude`, type, value. Types: `exact`, `prefix`, `glob`, `regex`, `query`, `ext`, `host`, `contains`. The old lists are converted into rules on first save. **Test rules** checks a URL against the unsaved box; the last export's rule summary (included/excluded/duplicates, per rule) is shown below. |
| **Mirror allowlisted external assets** (`mirror_external_assets`) | off | Download and localize CSS, JS, images and fonts from the allowlisted hosts; CSS `@import` and `url()` are followed with the same timeout, SSRF guard and size cap. |
| **Allowed hosts** (`external_asset_hosts`) | default list | One host per line; blank uses the built-in list (Google Fonts, CDNs, Gravatars). A failed download leaves a warning in crawl health. |

## Paths

| Option | Default | What it does |
|---|---|---|
| **Rewrite uploads path** (`rewrite_uploads_path`) | off | Write `/wp-content/uploads/` files and references under the shorter folder below. Old links are redirected when `_redirects`, `.htaccess` or the nginx rules are enabled. |
| **Uploads folder** (`uploads_path`) | `uploads` | Target folder relative to the export root (letters, numbers, dashes, underscores, slashes). Set `wp-content/uploads` to keep the original path. |

## Network

| Option | Default | What it does |
|---|---|---|
| **Request timeout** (`request_timeout`) | 60 s | How long one request may take before it is abandoned (1–120 s). |
| **Delay between requests** (`request_delay`) | 0 ms | Pause between crawl requests (0–3000 ms) for shared hosting or rate limits. |
| **Retries for transient failures** (`retry_count`) | 2 | Retries after a timeout, HTTP 408/425/429 or 5xx (0–5). Backoff is short; 404/401 and security refusals are never retried. |
| **Batch size (concurrency)** (`batch_size`) | 5 | URLs processed per request during the crawl (1–50). Discovery and ZIP packaging are chunked separately. Lower it for tight PHP limits or a rate-limiting origin. |
| **Custom crawl origin** (`crawl_origin`) | empty | Send crawl requests to this URL instead of the site URL (for example an internal Docker host). Links in the export still use the site URL; metadata and link-local addresses are refused. |
| **TLS verification** (`tls_mode`) | auto | **Verify, except on local hosts** (`auto`), **Always verify** (`strict`), or **Verify against a custom CA bundle** (`ca`). |
| **CA bundle path** (`tls_ca_file`) | empty | Absolute path to a PEM bundle, used only in `ca` mode. An unreadable path falls back to the system bundle. |
| **HTTP Basic Auth — Username** (`auth_user`) | empty | Basic Auth user sent only to the site's own hosts (never external asset hosts or another domain after a redirect). |
| **HTTP Basic Auth — Password** (`auth_pass`) | empty | Stored encrypted and never shown again; placeholder `Saved` appears once stored. Leave blank to keep the saved password. |
| **Remove stored credentials** (`auth_clear`) | off | Checkbox shown only when credentials exist; removes the stored user and password. |

Basic Auth covers HTTP Basic only; cookie-based protection and WordPress "site password" plugins are not supported.

## Performance

| Option | Default | What it does |
|---|---|---|
| **Minify HTML output** (`minify_html`) | off | Removes whitespace between tags and normal HTML comments. Text spacing, conditional comments, the credit comment and the contents of `pre`, `textarea`, `script` and `style` are left byte-identical. |
| **Write .gz copies of HTML, CSS, JS, JSON, SVG and XML files** (`gzip_static`) | off | Adds `file.ext.gz` next to the original for nginx `gzip_static` (also included in the ZIP). Disabled when PHP has no zlib extension. |

## Cleanup & output

### Remove dynamic features

| Option | Default | What it does |
|---|---|---|
| **Remove comment forms and comment sections** (`strip_comments`) | on | Removes the comment form and comment area, including leftover "Leave a comment" links across common themes. |
| **Remove search forms** (`strip_search`) | on | Removes server-side search forms that cannot work on a static host. |

### Image optimization

| Option | Default | What it does |
|---|---|---|
| **Mode** (`image_optimization`) | off | **Off** keeps originals byte-identical; **Compress** re-encodes JPEG and PNG in place; **Write WebP siblings** creates `.webp` files and rewrites `img`, `srcset` and `picture` sources (the original stays as a fallback). |
| **Quality** (`image_quality`) | 82 | Encoder quality (30–100). |
| **Largest file (MB)** (`image_max_mb`) | 10 | Images larger than this are skipped (1–100 MB). |
| **Time budget per request (seconds)** (`image_budget`) | 20 | Conversion time allowed per request (5–120 s). |

Uses the WordPress image editor (GD or Imagick). SVG, GIF, PDF, video and already-WebP files are skipped; a file the editor or budget cannot handle keeps its original and the export report lists why.

### Search

| Option | Default | What it does |
|---|---|---|
| **No search box** (`search_engine` = `none`) | on | Search forms stay removed. |
| **Built-in JSON index** (`search_engine` = `builtin`) | — | Writes `search-index.json` from exported pages only and injects a dependency-free script and stylesheet; works offline. |
| **Index size limit (MB)** (`search_index_max_mb`) | 5 | Cap for the built-in index (1–50 MB). When reached, the export finishes with the first pages indexed and a log note. |
| **Pagefind** (`search_engine` = `pagefind`) | — | Runs the separate Pagefind binary against the finished export and injects its UI; the built-in JSON index is not written. |
| **Pagefind binary** (`pagefind_binary`) | `pagefind` | Binary name or absolute path. A status line says whether it was found; install it with `npm install -g pagefind` or enter a path. |
| **Time limit (seconds)** (`pagefind_max_seconds`) | 120 | Pagefind build timeout (10–600 s). |

### API & discovery links

| Option | Default | What it does |
|---|---|---|
| **Remove WordPress API and discovery links** (`strip_wp_links`) | on | Removes `wp-json`/REST, oEmbed, EditURI, wlwmanifest, pingback and shortlink `<link>` tags, and the matching `Link` and `X-Pingback` headers from Static mode. Canonical, hreflang, prev/next, author and feed links are kept. |

### Generated files

| Option | Default | What it does |
|---|---|---|
| **sitemap.xml** (`generate_sitemap`) | on | Writes the sitemap (split above 50,000 URLs or 50 MB). |
| **robots.txt** (`generate_robots`) | on | Writes crawl rules linking the sitemap. |
| **llms.txt (AI crawler index)** (`generate_llms`) | on | Markdown index of exported pages and posts with titles and short excerpts. |
| **Cloudflare Pages \_redirects file** (`preserve_redirects`) | on | Writes `_redirects` for moved URLs and custom redirects. |
| **Disable built-in redirects** (`disable_builtin_redirects`) | off | Do not generate the built-in redirects; custom ones still apply. |
| **Import redirects from Redirection** (`import_redirection`) | off | Imports enabled rules from the Redirection plugin (regex and wildcard rules are skipped). A summary line shows how many rules are ready or will be skipped. |
| **Import old slugs from post meta as 301s** (`import_old_slugs`) | off | Adds a 301 from each old slug stored in post meta. |
| **Cloudflare Pages \_headers file** (`generate_headers`) | on | Writes `_headers` with cache rules. |
| **Apache .htaccess file** (`generate_htaccess`) | off | Writes an Apache `.htaccess` into the ZIP (pretty 404, cache, compression, dotfile protection). nginx ignores it — use the server rules on the Help tab. |

### Custom redirects

| Option | Default | What it does |
|---|---|---|
| **Custom redirects** (`custom_redirects`) | empty | One rule per line: `source destination [status]`. Status defaults to 301 and accepts 301, 302, 303, 307, 308. `#` starts a comment. Wildcards (`*`, `:splat`) work on Cloudflare Pages and Netlify and are converted for `.htaccess`/nginx. Duplicate sources are skipped. |

### Comments embed

| Option | Default | What it does |
|---|---|---|
| **Provider** (`comments_provider`) | None | Replaces native comments (which are still removed) on exported posts: **None**, **Disqus**, **Giscus**, **utterances**, **Isso** or **Custom embed code**. |
| **Show on pages too** (`comments_on_pages`) | off | Show the provider on pages as well as posts. |
| **Lazy-load near the viewport** (`comments_lazy`) | on | Loads the provider only when the comments area scrolls into view. |
| **Disqus shortname** (`comments_shortname`) | empty | The shortname from the Disqus admin (not the full URL). |
| **Giscus: Repository** (`comments_repo`) | empty | `owner/repo`, public with Discussions enabled. |
| **Giscus: Repository ID** (`comments_repo_id`) | empty | Repository ID from giscus.app. |
| **Giscus: Category** (`comments_category`) | empty | Discussion category name. |
| **Giscus: Category ID** (`comments_category_id`) | empty | Category ID from giscus.app. |
| **Giscus: Mapping** (`comments_mapping`) | pathname | `pathname`, `url`, `title` or `og:title`. |
| **Giscus: Theme** (`comments_theme`) | `preferred_color_scheme` | Giscus theme name. |
| **utterances: Repository** (`comments_repo`) | empty | Public repository with the utterances app installed. |
| **utterances: Issue term** (`comments_issue_term`) | pathname | `pathname`, `url`, `title` or `og:title`. |
| **utterances: Theme** (`comments_theme`) | `preferred_color_scheme` | utterances theme name. |
| **Isso URL** (`comments_isso_url`) | empty | Public URL of your Isso installation, without a trailing slash. |
| **Custom embed code** (`comments_custom`) | empty | Provider snippet pasted as supplied; runs only on exported pages. |

The provider is a third-party request: a strict Content Security Policy must allow its domain, and nothing is requested when the provider is None or incomplete.

### Custom \_headers

| Option | Default | What it does |
|---|---|---|
| **Custom \_headers** (`custom_headers`) | empty | Optional `_headers` syntax: a path on its own line, then indented `Name: value` lines. Written before the default cache rules, so a matching path overrides them. Validated on save; up to 20 KB. |

### 404 page

| Option | Default | What it does |
|---|---|---|
| **Theme template** (`page_404` = `theme`) | on | Uses the active theme's 404 page. |
| **Built-in page** (`page_404` = `builtin`) | — | A clean built-in 404 with a message, a link home and no search box or widgets; works at any URL depth. |

Both modes add a `noindex` robots tag and a `<base>` URL so relative CSS works at paths like `/2026/11/`.

### Attribution

| Option | Default | What it does |
|---|---|---|
| **Include an invisible author credit comment in exported files** (`show_credit`) | off | Adds a source-code-only credit for the plugin. Never appears in the browser. Strictly opt-in. |

## Automatic exports

| Option | Default | What it does |
|---|---|---|
| **Schedule** (`schedule_mode`) | off | **Off**, **After a post is published, updated or deleted** (waits a couple of minutes and runs once per burst), **Hourly**, **Twice daily**, **Daily**, or **Custom interval**. |
| **Every N hours** (`schedule_interval`) | 6 | Hours for the custom interval (1–168). |
| **Keep last exports** (`keep_exports`) | 5 | Old exports and ZIPs are removed after a new export finishes (1–50). The active snapshot, the changed-only baseline and any rollback candidate are always kept. |
| **Exports on Overview** (`history_show`) | 3 | How many exports the Overview list shows (1–20). Every kept export stays on the History tab. |
| **Publications on Overview** (`publications_show`) | 3 | How many publications the Overview list shows (1–20). |
| **Keep last publications** (`publications_keep`) | 10 | Publications remembered per host for rollback (1–100); the live one is always kept. |

When a schedule is active the card shows **Next scheduled run** and **Queued after the last change**. Time-based modes use WP-Cron and the first run starts about five minutes after saving; only one export runs at a time, so a locked or paused export delays the next attempt.

## Static mode

| Option | Default | What it does |
|---|---|---|
| **Serve anonymous page requests from the last finished export** (`serve_static`) | off | Serves the last finished export to logged-out visitors. Logged-in users, POST, REST, previews, admin, AJAX, feeds, password-protected posts, WooCommerce cart/checkout/account and any request with a query string still use WordPress. |
| **Maximum age** (`serve_static_ttl`) | 24 hours | After this age (1–720 h) the file is not served; WordPress renders the page and a WP-Cron rebuild refreshes the export in batches. |
| **Last export** | — | Shows the job id, finish time, page count and size on disk of the build being served. |
| **Purge static cache** | — | Removes the served copy and keeps the ZIP; the next request falls back to WordPress until a rebuild finishes. |

Keep WP-Cron working for the TTL refresh and rebuilds.

## Tips

- Changes are not saved until you press **Save Changes** (or **Save environments** for the top card). A bar shows *Unsaved changes* while the form is dirty.
- The settings search only filters the view; it does not change values.
- Switching the active environment changes which values the fields show and which values an export uses.
- Some options invalidate a changed-only baseline (public URL, permalinks, a new output-affecting setting); the next changed-only run falls back to a full export automatically.
