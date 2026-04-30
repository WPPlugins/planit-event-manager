<?php
/**
 * Shortcodes functionality.
 *
 * @package    The_Event_Calendar
 * @subpackage includes
 * @since      1.0.0
 * @file       class-twec-shortcodes.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcodes functionality.
 *
 * Handles registration and rendering of plugin shortcodes.
 */
class TWEC_Shortcodes {

	/**
	 * Strip typographic quotes and trim, for shortcode values pasted from documents.
	 *
	 * @param mixed $v Attribute value.
	 * @return string
	 */
	private static function sanitize_shortcode_text( $v ) {
		$s = is_scalar( $v ) ? (string) $v : '';
		$s = str_replace( array( '“', '”', '‘', '’' ), array( '', '', '', '' ), $s );
		return trim( $s );
	}

	/**
	 * Initialize shortcodes.
	 */
	public function __construct() {
		// Run before do_blocks (9) and do_shortcode (11) so typographic quotes in the stored shortcode are fixed.
		add_filter( 'the_content', array( $this, 'normalize_shortcode_ascii_quotes' ), 7 );
		add_filter( 'widget_text', array( $this, 'normalize_shortcode_ascii_quotes' ), 7 );
		add_shortcode( 'twec_calendar', array( $this, 'calendar_shortcode' ) );
		add_shortcode( 'twec_list', array( $this, 'list_shortcode' ) );
	}

	/**
	 * Replace Unicode “smart” / typographic quote marks inside PlanIt shortcodes with ASCII so WordPress can parse attributes.
	 *
	 * Pasted content like per_page=”10″ (U+201C, U+201D, primes) is otherwise ignored by the shortcode attribute parser.
	 *
	 * @param string $html Post or widget text.
	 * @return string
	 */
	public function normalize_shortcode_ascii_quotes( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === strpos( $html, 'twec_' ) ) {
			return $html;
		}
		$from = array( '“', '”', '„', '‟', '«', '»', '‘', '’', '‚', '‛', '′', '″', '‴' );
		$to_d = array( '"', '"', '"', '"', '"', '"', "'", "'", "'", "'", "'", '"', '"', '"' );
		foreach ( array( 'twec_list', 'twec_calendar' ) as $tag ) {
			$pattern = '/\[' . preg_quote( $tag, '/' ) . '\b[^\]]*\]/u';
			$html    = (string) preg_replace_callback(
				$pattern,
				static function ( $m ) use ( $from, $to_d ) {
					return str_replace( $from, $to_d, $m[0] );
				},
				$html
			);
		}
		return $html;
	}

	/**
	 * Calendar shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Shortcode output.
	 */
	public function calendar_shortcode( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts(
			array(
				'view'          => 'month',
				'category'      => '',
				'tag'           => '',
				'interactivity' => '',
				'tickets'       => '',
			),
			$atts,
			'twec_calendar'
		);

		$atts['view'] = self::sanitize_shortcode_text( isset( $atts['view'] ) ? $atts['view'] : 'month' );
		if ( '' === $atts['view'] ) {
			$atts['view'] = 'month';
		}

		$ticket_cta = false;
		if ( class_exists( 'TWEC_WooCommerce', false ) ) {
			$ticket_cta = TWEC_WooCommerce::resolve_show_ticket_cta( isset( $atts['tickets'] ) ? (string) $atts['tickets'] : '', 'calendar' );
		}
		$GLOBALS['twec_calendar_show_ticket_ctas'] = (bool) $ticket_cta;

		if ( class_exists( 'TWEC_Public', false ) ) {
			TWEC_Public::enqueue_quick_add_for_calendar();
		}

		ob_start();
		include PLANIT_EVENT_MANAGER_DIR . 'public/partials/twec-calendar.php';
		$html = (string) ob_get_clean();
		unset( $GLOBALS['twec_calendar_show_ticket_ctas'] );

		return $html;
	}

	/**
	 * List shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Shortcode output.
	 */
	public function list_shortcode( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts(
			array(
				'per_page'    => 10,
				'category'    => '',
				'tag'         => '',
				'past_events' => 'hide',
				'tickets'     => '',
			),
			$atts,
			'twec_list'
		);

		$per_page = self::sanitize_shortcode_text( $atts['per_page'] );
		$per_page = max( 1, absint( '' !== $per_page ? $per_page : 10 ) );
		$category = self::sanitize_shortcode_text( $atts['category'] );
		$tag      = self::sanitize_shortcode_text( $atts['tag'] );
		$past_raw = self::sanitize_shortcode_text( (string) $atts['past_events'] );
		$past_l   = strtolower( $past_raw );
		if ( '' === $past_l ) {
			$past_l = 'hide';
		}
		// Upcoming only: explicit hide/upcoming/0/false (case- and typographic-quote-insensitive). Show past: show, all, yes, 1, true, include. Unknown strings keep legacy behavior (no date filter = show all).
		$show_past = in_array( $past_l, array( 'show', 'all', 'yes', '1', 'true', 'include' ), true );
		$hide_past = ! $show_past && ( 0 === strcasecmp( 'hide', $past_l ) || 0 === strcasecmp( 'upcoming', $past_l ) || in_array( $past_l, array( '0', 'no', 'false' ), true ) );

		$paged = get_query_var( 'paged' ) ? get_query_var( 'paged' ) : 1;

		$args = array(
			'post_type'      => 'twec_event',
			'posts_per_page' => $per_page,
			'paged'          => $paged,
			'orderby'        => 'meta_value',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for event calendar date ordering, optimized with DATE type. Database indexes recommended for production.
			'meta_key'       => '_twec_event_start_date',
			'order'          => 'ASC',
		);

		if ( ! empty( $category ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'twec_event_category',
				'field'    => 'slug',
				'terms'    => $category,
			);
		}

		if ( ! empty( $tag ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'twec_event_tag',
				'field'    => 'slug',
				'terms'    => $tag,
			);
		}

		if ( $hide_past ) {
			// Optimized: Use DATE type instead of DATETIME for better performance.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for event calendar date filtering, optimized with DATE type
			$args['meta_query'][] = array(
				'key'     => '_twec_event_end_date',
				'value'   => current_time( 'Y-m-d' ), // Use date-only format for DATE type.
				'compare' => '>=',
				'type'    => 'DATE', // DATE type is faster than DATETIME for date-only comparisons.
			);
		}

		$events_query = new WP_Query( $args );
		$paged        = get_query_var( 'paged' ) ? get_query_var( 'paged' ) : 1;

		$twec_list_show_ticket_ctas = false;
		if ( class_exists( 'TWEC_WooCommerce', false ) ) {
			$twec_list_show_ticket_ctas = TWEC_WooCommerce::resolve_show_ticket_cta( isset( $atts['tickets'] ) ? (string) $atts['tickets'] : '', 'list' );
		}

		ob_start();
		include PLANIT_EVENT_MANAGER_DIR . 'public/partials/twec-list.php';
		$output = ob_get_clean();
		wp_reset_postdata();

		return $output;
	}
}

// TWEC_Shortcodes is initialized by TWEC class.
