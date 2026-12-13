/**
 * Editor registration for the Portava blocks.
 *
 * Deliberately build-free: plain calls against the wp.* globals, so the
 * plugin ships no toolchain and the file IS the source. Rendering stays on
 * the server (ServerSideRender → the same module renderers the shortcodes
 * and Elementor widgets use), so the editor preview is the real markup and
 * the three surfaces cannot drift.
 *
 * @package Portava
 */

( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var ColorPalette = wp.components.ColorPalette;
	var ServerSideRender = wp.serverSideRender;

	// The Portava rings, in brand blue — the block.json dashicons are only
	// the no-JS fallback.
	var portavaIcon = el(
		'svg',
		{ viewBox: '0 0 173.908 229.4', xmlns: 'http://www.w3.org/2000/svg' },
		el( 'path', {
			fill: '#2156d8',
			d: 'M161.861,86.014c7.39-8.442,11.6-18.228,11.6-28.663C173.461,25.685,134.631,0,86.73,0S0,25.685,0,57.35c0,10.435,4.233,20.221,11.6,28.663C4.233,94.479,0,104.265,0,114.7s4.233,20.222,11.6,28.686c-7.367,8.442-11.6,18.228-11.6,28.642,0,31.687,38.853,57.372,86.73,57.372s86.73-25.685,86.73-57.372c0-10.413-4.21-20.199-11.6-28.642,7.39-8.465,11.6-18.251,11.6-28.686s-4.21-20.222-11.6-28.686ZM86.73,59.59c29.381,0,56.768,10.077,72.108,26.424-15.34,16.347-42.705,26.447-72.108,26.447s-56.745-10.1-72.107-26.447c15.362-16.347,42.75-26.424,72.107-26.424ZM86.753,116.939c29.381,0,56.746,10.077,72.085,26.425-15.34,16.347-42.727,26.425-72.108,26.425s-56.745-10.077-72.107-26.425c15.362-16.347,42.75-26.425,72.107-26.425'
		} )
	);

	/**
	 * One definition per block: the filter attribute's name/label plus the
	 * per-module toggles; everything else is shared.
	 */
	var BLOCKS = [
		{
			name: 'portava/events',
			filterKey: 'category',
			filterLabel: __( 'Category', 'portava' ),
			tabsLabel: __( 'Show category tabs', 'portava' ),
			maxLimit: 50,
			toggles: [
				{ key: 'show_image', label: __( 'Show image', 'portava' ) },
				{ key: 'show_date', label: __( 'Show date', 'portava' ) },
				{ key: 'show_venue', label: __( 'Show venue', 'portava' ) },
				{ key: 'show_summary', label: __( 'Show summary', 'portava' ) }
			]
		},
		{
			name: 'portava/news',
			filterKey: 'category',
			filterLabel: __( 'Category', 'portava' ),
			tabsLabel: __( 'Show category tabs', 'portava' ),
			maxLimit: 50,
			toggles: [
				{ key: 'show_image', label: __( 'Show image', 'portava' ) },
				{ key: 'show_date', label: __( 'Show date', 'portava' ) },
				{ key: 'show_excerpt', label: __( 'Show excerpt', 'portava' ) }
			]
		},
		{
			name: 'portava/directory',
			filterKey: 'industry',
			filterLabel: __( 'Industry', 'portava' ),
			tabsLabel: __( 'Show industry tabs', 'portava' ),
			maxLimit: 50,
			toggles: [
				{ key: 'show_logo', label: __( 'Show logo', 'portava' ) },
				{ key: 'show_industry', label: __( 'Show industry', 'portava' ) },
				{ key: 'show_tagline', label: __( 'Show tagline', 'portava' ) }
			]
		}
	];

	BLOCKS.forEach( function ( config ) {
		registerBlockType( config.name, {
			icon: portavaIcon,

			edit: function ( props ) {
				var attributes = props.attributes;

				function set( key ) {
					return function ( value ) {
						var patch = {};
						patch[ key ] = value;
						props.setAttributes( patch );
					};
				}

				var controls = [
					el( SelectControl, {
						key: 'layout',
						label: __( 'Layout', 'portava' ),
						value: attributes.layout,
						options: [
							{ value: 'grid', label: __( 'Grid', 'portava' ) },
							{ value: 'list', label: __( 'List', 'portava' ) }
						],
						onChange: set( 'layout' )
					} ),
					'grid' === attributes.layout
						? el( RangeControl, {
							key: 'columns',
							label: __( 'Columns', 'portava' ),
							min: 1,
							max: 4,
							value: attributes.columns,
							onChange: set( 'columns' )
						} )
						: null,
					el( RangeControl, {
						key: 'limit',
						label: __( 'Number of items', 'portava' ),
						min: 1,
						max: config.maxLimit,
						value: attributes.limit,
						onChange: set( 'limit' )
					} ),
					el( TextControl, {
						key: 'filter',
						label: config.filterLabel,
						help: __( 'Leave empty to show everything.', 'portava' ),
						value: attributes[ config.filterKey ],
						onChange: set( config.filterKey )
					} ),
					el( ToggleControl, {
						key: 'tabs',
						label: config.tabsLabel,
						help: attributes[ config.filterKey ]
							? __( 'Off while a single one is chosen above.', 'portava' )
							: __( 'Visitors see everything first, then pick a tab to narrow it down. The number of items applies to each tab.', 'portava' ),
						checked: !! attributes.tabs,
						onChange: set( 'tabs' )
					} )
				];

				config.toggles.forEach( function ( toggle ) {
					controls.push(
						el( ToggleControl, {
							key: toggle.key,
							label: toggle.label,
							checked: !! attributes[ toggle.key ],
							onChange: set( toggle.key )
						} )
					);
				} );

				controls.push(
					el( TextControl, {
						key: 'empty_message',
						label: __( 'Empty-state text', 'portava' ),
						help: __( 'Shown when there is nothing to list.', 'portava' ),
						value: attributes.empty_message,
						onChange: set( 'empty_message' )
					} )
				);

				return [
					el(
						InspectorControls,
						{ key: 'inspector' },
						el( PanelBody, { title: __( 'Content', 'portava' ), initialOpen: true }, controls ),
						el(
							PanelBody,
							{ title: __( 'Style', 'portava' ), initialOpen: false },
							el( 'p', { className: 'components-base-control__label' }, __( 'Accent colour', 'portava' ) ),
							el( ColorPalette, {
								value: attributes.accent,
								onChange: function ( value ) {
									props.setAttributes( { accent: value || '' } );
								}
							} ),
							el(
								'p',
								{ className: 'components-base-control__help' },
								__( 'Colours the titles and the selected tab. Leave unset and titles use your theme’s text colour, as they do in your portal, while the selected tab uses your portal’s brand colour.', 'portava' )
							)
						)
					),
					el( ServerSideRender, {
						key: 'preview',
						block: config.name,
						attributes: attributes
					} )
				];
			},

			// Dynamic block: the server renders, the post stores only the
			// attributes.
			save: function () {
				return null;
			}
		} );
	} );

	// The join form: a frame onto the portal's join page, so its only
	// settings are which membership and which billing to open on.
	registerBlockType( 'portava/join', {
		icon: portavaIcon,

		edit: function ( props ) {
			var attributes = props.attributes;
			return [
				el(
					InspectorControls,
					{ key: 'inspector' },
					el(
						PanelBody,
						{ title: __( 'Content', 'portava' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Membership', 'portava' ),
							help: __( 'One membership only: its short name from Settings › Membership › Join page in Portava. Leave empty to show every membership.', 'portava' ),
							value: attributes.membership,
							onChange: function ( value ) {
								props.setAttributes( { membership: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Billing', 'portava' ),
							value: attributes.billing,
							options: [
								{ value: '', label: __( 'They choose', 'portava' ) },
								{ value: 'annual', label: __( 'Annual', 'portava' ) },
								{ value: 'monthly', label: __( 'Monthly', 'portava' ) }
							],
							onChange: function ( value ) {
								props.setAttributes( { billing: value } );
							}
						} )
					)
				),
				el( ServerSideRender, {
					key: 'preview',
					block: 'portava/join',
					attributes: attributes
				} )
			];
		},

		save: function () {
			return null;
		}
	} );
} )( window.wp );
