# QA and regression testing

This directory tracks the test strategy, the function inventory and the coverage decisions for the plugin. The open work is split into `TASKS.md`.

## Test levels

| Level | Location | Needs WordPress | Runs in CI |
|---|---|---|---|
| Unit | `tests/unit` | No, WordPress functions are stubbed with Brain Monkey | Yes, PHP 7.4, 8.0, 8.2 and 8.4 |
| WordPress integration | `tests/integration` (planned) | Yes, official test library and MySQL | Planned |
| End-to-end export | `tests/e2e` (planned) | Yes, disposable site and loopback HTTP | Planned |
| Security regression | Phase 1 tests, unit and integration | Mixed | Planned |
| Large-site stress | Scheduled workflow (#108) | Yes | Planned |

## Running

```bash
composer install
composer test          # vendor/bin/phpunit
```

Unit tests do not require a database. They define `ABSPATH`, load the class under test and stub only the WordPress functions that class calls.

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

The remaining critical and high-risk functions are listed as `not tested` in the inventory and are scheduled in `TASKS.md`.

## Rules

- Tests must not call production sites, real deployment accounts or external services. Use WordPress mocks, local mock endpoints and fixtures.
- Failure paths are required: `WP_Error`, false and null returns, timeouts, HTTP 4xx/5xx, missing files, denied permissions and exhausted retries.
- Static-analysis suppressions need a reason. New findings are not silenced to make CI green.
- Fixtures are deterministic and cleaned up after each run.
