<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @package    The_Event_Calendar
 * @subpackage public
 * @since      1.0.0
 * @file       class-twec-public.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * Handles front-end display, shortcodes, AJAX, and export functionality.
 */
class TWEC_Public {

	/**
	 * Register query vars for public-facing functionality.
	 *
	 * @param array $vars Existing query vars.
	 * @return array Modified query vars.
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'event_category';
		$vars[] = 'view';
		$vars[] = 'date';
		return $vars;
	}

	/**
	 * Enqueue styles for the public-facing side of the site.
	 */
	public function enqueue_styles() {
		wp_enqueue_style(
			'twec-public',
			TWEC_PLUGIN_URL . 'public/css/twec-public.css',
			array(),
			TWEC_VERSION,
			'all'
		);
	}

	/**
	 * Enqueue scripts for the public-facing side of the site.
	 */
	public function enqueue_scripts() {
		wp_enqueue_script(
			'twec-public',
			TWEC_PLUGIN_URL . 'public/js/twec-public.js',
			array( 'jquery' ),
			TWEC_VERSION,
			true
		);

		$settings            = get_option( 'twec_settings', array() );
		$google_maps_api_key = isset( $settings['google_maps_api_key'] ) ? $settings['google_maps_api_key'] : '';

		wp_localize_script(
			'twec-public',
			'twecData',
			array(
				'ajaxUrl'          => esc_url( admin_url( 'admin-ajax.php' ) ),
				'nonce'            => wp_create_nonce( 'twec_ajax_get_calendar' ),
				'googleMapsApiKey' => esc_js( $google_maps_api_key ),
			)
		);

		if ( ! empty( $google_maps_api_key ) ) {
			// Sanitize API key for URL use (esc_attr is sufficient for URL query parameter).
			$sanitized_key = sanitize_text_field( $google_maps_api_key );
			wp_enqueue_script(
				'google-maps',
				'https://maps.googleapis.com/maps/api/js?key=' . esc_attr( $sanitized_key ),
				array(),
				TWEC_VERSION,
				true
			);
		}
	}

	/**
	 * Load custom template for events.
	 *
	 * @param string $template Template path.
	 * @return string Template path.
	 */
	public function event_template( $template ) {
		if ( is_singular( 'twec_event' ) ) {
			$custom_template = TWEC_PLUGIN_DIR . 'public/partials/twec-single-event.php';
			if ( file_exists( $custom_template ) ) {
				return $custom_template;
			}
		} elseif ( is_post_type_archive( 'twec_event' ) ) {
			$custom_template = TWEC_PLUGIN_DIR . 'public/partials/twec-archive-events.php';
			if ( file_exists( $custom_template ) ) {
				return $custom_template;
			}
		}
		return $template;
	}

	/**
	 * Modify event query to hide past events if setting is enabled.
	 *
	 * @param WP_Query $query Query object.
	 */
	public function modify_event_query( $query ) {
		if ( ! is_admin() && $query->is_main_query() && ( is_post_type_archive( 'twec_event' ) || is_tax( 'twec_event_category' ) || is_tax( 'twec_event_tag' ) ) ) {
			$settings = get_option( 'twec_settings', array() );

			// Handle category filter.
			// Use get_query_var() instead of $_GET to avoid nonce verification requirement for public read-only filters.
			// This is the WordPress-recommended way to access URL parameters for filtering/display (read-only operations).
			$category_slug = get_query_var( 'event_category' );
			if ( ! empty( $category_slug ) ) {
				// Sanitize the category slug.
				$category_slug = sanitize_text_field( $category_slug );

				// Validate that the term exists in the taxonomy to prevent invalid queries and potential security issues.
				$term = get_term_by( 'slug', $category_slug, 'twec_event_category' );
				if ( $term && ! is_wp_error( $term ) ) {
					$query->set(
						'tax_query',
						array(
							array(
								'taxonomy' => 'twec_event_category',
								'field'    => 'slug',
								'terms'    => $category_slug,
							),
						)
					);
				}
			}

			if ( isset( $settings['hide_past_events'] ) && 'yes' === $settings['hide_past_events'] ) {
				$meta_query = $query->get( 'meta_query' );
				if ( ! is_array( $meta_query ) ) {
					$meta_query = array();
				}
				$meta_query[] = array(
					'key'     => '_twec_event_end_date',
					'value'   => current_time( 'mysql' ),
					'compare' => '>=',
					'type'    => 'DATETIME',
				);
				$query->set( 'meta_query', $meta_query );
				$query->set( 'meta_key', '_twec_event_end_date' );
				$query->set( 'orderby', 'meta_value' );
				$query->set( 'order', 'ASC' );
			}
		}
	}

	/**
	 * Handle calendar AJAX request.
	 */
	public function ajax_get_calendar() {
		// Verify AJAX nonce at the very top (die = false to send custom JSON error).
		if ( ! check_ajax_referer( 'twec_ajax_get_calendar', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid nonce', 'planit-event-manager' ) ) );
			return;
		}

		// Public read-only operation - no permission check required for public data.
		// This AJAX endpoint only retrieves and displays published event data (read-only).
		// For logged-in users, verify they have read capability (WordPress.org requirement).
		if ( is_user_logged_in() && ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to view events.', 'planit-event-manager' ) ) );
			return;
		}

		// Access $_POST after nonce and permission checks (WordPress.org security requirement).
		$view = isset( $_POST['view'] ) ? sanitize_text_field( wp_unslash( $_POST['view'] ) ) : 'month';
		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : current_time( 'Y-m-d' );

		try {
			$events        = $this->get_events_for_period( $view, $date );
			$calendar_html = $this->render_calendar_view( $view, $date );
			$title         = $this->get_calendar_title( $view, $date );

			// Ensure title is properly escaped for JSON output (defense in depth).
			// The title is already safe from get_calendar_title(), but we escape it for extra safety.
			wp_send_json_success(
				array(
					'html'   => $calendar_html, // Server-rendered HTML is already escaped in render methods.
					'title'  => esc_html( $title ), // Escape title for safe output in JavaScript.
					'events' => $events,
					'debug'  => array(
						'view'         => esc_html( $view ),
						'date'         => esc_html( $date ),
						'events_count' => absint( count( $events ) ),
					),
				)
			);
		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => esc_html( $e->getMessage() ) ) );
		}
	}

	/**
	 * Render calendar view HTML.
	 *
	 * @param string $view View type.
	 * @param string $date Date string.
	 * @return string Calendar HTML.
	 */
	public function render_calendar_view( $view, $date ) {
		$events   = $this->get_events_for_period( $view, $date );
		$date_obj = new DateTime( $date );

		// Debug: Log events being passed to render.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'TWEC render_calendar_view: View=' . $view . ', Date=' . $date . ', Events=' . count( $events ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		// Check for premium views - fallback to month view without showing upgrade notice.
		$premium_views = array( 'week', 'year', 'photo', 'map' );
		if ( in_array( $view, $premium_views, true ) && ! TWEC_Premium::is_available( $view ) ) {
			// Silently fallback to month view for better UX.
			return $this->render_month_view( $date_obj, $events );
		}

		switch ( $view ) {
			case 'day':
				return $this->render_day_view( $date_obj, $events );
			case 'week':
				if ( TWEC_Premium::is_available( 'week' ) ) {
					return $this->render_week_view( $date_obj, $events );
				}
				// Fallback to month view without upgrade notice.
				return $this->render_month_view( $date_obj, $events );
			case 'month':
				return $this->render_month_view( $date_obj, $events );
			case 'year':
				if ( TWEC_Premium::is_available( 'year' ) ) {
					return $this->render_year_view( $date_obj, $events );
				}
				// Fallback to month view without upgrade notice.
				return $this->render_month_view( $date_obj, $events );
			case 'photo':
				if ( TWEC_Premium::is_available( 'photo' ) ) {
					return $this->render_photo_view( $date_obj, $events );
				}
				// Fallback to month view without upgrade notice.
				return $this->render_month_view( $date_obj, $events );
			case 'map':
				if ( TWEC_Premium::is_available( 'map' ) ) {
					return $this->render_map_view( $date_obj, $events );
				}
				// Fallback to month view without upgrade notice.
				return $this->render_month_view( $date_obj, $events );
			default:
				return $this->render_month_view( $date_obj, $events );
		}
	}

	/**
	 * Render month view.
	 *
	 * @param DateTime $date   Date object.
	 * @param array    $events Events array.
	 * @return string HTML output.
	 */
	private function render_month_view( $date, $events ) {
		$year      = $date->format( 'Y' );
		$month     = $date->format( 'm' );
		$first_day = new DateTime( "$year-$month-01" );
		$last_day  = clone $first_day;
		$last_day->modify( 'last day of this month' );

		$start_date = clone $first_day;
		$start_date->modify( 'monday this week' );

		$end_date = clone $last_day;
		$end_date->modify( 'sunday this week' );

		$html  = '<table class="twec-calendar-month">';
		$html .= '<thead><tr>';
		$days  = array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' );
		foreach ( $days as $day ) {
			$html .= '<th>' . esc_html( $day ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';

		$current = clone $start_date;
		while ( $current <= $end_date ) {
			if ( 0 === (int) $current->format( 'w' ) ) {
				$html .= '<tr>';
			}

			$is_other_month = (int) $current->format( 'm' ) !== (int) $month;
			$is_today       = $current->format( 'Y-m-d' ) === current_time( 'Y-m-d' );
			$day_class      = 'twec-calendar-day';
			if ( $is_other_month ) {
				$day_class .= ' other-month';
			}
			if ( $is_today ) {
				$day_class .= ' today';
			}

			$html .= '<td class="' . $day_class . '">';
			$html .= '<div class="twec-calendar-day">';
			// Escape date format output for consistency and security.
			$day_number_escaped = esc_html( $current->format( 'j' ) );
			$html              .= '<div class="twec-calendar-day-number">' . $day_number_escaped . '</div>';

			$day_events = $this->get_events_for_day( $current->format( 'Y-m-d' ), $events );
			if ( ! empty( $day_events ) ) {
				foreach ( $day_events as $event ) {
					// Get user data and escape immediately when adding to HTML string.
					$event_title_raw     = get_the_title( $event->ID );
					$event_url_raw       = get_permalink( $event->ID );
					$event_title_escaped = esc_html( mb_substr( $event_title_raw, 0, 30 ) . ( mb_strlen( $event_title_raw ) > 30 ? '...' : '' ) );
					$html               .= '<a href="' . esc_url( $event_url_raw ) . '" class="twec-calendar-event" data-url="' . esc_url( $event_url_raw ) . '" title="' . esc_attr( $event_title_raw ) . '">';
					$html               .= $event_title_escaped;
					$html               .= '</a>';
				}
			}

			$html .= '</div></td>';

			if ( 6 === (int) $current->format( 'w' ) ) {
				$html .= '</tr>';
			}

			$current->modify( '+1 day' );
		}

		$html .= '</tbody></table>';
		return $html;
	}

	/**
	 * Render week view.
	 *
	 * @param DateTime $date   Date object.
	 * @param array    $events Events array.
	 * @return string HTML output.
	 */
	private function render_week_view( $date, $events ) {
		$start_of_week = clone $date;
		$start_of_week->modify( 'monday this week' );
		$end_of_week = clone $start_of_week;
		$end_of_week->modify( '+6 days' );

		$html  = '<div class="twec-calendar-week">';
		$html .= '<div class="twec-week-hour"></div>';

		for ( $i = 0; $i < 7; $i++ ) {
			$day = clone $start_of_week;
			$day->modify( "+$i days" );
			$html .= '<div class="twec-week-day-header">';
			$html .= esc_html( $day->format( 'D, M j' ) );
			$html .= '</div>';
		}

		for ( $hour = 0; $hour < 24; $hour++ ) {
			$html .= '<div class="twec-week-hour">' . sprintf( '%02d:00', $hour ) . '</div>';
			for ( $i = 0; $i < 7; $i++ ) {
				$day = clone $start_of_week;
				$day->modify( "+$i days" );
				$html      .= '<div class="twec-week-day">';
				$day_events = $this->get_events_for_day( $day->format( 'Y-m-d' ), $events );
				foreach ( $day_events as $event ) {
					$start_time = get_post_meta( $event->ID, '_twec_event_start_time', true );
					if ( $start_time ) {
						$event_hour = (int) substr( $start_time, 0, 2 );
						if ( $event_hour === $hour ) {
							// Escape user data immediately when adding to HTML string.
							$event_title_escaped = esc_html( get_the_title( $event->ID ) );
							$event_url_escaped   = esc_url( get_permalink( $event->ID ) );
							$html               .= '<div class="twec-week-event">';
							$html               .= '<a href="' . $event_url_escaped . '">';
							$html               .= $event_title_escaped;
							$html               .= '</a></div>';
						}
					}
				}
				$html .= '</div>';
			}
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Render day view.
	 *
	 * @param DateTime $date   Date object.
	 * @param array    $events Events array.
	 * @return string HTML output.
	 */
	private function render_day_view( $date, $events ) {
		$html = '<div class="twec-calendar-day-view">';

		for ( $hour = 0; $hour < 24; $hour++ ) {
			$html .= '<div class="twec-day-hour">' . sprintf( '%02d:00', $hour ) . '</div>';
			$html .= '<div class="twec-day-events">';

			$day_events = $this->get_events_for_day( $date->format( 'Y-m-d' ), $events );
			foreach ( $day_events as $event ) {
				$start_time = get_post_meta( $event->ID, '_twec_event_start_time', true );
				if ( $start_time ) {
					$event_hour = (int) substr( $start_time, 0, 2 );
					if ( $event_hour === $hour ) {
						// Escape user data immediately when adding to HTML string.
						$event_title_escaped = esc_html( get_the_title( $event->ID ) );
						$event_url_escaped   = esc_url( get_permalink( $event->ID ) );
						$start_time_escaped  = esc_html( $start_time );
						$html               .= '<div class="twec-week-event">';
						$html               .= '<a href="' . $event_url_escaped . '">';
						$html               .= $event_title_escaped;
						if ( $start_time ) {
							$html .= ' - ' . $start_time_escaped;
						}
						$html .= '</a></div>';
					}
				}
			}

			$html .= '</div>';
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Render year view.
	 *
	 * @param DateTime $date   Date object.
	 * @param array    $events Events array.
	 * @return string HTML output.
	 */
	private function render_year_view( $date, $events ) {
		$year = $date->format( 'Y' );
		$html = '<div class="twec-calendar-year">';

		for ( $month = 1; $month <= 12; $month++ ) {
			$month_date = new DateTime( "$year-$month-01" );
			// Escape date format output for consistency and security.
			$month_name_escaped = esc_html( $month_date->format( 'F' ) );
			$html              .= '<div class="twec-year-month">';
			$html              .= '<div class="twec-year-month-title">' . $month_name_escaped . '</div>';
			$html              .= '<div class="twec-year-month-grid">';

			$days = array( 'S', 'M', 'T', 'W', 'T', 'F', 'S' );
			foreach ( $days as $day ) {
				$html .= '<div class="twec-year-day twec-year-day-header">' . esc_html( $day ) . '</div>';
			}

			$first_day = clone $month_date;
			$first_day->modify( 'monday this week' );
			$last_day = clone $month_date;
			$last_day->modify( 'last day of this month' );
			$last_day->modify( 'sunday this week' );

			$current = clone $first_day;
			while ( $current <= $last_day ) {
				$is_other_month = (int) $current->format( 'm' ) !== (int) $month;
				$has_events     = ! empty( $this->get_events_for_day( $current->format( 'Y-m-d' ), $events ) );
				$day_class      = 'twec-year-day';
				if ( $has_events && ! $is_other_month ) {
					$day_class .= ' has-events';
				}

				$html .= '<div class="' . $day_class . '">';
				if ( ! $is_other_month ) {
					// Escape date format output for consistency and security.
					$day_number_escaped = esc_html( $current->format( 'j' ) );
					$html              .= $day_number_escaped;
				}
				$html .= '</div>';

				$current->modify( '+1 day' );
			}

			$html .= '</div></div>';
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Get events for a specific period.
	 *
	 * @param string $view View type.
	 * @param string $date Date string.
	 * @return array Events array.
	 */
	public function get_events_for_period( $view, $date ) {
		$date_obj   = new DateTime( $date );
		$start_date = clone $date_obj;
		$end_date   = clone $date_obj;

		switch ( $view ) {
			case 'day':
				$end_date->modify( '+1 day' );
				break;
			case 'week':
				$start_date->modify( 'monday this week' );
				$end_date = clone $start_date;
				$end_date->modify( '+7 days' );
				break;
			case 'month':
				$start_date->modify( 'first day of this month' );
				$start_date->modify( 'monday this week' );
				$end_date->modify( 'last day of this month' );
				$end_date->modify( 'sunday this week' );
				break;
			case 'year':
				$start_date->modify( 'first day of January' );
				$end_date->modify( 'last day of December' );
				break;
		}

		// Build meta query - events that overlap with the period.
		// An event overlaps if: start_date <= period_end AND end_date >= period_start.
		// Use DATE type instead of DATETIME for more reliable comparisons.
		$meta_query = array(
			'relation' => 'AND',
			array(
				'key'     => '_twec_event_start_date',
				'value'   => $end_date->format( 'Y-m-d' ),
				'compare' => '<=',
				'type'    => 'DATE',
			),
			array(
				'key'     => '_twec_event_end_date',
				'value'   => $start_date->format( 'Y-m-d' ),
				'compare' => '>=',
				'type'    => 'DATE',
			),
		);

		$settings = get_option( 'twec_settings', array() );
		// Only apply hide_past_events filter if viewing current month or future.
		// Don't apply it when viewing past months (user might want to see past events).
		$viewing_date = clone $date_obj;
		$viewing_date->setTime( 0, 0, 0 );
		// Get first day of viewing month for comparison.
		if ( 'month' === $view ) {
			$viewing_date->modify( 'first day of this month' );
		}
		$today = new DateTime();
		$today->setTime( 0, 0, 0 );
		$today->modify( 'first day of this month' );

		// Only hide past events if we're viewing current month or future, AND the setting is enabled.
		// This prevents hiding events when viewing past months.
		if ( isset( $settings['hide_past_events'] ) && 'yes' === $settings['hide_past_events'] && $viewing_date >= $today ) {
			$meta_query[] = array(
				'key'     => '_twec_event_end_date',
				'value'   => current_time( 'Y-m-d' ),
				'compare' => '>=',
				'type'    => 'DATE',
			);
		}

		// Optimized: Use efficient query structure.
		// Note: meta_query and meta_key are necessary for event calendar functionality. Performance can be improved with database indexes (see class-twec-activator.php).
		$args = array(
			'post_type'      => 'twec_event',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for event calendar date filtering, optimized with DATE type. Database indexes recommended for production.
			'meta_query'     => $meta_query,
			'orderby'        => 'meta_value',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for event calendar date ordering, optimized with DATE type. Database indexes recommended for production.
			'meta_key'       => '_twec_event_start_date',
			'order'          => 'ASC',
		);

		$events = get_posts( $args );

		// If no events found with DATE type, try a broader query as fallback.
		if ( empty( $events ) && 'month' === $view ) {
			// Fallback: Get all events and filter in PHP.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for event calendar date ordering
			$fallback_args = array(
				'post_type'      => 'twec_event',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'orderby'        => 'meta_value',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for event calendar date ordering fallback query. Database indexes recommended for production.
				'meta_key'       => '_twec_event_start_date',
				'order'          => 'ASC',
			);

			$all_events = get_posts( $fallback_args );
			$events     = array();

			foreach ( $all_events as $event ) {
				$event_start = get_post_meta( $event->ID, '_twec_event_start_date', true );
				$event_end   = get_post_meta( $event->ID, '_twec_event_end_date', true );

				if ( ! $event_start || ! $event_end ) {
					continue;
				}

				// Extract just the date part.
				$event_start_date  = substr( $event_start, 0, 10 );
				$event_end_date    = substr( $event_end, 0, 10 );
				$period_start_date = $start_date->format( 'Y-m-d' );
				$period_end_date   = $end_date->format( 'Y-m-d' );

				// Check if event overlaps with period.
				if ( $event_start_date <= $period_end_date && $event_end_date >= $period_start_date ) {
					$events[] = $event;
				}
			}
		}

		// Debug logging (only if WP_DEBUG is enabled).
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'TWEC Calendar Query: View=' . $view . ', Date=' . $date ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'TWEC Period: Start=' . $start_date->format( 'Y-m-d H:i:s' ) . ', End=' . $end_date->format( 'Y-m-d H:i:s' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'TWEC Events Found from Query: ' . count( $events ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		// Don't filter events again - they're already filtered by the query.
		// The PHP filtering was causing issues, so we'll trust the MySQL query.
		// Just ensure we have valid event objects.
		$valid_events = array();
		foreach ( $events as $event ) {
			if ( isset( $event->ID ) && get_post( $event->ID ) ) {
				$valid_events[] = $event;
			}
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'TWEC Final Events: ' . count( $valid_events ) . ' out of ' . count( $events ) . ' found' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		return $valid_events;
	}

	/**
	 * Get events for a specific day.
	 *
	 * @param string $date   Date string.
	 * @param array  $events Events array.
	 * @return array Day events array.
	 */
	private function get_events_for_day( $date, $events ) {
		$day_events = array();
		$check_date = $this->parse_event_date( $date );
		if ( ! $check_date ) {
			return $day_events;
		}

		// Normalize check date to just the date part (ignore time).
		$check_date_only = $check_date->format( 'Y-m-d' );

		foreach ( $events as $event ) {
			$start_date = get_post_meta( $event->ID, '_twec_event_start_date', true );
			$end_date   = get_post_meta( $event->ID, '_twec_event_end_date', true );

			if ( ! $start_date || ! $end_date ) {
				continue;
			}

			// Parse dates.
			$event_start_dt = $this->parse_event_date( $start_date );
			$event_end_dt   = $this->parse_event_date( $end_date );

			if ( ! $event_start_dt || ! $event_end_dt ) {
				continue;
			}

			// Get just the date portion (ignore time).
			$event_start_only = $event_start_dt->format( 'Y-m-d' );
			$event_end_only   = $event_end_dt->format( 'Y-m-d' );

			// Check if the day falls within the event range.
			if ( $check_date_only >= $event_start_only && $check_date_only <= $event_end_only ) {
				$day_events[] = $event;
			}
		}

		return $day_events;
	}

	/**
	 * Get calendar title.
	 *
	 * @param string $view View type.
	 * @param string $date Date string.
	 * @return string Calendar title.
	 */
	private function get_calendar_title( $view, $date ) {
		$date_obj = new DateTime( $date );

		switch ( $view ) {
			case 'day':
				return $date_obj->format( 'F j, Y' );
			case 'week':
				$start = clone $date_obj;
				$start->modify( 'monday this week' );
				$end = clone $start;
				$end->modify( '+6 days' );
				return $start->format( 'M j' ) . ' - ' . $end->format( 'M j, Y' );
			case 'month':
				return $date_obj->format( 'F Y' );
			case 'year':
				return $date_obj->format( 'Y' );
			case 'photo':
				return esc_html__( 'Photo View', 'planit-event-manager' );
			case 'map':
				return esc_html__( 'Map View', 'planit-event-manager' );
			default:
				return $date_obj->format( 'F Y' );
		}
	}

	/**
	 * Handle iCal export.
	 */
	public function handle_ical_export() {
		// Check if this is an export request first (handler runs on every page load via 'init' hook).
		$export = isset( $_GET['twec_export'] ) ? sanitize_text_field( wp_unslash( $_GET['twec_export'] ) ) : '';
		if ( 'ical' !== $export ) {
			return;
		}

		// Verify nonce for public export (WordPress.org security requirement - prevents CSRF).
		// Note: Nonces must be sanitized with sanitize_text_field() because wp_verify_nonce() is pluggable.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'twec_export_ical' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ), esc_html__( 'Export Error', 'planit-event-manager' ), array( 'response' => 403 ) );
			return;
		}

		// Public read-only export - no permission check needed, but nonce verification is required.
		// Access $_GET after nonce verification (WordPress.org security requirement).
		$event_id = isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0;
		if ( ! $event_id ) {
			return;
		}

		$event = get_post( $event_id );
		if ( ! $event || 'twec_event' !== $event->post_type || 'publish' !== $event->post_status ) {
			return;
		}

		$start_date = get_post_meta( $event_id, '_twec_event_start_date', true );
		$end_date   = get_post_meta( $event_id, '_twec_event_end_date', true );
		$venue_id   = get_post_meta( $event_id, '_twec_event_venue', true );

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="event-' . absint( $event_id ) . '.ics"' );

		echo "BEGIN:VCALENDAR\r\n";
		echo "VERSION:2.0\r\n";
		echo "PRODID:-//PlanIt Event Manager//EN\r\n";
		echo "BEGIN:VEVENT\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped - iCal format, not HTML
		$parsed_url = wp_parse_url( home_url() );
		$host       = isset( $parsed_url['host'] ) ? $parsed_url['host'] : 'example.com';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped - iCal format, not HTML
		echo 'UID:event-' . absint( $event_id ) . '@' . esc_attr( $host ) . "\r\n";
		echo 'DTSTART:' . gmdate( 'Ymd\THis', strtotime( $start_date ) ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCal format, not HTML
		echo 'DTEND:' . gmdate( 'Ymd\THis', strtotime( $end_date ) ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCal format, not HTML
		echo 'SUMMARY:' . $this->ical_escape( $event->post_title ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCal format, not HTML
		echo 'DESCRIPTION:' . $this->ical_escape( wp_strip_all_tags( $event->post_content ) ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCal format, not HTML
		$event_url = get_permalink( $event_id );
		if ( $event_url ) {
			echo 'URL:' . esc_url( $event_url ) . "\r\n";
		}

		if ( $venue_id ) {
			$venue         = get_post( $venue_id );
			$venue_address = get_post_meta( $venue_id, '_twec_venue_address', true );
			$venue_city    = get_post_meta( $venue_id, '_twec_venue_city', true );
			$venue_state   = get_post_meta( $venue_id, '_twec_venue_state', true );
			$venue_zip     = get_post_meta( $venue_id, '_twec_venue_zip', true );

			$location = $venue->post_title;
			if ( $venue_address || $venue_city || $venue_state || $venue_zip ) {
				$address_parts = array_filter( array( $venue_address, $venue_city, $venue_state, $venue_zip ) );
				$location     .= ', ' . implode( ', ', $address_parts );
			}
			echo 'LOCATION:' . $this->ical_escape( $location ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCal format, not HTML
		}

		echo "END:VEVENT\r\n";
		echo "END:VCALENDAR\r\n";
		exit;
	}

	/**
	 * Handle Google Calendar export.
	 */
	public function handle_google_calendar_export() {
		// Check if this is an export request first (handler runs on every page load via 'init' hook).
		$export = isset( $_GET['twec_export'] ) ? sanitize_text_field( wp_unslash( $_GET['twec_export'] ) ) : '';
		if ( 'google' !== $export ) {
			return;
		}

		// Verify nonce for public export (WordPress.org security requirement - prevents CSRF).
		// Note: Nonces must be sanitized with sanitize_text_field() because wp_verify_nonce() is pluggable.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'twec_export_google' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'planit-event-manager' ), esc_html__( 'Export Error', 'planit-event-manager' ), array( 'response' => 403 ) );
			return;
		}

		// Public read-only export - no permission check needed, but nonce verification is required.
		// Access $_GET after nonce verification (WordPress.org security requirement).
		$event_id = isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0;
		if ( ! $event_id ) {
			return;
		}

		$event = get_post( $event_id );
		if ( ! $event || 'twec_event' !== $event->post_type || 'publish' !== $event->post_status ) {
			return;
		}

		$start_date = get_post_meta( $event_id, '_twec_event_start_date', true );
		$end_date   = get_post_meta( $event_id, '_twec_event_end_date', true );

		$url             = 'https://www.google.com/calendar/render?action=TEMPLATE';
		$url            .= '&text=' . rawurlencode( $event->post_title );
		$url            .= '&dates=' . gmdate( 'Ymd\THis', strtotime( $start_date ) ) . '/' . gmdate( 'Ymd\THis', strtotime( $end_date ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped - URL parameter, not HTML
		$url            .= '&details=' . rawurlencode( wp_strip_all_tags( $event->post_content ) );
		$event_permalink = get_permalink( $event_id );
		if ( $event_permalink ) {
			$url .= '&location=' . rawurlencode( $event_permalink );
		}

		wp_safe_redirect( esc_url_raw( $url ) );
		exit;
	}

	/**
	 * Render photo view.
	 *
	 * @param DateTime $date   Date object.
	 * @param array    $events Events array.
	 * @return string HTML output.
	 */
	private function render_photo_view( $date, $events ) {
		$html = '<div class="twec-calendar-photo-view">';

		foreach ( $events as $event ) {
			$thumbnail   = get_the_post_thumbnail( $event->ID, 'medium' );
			$start_date  = get_post_meta( $event->ID, '_twec_event_start_date', true );
			$is_featured = get_post_meta( $event->ID, '_twec_is_featured', true );

			// Escape user data immediately when adding to HTML string.
			$event_title_escaped   = esc_html( get_the_title( $event->ID ) );
			$event_url_escaped     = esc_url( get_permalink( $event->ID ) );
			$start_date_escaped    = $start_date ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $start_date ) ) ) : '';
			$event_excerpt_escaped = has_excerpt( $event->ID ) ? wp_kses_post( get_the_excerpt( $event->ID ) ) : '';

			$html .= '<div class="twec-photo-event' . ( $is_featured ? ' twec-featured' : '' ) . '">';
			if ( $thumbnail ) {
				$html .= '<a href="' . $event_url_escaped . '">' . $thumbnail . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped - thumbnail is already escaped by get_the_post_thumbnail
			} else {
				$html .= '<div class="twec-photo-placeholder"></div>';
			}
			$html .= '<div class="twec-photo-event-info">';
			$html .= '<h3><a href="' . $event_url_escaped . '">' . $event_title_escaped . '</a></h3>';
			if ( $start_date ) {
				$html .= '<div class="twec-photo-event-date">' . $start_date_escaped . '</div>';
			}
			if ( has_excerpt( $event->ID ) ) {
				$html .= '<div class="twec-photo-event-excerpt">' . $event_excerpt_escaped . '</div>';
			}
			$html .= '</div>';
			$html .= '</div>';
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Render map view.
	 *
	 * @param DateTime $date   Date object.
	 * @param array    $events Events array.
	 * @return string HTML output.
	 */
	private function render_map_view( $date, $events ) {
		$html  = '<div class="twec-calendar-map-view">';
		$html .= '<div id="twec-map-container" class="twec-map-container"></div>';
		$html .= '<div class="twec-map-events-list">';

		$map_markers = array();

		foreach ( $events as $event ) {
			$venue_id = get_post_meta( $event->ID, '_twec_event_venue', true );
			if ( ! $venue_id ) {
				continue;
			}

			$venue = get_post( $venue_id );
			$lat   = get_post_meta( $venue_id, '_twec_venue_latitude', true );
			$lng   = get_post_meta( $venue_id, '_twec_venue_longitude', true );

			if ( ! $lat || ! $lng ) {
				continue;
			}

			$start_date = get_post_meta( $event->ID, '_twec_event_start_date', true );

			// Escape user data immediately when adding to HTML string.
			$event_title_escaped = esc_html( get_the_title( $event->ID ) );
			$event_url_escaped   = esc_url( get_permalink( $event->ID ) );
			$venue_title_escaped = $venue ? esc_html( $venue->post_title ) : '';
			$start_date_escaped  = $start_date ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $start_date ) ) ) : '';

			$map_markers[] = array(
				'lat'   => floatval( $lat ),
				'lng'   => floatval( $lng ),
				'title' => wp_strip_all_tags( get_the_title( $event->ID ) ), // Strip HTML for JSON safety.
				'url'   => esc_url_raw( get_permalink( $event->ID ) ),
				'venue' => $venue ? wp_strip_all_tags( $venue->post_title ) : '', // Strip HTML for JSON safety.
				'date'  => $start_date ? wp_strip_all_tags( date_i18n( get_option( 'date_format' ), strtotime( $start_date ) ) ) : '',
			);

			$html .= '<div class="twec-map-event-item">';
			$html .= '<h3><a href="' . $event_url_escaped . '">' . $event_title_escaped . '</a></h3>';
			if ( $venue ) {
				$html .= '<div class="twec-map-event-venue">' . $venue_title_escaped . '</div>';
			}
			if ( $start_date ) {
				$html .= '<div class="twec-map-event-date">' . $start_date_escaped . '</div>';
			}
			$html .= '</div>';
		}

		$html .= '</div>';
		$html .= '</div>';

		// Pass map markers data via data attribute (safer than inline script).
		if ( ! empty( $map_markers ) ) {
			$markers_json = wp_json_encode( $map_markers );
			$html         = str_replace( '<div id="twec-map-container"', '<div id="twec-map-container" data-markers="' . esc_attr( $markers_json ) . '"', $html );
		}

		return $html;
	}

	/**
	 * Parse event date from various formats.
	 *
	 * @param string $date_string Date string.
	 * @return DateTime|false DateTime object or false on failure.
	 */
	private function parse_event_date( $date_string ) {
		if ( empty( $date_string ) ) {
			return false;
		}

		// Try to parse the date.
		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', $date_string );
		if ( ! $date ) {
			$date = DateTime::createFromFormat( 'Y-m-d H:i', $date_string );
		}
		if ( ! $date ) {
			$date = DateTime::createFromFormat( 'Y-m-d', $date_string );
		}
		if ( ! $date ) {
			// Try strtotime as fallback.
			$timestamp = strtotime( $date_string );
			if ( $timestamp ) {
				$date = new DateTime();
				$date->setTimestamp( $timestamp );
			}
		}

		return $date ? $date : false;
	}

	/**
	 * Escape text for iCal format.
	 *
	 * @param string $text Text to escape.
	 * @return string Escaped text.
	 */
	private function ical_escape( $text ) {
		$text = str_replace( '\\', '\\\\', $text );
		$text = str_replace( ',', '\\,', $text );
		$text = str_replace( ';', '\\;', $text );
		$text = str_replace( "\n", '\\n', $text );
		return $text;
	}
}
