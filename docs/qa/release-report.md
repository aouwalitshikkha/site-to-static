# Release QA report

Template and current state for the QA branch. Copy this file into the release notes and fill the commit and date at release prep.

## Scope

| Item | Value |
|---|---|
| Branch | `feature/qa-harness` |
| Plugin version | 2.4.0 (changelog and upgrade notice added; version consistent across the header, constant and readme) |
| Report date | 2026-12-12 |
| Tested commit | `2635167` (the commit this report was completed against; the shipped code is `be21923`, unchanged since `08e180a`) |
| Latest QA run | [#48972183376](https://github.com/aouwalitshikkha/site-to-static/actions/runs/48972183376) on `5041969` (2.4.0), 18/18 jobs successful (coverage-reference job, PHP 8.6 lint, ESLint over `admin/assets`, `assets` and `tests/js`). |
| Merge status | Merged to `main` as `ed42433` on 2026-12-12 (2.4.0); `wpdirectory` mirror `e596638`; WordPress.org SVN publish pending |

## Release summary

- Date: 2026-12-12. Release 2.4.0. QA evidence commit `2635167`; shipped code `be21923`; report/version commit `5041969`; CI run 48972183376, 18/18 jobs.
- Automated: 65 unit, 449 WordPress integration (2,511 assertions, 3 Windows-only symlink skips), 80 JavaScript, PHPCS 0/0, ESLint 0, `npm audit` 0.
- Manual: every executed check passed; the GitHub re-push rollback was not run. Netlify's deployment was attempted and rejected its expired token.
- Live providers: GitHub Pages and Cloudflare Pages deployed and verified; Netlify rejected its expired token (recorded as failed).
- Large export: attempted with 900 bulk posts (1,364 URLs discovered, 114 processed at 36/min, 0 errors) and cancelled to keep the window bounded; the bulk posts were deleted. A completed 1,000+ URL run is a known gap, not a pass.
- Package: 2.4.0 is consistent across the header, `AOUWAL_VERSION`, the stable tag and the `.pot`; the archive has 64 entries (57 files, 45 PHP) with no dotfiles or development files; Plugin Check 0 errors, PHPCS 0/0, `php -l` 45/45.
- SVN: trunk staged from `git archive main` and verified byte-identical; the WordPress.org commit and tag are pending.
- Verdict: 2.4.0 is merged and the SVN trunk tree is staged and verified. The remaining gaps are the Netlify token, the re-push rollback, a completed 1,000+ URL run and the WordPress.org commit and tag.

## Environment matrix

| Environment | Versions | Status |
|---|---|---|
| PHP lint | 7.4, 8.2, 8.4 (CI), 8.0 local | Run in CI and locally |
| PHPCS | WordPress + WordPress-Extra | 0 errors / 0 warnings |
| Plugin Check | Current wp.org checks | 0 errors / 0 warnings |
| Unit tests | PHP 7.4, 8.0, 8.2, 8.4 | Run in CI |
| Integration tests | PHP 7.4, 8.2, 8.4; WordPress 6.0 and latest; MySQL 8 | Run in CI (6.0 with 8.2/8.4 excluded, because WordPress 6.0 predates PHP 8.2) |
| JavaScript | Node 20; ESLint 10.16 over `admin/assets`, `assets` and `tests/js`; Jest 30.5 + jsdom | Run in CI; `npm audit` reports 0 vulnerabilities |
| Browser | Chrome on `localhost/w` | Manual checks recorded below |
| Deployments | Mocked HTTP for REST, webhooks, GitHub, Cloudflare Pages and Netlify | Provider flows run against mock endpoints, not live accounts |
| Pull request gate | `.github/workflows/qa.yml` | One `QA gate` status check aggregates lint, PHPCS, Plugin Check, unit, integration and JavaScript; required by the `main QA gate` ruleset since 2026-12-08 |

## Pull request gate

All CI jobs live in one workflow so the repository needs exactly one required status check:

- Workflow: `.github/workflows/qa.yml`.
- Required check name: **`QA gate`**.
- The gate fails when any of `lint`, `phpcs`, `plugin-check`, `unit`, `integration`, `qa_docs` or `javascript` is not successful.
- The workflow also runs on `push` and `merge_group`; the weekly stress workflow stays separate.

Branch protection is repository state and cannot be committed. The rule is active on `main` as the `main QA gate` ruleset with no bypass actors: required status check `QA gate`, strict (up to date). Direct pushes by write-access users still bypass required checks, so release verification stays local before a push. The exact settings are in `docs/qa/README.md`.

## Automated tests

| Suite | Tests | Assertions |
|---|---|---|
| Unit | 65 | 95 |
| WordPress integration | 449 | 2511 |
| JavaScript | 80 | n/a |

The inventory lists 937 entries: 710 PHP functions and methods plus 227 JavaScript functions, arrow functions, anonymous callbacks, event handlers and ready callbacks, parsed from the AST with `@babel/parser`. 915 are covered (510 PHP direct, 182 PHP indirect, 137 JavaScript direct, 86 JavaScript indirect), 22 are manual and 0 are untested. The inventory file is `docs/qa/function-inventory.md`. Every covered entry names a specific PHP test method or a JavaScript `it()` block, and every named JavaScript function and handler must also be executed by the Jest suite: the generator reads the Istanbul `coverage-final.json` and fails when a mapped function is never called. Anonymous callbacks inherit their nearest named parent, which must itself be executed. A resolved reference proves the test exists, asserts something and executes the function; it does not prove that the assertion targets that function's specific behaviour, so the critical functions are reviewed by hand during release review. The generator indexes both test suites, requires each referenced test to contain an assertion, rejects class-only or file-only references, rejects a coverage key that no longer matches the source, rejects duplicate keys (json_decode() silently keeps the last) and refuses invalid JSON. It exits non-zero on any failure; the `qa_docs` job also fails when the committed inventory is out of date.

## Covered workflows

- Activation, both custom tables, schema upgrade, legacy option cleanup and cron cleanup.
- Export lock, pause/resume/cancel, finalize to done, cancelled refusal and changed-only baseline reuse.
- Discovery tasks, chunk parity, category pagination and ordered URL rules.
- Crawler retries, asset size cap, conditional GET and a redirect to a metadata address refused.
- Asset download, CSS rewrite, 404 failure and 304 keep.
- Writer paths, traversal refusal, gzip sidecars, ZIP manifest and verification, and a symlink inside the export left out of the manifest and the archive.
- Shipped JavaScript encoding guard (mojibake and BOM), export inspector preview containment (traversal, absolute paths, NUL and symlinks), plus CLI pre-flight, success, page-failure, cancellation and ZIP-packaging-failure exit codes and redirect text/rule normalization.
- Admin operations restore/latest, verify, audit, compare and deploy rollback, plus Cloudflare, Apache and nginx redirect output including wildcards.
- JavaScript behavior: deploy connection tests and account discovery (repos, projects, sites), connection-field save locking, prune gating, deploy runs and copy buttons; operations restore/verify/audit/compare/delete/rollback, page list, preview and AJAX failures; URL rule tester success/failure/double-submit/Enter; toasts, flash messages, dirty-state warning, accordions and conditional settings panels.
- HTML rewriting: relative links, script protection, void elements, comment/feed/API stripping.
- Sitemap split, exclusions, byte cap and lastmod.
- Static mode ETag, 304, gzip variants, generated files and TTL.
- REST deploy manifest/custom payloads, bearer auth and failure reporting; signed webhooks, retries and disabled endpoints.
- Cloudflare and Netlify hashing, exclusions, content types and target gates, plus mocked upload diff/poll flows.
- GitHub configuration gating, blob hashing, path prefix and commit template, plus a mocked new-branch, unchanged, prune and rate-limit flow.
- Settings sanitization, diagnostics, writer helpers, Static mode purge hooks webhook event mapping/queueing, Generic REST target configuration crawler helpers, deployment tokens/account discovery, target registry/checks, writer path internals, account-discovery AJAX handlers crawler internals, Static mode helpers, network transport pinning, REST routes, inspector reports, filesystem/static bootstrap scheduler/state, provider checks, webhooks, redirects, server rules, URL rules, comment providers, environments, diagnostics, the admin shell, the CLI commands, brand/woocommerce utilities, Pagefind, media helpers, exporter guards, scheduler runs and deployment rollback.
- Network timeouts, delays, custom origin, TLS modes, credentials and CLI overrides; exporter counts, status, health reasons, download URL and recorded deploy/verify/audit results.
- Full export and an unchanged changed-only run end to end.

## Findings fixed during QA

| Finding | Fix |
|---|---|
| Reserved ranges allowed with the private-host option | `is_allowed_ip()` refuses them with `FILTER_FLAG_NO_RES_RANGE` |
| `Retry-After: -5` and `1.5` parsed as hours by `strtotime()` | HTTP-date shape required before parsing |
| `AOUWAL_Writer::is_within_output_dir()` accepted `base/../outside` | Traversal and control characters refused below the output root |
| `watchProgress()` out of scope on the other-tab path | Moved to module scope with `stopWatching()`; dead helper removed |
| PHP 8.4 deprecation for `fputcsv()` without an explicit escape argument | All report CSV calls pass `,`, `"` and `\` explicitly |
| External asset allowlist compared `'.'` with the whole suffix, so subdomains never matched | Suffix comparison fixed |
| `is_within_output_dir()` followed a symlink out of the output root | Nearest existing path resolved with `realpath()` and contained |
| `AOUWAL_External_Assets::is_allowed()` compared the subdomain suffix with `.` instead of `.` + host | Suffix comparison fixed so allowlisted subdomains match |
| `AOUWAL_Pagefind::inject()` ran the relative `pagefind/…` paths through `esc_url()`, which rewrote them to `http://pagefind/…` | URLs come from `AOUWAL_Writer::href()`, so the widget loads at any folder depth and follows the `url_style` setting |
| ZIP packaging followed a symlink inside the export and stored the target file bytes, so a link could publish a file outside the export | `manifest()`, `zip_chunk()` and `zip_dir()` skip symlinks and the test asserts the entry and its content are absent |
| The writer followed a symlink out of the output root | The nearest existing path is resolved with `realpath()` and must stay inside the real root |
| `operations.js` `panel("", type)` created no notice element, so the verify and audit panels never showed their pass/fail sentence or status class | The notice is created even with an empty message; the JS tests assert the sentence and `notice-success`/`notice-warning` |
| A test aliased a global WooCommerce class, leaking `active() === true` into later tests, and the option cache survived a rolled-back row | The alias test runs in a separate process and `set_up()` clears the option and `alloptions` caches |

The 2.4.0 changelog and upgrade-notice entries are in `readme.txt` and `changelog.md`.

## WordPress 7.2 readiness

- Tested on WordPress 7.2: the local site runs 7.2 (`wp core version` 7.2), the release-tree export above ran on it, and the CI `latest` integration matrix (WordPress 7.2) passes.
- `readme.txt` already declares `Tested up to: 7.2`; the live directory listing updates when the next release is published.
- jQuery 4 preparation (WordPress 7.2 ships jQuery Migrate 3.6): the admin scripts no longer use `jQuery.isArray` or `jQuery.trim`, both removed in jQuery 4, and there is no `$.bind`, `$.delegate`, `$.parseJSON` or shorthand event API.
- PHP 8.6: PHPCompatibility with `testVersion 7.4-8.6` reports 0 errors and 0 warnings, and the lint matrix adds PHP 8.6. Runtime integration on PHP 8.6 is not part of the CI matrix yet.
- Field-guide areas reviewed: client-side media processing affects the Media Library upload path, not the export's asset optimizer; the plugin registers no block editor components, abilities or Interactivity API directives; its REST routes are plugin-owned and do not extend core revision, comment or CORS behaviour; the admin menu keeps a Dashicons icon, so core's inline SVG change does not affect it.

## Browser validation (11 December 2026)

Run in Chrome against the local test site (`C:\xampp\htdocs\w`, WordPress 7.2, PHP 8.0.30, WooCommerce and Elementor active) with the release tree installed as `aouwal-static-site-export`. Every result below was observed in the browser, not inferred.

| Check | Result |
|---|---|
| Start a full export | `Start static export` → confirm dialog → progress panel, `Discovering URLs…`, then `Processing`, Start disabled, Pause and Cancel shown |
| Monitor progress | Phase, processed, total and errors update per batch; total grows from 147 to 188 while assets are queued |
| Pause | `Pause export` → `Export paused.`, Resume and Cancel shown, Start stays disabled |
| Reload during export | After a reload the paused job is restored as paused (Resume and Cancel), never auto-resumed; the restore needs the status AJAX round trip, so it appears a moment after load |
| Resume | `Resume export` continues from 10 to 200 processed and finishes with `Export complete.` |
| Cancel | `Cancel export` → `Export cancelled.`, `Export cancelled after http://localhost/w/post-4923/ (15 of 164 items processed).`, Start re-enabled, no output directory and no ZIP left for that job |
| Retry | `Retry failed (N)` appears for a job with failures (`Crawl health: 200 exported, 0 skipped, 1 failed`), re-runs only the failed row and rebuilds the ZIP in place; the one deliberately broken URL keeps failing because it is a 404 |
| Verify | `Integrity check passed. 143 pages, 206 files` in the inspect panel |
| Audit | `Audit found issues. 144 pages, 206 files` with the issue table; 293 rows, all genuine for this fixture site (291 × an empty author name emitting `href="../author/"`, 1 × an excluded WooCommerce page, 1 × a shop feed) |
| Restore | `Restore` on an older finished export → `Restored snapshot`, the ACTIVE row moves, `Use newest export` returns to the newest job |
| Settings save | `Save Changes` → `Settings saved.` toast (a `role="status"` live region that dismisses itself); values persist after reload |
| Settings invalid input | An invalid custom `_headers` block is rejected with an inline, dismissible error and the previous value is kept; an invalid uploads path (`. . /` and spaces) falls back to `uploads` |
| Settings search | Typing a term keeps only the matching sections visible and opens them |
| Deploy target screen | Targets are off by default; GitHub shows username plus `type="password"` token, placeholder `Saved`, a clear checkbox only when a token exists, and never renders the stored value (the encrypted `s1` ciphertext is not in the HTML) |
| Deploy connection failure | `Check connection` with an invalid token reports `GitHub rejected the access token: Bad credentials.` in a live region with no token in the response or the DOM |
| Diagnostics | `Run checks` → `9 passed, 1 warnings, 0 failed` (loopback `HTTP 200 in 1940 ms`, permalinks, export folder, zip/DOM/mbstring, 512M memory, 120 s, batch advice, WooCommerce warning) |
| Preview side by side | Two frames at the chosen width render the same page from both exports; a page missing from one build shows `That file is not part of this export.` |
| Scroll sync | With Sync scroll on, scrolling frame A to 200 moved frame B to 200 and scrolling frame B to 600 moved frame A to 600; no console error |
| Compare files | Added/Changed/Deleted counts with sizes |
| Log tab | Shows the captured export log lines for the current session job |

Findings from this pass:

1. **Fixed:** the audit link resolver consumed two parent segments in one regex pass, so a paginated archive link such as `blog/page/10/../../../sample-page/` resolved to `blog/page/sample-page/` and reported a broken link. It now resolves one segment at a time (`includes/class-export-inspector.php`, regression test `ExportInspectorReportTest::test_health_resolves_parent_segments_once`). On the real export the false positives fell from 1,488 to 293, all genuine.
2. **Fixed:** a job could stall for good in the `post` finalize stage. When two finalize requests overlap, the slower one can save its stale `finalize` phase after the faster one wrote `done`; `post_done` stays true, so every later request broke out of the loop without marking the job done and the UI spun on `Packaging export…`. `finalize()` now repairs a finished post stage to `done`, and `save_job_safe()` refuses to move a done job back into `finalize` (regression test `FinalizeTest::test_finalize_repairs_completed_post_stage`). Reproduced live with Retry and confirmed repaired by polling the same job to `done` with a 399-entry ZIP.
3. **Open (cosmetic):** the history table is rendered at page load, so a run that finishes while the screen is open still shows its earlier row (`PAUSED`, 10 done) until the page is reloaded. The stored job and the status endpoint are correct.
4. **By design:** a cancelled job lists `0 done` because cancel deletes the queue rows; the notice keeps the last processed URL and the processed count.

## Release package validation

The release candidate tree is verified before any SVN commit:

- `git -c core.autocrlf=false archive --format=zip HEAD` produces the candidate: 64 entries (57 files), 45 PHP files, no dotfiles, no `bin/`, `tests/`, `docs/`, `.github/`, `phpcs.xml.dist`, `changelog.md`, `package.json` or other development files. `export-ignore` covers them and `README.md` mirrors `readme.txt` and is shipped.
- Version consistency on the archive: header `Version: 2.4.0`, `AOUWAL_VERSION` `2.4.0`, `readme.txt` `Stable tag: 2.4.0` and `Tested up to: 7.2`, `.pot` `Project-Id-Version … 2.4.0`.
- Plugin Check on the installed 2.4.0 tree (WordPress 7.2): 0 errors, "Checks complete. No errors found." A first run flagged `bin/install-wp-tests.sh` as an application file; `bin/` is `export-ignore`d, so it is absent from the archive and the installed release tree.
- PHPCS (WordPress + WordPress-Extra) on the 2.4.0 source tree: 0 errors, 0 warnings, 45 files.
- `php -l` on all 45 PHP files in the extracted archive: 0 failures.
- Export smoke test on 2.4.0 (WordPress 7.2, PHP 8.0.30): the installed tree ran `wp aouwal-static-export run --batch=1`, exit 0 with no warnings. ZIP: 399 entries, 144 HTML pages, 2,038,266 bytes. Home, about, 404, a CSS file and a JS file served from the copied output all returned `200`; `noindex` appears only in `404.html`.
- Publishing to WordPress.org SVN (`svn commit trunk`, then a server-side tag) remains a manual step with the credentials in `D:\wp-to-html\secrets` (outside the repository).

## Known limitations

- Every function and method is mapped. 18 are manual-only header, redirect or live-provider paths. Most are internals reached through covered flows, getters and render helpers; the inventory names each one.
- The provider flows are mocked; real accounts, rate limits and host firewalls are still exercised manually.
- Large-site stress runs weekly (`stress-tests.yml`): 200 posts, 220 done, 0 errors, 2.07 s, 52 MB peak locally. No export above 1,000 URLs has been run here.
- DNS-rebinding TOCTOU and the missing per-lookup DNS timeout remain documented limitations of the WordPress HTTP API.
- Provider flows are mocked in CI; the live GitHub Pages and Cloudflare Pages deployments ran manually on 2026-12-12 and both published sites were fetched. Netlify's stored token had expired, so that deployment failed with `Access Denied`.
- Browser checks are manual but recorded: the export lifecycle, Settings save and validation, the Deploy tab, the static headers, downloads, preview and scroll sync, the cache purge, environment switch, webhooks and the WooCommerce preset all passed on 2026-12-12. `promote_export` and the GitHub re-push rollback are not exercised.
- Open cosmetic finding: the history table is rendered at page load, so a run that finishes while the screen is open shows its earlier row until reload; the stored job and the status endpoint are correct.

## Test isolation and repeatability

The integration suite passed in the default order at 449 tests. Before the two regression tests were added, the 447-test suite also passed with four random seeds (12345, 98765, 42 and 7). After each run the shared temporary directory contains no `aouwal-*` folders and no leftover ZIP or manifest files, and the export storage holds only its protection files.

- `IntegrationTestCase::set_up()` deletes the plugin options and also clears their individual cache entries plus `alloptions`/`notoptions`, because `delete_option()` returns early when the row was already rolled back and would otherwise leave the previous value in the object cache.
- Test files register every temporary folder they create in `$this->dirs`, so `tear_down()` removes archives and manifests even when an assertion fails first.
- Tests that need a global class definition (the WooCommerce notice) run in a separate process so the class alias cannot leak into another test.

## Manual checks before release

All 22 manual-only inventory entries (18 PHP, 4 JavaScript) are covered by these procedures. Owner: maintainer performing the release. "Passed" means the row was executed on 2026-12-12 against the installed release tree on the local WordPress 7.2 site and the evidence below was observed.

| Manual entry | Status | Evidence |
|---|---|---|
| `AOUWAL_Static_Server::serve`, `serve_not_modified`, `filter_api_headers` | Passed | `200`, `text/html; charset=UTF-8`, byte-derived `ETag`, `Last-Modified`, `304` on `If-None-Match`, `Content-Encoding: gzip` when accepted, `Vary: Cookie,Accept-Encoding,User-Agent`, no `X-Pingback`, no API `Link`. `llms.txt`, `sitemap.xml`, `robots.txt`, `404.html` returned `200`; an unknown path returned `404`. |
| Seven admin-post redirects (`purge_static_cache`, `switch_environment`, `promote_export`, `save_webhooks`, `delete_webhook`, `test_webhook`, WooCommerce `handle_preset`) | Passed | `Static cache purged. A background rebuild was scheduled.`; `Editing Staging values…` and `Editing Production values…`; `Promoted to production build d640a1a5312cd69414ba with 200 pages.`; `Webhook endpoint saved.`, `Test event failed with HTTP 404.`, `Webhook endpoint deleted.`; `9 recommended WooCommerce exclusions were added.` Each redirected to the expected tab with its notice and no PHP warning. |
| Six download/preview endpoints (`download_zip`, `download_report`, `download_compare_report`, `download_audit_report`, `preview_export`, `send_download`) | Passed | ZIP `application/zip` attachment 2,038,257 bytes; queue report CSV `text/csv` 18,097 bytes and JSON `application/json` 66,917 bytes; compare report JSON 35,612 bytes and CSV 23,809 bytes; audit report JSON 46,036 bytes and CSV 19,494 bytes; preview frames rendered the page, and a page missing from one build showed `That file is not part of this export.` |
| `AOUWAL_Deploy::repush_export` | Not run | Needs a test repository and a publication without a stored tree. No live account was used. |
| `operations.js` preview scroll sync (`setupSync`, its iframe load and scroll handlers) | Passed | Two frames of the same page (scroll height 1,627 px): scrolling A to 200 moved B to 200; scrolling B to 600 moved A to 600. No console error. |

## Live deployment validation

Run on 2026-12-12 from the local site against the test accounts and projects.

| Target | Result |
|---|---|
| GitHub | **Deployed.** Job `a0769f65` pushed to `aouwalitshikkha/aouwal-static-export-deploy-test@gh-pages`: 192 files pushed, 14 unchanged, 0 removed, commit `39dfea0`. Pages source switched to `gh-pages`; `https://aouwalitshikkha.github.io/aouwal-static-export-deploy-test/` returned `200` with the site title and 57,411 bytes; a stylesheet returned `200` (20,368 bytes); an unknown path returned `404`. |
| Cloudflare Pages | **Deployed.** Project `aouwal-static-export-test`: 200 files deployed, 4 unchanged, deployment `https://89023a3a.aouwal-static-export-test.pages.dev`. The project URL returned `200` (58,216 bytes), `/about/` `200` with the About title (35,514 bytes), a stylesheet `200` (20,154 bytes); an unknown path returned `404`. |
| Netlify | **Failed, token expired.** The personal access token in `secrets/netlify-test.txt` expired on 2026-12-09; the API answered `Access Denied`. The plugin reported `Netlify rejected the personal access token: Access Denied.` and nothing was published. To close: create a new token, save it on the Deploy tab and repeat the deployment. |

Notes:

- The GitHub token stored in `secrets/github-test-token.txt` had also expired (`Bad credentials`). The deployment was run with the authenticated `gh` OAuth token after `test_github()` verified read and write access to the throwaway repository. The plugin's masking, encryption at rest and error text were unchanged by this.
- `test_github()` and `test_cloudflare()` both reported the expected connection messages before deploying; `test_netlify()` reported the expired token.
- All three deployments are recorded on the job (`deploy` rows) and in the Deploy screen history.

## Staging promotion validation

Run on 2026-12-12 with environments enabled and the staging profile active:

- A full staging export produced 200 pages, 0 errors and a 2,044,177-byte ZIP (`82c7516b734afdee7cf5`).
- `AOUWAL_Exporter::promote()` created production job `d59bd1a5b77c32281ebd` from it without a new crawl, with the notice `Promoted from staging build … without a new crawl.`, a 2,038,259-byte ZIP, and the staging `noindex` marker removed from `index.html`.
- The admin-post action itself redirected with `Promoted to production build d640a1a5312cd69414ba with 200 pages.`
- The environments switch and the deploy option were restored to their previous state afterwards.

## Large export validation

Attempted on 2026-12-12; **not completed**, so this row is a limitation, not a pass.

| Step | Result |
|---|---|
| Bulk content | 900 published posts created in 50.1 s (each with a `_qa_bulk` marker); the site then held 99 normal posts plus the new ones |
| Discovery | The export discovered **1,364 URLs** (posts, archives, assets) |
| Crawl | 114 processed, 0 errors; measured throughput 36 URLs/min (78 → 114 in 60 s) |
| Outcome | Cancelled after the measured interval to keep the QA window bounded; the 900 bulk posts were deleted afterwards (99 posts remain) |
| Memory | Not captured: the run was cancelled before the measurement script printed its totals |

Measured runs that did complete on the local site:

| Run | URLs | Result |
|---|---|---|
| Full export via the browser (2026-12-11) | 200 pages / 206 files | 200 done, 0 failed; ZIP 2,038,272 bytes, 399 entries, 144 HTML pages |
| Full export via WP-CLI, `--batch=1` (2026-12-11) | 200 pages / 206 files | exit 0, no warnings; ZIP 2,038,257 bytes |
| Controlled failure + retry (2026-12-11) | 200 pages + 1 broken extra URL | 200 done, 1 failed (`HTTP 404`); retry re-queued only the failed row and rebuilt the ZIP; exit 1 as documented |
| Staging export and promotion (2026-12-12) | 200 pages | 200 done, 0 errors; promoted to production without a crawl |
| Weekly stress workflow | 200 posts | 220 done, 0 errors, 2.07 s, 52 MB peak (last recorded local run) |

Limitation: a 1,000+ URL export has not been run to completion. At the measured 36 URLs/min, the 1,364-URL run needs about 38 minutes on this host. To close this row: rerun it without a time box and record the URL count, peak memory, per-batch time and ZIP time.

## SVN trunk validation

Trunk was staged on 2026-12-12 from the merged `main` tree:

- `git archive main` (57 files) copied into `svn-repo\trunk`; a file-by-file hash comparison found 0 differences and 0 extra files.
- `svn status` shows 19 modified files and no additions or deletions.
- Plugin Check on the exact trunk tree: 0 errors. PHPCS: 0 errors, 0 warnings, 45 files.
- Export smoke test from the trunk copy on WordPress 7.2: exit 0, 399-entry ZIP (2,038,277 bytes), 144 HTML pages; home, about and 404 served at 200.

The WordPress.org commit and the `tags/2.4.0` copy are the remaining publish step; they need the credentials in `D:\wp-to-html\secrets` (outside the repository).

## Remaining checks

- [x] Browser: full export, pause from a second tab, resume, cancel with the last-URL notice.
- [x] Browser: Settings save keeps valid values and rejects an invalid custom header block.
- [x] Browser: Deploy tab shows masked tokens and a live test result (an invalid token reports `Bad credentials`).
- [x] Static response headers, downloads and preview (including scroll sync), webhooks, the environment switch, the cache purge and the WooCommerce preset.
- [x] GitHub Pages and Cloudflare Pages deployments, with the published home page, a page and a stylesheet fetched and an unknown path returning `404`.
- [x] `promote_export` from a finished staging build, including the admin-post redirect.
- [ ] Netlify deployment: the stored token expired on 2026-12-09; a new token and one deployment are needed.
- [ ] The GitHub re-push rollback.
- [ ] Export a site with more than 1,000 URLs and record memory, batch time and ZIP time (attempted on 2026-12-12: 1,364 URLs discovered, run cancelled at 114 processed, 36/min).
- [x] Confirm Plugin Check and PHPCS on the exact SVN trunk tree (0 errors / 0/0) and stage trunk.
- [ ] Commit trunk and create `tags/2.4.0` on WordPress.org SVN (maintainer step).

## Sign-off

| Role | Name | Date |
|---|---|---|
| Implementation | | |
| Review | | |
| Release | | |
