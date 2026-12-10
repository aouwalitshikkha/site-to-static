# QA backlog by feature group

Mapped from `docs/qa/function-inventory.md` at the current QA head. This is a planning document, not a claim that every listed function needs a new test.

Only `not tested` entries are listed. Covered entries are excluded to avoid duplicate work. Entries marked **verify indirect coverage** are protected/private helpers inside a class whose public flow is already covered; confirm the helper is actually reached before writing a new test.

## Summary

| Group | Feature | Priority | Not tested | Critical | High | Medium | Low | Verify indirect |
|---|---|---|---:|---:|---:|---:|---:|---:|
| 1 | Security and permissions | P0 | 22 | 9 | 13 | 0 | 0 | 2 |
| 2 | Filesystem and paths | P0 | 31 | 11 | 0 | 20 | 0 | 6 |
| 3 | Export engine | P0 | 71 | 9 | 50 | 12 | 0 | 52 |
| 4 | Export state and recovery | P0 | 64 | 51 | 0 | 13 | 0 | 50 |
| 5 | Deployment | P0 | 66 | 66 | 0 | 0 | 0 | 54 |
| 6 | URL and content handling | P1 | 47 | 5 | 33 | 9 | 0 | 13 |
| 7 | Admin settings | P1 | 63 | 2 | 47 | 14 | 0 | 3 |
| 9 | Utilities and helpers | P2 | 37 | 0 | 0 | 17 | 20 | 0 |
| 10 | Release and regression | P0 | 26 | 0 | 26 | 0 | 0 | 0 |

Group 8 has no function-level rows: compatibility is a CI matrix task. Group 10 lists CLI helpers; the rest of release work is the manual checklist plus the stress workflow.

## Suggested order

1. Group 1, security and permissions.
2. Group 2, filesystem and paths.
3. Group 3, export engine.
4. Group 4, export state and recovery.
5. Group 5, deployment.
6. Groups 6 to 10, content, admin, compatibility, utilities and release.

## Group 1 - Security and permissions (P0)

Focus: Nonce/capability, outbound URL policy, secret redaction, input validation.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Network::value` | includes/class-network.php | 57 | critical | protected static | verify indirect coverage |
| `AOUWAL_Network::username` | includes/class-network.php | 264 | critical | public static | explicit test needed |
| `AOUWAL_Network::resolve_ip` | includes/class-network.php | 418 | critical | public static | explicit test needed |
| `AOUWAL_Network::resolve_ips` | includes/class-network.php | 429 | critical | public static | explicit test needed |
| `AOUWAL_Network::selected_transport` | includes/class-network.php | 584 | critical | public static | explicit test needed |
| `AOUWAL_Network::transport_can_pin` | includes/class-network.php | 621 | critical | public static | explicit test needed |
| `AOUWAL_Network::is_loopback_target` | includes/class-network.php | 674 | critical | public static | explicit test needed |
| `AOUWAL_Network::pin_curl` | includes/class-network.php | 697 | critical | public static | explicit test needed |
| `AOUWAL_Network::key` | includes/class-network.php | 732 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_API::init` | includes/class-rest-api.php | 28 | high | public static | explicit test needed |
| `AOUWAL_REST_API::register` | includes/class-rest-api.php | 37 | high | public static | explicit test needed |
| `AOUWAL_REST_API::validate_job_id` | includes/class-rest-api.php | 202 | high | public static | explicit test needed |
| `AOUWAL_REST_API::start_export` | includes/class-rest-api.php | 212 | high | public static | explicit test needed |
| `AOUWAL_REST_API::status` | includes/class-rest-api.php | 243 | high | public static | explicit test needed |
| `AOUWAL_REST_API::batch` | includes/class-rest-api.php | 255 | high | public static | explicit test needed |
| `AOUWAL_REST_API::export_action` | includes/class-rest-api.php | 298 | high | public static | explicit test needed |
| `AOUWAL_REST_API::exports` | includes/class-rest-api.php | 336 | high | public static | explicit test needed |
| `AOUWAL_REST_API::deploy` | includes/class-rest-api.php | 362 | high | public static | explicit test needed |
| `AOUWAL_REST_API::rollback` | includes/class-rest-api.php | 408 | high | public static | explicit test needed |
| `AOUWAL_REST_API::verify` | includes/class-rest-api.php | 427 | high | public static | explicit test needed |
| `AOUWAL_REST_API::summary` | includes/class-rest-api.php | 453 | high | protected static | explicit test needed |
| `AOUWAL_REST_API::error` | includes/class-rest-api.php | 482 | high | protected static | explicit test needed |

## Group 2 - Filesystem and paths (P0)

Focus: Traversal/symlink containment, WP_Filesystem writes and deletes, path mapping.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Static_Server::init` | includes/class-static-server.php | 30 | critical | public static | explicit test needed |
| `AOUWAL_Static_Server::maybe_serve` | includes/class-static-server.php | 66 | critical | public static | explicit test needed |
| `AOUWAL_Static_Server::serve_not_modified` | includes/class-static-server.php | 311 | critical | protected static | verify indirect coverage |
| `AOUWAL_Static_Server::serve` | includes/class-static-server.php | 342 | critical | protected static | verify indirect coverage |
| `AOUWAL_Static_Server::filter_api_headers` | includes/class-static-server.php | 393 | critical | protected static | verify indirect coverage |
| `AOUWAL_Static_Server::refresh` | includes/class-static-server.php | 596 | critical | public static | explicit test needed |
| `AOUWAL_Writer::__construct` | includes/class-writer.php | 74 | critical | public | explicit test needed |
| `AOUWAL_Writer::filesystem` | includes/class-writer.php | 681 | critical | protected | verify indirect coverage |
| `AOUWAL_Writer::copy_tree` | includes/class-writer.php | 765 | critical | protected | verify indirect coverage |
| `AOUWAL_Zip::available` | includes/class-zip.php | 20 | critical | public static | explicit test needed |
| `AOUWAL_Zip::delete_partial_zip` | includes/class-zip.php | 328 | critical | protected | verify indirect coverage |
| `AOUWAL_Export_Inspector::jobs` | includes/class-export-inspector.php | 37 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::dir_bytes` | includes/class-export-inspector.php | 82 | medium | protected static | explicit test needed |
| `AOUWAL_Export_Inspector::scan` | includes/class-export-inspector.php | 106 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::compare` | includes/class-export-inspector.php | 162 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::integrity` | includes/class-export-inspector.php | 225 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::health` | includes/class-export-inspector.php | 305 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::compare_csv` | includes/class-export-inspector.php | 550 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::compare_json` | includes/class-export-inspector.php | 577 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::audit_json` | includes/class-export-inspector.php | 587 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::audit_csv` | includes/class-export-inspector.php | 597 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::report_rows` | includes/class-export-inspector.php | 618 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::report_csv` | includes/class-export-inspector.php | 640 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::report_json` | includes/class-export-inspector.php | 662 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::page_list` | includes/class-export-inspector.php | 682 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::page_paths` | includes/class-export-inspector.php | 719 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::rewrite_html` | includes/class-export-inspector.php | 797 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::preview_attribute` | includes/class-export-inspector.php | 861 | medium | protected static | explicit test needed |
| `AOUWAL_Export_Inspector::rewrite_css` | includes/class-export-inspector.php | 885 | medium | public static | explicit test needed |
| `AOUWAL_Export_Inspector::read_file` | includes/class-export-inspector.php | 950 | medium | protected static | explicit test needed |
| `AOUWAL_Export_Inspector::resolve` | includes/class-export-inspector.php | 966 | medium | protected static | explicit test needed |

## Group 3 - Export engine (P0)

Focus: Discovery, crawl, HTML rewrite and asset processing, normal and failure paths.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Crawler::retry_delay_ms` | includes/class-crawler.php | 291 | critical | public static | explicit test needed |
| `AOUWAL_Crawler::throttle` | includes/class-crawler.php | 393 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::apply_image_rewrites` | includes/class-exporter.php | 1734 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::rewrite_public_url` | includes/class-exporter.php | 2436 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::refresh_gzip_sidecars` | includes/class-exporter.php | 2476 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::process_page_item` | includes/class-exporter.php | 3215 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::process_asset_item` | includes/class-exporter.php | 3351 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::rewrite_absolute_urls` | includes/class-exporter.php | 3963 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::download_recursive` | includes/class-exporter.php | 4186 | critical | protected | verify indirect coverage |
| `AOUWAL_Asset_Processor::__construct` | includes/class-asset-processor.php | 35 | high | public | explicit test needed |
| `AOUWAL_Asset_Processor::is_manifest` | includes/class-asset-processor.php | 138 | high | protected | verify indirect coverage |
| `AOUWAL_Asset_Processor::process_manifest` | includes/class-asset-processor.php | 154 | high | protected | verify indirect coverage |
| `AOUWAL_Asset_Processor::prepend_css_credit` | includes/class-asset-processor.php | 273 | high | protected | verify indirect coverage |
| `AOUWAL_Asset_Processor::strip_query` | includes/class-asset-processor.php | 295 | high | protected | verify indirect coverage |
| `AOUWAL_Asset_Processor::resolve_url` | includes/class-asset-processor.php | 314 | high | protected | verify indirect coverage |
| `AOUWAL_Asset_Processor::normalize_path` | includes/class-asset-processor.php | 352 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::__construct` | includes/class-html-processor.php | 82 | high | public | explicit test needed |
| `AOUWAL_HTML_Processor::add_static_search` | includes/class-html-processor.php | 158 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::add_pagefind_search` | includes/class-html-processor.php | 217 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::add_brand_comment` | includes/class-html-processor.php | 270 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::add_footer_comment` | includes/class-html-processor.php | 305 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::protect_scripts` | includes/class-html-processor.php | 381 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::restore_scripts` | includes/class-html-processor.php | 406 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::normalise_void_elements` | includes/class-html-processor.php | 426 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::strip_void_end_tags` | includes/class-html-processor.php | 462 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::remove_dynamic` | includes/class-html-processor.php | 486 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::unwrap_wp_json_anchors` | includes/class-html-processor.php | 613 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::strip_disabled_archive_links` | includes/class-html-processor.php | 648 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::is_feed_url` | includes/class-html-processor.php | 781 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::rewrite_urls` | includes/class-html-processor.php | 824 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::process_url` | includes/class-html-processor.php | 904 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::classify` | includes/class-html-processor.php | 981 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::rewrite_srcset` | includes/class-html-processor.php | 1032 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::rewrite_css_urls` | includes/class-html-processor.php | 1083 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::strip_query` | includes/class-html-processor.php | 1121 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::resolve_url` | includes/class-html-processor.php | 1142 | high | protected | verify indirect coverage |
| `AOUWAL_HTML_Processor::normalize_path` | includes/class-html-processor.php | 1186 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::__construct` | includes/class-url-discovery.php | 25 | high | public | explicit test needed |
| `AOUWAL_URL_Discovery::discover` | includes/class-url-discovery.php | 34 | high | public | explicit test needed |
| `AOUWAL_URL_Discovery::modified_times` | includes/class-url-discovery.php | 309 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::make_item` | includes/class-url-discovery.php | 339 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::always_urls` | includes/class-url-discovery.php | 369 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::post_fingerprints` | includes/class-url-discovery.php | 398 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::archive_fingerprints` | includes/class-url-discovery.php | 451 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::term_sums` | includes/class-url-discovery.php | 548 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::author_sums` | includes/class-url-discovery.php | 579 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::archive_parent` | includes/class-url-discovery.php | 613 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::get_post_ids` | includes/class-url-discovery.php | 627 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::discover_home_pagination` | includes/class-url-discovery.php | 647 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::paginate` | includes/class-url-discovery.php | 680 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::pagination_base` | includes/class-url-discovery.php | 742 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::date_counts` | includes/class-url-discovery.php | 759 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::discover_taxonomies` | includes/class-url-discovery.php | 810 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::discover_authors` | includes/class-url-discovery.php | 841 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::discover_dates` | includes/class-url-discovery.php | 864 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::discover_feeds` | includes/class-url-discovery.php | 912 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::normalize` | includes/class-url-discovery.php | 964 | high | protected | verify indirect coverage |
| `AOUWAL_URL_Discovery::stats` | includes/class-url-discovery.php | 983 | high | public | explicit test needed |
| `AOUWAL_URL_Discovery::is_allowed` | includes/class-url-discovery.php | 993 | high | public | explicit test needed |
| `AOUWAL_External_Assets::default_hosts` | includes/class-external-assets.php | 25 | medium | public static | explicit test needed |
| `AOUWAL_External_Assets::enabled` | includes/class-external-assets.php | 42 | medium | public static | explicit test needed |
| `AOUWAL_External_Assets::defaults_text` | includes/class-external-assets.php | 183 | medium | public static | explicit test needed |
| `AOUWAL_Image_Optimizer::reset_stats` | includes/class-image-optimizer.php | 52 | medium | public static | explicit test needed |
| `AOUWAL_Image_Optimizer::stats` | includes/class-image-optimizer.php | 69 | medium | public static | explicit test needed |
| `AOUWAL_Image_Optimizer::webp_supported` | includes/class-image-optimizer.php | 115 | medium | public static | explicit test needed |
| `AOUWAL_Image_Optimizer::compress` | includes/class-image-optimizer.php | 181 | medium | protected static | explicit test needed |
| `AOUWAL_Image_Optimizer::to_webp` | includes/class-image-optimizer.php | 222 | medium | protected static | explicit test needed |
| `AOUWAL_Image_Optimizer::converted` | includes/class-image-optimizer.php | 258 | medium | protected static | explicit test needed |
| `AOUWAL_Image_Optimizer::skip` | includes/class-image-optimizer.php | 275 | medium | protected static | explicit test needed |
| `AOUWAL_Image_Optimizer::over_budget` | includes/class-image-optimizer.php | 287 | medium | protected static | explicit test needed |
| `AOUWAL_Image_Optimizer::delete_file` | includes/class-image-optimizer.php | 314 | medium | protected static | explicit test needed |

## Group 4 - Export state and recovery (P0)

Focus: Lock, pause/resume/cancel, retry, cleanup, finalize resumption.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Exporter::__construct` | includes/class-exporter.php | 95 | critical | public | explicit test needed |
| `AOUWAL_Exporter::protect_base_dir` | includes/class-exporter.php | 210 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::forget_lock_cache` | includes/class-exporter.php | 248 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::update_lock_if` | includes/class-exporter.php | 292 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::delete_lock_if` | includes/class-exporter.php | 324 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::lock_error` | includes/class-exporter.php | 436 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::process_id` | includes/class-exporter.php | 456 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::ensure_lock` | includes/class-exporter.php | 497 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::process_discovery_batch` | includes/class-exporter.php | 680 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::merge_rule_stats` | includes/class-exporter.php | 781 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::queue_baseline_assets` | includes/class-exporter.php | 810 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::errored_assets` | includes/class-exporter.php | 833 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::finalize_state` | includes/class-exporter.php | 1179 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::next_finalize_stage` | includes/class-exporter.php | 1248 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::search_page_data` | includes/class-exporter.php | 1548 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::finalize_zip` | includes/class-exporter.php | 1622 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::restore_failed_external_assets` | includes/class-exporter.php | 1805 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::merge_writer_stats` | includes/class-exporter.php | 2071 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::merge_image_stats` | includes/class-exporter.php | 2102 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::empty_counts` | includes/class-exporter.php | 2174 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::copy_queue_rows` | includes/class-exporter.php | 2389 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::staging_noindex_html` | includes/class-exporter.php | 2413 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::strip_staging_noindex` | includes/class-exporter.php | 2513 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::failure_reason` | includes/class-exporter.php | 2875 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::is_stale` | includes/class-exporter.php | 3015 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::cleanup_output` | includes/class-exporter.php | 3049 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::is_inside_storage` | includes/class-exporter.php | 3090 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::delete_queue` | includes/class-exporter.php | 3159 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::last_processed_url` | includes/class-exporter.php | 3173 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::save_state` | includes/class-exporter.php | 3290 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::write_failure` | includes/class-exporter.php | 3336 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::insert_items` | includes/class-exporter.php | 3408 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::flush_insert` | includes/class-exporter.php | 3450 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::mark` | includes/class-exporter.php | 3468 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::save_job` | includes/class-exporter.php | 3499 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::save_job_safe` | includes/class-exporter.php | 3575 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::forget_jobs_cache` | includes/class-exporter.php | 3608 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::stopped_result` | includes/class-exporter.php | 3619 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::prune_old_jobs` | includes/class-exporter.php | 3847 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::is_non_html` | includes/class-exporter.php | 3936 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::inject_xml_comment` | includes/class-exporter.php | 3979 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::fallback_404_html` | includes/class-exporter.php | 4056 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::add_404_noindex` | includes/class-exporter.php | 4111 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::add_404_base` | includes/class-exporter.php | 4134 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::delete_sitemap_children` | includes/class-exporter.php | 4460 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::fingerprint_date` | includes/class-exporter.php | 4509 | critical | protected | verify indirect coverage |
| `AOUWAL_Export_State::table` | includes/class-export-state.php | 32 | critical | public static | explicit test needed |
| `AOUWAL_Export_State::hash` | includes/class-export-state.php | 47 | critical | public static | explicit test needed |
| `AOUWAL_Export_State::template_hash` | includes/class-export-state.php | 329 | critical | protected static | verify indirect coverage |
| `AOUWAL_Export_State::menu_snapshot` | includes/class-export-state.php | 341 | critical | protected static | verify indirect coverage |
| `AOUWAL_Export_State::widget_snapshot` | includes/class-export-state.php | 369 | critical | protected static | verify indirect coverage |
| `AOUWAL_Scheduler::init` | includes/class-scheduler.php | 52 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::mode` | includes/class-scheduler.php | 66 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::interval_seconds` | includes/class-scheduler.php | 76 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::custom_schedule_key` | includes/class-scheduler.php | 90 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::cron_schedules` | includes/class-scheduler.php | 101 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::on_post_change` | includes/class-scheduler.php | 158 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::on_delete` | includes/class-scheduler.php | 185 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::queue_debounced` | includes/class-scheduler.php | 209 | medium | protected static | verify indirect coverage |
| `AOUWAL_Scheduler::run_recurring` | includes/class-scheduler.php | 221 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::run_debounced` | includes/class-scheduler.php | 233 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::run_export` | includes/class-scheduler.php | 250 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::clear_events` | includes/class-scheduler.php | 313 | medium | public static | explicit test needed |
| `AOUWAL_Scheduler::log` | includes/class-scheduler.php | 325 | medium | protected static | verify indirect coverage |

## Group 5 - Deployment (P0)

Focus: Provider success/failure, credentials, publication and rollback.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Deploy::notice` | includes/class-deploy.php | 215 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::sanitize_github` | includes/class-deploy.php | 267 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::sanitize_cloudflare` | includes/class-deploy.php | 320 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::sanitize_netlify` | includes/class-deploy.php | 371 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::sanitize_secret` | includes/class-deploy.php | 398 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::sanitize_slug` | includes/class-deploy.php | 444 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::sanitize_path` | includes/class-deploy.php | 455 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::trim_publications` | includes/class-deploy.php | 728 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::rollback` | includes/class-deploy.php | 761 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::rollback_github` | includes/class-deploy.php | 810 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::rollback_tree` | includes/class-deploy.php | 923 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::repush_export` | includes/class-deploy.php | 990 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::rollback_cloudflare` | includes/class-deploy.php | 1007 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::rollback_netlify` | includes/class-deploy.php | 1044 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::callable_for` | includes/class-deploy.php | 1161 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::connection_unchanged` | includes/class-deploy.php | 1389 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::guard_save` | includes/class-deploy.php | 1429 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::lock_key` | includes/class-deploy.php | 1637 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::touch_lock` | includes/class-deploy.php | 1661 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::deploy_job` | includes/class-deploy.php | 1682 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::test_targets` | includes/class-deploy.php | 1786 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::github_repositories` | includes/class-deploy.php | 1842 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::test_github` | includes/class-deploy.php | 1912 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::test_cloudflare` | includes/class-deploy.php | 1988 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::cloudflare_projects` | includes/class-deploy.php | 2053 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::test_netlify` | includes/class-deploy.php | 2131 | critical | public static | explicit test needed |
| `AOUWAL_Deploy::netlify_sites` | includes/class-deploy.php | 2181 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::repo_path` | includes/class-deploy.php | 3089 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::repo_slug` | includes/class-deploy.php | 3098 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::folder_tree` | includes/class-deploy.php | 3114 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::cloudflare_project_path` | includes/class-deploy.php | 3153 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::cloudflare_error` | includes/class-deploy.php | 3250 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::netlify_error` | includes/class-deploy.php | 3337 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::multipart_body` | includes/class-deploy.php | 3475 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::encode_ref` | includes/class-deploy.php | 3501 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::retry_request` | includes/class-deploy.php | 3517 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::is_rate_limited` | includes/class-deploy.php | 3584 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::rate_limit_wait_ms` | includes/class-deploy.php | 3610 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::rate_limit_until` | includes/class-deploy.php | 3635 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::request` | includes/class-deploy.php | 3657 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::error_status` | includes/class-deploy.php | 3774 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::error_message` | includes/class-deploy.php | 3788 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::result` | includes/class-deploy.php | 3863 | critical | protected static | verify indirect coverage |
| `AOUWAL_Deploy::fail_result` | includes/class-deploy.php | 3884 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::setting` | includes/class-rest-target.php | 25 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::send` | includes/class-rest-target.php | 219 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::pause` | includes/class-rest-target.php | 297 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::headers` | includes/class-rest-target.php | 309 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::secret` | includes/class-rest-target.php | 344 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::is_success` | includes/class-rest-target.php | 355 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::failure_message` | includes/class-rest-target.php | 367 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::result` | includes/class-rest-target.php | 387 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::memory_available` | includes/class-rest-target.php | 401 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::manifest_json` | includes/class-rest-target.php | 422 | critical | protected static | verify indirect coverage |
| `AOUWAL_REST_Target::manifest_memory_error` | includes/class-rest-target.php | 517 | critical | protected static | verify indirect coverage |
| `AOUWAL_Webhooks::events` | includes/class-webhooks.php | 33 | critical | public static | explicit test needed |
| `AOUWAL_Webhooks::hints` | includes/class-webhooks.php | 52 | critical | public static | explicit test needed |
| `AOUWAL_Webhooks::init` | includes/class-webhooks.php | 71 | critical | public static | explicit test needed |
| `AOUWAL_Webhooks::endpoints_for` | includes/class-webhooks.php | 98 | critical | protected static | verify indirect coverage |
| `AOUWAL_Webhooks::payload` | includes/class-webhooks.php | 134 | critical | protected static | verify indirect coverage |
| `AOUWAL_Webhooks::backoff` | includes/class-webhooks.php | 380 | critical | protected static | verify indirect coverage |
| `AOUWAL_Webhooks::record` | includes/class-webhooks.php | 397 | critical | protected static | verify indirect coverage |
| `AOUWAL_Webhooks::test` | includes/class-webhooks.php | 418 | critical | public static | explicit test needed |
| `AOUWAL_Webhooks::sanitize` | includes/class-webhooks.php | 521 | critical | public static | explicit test needed |
| `AOUWAL_Webhooks::url_allowed` | includes/class-webhooks.php | 598 | critical | protected static | verify indirect coverage |
| `AOUWAL_Webhooks::url_target` | includes/class-webhooks.php | 609 | critical | protected static | verify indirect coverage |

## Group 6 - URL and content handling (P1)

Focus: Canonicals, redirects, feeds, sitemap split, comments, output files.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Exporter::header_value` | includes/class-exporter.php | 3314 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::sitemap_newest` | includes/class-exporter.php | 4483 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::sitemap_date` | includes/class-exporter.php | 4528 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::llms_url_key` | includes/class-exporter.php | 4752 | critical | protected | verify indirect coverage |
| `AOUWAL_Exporter::build_redirects` | includes/class-exporter.php | 4775 | critical | protected | verify indirect coverage |
| `AOUWAL_Redirects::available` | includes/class-redirects.php | 35 | high | public static | explicit test needed |
| `AOUWAL_Redirects::items` | includes/class-redirects.php | 54 | high | public static | explicit test needed |
| `AOUWAL_Redirects::skip` | includes/class-redirects.php | 113 | high | protected static | verify indirect coverage |
| `AOUWAL_Redirects::skipped` | includes/class-redirects.php | 128 | high | public static | explicit test needed |
| `AOUWAL_Redirects::summary` | includes/class-redirects.php | 139 | high | public static | explicit test needed |
| `AOUWAL_Redirects::count` | includes/class-redirects.php | 155 | high | public static | explicit test needed |
| `AOUWAL_Redirects::cloudflare_lines` | includes/class-redirects.php | 164 | high | public static | explicit test needed |
| `AOUWAL_Redirects::apache_lines` | includes/class-redirects.php | 193 | high | public static | explicit test needed |
| `AOUWAL_Redirects::nginx_lines` | includes/class-redirects.php | 219 | high | public static | explicit test needed |
| `AOUWAL_Redirects::custom_rules` | includes/class-redirects.php | 240 | high | public static | explicit test needed |
| `AOUWAL_Redirects::old_slug_rules` | includes/class-redirects.php | 275 | high | public static | explicit test needed |
| `AOUWAL_Redirects::groups` | includes/class-redirects.php | 335 | high | public static | explicit test needed |
| `AOUWAL_Redirects::normalize` | includes/class-redirects.php | 576 | high | protected static | verify indirect coverage |
| `AOUWAL_Redirects::strip_base` | includes/class-redirects.php | 653 | high | protected static | verify indirect coverage |
| `AOUWAL_Redirects::site_host` | includes/class-redirects.php | 675 | high | protected static | verify indirect coverage |
| `AOUWAL_Server_Rules::base_path` | includes/class-server-rules.php | 25 | high | public static | explicit test needed |
| `AOUWAL_Server_Rules::error_document` | includes/class-server-rules.php | 38 | high | public static | explicit test needed |
| `AOUWAL_Server_Rules::apache` | includes/class-server-rules.php | 48 | high | public static | explicit test needed |
| `AOUWAL_Server_Rules::nginx` | includes/class-server-rules.php | 113 | high | public static | explicit test needed |
| `AOUWAL_URL_Rules::__construct` | includes/class-url-rules.php | 64 | high | public | explicit test needed |
| `AOUWAL_URL_Rules::effective_text` | includes/class-url-rules.php | 77 | high | public static | explicit test needed |
| `AOUWAL_URL_Rules::legacy_text` | includes/class-url-rules.php | 89 | high | public static | explicit test needed |
| `AOUWAL_URL_Rules::sanitize_text` | includes/class-url-rules.php | 133 | high | public static | explicit test needed |
| `AOUWAL_URL_Rules::parse_line` | includes/class-url-rules.php | 208 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::regex_valid` | includes/class-url-rules.php | 239 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::reset_stats` | includes/class-url-rules.php | 256 | high | public | explicit test needed |
| `AOUWAL_URL_Rules::matches` | includes/class-url-rules.php | 369 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::normalize_exact` | includes/class-url-rules.php | 419 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::normalize_prefix` | includes/class-url-rules.php | 436 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::glob_to_regex` | includes/class-url-rules.php | 453 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::query_matches` | includes/class-url-rules.php | 469 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::host_matches` | includes/class-url-rules.php | 506 | high | protected static | explicit test needed |
| `AOUWAL_URL_Rules::summary_text` | includes/class-url-rules.php | 527 | high | public static | explicit test needed |
| `AOUWAL_Comments::providers` | includes/class-comments.php | 29 | medium | public static | explicit test needed |
| `AOUWAL_Comments::provider` | includes/class-comments.php | 38 | medium | public static | explicit test needed |
| `AOUWAL_Comments::configured` | includes/class-comments.php | 49 | medium | public static | explicit test needed |
| `AOUWAL_Comments::applies` | includes/class-comments.php | 75 | medium | protected static | verify indirect coverage |
| `AOUWAL_Comments::mark` | includes/class-comments.php | 110 | medium | public static | explicit test needed |
| `AOUWAL_Comments::render` | includes/class-comments.php | 159 | medium | public static | explicit test needed |
| `AOUWAL_Comments::markup` | includes/class-comments.php | 173 | medium | protected static | verify indirect coverage |
| `AOUWAL_Comments::loader` | includes/class-comments.php | 248 | medium | protected static | verify indirect coverage |
| `AOUWAL_Comments::mapping` | includes/class-comments.php | 268 | medium | protected static | verify indirect coverage |

## Group 7 - Admin settings (P1)

Focus: Defaults, sanitize, save/reset, notices and screen data contracts.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_Admin_Operations::ajax_pages` | admin/class-admin-operations.php | 221 | critical | public static | explicit test needed |
| `AOUWAL_Admin_Operations::ajax_delete_old` | admin/class-admin-operations.php | 300 | critical | public static | explicit test needed |
| `AOUWAL_Admin::__construct` | admin/class-admin.php | 25 | high | public | explicit test needed |
| `AOUWAL_Admin::menu` | admin/class-admin.php | 64 | high | public | explicit test needed |
| `AOUWAL_Admin::register_settings` | admin/class-admin.php | 81 | high | public | explicit test needed |
| `AOUWAL_Admin::assets` | admin/class-admin.php | 119 | high | public | explicit test needed |
| `AOUWAL_Admin::render` | admin/class-admin.php | 258 | high | public | explicit test needed |
| `AOUWAL_Admin::status_pill` | admin/class-admin.php | 438 | high | protected | verify indirect coverage |
| `AOUWAL_Admin::posted_deploy_values` | admin/class-admin.php | 661 | high | protected | verify indirect coverage |
| `AOUWAL_Admin::purge_static_cache` | admin/class-admin.php | 863 | high | public | explicit test needed |
| `AOUWAL_Admin::switch_environment` | admin/class-admin.php | 930 | high | public | explicit test needed |
| `AOUWAL_Admin::promote_export` | admin/class-admin.php | 967 | high | public | explicit test needed |
| `AOUWAL_Admin::save_webhooks` | admin/class-admin.php | 1012 | high | public | explicit test needed |
| `AOUWAL_Admin::delete_webhook` | admin/class-admin.php | 1073 | high | public | explicit test needed |
| `AOUWAL_Admin::test_webhook` | admin/class-admin.php | 1107 | high | public | explicit test needed |
| `AOUWAL_Admin::download_zip` | admin/class-admin.php | 1151 | high | public | explicit test needed |
| `AOUWAL_Admin_Operations::init` | admin/class-admin-operations.php | 20 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::assets` | admin/class-admin-operations.php | 43 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::preview_export` | admin/class-admin-operations.php | 322 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::run_diagnostics` | admin/class-admin-operations.php | 370 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::download_report` | admin/class-admin-operations.php | 396 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::download_compare_report` | admin/class-admin-operations.php | 418 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::download_audit_report` | admin/class-admin-operations.php | 446 | high | public static | explicit test needed |
| `AOUWAL_Admin_Operations::send_download` | admin/class-admin-operations.php | 476 | high | protected static | verify indirect coverage |
| `AOUWAL_Environment::defaults` | includes/class-environment.php | 46 | high | public static | explicit test needed |
| `AOUWAL_Environment::all` | includes/class-environment.php | 60 | high | public static | explicit test needed |
| `AOUWAL_Environment::get` | includes/class-environment.php | 87 | high | public static | explicit test needed |
| `AOUWAL_Environment::is_enabled` | includes/class-environment.php | 97 | high | public static | explicit test needed |
| `AOUWAL_Environment::active` | includes/class-environment.php | 106 | high | public static | explicit test needed |
| `AOUWAL_Environment::is_staging` | includes/class-environment.php | 115 | high | public static | explicit test needed |
| `AOUWAL_Environment::scoped_keys` | includes/class-environment.php | 124 | high | public static | explicit test needed |
| `AOUWAL_Environment::apply` | includes/class-environment.php | 150 | high | public static | explicit test needed |
| `AOUWAL_Environment::base_settings` | includes/class-environment.php | 173 | high | public static | explicit test needed |
| `AOUWAL_Environment::deploy_option_name` | includes/class-environment.php | 190 | high | public static | explicit test needed |
| `AOUWAL_Environment::deploy_environment` | includes/class-environment.php | 202 | high | public static | explicit test needed |
| `AOUWAL_Environment::with_deploy_environment` | includes/class-environment.php | 216 | high | public static | explicit test needed |
| `AOUWAL_Environment::job_environment` | includes/class-environment.php | 233 | high | public static | explicit test needed |
| `AOUWAL_Environment::label` | includes/class-environment.php | 244 | high | public static | explicit test needed |
| `AOUWAL_Environment::should_noindex` | includes/class-environment.php | 255 | high | public static | explicit test needed |
| `AOUWAL_Environment::store_staging` | includes/class-environment.php | 266 | high | public static | explicit test needed |
| `AOUWAL_Environment::sanitize` | includes/class-environment.php | 287 | high | public static | explicit test needed |
| `AOUWAL_Settings::set_runtime` | includes/class-settings.php | 38 | high | public static | explicit test needed |
| `AOUWAL_Settings::all` | includes/class-settings.php | 132 | high | public static | explicit test needed |
| `AOUWAL_Settings::search_engine` | includes/class-settings.php | 165 | high | public static | explicit test needed |
| `AOUWAL_Settings::uploads_target` | includes/class-settings.php | 183 | high | public static | explicit test needed |
| `AOUWAL_Settings::notice` | includes/class-settings.php | 208 | high | protected static | explicit test needed |
| `AOUWAL_Settings::additional_urls` | includes/class-settings.php | 524 | high | public static | explicit test needed |
| `AOUWAL_Settings::exclude_urls` | includes/class-settings.php | 533 | high | public static | explicit test needed |
| `AOUWAL_Settings::parse_lines` | includes/class-settings.php | 543 | high | private static | explicit test needed |
| `AOUWAL_Diagnostics::init` | includes/class-diagnostics.php | 33 | medium | public static | explicit test needed |
| `AOUWAL_Diagnostics::site_status_tests` | includes/class-diagnostics.php | 43 | medium | public static | explicit test needed |
| `AOUWAL_Diagnostics::row` | includes/class-diagnostics.php | 109 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::is_local_host` | includes/class-diagnostics.php | 125 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_loopback` | includes/class-diagnostics.php | 141 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_permalinks` | includes/class-diagnostics.php | 215 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_uploads` | includes/class-diagnostics.php | 241 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_extensions` | includes/class-diagnostics.php | 309 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_memory` | includes/class-diagnostics.php | 332 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_execution` | includes/class-diagnostics.php | 378 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_batch` | includes/class-diagnostics.php | 410 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::check_plugins` | includes/class-diagnostics.php | 446 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::to_bytes` | includes/class-diagnostics.php | 522 | medium | protected static | explicit test needed |
| `AOUWAL_Diagnostics::site_health_test` | includes/class-diagnostics.php | 554 | medium | public static | explicit test needed |

## Group 9 - Utilities and helpers (P2)

Focus: Formatting, small transformations, edge inputs.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `aouwal_asset_version` | aouwal-static-site-export.php | 37 | low | public | explicit test needed |
| `aouwal_job_items_schema` | aouwal-static-site-export.php | 98 | low | public | explicit test needed |
| `aouwal_export_state_schema` | aouwal-static-site-export.php | 132 | low | public | explicit test needed |
| `aouwal_migrate_job_table` | aouwal-static-site-export.php | 221 | low | public | explicit test needed |
| `AOUWAL_Brand::should_include` | includes/class-brand.php | 49 | low | public static | explicit test needed |
| `AOUWAL_Brand::lines` | includes/class-brand.php | 58 | low | public static | explicit test needed |
| `AOUWAL_Brand::html_comment` | includes/class-brand.php | 70 | low | public static | explicit test needed |
| `AOUWAL_Brand::xml_comment` | includes/class-brand.php | 79 | low | public static | explicit test needed |
| `AOUWAL_Brand::text_comment` | includes/class-brand.php | 88 | low | public static | explicit test needed |
| `AOUWAL_Brand::footer_lines` | includes/class-brand.php | 98 | low | public static | explicit test needed |
| `AOUWAL_Brand::html_footer_comment` | includes/class-brand.php | 110 | low | public static | explicit test needed |
| `AOUWAL_Brand::css_comment` | includes/class-brand.php | 119 | low | public static | explicit test needed |
| `AOUWAL_Brand::js_comment` | includes/class-brand.php | 128 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::init` | includes/class-woocommerce.php | 23 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::active` | includes/class-woocommerce.php | 33 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::recommended` | includes/class-woocommerce.php | 42 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::applied` | includes/class-woocommerce.php | 61 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::apply` | includes/class-woocommerce.php | 83 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::admin_notice` | includes/class-woocommerce.php | 111 | low | public static | explicit test needed |
| `AOUWAL_WooCommerce::handle_preset` | includes/class-woocommerce.php | 156 | low | public static | explicit test needed |
| `AOUWAL_Pagefind::enabled` | includes/class-pagefind.php | 42 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::binary` | includes/class-pagefind.php | 51 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::time_limit` | includes/class-pagefind.php | 61 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::available` | includes/class-pagefind.php | 75 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::is_executable` | includes/class-pagefind.php | 99 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::process_available` | includes/class-pagefind.php | 113 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::build` | includes/class-pagefind.php | 131 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::copy_html` | includes/class-pagefind.php | 294 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::replace_bundle` | includes/class-pagefind.php | 320 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::command` | includes/class-pagefind.php | 357 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::is_absolute` | includes/class-pagefind.php | 378 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::locate` | includes/class-pagefind.php | 394 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::strip_references` | includes/class-pagefind.php | 439 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::inject` | includes/class-pagefind.php | 486 | medium | public static | explicit test needed |
| `AOUWAL_Pagefind::html_files` | includes/class-pagefind.php | 542 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::count_files` | includes/class-pagefind.php | 569 | medium | protected static | explicit test needed |
| `AOUWAL_Pagefind::delete_dir` | includes/class-pagefind.php | 593 | medium | protected static | explicit test needed |

## Group 10 - Release and regression (P0)

Focus: Full export, large site, browser, upgrade and SVN tree validation.

| Function | File | Line | Risk | Visibility | Coverage note |
|---|---|---:|---|---|---|
| `AOUWAL_CLI::retry` | cli/class-cli.php | 255 | high | public | explicit test needed |
| `AOUWAL_CLI::run_batches` | cli/class-cli.php | 282 | high | protected | explicit test needed |
| `AOUWAL_CLI::finish_human` | cli/class-cli.php | 396 | high | protected | explicit test needed |
| `AOUWAL_CLI::line` | cli/class-cli.php | 442 | high | protected | explicit test needed |
| `AOUWAL_CLI::warning` | cli/class-cli.php | 456 | high | protected | explicit test needed |
| `AOUWAL_CLI::emit_error` | cli/class-cli.php | 472 | high | protected | explicit test needed |
| `AOUWAL_CLI::fail` | cli/class-cli.php | 491 | high | protected | explicit test needed |
| `AOUWAL_CLI::summary` | cli/class-cli.php | 510 | high | protected | explicit test needed |
| `AOUWAL_CLI::publish` | cli/class-cli.php | 548 | high | protected | explicit test needed |
| `AOUWAL_CLI::copy_tree_cli` | cli/class-cli.php | 616 | high | protected | explicit test needed |
| `AOUWAL_CLI::validate_target` | cli/class-cli.php | 653 | high | protected | explicit test needed |
| `AOUWAL_CLI::report_cancelled` | cli/class-cli.php | 724 | high | protected | explicit test needed |
| `AOUWAL_CLI::status` | cli/class-cli.php | 744 | high | public | explicit test needed |
| `AOUWAL_CLI::deploy` | cli/class-cli.php | 816 | high | public | explicit test needed |
| `AOUWAL_CLI::delete` | cli/class-cli.php | 907 | high | public | explicit test needed |
| `AOUWAL_CLI::cancel` | cli/class-cli.php | 949 | high | public | explicit test needed |
| `AOUWAL_CLI::resume` | cli/class-cli.php | 987 | high | public | explicit test needed |
| `AOUWAL_CLI::history` | cli/class-cli.php | 1025 | high | public | explicit test needed |
| `AOUWAL_CLI::restore` | cli/class-cli.php | 1075 | high | public | explicit test needed |
| `AOUWAL_CLI::verify` | cli/class-cli.php | 1112 | high | public | explicit test needed |
| `AOUWAL_CLI::pagefind` | cli/class-cli.php | 1159 | high | public | explicit test needed |
| `AOUWAL_CLI::audit` | cli/class-cli.php | 1211 | high | public | explicit test needed |
| `AOUWAL_CLI::compare` | cli/class-cli.php | 1263 | high | public | explicit test needed |
| `AOUWAL_CLI::publications` | cli/class-cli.php | 1329 | high | public | explicit test needed |
| `AOUWAL_CLI::rollback` | cli/class-cli.php | 1380 | high | public | explicit test needed |
| `AOUWAL_CLI::default_job_id` | cli/class-cli.php | 1413 | high | protected | explicit test needed |

## Acceptance criteria per group

- Normal operation and invalid input are asserted.
- The security boundary is asserted where the group owns one.
- The failure path returns an error, a safe empty value or a recorded status, never a false success.
- Existing tests still pass and the QA gate stays green.
- Any entry deliberately left untested is marked with a reason, not left ambiguous.
