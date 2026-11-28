/**
 * Sar-Zar gold price calculator.
 *
 * Uses the same formula as the WooCommerce pricing module:
 * gold = weight × rate_k; wage = gold × wage%; profit = (gold + wage) × profit%;
 * tax = (wage + profit) × tax%; total = rounded( gold + wage + profit + tax ).
 *
 * @package SarZar
 */
( function () {
	'use strict';

	var FA = '۰۱۲۳۴۵۶۷۸۹';

	function latin( s ) {
		return String( s ).replace( /[۰-۹]/g, function ( c ) {
			return FA.indexOf( c );
		} );
	}

	function val( form, name ) {
		var el = form.querySelector( '[name="' + name + '"]' );
		var n = el ? parseFloat( latin( el.value ) ) : NaN;
		return isNaN( n ) ? 0 : n;
	}

	function round( v, step, dir ) {
		if ( step <= 0 ) {
			return Math.round( v );
		}
		var r = Math.round( ( v / step ) * 1e6 ) / 1e6;
		return ( 'down' === dir ? Math.floor( r ) : 'nearest' === dir ? Math.round( r ) : Math.ceil( r ) ) * step;
	}

	function format( v, c ) {
		var out = String( Math.round( v ) ).replace( /\B(?=(\d{3})+(?!\d))/g, '\u0001' );
		if ( 'fa' === c.digits ) {
			out = out.replace( /\d/g, function ( d ) {
				return FA.charAt( +d );
			} );
		}
		return out.split( '\u0001' ).join( c.sep ) + ' ' + c.label;
	}

	function update( form, c ) {
		var weight = val( form, 'weight' );
		var karat = val( form, 'karat' ) || c.baseKarat;
		var out = form.querySelector( '.sar-calc-total' );
		if ( ! out ) {
			return;
		}
		if ( weight <= 0 || c.rate <= 0 ) {
			out.textContent = '—';
			return;
		}
		var gold = weight * ( ( c.rate * karat ) / c.baseKarat );
		var wage = ( gold * val( form, 'wage' ) ) / 100;
		var profit = ( ( gold + wage ) * val( form, 'profit' ) ) / 100;
		var tax = ( ( wage + profit ) * val( form, 'tax' ) ) / 100;
		var total = round( gold + wage + profit + tax, c.step, c.dir );
		out.textContent = format( 'rial' === c.unit ? total * 10 : total, c );
	}

	function init() {
		document.querySelectorAll( '[data-sar-calc]' ).forEach( function ( form ) {
			var c;
			try {
				c = JSON.parse( form.getAttribute( 'data-sar-calc' ) );
			} catch ( e ) {
				return;
			}
			form.addEventListener( 'input', function () {
				update( form, c );
			} );
			update( form, c );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
