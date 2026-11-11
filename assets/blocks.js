/**
 * Aluleth Funnels blocks in the block editor (shown through the server,
 * so the editor preview is the real output).
 */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var Inspector = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var SSR = wp.serverSideRender;

	function preview( name, props ) {
		return el( 'div', useBlockProps(), el( SSR, { block: name, attributes: props.attributes, urlQueryArgs: { post_id: wp.data && wp.data.select( 'core/editor' ) ? wp.data.select( 'core/editor' ).getCurrentPostId() : 0 } } ) );
	}

	function text( props, key, label, help ) {
		return el( TextControl, {
			label: label,
			help: help,
			value: props.attributes[ key ] || '',
			onChange: function ( v ) {
				var o = {};
				o[ key ] = v;
				props.setAttributes( o );
			},
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true
		} );
	}

	wp.blocks.registerBlockType( 'aluleth-funnels/next', {
		apiVersion: 3,
		title: __( 'Funnel: next step button', 'aluleth-funnels' ),
		description: __( 'A button to the next step of the funnel.', 'aluleth-funnels' ),
		category: 'aluleth-funnels',
		icon: 'arrow-right-alt',
		usesContext: [ 'postId' ],
		attributes: { label: { type: 'string', default: '' }, note: { type: 'string', default: '' } },
		edit: function ( props ) {
			return [
				el( Inspector, { key: 'i' }, el( PanelBody, { title: __( 'Button', 'aluleth-funnels' ) },
					text( props, 'label', __( 'Button text', 'aluleth-funnels' ) ),
					text( props, 'note', __( 'Small text under the button', 'aluleth-funnels' ), __( 'e.g. 30-day refund', 'aluleth-funnels' ) )
				) ),
				el( 'div', { key: 'p' }, preview( 'aluleth-funnels/next', props ) )
			];
		},
		save: function () {
			return null;
		}
	} );

	wp.blocks.registerBlockType( 'aluleth-funnels/upsell', {
		apiVersion: 3,
		title: __( 'Funnel: one-click offer buttons', 'aluleth-funnels' ),
		description: __( 'Price, "yes" (charged at once to the payment just made) and "no thanks". For a one-click upsell step.', 'aluleth-funnels' ),
		category: 'aluleth-funnels',
		icon: 'thumbs-up',
		usesContext: [ 'postId' ],
		attributes: { yes: { type: 'string', default: '' }, no: { type: 'string', default: '' }, note: { type: 'string', default: '' } },
		edit: function ( props ) {
			return [
				el( Inspector, { key: 'i' }, el( PanelBody, { title: __( 'Buttons', 'aluleth-funnels' ) },
					text( props, 'yes', __( '"Yes" button text', 'aluleth-funnels' ) ),
					text( props, 'no', __( '"No" link text', 'aluleth-funnels' ) ),
					text( props, 'note', __( 'Small text under the button', 'aluleth-funnels' ), __( 'e.g. 30-day refund', 'aluleth-funnels' ) )
				) ),
				el( 'div', { key: 'p' }, preview( 'aluleth-funnels/upsell', props ) )
			];
		},
		save: function () {
			return null;
		}
	} );

	wp.blocks.registerBlockType( 'aluleth-funnels/optin', {
		apiVersion: 3,
		title: __( 'Funnel: opt-in form', 'aluleth-funnels' ),
		description: __( 'Name and email; the visitor becomes a contact and goes to the next step.', 'aluleth-funnels' ),
		category: 'aluleth-funnels',
		icon: 'email',
		usesContext: [ 'postId' ],
		attributes: {
			button: { type: 'string', default: '' },
			askName: { type: 'boolean', default: true },
			askConsent: { type: 'boolean', default: true },
			consent: { type: 'string', default: '' },
			tag: { type: 'string', default: '' },
			question: { type: 'string', default: '' },
			choices: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			var a = props.attributes;
			return [
				el( Inspector, { key: 'i' }, el( PanelBody, { title: __( 'Form', 'aluleth-funnels' ) },
					text( props, 'button', __( 'Button text', 'aluleth-funnels' ) ),
					el( ToggleControl, { label: __( 'Ask for the first name', 'aluleth-funnels' ), checked: a.askName, onChange: function ( v ) {
						props.setAttributes( { askName: v } );
					}, __nextHasNoMarginBottom: true } ),
					el( ToggleControl, { label: __( 'Ask for consent to marketing emails', 'aluleth-funnels' ), checked: a.askConsent, onChange: function ( v ) {
						props.setAttributes( { askConsent: v } );
					}, __nextHasNoMarginBottom: true } ),
					el( TextareaControl, { label: __( 'Consent text', 'aluleth-funnels' ), value: a.consent, onChange: function ( v ) {
						props.setAttributes( { consent: v } );
					}, __nextHasNoMarginBottom: true } ),
					text( props, 'tag', __( 'Tag the contact', 'aluleth-funnels' ), __( 'Optional, e.g. Brew guide', 'aluleth-funnels' ) )
				), el( PanelBody, { title: __( 'Question', 'aluleth-funnels' ), initialOpen: false },
					text( props, 'question', __( 'Question (optional)', 'aluleth-funnels' ), __( 'e.g. Do you own an espresso machine?', 'aluleth-funnels' ) ),
					el( TextareaControl, { label: __( 'Answers, one per line', 'aluleth-funnels' ), help: __( 'From 2 to 6 answers. A condition step can send people one way or another by their answer.', 'aluleth-funnels' ), value: a.choices, onChange: function ( v ) {
						props.setAttributes( { choices: v } );
					}, __nextHasNoMarginBottom: true } )
				) ),
				el( 'div', { key: 'p' }, preview( 'aluleth-funnels/optin', props ) )
			];
		},
		save: function () {
			return null;
		}
	} );

	wp.blocks.registerBlockType( 'aluleth-funnels/checkout', {
		apiVersion: 3,
		title: __( 'Funnel: checkout', 'aluleth-funnels' ),
		description: __( 'The store checkout with the products of this step.', 'aluleth-funnels' ),
		category: 'aluleth-funnels',
		icon: 'cart',
		usesContext: [ 'postId' ],
		attributes: {},
		edit: function ( props ) {
			return preview( 'aluleth-funnels/checkout', props );
		},
		save: function () {
			return null;
		}
	} );

	wp.blocks.registerBlockType( 'aluleth-funnels/order', {
		apiVersion: 3,
		title: __( 'Funnel: order details', 'aluleth-funnels' ),
		description: __( 'What the buyer ordered, for the thank-you page.', 'aluleth-funnels' ),
		category: 'aluleth-funnels',
		icon: 'yes-alt',
		usesContext: [ 'postId' ],
		attributes: { heading: { type: 'string', default: '' } },
		edit: function ( props ) {
			return [
				el( Inspector, { key: 'i' }, el( PanelBody, { title: __( 'Order details', 'aluleth-funnels' ) },
					text( props, 'heading', __( 'Heading', 'aluleth-funnels' ) )
				) ),
				el( 'div', { key: 'p' }, preview( 'aluleth-funnels/order', props ) )
			];
		},
		save: function () {
			return null;
		}
	} );
	wp.blocks.registerBlockType( 'aluleth-funnels/calendar', {
		apiVersion: 3,
		title: __( 'Funnel: add to calendar', 'aluleth-funnels' ),
		description: __( 'For a webinar or a call: Google Calendar and a calendar file.', 'aluleth-funnels' ),
		category: 'aluleth-funnels',
		icon: 'calendar-alt',
		usesContext: [ 'postId' ],
		attributes: {
			title: { type: 'string', default: '' },
			start: { type: 'string', default: '' },
			duration: { type: 'number', default: 60 },
			location: { type: 'string', default: '' },
			details: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			var a = props.attributes;
			return [
				el( Inspector, { key: 'i' }, el( PanelBody, { title: __( 'Event', 'aluleth-funnels' ) },
					text( props, 'title', __( 'Title', 'aluleth-funnels' ) ),
					el( TextControl, { label: __( 'Starts (your site time)', 'aluleth-funnels' ), type: 'datetime-local', value: a.start, onChange: function ( v ) {
						props.setAttributes( { start: v } );
					}, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
					el( TextControl, { label: __( 'Length in minutes', 'aluleth-funnels' ), type: 'number', min: 5, max: 1440, value: a.duration, onChange: function ( v ) {
						props.setAttributes( { duration: parseInt( v, 10 ) || 60 } );
					}, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
					text( props, 'location', __( 'Place or link', 'aluleth-funnels' ) ),
					el( TextareaControl, { label: __( 'Details', 'aluleth-funnels' ), value: a.details, onChange: function ( v ) {
						props.setAttributes( { details: v } );
					}, __nextHasNoMarginBottom: true } )
				) ),
				el( 'div', { key: 'p' }, preview( 'aluleth-funnels/calendar', props ) )
			];
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
