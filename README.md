# Sar-Zar – Live Gold Prices via MCP for WooCommerce

[![License: GPL v2+](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress 6.4+](https://img.shields.io/badge/WordPress-6.4%2B-21759b.svg)](https://wordpress.org/)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](https://www.php.net/)
[![Latest release](https://img.shields.io/github/v/release/amirmohagheghiyan/sar-zar)](https://github.com/amirmohagheghiyan/sar-zar/releases)
[![CI](https://github.com/amirmohagheghiyan/sar-zar/actions/workflows/ci.yml/badge.svg)](https://github.com/amirmohagheghiyan/sar-zar/actions/workflows/ci.yml)

**English** · [فارسی](#فارسی)

Sar-Zar (زرینا) fetches live Iranian market prices from **MCP servers** (Model Context Protocol, Streamable HTTP): 18k and 24k gold per gram, mesghal, coins, the dollar and more. It then:

- **shows them anywhere**: shortcodes, Gutenberg blocks, an Elementor widget and dynamic tag, a classic widget, PHP template tags and a REST API, with optional live refresh in the browser;
- **prices WooCommerce products** by weight × live gold rate, with wage, profit, tax, extras, rounding and Toman/Rial awareness.

![Dashboard](.github/assets/dashboard.png)

| Connections and tool explorer | Price feed with fallback sources | Front end (shortcodes, table, chart, calculator) |
| --- | --- | --- |
| ![Connections](.github/assets/connections.png) | ![Feed editor](.github/assets/feed-editor.png) | ![Front end](.github/assets/frontend.png) |

Screenshots were taken on WordPress Playground (site language fa_IR), with live data from the Cafe Bazaar MCP Hub.

## Why MCP?

Most price plugins are tied to one REST API. When that API changes, raises prices or goes offline, your shop stops updating.

MCP gives a **common protocol** for many data servers. Sar-Zar speaks MCP, so you can:

- add any number of connections;
- discover the tools each server exposes;
- map any tool output to a price feed from the admin, with no code;
- give each feed fallback sources from other providers.

## Quick start

1. Install and activate the plugin. Use the release zip, or copy this repository into `wp-content/plugins/sar-zar`.
2. Open **Sar-Zar** in the admin. Optionally paste a free [Cafe Bazaar MCP Hub](https://mcp.cafebazaar.ir/servers/tgju) token.
3. Press **Start fetching prices**. Nothing is sent to any server before that. Without a token, Arzbin is used.
4. Add `[sar_zar_table]` to a page.
5. For WooCommerce: go to **Sar-Zar → WooCommerce**, then enable automatic pricing. Turn it on per product: open the product's **Sar-Zar** tab, or use the bulk action **Recalculate with Sar-Zar**.

## Compatible MCP sources

Sar-Zar works with any MCP server reachable over **Streamable HTTP**. Presets are included for:

| Source | Endpoint | Auth | Notes |
| --- | --- | --- | --- |
| [Cafe Bazaar MCP Hub](https://mcp.cafebazaar.ir) – TGJU | `https://mcp.cafebazaar.ir/mcp/tgju` | Bearer token | Main preset. Tools: `get_quotes`, `find_instruments`, `get_group_prices`, `get_market_overview`, `get_price_history`. Any other hub server works through `https://mcp.cafebazaar.ir/mcp/{id}`. |
| [mcpfarsi.ir](https://mcpfarsi.ir) router | `https://mcp.mcpfarsi.ir/mcp` | Bearer API key | Exposes the tools of every server enabled in your dashboard (for example `tgju`, `iran-gold`, `milligold`, `arzbin`). The free tier is limited, so use long intervals. Tool names come from `tools/list`. |
| [Arzbin](https://www.arzbin.com/) | `https://hub.arzbin.com/mcp` | none | Official server. Prices are in Toman. Used as the default fallback. |
| [iran-mcp](https://github.com/sepehr071/iran-mcp) servers | your URL | any | Open source (MIT, by sepehr071): `tgju-mcp`, `iran-gold-mcp`, `milligold-mcp` and many more. |
| Any other MCP server | your URL | none / Bearer / custom header | Added as a "Custom MCP server" connection. |

### Using iran-mcp servers

The iran-mcp servers usually run locally over **stdio** (`uvx <name>`). A WordPress site cannot start processes, so Sar-Zar supports **HTTP endpoints only**. You have two options:

- **(a) Through the mcpfarsi.ir router.** The hosted versions are available there. Enable them in your mcpfarsi dashboard, then use the *mcpfarsi.ir router* preset.
- **(b) Self-hosted.** Run the server on a VPS behind any stdio → Streamable HTTP bridge, then add the bridge URL as a *Custom MCP server*. A generic example:

  ```bash
  # on your VPS (Python and uv installed)
  npx -y supergateway --stdio "uvx tgju-mcp" --outputTransport streamableHttp --port 8808
  # put HTTPS and an auth header in front of it with your web server, then use
  # https://mcp.example.com/mcp as the endpoint in Sar-Zar
  ```

Thanks to [Cafe Bazaar](https://mcp.cafebazaar.ir), [mcpfarsi.ir](https://mcpfarsi.ir), [Arzbin](https://www.arzbin.com/) and the [iran-mcp](https://github.com/sepehr071/iran-mcp) project, and to [TGJU](https://www.tgju.org/) as the publisher of the underlying data. **Sar-Zar is not affiliated with any of them.**

## Price feeds and mapping

A **feed** is a named value used on the site, for example `gold18`. Six default feeds ship with the plugin: `gold18`, `gold24`, `mesghal`, `coin_emami`, `coin_bahar` and `usd`. Each one uses Cafe Bazaar first and Arzbin second.

Each feed has an **ordered list of sources**. A source is one of two kinds:

- **MCP source**: connection + tool + arguments (JSON) + a mapping:
  - `value` path (required), plus optional `high`, `low`, `change`, `change_percent`, `updated_at` and `is_stale` paths.
  - Path syntax: dot and bracket, with a "find in array" selector, for example `quotes[symbol=geram18].toman.price` or `data[code=GOLD_GRAM].sell`.
  - Unit: Toman, Rial, auto (uses a `unit` or `toman` hint) or none. Values are stored in **Toman**.
  - Multiplier, for example `1/4.608`.
- **Manual source**: a fixed value with its own timestamp.

In the admin, **Run & pick from response** shows the JSON as a tree. Click a number to fill the selected path field. **Preview mapping** shows the extracted value and whether it passes the checks.

**Batching**: feeds that call the same connection and tool with a list argument (the "batch argument", for example `symbols`) are merged into one call per fetch.

**Freshness and safety**:

- The fetch interval is set per feed (minimum 30 s, default 60 s).
- A source is skipped when it errors, is flagged `is_stale`, is older than the maximum age (default 30 min), or fails the sanity check. The maximum age is longer on Fridays and on the holidays you list.
- Sanity check: a change of more than 15 % must be confirmed twice in a row.
- If every source fails, the last good value is kept and marked delayed. You also get an admin notice and a Site Health warning.
- On-demand background refresh uses a lock, so concurrent requests never trigger duplicate fetches.

## Shortcodes

| Shortcode | Example |
| --- | --- |
| Price | `[sar_zar_price feed="gold18" field="value" unit="toman" digits="fa" decimals="0" prefix="" suffix="تومان" live="1" class=""]` |
| Change | `[sar_zar_change feed="gold18" show="both" arrows="1"]` |
| Updated | `[sar_zar_updated feed="gold18" format="relative" calendar="jalali"]` |
| Table | `[sar_zar_table feeds="gold18,gold24,mesghal,coin_emami,usd" columns="name,value,change,updated" title=""]` |
| Ticker | `[sar_zar_ticker feeds="gold18,coin_emami,usd" speed="40"]` |
| Chart | `[sar_zar_chart feed="gold18" days="7"]` |
| Calculator | `[sar_zar_calculator feed="gold18"]` |
| Product breakdown | `[sar_zar_product_breakdown]` |
| Status badge | `[sar_zar_status]` |

Attribute values:

- `field`: `value`, `high`, `low`, `change`, `change_percent` or `updated`.
- `unit`: `toman` or `rial`.
- `digits`: `fa` or `en`.
- `format` (updated): `relative`, `time`, `date` or `datetime`.
- `live="1"`: the element is filled by the live script. It shows a skeleton loader until the price arrives, with no stale number in the HTML.

PHP:

```php
<?php sar_zar_the_price( 'gold18' ); // formatted, escaped
$rial = sar_zar_get_price( 'coin_emami', 'value', 'rial' ); // raw number
```

## Gutenberg and Elementor

- Blocks **Sar-Zar Price** and **Sar-Zar Table** (server-side rendered). They have settings for feed, field, unit, digits and live mode.
- Elementor, when active:
  - widget **Sar-Zar Price/Table**, which shows a price, a change or a table;
  - dynamic tag **Sar-Zar price** (text and number categories). Use it to bind a live price to any Elementor text field.
- A classic widget **Sar-Zar Prices**.

## WooCommerce pricing

The formula follows the Iranian gold union. Every component can be switched off:

```
gold value = weight × rate_k        (rate_k = gold18 rate × K / 18, or a karat-specific feed)
wage       = gold value × wage%
profit     = (gold value + wage) × profit%
tax        = (wage + profit) × tax%           (default 9 %)
final      = gold value + wage + profit + tax + extras  →  rounded to a step (up / down / nearest)
```

**Worked example**: weight 10 g, 18k rate 1,000,000 Toman, wage 7 %, profit 7 %, tax 9 %, stone 50,000, rounding up to 1,000.

| Step | Calculation | Toman |
| --- | --- | --- |
| Gold value | 10 × 1,000,000 | 10,000,000 |
| Wage | 10,000,000 × 7 % | 700,000 |
| Profit | (10,000,000 + 700,000) × 7 % | 749,000 |
| Tax | (700,000 + 749,000) × 9 % | 130,410 |
| Extras | stone | 50,000 |
| Total | sum | 11,629,410 |
| Final | rounded up to 1,000 | **11,630,000** |

With weight × rate only and rounding up to 10,000: 236,282,507 → 236,290,000.

**Weight source**:

- the WooCommerce weight field (converted to grams), or
- a meta key.

**Karat source**:

- an attribute (for example `pa_عیار-طلا` with values like 18, ۱۸ or 750),
- a meta key, or
- a default.

**Modes**:

- **Stored**: product prices are rewritten in Action Scheduler batches of 50 when the rate moves more than 0.2 %. Progress is shown in the admin.
- **Live**: the price getters are filtered on every page view.

Both modes support simple and variable products.

**Other features**:

- Per-product panel with overrides and a live breakdown preview.
- Profit percentage per category.
- A report of products without weight.
- The breakdown is saved on every order item and shown in the order admin.
- Optional cart price lock.
- A list column and a bulk action.
- Store currency awareness: IRT, IRR, thousand Toman and thousand Rial.
- HPOS compatible.

## Performance

On a typical host, any request that starts WordPress takes 1–2 s of server time, while a static file takes a few milliseconds. Sar-Zar keeps visitor traffic away from WordPress:

- **Static price snapshot.** After every fetch (and on manual refresh or settings save), Sar-Zar writes the public price payload atomically to `wp-content/uploads/sar-zar/prices.json`. It writes a temp file, then renames it. The file has no secrets and no connection URLs, and it works on multisite (per-site uploads).
- **Static-first live updates.** The live script reads `prices.json?v=<minute>` first. It uses the REST route only when the file is missing, unreadable or older than 3 × the feed interval. You can switch the source under **Display → Data source for live updates**.
- **Lighter polling.**
  - The browser polls only while the tab is visible and never on pages without price markup.
  - After 3 failures it backs off ×2 per failure, up to 10 minutes.
  - It stops after 30 minutes without activity and resumes on scroll, focus or a key press.
  - The browser interval is a separate setting (1, 2 or 5 minutes, or the feed interval).
- **Cache-friendly REST.**
  - `Cache-Control: public, max-age=<min(interval,60)>, stale-while-revalidate=<interval>`.
  - `If-None-Match` is normalised, so ETags that proxies rewrite (nginx `"…-gzip"`, `W/"…"`) still get **304**.
- **WooCommerce.**
  - Recalculation starts only when the rate moves ≥ 0.5 %, at most once every 10 minutes by default, and optionally never during quiet hours.
  - Only products whose price actually changed are saved.
  - Their cached pages are purged in LiteSpeed Cache, WP Rocket, W3 Total Cache and WP Super Cache.
- If the uploads folder is read-only, Sar-Zar silently uses REST and warns in Site Health and on the dashboard.

### Cache plugins

Front-end prices are always filled by JavaScript, so cached HTML pages stay correct. Recommended settings:

- Exclude `/wp-json/sar-zar/` from page/REST caching, or give it a TTL of 60 s or less.
- If your plugin "delays JavaScript until user interaction" (WP Rocket, LiteSpeed, FlyingPress, Perfmatters …), exclude `sar-zar-live`.
  - Sar-Zar already adds `data-no-defer="1"`, `data-no-optimize="1"`, `data-cfasync="false"` and `nowprocket` to its script tags.
  - Change these attributes with the `sar_zar/live_script_attributes` filter.
- Use a **real cron job** so prices are fetched on time even without visitors: `* * * * * wp cron event run --due-now`.

## REST API (`sar-zar/v1`)

Public routes:

- `GET /wp-json/sar-zar/v1/prices?feeds=gold18,usd`
- `GET /wp-json/sar-zar/v1/price/gold18`

```json
{ "feed": "gold18", "value": 26376600, "high": 26398900, "low": 25796700, "change": 578800,
  "change_percent": 2.24, "unit": "toman", "updated": "2026-11-28T09:37:54+00:00",
  "fetched_at": "2026-11-28T09:38:10+00:00", "stale": false, "source": "cafebazaar" }
```

Responses carry ETag and Cache-Control headers. They never contain connection URLs or secrets.

Admin routes need `manage_options` (or `manage_woocommerce` for pricing) and a REST nonce:

- `POST /admin/connections/{id}/test`
- `GET /admin/connections/{id}/tools`
- `POST /admin/connections/{id}/call`
- `POST /admin/preview`
- `POST /admin/refresh`
- `GET|POST /admin/recalc`
- `GET /admin/logs`
- `POST /admin/wc/preview`

## WP-CLI

```
wp sar-zar status
wp sar-zar fetch [--feed=gold18]
wp sar-zar test <connection-id>
wp sar-zar tools <connection-id> [--refresh]
wp sar-zar call <connection-id> <tool> --args='{"symbols":["geram18"]}'
wp sar-zar recalc [--dry-run]
```

## Hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `sar_zar/price_updated` | action | `$feed, $new, $old` |
| `sar_zar/fetch_failed` | action | `$feed, $errors` |
| `sar_zar/feeds_saved` | action | – |
| `sar_zar/loaded` | action | `$plugin` |
| `sar_zar/feed_value` | filter | `$reading, $feed` |
| `sar_zar/product_price` | filter | `$breakdown, $product` |
| `sar_zar/format_number` | filter | `$formatted, $value, $args` |
| `sar_zar/mcp_request_args` | filter | `$http_args, $url` |
| `sar_zar/fetch_completed` | action | `$report` |
| `sar_zar/live_script_attributes` | filter | `$attributes` |
| `sar_zar/purge_post_ids` | filter | `$post_ids` |
| `sar_zar/posts_purged` | action | `$post_ids` |

## Scheduling

WP-Cron runs only when the site has visitors. For exact intervals, add a real cron job:

```
* * * * * wp cron event run --due-now --path=/path/to/wordpress
```

Then you can set `DISABLE_WP_CRON` and turn off on-demand refresh.

## FAQ

**Is my token safe?**
It is encrypted at rest with libsodium (`sodium_crypto_secretbox`, key derived from `wp_salt('auth')`). It is shown masked and is never sent to the browser, logged, exported or returned by the REST API.

**What does the free mcpfarsi tier allow?**
About 30 tool runs per day without an account. Use long intervals. Quota errors (HTTP 429) are shown clearly, and the connection backs off automatically.

**Does it work without WooCommerce?**
Yes. Only the pricing module needs WooCommerce.

## Privacy and external services

Sar-Zar has no service of its own. It calls only the MCP servers you configure, and only after you press **Start fetching prices**.

What is sent:

- the tool name and its arguments;
- your token, only for connections that need one, and only to that connection's own endpoint.

No visitor or customer data is sent and there is no tracking. The `readme.txt` file lists each preset and what is sent.

## Development

```bash
composer install && npm ci
vendor/bin/phpcs            # WordPress Coding Standards + PHP 7.4 compatibility
vendor/bin/phpstan analyse  # level 5
vendor/bin/phpunit          # unit + live (live tests are skipped without tokens)
npm run lint:js && npm test && npm run build
bash bin/i18n.sh            # .pot, .mo and script JSON
node tests/e2e/run.mjs      # WordPress Playground end-to-end test (no Docker)
php bin/build-dist.php      # build/sar-zar and dist/sar-zar-x.y.z.zip
```

For live tests, put `SAR_ZAR_TEST_CAFEBAZAAR_TOKEN=...` in the git-ignored `.env.local` file.

## Contributing

Issues and pull requests are welcome. Please run the checks above. Use conventional commits and never commit tokens.

## License

GPL-2.0-or-later.

## Author

Built by **sardinaweb** – [https://sardinaweb.com/](https://sardinaweb.com/)

---

<div dir="rtl">

## فارسی

**زرینا** قیمت لحظه‌ای بازار ایران را از **سرورهای MCP** (پروتکل Model Context Protocol با انتقال Streamable HTTP) می‌گیرد: طلای ۱۸ و ۲۴ عیار هر گرم، مثقال، سکه، دلار و موارد دیگر. سپس:

- **قیمت‌ها را هر جای سایت نمایش می‌دهد**: شورت‌کد، بلوک گوتنبرگ، ویجت و تگ پویای المنتور، ابزارک کلاسیک، تابع PHP و REST API، با امکان به‌روزرسانی زنده در مرورگر؛
- **قیمت محصولات ووکامرس را حساب می‌کند**: وزن × نرخ لحظه‌ای طلا، به‌همراه اجرت، سود، مالیات، هزینه‌های جانبی، گرد کردن و تشخیص تومان و ریال.

### چرا MCP؟

بیشتر افزونه‌های قیمت به یک API ثابت وابسته‌اند. اگر آن API تغییر کند، گران شود یا از دسترس خارج شود، قیمت‌های فروشگاه دیگر به‌روز نمی‌شوند.

MCP یک **پروتکل مشترک** برای سرورهای داده است. زرینا با MCP کار می‌کند، پس می‌توانید:

- هر تعداد اتصال که بخواهید اضافه کنید؛
- ابزارهای هر سرور را ببینید و امتحان کنید؛
- خروجی هر ابزار را بدون کدنویسی و از داخل پیشخوان به یک «فید قیمت» وصل کنید؛
- برای هر فید، منبع جایگزین از سرویس دیگری تعریف کنید.

### شروع سریع

۱. افزونه را نصب و فعال کنید.
۲. از منوی **زرینا**، اگر خواستید توکن رایگان [هاب MCP کافه‌بازار](https://mcp.cafebazaar.ir/servers/tgju) را وارد کنید.
۳. دکمه‌ی **شروع دریافت قیمت‌ها** را بزنید. تا این دکمه زده نشود هیچ درخواستی به هیچ سروری فرستاده نمی‌شود. بدون توکن، ارزبین استفاده می‌شود.
۴. شورت‌کد `[sar_zar_table]` را در یک برگه قرار دهید.
۵. برای ووکامرس به **زرینا ← ووکامرس** بروید و قیمت‌گذاری خودکار را روشن کنید. سپس آن را برای محصولات فعال کنید: از زبانه‌ی «زرینا» در صفحه‌ی ویرایش محصول، یا با کار دسته‌جمعی «محاسبه‌ی دوباره با زرینا».

### منابع MCP سازگار

زرینا با هر سرور MCP که از طریق **Streamable HTTP** در دسترس باشد کار می‌کند. پیش‌تنظیم‌های آماده:

- **[هاب MCP کافه‌بازار](https://mcp.cafebazaar.ir)، سرور TGJU**
  - نشانی: `https://mcp.cafebazaar.ir/mcp/tgju`
  - احراز هویت: توکن Bearer
  - ابزار اصلی `get_quotes` با آرگومان `symbols` است. سرورهای دیگر هاب هم با نشانی `https://mcp.cafebazaar.ir/mcp/{id}` قابل استفاده‌اند.
- **روتر [mcpfarsi.ir](https://mcpfarsi.ir)**
  - نشانی: `https://mcp.mcpfarsi.ir/mcp`
  - احراز هویت: کلید API
  - ابزارهای همه‌ی سرورهایی را که در داشبورد خود فعال کرده‌اید در اختیار می‌گذارد.
  - سهمیه‌ی رایگان محدود است؛ بازه‌ی به‌روزرسانی را طولانی بگذارید.
- **[ارزبین](https://www.arzbin.com/)**
  - نشانی: `https://hub.arzbin.com/mcp`
  - بدون توکن؛ قیمت‌ها به تومان است.
  - منبع جایگزین پیش‌فرض.
- **سرورهای پروژه‌ی متن‌باز [iran-mcp](https://github.com/sepehr071/iran-mcp)** (مجوز MIT، از sepehr071)
  - این سرورها معمولاً به‌صورت محلی و با stdio اجرا می‌شوند، ولی وردپرس نمی‌تواند پردازش محلی اجرا کند. دو راه دارید:
  - از طریق روتر mcpfarsi.ir؛
  - یا اجرای سرور روی یک VPS پشت یک پل stdio به Streamable HTTP، و افزودن آن به‌عنوان «سرور MCP سفارشی». نمونه در بخش انگلیسی بالا آمده است.
- **هر سرور MCP دیگر**، به‌عنوان «سرور MCP سفارشی».

از کافه‌بازار، mcpfarsi.ir، ارزبین و پروژه‌ی iran-mcp، و از TGJU به‌عنوان منتشرکننده‌ی داده‌ها سپاسگزاریم. **زرینا با هیچ‌کدام از آن‌ها وابستگی یا همکاری رسمی ندارد.**

### فیدهای قیمت و نگاشت

هر فید یک فهرست مرتب از منابع دارد.

- **منبع MCP** شامل این موارد است:
  - اتصال، ابزار و آرگومان‌ها (JSON)؛
  - مسیر مقدار، مثلاً `quotes[symbol=geram18].toman.price`؛
  - مسیرهای اختیاری بیشینه، کمینه، تغییر، درصد تغییر، زمان به‌روزرسانی و کهنه‌بودن؛
  - واحد (تومان، ریال یا خودکار)؛
  - ضریب، مثلاً `1/4.608` برای تبدیل مثقال به گرم.
- **منبع دستی** یک عدد ثابت است.

دکمه‌ی «اجرا و انتخاب از پاسخ» پاسخ سرور را به‌صورت درختی نشان می‌دهد؛ با کلیک روی هر عدد، مسیر آن خودکار پر می‌شود.

درخواست‌هایی که ابزار یکسانی را صدا می‌زنند در یک فراخوانی ادغام می‌شوند.

یک منبع در این حالت‌ها کنار گذاشته می‌شود و منبع بعدی امتحان می‌شود:

- خطا بدهد؛
- قیمت را کهنه اعلام کند؛
- قیمتش از حداکثر عمر مجاز (پیش‌فرض ۳۰ دقیقه) قدیمی‌تر باشد. این حد در جمعه‌ها و تعطیلات بیشتر است؛
- بیش از ۱۵٪ جهش داشته باشد و این جهش دو بار پشت سر هم تأیید نشده باشد.

اگر همه‌ی منابع شکست بخورند، آخرین قیمت معتبر با برچسب «با تأخیر» نمایش داده می‌شود. اعلان مدیریت و هشدار «سلامت سایت» هم نمایش داده می‌شود.

### شورت‌کدها

- `[sar_zar_price feed="gold18"]` – قیمت
  - ویژگی‌ها: `field`، `unit` (`toman` یا `rial`)، `digits` (`fa` یا `en`)، `decimals`، `prefix`، `suffix`، `live`، `class`
- `[sar_zar_change feed="gold18" show="both" arrows="1"]` – تغییر قیمت با فلش سبز (افزایش) یا قرمز (کاهش)
- `[sar_zar_updated feed="gold18" format="relative" calendar="jalali"]` – زمان آخرین به‌روزرسانی
- `[sar_zar_table feeds="gold18,gold24,coin_emami,usd"]` – جدول قیمت‌ها
- `[sar_zar_ticker]` – نوار متحرک؛ با نگه‌داشتن نشانگر موس متوقف می‌شود و تنظیم «کاهش حرکت» را رعایت می‌کند
- `[sar_zar_chart feed="gold18" days="7"]` – نمودار سبک SVG
- `[sar_zar_calculator]` – ماشین‌حساب طلا
- `[sar_zar_product_breakdown]` – ریز محاسبه‌ی قیمت محصول
- `[sar_zar_status]` – نشان «زنده / با تأخیر»

### فرمول قیمت‌گذاری ووکامرس

```
ارزش طلا = وزن × نرخ عیار
اجرت    = ارزش طلا × درصد اجرت
سود     = (ارزش طلا + اجرت) × درصد سود
مالیات  = (اجرت + سود) × درصد مالیات      (پیش‌فرض ۹٪)
قیمت نهایی = جمع موارد بالا + هزینه‌های جانبی  ←  گرد کردن به گام دلخواه (رو به بالا، پایین یا نزدیک‌ترین)
```

نمونه‌ی محاسبه در بخش انگلیسی آمده است. نمونه‌ی ساده: با «فقط وزن × نرخ» و گرد کردن رو به بالا به ۱۰٬۰۰۰ تومان، عدد ۲۳۶٬۲۸۲٬۵۰۷ به ۲۳۶٬۲۹۰٬۰۰۰ تبدیل می‌شود.

**دو حالت:**

- **ذخیره‌ای**: قیمت محصولات در دسته‌های پس‌زمینه بازنویسی می‌شود.
- **زنده**: قیمت هنگام هر بار نمایش صفحه محاسبه می‌شود.

**امکانات دیگر:**

- محصولات ساده و متغیر؛
- تنظیم جداگانه برای هر محصول؛
- درصد سود برای هر دسته‌بندی؛
- قفل قیمت در سبد خرید؛
- ذخیره‌ی ریز محاسبه روی هر سفارش؛
- سازگاری با HPOS.

### REST و WP-CLI

- `GET /wp-json/sar-zar/v1/prices?feeds=gold18,usd`
- `wp sar-zar status`، `wp sar-zar fetch`، `wp sar-zar test`، `wp sar-zar tools`، `wp sar-zar call`، `wp sar-zar recalc`

### کارایی

روی هاست معمولی، هر درخواستی که وردپرس را اجرا کند ۱ تا ۲ ثانیه زمان سرور می‌گیرد؛ یک فایل ثابت فقط چند میلی‌ثانیه. زرینا ترافیک بازدیدکنندگان را از وردپرس دور نگه می‌دارد:

- **فایل ثابت قیمت‌ها.**
  - پس از هر دریافت قیمت، قیمت‌های عمومی در `wp-content/uploads/sar-zar/prices.json` نوشته می‌شوند.
  - نوشتن اتمی است: اول یک فایل موقت نوشته و بعد جایگزین می‌شود.
  - فایل هیچ توکن یا نشانی اتصالی ندارد.
- **به‌روزرسانی زنده از فایل ثابت.**
  - اسکریپت سایت اول همین فایل را می‌خواند.
  - فقط اگر فایل نباشد یا قدیمی باشد، از REST API استفاده می‌کند.
  - تنظیم مربوط: «نمایش ← منبع داده برای به‌روزرسانی زنده».
- **درخواست‌های کمتر از مرورگر.**
  - فقط وقتی زبانه‌ی مرورگر دیده می‌شود.
  - پس از خطا، فاصله‌ی درخواست‌ها بیشتر می‌شود (تا ۱۰ دقیقه).
  - پس از ۳۰ دقیقه بی‌فعالیتی متوقف می‌شود و با اسکرول یا کلیک ادامه پیدا می‌کند.
  - تنظیم «فاصله‌ی به‌روزرسانی در مرورگر بازدیدکننده» جدا از بازه‌ی دریافت قیمت در سرور است.
- **REST سازگار با کش.** حتی وقتی nginx به ETag پسوند `-gzip` اضافه می‌کند، پاسخ ۳۰۴ برمی‌گردد.
- **ووکامرس.**
  - محاسبه‌ی دوباره فقط با تغییر نرخ از ۰٫۵٪ به بالا انجام می‌شود.
  - حداقل ۱۰ دقیقه بین دو محاسبه فاصله است، و می‌توانید «ساعات سکوت» هم تعیین کنید.
  - فقط محصولاتی ذخیره می‌شوند که قیمتشان واقعاً تغییر کرده، و کش صفحه‌ی همان محصولات پاک می‌شود.

**افزونه‌های کش:**

- مسیر `/wp-json/sar-zar/` را از کش مستثنا کنید، یا عمر کش آن را حداکثر ۶۰ ثانیه بگذارید.
- اگر افزونه‌ی کش اجرای جاوااسکریپت را تا تعامل کاربر به تأخیر می‌اندازد، `sar-zar-live` را مستثنا کنید.
- از کران واقعی استفاده کنید.

### حریم خصوصی

زرینا هیچ سرویس اختصاصی و هیچ ردیابی ندارد. فقط به سرورهایی که خودتان تعریف می‌کنید وصل می‌شود.

- آنچه فرستاده می‌شود: نام ابزار و آرگومان‌های آن.
- توکن شما فقط به سرور همان اتصال فرستاده می‌شود.
- توکن رمزنگاری‌شده ذخیره می‌شود و هرگز به مرورگر نمی‌رود و در لاگ ثبت نمی‌شود.

### سازنده

ساخته‌شده توسط **ساردیناوب** – [sardinaweb.com](https://sardinaweb.com/)

</div>
