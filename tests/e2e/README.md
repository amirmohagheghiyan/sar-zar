# End-to-end test (WordPress Playground, no Docker)

The e2e test boots a real WordPress with [WordPress Playground CLI](https://wordpress.github.io/wordpress-playground/developers/local-development/wp-playground-cli) (PHP compiled to WebAssembly, SQLite), so it needs **no Docker, MySQL or local web server**.

## Requirements

- Node.js 20+ and PHP 7.4+ on the host (PHP only builds the plugin folder)
- `composer install` (WP-CLI from `vendor/` runs the CLI commands and Plugin Check inside Playground)
- Internet access (WordPress, WooCommerce, Elementor and Plugin Check are downloaded on the first run; the live MCP servers are called)
- A Cafe Bazaar MCP Hub token in `SAR_ZAR_TEST_CAFEBAZAAR_TOKEN`. Put it in the git-ignored `.env.local` file:

  ```
  SAR_ZAR_TEST_CAFEBAZAAR_TOKEN=your-token
  ```

## Run

```
node tests/e2e/run.mjs
```

What it does:

1. Builds `build/sar-zar/` with `php bin/build-dist.php` (the same files as the release zip).
2. Starts Playground on port 9411 with `tests/e2e/blueprint.json`: site language **fa_IR**, WooCommerce, Elementor and Plugin Check installed, Sar-Zar activated. The site is kept in `tests/e2e/.playground/site` (delete it for a fresh install).
3. Mounts the test-only helper `tests/e2e/sar-zar-e2e.php` as a must-use plugin. It is protected by a random key that changes on every run.
4. Checks:
   - adds the token to the Cafe Bazaar preset, starts fetching and verifies all six default feeds;
   - creates a product (1.22 g, 18k) and verifies its price is `ceil(1.22 × gold18 / 10000) × 10000`;
   - renders every shortcode and both blocks, and checks the HTML;
   - calls the public REST routes (shape, ETag, 304 also for `"…-gzip"` and weak ETags, `stale-while-revalidate`, no connection URLs);
   - checks the static snapshot `uploads/sar-zar/prices.json` (exists, same payload as REST, no secrets);
   - with a headless Chrome/Edge (auto-detected, or `SAR_ZAR_E2E_BROWSER`), proves the live script fills prices from `prices.json` while REST is blocked, and falls back to REST after the file is deleted;
   - disables the primary connection and checks that the Arzbin fallback is used;
   - logs in as admin and verifies that every Sar-Zar admin tab, the Plugins screen (name, description, links) and the feed editor show **no English string** from the plugin's `.pot`;
   - greps every admin page, REST response, log and CLI output for the token;
   - stops the server and runs `wp sar-zar status|fetch|tools|test|call|recalc --dry-run` and `wp plugin check sar-zar` inside Playground. Playground has no `flock()`, so the runner removes `LOCK_EX` from the PHPCS copy bundled with Plugin Check **inside the disposable test site only**.
5. Writes the Plugin Check result to `tests/e2e/results/plugin-check.json` (committed), and `tests/e2e/output/report.json` plus the captured HTML and CLI output (git-ignored).

The exit code is 0 only when every check passes.
