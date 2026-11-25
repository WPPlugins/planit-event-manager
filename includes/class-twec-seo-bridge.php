<?php
/**
 * SEO plugin schema bridge: feeds PlanIt event data to Rank Math, SEOPress, and extensions.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects SEO plugins and registers schema providers so PlanIt can delegate Event JSON-LD.
 */
class TWEC_SEO_Bridge {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * @var array<string, string>|null
	 */
	private static $providers = null;

	/**
	 * Bootstrap on plugins_loaded (after SEO plugins).
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'plugins_loaded', array( __CLASS__, 'register_providers' ), 25 );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'handle_dismiss_schema_notice' ) );
			add_action( 'admin_notices', array( __CLASS__, 'maybe_schema_config_notice' ) );
		}
	}

	/**
	 * Valid schema output modes.
	 *
	 * @return array<int, string>
	 */
	public static function get_schema_modes() {
		return array( 'auto', 'native', 'plugin', 'off' );
	}

	/**
	 * Resolved schema mode from settings (with legacy seo_json_ld fallback).
	 *
	 * @return string auto|native|plugin|off
	 */
	public static function get_schema_mode() {
		$settings = get_option( 'twec_settings', array() );
		$mode     = isset( $settings['seo_schema_mode'] ) ? sanitize_key( (string) $settings['seo_schema_mode'] ) : '';

		if ( in_array( $mode, self::get_schema_modes(), true ) ) {
			return $mode;
		}

		if ( isset( $settings['seo_json_ld'] ) && 'no' === $settings['seo_json_ld'] ) {
			return 'off';
		}

		return 'auto';
	}

	/**
	 * Supported SEO plugin providers that can receive PlanIt event schema.
	 *
	 * @return array<string, string> slug => human label.
	 */
	public static function get_available_providers() {
		if ( null !== self::$providers ) {
			return self::$providers;
		}

		$providers = array();

		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$providers['seopress'] = __( 'SEOPress', 'planit-event-manager' );
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$providers['rank_math'] = __( 'Rank Math', 'planit-event-manager' );
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			$providers['yoast'] = __( 'Yoast SEO', 'planit-event-manager' );
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			$providers['aioseo'] = __( 'All in One SEO', 'planit-event-manager' );
		}

		/**
		 * Register additional SEO schema providers for PlanIt events.
		 *
		 * @param array<string, string> $providers Provider slug => label.
		 */
		self::$providers = (array) apply_filters( 'twec_seo_schema_providers', $providers );

		return self::$providers;
	}

	/**
	 * Whether any supported SEO plugin is active.
	 *
	 * @return bool
	 */
	public static function has_supported_seo_plugin() {
		return ! empty( self::get_available_providers() );
	}

	/**
	 * Whether PlanIt should print native JSON-LD on single events.
	 *
	 * @return bool
	 */
	public static function should_output_native_json_ld() {
		$mode = self::get_schema_mode();

		if ( 'off' === $mode || 'plugin' === $mode ) {
			return false;
		}

		if ( 'native' === $mode ) {
			return true;
		}

		// Auto: native only when no supported SEO plugin is present.
		return ! self::has_supported_seo_plugin();
	}

	/**
	 * Whether SEO plugin adapters should register.
	 *
	 * @return bool
	 */
	public static function should_delegate_to_plugins() {
		$mode = self::get_schema_mode();

		if ( 'off' === $mode || 'native' === $mode ) {
			return false;
		}

		if ( 'plugin' === $mode ) {
			return self::has_supported_seo_plugin();
		}

		// Auto.
		return self::has_supported_seo_plugin();
	}

	/**
	 * Human-readable status for the settings screen.
	 *
	 * @return string
	 */
	public static function get_settings_status_label() {
		$providers = self::get_available_providers();
		if ( empty( $providers ) ) {
			return __( 'No supported SEO plugin detected. PlanIt will use native Event JSON-LD when enabled.', 'planit-event-manager' );
		}

		/* translators: %s: comma-separated SEO plugin names. */
		return sprintf( __( 'Detected: %s', 'planit-event-manager' ), implode( ', ', array_values( $providers ) ) );
	}

	/**
	 * Register built-in provider hooks.
	 *
	 * @return void
	 */
	public static function register_providers() {
		if ( ! class_exists( 'TWEC_SEO', false ) ) {
			return;
		}

		if ( ! self::should_delegate_to_plugins() ) {
			return;
		}

		$providers = self::get_available_providers();

		if ( isset( $providers['seopress'] ) ) {
			self::register_seopress();
		}
		if ( isset( $providers['rank_math'] ) ) {
			self::register_rank_math();
		}
		if ( isset( $providers['yoast'] ) ) {
			self::register_yoast();
		}
		if ( isset( $providers['aioseo'] ) ) {
			self::register_aioseo();
		}

		/**
		 * Fires after PlanIt registers built-in SEO schema providers.
		 */
		do_action( 'twec_seo_register_schema_providers' );
	}

	/**
	 * User meta key for dismissing schema configuration notices.
	 *
	 * @return string
	 */
	private static function get_notice_dismiss_meta_key() {
		return 'twec_seo_schema_notice_dismissed';
	}

	/**
	 * Whether the current screen is a PlanIt admin page.
	 *
	 * @return bool
	 */
	private static function is_planit_admin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		if ( in_array( $screen->post_type, array( 'twec_event', 'twec_venue', 'twec_organizer' ), true ) ) {
			return true;
		}

		if ( isset( $screen->id ) && is_string( $screen->id ) && false !== strpos( $screen->id, 'twec_' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Detect schema output misconfiguration that may cause duplicates or missing markup.
	 *
	 * @return string warning|error|''
	 */
	public static function get_schema_config_issue() {
		$mode = self::get_schema_mode();

		if ( 'native' === $mode && self::has_supported_seo_plugin() ) {
			return 'duplicate';
		}

		if ( 'plugin' === $mode && ! self::has_supported_seo_plugin() ) {
			return 'missing_plugin';
		}

		return '';
	}

	/**
	 * Dismiss schema configuration notice for the current user.
	 *
	 * @return void
	 */
	public static function handle_dismiss_schema_notice() {
		if ( ! isset( $_GET['twec_dismiss_seo_schema_notice'] ) || '1' !== sanitize_text_field( wp_unslash( $_GET['twec_dismiss_seo_schema_notice'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
			return;
		}

		twec_verify_get_nonce_or_die( 'twec_dismiss_seo_schema_notice' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to dismiss this notice.', 'planit-event-manager' ), '', array( 'response' => 403 ) );
		}

		update_user_meta( get_current_user_id(), self::get_notice_dismiss_meta_key(), '1' );
		if ( ! headers_sent() ) {
			wp_safe_redirect( remove_query_arg( array( 'twec_dismiss_seo_schema_notice', '_wpnonce' ) ) );
			exit;
		}
	}

	/**
	 * Warn when Event schema may be duplicated or not output at all.
	 *
	 * @return void
	 */
	public static function maybe_schema_config_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_planit_admin_screen() ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), self::get_notice_dismiss_meta_key(), true ) ) {
			return;
		}

		$issue = self::get_schema_config_issue();
		if ( '' === $issue ) {
			return;
		}

		$settings_url = admin_url( 'edit.php?post_type=twec_event&page=twec-settings' );
		$dismiss_url  = wp_nonce_url(
			add_query_arg( 'twec_dismiss_seo_schema_notice', '1' ),
			'twec_dismiss_seo_schema_notice'
		);

		if ( 'duplicate' === $issue ) {
			$class = 'notice-warning';
			$message = sprintf(
				/* translators: %s: Events settings URL. */
				__( 'PlanIt Event schema is set to <strong>PlanIt native only</strong> while an SEO plugin is active. That can output duplicate Event JSON-LD on single event pages. Switch to <strong>Auto</strong> under <a href="%s">Events → Settings</a>.', 'planit-event-manager' ),
				esc_url( $settings_url )
			);
		} else {
			$class = 'notice-error';
			$message = sprintf(
				/* translators: %s: Events settings URL. */
				__( 'PlanIt Event schema is set to <strong>SEO plugin only</strong>, but no supported SEO plugin was detected. Event JSON-LD may be missing. Use <strong>Auto</strong> or <strong>PlanIt native</strong> under <a href="%s">Events → Settings</a>.', 'planit-event-manager' ),
				esc_url( $settings_url )
			);
		}

		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>';
		echo wp_kses_post( $message );
		echo ' <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'planit-event-manager' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Merge PlanIt event fields into SEOPress Event schema.
	 *
	 * @return void
	 */
	private static function register_seopress() {
		add_filter( 'seopress_pro_get_json_data_event', array( __CLASS__, 'filter_seopress_event_schema' ), 20, 2 );
		add_filter( 'seopress_schemas_auto_event_json', array( __CLASS__, 'filter_seopress_auto_event_schema' ), 20, 1 );
	}

	/**
	 * SEOPress Event schema filter callback.
	 *
	 * @param array<string, mixed> $jsonld  Existing schema fragment.
	 * @param array<string, mixed> $context SEOPress context.
	 * @return array<string, mixed>
	 */
	public static function filter_seopress_event_schema( $jsonld, $context ) {
		unset( $context );

		return self::apply_seopress_event_entity( $jsonld );
	}

	/**
	 * SEOPress automatic Event schema filter callback.
	 *
	 * @param array<string, mixed> $json Existing schema fragment.
	 * @return array<string, mixed>
	 */
	public static function filter_seopress_auto_event_schema( $json ) {
		return self::apply_seopress_event_entity( $json );
	}

	/**
	 * Merge PlanIt event data into SEOPress schema output.
	 *
	 * @param mixed $jsonld Existing schema fragment.
	 * @return array<string, mixed>
	 */
	private static function apply_seopress_event_entity( $jsonld ) {
		if ( ! is_singular( 'twec_event' ) ) {
			return $jsonld;
		}

		$event_id = (int) get_queried_object_id();
		$entity   = TWEC_SEO::get_event_schema_entity( $event_id );
		if ( empty( $entity ) ) {
			return $jsonld;
		}

		return self::merge_event_entity( is_array( $jsonld ) ? $jsonld : array(), $entity );
	}

	/**
	 * Inject PlanIt Event schema into Rank Math JSON-LD output.
	 *
	 * @return void
	 */
	private static function register_rank_math() {
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'filter_rank_math_json_ld' ), 99, 2 );
	}

	/**
	 * Rank Math JSON-LD filter callback.
	 *
	 * @param array<string, mixed> $data   Rank Math schema data.
	 * @param mixed                $jsonld JsonLD helper instance.
	 * @return array<string, mixed>
	 */
	public static function filter_rank_math_json_ld( $data, $jsonld ) {
		unset( $jsonld );

		if ( ! is_singular( 'twec_event' ) || ! is_array( $data ) ) {
			return $data;
		}

		$event_id = (int) get_queried_object_id();
		$entity   = TWEC_SEO::get_event_schema_entity( $event_id );
		if ( empty( $entity ) ) {
			return $data;
		}

		$permalink = get_permalink( $event_id );
		if ( $permalink ) {
			$entity['@id'] = trailingslashit( $permalink ) . '#planit-event';
		}

		if ( isset( $data['Event'] ) && is_array( $data['Event'] ) ) {
			$data['Event'] = self::merge_event_entity( $data['Event'], $entity );
		} else {
			$data['Event'] = $entity;
		}

		return $data;
	}

	/**
	 * Register Yoast SEO schema graph integration.
	 *
	 * @return void
	 */
	private static function register_yoast() {
		if ( is_readable( PLANIT_EVENT_MANAGER_DIR . 'includes/class-twec-yoast-event-schema.php' ) ) {
			require_once PLANIT_EVENT_MANAGER_DIR . 'includes/class-twec-yoast-event-schema.php';
		}

		add_filter( 'wpseo_schema_graph_pieces', array( __CLASS__, 'add_yoast_event_piece' ), 11, 2 );
		add_filter( 'wpseo_schema_webpage', array( __CLASS__, 'filter_yoast_webpage' ), 20, 1 );
	}

	/**
	 * Append PlanIt Event graph piece for Yoast SEO.
	 *
	 * @param array<int, object>   $pieces  Yoast schema pieces.
	 * @param WPSEO_Schema_Context $context Yoast schema context.
	 * @return array<int, object>
	 */
	public static function add_yoast_event_piece( $pieces, $context ) {
		if ( ! is_singular( 'twec_event' ) || ! class_exists( 'TWEC_Yoast_Event_Schema', false ) ) {
			return $pieces;
		}

		if ( ! is_array( $pieces ) ) {
			$pieces = array();
		}

		$pieces[] = new TWEC_Yoast_Event_Schema( $context );

		return $pieces;
	}

	/**
	 * Link Yoast WebPage schema to the PlanIt Event node.
	 *
	 * @param array<string, mixed> $data WebPage schema fragment.
	 * @return array<string, mixed>
	 */
	public static function filter_yoast_webpage( $data ) {
		if ( ! is_singular( 'twec_event' ) || ! is_array( $data ) ) {
			return $data;
		}

		$permalink = get_permalink();
		if ( ! $permalink ) {
			return $data;
		}

		$data['about'] = array(
			'@id' => trailingslashit( $permalink ) . '#planit-event',
		);

		return $data;
	}

	/**
	 * Register All in One SEO schema graph integration.
	 *
	 * @return void
	 */
	private static function register_aioseo() {
		add_filter( 'aioseo_schema_graph', array( __CLASS__, 'filter_aioseo_schema_graph' ), 20, 2 );
	}

	/**
	 * Merge PlanIt Event schema into AIOSEO graph output.
	 *
	 * @param array<int, array<string, mixed>> $graphs Schema graph nodes.
	 * @param mixed                             $type   Optional graph type context.
	 * @return array<int, array<string, mixed>>
	 */
	public static function filter_aioseo_schema_graph( $graphs, $type = null ) {
		unset( $type );

		if ( ! is_singular( 'twec_event' ) || ! is_array( $graphs ) ) {
			return $graphs;
		}

		$event_id = (int) get_queried_object_id();
		$entity   = TWEC_SEO::get_event_schema_entity( $event_id );
		if ( empty( $entity ) ) {
			return $graphs;
		}

		$permalink = get_permalink( $event_id );
		if ( $permalink ) {
			$entity['@id'] = trailingslashit( $permalink ) . '#planit-event';
		}

		foreach ( $graphs as $index => $graph ) {
			if ( ! is_array( $graph ) ) {
				continue;
			}
			$graph_type = isset( $graph['@type'] ) ? $graph['@type'] : '';
			if ( 'Event' === $graph_type || ( is_array( $graph_type ) && in_array( 'Event', $graph_type, true ) ) ) {
				$graphs[ $index ] = self::merge_event_entity( $graph, $entity );
				return $graphs;
			}
		}

		$graphs[] = $entity;

		return $graphs;
	}

	/**
	 * Deep-merge PlanIt event properties into an existing schema fragment.
	 *
	 * @param array<string, mixed> $base   Existing schema.
	 * @param array<string, mixed> $entity PlanIt Event entity.
	 * @return array<string, mixed>
	 */
	private static function merge_event_entity( array $base, array $entity ) {
		foreach ( $entity as $key => $value ) {
			if ( null === $value || ( is_array( $value ) && empty( $value ) ) ) {
				continue;
			}
			$base[ $key ] = $value;
		}
		if ( empty( $base['@type'] ) ) {
			$base['@type'] = 'Event';
		}
		return $base;
	}
}
