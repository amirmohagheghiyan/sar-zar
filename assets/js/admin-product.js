/**
 * Sar-Zar product panel: live price breakdown preview.
 *
 * @package SarZar
 */
( function ( wp ) {
	'use strict';

	var panel = document.getElementById( 'sar_zar_product_data' );
	if ( ! panel || ! wp || ! wp.apiFetch ) {
		return;
	}
	var __ = wp.i18n.__;
	var out = panel.querySelector( '.sar-product-breakdown' );
	var timer = 0;

	function value( id ) {
		var el = document.getElementById( id );
		return el ? el.value : '';
	}

	function update() {
		var overrides = {
			weight: value( '_sar_zar_weight' ) || value( '_weight' ),
			karat: value( '_sar_zar_karat' ),
			wage: value( '_sar_zar_wage' ),
			profit: value( '_sar_zar_profit' ),
			extra: value( '_sar_zar_extra' ),
		};
		wp.apiFetch( {
			path: '/sar-zar/v1/admin/wc/preview',
			method: 'POST',
			data: { product_id: +panel.getAttribute( 'data-sar-product' ), overrides: overrides },
		} )
			.then( function ( res ) {
				out.innerHTML = '';
				if ( ! res.ok ) {
					var p = document.createElement( 'p' );
					p.textContent = res.message;
					out.appendChild( p );
					return;
				}
				var table = document.createElement( 'table' );
				table.className = 'sar-breakdown widefat';
				Object.keys( res.rows ).forEach( function ( label, i, all ) {
					var tr = document.createElement( 'tr' );
					if ( i === all.length - 1 ) {
						tr.className = 'sar-breakdown-total';
					}
					var th = document.createElement( 'th' );
					th.scope = 'row';
					th.textContent = label;
					var td = document.createElement( 'td' );
					td.textContent = res.rows[ label ];
					tr.appendChild( th );
					tr.appendChild( td );
					table.appendChild( tr );
				} );
				out.appendChild( table );
			} )
			.catch( function ( err ) {
				out.textContent = ( err && err.message ) || __( 'Request failed.', 'sar-zar' );
			} );
	}

	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( update, 400 );
	}

	document.addEventListener( 'input', function ( e ) {
		if ( e.target && ( /^_sar_zar_/.test( e.target.id ) || '_weight' === e.target.id ) ) {
			schedule();
		}
	} );
	update();
} )( window.wp );
