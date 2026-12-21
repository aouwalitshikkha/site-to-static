# Function, method and handler inventory

Generated from the plugin PHP and JavaScript sources by `php tests/qa/generate-inventory.php`. Do not edit by hand. Regenerate after adding, removing or materially changing a function or handler, then update `tests/qa/coverage.json`.

Status values: `covered` (a named test method asserts the behavior directly), `covered (indirect)` (the behavior is executed by a named test method that asserts the surrounding flow), `partial` (some branches or failure paths are untested), `manual` (documented manual check only), `not tested`.

Every reference is resolved at generation time. PHP: the test class must exist, a `Class::method` reference must name an existing test method, and that method must contain an assertion. JavaScript: the inventory comes from an AST parse (`tests/qa/js-inventory.js`), the reference must name an existing `it()` in a `tests/js` file, that block must contain an `expect()`, and every named function or handler must also be executed in the Istanbul coverage run. Anonymous callbacks inherit their nearest named parent. Every covered entry must name a specific test; a class or file name alone is not enough. A failed resolution fails the inventory check, and duplicate coverage keys are rejected.

## Summary

| Metric | Count |
|---|---|
| Functions and methods | 747 |
| Covered, direct | 529 |
| Covered, indirect | 191 |
| Partial | 0 |
| Manual only | 27 |
| Not tested | 0 |
| Critical | 400 |
| High | 195 |
| Medium | 104 |
| Low | 48 |
| JavaScript functions and handlers | 267 |
| JavaScript covered, direct | 157 |
| JavaScript covered, indirect | 106 |
| JavaScript manual only | 4 |
| JavaScript not tested | 0 |

## Reference validation

| Metric | Count |
|---|---|
| PHP test classes found | 95 |
| JavaScript test files found | 8 |
| Coverage entries declared | 907 |
| Unresolved references | 0 |
| Result | PASS |

## Entries

### admin/class-admin-operations.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Admin_Operations::init` | 20 | public static | high | covered | AdminShellTest::test_operations |
| `AOUWAL_Admin_Operations::assets` | 43 | public static | high | covered | AdminShellTest::test_operations |
| `AOUWAL_Admin_Operations::ajax_restore` | 111 | public static | critical | covered | AdminOperationsTest::test_restore |
| `AOUWAL_Admin_Operations::ajax_verify` | 152 | public static | critical | covered | AdminOperationsTest::test_verify |
| `AOUWAL_Admin_Operations::ajax_audit` | 177 | public static | critical | covered | AdminOperationsTest::test_audit |
| `AOUWAL_Admin_Operations::ajax_compare` | 202 | public static | critical | covered | AdminOperationsTest::test_compare |
| `AOUWAL_Admin_Operations::ajax_pages` | 228 | public static | critical | covered | AjaxOperationsTest::test_pages |
| `AOUWAL_Admin_Operations::ajax_deploy_rollback` | 246 | public static | critical | covered | AdminOperationsTest::test_rollback |
| `AOUWAL_Admin_Operations::ajax_delete_export` | 272 | public static | critical | covered | AjaxGuardTest::test_delete_export_requires_capability |
| `AOUWAL_Admin_Operations::ajax_delete_old` | 307 | public static | critical | covered | AjaxOperationsTest::test_delete_old |
| `AOUWAL_Admin_Operations::preview_export` | 329 | public static | high | manual | Browser: streams the preview file with headers and exits |
| `AOUWAL_Admin_Operations::run_diagnostics` | 377 | public static | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin_Operations::download_report` | 403 | public static | high | manual | Browser: streams the report with headers and exits |
| `AOUWAL_Admin_Operations::download_compare_report` | 425 | public static | high | manual | Browser: streams the report with headers and exits |
| `AOUWAL_Admin_Operations::download_audit_report` | 453 | public static | high | manual | Browser: streams the report with headers and exits |
| `AOUWAL_Admin_Operations::send_download` | 483 | protected static | high | manual | Browser: sends download headers and exits |

### admin/class-admin.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Admin::__construct` | 25 | public | high | covered | AdminShellTest::test_construct |
| `AOUWAL_Admin::menu` | 65 | public | high | covered | AdminShellTest::test_menu |
| `AOUWAL_Admin::register_settings` | 82 | public | high | covered | AdminShellTest::test_register_settings |
| `AOUWAL_Admin::assets` | 120 | public | high | covered | AdminShellTest::test_assets |
| `AOUWAL_Admin::render` | 263 | public | high | covered | AdminShellTest::test_render |
| `AOUWAL_Admin::status_pill` | 443 | protected | high | covered | AdminShellTest::test_status_pill |
| `AOUWAL_Admin::ajax_start` | 497 | public | critical | covered | AjaxGuardTest::test_start_requires_capability |
| `AOUWAL_Admin::ajax_batch` | 515 | public | critical | covered | AdminExportFlowTest::test_ajax_export_loop |
| `AOUWAL_Admin::ajax_finalize` | 536 | public | critical | covered | AdminExportFlowTest::test_ajax_export_loop |
| `AOUWAL_Admin::ajax_pause` | 556 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::ajax_resume` | 579 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::ajax_cancel` | 602 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::ajax_status` | 625 | public | critical | covered | AjaxGuardTest::test_status_works_for_admin |
| `AOUWAL_Admin::ajax_retry` | 640 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::posted_deploy_values` | 666 | protected | high | covered | AdminShellTest::test_posted_deploy_values |
| `AOUWAL_Admin::ajax_deploy_github_account` | 687 | public | critical | covered | AdminDeployAccountTest::test_github_account_action |
| `AOUWAL_Admin::ajax_deploy_cloudflare_account` | 717 | public | critical | covered | AdminDeployAccountTest::test_cloudflare_account_action |
| `AOUWAL_Admin::ajax_deploy_netlify_account` | 744 | public | critical | covered | AdminDeployAccountTest::test_netlify_account_action |
| `AOUWAL_Admin::ajax_deploy_test` | 774 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::ajax_deploy_run` | 817 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::ajax_deploy_progress` | 872 | public | critical | covered (indirect) | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::purge_static_cache` | 895 | public | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin::ajax_test_url_rules` | 919 | public | critical | covered | AjaxGuardTest::test_every_ajax_action_requires_capability |
| `AOUWAL_Admin::switch_environment` | 962 | public | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin::promote_export` | 999 | public | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin::save_webhooks` | 1044 | public | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin::delete_webhook` | 1105 | public | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin::test_webhook` | 1139 | public | high | manual | Browser: admin-post form redirects and exits |
| `AOUWAL_Admin::download_zip` | 1183 | public | high | manual | Browser: streams the ZIP with headers and exits |

### admin/class-multisite-admin.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Multisite_Admin::__construct` | 28 | public | low | manual | Manual multisite browser check: network admin screen loads with hooks registered (requires WordPress Multisite) |
| `AOUWAL_Multisite_Admin::menu` | 43 | public | low | manual | Manual multisite browser check: Static Export appears under Network Admin |
| `AOUWAL_Multisite_Admin::assets` | 61 | public | low | manual | Manual multisite browser check: admin.css and multisite.js load on the network screen |
| `AOUWAL_Multisite_Admin::render` | 112 | public | low | manual | Manual multisite browser check: network sites table and network export card render |
| `AOUWAL_Multisite_Admin::ajax_site_start` | 124 | public | critical | manual | Manual multisite browser check: Export this site starts a job after the inline manage_options check |
| `AOUWAL_Multisite_Admin::ajax_site_step` | 171 | public | critical | manual | Manual multisite browser check: site export progress advances through AJAX steps |
| `AOUWAL_Multisite_Admin::ajax_network_start` | 213 | public | critical | manual | Manual multisite browser check: network export starts for manage_network users only |
| `AOUWAL_Multisite_Admin::ajax_network_step` | 233 | public | critical | manual | Manual multisite browser check: network export progress advances through AJAX steps |
| `AOUWAL_Multisite_Admin::download_network` | 249 | public | low | manual | Manual multisite browser check: network ZIP and combined log download with a valid nonce |

### aouwal-static-site-export.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `aouwal_asset_version` | 37 | public | low | covered | UtilitiesTest::test_asset_version |
| `aouwal_job_items_schema` | 104 | public | low | covered | UtilitiesTest::test_schemas |
| `aouwal_export_state_schema` | 138 | public | low | covered | UtilitiesTest::test_schemas |
| `aouwal_install_schema` | 166 | public | low | covered | ActivationTest::test_schema_tables_exist |
| `aouwal_disable_option_autoload` | 185 | public | low | covered (indirect) | UpgradeTest::test_maybe_upgrade_disables_jobs_autoload |
| `aouwal_activate` | 205 | public | low | covered | ActivationTest::test_activation_sets_db_version |
| `aouwal_maybe_upgrade` | 242 | public | low | covered | UpgradeTest::test_maybe_upgrade_installs_current_schema |
| `aouwal_migrate_job_table` | 256 | public | low | covered | UtilitiesTest::test_migrate_job_table |
| `aouwal_remove_legacy_data` | 282 | public | low | covered | UpgradeTest::test_legacy_options_are_removed |
| `aouwal_deactivate` | 306 | public | low | covered | ActivationTest::test_deactivation_clears_scheduled_events |

### cli/class-cli.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_CLI::run` | 92 | public | high | covered | CliLifecycleTest::test_success_exit_zero |
| `AOUWAL_CLI::retry` | 255 | public | high | covered | CliCommandsTest::test_retry_and_resume |
| `AOUWAL_CLI::run_batches` | 282 | protected | high | covered (indirect) | CliLifecycleTest::test_success_exit_zero |
| `AOUWAL_CLI::finish_human` | 396 | protected | high | covered (indirect) | CliLifecycleTest::test_success_exit_zero / test_failed_export_exit_one |
| `AOUWAL_CLI::line` | 442 | protected | high | covered | CliCommandsTest::test_output_helpers |
| `AOUWAL_CLI::warning` | 456 | protected | high | covered | CliCommandsTest::test_output_helpers |
| `AOUWAL_CLI::emit_error` | 472 | protected | high | covered | CliCommandsTest::test_output_helpers |
| `AOUWAL_CLI::fail` | 491 | protected | high | covered | CliCommandsTest::test_fail |
| `AOUWAL_CLI::summary` | 510 | protected | high | covered | CliCommandsTest::test_summary |
| `AOUWAL_CLI::publish` | 548 | protected | high | covered | CliCommandsTest::test_publish |
| `AOUWAL_CLI::copy_tree_cli` | 616 | protected | high | covered (indirect) | CliCommandsTest::test_publish |
| `AOUWAL_CLI::validate_target` | 653 | protected | high | covered | CliCommandsTest::test_validate_target |
| `AOUWAL_CLI::report_cancelled` | 724 | protected | high | covered (indirect) | CliLifecycleTest::test_cancel_exit_one |
| `AOUWAL_CLI::status` | 756 | public | high | covered | CliCommandsTest::test_status |
| `AOUWAL_CLI::deploy` | 906 | public | high | covered | CliCommandsTest::test_deploy |
| `AOUWAL_CLI::delete` | 997 | public | high | covered | CliCommandsTest::test_lifecycle_commands |
| `AOUWAL_CLI::cancel` | 1039 | public | high | covered | CliCommandsTest::test_lifecycle_commands |
| `AOUWAL_CLI::resume` | 1077 | public | high | covered | CliCommandsTest::test_retry_and_resume |
| `AOUWAL_CLI::history` | 1115 | public | high | covered | CliCommandsTest::test_history |
| `AOUWAL_CLI::restore` | 1165 | public | high | covered | CliCommandsTest::test_lifecycle_commands |
| `AOUWAL_CLI::verify` | 1209 | public | high | covered | CliCommandsTest::test_verify_and_audit |
| `AOUWAL_CLI::pagefind` | 1276 | public | high | covered | CliCommandsTest::test_pagefind_and_compare |
| `AOUWAL_CLI::audit` | 1335 | public | high | covered | CliCommandsTest::test_verify_and_audit |
| `AOUWAL_CLI::compare` | 1411 | public | high | covered | CliCommandsTest::test_pagefind_and_compare |
| `AOUWAL_CLI::publications` | 1477 | public | high | covered | CliCommandsTest::test_publications_and_rollback |
| `AOUWAL_CLI::rollback` | 1528 | public | high | covered | CliCommandsTest::test_publications_and_rollback |
| `AOUWAL_CLI::default_job_id` | 1561 | protected | high | covered | CliCommandsTest::test_default_job_id |

### includes/class-asset-processor.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Asset_Processor::__construct` | 35 | public | high | covered | ExportEngineWiringTest::test_constructors |
| `AOUWAL_Asset_Processor::process` | 48 | public | high | covered | AssetProcessorTest::test_css_is_rewritten |
| `AOUWAL_Asset_Processor::is_manifest` | 138 | protected | high | covered | MediaUtilitiesTest::test_is_manifest |
| `AOUWAL_Asset_Processor::process_manifest` | 154 | protected | high | covered | MediaUtilitiesTest::test_process_manifest |
| `AOUWAL_Asset_Processor::process_css` | 222 | protected | high | covered (indirect) | AssetProcessorTest::test_css_is_rewritten |
| `AOUWAL_Asset_Processor::prepend_css_credit` | 273 | protected | high | covered | MediaUtilitiesTest::test_css_credit |
| `AOUWAL_Asset_Processor::strip_query` | 295 | protected | high | covered (indirect) | AssetProcessorTest::test_css_is_rewritten |
| `AOUWAL_Asset_Processor::resolve_url` | 314 | protected | high | covered (indirect) | AssetProcessorTest::test_css_is_rewritten |
| `AOUWAL_Asset_Processor::normalize_path` | 352 | protected | high | covered (indirect) | AssetProcessorTest::test_css_is_rewritten |

### includes/class-brand.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Brand::should_include` | 49 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::lines` | 58 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::html_comment` | 70 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::xml_comment` | 79 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::text_comment` | 88 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::footer_lines` | 98 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::html_footer_comment` | 110 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::css_comment` | 119 | public static | low | covered | UtilitiesTest::test_brand |
| `AOUWAL_Brand::js_comment` | 128 | public static | low | covered | UtilitiesTest::test_brand |

### includes/class-comments.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Comments::providers` | 29 | public static | medium | covered | CommentsConfigTest::test_providers |
| `AOUWAL_Comments::provider` | 38 | public static | medium | covered | CommentsConfigTest::test_providers |
| `AOUWAL_Comments::configured` | 49 | public static | medium | covered | CommentsConfigTest::test_configured |
| `AOUWAL_Comments::applies` | 75 | protected static | medium | covered (indirect) | CommentsConfigTest::test_skips_non_singular |
| `AOUWAL_Comments::mark` | 110 | public static | medium | covered | CommentsConfigTest::test_mark_and_render |
| `AOUWAL_Comments::render` | 159 | public static | medium | covered | CommentsConfigTest::test_mark_and_render |
| `AOUWAL_Comments::markup` | 173 | protected static | medium | covered (indirect) | CommentsConfigTest::test_mark_and_render |
| `AOUWAL_Comments::loader` | 248 | protected static | medium | covered (indirect) | CommentsConfigTest::test_mark_and_render |
| `AOUWAL_Comments::mapping` | 268 | protected static | medium | covered (indirect) | CommentsConfigTest::test_mark_and_render (giscus/utterances defaults not asserted) |

### includes/class-crawler.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Crawler::fetch` | 46 | public | critical | covered (indirect) | CrawlerTest::test_redirect_to_metadata_is_blocked |
| `AOUWAL_Crawler::fetch_with_retry` | 216 | public | critical | covered | CrawlerTest::test_retries_transient_status |
| `AOUWAL_Crawler::retry_limit` | 256 | public static | critical | covered | CrawlerHelpersTest::test_retry_policy |
| `AOUWAL_Crawler::is_transient_failure` | 266 | public static | critical | covered | CrawlerHelpersTest::test_retry_policy |
| `AOUWAL_Crawler::retry_delay_ms` | 291 | public static | critical | covered | RetryBackoffTest::test_backoff_doubles |
| `AOUWAL_Crawler::failure_label` | 316 | public static | critical | covered | CrawlerInternalsTest::test_failure_labels |
| `AOUWAL_Crawler::request_headers` | 331 | protected | critical | covered | CrawlerHelpersTest::test_default_headers |
| `AOUWAL_Crawler::auth_header` | 359 | protected | critical | covered | CrawlerHelpersTest::test_auth_header_scope |
| `AOUWAL_Crawler::throttle` | 393 | protected | critical | covered (indirect) | CrawlerInternalsTest::test_throttle_delays_requests |
| `AOUWAL_Crawler::apply_origin` | 417 | protected | critical | covered | CrawlerHelpersTest::test_apply_origin |
| `AOUWAL_Crawler::block` | 469 | protected | critical | covered | CrawlerInternalsTest::test_block_and_last_error |
| `AOUWAL_Crawler::is_redirect` | 481 | protected | critical | covered | CrawlerInternalsTest::test_redirect_and_size_checks |
| `AOUWAL_Crawler::last_error` | 490 | public | critical | covered | CrawlerInternalsTest::test_block_and_last_error |
| `AOUWAL_Crawler::asset_size_limit` | 499 | protected | critical | covered (indirect) | CrawlerTest::test_asset_size_cap |
| `AOUWAL_Crawler::is_size_abort` | 510 | protected | critical | covered | CrawlerInternalsTest::test_redirect_and_size_checks |
| `AOUWAL_Crawler::too_large_message` | 520 | protected | critical | covered (indirect) | CrawlerTest::test_asset_size_cap |
| `AOUWAL_Crawler::is_url_allowed_for_fetch` | 556 | public | critical | covered | CrawlerTest::test_metadata_url_is_never_allowed |
| `AOUWAL_Crawler::is_public_ip` | 618 | protected | critical | covered | CrawlerInternalsTest::test_ip_policy |
| `AOUWAL_Crawler::is_link_local` | 639 | protected | critical | covered | CrawlerInternalsTest::test_ip_policy |
| `AOUWAL_Crawler::resolve_host` | 684 | protected | critical | covered | CrawlerInternalsTest::test_hosts |
| `AOUWAL_Crawler::site_hosts` | 726 | protected | critical | covered | CrawlerInternalsTest::test_hosts |
| `AOUWAL_Crawler::is_local_host` | 748 | protected | critical | covered | CrawlerInternalsTest::test_hosts |

### includes/class-deploy.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Deploy::option_name` | 159 | public static | critical | covered | DeployStateTest::test_options |
| `AOUWAL_Deploy::defaults` | 168 | public static | critical | covered | DeployStateTest::test_options |
| `AOUWAL_Deploy::all` | 219 | public static | critical | covered | DeployStateTest::test_options |
| `AOUWAL_Deploy::get` | 238 | public static | critical | covered | DeployStateTest::test_options |
| `AOUWAL_Deploy::notice` | 250 | protected static | critical | covered (indirect) | DeployPublicationTest::test_token_keep_and_clear |
| `AOUWAL_Deploy::sanitize` | 267 | public static | critical | covered | DeployPublicationTest::test_github_sanitize |
| `AOUWAL_Deploy::sanitize_github` | 302 | protected static | critical | covered (indirect) | DeployPublicationTest::test_github_sanitize |
| `AOUWAL_Deploy::sanitize_cloudflare` | 355 | protected static | critical | covered (indirect) | DeployHelpersTest::test_deploy_sanitize_targets |
| `AOUWAL_Deploy::sanitize_netlify` | 406 | protected static | critical | covered (indirect) | DeployHelpersTest::test_deploy_sanitize_targets |
| `AOUWAL_Deploy::sanitize_secret` | 433 | protected static | critical | covered (indirect) | DeployPublicationTest::test_token_keep_and_clear |
| `AOUWAL_Deploy::sanitize_slug` | 479 | protected static | critical | covered (indirect) | DeployPublicationTest::test_github_sanitize |
| `AOUWAL_Deploy::sanitize_path` | 490 | protected static | critical | covered (indirect) | DeployPublicationTest::test_github_sanitize |
| `AOUWAL_Deploy::has_token` | 511 | public static | critical | covered | DeployPublicationTest::test_token_keep_and_clear |
| `AOUWAL_Deploy::token` | 523 | public static | critical | covered | DeployPublicationTest::test_token_keep_and_clear |
| `AOUWAL_Deploy::github_configured` | 536 | public static | critical | covered | GithubDeployTest::test_configured |
| `AOUWAL_Deploy::has_cloudflare_token` | 547 | public static | critical | covered | DeployAccountTest::test_token_accessors |
| `AOUWAL_Deploy::cloudflare_token` | 556 | public static | critical | covered | DeployAccountTest::test_token_accessors |
| `AOUWAL_Deploy::cloudflare_configured` | 569 | public static | critical | covered | DeployScanTest::test_cloudflare_gating |
| `AOUWAL_Deploy::has_netlify_token` | 580 | public static | critical | covered | DeployAccountTest::test_token_accessors |
| `AOUWAL_Deploy::netlify_token` | 589 | public static | critical | covered | DeployAccountTest::test_token_accessors |
| `AOUWAL_Deploy::netlify_configured` | 602 | public static | critical | covered | DeployScanTest::test_netlify_gating |
| `AOUWAL_Deploy::publications` | 612 | public static | critical | covered | DeployPublicationTest::test_publication_history |
| `AOUWAL_Deploy::publication` | 645 | public static | critical | covered | DeployPublicationTest::test_publication_history |
| `AOUWAL_Deploy::publication_job_ids` | 660 | public static | critical | covered | DeployStateTest::test_publication_job_ids |
| `AOUWAL_Deploy::record_publications` | 681 | public static | critical | covered | DeployPublicationTest::test_publication_history |
| `AOUWAL_Deploy::trim_publications` | 763 | protected static | critical | covered (indirect) | DeployPublicationTest::test_publication_history |
| `AOUWAL_Deploy::rollback` | 796 | public static | critical | covered (indirect) | AdminOperationsTest::test_rollback |
| `AOUWAL_Deploy::rollback_github` | 845 | protected static | critical | covered | DeployRollbackTest::test_github_rollback |
| `AOUWAL_Deploy::rollback_tree` | 958 | protected static | critical | covered | DeployRollbackTest::test_github_rollback |
| `AOUWAL_Deploy::repush_export` | 1025 | protected static | critical | manual | GitHub re-push fallback; delegates to deploy_github (DeployFlowTest) but needs a live repository to confirm |
| `AOUWAL_Deploy::rollback_cloudflare` | 1042 | protected static | critical | covered | DeployRollbackTest::test_cloudflare_rollback |
| `AOUWAL_Deploy::rollback_netlify` | 1079 | protected static | critical | covered | DeployRollbackTest::test_netlify_rollback |
| `AOUWAL_Deploy::forget_job` | 1114 | public static | critical | covered | DeployPublicationTest::test_publication_history |
| `AOUWAL_Deploy::targets` | 1143 | public static | critical | covered | DeployConfigTest::test_registry |
| `AOUWAL_Deploy::callable_for` | 1196 | protected static | critical | covered | DeployHelpersTest::test_callable_for |
| `AOUWAL_Deploy::planned_targets` | 1213 | public static | critical | covered | DeployConfigTest::test_registry |
| `AOUWAL_Deploy::summary` | 1248 | public static | critical | covered | DeployStateTest::test_summary |
| `AOUWAL_Deploy::status` | 1263 | public static | critical | covered | DeployConfigTest::test_status |
| `AOUWAL_Deploy::checks` | 1315 | public static | critical | covered | DeployConfigTest::test_checks |
| `AOUWAL_Deploy::check` | 1326 | public static | critical | covered | DeployConfigTest::test_checks |
| `AOUWAL_Deploy::record_check` | 1355 | public static | critical | covered | DeployConfigTest::test_checks |
| `AOUWAL_Deploy::clear_check` | 1374 | public static | critical | covered | DeployConfigTest::test_checks |
| `AOUWAL_Deploy::fingerprint` | 1395 | public static | critical | covered | DeployStateTest::test_fingerprint |
| `AOUWAL_Deploy::connection_unchanged` | 1424 | protected static | critical | covered | DeployHelpersTest::test_connection_unchanged |
| `AOUWAL_Deploy::guard_save` | 1464 | public static | critical | covered | DeployHelpersTest::test_guard_save |
| `AOUWAL_Deploy::github_summary` | 1531 | public static | critical | covered | DeployConfigTest::test_summary |
| `AOUWAL_Deploy::cloudflare_summary` | 1545 | public static | critical | covered | DeployConfigTest::test_summary |
| `AOUWAL_Deploy::netlify_summary` | 1554 | public static | critical | covered | DeployConfigTest::test_summary |
| `AOUWAL_Deploy::target_label` | 1564 | public static | critical | covered | DeployConfigTest::test_registry |
| `AOUWAL_Deploy::enabled_targets` | 1577 | public static | critical | covered | DeployConfigTest::test_enabled_and_auto_targets |
| `AOUWAL_Deploy::auto_targets` | 1592 | public static | critical | covered | DeployConfigTest::test_enabled_and_auto_targets |
| `AOUWAL_Deploy::auto_enabled` | 1607 | public static | critical | covered | DeployConfigTest::test_enabled_and_auto_targets |
| `AOUWAL_Deploy::test_target` | 1623 | public static | critical | covered | DeployStateTest::test_unknown_target_test |
| `AOUWAL_Deploy::lock_key` | 1672 | protected static | critical | covered (indirect) | DeployStateTest::test_deploying_state |
| `AOUWAL_Deploy::is_deploying` | 1682 | public static | critical | covered | DeployStateTest::test_deploying_state |
| `AOUWAL_Deploy::touch_lock` | 1696 | protected static | critical | covered (indirect) | DeployFlowTest::test_cloudflare_upload_flow |
| `AOUWAL_Deploy::progress_key` | 1716 | protected static | critical | covered (indirect) | DeployStateTest::test_progress_round_trip |
| `AOUWAL_Deploy::set_progress` | 1735 | public static | critical | covered | DeployStateTest::test_progress_round_trip |
| `AOUWAL_Deploy::get_progress` | 1776 | public static | critical | covered | DeployStateTest::test_progress_round_trip |
| `AOUWAL_Deploy::clear_progress` | 1798 | public static | critical | covered | DeployStateTest::test_progress_round_trip |
| `AOUWAL_Deploy::deploy_job` | 1809 | public static | critical | covered | DeployStateTest::test_deploy_job_without_targets |
| `AOUWAL_Deploy::last_results` | 1944 | public static | critical | covered | DeployStateTest::test_deploying_state |
| `AOUWAL_Deploy::test_targets` | 1953 | public static | critical | covered | DeployProviderTest::test_targets |
| `AOUWAL_Deploy::github_account` | 1994 | public static | critical | covered | DeployAccountTest::test_github_account |
| `AOUWAL_Deploy::github_repositories` | 2009 | protected static | critical | covered (indirect) | DeployAccountTest::test_github_account |
| `AOUWAL_Deploy::test_github` | 2079 | public static | critical | covered | DeployProviderTest::test_github |
| `AOUWAL_Deploy::test_cloudflare` | 2155 | public static | critical | covered | DeployProviderTest::test_cloudflare_and_netlify |
| `AOUWAL_Deploy::cloudflare_account` | 2205 | public static | critical | covered | DeployAccountTest::test_cloudflare_account |
| `AOUWAL_Deploy::cloudflare_projects` | 2220 | protected static | critical | covered (indirect) | DeployAccountTest::test_cloudflare_account |
| `AOUWAL_Deploy::test_netlify` | 2298 | public static | critical | covered | DeployProviderTest::test_cloudflare_and_netlify |
| `AOUWAL_Deploy::netlify_account` | 2333 | public static | critical | covered | DeployAccountTest::test_netlify_account |
| `AOUWAL_Deploy::netlify_sites` | 2348 | protected static | critical | covered (indirect) | DeployAccountTest::test_netlify_account |
| `AOUWAL_Deploy::deploy_netlify` | 2405 | public static | critical | covered | DeployFlowTest::test_netlify_upload_flow |
| `AOUWAL_Deploy::deploy_cloudflare` | 2618 | public static | critical | covered | DeployFlowTest::test_cloudflare_upload_flow |
| `AOUWAL_Deploy::deploy_github` | 2922 | public static | critical | covered | DeployFlowTest::test_github_new_branch_flow |
| `AOUWAL_Deploy::repo_path` | 3368 | protected static | critical | covered | DeployHelpersTest::test_github_paths |
| `AOUWAL_Deploy::repo_slug` | 3377 | protected static | critical | covered | DeployHelpersTest::test_github_paths |
| `AOUWAL_Deploy::folder_tree` | 3393 | protected static | critical | covered | DeployRollbackTest::test_github_rollback |
| `AOUWAL_Deploy::cloudflare_project_path` | 3432 | protected static | critical | covered | DeployRollbackTest::test_cloudflare_rollback |
| `AOUWAL_Deploy::cloudflare_request` | 3449 | protected static | critical | covered (indirect) | DeployFlowTest::test_cloudflare_upload_flow |
| `AOUWAL_Deploy::cloudflare_error` | 3529 | protected static | critical | covered (indirect) | DeployFlowTest::test_cloudflare_upload_flow |
| `AOUWAL_Deploy::netlify_request` | 3544 | protected static | critical | covered (indirect) | DeployFlowTest::test_netlify_upload_flow |
| `AOUWAL_Deploy::netlify_error` | 3616 | protected static | critical | covered (indirect) | DeployFlowTest::test_netlify_error_flow |
| `AOUWAL_Deploy::scan_netlify_files` | 3629 | protected static | critical | covered | DeployScanTest::test_netlify_scan |
| `AOUWAL_Deploy::scan_cloudflare_files` | 3670 | protected static | critical | covered | DeployScanTest::test_cloudflare_scan |
| `AOUWAL_Deploy::content_type` | 3712 | protected static | critical | covered | DeployScanTest::test_content_type |
| `AOUWAL_Deploy::multipart_body` | 3754 | protected static | critical | covered (indirect) | DeployFlowTest::test_cloudflare_upload_flow |
| `AOUWAL_Deploy::encode_ref` | 3780 | protected static | critical | covered | DeployHelpersTest::test_github_paths |
| `AOUWAL_Deploy::retry_request` | 3796 | protected static | critical | covered (indirect) | DeployFlowTest::test_github_rate_limit |
| `AOUWAL_Deploy::is_rate_limited` | 3863 | protected static | critical | covered (indirect) | DeployFlowTest::test_github_rate_limit |
| `AOUWAL_Deploy::rate_limit_wait_ms` | 3889 | protected static | critical | covered (indirect) | DeployFlowTest::test_github_rate_limit |
| `AOUWAL_Deploy::rate_limit_until` | 3914 | protected static | critical | covered (indirect) | DeployFlowTest::test_github_rate_limit |
| `AOUWAL_Deploy::request` | 3936 | protected static | critical | covered (indirect) | DeployFlowTest::test_github_unchanged_flow |
| `AOUWAL_Deploy::error_status` | 4053 | protected static | critical | covered (indirect) | DeployProviderTest::test_github_write_failure |
| `AOUWAL_Deploy::error_message` | 4067 | protected static | critical | covered (indirect) | DeployProviderTest::test_github_write_failure |
| `AOUWAL_Deploy::scan_files` | 4083 | protected static | critical | covered | GithubDeployTest::test_scan_files_hashes |
| `AOUWAL_Deploy::remote_path` | 4115 | protected static | critical | covered | GithubDeployTest::test_remote_path |
| `AOUWAL_Deploy::commit_message` | 4126 | protected static | critical | covered | GithubDeployTest::test_commit_message |
| `AOUWAL_Deploy::result` | 4142 | protected static | critical | covered | DeployHelpersTest::test_result_rows |
| `AOUWAL_Deploy::fail_result` | 4163 | protected static | critical | covered | DeployHelpersTest::test_result_rows |

### includes/class-diagnostics.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Diagnostics::init` | 33 | public static | medium | covered | DiagnosticsBranchesTest::test_site_health |
| `AOUWAL_Diagnostics::site_status_tests` | 43 | public static | medium | covered | DiagnosticsBranchesTest::test_site_health |
| `AOUWAL_Diagnostics::run` | 59 | public static | medium | covered | DiagnosticsTest::test_run_reports_sections |
| `AOUWAL_Diagnostics::cached` | 78 | public static | medium | covered | DiagnosticsTest::test_cache |
| `AOUWAL_Diagnostics::run_and_cache` | 88 | public static | medium | covered | DiagnosticsTest::test_cache |
| `AOUWAL_Diagnostics::row` | 109 | protected static | medium | covered | DiagnosticsBranchesTest::test_row_and_local_host |
| `AOUWAL_Diagnostics::is_local_host` | 125 | protected static | medium | covered | DiagnosticsBranchesTest::test_row_and_local_host |
| `AOUWAL_Diagnostics::check_loopback` | 141 | protected static | medium | covered | DiagnosticsBranchesTest::test_loopback_statuses |
| `AOUWAL_Diagnostics::check_permalinks` | 215 | protected static | medium | covered | DiagnosticsBranchesTest::test_permalinks |
| `AOUWAL_Diagnostics::check_uploads` | 241 | protected static | medium | covered | DiagnosticsBranchesTest::test_uploads_folder |
| `AOUWAL_Diagnostics::check_extensions` | 309 | protected static | medium | covered (indirect) | DiagnosticsTest::test_run_reports_sections |
| `AOUWAL_Diagnostics::check_memory` | 332 | protected static | medium | covered (indirect) | DiagnosticsTest::test_run_reports_sections |
| `AOUWAL_Diagnostics::check_execution` | 378 | protected static | medium | covered (indirect) | DiagnosticsTest::test_run_reports_sections |
| `AOUWAL_Diagnostics::check_batch` | 410 | protected static | medium | covered | DiagnosticsBranchesTest::test_batch |
| `AOUWAL_Diagnostics::check_plugins` | 446 | protected static | medium | covered | DiagnosticsBranchesTest::test_plugins |
| `AOUWAL_Diagnostics::to_bytes` | 522 | protected static | medium | covered | DiagnosticsBranchesTest::test_to_bytes |
| `AOUWAL_Diagnostics::site_health_test` | 554 | public static | medium | covered | DiagnosticsBranchesTest::test_site_health |

### includes/class-environment.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Environment::defaults` | 46 | public static | high | covered | EnvironmentSettingsTest::test_defaults |
| `AOUWAL_Environment::all` | 60 | public static | high | covered | EnvironmentSettingsTest::test_all_normalizes |
| `AOUWAL_Environment::get` | 87 | public static | high | covered | EnvironmentSettingsTest::test_defaults |
| `AOUWAL_Environment::is_enabled` | 97 | public static | high | covered | EnvironmentSettingsTest::test_defaults |
| `AOUWAL_Environment::active` | 106 | public static | high | covered | EnvironmentSettingsTest::test_all_normalizes |
| `AOUWAL_Environment::is_staging` | 115 | public static | high | covered | EnvironmentSettingsTest::test_all_normalizes |
| `AOUWAL_Environment::scoped_keys` | 124 | public static | high | covered | EnvironmentSettingsTest::test_apply |
| `AOUWAL_Environment::apply` | 150 | public static | high | covered | EnvironmentSettingsTest::test_apply |
| `AOUWAL_Environment::base_settings` | 173 | public static | high | covered | EnvironmentSettingsTest::test_base_settings |
| `AOUWAL_Environment::deploy_option_name` | 190 | public static | high | covered | EnvironmentSettingsTest::test_deploy_environment |
| `AOUWAL_Environment::deploy_environment` | 202 | public static | high | covered | EnvironmentSettingsTest::test_deploy_environment |
| `AOUWAL_Environment::with_deploy_environment` | 216 | public static | high | covered | EnvironmentSettingsTest::test_deploy_environment |
| `AOUWAL_Environment::job_environment` | 233 | public static | high | covered | EnvironmentSettingsTest::test_job_and_noindex |
| `AOUWAL_Environment::label` | 244 | public static | high | covered | EnvironmentSettingsTest::test_job_and_noindex |
| `AOUWAL_Environment::should_noindex` | 255 | public static | high | covered | EnvironmentSettingsTest::test_job_and_noindex |
| `AOUWAL_Environment::store_staging` | 266 | public static | high | covered | EnvironmentSettingsTest::test_store_staging |
| `AOUWAL_Environment::sanitize` | 287 | public static | high | covered | EnvironmentSettingsTest::test_sanitize |

### includes/class-export-inspector.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Export_Inspector::jobs` | 37 | public static | medium | covered | ExportInspectorReportTest::test_jobs |
| `AOUWAL_Export_Inspector::dir_bytes` | 82 | protected static | medium | covered (indirect) | ExportInspectorReportTest::test_jobs |
| `AOUWAL_Export_Inspector::scan` | 106 | public static | medium | covered | ExportInspectorReportTest::test_scan_and_compare |
| `AOUWAL_Export_Inspector::compare` | 162 | public static | medium | covered | ExportInspectorReportTest::test_scan_and_compare |
| `AOUWAL_Export_Inspector::integrity` | 225 | public static | medium | covered | ExportInspectorReportTest::test_integrity_and_health |
| `AOUWAL_Export_Inspector::health` | 305 | public static | medium | covered | ExportInspectorReportTest::test_integrity_and_health |
| `AOUWAL_Export_Inspector::compat_findings` | 571 | protected static | medium | covered | ExportInspectorReportTest::test_health_reports_dynamic_features |
| `AOUWAL_Export_Inspector::compare_csv` | 701 | public static | medium | covered | ExportInspectorReportTest::test_scan_and_compare |
| `AOUWAL_Export_Inspector::compare_json` | 728 | public static | medium | covered | ExportInspectorReportTest::test_scan_and_compare |
| `AOUWAL_Export_Inspector::audit_json` | 738 | public static | medium | covered | ExportInspectorReportTest::test_integrity_and_health |
| `AOUWAL_Export_Inspector::audit_csv` | 748 | public static | medium | covered | ExportInspectorReportTest::test_integrity_and_health |
| `AOUWAL_Export_Inspector::report_rows` | 772 | public static | medium | covered | ExportInspectorReportTest::test_queue_reports |
| `AOUWAL_Export_Inspector::report_csv` | 794 | public static | medium | covered | ExportInspectorReportTest::test_queue_reports |
| `AOUWAL_Export_Inspector::report_json` | 816 | public static | medium | covered | ExportInspectorReportTest::test_queue_reports |
| `AOUWAL_Export_Inspector::page_list` | 836 | public static | medium | covered | ExportInspectorReportTest::test_page_list |
| `AOUWAL_Export_Inspector::page_paths` | 873 | public static | medium | covered | ExportInspectorReportTest::test_page_list |
| `AOUWAL_Export_Inspector::content_type` | 883 | public static | medium | covered | ExportInspectorTest::test_content_type |
| `AOUWAL_Export_Inspector::preview_url` | 927 | public static | medium | covered | ExportInspectorTest::test_preview_url |
| `AOUWAL_Export_Inspector::rewrite_html` | 951 | public static | medium | covered | ExportInspectorReportTest::test_rewrite_html |
| `AOUWAL_Export_Inspector::preview_attribute` | 1015 | protected static | medium | covered (indirect) | ExportInspectorReportTest::test_rewrite_html |
| `AOUWAL_Export_Inspector::rewrite_css` | 1039 | public static | medium | covered | ExportInspectorReportTest::test_rewrite_css |
| `AOUWAL_Export_Inspector::preview_file` | 1073 | public static | medium | covered | ExportInspectorTest::test_preview_file_inside |
| `AOUWAL_Export_Inspector::read_file` | 1104 | protected static | medium | covered | ExportInspectorReportTest::test_read_file |
| `AOUWAL_Export_Inspector::resolve` | 1120 | protected static | medium | covered (indirect) | ExportInspectorReportTest::test_rewrite_html |

### includes/class-export-state.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Export_State::table` | 32 | public static | critical | covered | StateSchedulerTest::test_state_identifiers |
| `AOUWAL_Export_State::hash` | 47 | public static | critical | covered | StateSchedulerTest::test_state_identifiers |
| `AOUWAL_Export_State::get` | 58 | public static | critical | covered | ExportStateTest::test_save_get_list_delete |
| `AOUWAL_Export_State::get_many` | 78 | public static | critical | covered | ExportStateTest::test_save_get_list_delete |
| `AOUWAL_Export_State::save` | 120 | public static | critical | covered | ExportStateTest::test_save_get_list_delete |
| `AOUWAL_Export_State::rows_for_job` | 163 | public static | critical | covered | ExportStateTest::test_save_get_list_delete |
| `AOUWAL_Export_State::delete` | 182 | public static | critical | covered | ExportStateTest::test_save_get_list_delete |
| `AOUWAL_Export_State::adopt` | 208 | public static | critical | covered | ExportStateTest::test_adopt_only_done_and_skipped |
| `AOUWAL_Export_State::signature` | 233 | public static | critical | covered | ExportStateTest::test_signature_is_stable |
| `AOUWAL_Export_State::template_hash` | 342 | protected static | critical | covered | ExporterHelpersTest::test_state_snapshots |
| `AOUWAL_Export_State::menu_snapshot` | 354 | protected static | critical | covered | ExporterHelpersTest::test_state_snapshots |
| `AOUWAL_Export_State::widget_snapshot` | 382 | protected static | critical | covered | ExporterHelpersTest::test_state_snapshots |
| `AOUWAL_Export_State::baseline` | 404 | public static | critical | covered | ExportStateTest::test_baseline_round_trip |
| `AOUWAL_Export_State::set_baseline` | 426 | public static | critical | covered | ExportStateTest::test_baseline_round_trip |
| `AOUWAL_Export_State::clear_baseline` | 444 | public static | critical | covered | ExportStateTest::test_baseline_round_trip |

### includes/class-exporter.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Exporter::__construct` | 95 | public | critical | covered | StateSchedulerTest::test_state_identifiers |
| `AOUWAL_Exporter::table` | 104 | public | critical | covered | ExporterPathsTest::test_base_dir_and_storage |
| `AOUWAL_Exporter::mode` | 114 | public | critical | covered | ExporterPathsTest::test_mode |
| `AOUWAL_Exporter::base_dir` | 128 | public static | critical | covered | ExporterPathsTest::test_base_dir_and_storage |
| `AOUWAL_Exporter::storage_dirs` | 160 | public static | critical | covered | ExporterPathsTest::test_base_dir_and_storage |
| `AOUWAL_Exporter::get_download_url` | 186 | public | critical | covered | ExporterReportingTest::test_download_url |
| `AOUWAL_Exporter::protect_base_dir` | 210 | public static | critical | covered (indirect) | ExporterLifecycleTest::test_retry_failed |
| `AOUWAL_Exporter::forget_lock_cache` | 248 | protected | critical | covered (indirect) | LockTest::test_stale_lock_is_taken_over |
| `AOUWAL_Exporter::forget_option_cache` | 265 | protected | critical | covered | ExporterReportingTest::test_batch_stats_and_option_cache_helpers |
| `AOUWAL_Exporter::lock_info` | 279 | public | critical | covered (indirect) | LockTest::test_acquire_and_release |
| `AOUWAL_Exporter::update_lock_if` | 312 | protected | critical | covered (indirect) | LockTest::test_heartbeat_refreshes_time |
| `AOUWAL_Exporter::delete_lock_if` | 343 | protected | critical | covered (indirect) | LockTest::test_release_other_job_is_refused |
| `AOUWAL_Exporter::create_lock` | 377 | protected | critical | covered | LockTest::test_create_lock_is_first_writer_wins |
| `AOUWAL_Exporter::acquire_lock` | 405 | protected | critical | covered | LockTest::test_acquire_and_release |
| `AOUWAL_Exporter::lock_error` | 454 | protected | critical | covered (indirect) | LockTest::test_second_job_is_refused |
| `AOUWAL_Exporter::process_id` | 474 | protected | critical | covered (indirect) | LockTest::test_acquire_and_release |
| `AOUWAL_Exporter::heartbeat_lock` | 488 | protected | critical | covered | LockTest::test_heartbeat_refreshes_time |
| `AOUWAL_Exporter::ensure_lock` | 515 | protected | critical | covered (indirect) | LockTest::test_same_job_reacquires |
| `AOUWAL_Exporter::release_lock` | 533 | public | critical | covered | LockTest::test_acquire_and_release |
| `AOUWAL_Exporter::start` | 572 | public | critical | covered | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::process_discovery_batch` | 698 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::merge_rule_stats` | 799 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::queue_baseline_assets` | 828 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::errored_assets` | 851 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::process_batch` | 873 | public | critical | covered | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::finalize` | 1046 | public | critical | covered | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::finalize_state` | 1255 | protected | critical | covered | ExporterHelpersTest::test_finalize_state |
| `AOUWAL_Exporter::finalize_step` | 1278 | protected | critical | covered | FinalizeResumeTest::test_finalize_resumes_across_requests |
| `AOUWAL_Exporter::next_finalize_stage` | 1324 | protected | critical | covered | ExporterHelpersTest::test_next_finalize_stage |
| `AOUWAL_Exporter::finalize_extras_stage` | 1340 | protected | critical | covered | FinalizeExtrasTest::test_headers_and_htaccess |
| `AOUWAL_Exporter::build_search_index` | 1484 | protected | critical | covered | FinalizeExtrasTest::test_builtin_search_index |
| `AOUWAL_Exporter::search_page_data` | 1624 | protected | critical | covered (indirect) | FinalizeExtrasTest::test_builtin_search_index |
| `AOUWAL_Exporter::finalize_zip` | 1698 | protected | critical | covered (indirect) | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::apply_image_rewrites` | 1810 | protected | critical | covered (indirect) | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::restore_failed_external_assets` | 1881 | protected | critical | covered (indirect) | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::finalize_post` | 1958 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::apply_writer_stats` | 2145 | protected | critical | covered | ExporterReportingTest::test_batch_stats_and_option_cache_helpers |
| `AOUWAL_Exporter::merge_writer_stats` | 2173 | protected | critical | covered (indirect) | ExporterReportingTest::test_counts |
| `AOUWAL_Exporter::reset_batch_stats` | 2194 | protected | critical | covered | ExporterReportingTest::test_batch_stats_and_option_cache_helpers |
| `AOUWAL_Exporter::apply_image_stats` | 2208 | protected | critical | covered | ExporterReportingTest::test_batch_stats_and_option_cache_helpers |
| `AOUWAL_Exporter::merge_image_stats` | 2244 | protected | critical | covered (indirect) | ExporterReportingTest::test_counts |
| `AOUWAL_Exporter::counts` | 2270 | public | critical | covered | ExporterReportingTest::test_counts |
| `AOUWAL_Exporter::empty_counts` | 2295 | protected | critical | covered (indirect) | JobControlsTest::test_pause_and_resume |
| `AOUWAL_Exporter::cancel` | 2326 | public | critical | covered | JobControlsTest::test_cancel_cleans_up |
| `AOUWAL_Exporter::promote` | 2391 | public | critical | covered | ExporterLifecycleTest::test_promote_staging_build |
| `AOUWAL_Exporter::copy_queue_rows` | 2510 | protected | critical | covered (indirect) | ExporterLifecycleTest::test_promote_staging_build |
| `AOUWAL_Exporter::staging_noindex_html` | 2534 | protected | critical | covered | ExporterHelpersTest::test_staging_noindex_html |
| `AOUWAL_Exporter::rewrite_public_url` | 2557 | protected | critical | covered (indirect) | ExporterLifecycleTest::test_promote_staging_build |
| `AOUWAL_Exporter::refresh_gzip_sidecars` | 2597 | protected | critical | covered (indirect) | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::strip_staging_noindex` | 2634 | protected | critical | covered | ExporterHelpersTest::test_strip_staging_noindex |
| `AOUWAL_Exporter::delete_job` | 2666 | public | critical | covered | JobControlsTest::test_delete_active_job_is_refused |
| `AOUWAL_Exporter::delete_all_except_active` | 2736 | public | critical | covered | ExporterLifecycleTest::test_delete_all_except_active |
| `AOUWAL_Exporter::pause` | 2779 | public | critical | covered | JobControlsTest::test_pause_and_resume |
| `AOUWAL_Exporter::resume` | 2827 | public | critical | covered | JobControlsTest::test_pause_and_resume |
| `AOUWAL_Exporter::retry_failed` | 2885 | public | critical | covered | ExporterLifecycleTest::test_retry_failed |
| `AOUWAL_Exporter::health` | 2940 | public | critical | covered | ExporterReportingTest::test_health |
| `AOUWAL_Exporter::failure_reason` | 2996 | protected | critical | covered (indirect) | ExporterReportingTest::test_health |
| `AOUWAL_Exporter::status` | 3018 | public | critical | covered | ExporterReportingTest::test_status |
| `AOUWAL_Exporter::is_stale` | 3136 | protected | critical | covered (indirect) | ExporterReportingTest::test_status |
| `AOUWAL_Exporter::cleanup_output` | 3170 | protected | critical | covered (indirect) | JobControlsTest::test_cancel_cleans_up |
| `AOUWAL_Exporter::is_inside_storage` | 3211 | protected | critical | covered (indirect) | JobControlsTest::test_cancel_cleans_up |
| `AOUWAL_Exporter::cleanup_orphans` | 3236 | protected | critical | covered | ExportStateTest::test_cleanup_orphans |
| `AOUWAL_Exporter::delete_queue` | 3280 | protected | critical | covered (indirect) | JobControlsTest::test_cancel_cleans_up |
| `AOUWAL_Exporter::last_processed_url` | 3294 | protected | critical | covered (indirect) | JobControlsTest::test_cancel_cleans_up |
| `AOUWAL_Exporter::process_page_item` | 3336 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::save_state` | 3411 | protected | critical | covered (indirect) | ExportStateTest::test_save_get_list_delete |
| `AOUWAL_Exporter::header_value` | 3435 | protected | critical | covered (indirect) | FinalizeExtrasTest::test_headers_and_htaccess |
| `AOUWAL_Exporter::write_failure` | 3457 | protected | critical | covered (indirect) | ExporterHelpersTest::test_write_failure |
| `AOUWAL_Exporter::process_asset_item` | 3472 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::insert_items` | 3529 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::flush_insert` | 3571 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::mark` | 3589 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::save_job` | 3619 | protected | critical | covered (indirect) | ExporterLifecycleTest::test_retry_failed |
| `AOUWAL_Exporter::save_job_safe` | 3703 | protected | critical | covered (indirect) | ExporterLifecycleTest::test_retry_refusals |
| `AOUWAL_Exporter::forget_jobs_cache` | 3743 | protected | critical | covered (indirect) | JobControlsTest::test_pause_and_resume |
| `AOUWAL_Exporter::stopped_result` | 3753 | protected | critical | covered (indirect) | JobControlsTest::test_pause_and_resume |
| `AOUWAL_Exporter::record_deploy` | 3786 | public | critical | covered | ExporterReportingTest::test_record_results |
| `AOUWAL_Exporter::record_verify` | 3822 | public | critical | covered | ExporterReportingTest::test_record_results |
| `AOUWAL_Exporter::record_audit` | 3840 | public | critical | covered | ExporterReportingTest::test_record_results |
| `AOUWAL_Exporter::get_job` | 3857 | public | critical | covered (indirect) | JobControlsTest::test_pause_and_resume |
| `AOUWAL_Exporter::active_job` | 3867 | public static | critical | covered | ExporterLifecycleTest::test_restore_and_clear_active |
| `AOUWAL_Exporter::restore` | 3902 | public static | critical | covered | ExporterLifecycleTest::test_restore_and_clear_active |
| `AOUWAL_Exporter::clear_active` | 3933 | public static | critical | covered | ExporterLifecycleTest::test_restore_and_clear_active |
| `AOUWAL_Exporter::latest_done_job` | 3947 | public static | critical | covered | ExporterPathsTest::test_latest_done_job |
| `AOUWAL_Exporter::prune_old_jobs` | 3981 | protected | critical | covered (indirect) | ExporterLifecycleTest::test_delete_all_except_active |
| `AOUWAL_Exporter::is_non_html` | 4070 | protected | critical | covered | ExporterHelpersTest::test_is_non_html |
| `AOUWAL_Exporter::rewrite_absolute_urls` | 4097 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::inject_xml_comment` | 4113 | protected | critical | covered | ExporterHelpersTest::test_inject_xml_comment |
| `AOUWAL_Exporter::build_404` | 4139 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::fallback_404_html` | 4190 | protected | critical | covered | ExporterHelpersTest::test_fallback_404 |
| `AOUWAL_Exporter::add_404_noindex` | 4245 | protected | critical | covered | ExporterHelpersTest::test_404_noindex |
| `AOUWAL_Exporter::add_404_base` | 4268 | protected | critical | covered | ExporterHelpersTest::test_404_base |
| `AOUWAL_Exporter::page_fingerprint` | 4307 | protected | critical | covered | ExportStateTest::test_page_fingerprint_ignores_markup |
| `AOUWAL_Exporter::download_recursive` | 4320 | protected | critical | covered (indirect) | AssetProcessorTest::test_css_is_rewritten |
| `AOUWAL_Exporter::write_sitemap` | 4359 | protected | critical | covered | SitemapTest::test_splits_and_indexes |
| `AOUWAL_Exporter::sitemap_entry` | 4512 | protected | critical | covered (indirect) | SitemapTest::test_lastmod_is_kept |
| `AOUWAL_Exporter::sitemap_url_xml` | 4547 | protected | critical | covered (indirect) | SitemapTest::test_splits_and_indexes |
| `AOUWAL_Exporter::sitemap_urlset` | 4561 | protected | critical | covered (indirect) | SitemapTest::test_splits_and_indexes |
| `AOUWAL_Exporter::sitemap_lastmod` | 4579 | protected | critical | covered (indirect) | SitemapTest::test_lastmod_is_kept |
| `AOUWAL_Exporter::delete_sitemap_children` | 4594 | protected | critical | covered | ExporterHelpersTest::test_delete_sitemap_children |
| `AOUWAL_Exporter::sitemap_newest` | 4617 | protected | critical | covered (indirect) | SitemapTest::test_lastmod_is_kept |
| `AOUWAL_Exporter::fingerprint_date` | 4643 | protected | critical | covered | ExporterHelpersTest::test_fingerprint_date |
| `AOUWAL_Exporter::sitemap_date` | 4662 | protected | critical | covered (indirect) | SitemapTest::test_lastmod_is_kept |
| `AOUWAL_Exporter::build_robots` | 4681 | protected | critical | covered (indirect) | ExportE2ETest::test_full_then_changed_only |
| `AOUWAL_Exporter::build_llms` | 4707 | protected | critical | covered (indirect) | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::llms_url_key` | 4886 | protected | critical | covered (indirect) | FinalizeTest::test_finalize_reaches_done |
| `AOUWAL_Exporter::build_redirects` | 4909 | protected | critical | covered (indirect) | FinalizeExtrasTest::test_redirects |
| `AOUWAL_Exporter::build_headers` | 4947 | protected | critical | covered (indirect) | FinalizeExtrasTest::test_headers_and_htaccess |

### includes/class-external-assets.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_External_Assets::default_hosts` | 25 | public static | medium | covered | MediaUtilitiesTest::test_external_assets |
| `AOUWAL_External_Assets::enabled` | 42 | public static | medium | covered | MediaUtilitiesTest::test_external_assets |
| `AOUWAL_External_Assets::hosts` | 51 | public static | medium | covered | ExternalAssetsTest::test_custom_hosts |
| `AOUWAL_External_Assets::normalize_host` | 80 | public static | medium | covered | ExternalAssetsTest::test_custom_hosts |
| `AOUWAL_External_Assets::is_allowed` | 108 | public static | medium | covered | ExternalAssetsTest::test_allowlist |
| `AOUWAL_External_Assets::filename` | 146 | public static | medium | covered (indirect) | ExternalAssetsTest::test_mirroring_rewrites_allowed_host |
| `AOUWAL_External_Assets::defaults_text` | 183 | public static | medium | covered | MediaUtilitiesTest::test_external_assets |

### includes/class-html-processor.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_HTML_Processor::__construct` | 82 | public | high | covered | ExportEngineWiringTest::test_constructors |
| `AOUWAL_HTML_Processor::process` | 95 | public | high | covered | HtmlProcessorTest::test_internal_link_is_relative |
| `AOUWAL_HTML_Processor::add_static_search` | 158 | protected | high | covered | HtmlSearchCreditTest::test_static_search |
| `AOUWAL_HTML_Processor::add_pagefind_search` | 217 | protected | high | covered | HtmlSearchCreditTest::test_pagefind_search |
| `AOUWAL_HTML_Processor::add_brand_comment` | 270 | protected | high | covered | HtmlSearchCreditTest::test_brand_comment |
| `AOUWAL_HTML_Processor::add_footer_comment` | 305 | protected | high | covered | HtmlSearchCreditTest::test_footer_comment |
| `AOUWAL_HTML_Processor::load` | 342 | protected | high | covered (indirect) | HtmlProcessorTest::test_void_elements_stay_void |
| `AOUWAL_HTML_Processor::protect_scripts` | 381 | protected | high | covered (indirect) | HtmlProcessorTest::test_script_body_is_protected |
| `AOUWAL_HTML_Processor::restore_scripts` | 406 | protected | high | covered (indirect) | HtmlProcessorTest::test_script_body_is_protected |
| `AOUWAL_HTML_Processor::normalise_void_elements` | 426 | protected | high | covered (indirect) | HtmlProcessorTest::test_void_elements_stay_void |
| `AOUWAL_HTML_Processor::strip_void_end_tags` | 462 | protected | high | covered (indirect) | HtmlProcessorTest::test_void_elements_stay_void |
| `AOUWAL_HTML_Processor::remove_dynamic` | 486 | protected | high | covered (indirect) | HtmlProcessorTest::test_comment_area_is_stripped |
| `AOUWAL_HTML_Processor::unwrap_wp_json_anchors` | 612 | protected | high | covered (indirect) | HtmlProcessorTest::test_api_links_are_stripped |
| `AOUWAL_HTML_Processor::strip_disabled_archive_links` | 647 | protected | high | covered (indirect) | HtmlProcessorTest::test_feed_links_are_stripped_when_disabled |
| `AOUWAL_HTML_Processor::strip_disabled_feed_links` | 726 | protected | high | covered | HtmlProcessorTest::test_feed_links_are_stripped_when_disabled |
| `AOUWAL_HTML_Processor::is_feed_url` | 780 | protected | high | covered (indirect) | HtmlProcessorTest::test_feed_links_are_stripped_when_disabled |
| `AOUWAL_HTML_Processor::rewrite_urls` | 823 | protected | high | covered (indirect) | HtmlProcessorTest::test_internal_link_is_relative |
| `AOUWAL_HTML_Processor::process_url` | 903 | protected | high | covered (indirect) | HtmlProcessorTest::test_internal_link_is_relative |
| `AOUWAL_HTML_Processor::classify` | 993 | protected | high | covered (indirect) | HtmlProcessorTest::test_internal_link_is_relative |
| `AOUWAL_HTML_Processor::rewrite_srcset` | 1044 | protected | high | covered (indirect) | HtmlProcessorTest::test_srcset_style_and_query_are_rewritten |
| `AOUWAL_HTML_Processor::rewrite_css_urls` | 1095 | protected | high | covered (indirect) | HtmlProcessorTest::test_srcset_style_and_query_are_rewritten |
| `AOUWAL_HTML_Processor::strip_query` | 1133 | protected | high | covered (indirect) | HtmlProcessorTest::test_srcset_style_and_query_are_rewritten |
| `AOUWAL_HTML_Processor::resolve_url` | 1154 | protected | high | covered (indirect) | HtmlProcessorTest::test_external_link_is_kept |
| `AOUWAL_HTML_Processor::normalize_path` | 1198 | protected | high | covered (indirect) | HtmlProcessorTest::test_nested_page_link_prefix |

### includes/class-image-optimizer.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Image_Optimizer::reset_stats` | 52 | public static | medium | covered | MediaUtilitiesTest::test_image_stats |
| `AOUWAL_Image_Optimizer::stats` | 69 | public static | medium | covered | MediaUtilitiesTest::test_image_stats |
| `AOUWAL_Image_Optimizer::mode` | 78 | public static | medium | covered | ImageOptimizerTest::test_mode_off |
| `AOUWAL_Image_Optimizer::quality` | 88 | public static | medium | covered | ImageOptimizerTest::test_clamps |
| `AOUWAL_Image_Optimizer::max_bytes` | 97 | public static | medium | covered | ImageOptimizerTest::test_clamps |
| `AOUWAL_Image_Optimizer::budget` | 106 | public static | medium | covered | ImageOptimizerTest::test_clamps |
| `AOUWAL_Image_Optimizer::webp_supported` | 115 | public static | medium | covered | MediaUtilitiesTest::test_image_stats |
| `AOUWAL_Image_Optimizer::optimize` | 125 | public static | medium | covered | ImageOptimizerTest::test_mode_off |
| `AOUWAL_Image_Optimizer::compress` | 181 | protected static | medium | covered | MediaUtilitiesTest::test_compress |
| `AOUWAL_Image_Optimizer::to_webp` | 222 | protected static | medium | covered | MediaUtilitiesTest::test_to_webp |
| `AOUWAL_Image_Optimizer::converted` | 258 | protected static | medium | covered | MediaUtilitiesTest::test_image_counters |
| `AOUWAL_Image_Optimizer::skip` | 275 | protected static | medium | covered | MediaUtilitiesTest::test_image_counters |
| `AOUWAL_Image_Optimizer::over_budget` | 287 | protected static | medium | covered | MediaUtilitiesTest::test_over_budget |
| `AOUWAL_Image_Optimizer::delete_file` | 314 | protected static | medium | covered | MediaUtilitiesTest::test_image_counters |

### includes/class-minifier.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Minifier::html` | 25 | public static | medium | covered | MinifierTest::test_collapses_gaps_between_tags |

### includes/class-multisite.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Multisite::site_name` | 48 | protected static | low | covered (indirect) | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::site_url` | 65 | protected static | low | covered (indirect) | MultisiteTest::test_sites_folder_and_capabilities |
| `AOUWAL_Multisite::sites` | 81 | public static | low | covered | MultisiteTest::test_sites_folder_and_capabilities |
| `AOUWAL_Multisite::site_folder` | 116 | public static | low | covered | MultisiteTest::test_sites_folder_and_capabilities |
| `AOUWAL_Multisite::can_export_site` | 126 | public static | low | covered | MultisiteTest::test_sites_folder_and_capabilities |
| `AOUWAL_Multisite::step_site_export` | 157 | public static | low | covered (indirect) | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::state_defaults` | 240 | public static | low | covered | MultisiteTest::test_sites_folder_and_capabilities |
| `AOUWAL_Multisite::network_state` | 267 | public static | low | covered | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::network_start` | 281 | public static | low | covered | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::network_step` | 349 | public static | low | covered | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::site_entry` | 486 | protected static | low | covered (indirect) | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::record_site_failure` | 508 | protected static | low | covered | MultisiteTest::test_sites_folder_and_capabilities |
| `AOUWAL_Multisite::network_finalize` | 532 | protected static | low | covered (indirect) | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::network_summary` | 605 | public static | low | covered | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::download_url` | 641 | public static | low | covered | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::download_file` | 659 | public static | low | covered | MultisiteTest::test_network_export_runs_and_writes_combined_log |
| `AOUWAL_Multisite::count_files` | 689 | protected static | low | covered (indirect) | MultisiteTest::test_network_export_runs_and_writes_combined_log |

### includes/class-network.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Network::set_overrides` | 46 | public static | critical | covered | NetworkSettingsTest::test_overrides |
| `AOUWAL_Network::value` | 57 | protected static | critical | covered (indirect) | NetworkSettingsTest::test_overrides |
| `AOUWAL_Network::timeout` | 72 | public static | critical | covered | NetworkSettingsTest::test_clamps |
| `AOUWAL_Network::delay_ms` | 81 | public static | critical | covered | NetworkSettingsTest::test_clamps |
| `AOUWAL_Network::retry_after_seconds` | 94 | public static | critical | covered | RetryAfterTest::test_delta_seconds |
| `AOUWAL_Network::is_retry_after` | 119 | public static | critical | covered | RetryAfterTest::test_delta_seconds |
| `AOUWAL_Network::retry_after_timestamp` | 140 | protected static | critical | covered (indirect) | RetryAfterTest::test_future_date |
| `AOUWAL_Network::origin` | 154 | public static | critical | covered | NetworkSettingsTest::test_origin |
| `AOUWAL_Network::sanitize_origin` | 164 | public static | critical | covered | NetworkSettingsTest::test_origin |
| `AOUWAL_Network::origin_host` | 205 | public static | critical | covered | NetworkSettingsTest::test_origin |
| `AOUWAL_Network::tls_mode` | 221 | public static | critical | covered | NetworkSettingsTest::test_tls |
| `AOUWAL_Network::ca_file` | 231 | public static | critical | covered | NetworkSettingsTest::test_tls |
| `AOUWAL_Network::verify_tls` | 251 | public static | critical | covered | NetworkSettingsTest::test_tls |
| `AOUWAL_Network::username` | 264 | public static | critical | covered | NetworkTransportTest::test_loopback_and_user |
| `AOUWAL_Network::has_password` | 277 | public static | critical | covered | NetworkSettingsTest::test_credentials |
| `AOUWAL_Network::has_credentials` | 289 | public static | critical | covered | NetworkSettingsTest::test_credentials |
| `AOUWAL_Network::credentials` | 298 | public static | critical | covered | NetworkSettingsTest::test_credentials |
| `AOUWAL_Network::encrypt` | 328 | public static | critical | covered | SecuritySecretsTest::test_encryption |
| `AOUWAL_Network::decrypt` | 372 | public static | critical | covered | SecuritySecretsTest::test_encryption |
| `AOUWAL_Network::resolve_ip` | 418 | public static | critical | covered | NetworkTransportTest::test_resolution |
| `AOUWAL_Network::resolve_ips` | 429 | public static | critical | covered | NetworkTransportTest::test_resolution |
| `AOUWAL_Network::is_allowed_ip` | 473 | public static | critical | covered | NetworkIpTest::test_is_allowed_ip |
| `AOUWAL_Network::normalize_ip` | 510 | protected static | critical | covered (indirect) | NetworkIpTest::test_is_allowed_ip (mapped-address cases) |
| `AOUWAL_Network::is_loopback_ip` | 537 | protected static | critical | covered (indirect) | NetworkIpTest::test_is_allowed_ip (loopback cases) |
| `AOUWAL_Network::is_metadata_ip` | 555 | protected static | critical | covered (indirect) | NetworkIpTest::test_is_allowed_ip (metadata cases) |
| `AOUWAL_Network::selected_transport` | 584 | public static | critical | covered | NetworkTransportTest::test_transport_selection |
| `AOUWAL_Network::transport_can_pin` | 621 | public static | critical | covered | NetworkTransportTest::test_transport_selection |
| `AOUWAL_Network::resolve_target` | 636 | public static | critical | covered | OutboundTargetsTest::test_public_https_resolves |
| `AOUWAL_Network::is_loopback_target` | 674 | public static | critical | covered | NetworkTransportTest::test_loopback_and_user |
| `AOUWAL_Network::pin_curl` | 697 | public static | critical | covered | NetworkTransportTest::test_pin_curl |
| `AOUWAL_Network::key` | 732 | protected static | critical | covered (indirect) | SecuritySecretsTest::test_encryption |

### includes/class-pagefind.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Pagefind::enabled` | 42 | public static | medium | covered | PagefindTest::test_settings |
| `AOUWAL_Pagefind::binary` | 51 | public static | medium | covered | PagefindTest::test_settings |
| `AOUWAL_Pagefind::time_limit` | 61 | public static | medium | covered | PagefindTest::test_settings |
| `AOUWAL_Pagefind::available` | 75 | public static | medium | covered | PagefindTest::test_available |
| `AOUWAL_Pagefind::is_executable` | 99 | protected static | medium | covered (indirect) | PagefindTest::test_available |
| `AOUWAL_Pagefind::process_available` | 113 | protected static | medium | covered | PagefindTest::test_paths |
| `AOUWAL_Pagefind::build` | 131 | public static | medium | covered | PagefindTest::test_build_without_binary (a real index build needs the binary) |
| `AOUWAL_Pagefind::copy_html` | 294 | protected static | medium | covered | PagefindTest::test_copy_html |
| `AOUWAL_Pagefind::replace_bundle` | 320 | protected static | medium | covered | PagefindTest::test_replace_bundle |
| `AOUWAL_Pagefind::command` | 357 | protected static | medium | covered | PagefindTest::test_paths |
| `AOUWAL_Pagefind::is_absolute` | 378 | protected static | medium | covered | PagefindTest::test_paths |
| `AOUWAL_Pagefind::locate` | 394 | protected static | medium | covered | PagefindTest::test_paths |
| `AOUWAL_Pagefind::init_script` | 425 | public static | medium | covered | PagefindScriptTest::test_init_script_contract |
| `AOUWAL_Pagefind::strip_references` | 439 | public static | medium | covered | PagefindTest::test_strip_references |
| `AOUWAL_Pagefind::inject` | 486 | public static | medium | covered | PagefindTest::test_inject |
| `AOUWAL_Pagefind::html_files` | 543 | protected static | medium | covered | PagefindTest::test_html_files |
| `AOUWAL_Pagefind::count_files` | 570 | protected static | medium | covered | PagefindTest::test_html_files |
| `AOUWAL_Pagefind::delete_dir` | 594 | protected static | medium | covered (indirect) | PagefindTest::test_html_files |

### includes/class-redirects.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Redirects::available` | 35 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::items` | 54 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::skip` | 113 | protected static | high | covered (indirect) | RedirectsTest::test_generated_output |
| `AOUWAL_Redirects::skipped` | 128 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::summary` | 139 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::count` | 155 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::cloudflare_lines` | 164 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::apache_lines` | 193 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::nginx_lines` | 219 | public static | high | covered | ContentConfigTest::test_redirect_import_empty |
| `AOUWAL_Redirects::custom_rules` | 240 | public static | high | covered | ContentConfigTest::test_custom_groups |
| `AOUWAL_Redirects::old_slug_rules` | 275 | public static | high | covered (indirect) | ContentConfigTest::test_custom_groups (disabled early return) |
| `AOUWAL_Redirects::groups` | 335 | public static | high | covered | ContentConfigTest::test_custom_groups |
| `AOUWAL_Redirects::cloudflare_extra_lines` | 367 | public static | high | covered | RedirectsTest::test_generated_output |
| `AOUWAL_Redirects::apache_extra_lines` | 397 | public static | high | covered | RedirectsTest::test_generated_output |
| `AOUWAL_Redirects::nginx_extra_lines` | 425 | public static | high | covered | RedirectsTest::test_generated_output |
| `AOUWAL_Redirects::apache_rule` | 449 | protected static | high | covered (indirect) | RedirectsTest::test_apache_rule |
| `AOUWAL_Redirects::sanitize_text` | 467 | public static | high | covered | RedirectsTest::test_sanitize_text |
| `AOUWAL_Redirects::normalize_manual` | 526 | protected static | high | covered (indirect) | RedirectsTest::test_normalize_manual |
| `AOUWAL_Redirects::normalize` | 576 | protected static | high | covered (indirect) | RedirectsTest::test_normalize_manual |
| `AOUWAL_Redirects::strip_base` | 653 | protected static | high | covered (indirect) | RedirectsTest::test_normalize_manual |
| `AOUWAL_Redirects::site_host` | 675 | protected static | high | covered (indirect) | RedirectsTest::test_normalize_manual |

### includes/class-rest-api.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_REST_API::init` | 28 | public static | high | covered | RestApiTest::test_routes |
| `AOUWAL_REST_API::register` | 37 | public static | high | covered | RestApiTest::test_routes |
| `AOUWAL_REST_API::can_manage` | 192 | public static | high | covered | AjaxGuardTest::test_rest_routes_require_capability |
| `AOUWAL_REST_API::validate_job_id` | 202 | public static | high | covered | RestApiTest::test_validate_job_id |
| `AOUWAL_REST_API::start_export` | 212 | public static | high | covered | RestApiTest::test_start_export |
| `AOUWAL_REST_API::status` | 243 | public static | high | covered | RestApiTest::test_status_and_exports |
| `AOUWAL_REST_API::batch` | 255 | public static | high | covered | RestApiTest::test_error_paths |
| `AOUWAL_REST_API::export_action` | 298 | public static | high | covered | RestApiTest::test_error_paths |
| `AOUWAL_REST_API::exports` | 336 | public static | high | covered | RestApiTest::test_status_and_exports |
| `AOUWAL_REST_API::deploy` | 362 | public static | high | covered | RestApiTest::test_error_paths |
| `AOUWAL_REST_API::rollback` | 408 | public static | high | covered | RestApiTest::test_error_paths |
| `AOUWAL_REST_API::verify` | 427 | public static | high | covered | RestApiTest::test_verify |
| `AOUWAL_REST_API::summary` | 453 | protected static | high | covered (indirect) | RestApiTest::test_summary_and_error |
| `AOUWAL_REST_API::error` | 482 | protected static | high | covered (indirect) | RestApiTest::test_summary_and_error |

### includes/class-rest-target.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_REST_Target::setting` | 25 | protected static | critical | covered | DeployHelpersTest::test_rest_helpers |
| `AOUWAL_REST_Target::configured` | 34 | public static | critical | covered | RestTargetConfigTest::test_configured |
| `AOUWAL_REST_Target::summary` | 60 | public static | critical | covered | RestTargetConfigTest::test_summary |
| `AOUWAL_REST_Target::test` | 70 | public static | critical | covered | OutboundTargetsTest::test_rest_refuses_unpinnable_transport |
| `AOUWAL_REST_Target::deploy` | 109 | public static | critical | covered | RestDeployTest::test_manifest_payload |
| `AOUWAL_REST_Target::send` | 219 | protected static | critical | covered (indirect) | RestDeployTest::test_manifest_payload |
| `AOUWAL_REST_Target::pause` | 297 | protected static | critical | covered | DeployHelpersTest::test_rest_pause |
| `AOUWAL_REST_Target::headers` | 309 | protected static | critical | covered | DeployHelpersTest::test_rest_headers |
| `AOUWAL_REST_Target::secret` | 344 | protected static | critical | covered | DeployHelpersTest::test_rest_headers |
| `AOUWAL_REST_Target::is_success` | 355 | protected static | critical | covered | DeployHelpersTest::test_rest_helpers |
| `AOUWAL_REST_Target::failure_message` | 367 | protected static | critical | covered | DeployHelpersTest::test_rest_helpers |
| `AOUWAL_REST_Target::result` | 387 | protected static | critical | covered | DeployHelpersTest::test_rest_helpers |
| `AOUWAL_REST_Target::memory_available` | 401 | protected static | critical | covered | DeployHelpersTest::test_rest_helpers |
| `AOUWAL_REST_Target::manifest_json` | 422 | protected static | critical | covered | DeployHelpersTest::test_rest_manifest |
| `AOUWAL_REST_Target::manifest_memory_error` | 517 | protected static | critical | covered | DeployHelpersTest::test_rest_helpers |
| `AOUWAL_REST_Target::custom_body` | 563 | protected static | critical | covered | RestDeployTest::test_custom_payload |
| `AOUWAL_REST_Target::url_allowed` | 589 | public static | critical | covered | OutboundTargetsTest::test_rest_url_rules |
| `AOUWAL_REST_Target::url_target` | 599 | protected static | critical | covered (indirect) | RestUrlTest::test_url_allowed |
| `AOUWAL_REST_Target::sanitize` | 630 | public static | critical | covered | RestTargetConfigTest::test_sanitize |

### includes/class-scheduler.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Scheduler::init` | 52 | public static | medium | covered (indirect) | StateSchedulerTest::test_init_registers_hooks |
| `AOUWAL_Scheduler::mode` | 66 | public static | medium | covered | StateSchedulerTest::test_schedule_settings |
| `AOUWAL_Scheduler::interval_seconds` | 76 | public static | medium | covered | StateSchedulerTest::test_schedule_settings |
| `AOUWAL_Scheduler::custom_schedule_key` | 90 | public static | medium | covered | StateSchedulerTest::test_schedule_settings |
| `AOUWAL_Scheduler::cron_schedules` | 101 | public static | medium | covered | StateSchedulerTest::test_schedule_settings |
| `AOUWAL_Scheduler::sync` | 121 | public static | medium | covered | StateSchedulerTest::test_sync |
| `AOUWAL_Scheduler::on_post_change` | 158 | public static | medium | covered | StateSchedulerTest::test_post_change |
| `AOUWAL_Scheduler::on_delete` | 185 | public static | medium | covered | StateSchedulerTest::test_delete_and_clear |
| `AOUWAL_Scheduler::queue_debounced` | 209 | protected static | medium | covered | SchedulerRunsTest::test_queue_debounced |
| `AOUWAL_Scheduler::run_recurring` | 221 | public static | medium | covered | SchedulerRunsTest::test_run_recurring_mode_guard |
| `AOUWAL_Scheduler::run_debounced` | 233 | public static | medium | covered | SchedulerRunsTest::test_run_debounced_mode_guard |
| `AOUWAL_Scheduler::run_export` | 250 | public static | medium | covered | SchedulerRunsTest::test_run_export_locked / test_run_export_paused |
| `AOUWAL_Scheduler::clear_events` | 313 | public static | medium | covered | StateSchedulerTest::test_delete_and_clear |
| `AOUWAL_Scheduler::log` | 325 | protected static | medium | covered | SchedulerRunsTest::test_log |

### includes/class-server-rules.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Server_Rules::base_path` | 25 | public static | high | covered | ContentConfigTest::test_server_rules |
| `AOUWAL_Server_Rules::error_document` | 38 | public static | high | covered | ContentConfigTest::test_server_rules |
| `AOUWAL_Server_Rules::apache` | 48 | public static | high | covered | ContentConfigTest::test_server_rules |
| `AOUWAL_Server_Rules::nginx` | 113 | public static | high | covered | ContentConfigTest::test_server_rules |

### includes/class-settings.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Settings::set_runtime` | 38 | public static | high | covered | EnvironmentSettingsTest::test_runtime_overrides |
| `AOUWAL_Settings::defaults` | 47 | public static | high | covered (indirect) | SettingsSanitizeTest::test_empty_input_defaults |
| `AOUWAL_Settings::all` | 132 | public static | high | covered | EnvironmentSettingsTest::test_settings_accessors |
| `AOUWAL_Settings::get` | 149 | public static | high | covered (indirect) | ActivationTest::test_default_settings |
| `AOUWAL_Settings::search_engine` | 165 | public static | high | covered | EnvironmentSettingsTest::test_settings_accessors |
| `AOUWAL_Settings::uploads_target` | 183 | public static | high | covered | EnvironmentSettingsTest::test_settings_accessors |
| `AOUWAL_Settings::notice` | 208 | protected static | high | covered (indirect) | SettingsSanitizeTest::test_uploads_path |
| `AOUWAL_Settings::sanitize` | 220 | public static | high | covered | SettingsSanitizeTest::test_booleans |
| `AOUWAL_Settings::sanitize_custom_headers` | 471 | protected static | high | covered (indirect) | SettingsSanitizeTest::test_custom_headers |
| `AOUWAL_Settings::additional_urls` | 524 | public static | high | covered | EnvironmentSettingsTest::test_line_lists |
| `AOUWAL_Settings::exclude_urls` | 533 | public static | high | covered | EnvironmentSettingsTest::test_line_lists |
| `AOUWAL_Settings::parse_lines` | 543 | private static | high | covered (indirect) | EnvironmentSettingsTest::test_line_lists |

### includes/class-static-server.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Static_Server::init` | 30 | public static | critical | covered | FilesystemBootstrapTest::test_static_hooks |
| `AOUWAL_Static_Server::enabled` | 47 | public static | critical | covered | StaticServerHeadersTest::test_enabled |
| `AOUWAL_Static_Server::ttl` | 56 | public static | critical | covered | StaticServerTest::test_ttl |
| `AOUWAL_Static_Server::maybe_serve` | 66 | public static | critical | covered | FilesystemBootstrapTest::test_no_job_is_served |
| `AOUWAL_Static_Server::should_bypass` | 134 | protected static | critical | covered | StaticServerTest::test_bypass_list |
| `AOUWAL_Static_Server::is_generated_file` | 168 | protected static | critical | covered | StaticServerTest::test_generated_files |
| `AOUWAL_Static_Server::request_relative_path` | 187 | protected static | critical | covered | StaticServerPathsTest::test_request_relative_path |
| `AOUWAL_Static_Server::etag` | 237 | protected static | critical | covered | StaticServerTest::test_etag_tracks_bytes |
| `AOUWAL_Static_Server::request_not_modified` | 268 | protected static | critical | covered | StaticServerTest::test_request_not_modified |
| `AOUWAL_Static_Server::serve_not_modified` | 311 | protected static | critical | manual | Browser 304 check (sends headers and exits) |
| `AOUWAL_Static_Server::serve` | 342 | protected static | critical | manual | Browser static serving check (sends headers and exits) |
| `AOUWAL_Static_Server::filter_api_headers` | 393 | protected static | critical | manual | Browser response-header check (operates on headers_list()) |
| `AOUWAL_Static_Server::split_link_header` | 428 | protected static | critical | covered | StaticServerHeadersTest::test_split_link_header |
| `AOUWAL_Static_Server::is_api_link` | 439 | protected static | critical | covered | StaticServerHeadersTest::test_is_api_link |
| `AOUWAL_Static_Server::mime_types` | 469 | protected static | critical | covered | StaticServerHeadersTest::test_mime_types |
| `AOUWAL_Static_Server::compressed_variant` | 506 | protected static | critical | covered | StaticServerTest::test_compressed_variant |
| `AOUWAL_Static_Server::stats` | 535 | public static | critical | covered | StaticServerHeadersTest::test_stats |
| `AOUWAL_Static_Server::schedule_refresh` | 581 | public static | critical | covered | StaticServerTest::test_schedule_refresh |
| `AOUWAL_Static_Server::refresh` | 596 | public static | critical | covered (indirect) | FilesystemBootstrapTest::test_disabled_static_mode |
| `AOUWAL_Static_Server::purge_cache` | 610 | public static | critical | covered | StaticServerTest::test_purge_cache |
| `AOUWAL_Static_Server::on_template_change` | 648 | public static | critical | covered | StaticServerTest::test_template_change_purges |
| `AOUWAL_Static_Server::on_post_change` | 669 | public static | critical | covered | StaticServerTest::test_post_change_deletes_stale_pages |

### includes/class-url-discovery.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_URL_Discovery::__construct` | 25 | public | high | covered | ExportEngineWiringTest::test_constructors |
| `AOUWAL_URL_Discovery::discover` | 34 | public | high | covered | ExportEngineWiringTest::test_full_discovery |
| `AOUWAL_URL_Discovery::discover_items` | 99 | public | high | covered | DiscoveryTest::test_posts_chunk_parity |
| `AOUWAL_URL_Discovery::discovery_tasks` | 129 | public | high | covered | DiscoveryTest::test_tasks |
| `AOUWAL_URL_Discovery::discover_chunk` | 158 | public | high | covered | DiscoveryTest::test_posts_chunk_parity |
| `AOUWAL_URL_Discovery::estimate_total` | 275 | public | high | covered | DiscoveryTest::test_estimate |
| `AOUWAL_URL_Discovery::modified_times` | 315 | protected | high | covered (indirect) | DiscoveryTest::test_posts_chunk_parity |
| `AOUWAL_URL_Discovery::make_item` | 345 | protected | high | covered (indirect) | DiscoveryTest::test_posts_chunk_parity |
| `AOUWAL_URL_Discovery::always_urls` | 375 | protected | high | covered (indirect) | DiscoveryTest::test_date_archives_and_home_pagination |
| `AOUWAL_URL_Discovery::post_fingerprints` | 404 | protected | high | covered (indirect) | DiscoveryTest::test_posts_chunk_parity |
| `AOUWAL_URL_Discovery::archive_fingerprints` | 457 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::term_sums` | 554 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::author_sums` | 585 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::archive_parent` | 619 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::get_post_ids` | 633 | protected | high | covered (indirect) | DiscoveryTest / ExportEngineWiringTest::test_full_discovery |
| `AOUWAL_URL_Discovery::discover_home_pagination` | 653 | protected | high | covered (indirect) | DiscoveryTest::test_date_archives_and_home_pagination |
| `AOUWAL_URL_Discovery::paginate` | 686 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::pagination_base` | 748 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::date_counts` | 765 | protected | high | covered (indirect) | DiscoveryTest::test_date_archives_and_home_pagination |
| `AOUWAL_URL_Discovery::discover_taxonomies` | 816 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::discover_authors` | 847 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::discover_dates` | 870 | protected | high | covered (indirect) | DiscoveryTest::test_date_archives_and_home_pagination |
| `AOUWAL_URL_Discovery::discover_feeds` | 918 | protected | high | covered (indirect) | DiscoveryTest::test_archive_pagination |
| `AOUWAL_URL_Discovery::normalize` | 970 | protected | high | covered (indirect) | DiscoveryTest::test_posts_chunk_parity |
| `AOUWAL_URL_Discovery::stats` | 989 | public | high | covered | MediaUtilitiesTest::test_discovery_stats |
| `AOUWAL_URL_Discovery::is_allowed` | 999 | public | high | covered | MediaUtilitiesTest::test_discovery_stats |

### includes/class-url-rules.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_URL_Rules::__construct` | 64 | public | high | covered | ContentConfigTest::test_rules_stats |
| `AOUWAL_URL_Rules::effective_text` | 77 | public static | high | covered | ContentConfigTest::test_legacy_and_effective_text |
| `AOUWAL_URL_Rules::legacy_text` | 89 | public static | high | covered | ContentConfigTest::test_legacy_and_effective_text |
| `AOUWAL_URL_Rules::sanitize_text` | 133 | public static | high | covered | ContentConfigTest::test_sanitize_text |
| `AOUWAL_URL_Rules::parse` | 187 | public static | high | covered | UrlRulesTest::test_parse_skips_invalid_lines |
| `AOUWAL_URL_Rules::parse_line` | 208 | protected static | high | covered (indirect) | UrlRulesTest::test_parse_skips_invalid_lines |
| `AOUWAL_URL_Rules::regex_valid` | 239 | protected static | high | covered (indirect) | UrlRulesTest::test_invalid_regex_is_ignored |
| `AOUWAL_URL_Rules::reset_stats` | 256 | public | high | covered | ContentConfigTest::test_rules_stats |
| `AOUWAL_URL_Rules::stats` | 270 | public | high | covered | UrlRulesTest::test_counters |
| `AOUWAL_URL_Rules::is_allowed` | 280 | public | high | covered | UrlRulesTest::test_exact_and_prefix |
| `AOUWAL_URL_Rules::evaluate` | 301 | public | high | covered | UrlRulesTest::test_rule_types |
| `AOUWAL_URL_Rules::relative_path` | 334 | public static | high | covered (indirect) | UrlRulesTest::test_rule_types |
| `AOUWAL_URL_Rules::matches` | 369 | protected static | high | covered (indirect) | UrlRulesTest::test_rule_types |
| `AOUWAL_URL_Rules::normalize_exact` | 419 | protected static | high | covered (indirect) | UrlRulesTest::test_exact_and_prefix |
| `AOUWAL_URL_Rules::normalize_prefix` | 436 | protected static | high | covered (indirect) | UrlRulesTest::test_exact_and_prefix |
| `AOUWAL_URL_Rules::glob_to_regex` | 453 | protected static | high | covered (indirect) | UrlRulesTest::test_rule_types |
| `AOUWAL_URL_Rules::query_matches` | 469 | protected static | high | covered (indirect) | UrlRulesTest::test_rule_types |
| `AOUWAL_URL_Rules::host_matches` | 506 | protected static | high | covered (indirect) | UrlRulesTest::test_rule_types |
| `AOUWAL_URL_Rules::summary_text` | 527 | public static | high | covered | ContentConfigTest::test_rules_stats |

### includes/class-webhooks.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Webhooks::events` | 33 | public static | critical | covered | WebhookConfigTest::test_events |
| `AOUWAL_Webhooks::hints` | 52 | public static | critical | covered | WebhookConfigTest::test_events |
| `AOUWAL_Webhooks::init` | 71 | public static | critical | covered | WebhookConfigTest::test_init |
| `AOUWAL_Webhooks::all` | 87 | public static | critical | covered (indirect) | WebhookTest::test_delivery |
| `AOUWAL_Webhooks::endpoints_for` | 98 | protected static | critical | covered | DeployHelpersTest::test_webhook_helpers |
| `AOUWAL_Webhooks::queue` | 120 | public static | critical | covered | WebhookEventsTest::test_finished_completed |
| `AOUWAL_Webhooks::payload` | 134 | protected static | critical | covered | DeployHelpersTest::test_webhook_helpers |
| `AOUWAL_Webhooks::on_started` | 157 | public static | critical | covered | WebhookEventsTest::test_lifecycle_events |
| `AOUWAL_Webhooks::on_finished` | 175 | public static | critical | covered | WebhookEventsTest::test_finished_completed |
| `AOUWAL_Webhooks::on_skipped` | 197 | public static | critical | covered | WebhookEventsTest::test_lifecycle_events |
| `AOUWAL_Webhooks::on_paused` | 207 | public static | critical | covered | WebhookEventsTest::test_lifecycle_events |
| `AOUWAL_Webhooks::on_cancelled` | 217 | public static | critical | covered | WebhookEventsTest::test_lifecycle_events |
| `AOUWAL_Webhooks::on_deploy` | 228 | public static | critical | covered | WebhookEventsTest::test_deploy_results |
| `AOUWAL_Webhooks::on_rollback` | 253 | public static | critical | covered | WebhookEventsTest::test_lifecycle_events |
| `AOUWAL_Webhooks::deliver` | 274 | public static | critical | covered | WebhookTest::test_delivery |
| `AOUWAL_Webhooks::backoff` | 380 | protected static | critical | covered | DeployHelpersTest::test_webhook_backoff |
| `AOUWAL_Webhooks::record` | 397 | protected static | critical | covered | DeployHelpersTest::test_webhook_helpers |
| `AOUWAL_Webhooks::test` | 418 | public static | critical | covered | WebhookConfigTest::test_test_endpoint |
| `AOUWAL_Webhooks::sanitize` | 521 | public static | critical | covered | WebhookConfigTest::test_sanitize |
| `AOUWAL_Webhooks::url_allowed` | 598 | protected static | critical | covered | DeployHelpersTest::test_webhook_urls |
| `AOUWAL_Webhooks::url_target` | 609 | protected static | critical | covered | DeployHelpersTest::test_webhook_urls |

### includes/class-woocommerce.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_WooCommerce::init` | 23 | public static | low | covered | UtilitiesTest::test_woocommerce_init |
| `AOUWAL_WooCommerce::active` | 33 | public static | low | covered | UtilitiesTest::test_notice_output |
| `AOUWAL_WooCommerce::recommended` | 42 | public static | low | covered | UtilitiesTest::test_woocommerce |
| `AOUWAL_WooCommerce::applied` | 61 | public static | low | covered | UtilitiesTest::test_woocommerce |
| `AOUWAL_WooCommerce::apply` | 83 | public static | low | covered | UtilitiesTest::test_woocommerce |
| `AOUWAL_WooCommerce::admin_notice` | 111 | public static | low | covered | UtilitiesTest::test_notice_output |
| `AOUWAL_WooCommerce::handle_preset` | 156 | public static | low | manual | UtilitiesTest covers the capability guard; the success path redirects and exits |

### includes/class-writer.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Writer::__construct` | 74 | public | critical | covered | FilesystemBootstrapTest::test_writer_bootstrap |
| `AOUWAL_Writer::set_output_dir` | 99 | public | critical | covered | WriterHelpersTest::test_paths_and_exists |
| `AOUWAL_Writer::abs_path` | 109 | public | critical | covered | WriterHelpersTest::test_paths_and_exists |
| `AOUWAL_Writer::is_internal_host` | 119 | public | critical | covered | WriterHelpersTest::test_internal_hosts |
| `AOUWAL_Writer::is_internal_url` | 133 | public | critical | covered | WriterHelpersTest::test_internal_hosts |
| `AOUWAL_Writer::strip_path_base` | 164 | public static | critical | covered | WriterHelpersTest::test_strip_path_base |
| `AOUWAL_Writer::strip_base` | 192 | protected | critical | covered (indirect) | WriterInternalsTest::test_clean_path |
| `AOUWAL_Writer::rewrite_uploads_path` | 219 | protected | critical | covered | WriterInternalsTest::test_rewrite_uploads_path |
| `AOUWAL_Writer::url_to_local_path` | 246 | public | critical | covered | WriterPathsTest::test_page_paths |
| `AOUWAL_Writer::file_extensions` | 330 | protected | critical | covered | WriterInternalsTest::test_extensions |
| `AOUWAL_Writer::looks_like_feed` | 395 | protected | critical | covered | WriterInternalsTest::test_feed_detection |
| `AOUWAL_Writer::clean_path` | 414 | protected | critical | covered | WriterInternalsTest::test_clean_path |
| `AOUWAL_Writer::relative_href` | 441 | public | critical | covered (indirect) | WriterPathsTest::test_relative_href |
| `AOUWAL_Writer::href` | 479 | public | critical | covered | WriterPathsTest::test_relative_href |
| `AOUWAL_Writer::ensure_dir_for` | 500 | public | critical | covered | WriterInternalsTest::test_ensure_dir_and_filesystem |
| `AOUWAL_Writer::gzip_available` | 513 | public static | critical | covered | WriterHelpersTest::test_stats_and_gzip_filter |
| `AOUWAL_Writer::reset_stats` | 529 | public | critical | covered | WriterHelpersTest::test_stats_and_gzip_filter |
| `AOUWAL_Writer::get_stats` | 543 | public | critical | covered | WriterHelpersTest::test_stats_and_gzip_filter |
| `AOUWAL_Writer::is_html_path` | 553 | protected | critical | covered | WriterInternalsTest::test_extensions |
| `AOUWAL_Writer::is_gzip_extension` | 563 | protected | critical | covered | WriterInternalsTest::test_extensions |
| `AOUWAL_Writer::write` | 582 | public | critical | covered | WriterPathsTest::test_write_and_gzip_sidecar |
| `AOUWAL_Writer::is_within_output_dir` | 628 | protected | critical | covered (indirect) | WriterPathsTest::test_refuses_traversal_and_control_characters |
| `AOUWAL_Writer::filesystem` | 681 | protected | critical | covered (indirect) | FilesystemBootstrapTest::test_writer_bootstrap |
| `AOUWAL_Writer::filesystem_instance` | 693 | public static | critical | covered | WriterInternalsTest::test_ensure_dir_and_filesystem |
| `AOUWAL_Writer::exists` | 716 | public | critical | covered | WriterHelpersTest::test_paths_and_exists |
| `AOUWAL_Writer::copy_dir` | 731 | public | critical | covered | WriterHelpersTest::test_copy_dir |
| `AOUWAL_Writer::copy_tree` | 765 | protected | critical | covered (indirect) | WriterHelpersTest::test_copy_dir |
| `AOUWAL_Writer::delete_local` | 809 | public | critical | covered | WriterPathsTest::test_refuses_traversal_and_control_characters |

### includes/class-zip.php

| Function | Line | Visibility | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `AOUWAL_Zip::available` | 20 | public static | critical | covered | FilesystemBootstrapTest::test_zip_helpers |
| `AOUWAL_Zip::manifest` | 34 | public | critical | covered | ZipTest::test_manifest_chunks_and_verify |
| `AOUWAL_Zip::zip_chunk` | 105 | public | critical | covered | ZipTest::test_manifest_chunks_and_verify |
| `AOUWAL_Zip::verify` | 214 | public | critical | covered | ZipTest::test_manifest_chunks_and_verify |
| `AOUWAL_Zip::delete_manifest` | 233 | public | critical | covered | ZipTest::test_manifest_chunks_and_verify |
| `AOUWAL_Zip::zip_dir` | 257 | public | critical | covered | ZipTest::test_zip_dir |
| `AOUWAL_Zip::delete_partial_zip` | 341 | protected | critical | covered | FilesystemBootstrapTest::test_zip_helpers |

## JavaScript functions and handlers

Parsed from `admin/assets` and `assets` with `@babel/parser`: every named function, function expression, arrow function, anonymous callback, event registration and ready callback is listed. Named functions and handlers must be executed by the Jest coverage run; a callback without its own entry inherits the nearest named parent.

### admin/assets/deploy.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 2 | function | high | covered | deploy.test.js::locks saving when a connection value changes |
| `fmt` | 8 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `show` | 12 | function | high | covered | deploy.test.js::tests the target, unlocks saving and updates the status |
| `showResults` | 24 | function | high | covered | deploy.test.js::deploys the finished export after confirmation |
| `callback:showResults#1` | 29 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:showResults#2` | 55 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `busy` | 79 | function | high | covered | deploy.test.js::deploys the finished export after confirmation |
| `runProgress` | 84 | function | high | covered (indirect) | deploy.test.js::locks saving when a connection value changes |
| `lockSave` | 102 | function | high | covered | deploy.test.js::locks saving when a connection value changes |
| `setStatus` | 109 | function | high | covered | deploy.test.js::tests the target, unlocks saving and updates the status |
| `progress` | 119 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `progressWaiting` | 132 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `progressDone` | 136 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `progressError` | 142 | function | high | covered | deploy.test.js::reports a refused GitHub account check |
| `repoSelect` | 146 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `syncRepoFields` | 151 | function | high | covered | deploy.test.js::syncs the owner and branch when another repository is selected |
| `fillRepos` | 173 | function | high | covered | deploy.test.js::keeps a stored repository the token can no longer see |
| `callback:fillRepos#1` | 190 | anonymous callback | high | covered (indirect) | deploy.test.js::keeps a stored repository the token can no longer see |
| `callback:fillRepos#2` | 198 | anonymous callback | high | covered (indirect) | deploy.test.js::keeps a stored repository the token can no longer see |
| `testBox` | 244 | function | high | covered | deploy.test.js::tests the target, unlocks saving and updates the status |
| `runTest` | 256 | function | high | covered | deploy.test.js::tests the target, unlocks saving and updates the status |
| `callback:runTest#1` | 278 | anonymous callback | high | covered (indirect) | deploy.test.js::tests the target, unlocks saving and updates the status |
| `callback:runTest#2` | 300 | anonymous callback | high | covered (indirect) | deploy.test.js::tests the target, unlocks saving and updates the status |
| `callback:runTest#3` | 305 | anonymous callback | high | covered (indirect) | deploy.test.js::tests the target, unlocks saving and updates the status |
| `verifyRepo` | 313 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `callback:verifyRepo#1` | 319 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `autoSave` | 334 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `hasStepTwo` | 344 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `revealCredentials` | 349 | function | high | covered | deploy.test.js::reveals the credential fields for each provider |
| `ready` | 355 | function | high | covered | deploy.test.js::locks saving when a connection value changes |
| `on:change:form.aouwal-deploy-target-form input[type="checkbox"][id$="_enabled"]` | 356 | function | high | covered | deploy.test.js::follows the enabled checkbox in the status pill |
| `on:input change:form.aouwal-deploy-target-form .aouwal-connection-field` | 370 | function | high | covered | deploy.test.js::locks saving when a connection value changes |
| `on:click:.aouwal-deploy-test-target` | 374 | function | high | covered | deploy.test.js::tests the target, unlocks saving and updates the status |
| `on:click:.aouwal-deploy-github-check` | 379 | function | high | covered | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `callback:on:click:.aouwal-deploy-github-check#1` | 393 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `callback:on:click:.aouwal-deploy-github-check#2` | 423 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `callback:on:click:.aouwal-deploy-github-check#3` | 426 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the repositories, verifies the selection and saves it |
| `on:change:#aouwal_github_repo` | 433 | function | high | covered | deploy.test.js::syncs the owner and branch when another repository is selected |
| `on:change:#aouwal_github_branch` | 439 | function | high | covered | deploy.test.js::syncs the owner and branch when another repository is selected |
| `on:click:.aouwal-github-change-credentials` | 446 | function | high | covered | deploy.test.js::reveals the credential fields for each provider |
| `syncPrune` | 454 | function | high | covered | deploy.test.js::only enables pruning inside a repository folder |
| `cfSelect` | 468 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `cfProgress` | 472 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `fillProjects` | 489 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `callback:fillProjects#1` | 503 | anonymous callback | high | covered (indirect) | deploy.test.js::fills the Cloudflare projects and opens step two |
| `verifyProject` | 528 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `callback:verifyProject#1` | 534 | anonymous callback | high | covered (indirect) | deploy.test.js::fills the Cloudflare projects and opens step two |
| `on:click:.aouwal-deploy-cloudflare-check` | 547 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `callback:on:click:.aouwal-deploy-cloudflare-check#1` | 561 | anonymous callback | high | covered (indirect) | deploy.test.js::fills the Cloudflare projects and opens step two |
| `callback:on:click:.aouwal-deploy-cloudflare-check#2` | 583 | anonymous callback | high | covered (indirect) | deploy.test.js::fills the Cloudflare projects and opens step two |
| `callback:on:click:.aouwal-deploy-cloudflare-check#3` | 586 | anonymous callback | high | covered (indirect) | deploy.test.js::fills the Cloudflare projects and opens step two |
| `on:change:#aouwal_cloudflare_project` | 592 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `on:change:#aouwal_cloudflare_branch` | 596 | function | high | covered | deploy.test.js::fills the Cloudflare projects and opens step two |
| `on:click:.aouwal-cloudflare-project-toggle` | 602 | function | high | covered | deploy.test.js::switches the Cloudflare project field to manual entry and back |
| `callback:on:click:.aouwal-cloudflare-project-toggle#1` | 619 | anonymous callback | high | covered (indirect) | deploy.test.js::switches the Cloudflare project field to manual entry and back |
| `on:click:.aouwal-cloudflare-change-credentials` | 636 | function | high | covered | deploy.test.js::reveals the credential fields for each provider |
| `callback:ready#1` | 652 | anonymous callback | high | covered (indirect) | deploy.test.js::locks saving when a connection value changes |
| `nfSelect` | 662 | function | high | covered | deploy.test.js::loads the Netlify sites and verifies the selection |
| `nfProgress` | 666 | function | high | covered | deploy.test.js::loads the Netlify sites and verifies the selection |
| `fillSites` | 681 | function | high | covered | deploy.test.js::loads the Netlify sites and verifies the selection |
| `callback:fillSites#1` | 695 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the Netlify sites and verifies the selection |
| `verifySite` | 721 | function | high | covered | deploy.test.js::loads the Netlify sites and verifies the selection |
| `callback:verifySite#1` | 727 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the Netlify sites and verifies the selection |
| `on:click:.aouwal-deploy-netlify-check` | 739 | function | high | covered | deploy.test.js::loads the Netlify sites and verifies the selection |
| `callback:on:click:.aouwal-deploy-netlify-check#1` | 753 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the Netlify sites and verifies the selection |
| `callback:on:click:.aouwal-deploy-netlify-check#2` | 775 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the Netlify sites and verifies the selection |
| `callback:on:click:.aouwal-deploy-netlify-check#3` | 778 | anonymous callback | high | covered (indirect) | deploy.test.js::loads the Netlify sites and verifies the selection |
| `on:change:#aouwal_netlify_site_id` | 784 | function | high | covered | deploy.test.js::loads the Netlify sites and verifies the selection |
| `on:change:#aouwal_netlify_site_manual` | 791 | function | high | covered | deploy.test.js::rejects a bare Netlify site name |
| `callback:on:change:#aouwal_netlify_site_manual#1` | 805 | anonymous callback | high | covered (indirect) | deploy.test.js::rejects a bare Netlify site name |
| `on:click:.aouwal-netlify-site-toggle` | 824 | function | high | covered | deploy.test.js::switches the Netlify site field to manual entry and back |
| `callback:on:click:.aouwal-netlify-site-toggle#1` | 841 | anonymous callback | high | covered (indirect) | deploy.test.js::switches the Netlify site field to manual entry and back |
| `on:click:.aouwal-netlify-change-credentials` | 858 | function | high | covered | deploy.test.js::reveals the credential fields for each provider |
| `callback:ready#2` | 873 | anonymous callback | high | covered (indirect) | deploy.test.js::locks saving when a connection value changes |
| `on:change:#aouwal_github_repo_manual` | 882 | function | high | covered | deploy.test.js::accepts owner/repository in the manual repository field |
| `on:click:.aouwal-github-repo-toggle` | 896 | function | high | covered | deploy.test.js::accepts owner/repository in the manual repository field |
| `callback:on:click:.aouwal-github-repo-toggle#1` | 911 | anonymous callback | high | covered (indirect) | deploy.test.js::accepts owner/repository in the manual repository field |
| `callback:ready#3` | 935 | anonymous callback | high | covered (indirect) | deploy.test.js::locks saving when a connection value changes |
| `deploy` | 943 | function | high | covered | deploy.test.js::deploys the finished export after confirmation |
| `stopPolling` | 958 | function | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `pollProgress` | 965 | function | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:pollProgress#1` | 973 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:pollProgress#2` | 984 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:deploy#1` | 998 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:callback:deploy#1#1` | 1004 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:deploy#2` | 1024 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `callback:deploy#3` | 1029 | anonymous callback | high | covered (indirect) | deploy.test.js::deploys the finished export after confirmation |
| `on:click:.aouwal-overview-deploy-toggle` | 1035 | function | high | covered | deploy.test.js::toggles the overview deploy panel |
| `on:click:.aouwal-deploy-target` | 1043 | function | high | covered | deploy.test.js::deploys the finished export after confirmation |
| `on:click:.aouwal-copy` | 1049 | function | high | covered | deploy.test.js::copies server rules and confirms with a toast |
| `done` | 1056 | function | high | covered | deploy.test.js::copies server rules and confirms with a toast |
| `callback:done#1` | 1062 | anonymous callback | high | covered (indirect) | deploy.test.js::copies server rules and confirms with a toast |

### admin/assets/export.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 2 | function | high | covered | export.test.js::asks for the current status on load |
| `storedLines` | 10 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `persistLines` | 19 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `log` | 26 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:log#1` | 33 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:log#2` | 39 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `phase` | 47 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `setCounts` | 51 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `setButtons` | 71 | function | high | covered | export.test.js::starts the other-tab watcher for a running job |
| `notice` | 108 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `describeFailure` | 115 | function | high | covered | export.test.js::renders the server message when start is refused |
| `fail` | 134 | function | high | covered | export.test.js::renders the server message when start is refused |
| `showCancelled` | 142 | function | high | covered | export.test.js::shows a cancelled export and reports a failed cancel request |
| `showPaused` | 151 | function | high | covered | export.test.js::pauses, resumes and retries a stored job |
| `finalize` | 157 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:finalize#1` | 163 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:finalize#2` | 202 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `runBatch` | 209 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:runBatch#1` | 215 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:runBatch#2` | 240 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `watchProgress` | 257 | function | high | covered | export.test.js::starts the other-tab watcher for a running job |
| `callback:watchProgress#1` | 269 | anonymous callback | high | covered (indirect) | export.test.js::starts the other-tab watcher for a running job |
| `callback:callback:watchProgress#1#1` | 276 | anonymous callback | high | covered (indirect) | export.test.js::starts the other-tab watcher for a running job |
| `stopWatching` | 333 | function | high | covered | export.test.js::pauses, resumes and retries a stored job |
| `attach` | 347 | function | high | covered | export.test.js::starts the other-tab watcher for a running job |
| `ready` | 392 | function | high | covered | export.test.js::asks for the current status on load |
| `on:click:#aouwal-start` | 393 | function | high | covered | export.test.js::posts aouwal_start after confirmation |
| `startRun` | 407 | function | high | covered | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:startRun#1` | 423 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `callback:startRun#2` | 436 | anonymous callback | high | covered (indirect) | export.test.js::drives the batch loop, finalizes and links the download |
| `on:click:#aouwal-pause` | 441 | function | high | covered | export.test.js::pauses, resumes and retries a stored job |
| `callback:on:click:#aouwal-pause#1` | 448 | anonymous callback | high | covered (indirect) | export.test.js::pauses, resumes and retries a stored job |
| `callback:on:click:#aouwal-pause#2` | 456 | anonymous callback | high | covered (indirect) | export.test.js::pauses, resumes and retries a stored job |
| `on:click:#aouwal-resume` | 462 | function | high | covered | export.test.js::pauses, resumes and retries a stored job |
| `callback:on:click:#aouwal-resume#1` | 472 | anonymous callback | high | covered (indirect) | export.test.js::pauses, resumes and retries a stored job |
| `callback:on:click:#aouwal-resume#2` | 482 | anonymous callback | high | covered (indirect) | export.test.js::pauses, resumes and retries a stored job |
| `on:click:#aouwal-cancel` | 487 | function | high | covered | export.test.js::shows a cancelled export and reports a failed cancel request |
| `callback:on:click:#aouwal-cancel#1` | 501 | anonymous callback | high | covered (indirect) | export.test.js::shows a cancelled export and reports a failed cancel request |
| `callback:on:click:#aouwal-cancel#2` | 510 | anonymous callback | high | covered (indirect) | export.test.js::shows a cancelled export and reports a failed cancel request |
| `on:click:#aouwal-retry` | 517 | function | high | covered | export.test.js::pauses, resumes and retries a stored job |
| `callback:on:click:#aouwal-retry#1` | 537 | anonymous callback | high | covered (indirect) | export.test.js::pauses, resumes and retries a stored job |
| `callback:on:click:#aouwal-retry#2` | 545 | anonymous callback | high | covered (indirect) | export.test.js::pauses, resumes and retries a stored job |
| `callback:ready#1` | 551 | anonymous callback | high | covered (indirect) | export.test.js::asks for the current status on load |

### admin/assets/multisite.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 2 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `fmt` | 8 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `callback:fmt#1` | 10 | anonymous callback | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `progress` | 16 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `clearResult` | 33 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `notice` | 37 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `callback:notice#1` | 47 | anonymous callback | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `busy` | 60 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `post` | 64 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `errorText` | 68 | function | high | covered | multisite.test.js::reports a refused site export and transport failure |
| `phaseLabel` | 75 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `percentFromCounts` | 89 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `finishSite` | 99 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `runSite` | 118 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `callback:runSite#1` | 124 | anonymous callback | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `step` | 133 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `callback:step#1` | 135 | anonymous callback | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `callback:step#2` | 162 | anonymous callback | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `callback:runSite#2` | 171 | anonymous callback | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `runNetwork` | 178 | function | high | covered | multisite.test.js::runs a network export to completion |
| `failNetwork` | 186 | function | high | covered | multisite.test.js::reports a failed network export |
| `finishNetwork` | 192 | function | high | covered | multisite.test.js::runs a network export to completion |
| `applyNetworkState` | 206 | function | high | covered | multisite.test.js::runs a network export to completion |
| `networkStep` | 220 | function | high | covered | multisite.test.js::runs a network export to completion |
| `callback:networkStep#1` | 222 | anonymous callback | high | covered (indirect) | multisite.test.js::runs a network export to completion |
| `callback:networkStep#2` | 240 | anonymous callback | high | covered (indirect) | multisite.test.js::runs a network export to completion |
| `callback:runNetwork#1` | 246 | anonymous callback | high | covered (indirect) | multisite.test.js::runs a network export to completion |
| `callback:runNetwork#2` | 254 | anonymous callback | high | covered (indirect) | multisite.test.js::runs a network export to completion |
| `ready` | 259 | function | high | covered (indirect) | multisite.test.js::exports one site with progress and result links |
| `on:click:.aouwal-ms-site-export` | 260 | function | high | covered | multisite.test.js::exports one site with progress and result links |
| `on:click:.aouwal-ms-network-export` | 268 | function | high | covered | multisite.test.js::runs a network export to completion |

### admin/assets/operations.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 2 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `ops` | 8 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `text` | 12 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `post` | 17 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `errorMessage` | 24 | function | high | covered | operations.test.js::shows the server message when a restore is refused |
| `flash` | 31 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `notify` | 37 | function | high | covered | operations.test.js::reports a refused rollback through a toast |
| `panel` | 43 | function | high | covered | operations.test.js::renders an integrity report with its issues |
| `table` | 61 | function | high | covered | operations.test.js::renders an integrity report with its issues |
| `callback:table#1` | 68 | anonymous callback | high | covered (indirect) | operations.test.js::renders an integrity report with its issues |
| `tableHtml` | 82 | function | high | covered | operations.test.js::renders an integrity report with its issues |
| `compatTable` | 87 | function | high | covered (indirect) | operations.test.js::restores a finished export and reloads |
| `callback:compatTable#1` | 95 | anonymous callback | high | covered (indirect) | operations.test.js::restores a finished export and reloads |
| `renderVerify` | 107 | function | high | covered | operations.test.js::renders an integrity report with its issues |
| `renderAudit` | 125 | function | high | covered | operations.test.js::renders the audit result with JSON and CSV download links |
| `compareDownload` | 152 | function | high | covered | operations.test.js::renders a comparison summary and the download URLs |
| `renderCompare` | 159 | function | high | covered | operations.test.js::renders a comparison summary and the download URLs |
| `group` | 171 | function | high | covered | operations.test.js::renders a comparison summary and the download URLs |
| `callback:group#1` | 179 | anonymous callback | high | covered (indirect) | operations.test.js::renders a comparison summary and the download URLs |
| `loadPages` | 204 | function | high | covered | operations.test.js::loads the page list and preselects the home page |
| `callback:loadPages#1` | 214 | anonymous callback | high | covered (indirect) | operations.test.js::loads the page list and preselects the home page |
| `callback:callback:loadPages#1#1` | 219 | anonymous callback | high | covered (indirect) | operations.test.js::loads the page list and preselects the home page |
| `previewUrl` | 231 | function | high | covered | operations.test.js::explains that a preview needs a page and fills both frames |
| `setupSync` | 239 | function | high | manual | The scroll sync runs inside two same-origin preview iframes; the procedure is in the manual table |
| `callback:setupSync#1` | 244 | anonymous callback | high | manual | The scroll sync runs inside two same-origin preview iframes; the procedure is in the manual table |
| `listen:load:frame` | 246 | function | high | manual | Iframe load handler for the preview scroll sync; covered by the same manual procedure |
| `listen:scroll:doc` | 248 | function | high | manual | Preview iframe scroll handler; covered by the same manual procedure |
| `updatePreviewLabel` | 267 | function | high | covered | operations.test.js::explains that a preview needs a page and fills both frames |
| `runPreview` | 272 | function | high | covered | operations.test.js::explains that a preview needs a page and fills both frames |
| `ready` | 295 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `on:click:.aouwal-restore` | 296 | function | high | covered | operations.test.js::restores a finished export and reloads |
| `callback:on:click:.aouwal-restore#1` | 303 | anonymous callback | high | covered (indirect) | operations.test.js::restores a finished export and reloads |
| `callback:on:click:.aouwal-restore#2` | 312 | anonymous callback | high | covered (indirect) | operations.test.js::restores a finished export and reloads |
| `on:click:#aouwal-restore-latest` | 318 | function | high | covered | operations.test.js::restores the newest export again |
| `callback:on:click:#aouwal-restore-latest#1` | 322 | anonymous callback | high | covered (indirect) | operations.test.js::restores the newest export again |
| `on:click:.aouwal-verify` | 332 | function | high | covered | operations.test.js::renders an integrity report with its issues |
| `callback:on:click:.aouwal-verify#1` | 337 | anonymous callback | high | covered (indirect) | operations.test.js::renders an integrity report with its issues |
| `callback:on:click:.aouwal-verify#2` | 345 | anonymous callback | high | covered (indirect) | operations.test.js::renders an integrity report with its issues |
| `on:click:.aouwal-audit` | 351 | function | high | covered | operations.test.js::renders the audit result with JSON and CSV download links |
| `callback:on:click:.aouwal-audit#1` | 356 | anonymous callback | high | covered (indirect) | operations.test.js::renders the audit result with JSON and CSV download links |
| `callback:on:click:.aouwal-audit#2` | 364 | anonymous callback | high | covered (indirect) | operations.test.js::renders the audit result with JSON and CSV download links |
| `on:click:#aouwal-compare` | 370 | function | high | covered | operations.test.js::renders a comparison summary and the download URLs |
| `callback:on:click:#aouwal-compare#1` | 381 | anonymous callback | high | covered (indirect) | operations.test.js::renders a comparison summary and the download URLs |
| `callback:on:click:#aouwal-compare#2` | 389 | anonymous callback | high | covered (indirect) | operations.test.js::renders a comparison summary and the download URLs |
| `on:change:#aouwal-compare-a` | 397 | function | high | covered | operations.test.js::loads the page list and preselects the home page |
| `on:change:#aouwal-preview-overlay` | 402 | function | high | covered | operations.test.js::explains that a preview needs a page and fills both frames |
| `on:click:.aouwal-delete-export` | 410 | function | high | covered | operations.test.js::asks again with force when the export is a rollback candidate |
| `send` | 425 | function | high | covered | operations.test.js::asks again with force when the export is a rollback candidate |
| `callback:send#1` | 428 | anonymous callback | high | covered (indirect) | operations.test.js::asks again with force when the export is a rollback candidate |
| `callback:send#2` | 441 | anonymous callback | high | covered (indirect) | operations.test.js::asks again with force when the export is a rollback candidate |
| `on:click:#aouwal-delete-old` | 450 | function | high | covered | operations.test.js::deletes the other exports after confirmation |
| `callback:on:click:#aouwal-delete-old#1` | 456 | anonymous callback | high | covered (indirect) | operations.test.js::deletes the other exports after confirmation |
| `callback:on:click:#aouwal-delete-old#2` | 465 | anonymous callback | high | covered (indirect) | operations.test.js::deletes the other exports after confirmation |
| `on:click:.aouwal-rollback` | 471 | function | high | covered | operations.test.js::rolls a publication back and reloads after the success toast |
| `callback:on:click:.aouwal-rollback#1` | 480 | anonymous callback | high | covered (indirect) | operations.test.js::rolls a publication back and reloads after the success toast |
| `callback:callback:on:click:.aouwal-rollback#1#1` | 489 | anonymous callback | high | covered (indirect) | operations.test.js::rolls a publication back and reloads after the success toast |
| `callback:on:click:.aouwal-rollback#2` | 496 | anonymous callback | high | covered (indirect) | operations.test.js::rolls a publication back and reloads after the success toast |

### admin/assets/rules.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 9 | function | high | covered | rules.test.js::asks for a URL before sending a request |
| `render` | 23 | function | high | covered | rules.test.js::posts the URL and the current rules text |
| `run` | 28 | function | high | covered | rules.test.js::asks for a URL before sending a request |
| `callback:run#1` | 56 | anonymous callback | high | covered (indirect) | rules.test.js::asks for a URL before sending a request |
| `callback:run#2` | 59 | anonymous callback | high | covered (indirect) | rules.test.js::asks for a URL before sending a request |
| `callback:run#3` | 65 | anonymous callback | high | covered (indirect) | rules.test.js::asks for a URL before sending a request |
| `callback:run#4` | 68 | anonymous callback | high | covered (indirect) | rules.test.js::asks for a URL before sending a request |
| `listen:keydown:input` | 75 | function | high | covered | rules.test.js::runs when Enter is pressed in the URL field |

### admin/assets/ui.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 2 | function | high | covered | ui.test.js::renders a toast in a container it creates and closes on demand |
| `container` | 8 | function | high | covered | ui.test.js::renders a toast in a container it creates and closes on demand |
| `toast` | 16 | function | high | covered | ui.test.js::renders a toast in a container it creates and closes on demand |
| `callback:toast#1` | 32 | anonymous callback | high | covered (indirect) | ui.test.js::renders a toast in a container it creates and closes on demand |
| `callback:callback:toast#1#1` | 34 | anonymous callback | high | covered (indirect) | ui.test.js::renders a toast in a container it creates and closes on demand |
| `on:click:.aouwal-toast-close` | 39 | function | high | covered | ui.test.js::renders a toast in a container it creates and closes on demand |
| `flash` | 45 | function | high | covered | ui.test.js::stores a flash message and shows it after the next load |
| `ready` | 51 | function | high | covered | ui.test.js::renders a toast in a container it creates and closes on demand |
| `callback:ready#1` | 77 | anonymous callback | high | covered (indirect) | ui.test.js::renders a toast in a container it creates and closes on demand |
| `on:change input::input` | 93 | function | high | covered | ui.test.js::tracks unsaved settings and warns before leaving |
| `on:submit:$settings` | 97 | function | high | covered | ui.test.js::tracks unsaved settings and warns before leaving |
| `on:beforeunload:window` | 101 | function | high | covered | ui.test.js::tracks unsaved settings and warns before leaving |
| `callback:ready#2` | 123 | anonymous callback | high | covered (indirect) | ui.test.js::renders a toast in a container it creates and closes on demand |
| `on:click:[data-aouwal-expand]` | 144 | function | high | covered | ui.test.js::builds collapsible sections with expand, collapse and search |
| `on:click:[data-aouwal-collapse]` | 147 | function | high | covered | ui.test.js::builds collapsible sections with expand, collapse and search |
| `on:input:.aouwal-settings-search` | 150 | function | high | covered | ui.test.js::builds collapsible sections with expand, collapse and search |
| `callback:on:input:.aouwal-settings-search#1` | 152 | anonymous callback | high | covered (indirect) | ui.test.js::builds collapsible sections with expand, collapse and search |
| `syncCommentsProvider` | 166 | function | high | covered | ui.test.js::shows only the fields for the selected comments provider |
| `sync` | 173 | function | high | covered | ui.test.js::shows only the fields for the selected comments provider |
| `syncSearchEngine` | 185 | function | high | covered | ui.test.js::shows only the options for the selected search engine |
| `sync #2` | 192 | function | high | covered | ui.test.js::shows only the options for the selected search engine |
| `syncSettingsPanels` | 210 | function | high | covered | ui.test.js::shows only the options for the selected search engine |

### assets/search.js

| Handler | Line | Kind | Risk | Status | Tests |
|---|---:|---|---|---|---|
| `iife` | 7 | function | medium | covered | search.test.js::builds the search controls and loads the index on focus |
| `load` | 24 | function | medium | covered | search.test.js::builds the search controls and loads the index on focus |
| `callback:load#1` | 29 | anonymous callback | medium | covered (indirect) | search.test.js::builds the search controls and loads the index on focus |
| `callback:load#2` | 35 | anonymous callback | medium | covered (indirect) | search.test.js::builds the search controls and loads the index on focus |
| `callback:load#3` | 39 | anonymous callback | medium | covered (indirect) | search.test.js::builds the search controls and loads the index on focus |
| `score` | 46 | function | medium | covered | search.test.js::ranks title matches above body matches |
| `linkFor` | 67 | function | medium | covered | search.test.js::renders matches with links and excerpts |
| `render` | 72 | function | medium | covered | search.test.js::renders matches with links and excerpts |
| `callback:render#1` | 97 | anonymous callback | medium | covered (indirect) | search.test.js::renders matches with links and excerpts |
| `callback:render#2` | 110 | anonymous callback | medium | covered (indirect) | search.test.js::renders matches with links and excerpts |
| `callback:iife#1` | 127 | anonymous callback | medium | covered (indirect) | search.test.js::builds the search controls and loads the index on focus |
| `run` | 148 | function | medium | covered | search.test.js::renders matches with links and excerpts |
| `callback:run#1` | 155 | anonymous callback | medium | covered (indirect) | search.test.js::renders matches with links and excerpts |
| `listen:input:input` | 160 | function | medium | covered | search.test.js::renders matches with links and excerpts |
