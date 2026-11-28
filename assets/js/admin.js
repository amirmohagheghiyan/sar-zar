/**
 * Sar-Zar admin screens: connection tests, tool explorer, schema forms,
 * "pick from response" JSON tree, mapping preview, refresh and recalc.
 *
 * @package SarZar
 */
( function ( wp ) {
	'use strict';

	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var NS = '/sar-zar/v1/admin';
	var toolCache = {};

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}
	function $$( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}
	function h( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'text' === k ) {
				node.textContent = attrs[ k ];
			} else if ( 'class' === k ) {
				node.className = attrs[ k ];
			} else if ( 0 === k.indexOf( 'on' ) ) {
				node.addEventListener( k.slice( 2 ), attrs[ k ] );
			} else if ( attrs[ k ] !== null && attrs[ k ] !== undefined && attrs[ k ] !== false ) {
				node.setAttribute( k, attrs[ k ] );
			}
		} );
		( children || [] ).forEach( function ( c ) {
			if ( null === c || undefined === c ) {
				return;
			}
			node.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c );
		} );
		return node;
	}
	function message( box, text, type ) {
		box.innerHTML = '';
		box.appendChild( h( 'div', { class: 'notice inline notice-' + ( type || 'info' ) }, [ h( 'p', { text: text } ) ] ) );
	}
	function errorText( err ) {
		return ( err && err.message ) || __( 'Request failed.', 'sar-zar' );
	}
	function showError( box, err ) {
		message( box, errorText( err ), 'error' );
		var url = err && err.data && err.data.help_url;
		if ( url && /^https:\/\//.test( url ) ) {
			box.firstChild.appendChild( h( 'p', {}, [ h( 'a', { href: url, target: '_blank', rel: 'noopener', text: __( 'Open the mcpfarsi.ir dashboard', 'sar-zar' ) } ) ] ) );
		}
	}
	function busy( button, on ) {
		if ( ! button ) {
			return;
		}
		button.disabled = on;
		button.setAttribute( 'aria-busy', on ? 'true' : 'false' );
	}

	// ---------------------------------------------------------------------
	// JSON tree with path picking.
	// ---------------------------------------------------------------------

	var KEY_FIELDS = [ 'symbol', 'code', 'slug', 'id', 'key', 'name', 'type' ];

	function segment( parentValue, key ) {
		if ( Array.isArray( parentValue ) ) {
			var item = parentValue[ key ];
			if ( item && 'object' === typeof item && ! Array.isArray( item ) ) {
				for ( var i = 0; i < KEY_FIELDS.length; i++ ) {
					var f = KEY_FIELDS[ i ];
					var v = item[ f ];
					if ( ( 'string' === typeof v || 'number' === typeof v ) && String( v ).indexOf( ']' ) < 0 ) {
						var unique = parentValue.filter( function ( o ) {
							return o && o[ f ] === v;
						} ).length === 1;
						if ( unique ) {
							return '[' + f + '=' + v + ']';
						}
					}
				}
			}
			return '[' + key + ']';
		}
		return /^[A-Za-z0-9_-]+$/.test( key ) ? '.' + key : '["' + key + '"]';
	}

	function renderTree( value, onPick ) {
		function node( v, path, label ) {
			var li = h( 'li' );
			var isObj = v && 'object' === typeof v;
			if ( isObj ) {
				var keys = Object.keys( v );
				var details = h( 'details', { open: path.split( /[.[]/ ).length < 4 ? 'open' : null } );
				details.appendChild( h( 'summary', {}, [ h( 'span', { class: 'sar-tree-key', text: label } ), ' ', h( 'span', { class: 'sar-tree-type', text: Array.isArray( v ) ? '[' + keys.length + ']' : '{' + keys.length + '}' } ) ] ) );
				var ul = h( 'ul' );
				keys.forEach( function ( k ) {
					var p = ( path + segment( v, Array.isArray( v ) ? +k : k ) ).replace( /^\./, '' );
					ul.appendChild( node( v[ k ], p, k ) );
				} );
				details.appendChild( ul );
				li.appendChild( details );
			} else {
				var btn = h( 'button', {
					type: 'button',
					class: 'sar-tree-leaf' + ( 'number' === typeof v ? ' is-number' : '' ),
					title: path,
					onclick: function () {
						onPick( path, v );
					},
				}, [ h( 'span', { class: 'sar-tree-key', text: label + ': ' } ), h( 'span', { class: 'sar-tree-value', text: JSON.stringify( v ) } ) ] );
				li.appendChild( btn );
			}
			return li;
		}
		var root = h( 'ul', { class: 'sar-tree', role: 'tree' } );
		if ( value && 'object' === typeof value ) {
			Object.keys( value ).forEach( function ( k ) {
				root.appendChild( node( value[ k ], segment( value, Array.isArray( value ) ? +k : k ).replace( /^\./, '' ), k ) );
			} );
		} else {
			root.appendChild( h( 'li', { text: JSON.stringify( value ) } ) );
		}
		return root;
	}

	function rawToggle( data ) {
		var pre = h( 'pre', { class: 'sar-json', dir: 'ltr', hidden: 'hidden', text: JSON.stringify( data, null, 2 ) } );
		var btn = h( 'button', {
			type: 'button',
			class: 'button-link',
			'aria-expanded': 'false',
			text: __( 'Show raw JSON', 'sar-zar' ),
			onclick: function () {
				var hidden = pre.hasAttribute( 'hidden' );
				if ( hidden ) {
					pre.removeAttribute( 'hidden' );
				} else {
					pre.setAttribute( 'hidden', 'hidden' );
				}
				btn.setAttribute( 'aria-expanded', hidden ? 'true' : 'false' );
				btn.textContent = hidden ? __( 'Hide raw JSON', 'sar-zar' ) : __( 'Show raw JSON', 'sar-zar' );
			},
		} );
		return h( 'div', {}, [ btn, pre ] );
	}

	// ---------------------------------------------------------------------
	// Schema-driven tool form.
	// ---------------------------------------------------------------------

	function schemaType( prop ) {
		var t = prop.type;
		if ( ! t && prop.anyOf ) {
			var first = prop.anyOf.filter( function ( p ) {
				return p.type && 'null' !== p.type;
			} )[ 0 ];
			return first ? schemaType( first ) : 'string';
		}
		if ( Array.isArray( t ) ) {
			t = t.filter( function ( x ) {
				return 'null' !== x;
			} )[ 0 ];
		}
		return t || 'string';
	}

	function buildToolForm( connection, tool, out ) {
		var schema = tool.inputSchema || {};
		var props = schema.properties || {};
		var required = schema.required || [];
		var form = h( 'form', { class: 'sar-tool-form' } );
		var fields = [];
		Object.keys( props ).forEach( function ( name ) {
			var prop = props[ name ];
			var type = schemaType( prop );
			var id = 'sar-arg-' + tool.name.replace( /[^a-z0-9]/gi, '' ) + '-' + name;
			var input;
			if ( prop.enum ) {
				input = h( 'select', { id: id }, [ h( 'option', { value: '', text: '—' } ) ].concat( prop.enum.map( function ( v ) {
					return h( 'option', { value: v, text: String( v ) } );
				} ) ) );
			} else if ( 'boolean' === type ) {
				input = h( 'input', { type: 'checkbox', id: id } );
			} else if ( 'object' === type ) {
				input = h( 'textarea', { id: id, rows: 2, class: 'code', dir: 'ltr', placeholder: '{}' } );
			} else {
				input = h( 'input', { type: 'number' === type || 'integer' === type ? 'number' : 'text', id: id, class: 'regular-text', dir: 'ltr', step: 'integer' === type ? '1' : 'any' } );
				if ( 'array' === type ) {
					input.setAttribute( 'placeholder', __( 'Comma separated values', 'sar-zar' ) );
				}
			}
			fields.push( { name: name, type: type, input: input } );
			form.appendChild( h( 'p', {}, [
				h( 'label', { for: id }, [ h( 'code', { text: name } ), required.indexOf( name ) >= 0 ? ' *' : '', ' ', h( 'small', { text: '(' + type + ')' } ) ] ),
				h( 'br' ),
				input,
				prop.description ? h( 'span', { class: 'description sar-arg-desc', text: prop.description } ) : null,
			] ) );
		} );
		var raw = h( 'textarea', { rows: 3, class: 'large-text code', dir: 'ltr', placeholder: __( 'Or type the arguments as JSON (overrides the fields above)', 'sar-zar' ), 'aria-label': __( 'Arguments (JSON)', 'sar-zar' ) } );
		form.appendChild( h( 'p', {}, [ raw ] ) );
		var run = h( 'button', { type: 'submit', class: 'button button-primary', text: __( 'Run tool', 'sar-zar' ) } );
		form.appendChild( h( 'p', {}, [ run ] ) );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var args = {};
			if ( raw.value.trim() ) {
				try {
					args = JSON.parse( raw.value );
				} catch ( err ) {
					message( out, __( 'The arguments must be a valid JSON object.', 'sar-zar' ), 'error' );
					return;
				}
			} else {
				fields.forEach( function ( f ) {
					var v;
					if ( 'boolean' === f.type ) {
						if ( f.input.checked ) {
							args[ f.name ] = true;
						}
						return;
					}
					v = f.input.value.trim();
					if ( '' === v ) {
						return;
					}
					if ( 'array' === f.type ) {
						args[ f.name ] = v.split( ',' ).map( function ( s ) {
							return s.trim();
						} ).filter( Boolean );
					} else if ( 'number' === f.type || 'integer' === f.type ) {
						args[ f.name ] = Number( v );
					} else if ( 'object' === f.type ) {
						try {
							args[ f.name ] = JSON.parse( v );
						} catch ( err ) {
							args[ f.name ] = v;
						}
					} else {
						args[ f.name ] = v;
					}
				} );
			}
			busy( run, true );
			message( out, __( 'Running…', 'sar-zar' ) );
			apiFetch( { path: NS + '/connections/' + connection + '/call', method: 'POST', data: { tool: tool.name, args: args } } )
				.then( function ( res ) {
					out.innerHTML = '';
					/* translators: %d: milliseconds. */
					out.appendChild( h( 'p', { text: sprintf( __( 'Answered in %d ms. Click a value to copy its path.', 'sar-zar' ), res.ms ) } ) );
					var pathBox = h( 'input', { type: 'text', class: 'large-text code', dir: 'ltr', readonly: 'readonly', 'aria-label': __( 'Selected path', 'sar-zar' ) } );
					out.appendChild( pathBox );
					out.appendChild( renderTree( res.data, function ( path ) {
						pathBox.value = path;
						pathBox.select();
					} ) );
					out.appendChild( rawToggle( res.data ) );
				} )
				.catch( function ( err ) {
					showError( out, err );
				} )
				.then( function () {
					busy( run, false );
				} );
		} );
		return form;
	}

	function loadTools( connection, refresh ) {
		if ( ! refresh && toolCache[ connection ] ) {
			return Promise.resolve( toolCache[ connection ] );
		}
		return apiFetch( { path: NS + '/connections/' + connection + '/tools' + ( refresh ? '?refresh=1' : '' ) } ).then( function ( res ) {
			toolCache[ connection ] = res.tools;
			return res.tools;
		} );
	}

	function openExplorer( button ) {
		var id = button.getAttribute( 'data-sar-tools' );
		var box = document.getElementById( 'sar-explorer-' + id );
		var row = box.closest( 'tr' );
		var open = 'true' === button.getAttribute( 'aria-expanded' );
		button.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
		if ( open ) {
			row.hidden = true;
			return;
		}
		row.hidden = false;
		message( box, __( 'Loading tools…', 'sar-zar' ) );
		loadTools( id, false )
			.then( function ( tools ) {
				box.innerHTML = '';
				/* translators: %d: number of tools. */
				box.appendChild( h( 'p', {}, [ sprintf( __( '%d tools', 'sar-zar' ), tools.length ), ' ', h( 'button', {
					type: 'button',
					class: 'button-link',
					text: __( 'Refresh list', 'sar-zar' ),
					onclick: function () {
						delete toolCache[ id ];
						button.setAttribute( 'aria-expanded', 'false' );
						loadTools( id, true ).then( function () {
							openExplorer( button );
						} );
					},
				} ) ] ) );
				tools.forEach( function ( tool ) {
					var out = h( 'div', { class: 'sar-tool-output', 'aria-live': 'polite' } );
					var body = h( 'div', { class: 'sar-tool-body', hidden: 'hidden' } );
					var details = h( 'section', { class: 'sar-tool' }, [
						h( 'h4', {}, [ h( 'code', { text: tool.name } ), tool.title ? ' – ' + tool.title : '' ] ),
						tool.description ? h( 'p', { class: 'description sar-tool-desc', text: tool.description } ) : null,
						h( 'button', {
							type: 'button',
							class: 'button button-small',
							text: __( 'Try this tool', 'sar-zar' ),
							'aria-expanded': 'false',
							onclick: function ( e ) {
								var hidden = body.hasAttribute( 'hidden' );
								if ( hidden ) {
									body.removeAttribute( 'hidden' );
									if ( ! body.firstChild ) {
										body.appendChild( buildToolForm( id, tool, out ) );
										body.appendChild( out );
										body.appendChild( h( 'details', {}, [ h( 'summary', { text: __( 'Input schema', 'sar-zar' ) } ), h( 'pre', { class: 'sar-json', dir: 'ltr', text: JSON.stringify( tool.inputSchema, null, 2 ) } ) ] ) );
									}
								} else {
									body.setAttribute( 'hidden', 'hidden' );
								}
								e.currentTarget.setAttribute( 'aria-expanded', hidden ? 'true' : 'false' );
							},
						} ),
						body,
					] );
					box.appendChild( details );
				} );
			} )
			.catch( function ( err ) {
				showError( box, err );
			} );
	}

	function testConnection( button ) {
		var id = button.getAttribute( 'data-sar-test' );
		var box = document.getElementById( 'sar-explorer-' + id );
		box.closest( 'tr' ).hidden = false;
		busy( button, true );
		message( box, __( 'Testing…', 'sar-zar' ) );
		apiFetch( { path: NS + '/connections/' + id + '/test', method: 'POST' } )
			.then( function ( res ) {
				box.innerHTML = '';
				var name = ( res.title || res.server ) + ( res.version ? ' ' + res.version : '' );
				/* translators: 1: server name, 2: protocol version, 3: number of tools. */
				message( box, sprintf( __( 'Connected to %1$s (protocol %2$s). %3$d tools available.', 'sar-zar' ), name, res.protocol, res.tool_count ), 'success' );
				if ( res.instructions ) {
					box.appendChild( h( 'details', {}, [ h( 'summary', { text: __( 'Server instructions', 'sar-zar' ) } ), h( 'pre', { class: 'sar-json', dir: 'ltr', text: res.instructions } ) ] ) );
				}
				box.appendChild( h( 'p', { class: 'sar-tool-names', dir: 'ltr', text: res.tools.join( ', ' ) } ) );
				delete toolCache[ id ];
			} )
			.catch( function ( err ) {
				showError( box, err );
			} )
			.then( function () {
				busy( button, false );
			} );
	}

	// ---------------------------------------------------------------------
	// Feed form: sources.
	// ---------------------------------------------------------------------

	function sourceData( fieldset ) {
		var data = { paths: {} };
		$$( 'input,select,textarea', fieldset ).forEach( function ( el ) {
			var m = el.name && el.name.match( /\[sources\]\[[^\]]+\]\[(\w+)\](?:\[(\w+)\])?$/ );
			if ( ! m ) {
				return;
			}
			var value = 'checkbox' === el.type ? ( el.checked ? '1' : '' ) : el.value;
			if ( m[ 2 ] ) {
				data[ m[ 1 ] ] = data[ m[ 1 ] ] || {};
				data[ m[ 1 ] ][ m[ 2 ] ] = value;
			} else {
				data[ m[ 1 ] ] = value;
			}
		} );
		return data;
	}

	function renumber() {
		$$( '[data-sar-source]' ).forEach( function ( fs, i ) {
			var n = $( '.sar-source-number', fs );
			if ( n ) {
				n.textContent = String( i + 1 ) + '.';
			}
		} );
	}

	function fillDatalist( fieldset ) {
		var select = $( 'select[name$="[connection]"]', fieldset );
		var list = $( 'datalist', fieldset );
		if ( ! select || ! list || ! select.value ) {
			return;
		}
		loadTools( select.value, false )
			.then( function ( tools ) {
				list.innerHTML = '';
				tools.forEach( function ( t ) {
					list.appendChild( h( 'option', { value: t.name } ) );
				} );
			} )
			.catch( function () {} );
	}

	function initSources() {
		var container = $( '[data-sar-sources]' );
		if ( ! container ) {
			return;
		}
		var counter = Date.now() % 100000;
		renumber();

		document.addEventListener( 'focusin', function ( e ) {
			var t = e.target;
			if ( t.matches && t.matches( '[data-sar-path]' ) ) {
				var fs = t.closest( '[data-sar-source]' );
				fs.setAttribute( 'data-sar-target', t.getAttribute( 'data-sar-path' ) );
			}
			if ( t.matches && t.matches( '[data-sar-tool]' ) ) {
				fillDatalist( t.closest( '[data-sar-source]' ) );
			}
		} );

		$$( '[data-sar-add-source]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var type = btn.getAttribute( 'data-sar-add-source' );
				var tpl = document.getElementById( 'manual' === type ? 'sar-manual-template' : 'sar-source-template' );
				counter++;
				var html = tpl.innerHTML.replace( /__INDEX__/g, 'n' + counter );
				var wrap = document.createElement( 'div' );
				wrap.innerHTML = html;
				var fs = wrap.firstElementChild;
				container.appendChild( fs );
				renumber();
				var first = $( 'select,input[type="text"]', fs );
				if ( first ) {
					first.focus();
				}
			} );
		} );

		container.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( 'button' );
			if ( ! btn ) {
				return;
			}
			var fs = btn.closest( '[data-sar-source]' );
			if ( btn.hasAttribute( 'data-sar-remove' ) ) {
				fs.remove();
				renumber();
			} else if ( btn.hasAttribute( 'data-sar-move' ) ) {
				if ( 'up' === btn.getAttribute( 'data-sar-move' ) && fs.previousElementSibling ) {
					container.insertBefore( fs, fs.previousElementSibling );
				} else if ( 'down' === btn.getAttribute( 'data-sar-move' ) && fs.nextElementSibling ) {
					container.insertBefore( fs.nextElementSibling, fs );
				}
				renumber();
				btn.focus();
			} else if ( btn.hasAttribute( 'data-sar-pick' ) ) {
				pick( fs, btn );
			} else if ( btn.hasAttribute( 'data-sar-preview' ) ) {
				preview( fs, btn );
			}
		} );
	}

	function parseArgs( fs, out ) {
		var data = sourceData( fs );
		var args = {};
		if ( data.args && data.args.trim() ) {
			try {
				args = JSON.parse( data.args );
			} catch ( err ) {
				message( out, __( 'The arguments must be a valid JSON object.', 'sar-zar' ), 'error' );
				return null;
			}
		}
		data.argsObj = args;
		return data;
	}

	function pick( fs, btn ) {
		var out = $( '.sar-source-result', fs );
		var data = parseArgs( fs, out );
		if ( ! data ) {
			return;
		}
		if ( ! data.connection || ! data.tool ) {
			message( out, __( 'Choose a connection and a tool first.', 'sar-zar' ), 'warning' );
			return;
		}
		busy( btn, true );
		message( out, __( 'Running…', 'sar-zar' ) );
		apiFetch( { path: NS + '/connections/' + data.connection + '/call', method: 'POST', data: { tool: data.tool, args: data.argsObj } } )
			.then( function ( res ) {
				out.innerHTML = '';
				out.appendChild( h( 'p', { class: 'description', text: __( 'Click a value to put its path into the selected path field (the value path by default).', 'sar-zar' ) } ) );
				out.appendChild( renderTree( res.data, function ( path ) {
					var target = fs.getAttribute( 'data-sar-target' ) || 'value';
					var input = $( '[data-sar-path="' + target + '"]', fs );
					if ( input ) {
						input.value = path;
						input.focus();
						input.classList.add( 'sar-filled' );
						setTimeout( function () {
							input.classList.remove( 'sar-filled' );
						}, 1200 );
					}
				} ) );
				out.appendChild( rawToggle( res.data ) );
			} )
			.catch( function ( err ) {
				showError( out, err );
			} )
			.then( function () {
				busy( btn, false );
			} );
	}

	function preview( fs, btn ) {
		var out = $( '.sar-source-result', fs );
		var data = parseArgs( fs, out );
		if ( ! data ) {
			return;
		}
		var form = fs.closest( 'form' );
		var source = {
			type: data.type,
			connection: data.connection,
			tool: data.tool,
			args: data.argsObj,
			batch_arg: data.batch_arg,
			paths: data.paths,
			unit: data.unit,
			multiplier: data.multiplier,
			value: data.value,
		};
		busy( btn, true );
		message( out, __( 'Running…', 'sar-zar' ) );
		apiFetch( { path: NS + '/preview', method: 'POST', data: { source: source, feed: form ? form.getAttribute( 'data-sar-feed-form' ) : '' } } )
			.then( function ( res ) {
				var r = res.reading || {};
				if ( r.error ) {
					message( out, res.message || r.error, 'error' );
					return;
				}
				var lines = [
					/* translators: %s: formatted price. */
					sprintf( __( 'Value: %s', 'sar-zar' ), res.formatted.value ),
					/* translators: %s: unit. */
					sprintf( __( 'Detected unit: %s', 'sar-zar' ), res.formatted.unit ),
				];
				if ( res.formatted.updated_at ) {
					/* translators: %s: date. */
					lines.push( sprintf( __( 'Market time: %s', 'sar-zar' ), res.formatted.updated_at ) );
				}
				if ( null !== r.change_percent && undefined !== r.change_percent ) {
					/* translators: %s: percent. */
					lines.push( sprintf( __( 'Change: %s%%', 'sar-zar' ), r.change_percent ) );
				}
				message( out, lines.join( ' · ' ) + ( res.ok ? '' : ' — ' + res.message ), res.ok ? 'success' : 'warning' );
			} )
			.catch( function ( err ) {
				showError( out, err );
			} )
			.then( function () {
				busy( btn, false );
			} );
	}

	// ---------------------------------------------------------------------
	// Symbol search.
	// ---------------------------------------------------------------------

	function initSymbolSearch() {
		var box = $( '[data-sar-symbol-search]' );
		if ( ! box ) {
			return;
		}
		var btn = $( '[data-sar-ss-run]', box );
		var out = $( '.sar-ss-result', box );
		function run() {
			var conn = $( '#sar-ss-conn', box ).value;
			var tool = $( '#sar-ss-tool', box ).value.trim();
			var q = $( '#sar-ss-q', box ).value.trim();
			if ( ! conn || ! tool || q.length < 2 ) {
				message( out, __( 'Choose a connection and type at least 2 characters.', 'sar-zar' ), 'warning' );
				return;
			}
			busy( btn, true );
			message( out, __( 'Searching…', 'sar-zar' ) );
			apiFetch( { path: NS + '/connections/' + conn + '/call', method: 'POST', data: { tool: tool, args: { query: q } } } )
				.then( function ( res ) {
					out.innerHTML = '';
					out.appendChild( renderTree( res.data, function ( path, value ) {
						if ( navigator.clipboard ) {
							navigator.clipboard.writeText( String( value ) );
						}
					} ) );
					out.appendChild( h( 'p', { class: 'description', text: __( 'Click a value to copy it.', 'sar-zar' ) } ) );
				} )
				.catch( function ( err ) {
					showError( out, err );
				} )
				.then( function () {
					busy( btn, false );
				} );
		}
		btn.addEventListener( 'click', run );
		$( '#sar-ss-q', box ).addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				run();
			}
		} );
	}

	// ---------------------------------------------------------------------
	// Refresh, recalc, copy, confirm.
	// ---------------------------------------------------------------------

	function refresh( btn ) {
		var feed = btn.getAttribute( 'data-sar-refresh' );
		var out = btn.closest( '.sar-toolbar,.sar-card,p' );
		var status = out ? $( '.sar-refresh-result', out ) : null;
		busy( btn, true );
		if ( status ) {
			status.textContent = __( 'Fetching…', 'sar-zar' );
		}
		apiFetch( { path: NS + '/refresh', method: 'POST', data: { feeds: feed ? [ feed ] : [] } } )
			.then( function ( res ) {
				if ( res.locked ) {
					if ( status ) {
						status.textContent = res.message;
					}
					return;
				}
				var ok = 0;
				var failed = 0;
				Object.keys( res.report || {} ).forEach( function ( k ) {
					if ( res.report[ k ].ok ) {
						ok++;
					} else {
						failed++;
					}
				} );
				/* translators: 1: updated feeds, 2: failed feeds. */
				var text = sprintf( __( '%1$d updated, %2$d failed. Reloading…', 'sar-zar' ), ok, failed );
				if ( status ) {
					status.textContent = text;
				}
				setTimeout( function () {
					window.location.reload();
				}, 700 );
			} )
			.catch( function ( err ) {
				if ( status ) {
					status.textContent = errorText( err );
				} else {
					window.alert( errorText( err ) );
				}
			} )
			.then( function () {
				busy( btn, false );
			} );
	}

	function recalcStatus( box ) {
		apiFetch( { path: NS + '/recalc' } ).then( function ( s ) {
			var progress = box && $( 'progress', box );
			var text = box && $( '.sar-recalc-status', box );
			if ( progress ) {
				progress.max = Math.max( 1, s.total );
				progress.value = s.done;
			}
			if ( text ) {
				if ( 'running' === s.state ) {
					/* translators: 1: processed products, 2: total products. */
					text.textContent = sprintf( __( 'Recalculating… %1$d of %2$d products processed.', 'sar-zar' ), s.done, s.total );
				} else {
					/* translators: 1: updated products, 2: skipped products. */
					text.textContent = sprintf( __( 'Done: %1$d products updated, %2$d skipped.', 'sar-zar' ), s.updated, ( s.skipped || [] ).length );
				}
			}
			if ( 'running' === s.state ) {
				setTimeout( function () {
					recalcStatus( box );
				}, 3000 );
			}
		} );
	}

	function recalc( btn, dry ) {
		var box = btn.closest( '[data-sar-recalc-box]' ) || btn.closest( '.sar-card' );
		var out = box ? $( '.sar-recalc-result', box ) : null;
		busy( btn, true );
		apiFetch( { path: NS + '/recalc', method: 'POST', data: { dry_run: !! dry } } )
			.then( function ( res ) {
				if ( dry && out ) {
					var table = h( 'table', { class: 'widefat striped' }, [ h( 'thead', {}, [ h( 'tr', {}, [ __( 'Product', 'sar-zar' ), __( 'Current price', 'sar-zar' ), __( 'New price', 'sar-zar' ) ].map( function ( t ) {
						return h( 'th', { scope: 'col', text: t } );
					} ) ) ] ) ] );
					var body = h( 'tbody' );
					res.rows.forEach( function ( r ) {
						body.appendChild( h( 'tr', {}, [ h( 'td', { text: r.name + ' #' + r.id } ), h( 'td', { text: r.current } ), h( 'td', { text: r.skipped ? __( 'skipped (no weight or rate)', 'sar-zar' ) : r.new } ) ] ) );
					} );
					table.appendChild( body );
					out.innerHTML = '';
					out.appendChild( table );
				} else {
					if ( out ) {
						out.textContent = __( 'Recalculation started in the background.', 'sar-zar' );
					}
					recalcStatus( btn.closest( '[data-sar-recalc-box]' ) );
				}
			} )
			.catch( function ( err ) {
				if ( out ) {
					out.textContent = errorText( err );
				}
			} )
			.then( function () {
				busy( btn, false );
			} );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( 'button' );
		if ( ! btn ) {
			return;
		}
		if ( btn.hasAttribute( 'data-sar-refresh' ) ) {
			refresh( btn );
		} else if ( btn.hasAttribute( 'data-sar-test' ) ) {
			testConnection( btn );
		} else if ( btn.hasAttribute( 'data-sar-tools' ) ) {
			openExplorer( btn );
		} else if ( btn.hasAttribute( 'data-sar-recalc' ) ) {
			recalc( btn, false );
		} else if ( btn.hasAttribute( 'data-sar-recalc-dry' ) ) {
			recalc( btn, true );
		} else if ( btn.hasAttribute( 'data-sar-copy' ) ) {
			var code = document.getElementById( btn.getAttribute( 'data-sar-copy' ) );
			if ( code && navigator.clipboard ) {
				navigator.clipboard.writeText( code.textContent ).then( function () {
					var old = btn.textContent;
					btn.textContent = __( 'Copied!', 'sar-zar' );
					setTimeout( function () {
						btn.textContent = old;
					}, 1200 );
				} );
			}
		}
	} );

	document.addEventListener( 'submit', function ( e ) {
		var msg = e.target.getAttribute && e.target.getAttribute( 'data-sar-confirm' );
		if ( msg && ! window.confirm( msg ) ) {
			e.preventDefault();
		}
	} );

	initSources();
	initSymbolSearch();
	var box = $( '[data-sar-recalc-box]' );
	if ( box && /…/.test( ( $( '.sar-recalc-status', box ) || {} ).textContent || '' ) ) {
		recalcStatus( box );
	}
} )( window.wp );
