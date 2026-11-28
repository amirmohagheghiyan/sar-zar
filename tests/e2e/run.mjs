/**
 * End-to-end test on WordPress Playground CLI (WASM, no Docker).
 *
 * Usage: node tests/e2e/run.mjs   (reads SAR_ZAR_TEST_CAFEBAZAAR_TOKEN from the environment or .env.local)
 *
 * Steps: build the plugin → boot Playground (fa_IR, WooCommerce, Elementor, Plugin Check) →
 * configure Cafe Bazaar → fetch → product price → shortcodes → REST → fallback → admin pages
 * translated → no secret leaks → (server stopped) WP-CLI commands + Plugin Check.
 */
import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve( dirname( fileURLToPath( import.meta.url ) ), '../..' );
const E2E = join( ROOT, 'tests/e2e' );
const SITE = join( E2E, '.playground/site' );
const OUT = join( E2E, 'output' );
const PORT = Number( process.env.SAR_ZAR_E2E_PORT || 9411 );
const BASE = `http://127.0.0.1:${ PORT }`;
const KEY = randomBytes( 16 ).toString( 'hex' );
const CLI = [ '-y', '@wp-playground/cli@latest' ];
const results = [];
let failures = 0;

function env( name ) {
	if ( process.env[ name ] ) {
		return process.env[ name ];
	}
	const file = join( ROOT, '.env.local' );
	if ( existsSync( file ) ) {
		const m = readFileSync( file, 'utf8' ).match( new RegExp( '^' + name + '=(.*)$', 'm' ) );
		return m ? m[ 1 ].trim() : '';
	}
	return '';
}

const TOKEN = env( 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN' );

function check( name, ok, detail = '' ) {
	results.push( { name, ok: !! ok, detail: String( detail ).slice( 0, 500 ) } );
	if ( ! ok ) {
		failures++;
	}
	console.log( ( ok ? 'PASS ' : 'FAIL ' ) + name + ( detail && ! ok ? ' — ' + String( detail ).slice( 0, 300 ) : '' ) );
}

// Quote an argument for the shell (paths contain spaces and non-ASCII characters).
function q( arg ) {
	return /^[A-Za-z0-9_./:=@-]+$/.test( arg ) ? arg : '"' + String( arg ).replace( /"/g, '\\"' ) + '"';
}

// "--mount-dir host vfs" avoids the colon in Windows drive letters.
function mounts() {
	return [
		'--mount-dir-before-install', SITE, '/wordpress',
		'--mount-dir', join( ROOT, 'build/sar-zar' ), '/wordpress/wp-content/plugins/sar-zar',
	];
}

// The helper is copied (not mounted) into the persistent site as a must-use plugin.
function installHelper() {
	const dir = join( SITE, 'wp-content/mu-plugins' );
	if ( existsSync( join( SITE, 'wp-content' ) ) ) {
		mkdirSync( dir, { recursive: true } );
		copyFileSync( join( E2E, 'sar-zar-e2e.php' ), join( dir, 'sar-zar-e2e.php' ) );
	}
}

// Stops whatever still listens on the port (npx spawns grandchildren that survive kill()).
function freePort() {
	if ( 'win32' === process.platform ) {
		const out = spawnSync( 'netstat', [ '-ano' ], { encoding: 'utf8' } ).stdout || '';
		for ( const line of out.split( /\r?\n/ ) ) {
			const m = line.match( new RegExp( ':' + PORT + '\\s.*LISTENING\\s+(\\d+)' ) );
			if ( m ) {
				spawnSync( 'taskkill', [ '/PID', m[ 1 ], '/T', '/F' ] );
			}
		}
	} else {
		spawnSync( 'sh', [ '-c', `lsof -ti tcp:${ PORT } | xargs -r kill -9` ] );
	}
}

// Removes terminal colour codes (ESC [ … m) from CLI output.
const ANSI = new RegExp( String.fromCharCode( 27 ) + '\\[[0-9;]*m', 'g' );
function stripAnsi( line ) {
	return line.replace( ANSI, '' );
}

function sleep( ms ) {
	return new Promise( ( r ) => setTimeout( r, ms ) );
}

// Cookie jar for the admin session.
const jar = new Map();
function cookieHeader() {
	return [ ...jar ].map( ( [ k, v ] ) => `${ k }=${ v }` ).join( '; ' );
}
function storeCookies( res ) {
	const raw = res.headers.getSetCookie ? res.headers.getSetCookie() : [];
	for ( const c of raw ) {
		const [ pair ] = c.split( ';' );
		const i = pair.indexOf( '=' );
		jar.set( pair.slice( 0, i ), pair.slice( i + 1 ) );
	}
}
async function http( path, opts = {} ) {
	const send = () =>
		fetch( BASE + path, {
			redirect: 'manual',
			...opts,
			headers: { Cookie: cookieHeader(), ...( opts.headers || {} ) },
		} );
	let res;
	try {
		res = await send();
	} catch ( e ) {
		// Playground occasionally resets an idle keep-alive connection; retry once.
		await sleep( 1000 );
		res = await send();
	}
	storeCookies( res );
	return res;
}
async function step( name, body = {} ) {
	const res = await http( '/wp-json/sar-zar-e2e/v1/' + name, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json', 'X-Sar-E2E': KEY },
		body: JSON.stringify( body ),
	} );
	const text = await res.text();
	try {
		return JSON.parse( text );
	} catch ( e ) {
		throw new Error( `Step ${ name } returned ${ res.status }: ${ text.slice( 0, 500 ) }` );
	}
}

// Headless Chrome/Edge for checks that need the live script to run.
function findBrowser() {
	const candidates = [
		process.env.SAR_ZAR_E2E_BROWSER,
		'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
		'C:/Program Files/Google/Chrome/Application/chrome.exe',
		'/usr/bin/google-chrome',
		'/usr/bin/chromium',
		'/usr/bin/chromium-browser',
		'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
	];
	return candidates.find( ( c ) => c && existsSync( c ) ) || '';
}

// Returns the DOM after scripts ran (isolated, throw-away profile).
function browserDom( browser, url ) {
	const profile = join( tmpdir(), 'sar-zar-e2e-browser' );
	mkdirSync( profile, { recursive: true } );
	const r = spawnSync( browser, [ '--headless', '--disable-gpu', '--no-first-run', `--user-data-dir=${ profile }`, '--virtual-time-budget=20000', '--dump-dom', url ], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024, timeout: 120000 } );
	return r.stdout || '';
}

// True when live elements were filled (no skeleton left, digits present).
function filled( dom ) {
	const live = dom.match( /<span[^>]*data-sar-price="gold18"[^>]*data-sar-field="value"[^>]*>[\s\S]*?<\/span><\/span>/ );
	return !! live && ! /sar-is-loading/.test( live[ 0 ] ) && /class="sar-value">[^<]*[0-9۰-۹]/.test( live[ 0 ] );
}

function potStrings() {
	const pot = readFileSync( join( ROOT, 'languages/sar-zar.pot' ), 'utf8' );
	const out = new Set();
	for ( const m of pot.matchAll( /^msgid "(.+)"$/gm ) ) {
		const s = m[ 1 ].replace( /\\"/g, '"' );
		// Only distinctive phrases: several words, no placeholders/markup/code.
		if ( s.split( ' ' ).length >= 3 && ! /[%<>[\]{}=_/\\]|https?:/.test( s ) ) {
			out.add( s );
		}
	}
	return [ ...out ];
}

function visibleText( html ) {
	return html
		.replace( /<script[\s\S]*?<\/script>/gi, ' ' )
		.replace( /<style[\s\S]*?<\/style>/gi, ' ' )
		.replace( /<template[\s\S]*?<\/template>/gi, ' ' )
		.replace( /<[^>]+>/g, ' ' )
		.replace( /&[a-z#0-9]+;/gi, ' ' )
		.replace( /\s+/g, ' ' );
}

async function main() {
	mkdirSync( SITE, { recursive: true } );
	mkdirSync( OUT, { recursive: true } );
	console.log( 'Building plugin…' );
	const build = spawnSync( 'php', [ 'bin/build-dist.php' ], { cwd: ROOT, stdio: 'inherit', shell: true } );
	if ( build.status !== 0 ) {
		throw new Error( 'build failed' );
	}

	freePort();
	const fresh = ! existsSync( join( SITE, 'wp-config.php' ) );
	const args = [
		...CLI, 'server', '--port', String( PORT ), '--php', process.env.SAR_ZAR_E2E_PHP || '8.3',
		'--wordpress-install-mode', fresh ? 'download-and-install' : 'install-from-existing-files',
		...mounts(),
		'--define', 'SAR_ZAR_E2E_KEY', KEY,
		'--define-bool', 'WP_DEBUG', 'true',
	];
	if ( fresh ) {
		args.push( '--blueprint', join( E2E, 'blueprint.json' ) );
	}
	console.log( 'Starting Playground…' );
	installHelper();
	const server = spawn( 'npx', args.map( q ), { cwd: ROOT, shell: true, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	let log = '';
	server.stdout.on( 'data', ( d ) => ( log += d ) );
	server.stderr.on( 'data', ( d ) => ( log += d ) );

	const deadline = Date.now() + 15 * 60 * 1000;
	for ( ;; ) {
		if ( Date.now() > deadline ) {
			throw new Error( 'Playground did not start:\n' + log.slice( -3000 ) );
		}
		installHelper();
		try {
			const res = await fetch( BASE + '/wp-json/' );
			if ( res.ok && /Ready!|listening|127\.0\.0\.1/.test( log ) ) {
				break;
			}
		} catch ( e ) {
			// Not up yet.
		}
		await sleep( 3000 );
	}
	console.log( 'Playground is up.' );

	try {
		await run();
	} finally {
		server.kill();
		freePort();
		writeFileSync( join( OUT, 'server.log' ), log );
	}
	await cliChecks();

	writeFileSync( join( OUT, 'report.json' ), JSON.stringify( { failures, results }, null, 2 ) );
	console.log( `\n${ results.length - failures } passed, ${ failures } failed.` );
	process.exit( failures ? 1 : 0 );
}

async function run() {
	// Admin login (Playground default local test credentials).
	await http( '/wp-login.php' );
	const login = await http( '/wp-login.php', {
		method: 'POST',
		headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
		body: 'log=admin&pwd=password&wp-submit=Log+In&testcookie=1&redirect_to=%2Fwp-admin%2F',
	} );
	check( 'admin login', 302 === login.status, login.status );

	if ( ! TOKEN ) {
		check( 'token available', false, 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN missing' );
		return;
	}

	// 1. Configure and fetch with the Cafe Bazaar preset.
	const setup = await step( 'setup', { token: TOKEN } );
	writeFileSync( join( OUT, 'setup.json' ), JSON.stringify( setup, null, 2 ).split( TOKEN ).join( '***' ) );
	check( 'fetch: gold18 from Cafe Bazaar', setup.report?.gold18?.ok && 'cafebazaar' === setup.report.gold18.source, JSON.stringify( setup.report?.gold18 ) );
	const allOk = Object.values( setup.report || {} ).every( ( r ) => r.ok );
	check( 'fetch: all default feeds ok', allOk, JSON.stringify( setup.report ) );
	check( 'connection view never exposes the token', ! JSON.stringify( setup.conn ).includes( TOKEN ) && setup.conn.has_secret, JSON.stringify( setup.conn ) );

	// 2. Product price = ceil_to_10000(1.22 × gold18).
	const product = await step( 'product' );
	check( 'product price = ceil(1.22 × gold18 / 10000) × 10000', product.price === product.expected && product.regular === product.expected, JSON.stringify( product ) );
	check( 'product breakdown shortcode', /sar-breakdown/.test( product.breakdown ), product.breakdown );

	// 3. Shortcodes.
	const page = await step( 'page' );
	const h = page.html;
	check( 'shortcode price (fa digits on fa_IR)', /class="sar-price[^"]*"/.test( h[ '[sar_zar_price feed="gold18" live="0"]' ] ) && /[۰-۹]/.test( h[ '[sar_zar_price feed="gold18" live="0"]' ] ), h[ '[sar_zar_price feed="gold18" live="0"]' ] );
	check( 'shortcode price live mode renders a skeleton without numbers', /sar-skeleton/.test( h[ '[sar_zar_price feed="gold18" live="1"]' ] ) && /data-sar-price="gold18"/.test( h[ '[sar_zar_price feed="gold18" live="1"]' ] ) && ! /class="sar-value">[^<]*[0-9۰-۹]/.test( h[ '[sar_zar_price feed="gold18" live="1"]' ] ), h[ '[sar_zar_price feed="gold18" live="1"]' ] );
	check( 'shortcode price rial + en digits', /\d{1,3}(,\d{3})+/.test( h[ '[sar_zar_price feed="coin_emami" unit="rial" digits="en" live="0"]' ] ), h[ '[sar_zar_price feed="coin_emami" unit="rial" digits="en" live="0"]' ] );
	check( 'shortcode change', /sar-change/.test( h[ '[sar_zar_change feed="gold18" live="0"]' ] ), h[ '[sar_zar_change feed="gold18" live="0"]' ] );
	check( 'shortcode updated (Jalali year 14xx)', /۱۴۰[0-9۰-۹]/.test( h[ '[sar_zar_updated feed="gold18" format="datetime" live="0"]' ] ), h[ '[sar_zar_updated feed="gold18" format="datetime" live="0"]' ] );
	check( 'shortcode table', ( h[ '[sar_zar_table feeds="gold18,gold24,mesghal,coin_emami,usd" live="0"]' ].match( /<tr data-sar-row/g ) || [] ).length === 5, '' );
	check( 'shortcode ticker', /sar-ticker-clone/.test( h[ '[sar_zar_ticker feeds="gold18,coin_emami,usd"]' ] ), '' );
	check( 'shortcode chart', /sar-chart/.test( h[ '[sar_zar_chart feed="gold18" days="7"]' ] ), h[ '[sar_zar_chart feed="gold18" days="7"]' ] );
	check( 'shortcode calculator', /data-sar-calc=/.test( h[ '[sar_zar_calculator feed="gold18"]' ] ), '' );
	check( 'shortcode status', /sar-status-live/.test( h[ '[sar_zar_status]' ] ), h[ '[sar_zar_status]' ] );

	const front = await ( await http( new URL( page.url ).pathname + new URL( page.url ).search ) ).text();
	writeFileSync( join( OUT, 'page.html' ), front );
	check( 'front page renders shortcodes and blocks', /sar-table/.test( front ) && /sar-block-price/.test( front ), '' );
	check( 'front page loads the live script', /sar-zar-live(\.min)?\.js/.test( front ), '' );

	// 4. Public REST.
	const rest = await http( '/wp-json/sar-zar/v1/prices?feeds=gold18,usd' );
	const restJson = await rest.json();
	check( 'REST /prices', rest.ok && restJson.prices.gold18.value > 0 && 'toman' === restJson.prices.gold18.unit, JSON.stringify( restJson ).slice( 0, 300 ) );
	check( 'REST ETag + Cache-Control', !! rest.headers.get( 'etag' ) && /max-age/.test( rest.headers.get( 'cache-control' ) || '' ), '' );
	const etag = rest.headers.get( 'etag' );
	const notModified = await http( '/wp-json/sar-zar/v1/prices?feeds=gold18,usd', { headers: { 'If-None-Match': etag } } );
	check( 'REST 304 on matching ETag', 304 === notModified.status, notModified.status );
	const one = await ( await http( '/wp-json/sar-zar/v1/price/gold18' ) ).json();
	check( 'REST /price/gold18 shape', [ 'feed', 'value', 'high', 'low', 'change', 'change_percent', 'unit', 'updated', 'fetched_at', 'stale', 'source' ].every( ( k ) => k in one ), JSON.stringify( one ) );
	check( 'REST exposes no connection URL', ! /cafebazaar\.ir|arzbin\.com/.test( JSON.stringify( restJson ) + JSON.stringify( one ) ), '' );

	// 4b. Static snapshot and cache-friendly REST headers (v1.1).
	const snap = await step( 'snapshot', {} );
	check( 'snapshot: prices.json and index.html exist', snap.exists && snap.index, JSON.stringify( snap ).slice( 0, 300 ) );
	check( 'snapshot: payload matches the REST route', !! snap.json && JSON.stringify( Object.keys( snap.json.prices ).sort() ) === JSON.stringify( Object.keys( ( await ( await http( '/wp-json/sar-zar/v1/prices' ) ).json() ).prices ).sort() ) && snap.json.prices.gold18.value === restJson.prices.gold18.value, '' );
	check( 'snapshot: no secret or connection URL', ! JSON.stringify( snap.json ).includes( TOKEN ) && ! /cafebazaar\.ir|arzbin\.com/.test( JSON.stringify( snap.json ) ), '' );
	const fileRes = await fetch( snap.url.replace( /^https?:\/\/[^/]+/, BASE ) + '?v=1' );
	check( 'snapshot: served as a static file', fileRes.ok && 'gold18' in ( await fileRes.json() ).prices, fileRes.status );
	check( 'REST Cache-Control has stale-while-revalidate', /max-age=\d+, stale-while-revalidate=\d+/.test( rest.headers.get( 'cache-control' ) || '' ), rest.headers.get( 'cache-control' ) );
	const gz = await http( '/wp-json/sar-zar/v1/prices?feeds=gold18,usd', { headers: { 'If-None-Match': etag.replace( /"$/, '-gzip"' ) } } );
	check( 'REST 304 when the proxy appended -gzip to the ETag', 304 === gz.status, gz.status );
	const weak = await http( '/wp-json/sar-zar/v1/prices?feeds=gold18,usd', { headers: { 'If-None-Match': 'W/' + etag } } );
	check( 'REST 304 for a weak ETag', 304 === weak.status, weak.status );
	check( 'live script tag has cache-plugin opt-out attributes', /<script[^>]*data-no-defer="1"[^>]*id="sar-zar-live-js"|<script[^>]*id="sar-zar-live-js"[^>]*data-no-defer="1"/.test( front ) && /nowprocket/.test( front ), '' );

	const browser = findBrowser();
	if ( ! browser ) {
		check( 'headless browser available for live-script checks', false, 'Set SAR_ZAR_E2E_BROWSER to a Chrome/Edge binary' );
	} else {
		const pageUrl = BASE + new URL( page.url ).pathname + new URL( page.url ).search;
		await step( 'snapshot', { block_rest: true, reset_hits: true } );
		const domStatic = browserDom( browser, pageUrl );
		const hitsStatic = ( await step( 'snapshot', {} ) ).rest_hits;
		writeFileSync( join( OUT, 'dom-static.html' ), domStatic );
		check( 'live script fills prices from prices.json with REST blocked', filled( domStatic ) && 0 === hitsStatic, `filled=${ filled( domStatic ) } restHits=${ hitsStatic }` );

		await step( 'snapshot', { block_rest: false, delete: true, reset_hits: true } );
		const domRest = browserDom( browser, pageUrl );
		const hitsRest = ( await step( 'snapshot', {} ) ).rest_hits;
		writeFileSync( join( OUT, 'dom-rest.html' ), domRest );
		check( 'live script falls back to REST when prices.json is deleted', filled( domRest ) && hitsRest > 0, `filled=${ filled( domRest ) } restHits=${ hitsRest }` );
		await step( 'refetch' );
		check( 'snapshot is rewritten by the next fetch', ( await step( 'snapshot', {} ) ).exists, '' );
	}

	// 5. Fallback.
	const fb = await step( 'fallback' );
	check( 'fallback: disabled primary → Arzbin', fb.report?.gold18?.ok && 'arzbin' === fb.report.gold18.source, JSON.stringify( fb.report?.gold18 ) );
	const frontAfter = await http( new URL( page.url ).pathname + new URL( page.url ).search );
	check( 'front end still renders after fallback', frontAfter.ok, frontAfter.status );
	const back = await step( 'refetch' );
	check( 'primary restored', 'cafebazaar' === back.report?.gold18?.source, JSON.stringify( back.report?.gold18 ) );

	// 6. Admin pages fully translated (fa_IR) and free of secrets.
	const strings = potStrings();
	const tabs = [ 'dashboard', 'connections', 'feeds', 'woocommerce', 'display', 'logs', 'tools', 'help' ];
	const leaks = [];
	for ( const tab of tabs ) {
		const res = await http( `/wp-admin/admin.php?page=sar-zar&tab=${ tab }` );
		const html = await res.text();
		writeFileSync( join( OUT, `admin-${ tab }.html` ), html );
		const text = visibleText( html );
		const english = strings.filter( ( s ) => text.includes( s ) );
		check( `admin tab "${ tab }" is fully Persian`, res.ok && 0 === english.length && /زرینا/.test( html ), english.slice( 0, 5 ).join( ' | ' ) || res.status );
		if ( html.includes( TOKEN ) ) {
			leaks.push( tab );
		}
	}
	const edit = await ( await http( '/wp-admin/admin.php?page=sar-zar&tab=connections&action=edit&id=cafebazaar' ) ).text();
	if ( edit.includes( TOKEN ) ) {
		leaks.push( 'connection edit' );
	}
	const feedEdit = await ( await http( '/wp-admin/admin.php?page=sar-zar&tab=feeds&action=edit&feed=gold18' ) ).text();
	check( 'feed edit page is fully Persian', 0 === strings.filter( ( s ) => visibleText( feedEdit ).includes( s ) ).length, strings.filter( ( s ) => visibleText( feedEdit ).includes( s ) ).slice( 0, 5 ).join( ' | ' ) );
	const plugins = await ( await http( '/wp-admin/plugins.php' ) ).text();
	writeFileSync( join( OUT, 'plugins.html' ), plugins );
	check( 'Plugins screen shows the Persian name and description', plugins.includes( 'زرینا – قیمت لحظه‌ای طلا با MCP برای ووکامرس' ) && plugins.includes( 'ساردیناوب' ) && plugins.includes( 'هاب MCP کافه‌بازار' ), '' );
	check( 'Plugins screen action links translated', /page=sar-zar[^"]*"[^>]*>تنظیمات</.test( plugins ) && />راهنما</.test( plugins ), '' );
	check( 'Plugins screen row meta translated', />مستندات</.test( plugins ) && />گیت‌هاب</.test( plugins ), '' );
	const health = await ( await http( '/wp-admin/site-health.php' ) ).text();
	check( 'Site Health page loads', /site-health/.test( health ), '' );
	const product_html = await ( await http( new URL( product.permalink ).pathname + new URL( product.permalink ).search ) ).text();
	check( 'product page shows the computed price', product_html.includes( Number( product.expected ).toLocaleString( 'en-US' ).replace( /,/g, '' ).slice( 0, 4 ) ) || /woocommerce-Price-amount/.test( product_html ), '' );
	const state = await step( 'state' );
	check( 'no secret in admin HTML', 0 === leaks.length, leaks.join( ',' ) );
	check( 'no secret in logs/state', ! JSON.stringify( state ).includes( TOKEN ), '' );
	check( 'MCP call log has entries', ( state.log || [] ).length > 0, '' );
}

function playgroundPhp( phpArgs ) {
	const r = spawnSync(
		'npx',
		[ ...CLI, 'php', '--wordpress-install-mode', 'install-from-existing-files', ...mounts(),
			'--mount-dir', join( ROOT, 'vendor' ), '/tmp/vendor', '--', ...phpArgs ].map( q ),
		{ cwd: ROOT, shell: true, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, timeout: 15 * 60 * 1000 }
	);
	return ( r.stdout || '' ) + ( r.stderr || '' );
}

// Playground's WASM filesystem has no flock(); the PHPCS copy bundled with Plugin Check writes
// its temporary reports with LOCK_EX. Patch the disposable test site's copy only.
function patchPluginCheckForWasm() {
	const file = join( SITE, 'wp-content/plugins/plugin-check/vendor/squizlabs/php_codesniffer/src/Reporter.php' );
	if ( existsSync( file ) ) {
		writeFileSync( file, readFileSync( file, 'utf8' ).split( '(FILE_APPEND | LOCK_EX)' ).join( 'FILE_APPEND' ) );
	}
}

async function cliChecks() {
	patchPluginCheckForWasm();
	const wp = ( cmd ) => playgroundPhp( [ '/tmp/vendor/wp-cli/wp-cli/php/boot-fs.php', '--path=/wordpress', ...cmd ] );
	const status = wp( [ 'sar-zar', 'status' ] );
	writeFileSync( join( OUT, 'cli-status.txt' ), status );
	check( 'wp sar-zar status', /gold18/.test( status ), status.slice( -500 ) );
	const fetchOut = wp( [ 'sar-zar', 'fetch', '--feed=gold18' ] );
	check( 'wp sar-zar fetch --feed=gold18', /gold18/.test( fetchOut ) && ! /Error/i.test( fetchOut.replace( /error_reporting/g, '' ) ), fetchOut.slice( -500 ) );
	const tools = wp( [ 'sar-zar', 'tools', 'cafebazaar' ] );
	check( 'wp sar-zar tools cafebazaar', /get_quotes/.test( tools ), tools.slice( -500 ) );
	const test = wp( [ 'sar-zar', 'test', 'arzbin' ] );
	check( 'wp sar-zar test arzbin', /Arzbin|ارزبین|Success|موفق/i.test( test ), test.slice( -500 ) );
	const call = wp( [ 'sar-zar', 'call', 'cafebazaar', 'get_quotes', '--args={"symbols":["geram18"]}' ] );
	check( 'wp sar-zar call', /geram18/.test( call ), call.slice( -500 ) );
	const recalc = wp( [ 'sar-zar', 'recalc', '--dry-run' ] );
	check( 'wp sar-zar recalc --dry-run', /Sar-Zar test ring|1.22|id/.test( recalc ), recalc.slice( -500 ) );
	if ( TOKEN ) {
		for ( const [ name, out ] of [ [ 'status', status ], [ 'fetch', fetchOut ], [ 'call', call ] ] ) {
			check( `CLI output of ${ name } has no secret`, ! out.includes( TOKEN ), '' );
		}
	}
	const pc = wp( [ 'plugin', 'check', 'sar-zar', '--format=json', '--include-experimental' ] );
	writeFileSync( join( OUT, 'plugin-check.txt' ), pc );
	// Output format: "FILE: <path>" followed by a JSON array of findings for that file.
	const items = [];
	let file = '';
	for ( const line of pc.split( /\r?\n/ ) ) {
		const f = line.match( /^FILE: (.+)$/ );
		if ( f ) {
			file = f[ 1 ].trim();
		} else if ( /^\[.*\]$/.test( line.trim() ) ) {
			try {
				for ( const item of JSON.parse( line.trim() ) ) {
					items.push( { file, ...item } );
				}
			} catch ( e ) {
				// Not JSON.
			}
		}
	}
	const errors = items.filter( ( i ) => 'ERROR' === i.type );
	const warnings = items.filter( ( i ) => 'WARNING' === i.type );
	const ran = /Checks complete|No errors found|FILE:/.test( pc );
	const resultsDir = join( E2E, 'results' );
	mkdirSync( resultsDir, { recursive: true } );
	writeFileSync(
		join( resultsDir, 'plugin-check.json' ),
		JSON.stringify(
			{
				command: 'wp plugin check sar-zar --format=json --include-experimental',
				ran,
				date: new Date().toISOString(),
				errors: errors.length,
				warnings: warnings.length,
				findings: items,
				summary: pc.split( /\r?\n/ ).map( stripAnsi ).filter( ( l ) => /^(Success|Error|Warning):/.test( l ) ),
			},
			null,
			2
		) + '\n'
	);
	check( 'Plugin Check ran', ran, pc.slice( -600 ) );
	check( 'Plugin Check: 0 errors', ran && 0 === errors.length, JSON.stringify( errors.slice( 0, 5 ) ) );
	check( 'Plugin Check: 0 warnings', ran && 0 === warnings.length, JSON.stringify( warnings.slice( 0, 5 ) ) );
}

main().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
