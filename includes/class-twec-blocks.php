<?php
/**
 * Block editor: PlanIt shortcodes exposed as dynamic blocks.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers dynamic blocks wrapping PlanIt shortcodes.
 */
class TWEC_Blocks {

	/**
	 * Register on init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Data for the block editor script (license, gateway, WooCommerce).
	 *
	 * @return array<string, mixed>
	 */
	private static function get_block_editor_data() {
		$st = (array) get_option( 'twec_settings', array() );

		$gateway = isset( $st['payment_gateway'] ) ? sanitize_key( (string) $st['payment_gateway'] ) : 'none';
		if ( ! in_array( $gateway, array( 'none', 'stripe', 'paypal' ), true ) ) {
			$gateway = 'none';
		}

		$wc_tickets = false;
		if ( class_exists( 'TWEC_WooCommerce' ) ) {
			$wc_tickets = TWEC_WooCommerce::is_wc_active() && TWEC_WooCommerce::is_feature_enabled();
		}

		return array(
			'isPremiumLicensed'     => class_exists( 'TWEC_License' ) && method_exists( 'TWEC_License', 'is_licensed' ) && TWEC_License::is_licensed(),
			'hasWooCommerce'        => class_exists( 'WooCommerce' ),
			'woocommerceTicketsOn'  => $wc_tickets,
			'paymentGateway'        => $gateway,
			'hasSubmissionPostType' => post_type_exists( 'twec_submission' ),
		);
	}

	/**
	 * Register scripts, block types, and pattern.
	 *
	 * @return void
	 */
	public static function register() {
		$ver = defined( 'PLANIT_EVENT_MANAGER_VERSION' ) ? PLANIT_EVENT_MANAGER_VERSION : '1.0.0';
		$url = defined( 'PLANIT_EVENT_MANAGER_URL' ) ? PLANIT_EVENT_MANAGER_URL : '';
		$js  = defined( 'PLANIT_EVENT_MANAGER_DIR' ) ? PLANIT_EVENT_MANAGER_DIR . 'admin/js/twec-blocks.js' : '';

		if ( ! $url || ! $js || ! is_readable( $js ) ) {
			return;
		}

		$deps = array(
			'wp-blocks',
			'wp-element',
			'wp-block-editor',
			'wp-components',
			'wp-i18n',
		);

		if ( wp_script_is( 'wp-server-side-render', 'registered' ) ) {
			$deps[] = 'wp-server-side-render';
		}

		wp_register_script(
			'planit-twec-blocks',
			$url . 'admin/js/twec-blocks.js',
			$deps,
			$ver,
			true
		);

		wp_localize_script(
			'planit-twec-blocks',
			'planitTwecBlocks',
			self::get_block_editor_data()
		);

		$css               = defined( 'PLANIT_EVENT_MANAGER_DIR' ) ? PLANIT_EVENT_MANAGER_DIR . 'admin/css/twec-blocks-editor.css' : '';
		$editor_style_args = array();
		if ( $css && is_readable( $css ) ) {
			wp_register_style(
				'planit-twec-blocks-editor',
				$url . 'admin/css/twec-blocks-editor.css',
				array(),
				$ver
			);
			$editor_style_args['editor_style'] = 'planit-twec-blocks-editor';
		}

		$calendar_attributes = array(
			'view'                => array(
				'type'    => 'string',
				'default' => 'month',
			),
			'enableInteractivity' => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'categorySlug'        => array(
				'type'    => 'string',
				'default' => '',
			),
			'tagSlug'             => array(
				'type'    => 'string',
				'default' => '',
			),
			'ticketsMode'         => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		register_block_type(
			'planit-event-manager/calendar',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => $calendar_attributes,
					'render_callback' => array( __CLASS__, 'render_calendar' ),
				),
				$editor_style_args
			)
		);

		$list_attributes = array(
			'perPage'      => array(
				'type'    => 'number',
				'default' => 10,
			),
			'pastEvents'   => array(
				'type'    => 'string',
				'default' => 'hide',
			),
			'categorySlug' => array(
				'type'    => 'string',
				'default' => '',
			),
			'tagSlug'      => array(
				'type'    => 'string',
				'default' => '',
			),
			'ticketsMode'  => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		register_block_type(
			'planit-event-manager/event-list',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => $list_attributes,
					'render_callback' => array( __CLASS__, 'render_list' ),
				),
				$editor_style_args
			)
		);

		$event_id_attributes = array(
			'eventId' => array(
				'type'    => 'number',
				'default' => 0,
			),
		);

		register_block_type(
			'planit-event-manager/rsvp',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => $event_id_attributes,
					'render_callback' => array( __CLASS__, 'render_rsvp' ),
				),
				$editor_style_args
			)
		);

		register_block_type(
			'planit-event-manager/submission-form',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => array(),
					'render_callback' => array( __CLASS__, 'render_submission_form' ),
				),
				$editor_style_args
			)
		);

		register_block_type(
			'planit-event-manager/paypal-checkout',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => $event_id_attributes,
					'render_callback' => array( __CLASS__, 'render_paypal_checkout' ),
				),
				$editor_style_args
			)
		);

		register_block_type(
			'planit-event-manager/stripe-checkout',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => $event_id_attributes,
					'render_callback' => array( __CLASS__, 'render_stripe_checkout' ),
				),
				$editor_style_args
			)
		);

		register_block_type(
			'planit-event-manager/wc-add-to-cart',
			array_merge(
				array(
					'api_version'     => 2,
					'editor_script'   => 'planit-twec-blocks',
					'attributes'      => array(
						'eventId'     => array(
							'type'    => 'number',
							'default' => 0,
						),
						'buttonLabel' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => array( __CLASS__, 'render_wc_add_to_cart' ),
				),
				$editor_style_args
			)
		);

		if ( function_exists( 'register_block_pattern' ) ) {
			$title   = esc_html( __( 'Upcoming events', 'planit-event-manager' ) );
			$cal     = "<!-- wp:planit-event-manager/calendar {\"view\":\"month\"} /-->\n";
			$heading = "<!-- wp:heading {\"level\":2} --><h2>{$title}</h2><!-- /wp:heading -->\n";
			register_block_pattern(
				'planit-event-manager/events-landing',
				array(
					'title'       => __( 'PlanIt: heading + calendar', 'planit-event-manager' ),
					'description' => __( 'Section title and month calendar for events.', 'planit-event-manager' ),
					'categories'  => array( 'text' ),
					'content'     => $heading . $cal,
				)
			);
		}
	}

	/**
	 * Sanitize a taxonomy slug fragment for shortcode attributes.
	 *
	 * @param mixed $value Raw attribute.
	 * @return string
	 */
	private static function slug_attr( $value ) {
		$s = is_scalar( $value ) ? (string) $value : '';
		$s = trim( $s );
		if ( '' === $s ) {
			return '';
		}

		return sanitize_key( str_replace( ' ', '-', $s ) );
	}

	/**
	 * Map block ticketsMode to shortcode `tickets` value.
	 *
	 * @param mixed $mode Block attribute.
	 * @return string '' | 'yes' | 'no'
	 */
	private static function tickets_shortcode_value( $mode ) {
		$m = is_string( $mode ) ? strtolower( trim( $mode ) ) : '';
		if ( 'yes' === $m || 'no' === $m ) {
			return $m;
		}

		return '';
	}

	/**
	 * Whether the current REST request is the block editor iframe ServerSideRender
	 * (avoid heavy scripts / gateway embeds inside the editor preview).
	 *
	 * @return bool
	 */
	private static function is_block_editor_renderer_request() {
		if ( ! function_exists( 'wp_is_rest_request' ) || ! wp_is_rest_request() ) {
			return false;
		}

		// REST block SSR requests include `rest_route`; no admin POST nonce applies.
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['rest_route'] ) && is_scalar( $_GET['rest_route'] ) ) {
			$route = sanitize_text_field( (string) wp_unslash( $_GET['rest_route'] ) );
			return false !== strpos( $route, '/block-renderer/' );
		}
		// phpcs:enable WordPress.Security.NonceVerification

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		return '' !== $uri && false !== strpos( $uri, 'block-renderer' );
	}

	/**
	 * Minimal placeholder markup for editor-only block renderer previews.
	 *
	 * @param string $message User-facing preview label.
	 * @return string
	 */
	private static function block_editor_preview_placeholder_html( $message ) {
		$msg = esc_html( $message );
		return '<div class="twec-block-editor-preview-placeholder" aria-hidden="true"><p>' . $msg . '</p></div>';
	}

	/**
	 * Render calendar block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_calendar( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$view = isset( $attributes['view'] ) ? sanitize_key( (string) $attributes['view'] ) : 'month';
		if ( ! in_array( $view, array( 'day', 'month' ), true ) ) {
			$view = 'month';
		}
		$use_ia = ! empty( $attributes['enableInteractivity'] );
		$ia     = $use_ia ? 'yes' : 'no';

		$shortcode = '[twec_calendar view="' . esc_attr( $view ) . '" interactivity="' . esc_attr( $ia ) . '"';
		$category  = self::slug_attr( $attributes['categorySlug'] ?? '' );
		$tag       = self::slug_attr( $attributes['tagSlug'] ?? '' );
		$tickets   = self::tickets_shortcode_value( $attributes['ticketsMode'] ?? '' );

		if ( '' !== $category ) {
			$shortcode .= ' category="' . esc_attr( $category ) . '"';
		}
		if ( '' !== $tag ) {
			$shortcode .= ' tag="' . esc_attr( $tag ) . '"';
		}
		if ( '' !== $tickets ) {
			$shortcode .= ' tickets="' . esc_attr( $tickets ) . '"';
		}
		$shortcode .= ']';

		return do_shortcode( $shortcode );
	}

	/**
	 * Render list block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_list( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$per  = isset( $attributes['perPage'] ) ? max( 1, (int) $attributes['perPage'] ) : 10;
		$past = isset( $attributes['pastEvents'] ) && 'show' === $attributes['pastEvents'] ? 'show' : 'hide';

		$shortcode = '[twec_list per_page="' . absint( $per ) . '" past_events="' . esc_attr( $past ) . '"';
		$category  = self::slug_attr( $attributes['categorySlug'] ?? '' );
		$tag       = self::slug_attr( $attributes['tagSlug'] ?? '' );
		$tickets   = self::tickets_shortcode_value( $attributes['ticketsMode'] ?? '' );

		if ( '' !== $category ) {
			$shortcode .= ' category="' . esc_attr( $category ) . '"';
		}
		if ( '' !== $tag ) {
			$shortcode .= ' tag="' . esc_attr( $tag ) . '"';
		}
		if ( '' !== $tickets ) {
			$shortcode .= ' tickets="' . esc_attr( $tickets ) . '"';
		}
		$shortcode .= ']';

		return do_shortcode( $shortcode );
	}

	/**
	 * Render RSVP block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_rsvp( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$eid = isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;
		if ( $eid > 0 ) {
			return do_shortcode( '[twec_rsvp event_id="' . $eid . '"]' );
		}

		return do_shortcode( '[twec_rsvp]' );
	}

	/**
	 * Render submission form block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_submission_form( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		return do_shortcode( '[twec_submission_form]' );
	}

	/**
	 * Render PayPal checkout block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_paypal_checkout( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( self::is_block_editor_renderer_request() ) {
			$msg = __( 'PayPal checkout preview: payment UI loads on the front end.', 'planit-event-manager' );
			return self::block_editor_preview_placeholder_html( $msg );
		}
		$eid = isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;
		if ( $eid > 0 ) {
			return do_shortcode( '[twec_paypal_checkout event_id="' . $eid . '"]' );
		}

		return do_shortcode( '[twec_paypal_checkout]' );
	}

	/**
	 * Render Stripe checkout block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_stripe_checkout( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( self::is_block_editor_renderer_request() ) {
			$msg = __( 'Stripe checkout preview: payment UI loads on the front end.', 'planit-event-manager' );
			return self::block_editor_preview_placeholder_html( $msg );
		}
		$eid = isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;
		if ( $eid > 0 ) {
			return do_shortcode( '[twec_stripe_checkout event_id="' . $eid . '"]' );
		}

		return do_shortcode( '[twec_stripe_checkout]' );
	}

	/**
	 * Render WooCommerce add-to-cart block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block object.
	 * @return string
	 */
	public static function render_wc_add_to_cart( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( self::is_block_editor_renderer_request() ) {
			$msg = __( 'WooCommerce tickets preview: the add-to-cart button renders on the front end.', 'planit-event-manager' );
			return self::block_editor_preview_placeholder_html( $msg );
		}
		$eid   = isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;
		$label = isset( $attributes['buttonLabel'] ) ? sanitize_text_field( (string) $attributes['buttonLabel'] ) : '';

		$shortcode = '[twec_wc_add_to_cart';
		if ( $eid > 0 ) {
			$shortcode .= ' event_id="' . $eid . '"';
		}
		if ( '' !== $label ) {
			$shortcode .= ' label="' . esc_attr( $label ) . '"';
		}
		$shortcode .= ']';

		return do_shortcode( $shortcode );
	}
}
