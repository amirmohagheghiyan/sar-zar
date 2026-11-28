/**
 * Sar-Zar block editor UI (no build step; uses WordPress globals).
 *
 * @package SarZar
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;
	var config = window.sarZarBlocks || { feeds: [] };

	function unitControl( props ) {
		return el( SelectControl, {
			label: __( 'Unit', 'sar-zar' ),
			value: props.attributes.unit,
			options: [
				{ value: '', label: __( 'Default', 'sar-zar' ) },
				{ value: 'toman', label: __( 'Toman', 'sar-zar' ) },
				{ value: 'rial', label: __( 'Rial', 'sar-zar' ) },
			],
			onChange: function ( v ) {
				props.setAttributes( { unit: v } );
			},
		} );
	}

	function digitsControl( props ) {
		return el( SelectControl, {
			label: __( 'Digits', 'sar-zar' ),
			value: props.attributes.digits,
			options: [
				{ value: '', label: __( 'Default', 'sar-zar' ) },
				{ value: 'fa', label: __( 'Persian digits', 'sar-zar' ) },
				{ value: 'en', label: __( 'English digits', 'sar-zar' ) },
			],
			onChange: function ( v ) {
				props.setAttributes( { digits: v } );
			},
		} );
	}

	function liveControl( props ) {
		return el( SelectControl, {
			label: __( 'Live updates', 'sar-zar' ),
			value: props.attributes.live,
			options: [
				{ value: '', label: __( 'Default', 'sar-zar' ) },
				{ value: '1', label: __( 'On', 'sar-zar' ) },
				{ value: '0', label: __( 'Off', 'sar-zar' ) },
			],
			onChange: function ( v ) {
				props.setAttributes( { live: v } );
			},
		} );
	}

	wp.blocks.registerBlockType( 'sar-zar/price', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Price settings', 'sar-zar' ) },
						el( SelectControl, {
							label: __( 'Feed', 'sar-zar' ),
							value: a.feed,
							options: config.feeds,
							onChange: function ( v ) {
								props.setAttributes( { feed: v } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Field', 'sar-zar' ),
							value: a.field,
							options: [
								{ value: 'value', label: __( 'Price', 'sar-zar' ) },
								{ value: 'high', label: __( 'High', 'sar-zar' ) },
								{ value: 'low', label: __( 'Low', 'sar-zar' ) },
								{ value: 'change', label: __( 'Change', 'sar-zar' ) },
								{ value: 'change_percent', label: __( 'Change %', 'sar-zar' ) },
								{ value: 'updated', label: __( 'Updated', 'sar-zar' ) },
							],
							onChange: function ( v ) {
								props.setAttributes( { field: v } );
							},
						} ),
						unitControl( props ),
						digitsControl( props ),
						liveControl( props ),
						el( TextControl, {
							label: __( 'Prefix', 'sar-zar' ),
							value: a.prefix,
							onChange: function ( v ) {
								props.setAttributes( { prefix: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show unit label', 'sar-zar' ),
							checked: a.showUnit,
							onChange: function ( v ) {
								props.setAttributes( { showUnit: v } );
							},
						} )
					)
				),
				el( ServerSideRender, { block: 'sar-zar/price', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );

	wp.blocks.registerBlockType( 'sar-zar/table', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Table settings', 'sar-zar' ) },
						el( TextControl, {
							label: __( 'Title', 'sar-zar' ),
							value: a.title,
							onChange: function ( v ) {
								props.setAttributes( { title: v } );
							},
						} ),
						el( TextControl, {
							label: __( 'Feeds (comma separated keys)', 'sar-zar' ),
							help: config.feeds
								.map( function ( f ) {
									return f.value;
								} )
								.join( ', ' ),
							value: a.feeds,
							onChange: function ( v ) {
								props.setAttributes( { feeds: v } );
							},
						} ),
						el( TextControl, {
							label: __( 'Columns', 'sar-zar' ),
							help: 'name, value, high, low, change, updated',
							value: a.columns,
							onChange: function ( v ) {
								props.setAttributes( { columns: v } );
							},
						} ),
						unitControl( props ),
						digitsControl( props ),
						liveControl( props )
					)
				),
				el( ServerSideRender, { block: 'sar-zar/table', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
