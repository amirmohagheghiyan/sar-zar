/**
 * Sar-Zar live price updater.
 *
 * Fills every [data-sar-price][data-sar-field] element. Reads the static snapshot
 * (uploads/sar-zar/prices.json) first and falls back to the REST route when it is
 * missing or outdated. Polls only while the tab is visible and the visitor is active,
 * backs off after errors and highlights changes.
 *
 * @package SarZar
 */
( function () {
	'use strict';

	var C = window.sarZarLive;
	if ( ! C || ! C.url || ! window.fetch ) {
		return;
	}

	// wp.i18n is resolved at call time: optimisation plugins may load it late.
	function i18n() {
		return window.wp && window.wp.i18n;
	}
	function __( s ) {
		return i18n() ? i18n().__( s, 'sar-zar' ) : s;
	}
	function _n( s, p, n ) {
		return i18n() ? i18n()._n( s, p, n, 'sar-zar' ) : 1 === n ? s : p;
	}
	function sprintf( s, n ) {
		return i18n() ? i18n().sprintf( s, n ) : s.replace( '%d', n );
	}
	var FA = '۰۱۲۳۴۵۶۷۸۹';
	var timer = 0;
	var last = 0;
	var active = Date.now();
	var fails = 0;
	var stopped = false;
	var interval = 60;
	var IDLE = 18e5; // Stop after 30 minutes without activity.

	function digits( text, d ) {
		return 'fa' === d
			? String( text ).replace( /\d/g, function ( c ) {
					return FA.charAt( +c );
			  } )
			: String( text );
	}

	function num( v, dec, d, signed ) {
		var n = Math.abs( +v ).toFixed( dec );
		var parts = n.split( '.' );
		var sep = C.sep[ d ] !== undefined ? C.sep[ d ] : ',';
		var out = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, '\u0001' );
		if ( parts[ 1 ] ) {
			out += '\u0002' + parts[ 1 ];
		}
		out = ( v < 0 ? '-' : signed && v > 0 ? '+' : '' ) + out;
		return digits( out, d )
			.split( '\u0001' )
			.join( sep )
			.replace( '\u0002', 'fa' === d ? '٫' : '.' );
	}

	function g2j( gy, gm, gd ) {
		var gdm = [ 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 ];
		var gy2 = gm > 2 ? gy + 1 : gy;
		var days =
			355666 +
			365 * gy +
			Math.floor( ( gy2 + 3 ) / 4 ) -
			Math.floor( ( gy2 + 99 ) / 100 ) +
			Math.floor( ( gy2 + 399 ) / 400 ) +
			gd +
			gdm[ gm - 1 ];
		var jy = -1595 + 33 * Math.floor( days / 12053 );
		days %= 12053;
		jy += 4 * Math.floor( days / 1461 );
		days %= 1461;
		if ( days > 365 ) {
			jy += Math.floor( ( days - 1 ) / 365 );
			days = ( days - 1 ) % 365;
		}
		return days < 186
			? [ jy, 1 + Math.floor( days / 31 ), 1 + ( days % 31 ) ]
			: [
					jy,
					7 + Math.floor( ( days - 186 ) / 30 ),
					1 + ( ( days - 186 ) % 30 ),
			  ];
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function relative( ts ) {
		var diff = Math.max( 0, Date.now() / 1000 - ts );
		var n;
		if ( diff < 45 ) {
			return __( 'just now', 'sar-zar' );
		}
		if ( diff < 3600 ) {
			n = Math.max( 1, Math.round( diff / 60 ) );
			return sprintf( _n( '%d minute ago', '%d minutes ago', n, 'sar-zar' ), n );
		}
		if ( diff < 86400 ) {
			n = Math.max( 1, Math.round( diff / 3600 ) );
			return sprintf( _n( '%d hour ago', '%d hours ago', n, 'sar-zar' ), n );
		}
		n = Math.max( 1, Math.round( diff / 86400 ) );
		return sprintf( _n( '%d day ago', '%d days ago', n, 'sar-zar' ), n );
	}

	function date( ts, fmt, cal, d ) {
		if ( ! ts ) {
			return '';
		}
		if ( 'relative' === fmt || ! fmt ) {
			return digits( relative( ts ), d );
		}
		var t = new Date( ( ts + ( C.tzOffset || 0 ) ) * 1000 );
		var y = t.getUTCFullYear();
		var m = t.getUTCMonth() + 1;
		var day = t.getUTCDate();
		if ( 'jalali' === ( cal || C.calendar ) ) {
			var j = g2j( y, m, day );
			y = j[ 0 ];
			m = j[ 1 ];
			day = j[ 2 ];
		}
		var time = pad( t.getUTCHours() ) + ':' + pad( t.getUTCMinutes() );
		var ymd = y + '/' + pad( m ) + '/' + pad( day );
		return digits( 'time' === fmt ? time : 'date' === fmt ? ymd : ymd + ' ' + time, d );
	}

	function text( r, el ) {
		var f = el.getAttribute( 'data-sar-field' ) || 'value';
		var d = el.getAttribute( 'data-sar-digits' ) || C.digits;
		var dec = el.getAttribute( 'data-sar-decimals' );
		var v;
		if ( 'updated' === f ) {
			return date(
				r.updated_ts || r.fetched_ts,
				el.getAttribute( 'data-sar-format' ),
				el.getAttribute( 'data-sar-calendar' ),
				d
			);
		}
		if ( 'change_percent' === f ) {
			return null === r.change_percent
				? ''
				: num( r.change_percent, 2, d, true ) + ( 'fa' === d ? '٪' : '%' );
		}
		v = r[ f ];
		if ( null === v || undefined === v ) {
			return '';
		}
		if ( 'rial' === el.getAttribute( 'data-sar-unit' ) && 'number' !== r.kind ) {
			v *= 10;
		}
		return num( v, null === dec ? r.decimals || 0 : +dec, d, 'change' === f );
	}

	function direction( el, r ) {
		var n = null !== r.change ? r.change : r.change_percent || 0;
		var box = el.closest( '.sar-change' ) || el;
		[ el, box ].forEach( function ( node ) {
			node.classList.remove( 'sar-up', 'sar-down', 'sar-flat' );
			node.classList.add( n > 0 ? 'sar-up' : n < 0 ? 'sar-down' : 'sar-flat' );
		} );
		var label = box.querySelector( '.sar-dir-text' );
		if ( label ) {
			label.textContent =
				n > 0 ? __( 'Up', 'sar-zar' ) : n < 0 ? __( 'Down', 'sar-zar' ) : __( 'No change', 'sar-zar' );
		}
	}

	function apply( data ) {
		var prices = data.prices || {};
		document.querySelectorAll( '[data-sar-price]' ).forEach( function ( el ) {
			var r = prices[ el.getAttribute( 'data-sar-price' ) ];
			var out = el.querySelector( '.sar-value' ) || el;
			var t = r ? text( r, el ) : '';
			var f = el.getAttribute( 'data-sar-field' );
			if ( '' === t ) {
				t = '—';
			}
			if ( out.textContent !== t ) {
				if ( C.highlight && ! el.classList.contains( 'sar-is-loading' ) ) {
					el.classList.remove( 'sar-flash' );
					void el.offsetWidth; // Restart the animation.
					el.classList.add( 'sar-flash' );
				}
				out.textContent = t;
			}
			el.classList.remove( 'sar-is-loading' );
			el.removeAttribute( 'aria-busy' );
			el.classList.toggle( 'sar-is-stale', !! ( r && r.stale ) );
			if ( r && ( 'change' === f || 'change_percent' === f ) ) {
				direction( el, r );
			}
		} );
		document.querySelectorAll( '[data-sar-status]' ).forEach( function ( el ) {
			var live = el
				.getAttribute( 'data-sar-status' )
				.split( ',' )
				.every( function ( k ) {
					return prices[ k ] && prices[ k ].fresh;
				} );
			el.classList.toggle( 'sar-status-live', live );
			el.classList.toggle( 'sar-status-delayed', ! live );
			var label = el.querySelector( '.sar-status-text' );
			if ( label ) {
				label.textContent = live ? __( 'Live', 'sar-zar' ) : __( 'Delayed', 'sar-zar' );
			}
		} );
	}

	function feeds() {
		var keys = {};
		document.querySelectorAll( '[data-sar-price],[data-sar-status]' ).forEach( function ( el ) {
			( el.getAttribute( 'data-sar-price' ) || el.getAttribute( 'data-sar-status' ) )
				.split( ',' )
				.forEach( function ( k ) {
					if ( k ) {
						keys[ k ] = 1;
					}
				} );
		} );
		return Object.keys( keys ).sort();
	}

	// Next poll in ms: visitor interval, doubled per failure after 3 failures, max 10 minutes.
	function delay() {
		var base = Math.max( 30, C.poll || interval ) * 1000;
		return fails < 3 ? base : Math.min( 6e5, base * Math.pow( 2, fails - 2 ) );
	}

	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( load, delay() );
	}

	function get( url ) {
		return fetch( url, { credentials: 'same-origin' } ).then( function ( res ) {
			if ( ! res.ok ) {
				throw res.status;
			}
			return res.json();
		} );
	}

	// Static snapshot first; REST when it is missing or older than 3 intervals.
	function source( list ) {
		var rest = function () {
			return get( C.url + ( C.url.indexOf( '?' ) < 0 ? '?' : '&' ) + 'feeds=' + encodeURIComponent( list.join( ',' ) ) );
		};
		if ( ! C.file ) {
			return rest();
		}
		return get( C.file + '?v=' + Math.floor( Date.now() / 6e4 ) )
			.then( function ( data ) {
				if ( ! data.prices || Date.now() / 1e3 - data.generated > 3 * ( data.interval || 60 ) ) {
					throw 0;
				}
				return data;
			} )
			.catch( rest );
	}

	function load() {
		var list = feeds();
		stopped = Date.now() - active > IDLE;
		if ( document.hidden || stopped ) {
			return; // Resumed by visibility or activity.
		}
		if ( ! list.length ) {
			schedule(); // Markup may be injected later; check again without a request.
			return;
		}
		last = Date.now();
		source( list )
			.then( function ( data ) {
				fails = 0;
				interval = data.interval || interval;
				apply( data );
			} )
			.catch( function () {
				fails++;
			} )
			.then( schedule );
	}

	function wake() {
		active = Date.now();
		if ( stopped || ( ! document.hidden && Date.now() - last > delay() ) ) {
			stopped = false;
			load();
		}
	}

	document.addEventListener( 'visibilitychange', wake );
	[ 'focus', 'scroll', 'pointerdown', 'keydown', 'touchstart' ].forEach( function ( e ) {
		window.addEventListener( e, wake, { passive: true } );
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', load );
	} else {
		load();
	}
} )();
