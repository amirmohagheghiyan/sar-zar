/**
 * Sar-Zar live price updater.
 *
 * Fills every [data-sar-price][data-sar-field] element from one REST request,
 * refreshes on the feed interval while the tab is visible and highlights changes.
 *
 * @package SarZar
 */
( function () {
	'use strict';

	var C = window.sarZarLive;
	if ( ! C || ! C.url || ! window.fetch ) {
		return;
	}

	var i18n = window.wp && window.wp.i18n;
	var __ = i18n ? i18n.__ : function ( s ) {
		return s;
	};
	var _n = i18n ? i18n._n : function ( s, p, n ) {
		return 1 === n ? s : p;
	};
	var sprintf = i18n ? i18n.sprintf : function ( s, n ) {
		return s.replace( '%d', n );
	};
	var FA = '۰۱۲۳۴۵۶۷۸۹';
	var timer = 0;
	var last = 0;
	var interval = 60;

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

	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( load, Math.max( 30, interval ) * 1000 );
	}

	function load() {
		var list = feeds();
		if ( ! list.length ) {
			return;
		}
		if ( document.hidden ) {
			return; // Resumed by visibilitychange.
		}
		last = Date.now();
		var url = C.url + ( C.url.indexOf( '?' ) < 0 ? '?' : '&' ) + 'feeds=' + encodeURIComponent( list.join( ',' ) );
		fetch( url, { credentials: 'same-origin' } )
			.then( function ( res ) {
				return res.ok ? res.json() : null;
			} )
			.then( function ( data ) {
				if ( data ) {
					interval = data.interval || interval;
					apply( data );
				}
			} )
			.catch( function () {} )
			.then( schedule );
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden && Date.now() - last > interval * 1000 ) {
			load();
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', load );
	} else {
		load();
	}
} )();
