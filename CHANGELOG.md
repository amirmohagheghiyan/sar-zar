# Changelog

All notable changes to Sar-Zar are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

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

[Unreleased]: https://github.com/amirmohagheghiyan/sar-zar/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/amirmohagheghiyan/sar-zar/releases/tag/v0.1.0
