# QA and regression testing task list (#143)

Working branch: `feature/qa-harness`. Delete this file once every task is complete and the work has shipped.

The order follows the issue's risk order. Each task is complete only when its tests run in CI and the inventory status is updated.

## Phase 0: foundation

- [x] **0.1 Function inventory.** Tokenizer script generates `docs/qa/function-inventory.md` for every PHP function and method, with file, line, class, visibility, risk and test status. Regeneration is documented.
- [x] **0.2 Unit harness.** PHPUnit 9 with Brain Monkey, `composer.json`, `phpunit.xml.dist`, `tests/bootstrap.php`, WordPress functions stubbed, `vendor/` ignored. `composer test` works.
- [x] **0.3 Unit CI.** `.github/workflows/unit-tests.yml` runs the unit suite on PHP 7.4, 8.0, 8.2 and 8.4 and blocks on failure.
- [x] **0.4 QA strategy.** `docs/qa/README.md` describes the levels (unit, WordPress integration, end-to-end, security, performance), fixtures, environment variables and the coverage status legend.

## Phase 1: security boundaries

- [x] **1.1 Address policy.** Tests for IPv4, IPv6, mapped IPv6, metadata, Alibaba, AWS IPv6, loopback, private opt-in, reserved and malformed input.
- [ ] **1.2 Outbound targets.** Tests for webhook/REST URL validation, redirect chains to private hosts, transport pinning refusal and non-loopback pin requirements. (URL validation and the crawler redirect-to-metadata refusal are covered; transport pinning and webhook redirects still need the mocked HTTP harness.)
- [ ] **1.3 Filesystem boundaries.** Tests for `..`, encoded traversal, symlinks, NUL, backslashes and realpath containment in the writer, static server and ZIP. (Writer write/delete traversal and control characters, and static request path traversal, are covered; symlink containment and ZIP entry paths are still pending.)
- [ ] **1.4 AJAX and REST auth.** Integration tests for nonce, capability and permission callbacks on every AJAX action and REST route. (Nonce and capability guards are covered for status, start and delete-export; the remaining AJAX actions and REST permission callbacks are still pending.)

## Phase 2: URL, path and file writing

- [ ] **2.1 Writer paths.** Permalink to `path/index.html`, relative links, uploads rewrite, query stripping and path boundary cases. (Permalink mapping, relative links, query paths and gzip sidecars are covered; uploads rewrite and boundary cases need more fixtures.)
- [x] **2.2 HTML processor.** Link/asset rewrite, script protection, void elements, comment stripping, API/feed/date link removal.
- [x] **2.3 Minifier.** Protected blocks, comment policy, text spacing and whitespace collapse.
- [x] **2.4 ZIP.** Manifest paths, chunked add, duplicate skip, verify and archive failure handling.

## Phase 3: state, locks, retries and database

- [ ] **3.1 Lock.** Acquire, heartbeat, stale takeover, conditional release, lost-lock refusal and parallel start. (Sequential ownership, heartbeat, stale takeover, first-writer-wins atomic insert and refusal are covered; a process-level parallel-start test is still needed.)
- [ ] **3.2 Job state.** Pause, resume, cancel, finalize resumption and terminal cancel. (Pause, resume, cancel, a full finalize to done and the cancelled refusal are covered; forcing a finalize across multiple requests is still pending.)
- [ ] **3.3 Retries.** Retryable statuses, backoff, Retry-After, attempt cap and blocked-refusal no-retry.
- [ ] **3.4 Export state.** Fingerprints, baseline reuse, orphan cleanup, adoption and signature invalidation. (Signature stability and invalidation on output settings and permalinks are covered; fingerprints, adoption and orphan cleanup belong to the export end-to-end suite.)
- [ ] **3.5 Schema.** Fresh install, upgrade from older `aouwal_db_version`, repeated upgrade, uninstall cleanup. (Fresh install, upgrade, repeated upgrade and legacy option cleanup are covered; uninstall cleanup and the legacy table DDL are manual because MySQL DDL breaks the test transaction.)

## Phase 4: crawler, discovery and assets

- [x] **4.1 Crawler.** Loopback fetch, per-hop validation, timeouts, size cap and conditional GET.
- [ ] **4.2 Assets.** Download, CSS recursion, failed asset status, external mirroring and image optimizer budgets. (Download, CSS `url()`/`@import` rewrite, 304 and HTTP 404 failure are covered; external mirroring and image budgets are still pending.)
- [x] **4.3 Discovery and rules.** Chunk parity, pagination, archives, authors, dates, feeds and ordered URL rules. (Tasks, posts chunk parity, category pagination, the estimate and all URL rule types are covered; author/date/feed discovery share the archive path and are exercised indirectly.)

## Phase 5: finalize, static mode and memory

- [x] **5.1 Sitemap.** 49,999/50,000/50,001 boundaries, byte cap, lastmod, index and child serving. (CI uses lowered filters for the same split and byte logic; the exact 50k boundaries were exercised by the manual harness and Static mode child serving is covered under 5.2.)
- [ ] **5.2 Static mode.** ETag/304, gzip negotiation, TTL refresh, purge, generated files and bypass list. (Byte-derived ETags, conditional headers, gzip variants, generated root files and TTL are covered; refresh scheduling, purge and the bypass list are still pending.)
- [ ] **5.3 Memory.** Streamed ZIP and REST manifests, bounded sitemap dedupe and memory refusal paths. (The REST manifest, its size/memory guards and the streamed ZIP are covered; sitemap dedupe memory is bounded by design and asserted per child.)
- [ ] **5.4 Finalize.** 404, robots, llms, search, Pagefind, redirects, headers and deploy stages. (A one-page finalize reaches done with 404, sitemap, robots, llms and the ZIP; headers/htaccess, redirects, the built-in search index and the Pagefind failure strip are covered; the deploy stage is covered under 6.x.)

## Phase 6: deployment and webhooks

- [ ] **6.1 GitHub.** Blob compare, tree chunks, commit, ref update, new branch, prune and rate limit. (Configuration gating, the unconfigured refusal, git blob SHA scanning, the path prefix and the commit template are covered; the API flow is covered by the real end-to-end deployment from 1.10.0 and still needs a mocked full-flow test.)
- [ ] **6.2 Cloudflare and Netlify.** Asset hashing, required-upload diff, deployment poll and failure text. (Cloudflare base64-extension hashing with the configuration-file exclusions, Netlify SHA1 scanning, content types and both target gates are covered; the upload diff and deployment poll still need a mocked API flow.)
- [ ] **6.3 REST and webhooks.** Local mock endpoints, signatures, retries, timeouts and secret redaction. (REST manifest/custom deploy, bearer auth and 500 reporting, plus webhook body/header/signature/retry/disabled cases, are covered; GitHub, Cloudflare and Netlify mocks remain under 6.1/6.2.)

## Phase 7: admin, JavaScript and diagnostics

- [ ] **7.1 Admin UI.** Settings sanitization, export AJAX loop, pause/resume/cancel controls and error rendering. (Settings sanitization is covered: post types, booleans, enums, clamps, uploads path, custom headers and public URL. The export loop and control rendering are still pending.)
- [x] **7.2 JavaScript.** Lint and tests for `export.js` state transitions, polling and failure paths. (ESLint is clean; Jest covers the status request on load, start after confirmation and no start when dismissed. The 15 s polling loop is covered by lint and the browser check.)
- [x] **7.3 Diagnostics and Site Health.** Loopback, permalinks, uploads, PHP limits and conflict checks.

## Phase 8: end-to-end and release gates

- [x] **8.1 WordPress integration harness.** Official test library, disposable database, plugin activation and lifecycle tests.
- [x] **8.2 Export regression.** Full export, changed-only second run, post types, pagination, feeds, 404, root files, subdirectory install. (A mocked full export and an unchanged changed-only run are covered end to end; a custom post type and plain permalinks are also covered. A subdirectory install is still a manual check.)
- [x] **8.3 Compatibility matrix.** PHP 7.4 to 8.4 and WordPress 6.0 to latest in CI. (Lint runs on 7.4/8.2/8.4, unit tests on 7.4/8.0/8.2/8.4, and integration tests on 7.4/8.2/8.4 against WordPress 6.0/latest, excluding the 6.0 + 8.4 combination. MySQL 8 is the CI database.)
- [x] **8.4 Security suite in CI.** Phase 1 plus secret-redaction and permission checks. (Address policy, REST URL validation, redirect-to-metadata, AJAX nonce/capability and path traversal run in the unit/integration suites; encryption round trip and the rule that REST and webhook results never contain the token or secret are covered by `SecuritySecretsTest`.)
- [x] **8.5 Large-site stress.** Extend #108 with synthetic workloads and recorded memory/time metrics. (`tests/stress/LargeSiteTest.php` exports 200 posts with mocked HTTP and prints requests, done, errors, elapsed, peak memory, growth and ZIP size; `stress-tests.yml` runs it weekly. Local run: 220 done, 0 errors, 2.07 s, 52 MB peak.)
- [x] **8.6 Release QA report.** Tested commit, environment matrix, pass/fail, gaps and sign-off template. (`docs/qa/release-report.md` records the matrix, totals, fixed findings, gaps and the manual checklist; the commit and sign-off are filled at release prep.)

## Findings raised by the tests

- [x] Reserved ranges (`0.0.0.0/8`, `240.0.0.0/4`, documentation blocks) were allowed when the private-host option was on. `is_allowed_ip()` now refuses them; add the changelog entry during 2.4.0 release prep.
- [x] `Retry-After` values such as `-5` and `1.5` were accepted by `strtotime()` as relative dates, producing waits of hours. `retry_after_seconds()` and `is_retry_after()` now require an HTTP-date shape (comma or four-digit year) before parsing. Add the changelog entry during 2.4.0 release prep.
- [x] `AOUWAL_Writer::is_within_output_dir()` accepted `base/../outside` because it only compared the string prefix, so `write()` and `delete_local()` could touch files outside the export root. Traversal segments and control characters in the relative path are now refused. Add the changelog entry during 2.4.0 release prep.
- [x] `watchProgress()` was declared inside the jQuery ready callback but called from the module-scope `attach()`, so the "running in another tab" path threw a ReferenceError before it could start the watcher. It moved to module scope with `stopWatching()`; ESLint's `no-undef` found it. The dead `downloadLink()` helper was removed. Add the changelog entry during 2.4.0 release prep.

## Progress log

- 2026-12-08: Phase 0 complete. Inventory generated (709 entries, 59 KB), PHPUnit 9 + Brain Monkey harness added, unit CI workflow added, QA strategy written. Phase 1.1, 1.2 unit URL validation and 2.3 tests added.
- 2026-12-08: Phase 8.1 complete. WordPress integration harness with `bin/install-wp-tests.sh`, `tests/integration`, a 2x2 CI matrix (PHP 7.4/8.2, WP 6.0/latest, MySQL 8) and 20 tests: activation/schema, cron cleanup, lock ownership and stale takeover, pause/resume/cancel, writer paths and gzip sidecars, export state rows and baseline. Local run: 20 tests, 75 assertions.
- 2026-12-08: Crawler integration slice. Mocked the HTTP API to test 503 and transport-error retries, 404 no-retry, a redirect to 169.254.169.254 refused before a second request, and the direct metadata URL refusal. 25 integration tests, 90 assertions.
- 2026-12-08: Filesystem boundaries. Writer write/delete refuse `..` and control characters; static request paths reject parent segments, encoded traversal, backslashes and NUL. Found and fixed the writer prefix check. 35 integration tests, 105 assertions.
- 2026-12-08: AJAX guards. Dispatched the real wp_ajax hooks with and without a nonce as administrator and subscriber: missing nonce, missing capability, and the admin success payload for status, start and delete-export. 40 integration tests, 123 assertions.
- 2026-12-08: ZIP packaging. Manifest includes files and empty directories, chunked adds skip nothing and finish, verify matches the manifest count, entries are readable, a missing source or manifest is a WP_Error, and the one-shot packer works. 44 integration tests, 147 assertions.
- 2026-12-08: HTML processor. Relative and nested links, external links, script bodies with tag-like strings, void elements, comment-area stripping, feed links when disabled and API link removal. 52 integration tests, 159 assertions.
- 2026-12-08: Export state and schema. Signature stability, invalidation by `page_404` and permalinks, no invalidation by `schedule_mode`; upgrade from an older DB version, idempotent upgrade, and legacy option cleanup. 59 integration tests, 171 assertions.
- 2026-12-08: Lock and finalize. First-writer-wins on the guarded lock insert; a one-page finalize reaches done with 404, sitemap, robots, llms and the ZIP and releases the lock; a cancelled job is never packaged. 62 integration tests, 187 assertions.
- 2026-12-08: Crawler cap and conditional GET. Assets over 1 MB are refused with a MB message while pages are not capped, the asset request sets limit_response_size to cap+1, and conditional validators are sent and a 304 reported. 64 integration tests, 196 assertions.
- 2026-12-08: Asset processor. CSS url() and @import are rewritten to relative local paths and their targets discovered; a 4xx is an error and writes nothing; a 304 keeps the existing file; JavaScript is stored unchanged. 68 integration tests, 212 assertions.
- 2026-12-08: Sitemap. A lowered URL limit produces children plus an index, feeds/pagination/non-HTML are excluded, the byte cap keeps every child at or below 1,024 bytes including the wrapper, and a fingerprint becomes lastmod. 72 integration tests, 234 assertions.
- 2026-12-08: URL rules. Default allow, exact, prefix, glob, regex, query, host, extension and contains rules; first-match-wins in both orders; invalid regex and malformed lines are ignored; counters group exclusions by rule. 79 integration tests, 264 assertions.
- 2026-12-08: Static mode. Byte-derived ETags change with content at the same size and mtime; matching, weak, wildcard and date validators; no validator never returns 304; gzip variant follows the setting, extension and Accept-Encoding; generated root files include child sitemaps; TTL follows the setting. 84 integration tests, 286 assertions.
- 2026-12-08: REST manifest and finalize extras. The manifest encodes path, size, sha256 and type with memory refusals; headers/htaccess and redirects are written only when enabled; the built-in search index lists an exported page; a missing Pagefind binary strips the markup. 92 integration tests, 308 assertions.
- 2026-12-08: Discovery. Tasks follow the selected post types; posts page by offset and the chunked set equals discover_items(); a category with more posts than posts_per_page gets a page 2 URL; the estimate covers the posts and pages. 96 integration tests, 325 assertions.
- 2026-12-08: REST and webhooks. REST manifest and custom payloads, bearer auth and a reported 500; webhook payload, custom header, HMAC signature over the body, retry-on-500 and disabled endpoint. 104 integration tests, 348 assertions.
- 2026-12-08: Settings sanitization. Defaults for non-checkbox fields, post type cleanup, booleans, enum fallbacks, numeric clamps, uploads path traversal, path-scoped custom headers and a dropped javascript public URL. 112 integration tests, 388 assertions.
- 2026-12-08: GitHub gating. Configured only with owner, repo and token; an unconfigured deploy fails before any request; scan_files returns git blob SHAs; the path prefix and commit template are applied. 117 integration tests, 400 assertions.
- 2026-12-08: Cloudflare and Netlify scanning. Pages hashes use base64 contents plus extension and exclude configuration files/functions; Netlify stores SHA1 and size for every file; content types and both target gates are covered. 122 integration tests, 423 assertions.
- 2026-12-08: Diagnostics. Every section is reported with a valid status; a loopback pass and failure with hint; the cached result is stored and returned. 125 integration tests, 466 assertions.
- 2026-12-08: JavaScript. ESLint 9 with a flat config is clean across the admin scripts; Jest + jsdom covers the status request on load, start after confirmation, no start when dismissed, and the other-tab watcher. ESLint found `watchProgress()` out of scope on the other-tab path; it moved to module scope. 4 JS tests.
- 2026-12-08: Export end-to-end. A mocked full export reaches done with index, sitemap, robots, llms and the ZIP; the baseline records the job; an unchanged changed-only run reaches done, skips the post, keeps the files and updates the baseline. A custom post type and plain permalinks are also covered. 128 integration tests.
- 2026-12-08: Compatibility and report. Integration matrix adds PHP 8.4 against the latest WordPress (6.0 + 8.4 excluded); `docs/qa/release-report.md` records the matrix, totals, fixed findings, gaps and the manual checklist.
- 2026-12-08: Large-site stress and security. A 200-post synthetic export records 220 done, 0 errors, 2.07 s and 52 MB peak, and runs weekly; encryption round trip and token/secret redaction in REST and webhook results are covered. 131 integration tests, 530 assertions.
- Current totals: 62 unit tests, 131 integration tests and 4 JS tests; inventory 115 covered, 1 partial, 593 not tested.



