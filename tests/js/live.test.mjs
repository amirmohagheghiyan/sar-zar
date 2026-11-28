/**
 * Behaviour tests for assets/js/sar-zar-live.js (node --test, no browser needed).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const SOURCE = readFileSync( new URL( '../../assets/js/sar-zar-live.js', import.meta.url ), 'utf8' );
const FILE = 'https://shop.example/wp-content/uploads/sar-zar/prices.json';
const REST = 'https://shop.example/wp-json/sar-zar/v1/prices';

function payload( generated ) {
	return { prices: { gold18: { value: 26432200, change: 1, change_percent: 2.4, kind: 'currency', decimals: 0, fresh: true } }, interval: 60, unit: 'toman', generated };
}

/**
 * Boots the script in a sandbox. `respond( url )` returns { status, body } or throws.
 */
function boot( { respond, elements = 1, file = FILE, poll = 0, now = 1_800_000_000_000 } ) {
	const clock = { now };
	const timers = [];
	const requests = [];
	const listeners = {};
	const el = {
		textContent: '',
		classList: { add() {}, remove() {}, toggle() {}, contains: () => false },
		getAttribute: ( name ) => ( { 'data-sar-price': 'gold18', 'data-sar-field': 'value', 'data-sar-digits': 'en' }[ name ] ?? null ),
		removeAttribute() {},
		querySelector: () => null,
		closest: () => null,
		offsetWidth: 0,
	};
	const list = () => Array.from( { length: elements }, () => el );
	const document = {
		readyState: 'complete',
		hidden: false,
		querySelectorAll: ( sel ) => ( sel.includes( 'data-sar-status' ) && ! sel.includes( 'data-sar-price' ) ? [] : list() ),
		addEventListener: ( e, fn ) => ( listeners[ e ] = fn ),
	};
	const window = {
		sarZarLive: { url: REST, file, poll, sep: { fa: '٬', en: ',' }, highlight: false, digits: 'en', calendar: 'gregorian', tzOffset: 0 },
		addEventListener: ( e, fn ) => ( listeners[ e ] = fn ),
		fetch: ( url ) => {
			requests.push( url );
			try {
				const r = respond( url );
				return Promise.resolve( { ok: r.status >= 200 && r.status < 300, status: r.status, json: () => Promise.resolve( r.body ) } );
			} catch ( e ) {
				return Promise.reject( e );
			}
		},
	};
	window.window = window;
	class FakeDate extends Date {
		static now() {
			return clock.now;
		}
	}
	runInNewContext( SOURCE, {
		window,
		document,
		fetch: window.fetch,
		setTimeout: ( fn, ms ) => timers.push( { fn, ms } ) && timers.length,
		clearTimeout() {},
		Date: FakeDate,
		Math,
		JSON,
		encodeURIComponent,
		Object,
		Array,
		String,
	} );
	return { clock, timers, requests, listeners, el };
}

const settle = () => new Promise( ( r ) => setTimeout( r, 0 ) ).then( () => new Promise( ( r ) => setTimeout( r, 0 ) ) );

test( 'reads the static snapshot first and never calls REST when it is fresh', async () => {
	const t = boot( { respond: ( url ) => ( url.startsWith( FILE ) ? { status: 200, body: payload( 1_800_000_000 - 30 ) } : { status: 500 } ) } );
	await settle();
	assert.equal( t.requests.length, 1 );
	assert.match( t.requests[ 0 ], /prices\.json\?v=30000000$/ );
	assert.equal( t.el.textContent, '26,432,200' );
} );

test( 'falls back to REST when the snapshot is older than 3 intervals', async () => {
	const t = boot( { respond: ( url ) => ( url.startsWith( FILE ) ? { status: 200, body: payload( 1_800_000_000 - 181 ) } : { status: 200, body: payload( undefined ) } ) } );
	await settle();
	assert.equal( t.requests.length, 2 );
	assert.ok( t.requests[ 1 ].startsWith( REST + '?feeds=gold18' ) );
	assert.equal( t.el.textContent, '26,432,200' );
} );

test( 'falls back to REST when the snapshot is missing', async () => {
	const t = boot( { respond: ( url ) => ( url.startsWith( FILE ) ? { status: 404 } : { status: 200, body: payload() } ) } );
	await settle();
	assert.deepEqual( t.requests.map( ( u ) => u.startsWith( FILE ) ? 'file' : 'rest' ), [ 'file', 'rest' ] );
} );

test( 'uses REST only when no snapshot URL is configured', async () => {
	const t = boot( { file: '', respond: () => ( { status: 200, body: payload() } ) } );
	await settle();
	assert.equal( t.requests.length, 1 );
	assert.ok( t.requests[ 0 ].startsWith( REST ) );
} );

test( 'backs off ×2 after 3 consecutive failures, capped at 10 minutes', async () => {
	const t = boot( { file: '', respond: () => ( { status: 503 } ) } );
	const delays = [];
	for ( let i = 0; i < 8; i++ ) {
		await settle();
		const timer = t.timers.at( -1 );
		delays.push( timer.ms );
		timer.fn();
	}
	assert.deepEqual( delays, [ 60e3, 60e3, 120e3, 240e3, 480e3, 600e3, 600e3, 600e3 ] );
} );

test( 'the visitor interval setting overrides the feed interval', async () => {
	const t = boot( { file: '', poll: 300, respond: () => ( { status: 200, body: payload() } ) } );
	await settle();
	assert.equal( t.timers.at( -1 ).ms, 300e3 );
} );

test( 'does not request anything on pages without price markup', async () => {
	const t = boot( { elements: 0, respond: () => ( { status: 200, body: payload() } ) } );
	await settle();
	assert.equal( t.requests.length, 0 );
	assert.equal( t.timers.length, 1, 'keeps a cheap re-check for markup injected later' );
} );

test( 'stops after 30 minutes without activity and resumes on activity', async () => {
	const t = boot( { file: '', respond: () => ( { status: 200, body: payload() } ) } );
	await settle();
	assert.equal( t.requests.length, 1 );
	t.clock.now += 31 * 60e3;
	t.timers.at( -1 ).fn();
	await settle();
	assert.equal( t.requests.length, 1, 'no request while idle' );
	t.listeners.scroll();
	await settle();
	assert.equal( t.requests.length, 2, 'resumes on scroll' );
} );
