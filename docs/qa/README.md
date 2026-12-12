# QA and regression testing

This directory tracks the test strategy, the function inventory and the coverage decisions for the plugin. Automated checks run on every pull request through one workflow, `.github/workflows/qa.yml`. The detailed matrix, totals and remaining gaps live in `release-report.md`.

## Pull request gate

`.github/workflows/qa.yml` is the only workflow that runs for a pull request. It runs every QA job and ends with a single `QA gate` job that fails unless all of them succeed:

| Job | What it checks |
|---|---|
| `lint` | `php -l` on PHP 7.4, 8.2 and 8.4 |
| `phpcs` | WordPress and WordPress-Extra coding standards |
| `plugin-check` | WordPress.org Plugin Check |
| `unit` | PHPUnit unit suite on PHP 7.4, 8.0, 8.2 and 8.4 |
| `integration` | WordPress integration suite on WordPress 6.0/latest and PHP 7.4/8.2/8.4 with MySQL 8 (6.0 with 8.2/8.4 excluded, because WordPress 6.0 predates PHP 8.2 support) |
| `qa_docs` | Rebuilds the JavaScript AST inventory, runs Jest with Istanbul coverage, resolves every `tests/qa/coverage.json` reference against the real test files, requires named JavaScript functions and handlers to be executed, fails on an unknown class/method/test, an assertion-free test, a stale or duplicate coverage key, and fails when the inventory files are not committed |
| `javascript` | ESLint and Jest on Node 20 |
| `qa-gate` | Aggregates the jobs above; this is the only required status check |

The workflow also runs after pushes and on `merge_group`. Those runs only report results: the ruleset's required check gates pull request merges, and a direct push to `main` is not blocked by it.

`stress-tests.yml` is separate: it runs the synthetic large-site export weekly and on demand, not on pull requests.

### Enabling the required check

The rule is active on `main` (2026-12-08) as a repository ruleset named **`main QA gate`**:

- target: the default branch;
- enforcement: active;
- required status check: **`QA gate`** only, strict (the branch must be up to date);
- no bypass actors, so administrators are subject to it too;
- no other rules (direct pushes and force-push policy are unchanged).

A maintainer with admin rights can review or change it under **Settings > Rules > Rulesets > main QA gate**. Keep **Require status checks to pass before merging** on, keep exactly one check (`QA gate`), and keep **Require branches to be up to date before merging** on if the project uses a merge queue. Do not add the individual jobs as separate required checks; the gate already fails when any of them fails.

The same rule can be applied to `release/**` and `fix/**` when those branches are expected to merge into `main`.

Required status checks gate pull request merges. A direct push by a user with write access still bypasses the rule, so the release flow continues to verify the tree locally before pushing to `main`.

The equivalent ruleset payload, applied from an admin account:

```json
{
  "name": "main QA gate",
  "target": "branch",
  "enforcement": "active",
  "bypass_actors": [],
  "conditions": {
    "ref_name": {
      "include": ["~DEFAULT_BRANCH"],
      "exclude": []
    }
  },
  "rules": [
    {
      "type": "required_status_checks",
      "parameters": {
        "strict_required_status_checks_policy": true,
        "required_status_checks": [{ "context": "QA gate" }]
      }
    }
  ]
}
```

```bash
gh api --method POST repos/aouwalitshikkha/site-to-static/rulesets \
  --input main-ruleset.json
```

If the API call returns `403` or `404`, the account is not a repository admin. Use the ruleset UI instead; do not duplicate the same rule as classic branch protection.

## Test levels

| Level | Location | Needs WordPress | Runs in CI |
|---|---|---|---|
| Unit | `tests/unit` | No, WordPress functions are stubbed with Brain Monkey | Yes, PHP 7.4, 8.0, 8.2 and 8.4 |
| WordPress integration | `tests/integration` | Yes, official test library and MySQL | Yes, PHP 7.4/8.2/8.4 with WordPress 6.0/latest (6.0 with 8.2/8.4 excluded) |
| JavaScript | `tests/js` | No, jsdom and a mocked jQuery | Yes, Node 20 |
| Large-site stress | `tests/stress` | Yes | Weekly and on demand (`stress-tests.yml`), not on pull requests |
| End-to-end browser and real deploy | Manual | Yes | No, listed in the release report checklist |

Security behavior is asserted inside the unit and integration suites: address policy, outbound URL validation, path traversal, symlink containment, AJAX/REST authorization and secret redaction.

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

On Windows, run the installer from Git Bash, point `ABSPATH` in `wp-tests-config.php` at a Windows path, and set `WP_TESTS_DIR` to the same path before running PHPUnit. Two symlink tests skip on hosts that cannot create symlinks; they run on the Ubuntu CI runners.

JavaScript checks need Node 20:

```bash
npm ci
npx eslint admin/assets assets tests/js --max-warnings=0
npx jest
```

## Function inventory

`docs/qa/function-inventory.md` lists every PHP function and method with its file, line, visibility, risk, status and the test that covers it.

`docs/qa/backlog.md` mapped the `not tested` entries into feature groups, with priority, risk counts and a note when a protected helper was reached through an already-covered public flow. `docs/qa/backlog.csv` holds the same mapping for tooling. Every entry is now closed: the group list is empty, 692 entries are covered by an automated test and 18 are manual browser or live-provider checks listed in `release-report.md`.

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

A `not tested` function is not necessarily unexercised: the inventory only marks a function when a test names it. Many entries are internals reached through covered flows, getters, constructors and render helpers. New coverage work should start with the destructive and security-sensitive paths named in `release-report.md`, not with the raw count.

## Current baseline

Totals at the latest QA commit: 65 unit tests, 447 WordPress integration tests and 80 JavaScript tests. The inventory reports 937 entries (710 PHP, 227 JavaScript): 915 covered (510 PHP direct, 182 PHP indirect, 137 JavaScript direct, 86 JavaScript indirect), 0 partial, 22 manual and 0 not tested. Every reference is resolved against the real test files by the `qa_docs` job, so a mapped test that no longer exists fails the gate.

The suites cover, among other areas:

- activation, both custom tables, schema upgrade and cron cleanup;
- export lock, pause/resume/cancel, retry, restore, promote and delete-all;
- discovery tasks, chunk parity, pagination and every URL rule type;
- crawler retries, size cap, conditional GET and the SSRF guard;
- writer paths, symlinks, gzip sidecars and the uploads rewrite;
- HTML rewriting, comment/feed/API stripping and the minifier;
- sitemap splitting, generated root files, `llms.txt` and 404 handling;
- Static mode ETags, gzip variants, TTL, purge and the bypass list;
- Pagefind, redirects, custom headers, `.htaccess` and nginx rules;
- REST, webhooks, GitHub, Cloudflare Pages and Netlify deployments;
- every AJAX action and REST route for nonce and capability;
- settings sanitization, diagnostics, secrets and publication history;
- the full start, batch and finalize pipeline in both full and changed mode.

`release-report.md` records the environment matrix, the findings fixed during QA, the known limitations and the manual checks required before a release.

## Rules

- Tests must not call production sites, real deployment accounts or external services. Use WordPress mocks, local mock endpoints and fixtures.
- Failure paths are required: `WP_Error`, false and null returns, timeouts, HTTP 4xx/5xx, missing files, denied permissions and exhausted retries.
- Static-analysis suppressions need a reason. New findings are not silenced to make CI green.
- Fixtures are deterministic and cleaned up after each run.
