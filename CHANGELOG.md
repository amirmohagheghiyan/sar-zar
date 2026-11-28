# Changelog

All notable changes to Sar-Zar are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.1.0] - 2026-11-28

### Added
- Static price snapshot: the public price payload is written atomically to `wp-content/uploads/sar-zar/prices.json` after every fetch, manual refresh and settings save (per site on multisite; REST fallback plus a Site Health test and a dashboard notice on read-only filesystems).
- Display settings "Data source for live updates" (static file or REST API) and "Refresh interval in the visitor's browser".
- Cache-plugin opt-out attributes on the live script (`data-no-defer`, `data-no-optimize`, `data-cfasync="false"`, `nowprocket`) and the `sar_zar/live_script_attributes` filter.
- Page-cache purge after recalculation (LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, `clean_post_cache`).
- WooCommerce: minimum gap between recalculations, quiet hours, and run duration in the status.
- Hooks `sar_zar/fetch_completed`, `sar_zar/purge_post_ids`, `sar_zar/posts_purged`.
- Help and README sections on performance and cache plugins; JS behaviour tests; e2e checks with a headless browser.

### Changed
- The live script reads the static snapshot first and falls back to REST only when the file is missing, unreadable or older than 3 × the interval.
- Live polling runs only while the tab is visible, backs off ×2 after 3 consecutive failures (max 10 min), stops after 30 min without activity, and never runs on pages without price markup.
- The REST route returns 304 for proxy-modified ETags (`"…-gzip"`, `W/"…"`) and sends `Cache-Control: public, max-age=<min(interval,60)>, stale-while-revalidate=<interval>`.
- The default recalculation threshold is 0.5 % (previous 0.2 % defaults are migrated).
- Products are written with `set_props()` and one `save()`, only when the final price changed.

## [1.0.0] - 2026-11-28

### Changed
- The Persian display name is now «زرینا». The slug, text domain and English name are unchanged.
- Bundled translations load with `load_textdomain()`. Language packs from translate.wordpress.org take precedence.
- The live updater sends same-origin credentials. Chart labels follow the digit setting.

### Added
- A clear message and a dashboard link when the mcpfarsi router rejects a missing or wrong API key (HTTP 401).
- An optional live test for the mcpfarsi router (`SAR_ZAR_TEST_MCPFARSI_KEY`).
- README screenshots.
- A WordPress Playground end-to-end suite (55 checks) and a saved Plugin Check result (0 errors, 0 warnings).

## [0.3.0] - 2026-11-28

### Added
- Gutenberg blocks "Sar-Zar Price" and "Sar-Zar Table".
- An Elementor widget and a dynamic tag (only when Elementor is active).
- A classic widget.
- WP-CLI commands `wp sar-zar status|fetch|test|tools|call|recalc`.
- Site Health tests: prices are fresh, connections are reachable, cron is running.
- Settings export and import as JSON (no secrets).

### Removed
- The planned importer for a third-party price plugin was dropped from the scope.

## [0.2.0] - 2026-11-28

### Added
- WooCommerce pricing: weight × live gold rate with optional wage, profit (per product, per category or default), tax and fixed extras, following the Iranian gold union formula.
- Rounding to any step (up, down or nearest) and store currency awareness (IRT, IRR, thousand Toman, thousand Rial).
- Stored mode with Action Scheduler batches and a change threshold; live mode for price getters; simple and variable products.
- A per-product Sar-Zar panel with a live breakdown preview, category profit, a missing-weight report, a list column and the "Recalculate with Sar-Zar" bulk action.
- Order item breakdown, optional cart price lock, HPOS compatibility.

## [0.1.0] - 2026-11-28

### Added
- Streamable HTTP MCP client written on top of `wp_remote_post()`: JSON and SSE replies, `Mcp-Session-Id` sessions with one automatic renewal, protocol negotiation (2025-06-18, 2025-03-26), retries with jitter, explicit auth/quota/TLS errors and a 200-entry call log that never stores secrets.
- Connections with presets for Cafe Bazaar MCP Hub (TGJU), the mcpfarsi.ir router, Arzbin and custom servers; test connection, browse tools and try a tool with forms generated from the JSON Schema.
- Encrypted secrets (libsodium secretbox, AES-256-GCM fallback), masked in the admin.
- Price feeds with ordered fallback sources, JSON paths with `[key=value]` selectors, Toman/Rial/auto units, multipliers, manual sources and manual override, and a "pick from response" tree.
- Default feeds gold18, gold24, mesghal, coin_emami, coin_bahar and usd (Cafe Bazaar primary, Arzbin fallback).
- Fetcher with batching, a mutex, freshness checks (maximum age with weekend/holiday tolerance), stale flags, a sanity check with double confirmation, last-good fallback and the `sar_zar/price_updated` and `sar_zar/fetch_failed` actions.
- Price history table with retention.
- Shortcodes `sar_zar_price`, `sar_zar_change`, `sar_zar_updated`, `sar_zar_table`, `sar_zar_ticker`, `sar_zar_chart`, `sar_zar_calculator`, `sar_zar_status`, plus template functions.
- Public REST routes `/prices` and `/price/{feed}` with ETag, and capability-checked admin routes.
- Live updater script (under 5 KB) with an accessible skeleton loader and change highlight.
- Persian digits, Persian thousands separator and a pure-PHP/JS Jalali calendar.
- Complete fa_IR translation.

[Unreleased]: https://github.com/amirmohagheghiyan/sar-zar/compare/v1.1.0...HEAD
[1.1.0]: https://github.com/amirmohagheghiyan/sar-zar/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/amirmohagheghiyan/sar-zar/compare/v0.3.0...v1.0.0
[0.3.0]: https://github.com/amirmohagheghiyan/sar-zar/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/amirmohagheghiyan/sar-zar/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/amirmohagheghiyan/sar-zar/releases/tag/v0.1.0
