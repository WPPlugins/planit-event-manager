/**
 * Block editor: PlanIt shortcodes as blocks.
 */
( function( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var Notice = wp.components.Notice;
	/* NumberControl is still experimental in many WP builds — use TextControl fallback. */
	var NumberControl = wp.components.NumberControl || wp.components.__experimentalNumberControl;
	var cfg = typeof window.planitTwecBlocks === 'object' && window.planitTwecBlocks !== null ? window.planitTwecBlocks : {};

	var KW = [ 'planit', 'twec', 'events', 'calendar' ];

	/**
	 * Server-rendered iframe preview via Core’s ServerSideRender (when bundled).
	 *
	 * @param {{attributes: Record<string,*>, setAttributes: function(Object): void}} props Block props.
	 * @param {string} blockName Registered block slug.
	 * @returns {*|null}
	 */
	function dynamicBlockPreview( props, blockName ) {
		var SSR = wp.serverSideRender;
		if ( ! SSR ) {
			return el(
				'p',
				{ className: 'twec-block-hint' },
				__( 'Live block preview loads when the editor includes wp-server-side-render (WordPress 5+ block packages). Saving still embeds correctly on the front end.', 'planit-event-manager' )
			);
		}
		return el( SSR, {
			block: blockName,
			attributes: props.attributes,
		} );
	}

	function ticketsOptions() {
		return [
			{ label: __( 'Default (follow global / shortcode rules)', 'planit-event-manager' ), value: '' },
			{ label: __( 'Show ticket CTAs (yes)', 'planit-event-manager' ), value: 'yes' },
			{ label: __( 'Hide ticket CTAs (no)', 'planit-event-manager' ), value: 'no' },
		];
	}

	function reqNotice( show, message ) {
		if ( ! show || ! Notice ) {
			return null;
		}
		return el(
			Notice,
			{ status: 'warning', isDismissible: false },
			message
		);
	}

	/**
	 * @param {{ attributes: Record<string,*>, setAttributes: function(Object): void }} props Block props.
	 * @param {string} label
	 * @param {string} [helpText]
	 */
	function eventIdControl( props, label, helpText ) {
		var v = props.attributes.eventId;
		if ( typeof v !== 'number' || isNaN( v ) ) {
			v = 0;
		}
		function onNum( next ) {
			var n = parseInt( next, 10 );
			if ( isNaN( n ) || n < 0 ) {
				n = 0;
			}
			props.setAttributes( { eventId: n } );
		}
		if ( NumberControl ) {
			return el( NumberControl, {
				label: label,
				value: v,
				min: 0,
				onChange: onNum,
				help: helpText || '',
			} );
		}
		return el( TextControl, {
			type: 'number',
			label: label,
			value: v ? String( v ) : '',
			help: helpText || '',
			onChange: function( s ) {
				if ( s === '' || s === null || typeof s === 'undefined' ) {
					onNum( 0 );
					return;
				}
				onNum( s );
			},
		} );
	}

	registerBlockType( 'planit-event-manager/calendar', {
		apiVersion: 2,
		title: __( 'PlanIt Calendar', 'planit-event-manager' ),
		icon: 'calendar-alt',
		category: 'widgets',
		keywords: KW,
		description: __( 'Embed the event calendar (twec_calendar).', 'planit-event-manager' ),
		attributes: {
			view: { type: 'string', default: 'month' },
			enableInteractivity: { type: 'boolean', default: true },
			categorySlug: { type: 'string', default: '' },
			tagSlug: { type: 'string', default: '' },
			ticketsMode: { type: 'string', default: '' },
		},
		supports: { html: false, align: true },
		edit: function( props ) {
			var showTicketHint = false;
			if ( props.attributes.ticketsMode === 'yes' && ( ! cfg.hasWooCommerce || ! cfg.woocommerceTicketsOn ) ) {
				showTicketHint = true;
			}
			return el( 'div', { className: 'twec-block-calendar' },
				reqNotice(
					showTicketHint,
					__( 'Ticket CTAs need WooCommerce and WooCommerce ticket sales enabled under PlanIt settings, or the front end may not show buy buttons.', 'planit-event-manager' )
				),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'Calendar', 'planit-event-manager' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'View', 'planit-event-manager' ),
							value: props.attributes.view,
							onChange: function( v ) { props.setAttributes( { view: v } ); },
							options: [
								{ label: __( 'Month', 'planit-event-manager' ), value: 'month' },
								{ label: __( 'Day', 'planit-event-manager' ), value: 'day' },
							],
						} ),
						el( ToggleControl, {
							label: __( 'Interactivity API (month navigation)', 'planit-event-manager' ),
							checked: false !== props.attributes.enableInteractivity,
							onChange: function( v ) { props.setAttributes( { enableInteractivity: v } ); },
						} ),
						el( TextControl, {
							label: __( 'Category slug (optional)', 'planit-event-manager' ),
							value: props.attributes.categorySlug,
							onChange: function( v ) { props.setAttributes( { categorySlug: v } ); },
							help: __( 'Filter the calendar to one event category slug.', 'planit-event-manager' ),
						} ),
						el( TextControl, {
							label: __( 'Tag slug (optional)', 'planit-event-manager' ),
							value: props.attributes.tagSlug,
							onChange: function( v ) { props.setAttributes( { tagSlug: v } ); },
						} ),
						el( SelectControl, {
							label: __( 'WooCommerce ticket buttons', 'planit-event-manager' ),
							value: props.attributes.ticketsMode,
							options: ticketsOptions(),
							onChange: function( v ) { props.setAttributes( { ticketsMode: v } ); },
						} )
					),
				),
				dynamicBlockPreview( props, 'planit-event-manager/calendar' )
			);
		},
		save: function() {
			return null;
		},
	} );

	registerBlockType( 'planit-event-manager/event-list', {
		apiVersion: 2,
		title: __( 'PlanIt Event List', 'planit-event-manager' ),
		icon: 'list-view',
		category: 'widgets',
		keywords: [ 'planit', 'twec', 'events', 'list' ],
		description: __( 'Chronological list of events (twec_list).', 'planit-event-manager' ),
		attributes: {
			perPage: { type: 'number', default: 10 },
			pastEvents: { type: 'string', default: 'hide' },
			categorySlug: { type: 'string', default: '' },
			tagSlug: { type: 'string', default: '' },
			ticketsMode: { type: 'string', default: '' },
		},
		supports: { html: false, align: true },
		edit: function( props ) {
			var showTicketHint = false;
			if ( props.attributes.ticketsMode === 'yes' && ( ! cfg.hasWooCommerce || ! cfg.woocommerceTicketsOn ) ) {
				showTicketHint = true;
			}
			return el( 'div', { className: 'twec-block-list' },
				reqNotice(
					showTicketHint,
					__( 'Ticket CTAs need WooCommerce and WooCommerce ticket sales enabled under PlanIt settings, or the front end may not show buy buttons.', 'planit-event-manager' )
				),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'List', 'planit-event-manager' ), initialOpen: true },
						el( RangeControl, {
							label: __( 'Events per page', 'planit-event-manager' ),
							value: props.attributes.perPage,
							onChange: function( v ) { props.setAttributes( { perPage: v } ); },
							min: 1,
							max: 50,
						} ),
						el( SelectControl, {
							label: __( 'Past events', 'planit-event-manager' ),
							value: props.attributes.pastEvents,
							onChange: function( v ) { props.setAttributes( { pastEvents: v } ); },
							options: [
								{ label: __( 'Hide', 'planit-event-manager' ), value: 'hide' },
								{ label: __( 'Show', 'planit-event-manager' ), value: 'show' },
							],
						} ),
						el( TextControl, {
							label: __( 'Category slug (optional)', 'planit-event-manager' ),
							value: props.attributes.categorySlug,
							onChange: function( v ) { props.setAttributes( { categorySlug: v } ); },
						} ),
						el( TextControl, {
							label: __( 'Tag slug (optional)', 'planit-event-manager' ),
							value: props.attributes.tagSlug,
							onChange: function( v ) { props.setAttributes( { tagSlug: v } ); },
						} ),
						el( SelectControl, {
							label: __( 'WooCommerce ticket buttons', 'planit-event-manager' ),
							value: props.attributes.ticketsMode,
							options: ticketsOptions(),
							onChange: function( v ) { props.setAttributes( { ticketsMode: v } ); },
						} )
					),
				),
				dynamicBlockPreview( props, 'planit-event-manager/event-list' )
			);
		},
		save: function() {
			return null;
		},
	} );

	registerBlockType( 'planit-event-manager/rsvp', {
		apiVersion: 2,
		title: __( 'PlanIt RSVP', 'planit-event-manager' ),
		icon: 'email',
		category: 'widgets',
		keywords: [ 'planit', 'twec', 'rsvp', 'events' ],
		description: __( 'RSVP form for an event (twec_rsvp). Premium license required on the front end.', 'planit-event-manager' ),
		attributes: { eventId: { type: 'number', default: 0 } },
		supports: { html: false, align: true },
		edit: function( props ) {
			return el( 'div', { className: 'twec-block-rsvp' },
				reqNotice(
					cfg.isPremiumLicensed !== true,
					__( 'PlanIt Premium with a valid license is required — the RSVP form will not work on the front end until that is in place.', 'planit-event-manager' )
				),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'RSVP', 'planit-event-manager' ), initialOpen: true },
						eventIdControl(
							props,
							__( 'Event ID (optional)', 'planit-event-manager' ),
							__( 'Leave 0 to resolve on single event pages only.', 'planit-event-manager' )
						)
					),
				),
				dynamicBlockPreview( props, 'planit-event-manager/rsvp' )
			);
		},
		save: function() {
			return null;
		},
	} );

	registerBlockType( 'planit-event-manager/submission-form', {
		apiVersion: 2,
		title: __( 'PlanIt Event Submission', 'planit-event-manager' ),
		icon: 'feedback',
		category: 'widgets',
		keywords: [ 'planit', 'twec', 'submit', 'events' ],
		description: __( 'Logged-in event submission form (twec_submission_form). Premium license required on the front end.', 'planit-event-manager' ),
		attributes: {},
		supports: { html: false, align: true },
		edit: function( props ) {
			return el( 'div', { className: 'twec-block-submission' },
				reqNotice(
					cfg.isPremiumLicensed !== true || cfg.hasSubmissionPostType !== true,
					__( 'PlanIt Premium (licensed) is required and the submission post type must be registered — the form will not work on the front end until Premium is active with a valid license.', 'planit-event-manager' )
				),
				dynamicBlockPreview( props, 'planit-event-manager/submission-form' )
			);
		},
		save: function() {
			return null;
		},
	} );

	registerBlockType( 'planit-event-manager/paypal-checkout', {
		apiVersion: 2,
		title: __( 'PlanIt PayPal Checkout', 'planit-event-manager' ),
		icon: 'money-alt',
		category: 'widgets',
		keywords: [ 'planit', 'twec', 'paypal', 'payments' ],
		description: __( 'PayPal featured-listing checkout (twec_paypal_checkout).', 'planit-event-manager' ),
		attributes: { eventId: { type: 'number', default: 0 } },
		supports: { html: false, align: true },
		edit: function( props ) {
			return el( 'div', { className: 'twec-block-paypal' },
				reqNotice(
					cfg.paymentGateway !== 'paypal',
					__( 'Set the payment gateway to PayPal under PlanIt → Settings → Payments, or this checkout will not work on the front end.', 'planit-event-manager' )
				),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'PayPal', 'planit-event-manager' ), initialOpen: true },
						eventIdControl(
							props,
							__( 'Event ID (optional)', 'planit-event-manager' ),
							__( 'Leave 0 to resolve on single event pages when the gateway is PayPal.', 'planit-event-manager' )
						)
					),
				),
				dynamicBlockPreview( props, 'planit-event-manager/paypal-checkout' )
			);
		},
		save: function() {
			return null;
		},
	} );

	registerBlockType( 'planit-event-manager/stripe-checkout', {
		apiVersion: 2,
		title: __( 'PlanIt Stripe Checkout', 'planit-event-manager' ),
		icon: 'credit-card',
		category: 'widgets',
		keywords: [ 'planit', 'twec', 'stripe', 'payments' ],
		description: __( 'Stripe featured-listing checkout (twec_stripe_checkout).', 'planit-event-manager' ),
		attributes: { eventId: { type: 'number', default: 0 } },
		supports: { html: false, align: true },
		edit: function( props ) {
			return el( 'div', { className: 'twec-block-stripe' },
				reqNotice(
					cfg.paymentGateway !== 'stripe',
					__( 'Set the payment gateway to Stripe under PlanIt → Settings → Payments, or this checkout will not work on the front end.', 'planit-event-manager' )
				),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'Stripe', 'planit-event-manager' ), initialOpen: true },
						eventIdControl(
							props,
							__( 'Event ID (optional)', 'planit-event-manager' ),
							__( 'Leave 0 to resolve on single event pages when the gateway is Stripe.', 'planit-event-manager' )
						)
					),
				),
				dynamicBlockPreview( props, 'planit-event-manager/stripe-checkout' )
			);
		},
		save: function() {
			return null;
		},
	} );

	registerBlockType( 'planit-event-manager/wc-add-to-cart', {
		apiVersion: 2,
		title: __( 'PlanIt WooCommerce Tickets', 'planit-event-manager' ),
		icon: 'cart',
		category: 'widgets',
		keywords: [ 'planit', 'twec', 'woocommerce', 'tickets' ],
		description: __( 'Ticket add-to-cart for a linked product (twec_wc_add_to_cart).', 'planit-event-manager' ),
		attributes: {
			eventId: { type: 'number', default: 0 },
			buttonLabel: { type: 'string', default: '' },
		},
		supports: { html: false, align: true },
		edit: function( props ) {
			var wcMsg = '';
			if ( ! cfg.hasWooCommerce ) {
				wcMsg = __( 'WooCommerce must be installed and active for this button to work on the front end.', 'planit-event-manager' );
			} else if ( ! cfg.woocommerceTicketsOn ) {
				wcMsg = __( 'Enable WooCommerce ticket sales under PlanIt event settings, or this button will not work on the front end.', 'planit-event-manager' );
			}
			return el( 'div', { className: 'twec-block-wc-cart' },
				reqNotice( wcMsg !== '', wcMsg ),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'WooCommerce', 'planit-event-manager' ), initialOpen: true },
						eventIdControl(
							props,
							__( 'Event ID (optional)', 'planit-event-manager' ),
							__( 'Leave 0 to resolve on single event pages when WooCommerce tickets are enabled.', 'planit-event-manager' )
						),
						el( TextControl, {
							label: __( 'Button label (optional)', 'planit-event-manager' ),
							value: props.attributes.buttonLabel,
							onChange: function( v ) { props.setAttributes( { buttonLabel: v } ); },
						} )
					),
				),
				dynamicBlockPreview( props, 'planit-event-manager/wc-add-to-cart' )
			);
		},
		save: function() {
			return null;
		},
	} );
}( window.wp ) );
