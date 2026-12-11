# Release QA report

Template and current state for the QA branch. Copy this file into the release notes and fill the commit and date at release prep.

## Scope

| Item | Value |
|---|---|
| Branch | `feature/qa-harness` |
| Plugin version | 2.3.0 plus the QA fixes listed below |
| Report date | 2026-12-10 |
| Tested commit | `0ab5082` (PR head at the latest green QA run); replace with the release candidate SHA at release prep |
| Latest QA run | [#48567636294](https://github.com/aouwalitshikkha/site-to-static/actions/runs/48567636294), 16/16 jobs successful. Later documentation-only commits do not change the tested code. |
| Merge status | Not merged; `main` stays at 2.3.0 until approval |

## Environment matrix

| Environment | Versions | Status |
|---|---|---|
| PHP lint | 7.4, 8.2, 8.4 (CI), 8.0 local | Run in CI and locally |
| PHPCS | WordPress + WordPress-Extra | 0 errors / 0 warnings |
| Plugin Check | Current wp.org checks | 0 errors / 0 warnings |
| Unit tests | PHP 7.4, 8.0, 8.2, 8.4 | Run in CI |
| Integration tests | PHP 7.4, 8.2, 8.4; WordPress 6.0 and latest; MySQL 8 | Run in CI (6.0 with 8.2/8.4 excluded, because WordPress 6.0 predates PHP 8.2) |
| JavaScript | Node 20; ESLint 9; Jest + jsdom | Run in CI |
| Browser | Chrome on `localhost/w` | Manual checks recorded below |
| Deployments | Mocked HTTP for REST, webhooks, GitHub, Cloudflare Pages and Netlify | Provider flows run against mock endpoints, not live accounts |
| Pull request gate | `.github/workflows/qa.yml` | One `QA gate` status check aggregates lint, PHPCS, Plugin Check, unit, integration and JavaScript; required by the `main QA gate` ruleset since 2026-12-08 |

## Pull request gate

All CI jobs live in one workflow so the repository needs exactly one required status check:

- Workflow: `.github/workflows/qa.yml`.
- Required check name: **`QA gate`**.
- The gate fails when any of `lint`, `phpcs`, `plugin-check`, `unit`, `integration` or `javascript` is not successful.
- The workflow also runs on `push` and `merge_group`; the weekly stress workflow stays separate.

Branch protection is repository state and cannot be committed. The rule is active on `main` as the `main QA gate` ruleset with no bypass actors: required status check `QA gate`, strict (up to date). Direct pushes by write-access users still bypass required checks, so release verification stays local before a push. The exact settings are in `docs/qa/README.md`.

## Automated tests

| Suite | Tests | Assertions |
|---|---|---|
| Unit | 65 | 95 |
| WordPress integration | 444 | 2490 |
| JavaScript | 14 | n/a |

The function inventory lists 710 functions and methods: 692 covered (510 direct, 182 indirect), 0 partial, 18 manual and 0 not tested. The inventory file is `docs/qa/function-inventory.md`. The generator resolves every coverage reference against the test files and exits non-zero on an unknown class or method, an assertion-free test, a class-only reference for a critical method, or a stale coverage key; the `qa_docs` job also fails when the committed inventory is out of date.

## Covered workflows

- Activation, both custom tables, schema upgrade, legacy option cleanup and cron cleanup.
- Export lock, pause/resume/cancel, finalize to done, cancelled refusal and changed-only baseline reuse.
- Discovery tasks, chunk parity, category pagination and ordered URL rules.
- Crawler retries, asset size cap, conditional GET and a redirect to a metadata address refused.
- Asset download, CSS rewrite, 404 failure and 304 keep.
- Writer paths, traversal refusal, gzip sidecars, ZIP manifest and verification, and a symlink inside the export left out of the manifest and the archive.
- Shipped JavaScript encoding guard (mojibake and BOM), export inspector preview containment (traversal, absolute paths, NUL and symlinks), plus CLI pre-flight, success, page-failure, cancellation and ZIP-packaging-failure exit codes and redirect text/rule normalization.
- Admin operations restore/latest, verify, audit, compare and deploy rollback, plus Cloudflare, Apache and nginx redirect output including wildcards.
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

Each needs a 2.4.0 changelog and upgrade-notice entry at release prep.

## Gaps and known limitations

- Every function and method is mapped. 18 are manual-only header, redirect or live-provider paths. Most are internals reached through covered flows, getters and render helpers; the inventory names each one.
- The provider flows are mocked; real accounts, rate limits and host firewalls are still exercised manually.
- Large-site stress runs weekly (`stress-tests.yml`): 200 posts, 220 done, 0 errors, 2.07 s, 52 MB peak locally.
- DNS-rebinding TOCTOU and the missing per-lookup DNS timeout remain documented limitations of the WordPress HTTP API.
- Real deployment accounts, host firewalls and provider rate limits are not exercised in CI.
- Browser checks are manual: Export start/pause/resume/cancel, Settings save and the Deploy tab.

## Manual checks before release

- [ ] Browser: full export, pause from a second tab, resume, cancel with the last-URL notice.
- [ ] Browser: Settings save keeps valid values and rejects an invalid custom header block.
- [ ] Browser: Deploy tab shows masked tokens and a live test result.
- [ ] Browser: every admin-post action redirects as intended (purge static cache, environment switch, promote, webhook save/delete/test, WooCommerce preset) and every download streams with the right content type (ZIP, per-URL report, compare report, audit report, preview).
- [ ] GitHub re-push fallback rollback (a publication recorded without a stored tree) against a live repository.
- [ ] Real deployment to the test GitHub, Cloudflare Pages and Netlify projects.
- [ ] Export a site with more than 1,000 URLs and record memory, batch time and ZIP time.
- [ ] Confirm Plugin Check and PHPCS on the exact SVN trunk tree.

## Sign-off

| Role | Name | Date |
|---|---|---|
| Implementation | | |
| Review | | |
| Release | | |
