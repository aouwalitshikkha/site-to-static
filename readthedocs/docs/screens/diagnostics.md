# Diagnostics

The **Diagnostics** tab runs quick, read-only checks on the server before your first export. They test the loopback request, permalinks, the export folder, the PHP extensions, the server limits and plugins that change how a static copy behaves.

![The Diagnostics tab](../images/diagnostics.png)

*The Diagnostics tab after Run checks: nine checks passed, with the suggested batch size.*

## Compatibility check

The top card explains the checks and holds the **Run checks** button (it becomes **Run checks again** once a result exists) with the last-run time, for example *Last run 3 seconds ago.*

- The checks are read-only. Only the result is stored, for 5 minutes, so the table survives a reload.
- The result does not change any setting; it only tells you what to fix or tune.

## Results table

The summary line above the table counts the outcomes, for example **9 passed, 0 warnings, 0 failed**. Each row has:

| Column | Meaning |
|---|---|
| **CHECK** | The check name. |
| **STATUS** | **Passed**, **Warning** or **Failed**. |
| **RESULT** | The measured value, for example `HTTP 200 in 1803 ms.`, `/%postname%/`, `512M.`, `120 seconds.`, `Currently 5, 10 suggested for this server.` |
| **HOW TO FIX** | Present when a check fails or warns: the concrete action to take. |

The checks:

| Check | What it verifies |
|---|---|
| **Loopback request** | The server can fetch its own front page over HTTP; the result shows the time. |
| **Permalinks** | Pretty permalinks are enabled, so static paths can be generated. |
| **Export folder** | The storage folder is writable and protected with `index.php` and `.htaccess`. |
| **PHP zip extension** | `ZipArchive` is available for packaging. |
| **PHP DOM extension** | Used to rewrite HTML. |
| **PHP mbstring extension** | Recommended for encoding handling. |
| **PHP memory limit** | The configured `memory_limit`. |
| **Max execution time** | The configured timeout for requests. |
| **Batch size** | Current batch size and the value suggested for this server. |
| **Shop plugin** | A warning when WooCommerce is active, with a pointer to keep cart, checkout and account pages on WordPress. |

## When a check fails

- **Loopback fails**: the site cannot reach itself. Check DNS, the hosts file, a reverse proxy or a firewall, or set a crawl origin under Settings → Network.
- **Permalinks are plain**: switch to a pretty permalink structure under Settings → Permalinks and run the checks again.
- **Export folder is not writable**: fix permissions on `wp-content/uploads/aouwal-static-site-export/`.
- **A PHP extension is missing**: enable it (for example `php-zip`) and restart PHP.
- **Memory or time is low**: raise `memory_limit` / `max_execution_time`, or lower the batch size.
- **Shop plugin warning**: expected on WooCommerce sites; apply the recommended exclusions from the notice in Settings.
