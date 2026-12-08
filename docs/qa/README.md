# QA and regression testing

This directory tracks the test strategy, the function inventory and the coverage decisions for the plugin. The suite is complete; `release-report.md` records the final matrix, totals and gaps.

## Test levels

| Level | Location | Needs WordPress | Runs in CI |
|---|---|---|---|
| Unit | `tests/unit` | No, WordPress functions are stubbed with Brain Monkey | Yes, PHP 7.4, 8.0, 8.2 and 8.4 |
| WordPress integration | `tests/integration` | Yes, official test library and MySQL | Yes, PHP 7.4/8.2 with WordPress 6.0/latest |
| End-to-end export | `tests/e2e` (planned) | Yes, disposable site and loopback HTTP | Planned |
| Security regression | Phase 1 tests, unit and integration | Mixed | Planned |
| Large-site stress | Scheduled workflow (#108) | Yes | Planned |

## Running

```bash
composer install
composer test          # vendor/bin/phpunit
```

Unit tests do not require a database. They define `ABSPATH`, load the class under test and stub only the WordPress functions that class calls.

Integration tests need the official WordPress test library and a disposable MySQL database:

```bash
bash bin/install-wp-tests.sh wordpress_test root '' 127.0.0.1 latest true
WP_TESTS_DIR=/tmp/wordpress-tests-lib composer test:integration
```

On Windows, run the installer from Git Bash, point `ABSPATH` in `wp-tests-config.php` at a Windows path, and set `WP_TESTS_DIR` to the same path before running PHPUnit.

## Function inventory

`docs/qa/function-inventory.md` lists every PHP function and method with its file, line, visibility, risk, status and the test that covers it.

```bash
composer inventory     # php tests/qa/generate-inventory.php
```

Regenerate it after adding, removing or materially changing a function. Update `tests/qa/coverage.json` with the status and test name for anything new that is covered. The generator overwrites the markdown file, so never edit it by hand.

Status values:

- `covered`: an automated test asserts the normal and important failure behavior.
- `covered (indirect)`: exercised through another public entry point.
- `partial`: some branches or failure paths are untested.
- `manual`: documented manual verification only.
- `not tested`: no test decision yet.

## Current baseline

The first unit slice covers:

- the outbound address policy, including IPv4-mapped IPv6, cloud metadata addresses and reserved ranges;
- `Retry-After` delta-seconds and HTTP-date parsing, including junk values that `strtotime()` would accept;
- crawl origin normalization;
- Generic REST endpoint validation for schemes, credentials and loopback hosts;
- the HTML minifier's protected blocks, comment policy and whitespace handling;
- the shared Pagefind bootstrap script.

The first integration slice covers:

- activation, both custom tables, the schema version and cron cleanup on deactivation;
- lock acquire, heartbeat, stale takeover and cross-job refusal;
- pause, resume, cancel and active-job deletion refusal;
- writer permalink mapping, relative links and gzip sidecars;
- export state rows, `get_many`, deletion and the baseline option;
- crawler retries, a redirect to a metadata address and the direct guard;
- writer and static request traversal boundaries;
- AJAX nonce and capability guards for status, start and delete-export;
- ZIP manifest, chunked packaging, verification and one-shot packing;
- HTML relative links, script protection, void elements, comment stripping and feed/API link removal;
- export state signature invalidation and the schema upgrade path.

Totals: 65 unit tests, 174 integration tests and 7 JS tests. The inventory reports 148 covered, 0 partial, and 562 not tested.

## Rules

- Tests must not call production sites, real deployment accounts or external services. Use WordPress mocks, local mock endpoints and fixtures.
- Failure paths are required: `WP_Error`, false and null returns, timeouts, HTTP 4xx/5xx, missing files, denied permissions and exhausted retries.
- Static-analysis suppressions need a reason. New findings are not silenced to make CI green.
- Fixtures are deterministic and cleaned up after each run.


