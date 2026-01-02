<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @package    The_Event_Calendar
 * @subpackage admin
 * @since      1.0.0
 * @file       class-twec-admin.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * Handles admin area functionality including settings, diagnostics, and imports.
 */
class TWEC_Admin {

	/**
	 * Enqueue styles for the admin area.
	 */
	public function enqueue_styles() {
		wp_enqueue_style(
			'twec-admin',
			TWEC_PLUGIN_URL . 'admin/css/twec-admin.css',
			array(),
			TWEC_VERSION,
			'all'
		);
	}

	/**
	 * Enqueue scripts for the admin area.
	 *
	 * @param string $hook Current admin page hook (unused but required by WordPress hook).
	 */
	public function enqueue_scripts( $hook ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by WordPress hook signature.
		global $post_type;

		if ( 'twec_event' === $post_type || 'twec_venue' === $post_type || 'twec_organizer' === $post_type ) {
			wp_enqueue_script(
				'twec-admin',
				TWEC_PLUGIN_URL . 'admin/js/twec-admin.js',
				array( 'jquery' ),
				TWEC_VERSION,
				true
			);
		}

		// Enqueue admin script on settings page for delete confirmation.
		$screen = get_current_screen();
		if ( $screen && 'twec_event_page_twec-settings' === $screen->id ) {
			wp_enqueue_script(
				'twec-admin',
				TWEC_PLUGIN_URL . 'admin/js/twec-admin.js',
				array( 'jquery' ),
				TWEC_VERSION,
				true
			);
			wp_localize_script(
				'twec-admin',
				'twecAdminData',
				array(
					'deleteTestEventsConfirm' => esc_js( __( 'Are you sure you want to delete all test events? This action cannot be undone.', 'planit-event-manager' ) ),
				)
			);
		}
	}

	/**
	 * Add plugin action links.
	 *
	 * @param array $links Existing links.
	 * @return array Modified links.
	 */
	public function add_plugin_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'edit.php?post_type=twec_event&page=twec-settings' ) ) . '">' . esc_html__( 'Settings', 'planit-event-manager' ) . '</a>';
		$upgrade_link  = '<a href="' . esc_url( TWEC_Premium::UPGRADE_URL ) . '" target="_blank" rel="noopener" style="color: #f56e28; font-weight: 600;">' . esc_html__( 'Upgrade to Premium', 'planit-event-manager' ) . '</a>';

		array_unshift( $links, $settings_link );
		$links[] = $upgrade_link;

		return $links;
	}

	/**
	 * Add plugin row meta links.
	 *
	 * @param array  $links Existing links.
	 * @param string $file  Plugin file.
	 * @return array Modified links.
	 */
	public function add_plugin_row_meta( $links, $file ) {
		if ( TWEC_PLUGIN_BASENAME === $file ) {
			// Add View Details link in row meta - only show if plugin is in WordPress.org repository.
			// For now, we'll add a link to the plugin's readme/support page.
			$view_details_url  = admin_url( 'plugin-install.php?tab=plugin-information&plugin=planit-event-manager&TB_iframe=true&width=600&height=550' );
			$view_details_link = '<a href="' . esc_url( $view_details_url ) . '" class="thickbox open-plugin-details-modal" aria-label="' . esc_attr__( 'More information about PlanIt Event Manager', 'planit-event-manager' ) . '" data-title="' . esc_attr__( 'PlanIt Event Manager', 'planit-event-manager' ) . '">' . esc_html__( 'View Details', 'planit-event-manager' ) . '</a>';

			array_unshift( $links, $view_details_link );

			// Add documentation link (will work once plugin is in repository).
			$docs_link = '<a href="' . esc_url( 'https://wordpress.org/plugins/planit-event-manager/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'planit-event-manager' ) . '</a>';
			$links[]   = $docs_link;
		}

		return $links;
	}

	/**
	 * Add admin menu.
	 */
	public function add_admin_menu() {
		add_submenu_page(
			'edit.php?post_type=twec_event',
			__( 'Event Calendar Settings', 'planit-event-manager' ),
			__( 'Settings', 'planit-event-manager' ),
			'manage_options',
			'twec-settings',
			array( $this, 'display_settings_page' )
		);

		add_submenu_page(
			'edit.php?post_type=twec_event',
			__( 'Event Calendar Diagnostics', 'planit-event-manager' ),
			__( 'Diagnostics', 'planit-event-manager' ),
			'manage_options',
			'twec-diagnostics',
			array( $this, 'display_diagnostics_page' )
		);

		// Add upgrade menu item.
		add_submenu_page(
			'edit.php?post_type=twec_event',
			__( 'Upgrade to Premium', 'planit-event-manager' ),
			'<span class="twec-premium-menu-item">★ ' . esc_html__( 'Upgrade to Premium', 'planit-event-manager' ) . '</span>',
			'manage_options',
			'twec-upgrade',
			array( $this, 'display_upgrade_page' )
		);
	}

	/**
	 * Display upgrade page.
	 */
	public function display_upgrade_page() {
		include TWEC_PLUGIN_DIR . 'admin/partials/twec-admin-upgrade.php';
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting(
			'twec_settings_group',
			'twec_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);

		// Add flush rewrite rules button.
		// Check capability first (authorization), then nonce (CSRF protection).
		if ( isset( $_POST['twec_flush_rewrite_rules'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
			}
			if ( ! check_admin_referer( 'twec_flush_rewrite_rules' ) ) {
				wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ) );
			}
			flush_rewrite_rules();
			add_settings_error( 'twec_settings', 'twec_flush_success', esc_html__( 'Permalink structure flushed successfully. Event pages should now work correctly.', 'planit-event-manager' ), 'updated' );
		}

		// Handle CSV template download.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Download link verified via capability check and nonce in URL.
		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'twec_download_csv_template' === $action ) {
			// Check user capabilities first (authorization).
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
			}
			// Verify nonce (required for CSRF protection).
			// Note: Nonces should NOT be sanitized with sanitize_text_field() as it can modify the value.
			// Verify nonce. Must sanitize with sanitize_text_field() because wp_verify_nonce() is pluggable.
			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'twec_download_csv_template' ) ) {
				wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ) );
			}
			$this->download_csv_template();
		}

		// Handle test events creation.
		// Check capability first (authorization), then nonce (CSRF protection).
		if ( isset( $_POST['twec_create_test_events'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
			}
			if ( ! check_admin_referer( 'twec_create_test_events' ) ) {
				wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ) );
			}
			$this->create_test_events();
		}

		// Handle test events deletion.
		// Check capability first (authorization), then nonce (CSRF protection).
		if ( isset( $_POST['twec_delete_test_events'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
			}
			if ( ! check_admin_referer( 'twec_delete_test_events' ) ) {
				wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ) );
			}
			$this->delete_test_events();
		}
	}

	/**
	 * Create test events.
	 */
	private function create_test_events() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
		}

		// Check if test events already exist.
		// Optimized: Use meta_key/meta_value instead of meta_query for single key lookup (faster).
		$existing_test_events = get_posts(
			array(
				'post_type'      => 'twec_event',
				'posts_per_page' => 1, // Only need to check if any exist, not get all.
				'fields'         => 'ids', // Only need IDs for existence check.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for checking test events efficiently. Optimized with fields => 'ids' and posts_per_page => 1.
				'meta_key'       => '_twec_is_test_event',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required for checking test events efficiently. Optimized with fields => 'ids' and posts_per_page => 1.
				'meta_value'     => '1',
			)
		);

		if ( ! empty( $existing_test_events ) ) {
			add_settings_error( 'twec_settings', 'twec_test_events_exist', esc_html__( 'Test events already exist. Please delete them first before creating new ones.', 'planit-event-manager' ), 'error' );
			return;
		}

		$current_date = new DateTime();
		$test_events  = array(
			array(
				'title'       => __( 'Community Workshop', 'planit-event-manager' ),
				'description' => __( 'Join us for an interactive community workshop where we\'ll discuss local initiatives and community projects.', 'planit-event-manager' ),
				'excerpt'     => __( 'Interactive community workshop', 'planit-event-manager' ),
				'days_offset' => -5, // 5 days ago
				'time'        => '14:00:00',
				'end_time'    => '16:00:00',
			),
			array(
				'title'       => __( 'Tech Meetup', 'planit-event-manager' ),
				'description' => __( 'Monthly tech meetup featuring guest speakers, networking opportunities, and discussions about the latest technology trends.', 'planit-event-manager' ),
				'excerpt'     => __( 'Monthly tech meetup with guest speakers', 'planit-event-manager' ),
				'days_offset' => 3, // 3 days from now
				'time'        => '18:00:00',
				'end_time'    => '20:00:00',
			),
			array(
				'title'       => __( 'Art Gallery Opening', 'planit-event-manager' ),
				'description' => __( 'Opening night of our new art gallery featuring works from local artists. Refreshments will be served.', 'planit-event-manager' ),
				'excerpt'     => __( 'New art gallery opening with local artists', 'planit-event-manager' ),
				'days_offset' => 7, // 7 days from now
				'time'        => '19:00:00',
				'end_time'    => '21:00:00',
			),
			array(
				'title'       => __( 'Yoga Class', 'planit-event-manager' ),
				'description' => __( 'Beginner-friendly yoga class in the park. All skill levels welcome. Please bring your own mat.', 'planit-event-manager' ),
				'excerpt'     => __( 'Beginner-friendly yoga class in the park', 'planit-event-manager' ),
				'days_offset' => 10, // 10 days from now
				'time'        => '09:00:00',
				'end_time'    => '10:30:00',
			),
			array(
				'title'       => __( 'Music Festival', 'planit-event-manager' ),
				'description' => __( 'Annual music festival featuring local bands, food vendors, and family-friendly activities. All ages welcome!', 'planit-event-manager' ),
				'excerpt'     => __( 'Annual music festival with local bands', 'planit-event-manager' ),
				'days_offset' => 14, // 14 days from now
				'time'        => '12:00:00',
				'end_time'    => '22:00:00',
			),
		);

		$created_count = 0;
		foreach ( $test_events as $event_data ) {
			$event_date = clone $current_date;
			$event_date->modify( '+' . $event_data['days_offset'] . ' days' );

			$start_datetime = $event_date->format( 'Y-m-d' ) . ' ' . $event_data['time'];
			$end_datetime   = $event_date->format( 'Y-m-d' ) . ' ' . $event_data['end_time'];

			$post_id = wp_insert_post(
				array(
					'post_title'   => $event_data['title'],
					'post_content' => $event_data['description'],
					'post_excerpt' => $event_data['excerpt'],
					'post_status'  => 'publish',
					'post_type'    => 'twec_event',
				)
			);

			if ( $post_id && ! is_wp_error( $post_id ) ) {
				// Mark as test event.
				update_post_meta( $post_id, '_twec_is_test_event', '1' );

				// Set event dates.
				update_post_meta( $post_id, '_twec_event_start_date', $start_datetime );
				update_post_meta( $post_id, '_twec_event_end_date', $end_datetime );
				update_post_meta( $post_id, '_twec_event_start_time', $event_data['time'] );
				update_post_meta( $post_id, '_twec_event_end_time', $event_data['end_time'] );
				update_post_meta( $post_id, '_twec_all_day', '0' );

				++$created_count;
			}
		}

		if ( $created_count > 0 ) {
			/* translators: %d: Number of test events created */
			add_settings_error( 'twec_settings', 'twec_test_events_created', sprintf( esc_html__( 'Successfully created %d test events!', 'planit-event-manager' ), absint( $created_count ) ), 'updated' );
		} else {
			add_settings_error( 'twec_settings', 'twec_test_events_error', esc_html__( 'Failed to create test events. Please try again.', 'planit-event-manager' ), 'error' );
		}
	}

	/**
	 * Delete test events.
	 */
	private function delete_test_events() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
		}

		// Optimized: Use meta_key/meta_value instead of meta_query for single key lookup (faster).
		$test_events = get_posts(
			array(
				'post_type'      => 'twec_event',
				'posts_per_page' => -1,
				'post_status'    => 'any',
				'fields'         => 'ids', // Only need IDs for deletion.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for deleting test events efficiently. Optimized with fields => 'ids'.
				'meta_key'       => '_twec_is_test_event',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required for deleting test events efficiently. Optimized with fields => 'ids'.
				'meta_value'     => '1',
			)
		);

		$deleted_count = 0;
		foreach ( $test_events as $event ) {
			if ( wp_delete_post( $event->ID, true ) ) {
				++$deleted_count;
			}
		}

		if ( $deleted_count > 0 ) {
			/* translators: %d: Number of test events deleted */
			add_settings_error( 'twec_settings', 'twec_test_events_deleted', sprintf( esc_html__( 'Successfully deleted %d test events.', 'planit-event-manager' ), absint( $deleted_count ) ), 'updated' );
		} else {
			add_settings_error( 'twec_settings', 'twec_test_events_not_found', esc_html__( 'No test events found to delete.', 'planit-event-manager' ), 'info' );
		}
	}

	/**
	 * Get count of test events.
	 */
	public function get_test_events_count() {
		// Optimized: Use meta_key/meta_value instead of meta_query, fields => 'ids' for count.
		$test_events = get_posts(
			array(
				'post_type'      => 'twec_event',
				'posts_per_page' => -1,
				'post_status'    => 'any',
				'fields'         => 'ids', // Only need IDs for count, faster.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for counting test events efficiently. Optimized with fields => 'ids'.
				'meta_key'       => '_twec_is_test_event',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required for counting test events efficiently. Optimized with fields => 'ids'.
				'meta_value'     => '1',
			)
		);

		return count( $test_events );
	}

	/**
	 * Download CSV template file.
	 */
	public function download_csv_template() {
		// Check user capabilities.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'planit-event-manager' ) );
		}

		$filename = 'twec-import-template.csv';
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="' . esc_attr( $filename ) . '"' );

		$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen

		// Header row.
		fputcsv(
			$output,
			array(
				'title',
				'description',
				'excerpt',
				'start_date',
				'start_time',
				'end_date',
				'end_time',
				'all_day',
				'venue',
				'venue_address',
				'venue_city',
				'venue_state',
				'venue_zip',
				'venue_country',
				'organizer',
				'organizer_phone',
				'organizer_email',
				'categories',
				'tags',
				'status',
			)
		);

		// Sample row.
		fputcsv(
			$output,
			array(
				'Sample Event',
				'This is a sample event description',
				'Short excerpt',
				'2024-01-15',
				'10:00:00',
				'2024-01-15',
				'12:00:00',
				'no',
				'Sample Venue',
				'123 Main St',
				'City',
				'State',
				'12345',
				'Country',
				'Sample Organizer',
				'555-1234',
				'organizer@example.com',
				'Music,Concert',
				'free,outdoor',
				'publish',
			)
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct file download, WP_Filesystem not applicable
		fclose( $output );
		exit;
	}

	/**
	 * Display settings page.
	 */
	public function display_settings_page() {
		// Make instance available to template.
		global $twec_admin_instance;
		$twec_admin_instance = $this;

		require_once TWEC_PLUGIN_DIR . 'admin/partials/twec-admin-settings.php';
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Settings input.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		// 1. Add permission check using current_user_can('manage_options').
		if ( ! current_user_can( 'manage_options' ) ) {
			return get_option( 'twec_settings', array() ); // Return existing settings if no permission.
		}

		// 2. Add unique nonce check using check_admin_referer.
		// Note: WordPress Settings API handles nonce via settings_fields(), but explicit check for WordPress.org compliance.
		if ( ! check_admin_referer( 'twec_settings_group-options' ) ) {
			return get_option( 'twec_settings', array() ); // Return existing settings if nonce fails.
		}

		$sanitized = array();

		// 3. Ensure all input variables are unslashed and sanitized before use.
		// Note: WordPress Settings API automatically unslashes, but we ensure proper sanitization.
		if ( isset( $input['hide_past_events'] ) ) {
			$sanitized['hide_past_events'] = sanitize_text_field( wp_unslash( $input['hide_past_events'] ) );
		}

		if ( isset( $input['events_per_page'] ) ) {
			$sanitized['events_per_page'] = absint( wp_unslash( $input['events_per_page'] ) );
		}

		if ( isset( $input['google_maps_api_key'] ) ) {
			$sanitized['google_maps_api_key'] = sanitize_text_field( wp_unslash( $input['google_maps_api_key'] ) );
		}

		return $sanitized;
	}

	/**
	 * Display diagnostics page.
	 */
	public function display_diagnostics_page() {
		require_once TWEC_PLUGIN_DIR . 'admin/partials/twec-admin-diagnostics.php';
	}
}
