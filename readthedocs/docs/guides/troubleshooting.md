# Troubleshooting

| Symptom | Cause and fix |
|---|---|
| **"Another export is already running"** | A job holds the lock. Wait for it, cancel it, or let it go stale (20 minutes). WP-CLI exits 2. |
| **Loopback check fails (Diagnostics)** | The server cannot reach its own URL. Check DNS, the hosts file, a reverse proxy or a firewall; set a **Custom crawl origin** if the site is only reachable internally. |
| **Many assets fail with 401/403** | The site protects uploads or the whole front end. Add Basic Auth under Settings → Network, or exclude the affected paths. |
| **Many failures with `HTTP 503`** | The origin is rate-limiting or the PHP worker pool is saturated. Lower the batch size, add a request delay, raise the timeout or retry count. |
| **"No pages were exported"** | No post types selected, every URL excluded by rules, or the crawler cannot reach the site. Check Crawl health and the URL rules. |
| **Export folder not writable** | Fix permissions on `wp-content/uploads/aouwal-static-site-export/`. |
| **Memory exhausted during export** | Lower the batch size, disable image optimization or Pagefind, or raise `memory_limit`. |
| **Build stalls in "Packaging export…"** | A finalize step can be retried; reload the screen and check the job status. Newer versions repair a completed post stage automatically. |
| **Static mode returns `application/octet-stream`** | The mime map did not match the file name. Report the file; the plugin never calls `wp_check_filetype()` without an explicit map. |
| **Static mode serves an old page** | File older than the TTL or a rebuild is pending. Purge the static cache. |
| **Static mode 404 for a page that exists** | Check the URL has a trailing slash for directories (`/about/`), no query string, and that the request is anonymous `GET`. |
| **Scheduled export did not run** | WP-Cron must be able to run. Check the time-based schedule and the "Next scheduled run" line; a locked or paused job delays the next attempt. |
| **GitHub deploy says `Bad credentials`** | The token expired or lacks contents write. Create a new fine-grained token (Contents: Read and write), paste it and **Check connection**. |
| **GitHub deploy says branch does not exist** | It is created on the first deployment; run a deploy after checking the connection. |
| **Cloudflare refuses the project** | Git-connected Pages projects cannot be uploaded directly; create a project without a Git connection. |
| **Cloudflare cache purge fails** | The token needs `Zone → Cache Purge → Purge` and the Zone ID; the deployment still succeeds. |
| **Netlify returns `Access Denied`** | The personal access token expired or was revoked. Create a new one and update the target. |
| **Netlify returns 401** | The site has SSO or a site password; that is a Netlify project setting, not a plugin error. |
| **ZIP download link expired** | The signed link expires and stops working when the job is pruned. Download from the Export screen again. |
| **Image optimization skipped files** | The image editor (GD/Imagick), WebP support, the max size or the time budget stopped it; the original was kept and the health report lists the reason. |
| **URL rules exclude too much** | Rules are order-sensitive: the first match wins. Use **Test URL** on the Settings screen against unsaved rules. |

## First places to look

1. **Diagnostics** — environment checks before the first export.
2. **Export → Crawl health** — failed URLs grouped by reason with the referencing page; **Retry failed**.
3. **Log** tab — session output, last notices and the per-URL report (CSV/JSON).
4. **Audit** — broken links, canonical, sitemap, generated files.
5. **WP-CLI** — `wp aouwal-static-export status` prints the same state.
