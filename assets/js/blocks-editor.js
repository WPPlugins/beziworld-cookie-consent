/**
 * Beziworld Cookie Consent: block editor interface of the server-rendered blocks.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;
	var categories = window.bwccBlockCategories || [];

	wp.blocks.registerBlockType( 'beziworld-cookie-consent/declaration', {
		edit: function ( props ) {
			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Settings', 'beziworld-cookie-consent' ) },
						el( c.ToggleControl, {
							label: __( 'Show the "Change cookie settings" button', 'beziworld-cookie-consent' ),
							checked: !! props.attributes.showButton,
							onChange: function ( value ) {
								props.setAttributes( { showButton: value } );
							},
						} )
					)
				),
				el( SSR, { block: 'beziworld-cookie-consent/declaration', attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		},
	} );

	wp.blocks.registerBlockType( 'beziworld-cookie-consent/settings-link', {
		edit: function ( props ) {
			return el(
				'p',
				be.useBlockProps(),
				el( be.RichText, {
					tagName: 'span',
					value: props.attributes.text,
					placeholder: __( 'Cookie settings', 'beziworld-cookie-consent' ),
					allowedFormats: [],
					onChange: function ( value ) {
						props.setAttributes( { text: value } );
					},
				} )
			);
		},
		save: function () {
			return null;
		},
	} );

	/**
	 * Blocks allowed inside the consent gate: text, media and layout only.
	 * Custom HTML and embed blocks are left out, because the gate never
	 * accepts script or iframe markup; videos and maps use the embed URL.
	 */
	var GATE_BLOCKS = [
		'core/paragraph',
		'core/heading',
		'core/list',
		'core/list-item',
		'core/quote',
		'core/image',
		'core/gallery',
		'core/buttons',
		'core/button',
		'core/group',
		'core/columns',
		'core/column',
		'core/separator',
		'core/spacer',
		'core/table',
		'core/media-text',
	];

	wp.blocks.registerBlockType( 'beziworld-cookie-consent/consent-gate', {
		edit: function ( props ) {
			return el(
				'div',
				be.useBlockProps( { className: 'bwcc-gate-editor' } ),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Consent', 'beziworld-cookie-consent' ) },
						el( c.SelectControl, {
							label: __( 'Required category', 'beziworld-cookie-consent' ),
							value: props.attributes.category,
							options: categories,
							onChange: function ( value ) {
								props.setAttributes( { category: value } );
							},
						} ),
						el( c.TextareaControl, {
							label: __( 'Message before consent', 'beziworld-cookie-consent' ),
							value: props.attributes.message,
							onChange: function ( value ) {
								props.setAttributes( { message: value } );
							},
						} ),
						el( c.TextControl, {
							label: __( 'Video or map URL', 'beziworld-cookie-consent' ),
							help: __( 'Optional. A YouTube or Vimeo video address, or the Google Maps "Embed a map" address. The plugin builds the embed itself.', 'beziworld-cookie-consent' ),
							type: 'url',
							value: props.attributes.embedUrl,
							onChange: function ( value ) {
								props.setAttributes( { embedUrl: value } );
							},
						} ),
						el( c.TextControl, {
							label: __( 'Embed title', 'beziworld-cookie-consent' ),
							help: __( 'Describes the video or map for screen readers.', 'beziworld-cookie-consent' ),
							value: props.attributes.embedTitle,
							onChange: function ( value ) {
								props.setAttributes( { embedTitle: value } );
							},
						} )
					)
				),
				el( 'p', { className: 'bwcc-gate-editor__label' }, __( 'Shown after consent:', 'beziworld-cookie-consent' ) + ' ' + props.attributes.category ),
				props.attributes.embedUrl ? el( 'p', { className: 'bwcc-gate-editor__embed' }, __( 'Embed:', 'beziworld-cookie-consent' ) + ' ' + props.attributes.embedUrl ) : null,
				el( be.InnerBlocks, { allowedBlocks: GATE_BLOCKS } )
			);
		},
		save: function () {
			return el( be.InnerBlocks.Content, null );
		},
	} );
}( window.wp ) );
