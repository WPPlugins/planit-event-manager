<?php
/**
 * Optional HTML event sitemap page (create from Events → Settings).
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages an optional WordPress page that lists all published events for visitors and SEO.
 */
class TWEC_Event_Sitemap {

	/**
	 * Post meta flag for the PlanIt-managed sitemap page.
	 */
	const PAGE_META_KEY = '_twec_is_event_sitemap_page';

	/**
	 * Settings option key for the linked page ID.
	 */
	const PAGE_ID_SETTING = 'event_sitemap_page_id';

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * @var bool
	 */
	private static $admin_menu_registered = false;

	/**
	 * Whether init() has completed for this request.
	 *
	 * @return bool
	 */
	public static function is_booted() {
		return self::$booted;
	}

	/**
	 * Log settings visibility issues when WP_DEBUG is enabled.
	 *
	 * @return void
	 */
	public static function maybe_log_settings_visibility() {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		$partial = PLANIT_EVENT_MANAGER_DIR . 'admin/partials/twec-admin-settings-event-sitemap-debug.php';
		if ( is_readable( $partial ) ) {
			require_once $partial;
		}
		if ( function_exists( 'twec_event_sitemap_collect_settings_debug' ) ) {
			$debug = twec_event_sitemap_collect_settings_debug();
			if ( empty( $debug['ui_should_display'] ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only troubleshooting.
				error_log( 'PlanIt Event Sitemap: settings UI hidden. ' . wp_json_encode( $debug ) );
			}
		}
	}

	/**
	 * Bootstrap hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_shortcode( 'twec_event_sitemap', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_head', array( __CLASS__, 'output_itemlist_json_ld' ), 6 );

		// Do not gate on is_admin() here — plugins load before admin context is always reliable.
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 11 );
		add_action( 'admin_init', array( __CLASS__, 'sync_stored_page_id' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_admin_actions' ), 5 );
		add_action( 'load-twec_event_page_twec-settings', array( __CLASS__, 'maybe_log_settings_visibility' ) );
		add_action( 'load-twec_event_page_twec-event-sitemap', array( __CLASS__, 'maybe_log_settings_visibility' ) );
	}

	/**
	 * Settings screen URL (with optional hash to the sitemap section).
	 *
	 * @return string
	 */
	public static function get_settings_admin_url() {
		return admin_url( 'edit.php?post_type=twec_event&page=twec-settings#twec-event-sitemap-settings' );
	}

	/**
	 * Dedicated admin screen URL under Events.
	 *
	 * @return string
	 */
	public static function get_admin_page_url() {
		return admin_url( 'edit.php?post_type=twec_event&page=twec-event-sitemap' );
	}

	/**
	 * Register Events → Event Sitemap (free + premium runtimes).
	 *
	 * @return void
	 */
	public static function register_admin_menu() {
		if ( self::$admin_menu_registered ) {
			return;
		}

		$parent = 'edit.php?post_type=twec_event';
		if ( ! post_type_exists( 'twec_event' ) ) {
			return;
		}

		self::$admin_menu_registered = true;

		add_submenu_page(
			$parent,
			__( 'Event Sitemap', 'planit-event-manager' ),
			__( 'Event Sitemap', 'planit-event-manager' ),
			'manage_options',
			'twec-event-sitemap',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Render the Event Sitemap admin screen.
	 *
	 * @return void
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'planit-event-manager' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event Sitemap', 'planit-event-manager' ); ?></h1>
			<?php settings_errors( 'twec_settings' ); ?>
			<p>
				<?php esc_html_e( 'Create or manage a public page that lists your events for visitors and search engines.', 'planit-event-manager' ); ?>
				<a href="<?php echo esc_url( self::get_settings_admin_url() ); ?>"><?php esc_html_e( 'Also on Settings', 'planit-event-manager' ); ?></a>
			</p>
			<?php
			$partial = PLANIT_EVENT_MANAGER_DIR . 'admin/partials/twec-admin-settings-event-sitemap.php';
			if ( is_readable( $partial ) ) {
				include $partial;
			} else {
				self::render_admin_controls_fallback();
			}
			?>
			<p class="description">
				<?php esc_html_e( 'Shortcode for any page:', 'planit-event-manager' ); ?>
				<code>[twec_event_sitemap]</code>
			</p>
		</div>
		<?php
	}

	/**
	 * Minimal create/remove UI when the settings partial is unavailable.
	 *
	 * @return void
	 */
	private static function render_admin_controls_fallback() {
		$page     = self::get_page();
		$page_url = self::get_page_url();
		?>
		<div id="twec-event-sitemap-settings" class="twec-settings-section" style="margin-top: 16px; padding: 20px; background: #fff; border: 1px solid #ccd0d4;">
			<?php if ( $page instanceof WP_Post && $page_url ) : ?>
				<p>
					<strong><?php esc_html_e( 'Status:', 'planit-event-manager' ); ?></strong>
					<?php esc_html_e( 'Active', 'planit-event-manager' ); ?>
					— <a href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'planit-event-manager' ); ?></a>
				</p>
				<form method="post" action="">
					<?php wp_nonce_field( 'twec_remove_event_sitemap_page' ); ?>
					<?php submit_button( __( 'Remove Event Sitemap Page', 'planit-event-manager' ), 'delete', 'twec_remove_event_sitemap_page', false ); ?>
				</form>
			<?php else : ?>
				<form method="post" action="">
					<?php wp_nonce_field( 'twec_create_event_sitemap_page' ); ?>
					<?php submit_button( __( 'Create Event Sitemap Page', 'planit-event-manager' ), 'primary', 'twec_create_event_sitemap_page', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle create/remove actions from Events → Settings.
	 *
	 * @return void
	 */
	public static function handle_admin_actions() {
		if ( isset( $_POST['twec_create_event_sitemap_page'] ) ) {
			if ( ! check_admin_referer( 'twec_create_event_sitemap_page', '_wpnonce', false ) ) {
				wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ) );
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
			}
			self::admin_notice_create_result( self::create_page() );
			return;
		}

		if ( isset( $_POST['twec_remove_event_sitemap_page'] ) ) {
			if ( ! check_admin_referer( 'twec_remove_event_sitemap_page', '_wpnonce', false ) ) {
				wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ) );
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
			}
			self::admin_notice_remove_result( self::remove_page() );
		}
	}

	/**
	 * @param int|WP_Error $result Create page result.
	 * @return void
	 */
	private static function admin_notice_create_result( $result ) {
		if ( is_wp_error( $result ) ) {
			add_settings_error( 'twec_settings', 'twec_sitemap_error', esc_html( $result->get_error_message() ), 'error' );
			return;
		}

		$url = get_permalink( (int) $result );
		$message = $url
			? sprintf(
				/* translators: %s: public page URL. */
				__( 'Event sitemap page created. <a href="%s" target="_blank" rel="noopener">View page</a>', 'planit-event-manager' ),
				esc_url( $url )
			)
			: __( 'Event sitemap page created.', 'planit-event-manager' );

		add_settings_error( 'twec_settings', 'twec_sitemap_created', wp_kses_post( $message ), 'updated' );
	}

	/**
	 * @param true|WP_Error $result Remove page result.
	 * @return void
	 */
	private static function admin_notice_remove_result( $result ) {
		if ( is_wp_error( $result ) ) {
			add_settings_error( 'twec_settings', 'twec_sitemap_error', esc_html( $result->get_error_message() ), 'error' );
			return;
		}

		add_settings_error( 'twec_settings', 'twec_sitemap_removed', esc_html__( 'Event sitemap page moved to trash.', 'planit-event-manager' ), 'updated' );
	}

	/**
	 * Stored sitemap page ID from settings.
	 *
	 * @return int
	 */
	public static function get_page_id() {
		$settings = get_option( 'twec_settings', array() );
		if ( ! is_array( $settings ) || empty( $settings[ self::PAGE_ID_SETTING ] ) ) {
			return 0;
		}

		return absint( $settings[ self::PAGE_ID_SETTING ] );
	}

	/**
	 * Whether the configured sitemap page exists and is viewable.
	 *
	 * @return bool
	 */
	public static function page_exists() {
		$page = self::get_page();
		return ( $page instanceof WP_Post );
	}

	/**
	 * Get the linked sitemap page object.
	 *
	 * @return WP_Post|null
	 */
	public static function get_page() {
		$page_id = self::get_page_id();
		if ( $page_id < 1 ) {
			return null;
		}

		$page = get_post( $page_id );
		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type ) {
			return null;
		}

		if ( in_array( $page->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return null;
		}

		return $page;
	}

	/**
	 * Public URL for the sitemap page.
	 *
	 * @return string
	 */
	public static function get_page_url() {
		$page = self::get_page();
		if ( ! $page ) {
			return '';
		}

		$url = get_permalink( $page );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Clear stale page ID when the page was deleted outside PlanIt.
	 *
	 * @return void
	 */
	public static function sync_stored_page_id() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page_id = self::get_page_id();
		if ( $page_id < 1 ) {
			return;
		}

		if ( self::get_page() ) {
			return;
		}

		self::clear_page_id();
	}

	/**
	 * Persist the sitemap page ID in plugin settings.
	 *
	 * @param int $page_id Page ID.
	 * @return void
	 */
	private static function set_page_id( $page_id ) {
		$settings = get_option( 'twec_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings[ self::PAGE_ID_SETTING ] = absint( $page_id );
		update_option( 'twec_settings', $settings );
	}

	/**
	 * Remove the stored page ID.
	 *
	 * @return void
	 */
	private static function clear_page_id() {
		$settings = get_option( 'twec_settings', array() );
		if ( ! is_array( $settings ) || ! isset( $settings[ self::PAGE_ID_SETTING ] ) ) {
			return;
		}
		unset( $settings[ self::PAGE_ID_SETTING ] );
		update_option( 'twec_settings', $settings );
	}

	/**
	 * Default page title (filterable).
	 *
	 * @return string
	 */
	public static function get_default_page_title() {
		return (string) apply_filters( 'twec_event_sitemap_page_title', __( 'Event Sitemap', 'planit-event-manager' ) );
	}

	/**
	 * Default page slug (filterable).
	 *
	 * @return string
	 */
	public static function get_default_page_slug() {
		$slug = (string) apply_filters( 'twec_event_sitemap_page_slug', 'event-sitemap' );
		$slug = sanitize_title( $slug );
		return '' !== $slug ? $slug : 'event-sitemap';
	}

	/**
	 * Create and publish the event sitemap page.
	 *
	 * @return int|WP_Error
	 */
	public static function create_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'twec_cap', __( 'You do not have permission to create pages.', 'planit-event-manager' ) );
		}

		if ( self::page_exists() ) {
			return new WP_Error( 'twec_exists', __( 'An event sitemap page already exists.', 'planit-event-manager' ) );
		}

		$existing = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Single PlanIt sitemap lookup.
				'meta_key'       => self::PAGE_META_KEY,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Single PlanIt sitemap lookup.
				'meta_value'     => '1',
			)
		);

		if ( ! empty( $existing ) ) {
			$page_id = (int) $existing[0];
			self::set_page_id( $page_id );
			return $page_id;
		}

		$content = (string) apply_filters(
			'twec_event_sitemap_page_content',
			"[twec_event_sitemap]\n"
		);

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => self::get_default_page_title(),
				'post_name'    => self::get_default_page_slug(),
				'post_content' => $content,
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return is_wp_error( $page_id ) ? $page_id : new WP_Error( 'twec_page', __( 'Could not create the event sitemap page.', 'planit-event-manager' ) );
		}

		$page_id = (int) $page_id;
		update_post_meta( $page_id, self::PAGE_META_KEY, '1' );
		self::set_page_id( $page_id );

		/**
		 * Fires after PlanIt creates the optional event sitemap page.
		 *
		 * @param int $page_id Created page ID.
		 */
		do_action( 'twec_event_sitemap_page_created', $page_id );

		return $page_id;
	}

	/**
	 * Trash the sitemap page and clear the stored ID.
	 *
	 * @return true|WP_Error
	 */
	public static function remove_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'twec_cap', __( 'You do not have permission to remove pages.', 'planit-event-manager' ) );
		}

		$page = self::get_page();
		if ( ! $page ) {
			self::clear_page_id();
			return true;
		}

		$result = wp_trash_post( (int) $page->ID );
		if ( ! $result ) {
			return new WP_Error( 'twec_page', __( 'Could not remove the event sitemap page.', 'planit-event-manager' ) );
		}

		self::clear_page_id();

		/**
		 * Fires after PlanIt trashes the optional event sitemap page.
		 *
		 * @param int $page_id Trashed page ID.
		 */
		do_action( 'twec_event_sitemap_page_removed', (int) $page->ID );

		return true;
	}

	/**
	 * Whether the current front-end request is the sitemap page.
	 *
	 * @return bool
	 */
	public static function is_sitemap_page() {
		if ( ! is_page() ) {
			return false;
		}

		$page_id = (int) get_queried_object_id();
		if ( $page_id < 1 ) {
			return false;
		}

		if ( $page_id === self::get_page_id() ) {
			return true;
		}

		return '1' === (string) get_post_meta( $page_id, self::PAGE_META_KEY, true );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array<string, mixed>|string $atts Attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts(
			array(
				'past_events' => 'hide',
				'group_by'    => 'month',
				'show_dates'  => 'yes',
			),
			$atts,
			'twec_event_sitemap'
		);

		self::enqueue_assets();

		$past_raw = strtolower( trim( (string) $atts['past_events'] ) );
		$hide_past = ! in_array( $past_raw, array( 'show', 'all', 'yes', '1', 'true', 'include' ), true );

		$group_by = strtolower( trim( (string) $atts['group_by'] ) );
		if ( ! in_array( $group_by, array( 'none', 'month', 'category' ), true ) ) {
			$group_by = 'month';
		}

		$show_dates = ! in_array( strtolower( (string) $atts['show_dates'] ), array( 'no', '0', 'false' ), true );

		$events = self::get_events_for_sitemap( $hide_past );
		$groups = self::group_events( $events, $group_by );

		ob_start();
		include PLANIT_EVENT_MANAGER_DIR . 'public/partials/twec-event-sitemap.php';
		$html = (string) ob_get_clean();

		/**
		 * Filter HTML output of the event sitemap shortcode.
		 *
		 * @param string               $html   Rendered markup.
		 * @param array<string, mixed> $atts   Shortcode attributes.
		 * @param array<int, WP_Post>  $events Event posts.
		 */
		return (string) apply_filters( 'twec_event_sitemap_html', $html, $atts, $events );
	}

	/**
	 * Enqueue sitemap styles once per request.
	 *
	 * @return void
	 */
	private static function enqueue_assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$base = defined( 'PLANIT_EVENT_MANAGER_URL' ) ? PLANIT_EVENT_MANAGER_URL : '';
		$ver  = defined( 'PLANIT_EVENT_MANAGER_VERSION' ) ? PLANIT_EVENT_MANAGER_VERSION : '1.0.0';
		if ( '' === $base ) {
			return;
		}

		wp_enqueue_style(
			'twec-event-sitemap',
			$base . 'public/css/twec-event-sitemap.css',
			array(),
			$ver
		);
	}

	/**
	 * Fetch published events for the sitemap.
	 *
	 * @param bool $hide_past Whether to exclude ended events.
	 * @return array<int, WP_Post>
	 */
	private static function get_events_for_sitemap( $hide_past ) {
		$args = array(
			'post_type'              => 'twec_event',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'meta_value',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Event date ordering.
			'meta_key'               => '_twec_event_start_date',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => true,
		);

		if ( $hide_past ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Upcoming-only filter.
			$args['meta_query'] = array(
				array(
					'key'     => '_twec_event_end_date',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
			);
		}

		/**
		 * Filter WP_Query args for the event sitemap.
		 *
		 * @param array<string, mixed> $args      Query arguments.
		 * @param bool                 $hide_past Whether past events are hidden.
		 */
		$args = (array) apply_filters( 'twec_event_sitemap_query_args', $args, $hide_past );

		$query = new WP_Query( $args );
		$posts = $query->posts;
		wp_reset_postdata();

		return is_array( $posts ) ? $posts : array();
	}

	/**
	 * Group events for display.
	 *
	 * @param array<int, WP_Post> $events  Event posts.
	 * @param string              $group_by none|month|category.
	 * @return array<string, array<int, WP_Post>>
	 */
	private static function group_events( $events, $group_by ) {
		$groups = array();

		if ( 'none' === $group_by ) {
			$groups['all'] = $events;
			return $groups;
		}

		if ( 'category' === $group_by ) {
			foreach ( $events as $event ) {
				if ( ! $event instanceof WP_Post ) {
					continue;
				}
				$terms = get_the_terms( $event->ID, 'twec_event_category' );
				if ( empty( $terms ) || is_wp_error( $terms ) ) {
					$key = __( 'Uncategorized', 'planit-event-manager' );
					if ( ! isset( $groups[ $key ] ) ) {
						$groups[ $key ] = array();
					}
					$groups[ $key ][] = $event;
					continue;
				}
				foreach ( $terms as $term ) {
					$key = $term->name;
					if ( ! isset( $groups[ $key ] ) ) {
						$groups[ $key ] = array();
					}
					$groups[ $key ][] = $event;
				}
			}
			return $groups;
		}

		foreach ( $events as $event ) {
			if ( ! $event instanceof WP_Post ) {
				continue;
			}
			$start = (string) get_post_meta( $event->ID, '_twec_event_start_date', true );
			if ( '' === $start ) {
				$key = __( 'Date TBD', 'planit-event-manager' );
			} else {
				$key = wp_date( 'F Y', strtotime( $start ) );
			}
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array();
			}
			$groups[ $key ][] = $event;
		}

		return $groups;
	}

	/**
	 * Format event date line for sitemap list items.
	 *
	 * @param int $event_id Event post ID.
	 * @return string
	 */
	public static function format_event_date_line( $event_id ) {
		$event_id  = (int) $event_id;
		$start     = (string) get_post_meta( $event_id, '_twec_event_start_date', true );
		$end       = (string) get_post_meta( $event_id, '_twec_event_end_date', true );
		$all_day   = in_array( (string) get_post_meta( $event_id, '_twec_event_all_day', true ), array( '1', 'yes', 'true' ), true );

		if ( '' === $start ) {
			return '';
		}

		if ( $all_day ) {
			$line = wp_date( get_option( 'date_format' ), strtotime( $start ) );
			if ( '' !== $end && $start !== $end ) {
				$line .= ' - ' . wp_date( get_option( 'date_format' ), strtotime( $end ) );
			}
			return $line . ' ' . __( '(All Day)', 'planit-event-manager' );
		}

		$line = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) );
		if ( '' !== $end ) {
			$line .= ' - ' . wp_date( get_option( 'time_format' ), strtotime( $end ) );
		}

		return $line;
	}

	/**
	 * Output ItemList JSON-LD on the sitemap page.
	 *
	 * @return void
	 */
	public static function output_itemlist_json_ld() {
		if ( ! self::is_sitemap_page() || ! apply_filters( 'twec_event_sitemap_output_json_ld', true ) ) {
			return;
		}

		$events = self::get_events_for_sitemap( true );
		if ( empty( $events ) ) {
			return;
		}

		$list = array();
		$pos  = 1;
		foreach ( $events as $event ) {
			if ( ! $event instanceof WP_Post ) {
				continue;
			}
			$url = get_permalink( $event );
			if ( ! $url ) {
				continue;
			}
			$list[] = array(
				'@type'    => 'ListItem',
				'position' => $pos,
				'url'      => $url,
				'name'     => get_the_title( $event ),
			);
			++$pos;
		}

		if ( empty( $list ) ) {
			return;
		}

		$page_url = get_permalink();
		$schema   = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'name'            => self::get_default_page_title(),
			'url'             => is_string( $page_url ) ? $page_url : '',
			'itemListElement' => $list,
		);

		$schema = apply_filters( 'twec_event_sitemap_json_ld', $schema, $events );
		if ( empty( $schema ) || ! is_array( $schema ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD script; values escaped via wp_json_encode.
		echo "\n" . '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
	}
}
