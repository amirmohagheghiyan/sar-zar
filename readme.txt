=== Sar-Zar – Live Gold Prices via MCP for WooCommerce ===
Contributors: sardinaweb
Donate link: https://sardinaweb.com/
Tags: gold price, woocommerce, mcp, toman, iran
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live Iranian gold, coin and currency prices from MCP servers: show them anywhere and price WooCommerce products by weight, karat, wage and profit.

== Description ==

Sar-Zar reads live market prices (18k and 24k gold per gram, mesghal, Emami and Bahar Azadi coins, US dollar and more) from **MCP servers** (Model Context Protocol, Streamable HTTP) and:

* shows them anywhere: shortcodes, Gutenberg blocks, an Elementor widget and dynamic tag, a classic widget, PHP template tags and a public REST API, with optional live refresh in the browser;
* prices WooCommerce products by weight × live gold rate, with wage, profit, tax, extras, rounding and Toman/Rial awareness.

**You are not locked to one data source.** Add any number of MCP connections, browse the tools each server offers, try them from the admin and map any tool output to a price feed with a click – no code. Every feed has an ordered list of sources, so when the primary source fails, is stale or looks wrong, the next one is used automatically.

= Presets =

* Cafe Bazaar MCP Hub – TGJU (token required, free)
* mcpfarsi.ir router (API key required)
* Arzbin (no token)
* Any custom Streamable HTTP MCP server, for example a self-hosted server from the open-source iran-mcp project behind an HTTP bridge

= Highlights =

* Default feeds: gold18, gold24, mesghal, coin_emami, coin_bahar, usd – pre-mapped for Cafe Bazaar with Arzbin as fallback.
* Batching: feeds that call the same tool are merged into one request.
* Freshness and safety: maximum age (with market holiday tolerance), stale flags, a sanity check against sudden jumps, a fetch lock, last-good-value fallback, admin notice and Site Health warnings.
* Fast: live prices come from a static JSON file, not from WordPress; cache-plugin friendly.
* Persian-first: fully translated admin (fa_IR), RTL layout, Persian digits and Jalali dates.
* WooCommerce: stored mode (background batches with Action Scheduler) or live mode, simple and variable products, per-product overrides, category profit, cart price lock, breakdown saved on every order item, HPOS compatible.
* WP-CLI: `wp sar-zar status|fetch|test|tools|call|recalc`.
* Tokens are encrypted at rest, masked in the admin and never sent to the browser or logged.

= Shortcodes =

* `[sar_zar_price feed="gold18"]`
* `[sar_zar_change feed="gold18" show="both"]`
* `[sar_zar_updated feed="gold18" format="relative"]`
* `[sar_zar_table feeds="gold18,gold24,coin_emami,usd"]`
* `[sar_zar_ticker]`
* `[sar_zar_chart feed="gold18" days="7"]`
* `[sar_zar_calculator]`
* `[sar_zar_product_breakdown]`
* `[sar_zar_status]`

The full reference with every attribute is under Sar-Zar → Help.

Sar-Zar is built by [sardinaweb](https://sardinaweb.com/). It is not affiliated with Cafe Bazaar, mcpfarsi.ir, Arzbin, iran-mcp or TGJU.

== External services ==

Sar-Zar has no service of its own. It connects only to the MCP servers that the site administrator configures, and only after the administrator presses "Start fetching prices". Nothing is sent before that.

What is sent: an MCP JSON-RPC request (the tool name and its arguments, for example `get_quotes` with `{"symbols":["geram18"]}`), the plugin name and version, and – only for connections that need it – the administrator's token in the `Authorization` header (or a custom header). Tokens are sent only to the endpoint of the connection they belong to. No personal data of visitors or customers is sent.

When: on every fetch interval chosen by the administrator (default 60 seconds, minimum 30), on "Refresh", "Test connection", "Browse tools" and "Try a tool" in the admin, and – if on-demand refresh is enabled – in the background when a visitor views an outdated price.

The bundled presets use these services:

* **Cafe Bazaar MCP Hub** – `https://mcp.cafebazaar.ir/mcp/tgju` (or another hub server). Prices published by TGJU. Service, terms and privacy: https://mcp.cafebazaar.ir
* **mcpfarsi.ir router** – `https://mcp.mcpfarsi.ir/mcp`. Service and terms: https://mcpfarsi.ir/
* **Arzbin** – `https://hub.arzbin.com/mcp`. Service and terms: https://www.arzbin.com/
* **Custom servers** – any URL entered by the administrator; that server's own terms apply.

== Installation ==

1. Upload the `sar-zar` folder to `/wp-content/plugins/` or install the zip from Plugins → Add New.
2. Activate the plugin.
3. Open **Sar-Zar** in the admin menu. Optionally paste a Cafe Bazaar MCP Hub token (free, from mcp.cafebazaar.ir) and press **Start fetching prices**. Without a token, Arzbin is used.
4. Add `[sar_zar_table]` to a page, or use the blocks or the Elementor widget.
5. For WooCommerce pricing, open Sar-Zar → WooCommerce, enable automatic pricing and turn it on for your products (product edit screen → Sar-Zar tab, or the "Recalculate with Sar-Zar" bulk action).

For exact intervals add a real cron job (`wp cron event run --due-now` every minute); the dashboard shows the exact command.

== Frequently Asked Questions ==

= Does Sar-Zar slow my site down? =

No. Live prices are read from a static file (uploads/sar-zar/prices.json) that is rewritten after every fetch, so visitors do not start WordPress. The browser polls only while the tab is visible and the visitor is active. Front-end prices are filled by JavaScript, so page caches stay correct. Exclude /wp-json/sar-zar/ from REST caching and, if your cache plugin delays JavaScript, exclude "sar-zar-live".

= Do I need a token? =

No. Arzbin works without one. For TGJU data through the Cafe Bazaar MCP Hub you need a free token.

= Can I use stdio MCP servers such as the iran-mcp packages? =

WordPress cannot start local processes, so Sar-Zar talks to HTTP endpoints only. Use the hosted versions through the mcpfarsi.ir router, or run the server on a VPS behind a stdio-to-Streamable-HTTP bridge and add it as a custom connection.

= What happens when the source is down? =

The next source of the feed is used. If every source fails, the last good value stays visible and is marked as delayed; you get an admin notice and a Site Health warning.

= Are prices stored in Toman or Rial? =

Internally in Toman. Every display can show Toman or Rial, and WooCommerce prices are converted to the store currency (IRT, IRR, thousand Toman, thousand Rial).

= How is the product price calculated? =

gold = weight × rate for the karat; wage = gold × wage%; profit = (gold + wage) × profit%; tax = (wage + profit) × tax%; final = gold + wage + profit + tax + extras, rounded to your step (for example up to 10,000 Toman). Each part can be switched off.

= Is my token safe? =

It is encrypted with libsodium using a key derived from your WordPress salts, shown only masked, never sent to the browser, never logged and never exported.

== Screenshots ==

1. Dashboard with current prices, sources, status and sparklines.
2. Connections with presets and the tool explorer.
3. Price feed editor with fallback sources and the "pick from response" tree.
4. WooCommerce pricing settings.
5. Shortcodes on the front end (table, ticker, chart, calculator).

== Changelog ==

= 1.1.0 – 2026-11-28 =
* Performance: live prices are served from a static JSON snapshot instead of starting WordPress; REST fallback.
* Lighter polling (visible tab only, back-off, idle stop) and a separate visitor refresh interval.
* REST 304 also for proxy-modified ETags; stale-while-revalidate.
* Cache-plugin friendly script tags and page-cache purge after recalculation.
* WooCommerce: 0.5 % default threshold, minimum gap, quiet hours, writes only changed products.

= 1.0.0 – 2026-11-28 =
* First stable release: Persian name زرینا, mcpfarsi API key message, all tests green, Plugin Check clean.

= 0.3.0 – 2026-11-28 =
* Gutenberg blocks, Elementor widget and dynamic tag, classic widget, WP-CLI commands, Site Health tests, settings export/import.

= 0.2.0 – 2026-11-28 =
* WooCommerce pricing by weight, karat, wage, profit and tax, with rounding, stored and live modes, order breakdown and recalculation batches.

= 0.1.0 – 2026-11-28 =
* First release: Streamable HTTP MCP client, connections with presets, price feeds with mapping and fallbacks, fetching with freshness and sanity checks, shortcodes, REST API, live updater, Persian translation.

== Upgrade Notice ==

= 1.1.0 =
Performance release: live prices no longer start WordPress on every refresh. Recommended for all sites.

= 1.0.0 =
First stable release. Recommended for all sites.

= 0.3.0 =
Adds blocks, Elementor integration, WP-CLI and Site Health.

= 0.2.0 =
Adds WooCommerce pricing (off until enabled).

= 0.1.0 =
First release.
