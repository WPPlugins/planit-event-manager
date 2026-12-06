<?php
/**
 * XML event sitemap for Google, Bing, and WordPress core sitemaps.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves event URLs as sitemaps.org XML (standalone + WP Sitemaps provider).
 */
class TWEC_Xml_Sitemap {

	/**
	 * Rewrite / query var version (bump to flush rules).
	 */
	const REWRITE_VERSION = 2;

	/**
	 * @var bool
	 */
	private static $booted = false;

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

		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ), 5 );
		add_action( 'init', array( __CLASS__, 'flush_rewrite_rules_if_needed' ), 999 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_filter( 'request', array( __CLASS__, 'map_sitemap_request' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_output_xml_sitemap' ) );
		add_action( 'wp_sitemaps_init', array( __CLASS__, 'register_sitemap_provider' ) );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'remove_events_from_posts_sitemap' ) );
		add_action( 'save_post_twec_event', array( __CLASS__, 'bump_cache_version' ) );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_bump_cache_on_delete' ) );
		add_action( 'trashed_post', array( __CLASS__, 'maybe_bump_cache_on_delete' ) );

		self::maybe_schedule_rewrite_flush();
	}

	/**
	 * Whether the XML event sitemap is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( 'twec_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$enabled = isset( $settings['event_xml_sitemap'] ) ? (string) $settings['event_xml_sitemap'] : 'yes';

		/**
		 * Filter whether PlanIt outputs an XML event sitemap.
		 *
		 * @param bool $enabled Default from Events → Settings.
		 */
		return (bool) apply_filters( 'twec_event_xml_sitemap_enabled', 'yes' === $enabled );
	}

	/**
	 * Whether past events should be excluded from the XML sitemap.
	 *
	 * @return bool
	 */
	public static function should_hide_past_events() {
		$settings = get_option( 'twec_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$mode = isset( $settings['event_xml_sitemap_past_events'] ) ? (string) $settings['event_xml_sitemap_past_events'] : 'default';
		if ( 'show' === $mode ) {
			$hide = false;
		} elseif ( 'hide' === $mode ) {
			$hide = true;
		} else {
			$hide = isset( $settings['hide_past_events'] ) && 'yes' === (string) $settings['hide_past_events'];
		}

		/**
		 * Filter whether past events are omitted from the XML sitemap.
		 *
		 * @param bool $hide Past events hidden when true.
		 */
		return (bool) apply_filters( 'twec_event_xml_sitemap_hide_past_events', $hide );
	}

	/**
	 * Public standalone sitemap URL (page 1).
	 *
	 * @return string
	 */
	public static function get_standalone_url() {
		return self::get_standalone_url_for_page( 1 );
	}

	/**
	 * Public standalone sitemap URL for a page number.
	 *
	 * @param int $page Page number.
	 * @return string
	 */
	public static function get_standalone_url_for_page( $page ) {
		$page = max( 1, (int) $page );
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'twec_events_sitemap', $page, home_url( '/' ) );
		}
		if ( 1 === $page ) {
			return home_url( '/twec-events-sitemap.xml' );
		}
		return home_url( '/twec-events-sitemap-' . $page . '.xml' );
	}

	/**
	 * WordPress core sitemap URL when sitemaps are enabled.
	 *
	 * @return string
	 */
	public static function get_wp_sitemap_url() {
		if ( ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return '';
		}
		return home_url( '/wp-sitemap-twec-events-1.xml' );
	}

	/**
	 * Best URL to submit to Google Search Console / Bing Webmaster Tools.
	 *
	 * @return string
	 */
	public static function get_submission_url() {
		return self::get_standalone_url();
	}

	/**
	 * @return bool
	 */
	public static function wp_sitemaps_active() {
		if ( ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return false;
		}
		return (bool) apply_filters( 'wp_sitemaps_enabled', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress filter; applied, not declared.
	}

	/**
	 * @return int
	 */
	public static function get_max_urls_per_page() {
		if ( function_exists( 'wp_sitemaps_get_max_urls' ) ) {
			return (int) wp_sitemaps_get_max_urls( 'post' );
		}
		return 2000;
	}

	/**
	 * @return int
	 */
	public static function get_max_num_pages() {
		$entries = self::get_all_entries();
		$total   = count( $entries );
		$per     = self::get_max_urls_per_page();
		return max( 1, (int) ceil( $total / $per ) );
	}

	/**
	 * URL entries for a sitemap page.
	 *
	 * @param int $page Page number.
	 * @return array<int, array<string, string>>
	 */
	public static function get_url_list( $page ) {
		$page     = max( 1, (int) $page );
		$entries  = self::get_all_entries();
		$per_page = self::get_max_urls_per_page();
		$offset   = ( $page - 1 ) * $per_page;
		$slice    = array_slice( $entries, $offset, $per_page );

		/**
		 * Filter XML sitemap entries for a page.
		 *
		 * @param array<int, array<string, string>> $slice URL entries.
		 * @param int                                $page  Page number.
		 */
		return (array) apply_filters( 'twec_event_xml_sitemap_url_list', $slice, $page );
	}

	/**
	 * Register rewrite rules for standalone XML.
	 *
	 * @return void
	 */
	public static function register_rewrite_rules() {
		add_rewrite_rule( '^twec-events-sitemap\.xml$', 'index.php?twec_events_sitemap=1', 'top' );
		add_rewrite_rule( '^twec-events-sitemap-([0-9]+)\.xml$', 'index.php?twec_events_sitemap=$matches[1]', 'top' );
	}

	/**
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public static function register_query_vars( $vars ) {
		$vars[] = 'twec_events_sitemap';
		return $vars;
	}

	/**
	 * Map pretty sitemap paths to the query var when rewrite rules are stale/missing.
	 *
	 * @param array<string, mixed> $query_vars Main query vars.
	 * @return array<string, mixed>
	 */
	public static function map_sitemap_request( $query_vars ) {
		if ( ! is_array( $query_vars ) ) {
			return $query_vars;
		}
		if ( isset( $query_vars['twec_events_sitemap'] ) && '' !== (string) $query_vars['twec_events_sitemap'] ) {
			return $query_vars;
		}
		$page = self::parse_sitemap_page_from_request();
		if ( $page > 0 ) {
			$query_vars['twec_events_sitemap'] = (string) $page;
		}
		return $query_vars;
	}

	/**
	 * Flush rewrite rules after activation or when the sitemap rewrite version changes.
	 *
	 * @return void
	 */
	public static function flush_rewrite_rules_if_needed() {
		if ( ! get_transient( 'twec_flush_rewrite_rules' ) ) {
			return;
		}
		flush_rewrite_rules( false );
		delete_transient( 'twec_flush_rewrite_rules' );
	}

	/**
	 * Output standalone XML when the rewrite endpoint is requested.
	 *
	 * @return void
	 */
	public static function maybe_output_xml_sitemap() {
		if ( ! self::is_enabled() ) {
			return;
		}

		$page = self::resolve_requested_sitemap_page();
		if ( $page <= 0 ) {
			return;
		}

		if ( $page > self::get_max_num_pages() ) {
			status_header( 404 );
			exit;
		}

		self::send_xml_headers();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML payload built with escaped values.
		echo self::build_xml( self::get_url_list( $page ) );
		exit;
	}

	/**
	 * Resolve the requested sitemap page from query vars, query string, or request path.
	 *
	 * @return int
	 */
	private static function resolve_requested_sitemap_page() {
		$raw = get_query_var( 'twec_events_sitemap', '' );
		if ( '' !== $raw ) {
			return max( 1, (int) $raw );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public sitemap endpoint; no state change.
		if ( isset( $_GET['twec_events_sitemap'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return max( 1, (int) sanitize_text_field( wp_unslash( $_GET['twec_events_sitemap'] ) ) );
		}

		return self::parse_sitemap_page_from_request();
	}

	/**
	 * Detect /twec-events-sitemap.xml from REQUEST_URI (works without flushed rewrites).
	 *
	 * @return int
	 */
	private static function parse_sitemap_page_from_request() {
		$path = self::get_request_path();
		if ( '' === $path ) {
			return 0;
		}
		if ( 'twec-events-sitemap.xml' === $path ) {
			return 1;
		}
		if ( preg_match( '#^twec-events-sitemap-([0-9]+)\.xml$#', $path, $matches ) ) {
			return max( 1, (int) $matches[1] );
		}
		return 0;
	}

	/**
	 * Request path relative to the WordPress home URL (handles subdirectory installs).
	 *
	 * @return string
	 */
	private static function get_request_path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = trim( $path, '/' );

		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = trim( $home_path, '/' );

		if ( '' !== $home_path ) {
			if ( $path === $home_path ) {
				$path = '';
			} elseif ( 0 === strpos( $path, $home_path . '/' ) ) {
				$path = trim( substr( $path, strlen( $home_path ) ), '/' );
			}
		}

		return $path;
	}

	/**
	 * Register the WordPress core sitemaps provider.
	 *
	 * @param WP_Sitemaps $wp_sitemaps Sitemaps server.
	 * @return void
	 */
	public static function register_sitemap_provider( $wp_sitemaps ) {
		if ( ! self::is_enabled() || ! is_object( $wp_sitemaps ) || ! isset( $wp_sitemaps->registry ) ) {
			return;
		}
		if ( ! class_exists( 'TWEC_Events_Sitemap_Provider', false ) ) {
			return;
		}
		$wp_sitemaps->registry->add_provider( 'twec-events', new TWEC_Events_Sitemap_Provider() );
	}

	/**
	 * Avoid duplicate event URLs in the generic posts sitemap.
	 *
	 * @param array<string, WP_Post_Type> $post_types Post types in the posts sitemap.
	 * @return array<string, WP_Post_Type>
	 */
	public static function remove_events_from_posts_sitemap( $post_types ) {
		if ( ! self::is_enabled() || ! is_array( $post_types ) ) {
			return $post_types;
		}
		unset( $post_types['twec_event'] );
		return $post_types;
	}

	/**
	 * Bump cache when an event is saved.
	 *
	 * @return void
	 */
	public static function bump_cache_version() {
		update_option( 'twec_event_xml_sitemap_cache_v', (string) time(), false );
	}

	/**
	 * Bump cache when an event post is removed.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function maybe_bump_cache_on_delete( $post_id ) {
		if ( 'twec_event' === get_post_type( $post_id ) ) {
			self::bump_cache_version();
		}
	}

	/**
	 * @return void
	 */
	private static function maybe_schedule_rewrite_flush() {
		$stored = (int) get_option( 'twec_event_xml_sitemap_rewrite_v', 0 );
		if ( self::REWRITE_VERSION === $stored ) {
			return;
		}
		update_option( 'twec_event_xml_sitemap_rewrite_v', self::REWRITE_VERSION, false );
		set_transient( 'twec_flush_rewrite_rules', 1, 60 );
	}

	/**
	 * @return void
	 */
	private static function send_xml_headers() {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: application/xml; charset=UTF-8', true );
			header( 'X-Robots-Tag: noindex, follow', true );
		}
	}

	/**
	 * Build all sitemap entries (extras + events).
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_all_entries() {
		$cache_key = 'twec_xml_sitemap_' . ( self::should_hide_past_events() ? 'upcoming' : 'all' );
		$version   = (string) get_option( 'twec_event_xml_sitemap_cache_v', '0' );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['v'], $cached['entries'] ) && (string) $cached['v'] === $version ) {
			return $cached['entries'];
		}

		$entries = array_merge( self::get_extra_entries(), self::get_event_entries() );
		$entries = self::dedupe_entries( $entries );

		/**
		 * Filter all XML sitemap entries before paging.
		 *
		 * @param array<int, array<string, string>> $entries Sitemap rows.
		 */
		$entries = (array) apply_filters( 'twec_event_xml_sitemap_entries', $entries );

		set_transient(
			$cache_key,
			array(
				'v'       => $version,
				'entries' => $entries,
			),
			HOUR_IN_SECONDS
		);

		return $entries;
	}

	/**
	 * Archive + HTML sitemap page URLs.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_extra_entries() {
		$entries = array();

		$archive = get_post_type_archive_link( 'twec_event' );
		if ( is_string( $archive ) && '' !== $archive ) {
			$entries[] = self::make_entry( $archive, gmdate( 'c' ), 'daily', '0.8' );
		}

		if ( class_exists( 'TWEC_Event_Sitemap', false ) ) {
			$html_url = TWEC_Event_Sitemap::get_page_url();
			if ( is_string( $html_url ) && '' !== $html_url ) {
				$page = TWEC_Event_Sitemap::get_page();
				$mod  = $page instanceof WP_Post ? $page->post_modified_gmt : '';
				$entries[] = self::make_entry( $html_url, self::format_lastmod( $mod ), 'weekly', '0.6' );
			}
		}

		return $entries;
	}

	/**
	 * Event single URLs.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_event_entries() {
		$hide_past = self::should_hide_past_events();
		$args      = array(
			'post_type'              => 'twec_event',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
			'fields'                 => 'ids',
		);

		if ( $hide_past ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Upcoming-only XML sitemap.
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
		 * Filter WP_Query args for the XML event sitemap.
		 *
		 * @param array<string, mixed> $args      Query arguments.
		 * @param bool                 $hide_past Whether past events are omitted.
		 */
		$args  = (array) apply_filters( 'twec_event_xml_sitemap_query_args', $args, $hide_past );
		$query = new WP_Query( $args );
		$ids   = is_array( $query->posts ) ? $query->posts : array();
		wp_reset_postdata();

		$entries = array();
		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id <= 0 ) {
				continue;
			}
			$url = get_permalink( $post_id );
			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}
			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$entries[] = self::make_entry(
				$url,
				self::get_event_lastmod( $post ),
				'weekly',
				'0.7'
			);
		}

		return $entries;
	}

	/**
	 * @param WP_Post $post Event post.
	 * @return string
	 */
	private static function get_event_lastmod( WP_Post $post ) {
		$candidates = array( $post->post_modified_gmt );
		foreach ( array( '_twec_event_start_date', '_twec_event_end_date' ) as $meta_key ) {
			$date = (string) get_post_meta( $post->ID, $meta_key, true );
			if ( '' !== $date ) {
				$candidates[] = $date . ' 00:00:00';
			}
		}
		$latest = 0;
		foreach ( $candidates as $candidate ) {
			$ts = strtotime( (string) $candidate );
			if ( false !== $ts && $ts > $latest ) {
				$latest = $ts;
			}
		}
		if ( $latest > 0 ) {
			return gmdate( 'c', $latest );
		}
		return self::format_lastmod( $post->post_modified_gmt );
	}

	/**
	 * @param string $loc       URL.
	 * @param string $lastmod   W3C datetime.
	 * @param string $changefreq Changefreq token.
	 * @param string $priority  Priority.
	 * @return array<string, string>
	 */
	private static function make_entry( $loc, $lastmod, $changefreq, $priority ) {
		return array(
			'loc'        => (string) $loc,
			'lastmod'    => (string) $lastmod,
			'changefreq' => (string) $changefreq,
			'priority'   => (string) $priority,
		);
	}

	/**
	 * @param string $lastmod_gmt GMT datetime or date.
	 * @return string
	 */
	private static function format_lastmod( $lastmod_gmt ) {
		$ts = strtotime( (string) $lastmod_gmt );
		if ( false === $ts ) {
			return gmdate( 'c' );
		}
		return gmdate( 'c', $ts );
	}

	/**
	 * @param array<int, array<string, string>> $entries Entries.
	 * @return array<int, array<string, string>>
	 */
	private static function dedupe_entries( $entries ) {
		$seen    = array();
		$unique  = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['loc'] ) ) {
				continue;
			}
			$loc = (string) $entry['loc'];
			if ( isset( $seen[ $loc ] ) ) {
				continue;
			}
			$seen[ $loc ] = true;
			$unique[]     = $entry;
		}
		return $unique;
	}

	/**
	 * @param array<int, array<string, string>> $entries URL rows.
	 * @return string
	 */
	public static function build_xml( $entries ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['loc'] ) ) {
				continue;
			}
			$xml .= "  <url>\n";
			$xml .= '    <loc>' . esc_url( (string) $entry['loc'] ) . "</loc>\n";
			if ( ! empty( $entry['lastmod'] ) ) {
				$xml .= '    <lastmod>' . esc_html( (string) $entry['lastmod'] ) . "</lastmod>\n";
			}
			if ( ! empty( $entry['changefreq'] ) ) {
				$xml .= '    <changefreq>' . esc_html( (string) $entry['changefreq'] ) . "</changefreq>\n";
			}
			if ( ! empty( $entry['priority'] ) ) {
				$xml .= '    <priority>' . esc_html( (string) $entry['priority'] ) . "</priority>\n";
			}
			$xml .= "  </url>\n";
		}
		$xml .= '</urlset>';
		return $xml;
	}
}

if ( class_exists( 'WP_Sitemaps_Provider', false ) ) {
	/**
	 * WordPress core sitemaps provider for PlanIt events.
	 */
	class TWEC_Events_Sitemap_Provider extends WP_Sitemaps_Provider {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->name        = 'twec-events';
			$this->object_type = 'post';
		}

		/**
		 * @param int    $page_num       Page number.
		 * @param string $object_subtype Unused.
		 * @return array<int, array<string, string>>
		 */
		public function get_url_list( $page_num, $object_subtype = '' ) {
			if ( ! TWEC_Xml_Sitemap::is_enabled() ) {
				return array();
			}
			return TWEC_Xml_Sitemap::get_url_list( (int) $page_num );
		}

		/**
		 * @param string $object_subtype Unused.
		 * @return int
		 */
		public function get_max_num_pages( $object_subtype = '' ) {
			if ( ! TWEC_Xml_Sitemap::is_enabled() ) {
				return 0;
			}
			return TWEC_Xml_Sitemap::get_max_num_pages();
		}
	}
}
