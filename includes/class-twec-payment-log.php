<?php
/**
 * Persisted payment rows (Stripe / PayPal) for per-event reporting.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom table + accessors for successful payments.
 */
class TWEC_Payment_Log {

	public const DB_VERSION     = 1;
	public const OPTION_VERSION = 'twec_db_version';

	/**
	 * @return string Full table name including prefix.
	 */
	public static function table_name() {
		global $wpdb;

		/**
		 * Filters the payment log table name (testing only).
		 *
		 * @param string $table Full prefixed name.
		 */
		$name = (string) apply_filters( 'twec_payment_log_table', $wpdb->prefix . 'twec_payment_log' );

		return $name;
	}

	/**
	 * @return void
	 */
	public static function maybe_install() {
		$installed = (int) get_option( self::OPTION_VERSION, 0 );
		if ( $installed >= self::DB_VERSION ) {
			return;
		}
		self::install();
		update_option( self::OPTION_VERSION, self::DB_VERSION );
	}

	/**
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
			gateway varchar(20) NOT NULL DEFAULT '',
			gateway_ref varchar(255) NOT NULL DEFAULT '',
			amount_minor bigint(20) UNSIGNED NOT NULL DEFAULT 0,
			currency varchar(12) NOT NULL DEFAULT '',
			paid_at_gmt datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			buyer_email varchar(255) NOT NULL DEFAULT '',
			buyer_name varchar(255) NOT NULL DEFAULT '',
			wp_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
			raw_payload_json longtext NULL,
			created_gmt datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY twec_gateway_ref (gateway(20),gateway_ref(191)),
			KEY event_id (event_id),
			KEY buyer_email (buyer_email(100)),
			KEY paid_at_gmt (paid_at_gmt)
		) {$charset};";

		dbDelta( $sql );
	}

	/**
	 * Insert a payment row from any source (companion plugins, imports) without a gateway session object.
	 *
	 * Idempotent: a repeated `gateway` + `gateway_ref` pair returns the existing row ID.
	 *
	 * @param array<string,mixed> $row {
	 *     Row data.
	 *
	 *     @type int             $event_id         Event post ID (required).
	 *     @type string          $gateway          Gateway slug, e.g. `twtk-stripe` (required).
	 *     @type string          $gateway_ref      Unique gateway reference, e.g. a payment intent ID (required).
	 *     @type int             $amount_minor     Amount in minor units.
	 *     @type string          $currency         Currency code.
	 *     @type string          $paid_at_gmt      `Y-m-d H:i:s` in GMT. Defaults to now.
	 *     @type string          $buyer_email      Buyer email.
	 *     @type string          $buyer_name       Buyer name.
	 *     @type int             $wp_user_id       WordPress user ID.
	 *     @type string|array    $raw_payload_json JSON string, or an array that is JSON-encoded.
	 * }
	 * @return int|false Row ID, or false when required fields are missing or the insert fails.
	 */
	public static function insert( array $row ) {
		$event_id    = isset( $row['event_id'] ) ? absint( $row['event_id'] ) : 0;
		$gateway     = isset( $row['gateway'] ) ? sanitize_key( (string) $row['gateway'] ) : '';
		$gateway_ref = isset( $row['gateway_ref'] ) ? trim( (string) $row['gateway_ref'] ) : '';
		if ( $event_id < 1 || '' === $gateway || '' === $gateway_ref ) {
			return false;
		}

		$payload = $row['raw_payload_json'] ?? '';
		if ( is_array( $payload ) ) {
			$payload = (string) wp_json_encode( $payload );
		}

		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array(
			'event_id'         => $event_id,
			'gateway'          => $gateway,
			'gateway_ref'      => $gateway_ref,
			'amount_minor'     => isset( $row['amount_minor'] ) ? max( 0, (int) $row['amount_minor'] ) : 0,
			'currency'         => isset( $row['currency'] ) ? strtolower( sanitize_text_field( (string) $row['currency'] ) ) : '',
			'paid_at_gmt'      => isset( $row['paid_at_gmt'] ) && '' !== (string) $row['paid_at_gmt'] ? sanitize_text_field( (string) $row['paid_at_gmt'] ) : $now,
			'buyer_email'      => isset( $row['buyer_email'] ) ? sanitize_email( (string) $row['buyer_email'] ) : '',
			'buyer_name'       => isset( $row['buyer_name'] ) ? sanitize_text_field( (string) $row['buyer_name'] ) : '',
			'wp_user_id'       => isset( $row['wp_user_id'] ) ? absint( $row['wp_user_id'] ) : 0,
			'raw_payload_json' => (string) $payload,
			'created_gmt'      => $now,
		);

		/**
		 * Filters a payment log row passed to TWEC_Payment_Log::insert() before it is stored.
		 *
		 * @param array<string,mixed> $data Normalised row.
		 * @param array<string,mixed> $row  Row as supplied by the caller.
		 */
		$data = apply_filters( 'twec_payment_log_insert_row', $data, $row );

		return self::insert_row( $data );
	}

	/**
	 * @param int   $event_id Event post ID.
	 * @param array $session  Stripe Checkout Session object.
	 * @return int|false Insert ID or false.
	 */
	public static function insert_from_stripe_session( $event_id, array $session ) {
		$event_id = (int) $event_id;
		if ( $event_id <= 0 ) {
			return false;
		}

		$gateway_ref = isset( $session['id'] ) ? (string) $session['id'] : '';
		if ( '' === $gateway_ref ) {
			return false;
		}

		/**
		 * Short-circuit insert (e.g. testing).
		 *
		 * @param bool $insert   Default true.
		 * @param int  $event_id Event ID.
		 * @param array $session Stripe session.
		 */
		if ( ! apply_filters( 'twec_payment_log_should_insert', true, $event_id, $session ) ) {
			return false;
		}

		$amount_minor = isset( $session['amount_total'] ) ? (int) $session['amount_total'] : 0;
		$currency     = isset( $session['currency'] ) ? strtolower( preg_replace( '/[^a-z]/', '', (string) $session['currency'] ) ) : '';
		if ( strlen( $currency ) > 12 ) {
			$currency = substr( $currency, 0, 12 );
		}

		$email = '';
		$name  = '';
		if ( ! empty( $session['customer_details'] ) && is_array( $session['customer_details'] ) ) {
			$cd = $session['customer_details'];
			if ( ! empty( $cd['email'] ) ) {
				$email = sanitize_email( (string) $cd['email'] );
			}
			if ( ! empty( $cd['name'] ) ) {
				$name = sanitize_text_field( (string) $cd['name'] );
			}
		}

		$wp_user = 0;
		if ( ! empty( $session['metadata'] ) && is_array( $session['metadata'] ) && ! empty( $session['metadata']['twec_user_id'] ) ) {
			$wp_user = absint( $session['metadata']['twec_user_id'] );
		}

		$created = isset( $session['created'] ) ? (int) $session['created'] : 0;
		$paid_g  = gmdate( 'Y-m-d H:i:s', $created > 0 ? $created : time() );

		$payload_json = '';
		if ( apply_filters( 'twec_payment_log_store_raw_payload', false, 'stripe', $event_id ) ) {
			$payload_json = wp_json_encode( $session );
			if ( ! is_string( $payload_json ) ) {
				$payload_json = '';
			}
		}

		$row = array(
			'event_id'         => $event_id,
			'gateway'          => 'stripe',
			'gateway_ref'      => $gateway_ref,
			'amount_minor'     => max( 0, $amount_minor ),
			'currency'         => $currency,
			'paid_at_gmt'      => $paid_g,
			'buyer_email'      => $email,
			'buyer_name'       => $name,
			'wp_user_id'       => $wp_user,
			'raw_payload_json' => $payload_json,
			'created_gmt'      => current_time( 'mysql', true ),
		);

		/**
		 * Filters the row prior to insert.
		 *
		 * @param array $row Row.
		 * @param array $session Stripe session.
		 */
		$row = apply_filters( 'twec_payment_log_insert_data', $row, $session );
		if ( ! is_array( $row ) || empty( $row['gateway_ref'] ) ) {
			return false;
		}

		return self::insert_row( $row );
	}

	/**
	 * @param int   $event_id Event ID.
	 * @param array $resource PayPal capture resource.
	 * @return int|false
	 */
	public static function insert_from_paypal_capture( $event_id, array $resource ) {
		$event_id = (int) $event_id;
		if ( $event_id <= 0 ) {
			return false;
		}

		$gateway_ref = isset( $resource['id'] ) ? (string) $resource['id'] : '';
		if ( '' === $gateway_ref ) {
			return false;
		}

		if ( ! apply_filters( 'twec_payment_log_should_insert_paypal', true, $event_id, $resource ) ) {
			return false;
		}

		$currency = '';
		$minor    = 0;
		if ( ! empty( $resource['amount'] ) && is_array( $resource['amount'] ) ) {
			$am = $resource['amount'];
			if ( ! empty( $am['currency_code'] ) ) {
				$currency = strtolower( preg_replace( '/[^a-z]/', '', (string) $am['currency_code'] ) );
			}
			if ( isset( $am['value'] ) && is_numeric( $am['value'] ) ) {
				$major = (float) $am['value'];
				if ( self::currency_is_zero_decimal_paypal( $currency ) ) {
					$minor = (int) round( $major );
				} else {
					$minor = (int) round( $major * 100 );
				}
			}
		}

		$email = '';
		$name  = '';
		if ( ! empty( $resource['payer'] ) && is_array( $resource['payer'] ) ) {
			$p = $resource['payer'];
			if ( ! empty( $p['email_address'] ) ) {
				$email = sanitize_email( (string) $p['email_address'] );
			}
			if ( ! empty( $p['name'] ) && is_array( $p['name'] ) ) {
				$gn   = isset( $p['name']['given_name'] ) ? (string) $p['name']['given_name'] : '';
				$sn   = isset( $p['name']['surname'] ) ? (string) $p['name']['surname'] : '';
				$name = trim( $gn . ' ' . $sn );
				$name = sanitize_text_field( $name );
			}
		}

		$create = isset( $resource['create_time'] ) ? strtotime( (string) $resource['create_time'] ) : time();
		if ( $create <= 0 ) {
			$create = time();
		}
		$paid_g = gmdate( 'Y-m-d H:i:s', $create );

		$payload_json = '';
		if ( apply_filters( 'twec_payment_log_store_raw_payload', false, 'paypal', $event_id ) ) {
			$payload_json = wp_json_encode( $resource );
			if ( ! is_string( $payload_json ) ) {
				$payload_json = '';
			}
		}

		$row = array(
			'event_id'         => $event_id,
			'gateway'          => 'paypal',
			'gateway_ref'      => $gateway_ref,
			'amount_minor'     => max( 0, $minor ),
			'currency'         => $currency,
			'paid_at_gmt'      => $paid_g,
			'buyer_email'      => $email,
			'buyer_name'       => $name,
			'wp_user_id'       => 0,
			'raw_payload_json' => $payload_json,
			'created_gmt'      => current_time( 'mysql', true ),
		);

		$row = apply_filters( 'twec_payment_log_insert_data_paypal', $row, $resource );
		if ( ! is_array( $row ) || empty( $row['gateway_ref'] ) ) {
			return false;
		}

		return self::insert_row( $row );
	}

	/**
	 * @param string $currency PayPal currency code.
	 * @return bool
	 */
	private static function currency_is_zero_decimal_paypal( $currency ) {
		return self::currency_has_no_subunits( $currency );
	}

	/**
	 * Whether stored minor units are already in the smallest display unit (no /100), e.g. JPY.
	 *
	 * @param string $currency ISO code.
	 * @return bool
	 */
	private static function currency_has_no_subunits( $currency ) {
		$c = strtolower( preg_replace( '/[^a-z]/', '', (string) $currency ) );
		if ( strlen( $c ) > 12 ) {
			$c = substr( $c, 0, 12 );
		}

		$defaults = array( 'bif', 'clp', 'djf', 'gnf', 'huf', 'isk', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'twd', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' );

		/**
		 * Filters whether a currency code uses zero decimal places (minor units = major display amount).
		 *
		 * @param bool   $is_zero Default from built-in ISO list.
		 * @param string $code    Normalized lowercase ISO code.
		 */
		return (bool) apply_filters( 'twec_currency_zero_decimal', in_array( $c, $defaults, true ), $c );
	}

	/**
	 * Format gateway minor units for admin display (zero-decimal vs cent-based).
	 *
	 * @param int    $minor    Amount in minor units as stored.
	 * @param string $currency ISO currency code.
	 * @return string Localized number string (no currency symbol).
	 */
	public static function format_amount_minor_for_display( $minor, $currency ) {
		$minor = (int) $minor;
		if ( self::currency_has_no_subunits( $currency ) ) {
			return (string) number_format_i18n( $minor, 0 );
		}

		return (string) number_format_i18n( $minor / 100, 2 );
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return int|false
	 */
	private static function insert_row( array $row ) {
		global $wpdb;

		$table = esc_sql( self::table_name() );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom payment log table.
			$table,
			array(
				'event_id'         => (int) $row['event_id'],
				'gateway'          => sanitize_key( (string) $row['gateway'] ),
				'gateway_ref'      => substr( (string) $row['gateway_ref'], 0, 255 ),
				'amount_minor'     => (int) $row['amount_minor'],
				'currency'         => substr( (string) $row['currency'], 0, 12 ),
				'paid_at_gmt'      => (string) $row['paid_at_gmt'],
				'buyer_email'      => substr( (string) $row['buyer_email'], 0, 255 ),
				'buyer_name'       => substr( (string) $row['buyer_name'], 0, 255 ),
				'wp_user_id'       => (int) $row['wp_user_id'],
				'raw_payload_json' => is_string( $row['raw_payload_json'] ?? '' ) ? $row['raw_payload_json'] : '',
				'created_gmt'      => (string) $row['created_gmt'],
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( false === $ok ) {
			$dup = stripos( (string) $wpdb->last_error, 'duplicate' );
			if ( false !== $dup ) {
				$existing = self::get_id_by_gateway_ref( (string) $row['gateway'], (string) $row['gateway_ref'] );
				return $existing > 0 ? $existing : false;
			}
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param string $gateway Gateway slug.
	 * @param string $ref     Gateway reference.
	 * @return int
	 */
	public static function get_id_by_gateway_ref( $gateway, $ref ) {
		global $wpdb;

		$table = esc_sql( self::table_name() );
		$sql   = "SELECT id FROM {$table} WHERE gateway = %s AND gateway_ref = %s LIMIT 1";
		$id    = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom payment log table; lookup must be live.
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a prefixed, escaped identifier.
				$sql, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL string with placeholders; table is escaped.
				sanitize_key( $gateway ),
				substr( (string) $ref, 0, 255 )
			)
		);

		return $id ? (int) $id : 0;
	}

	/**
	 * @param int $id Row ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}

		$table = esc_sql( self::table_name() );
		$sql   = "SELECT * FROM {$table} WHERE id = %d";
		$row   = $wpdb->get_row( $wpdb->prepare( $sql, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom payment log table; escaped, prefixed identifier.

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Query rows for list table.
	 *
	 * @param array<string,mixed> $args Args.
	 * @return array{items: array<int,array<string,mixed>>, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;

		$table    = esc_sql( self::table_name() );
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$page     = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['event_id'] ) ) {
			$where[]  = 'event_id = %d';
			$params[] = (int) $args['event_id'];
		}
		if ( ! empty( $args['gateway'] ) && in_array( $args['gateway'], array( 'stripe', 'paypal' ), true ) ) {
			$where[]  = 'gateway = %s';
			$params[] = (string) $args['gateway'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(buyer_email LIKE %s OR buyer_name LIKE %s OR gateway_ref LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( ! empty( $args['date_from_gmt'] ) ) {
			$where[]  = 'paid_at_gmt >= %s';
			$params[] = (string) $args['date_from_gmt'];
		}
		if ( ! empty( $args['date_to_gmt'] ) ) {
			$where[]  = 'paid_at_gmt <= %s';
			$params[] = (string) $args['date_to_gmt'];
		}

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY paid_at_gmt DESC LIMIT %d OFFSET %d";
		$list_args = array_merge( $params, array( $per_page, $offset ) );

		if ( ! empty( $params ) ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where_sql holds only fixed fragments with %s/%d placeholders; table is escaped.
		}
		$list_sql = $wpdb->prepare( $list_sql, $list_args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same fixed fragments; values bound here.

		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above when placeholders exist.

		$items = $wpdb->get_results( $list_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Aggregate successful payment amounts by calendar month (GMT) for dashboards.
	 *
	 * Rows are summed in minor currency units per month/gateway/currency (split when mixed currencies).
	 *
	 * @param int $months Number of trailing months including the current calendar month (min 1, max 24).
	 * @return list<array{ym:string,gateway:string,currency:string,total_minor:int,count:int}>
	 */
	public static function get_monthly_totals_trailing_gmt( $months = 6 ) {
		global $wpdb;

		$months = (int) $months;
		if ( $months < 1 ) {
			$months = 1;
		}
		if ( $months > 24 ) {
			$months = 24;
		}

		$table       = esc_sql( self::table_name() );
		$month_start = gmdate( 'Y-m-01 00:00:00', strtotime( '-' . ( $months - 1 ) . ' months', strtotime( gmdate( 'Y-m-01 00:00:00' ) ) ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Escaped, prefixed table identifier.
		$sql = $wpdb->prepare(
			"SELECT DATE_FORMAT(paid_at_gmt, '%%Y-%%m') AS ym,
				gateway,
				currency,
				SUM(amount_minor) AS total_minor,
				COUNT(*) AS cnt
				FROM {$table}
				WHERE paid_at_gmt >= %s
				GROUP BY ym, gateway, currency
				ORDER BY ym DESC",
			$month_start
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $sql is built with $wpdb->prepare() immediately above.
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$out[] = array(
				'ym'          => isset( $r['ym'] ) ? (string) $r['ym'] : '',
				'gateway'     => isset( $r['gateway'] ) ? (string) $r['gateway'] : '',
				'currency'    => isset( $r['currency'] ) ? (string) $r['currency'] : '',
				'total_minor' => isset( $r['total_minor'] ) ? (int) $r['total_minor'] : 0,
				'count'       => isset( $r['cnt'] ) ? (int) $r['cnt'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Rows in the promotion-payment log for a buyer email (case-insensitive), paginated.
	 *
	 * @param string $email    Buyer email.
	 * @param int    $page     1-based page.
	 * @param int    $per_page Page size.
	 * @return array{items: array<int,array<string,mixed>>, total: int}
	 */
	public static function get_rows_for_buyer_email_paged( $email, $page, $per_page ) {
		global $wpdb;

		$email    = sanitize_email( (string) $email );
		$page     = max( 1, (int) $page );
		$per_page = max( 1, (int) $per_page );
		$offset   = ( $page - 1 ) * $per_page;

		if ( '' === $email || ! is_email( $email ) ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}

		$table = esc_sql( self::table_name() );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom payment table; name from helper; dynamic SQL.
		$count_sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE LOWER(buyer_email) = LOWER(%s)", $email );
		$total     = (int) $wpdb->get_var( $count_sql );

		$list_sql = $wpdb->prepare(
			"SELECT * FROM {$table} WHERE LOWER(buyer_email) = LOWER(%s) ORDER BY paid_at_gmt DESC LIMIT %d OFFSET %d",
			$email,
			$per_page,
			$offset
		);
		$items    = $wpdb->get_results( $list_sql, ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Delete promotion-payment log rows for a buyer email (case-insensitive).
	 *
	 * @param string $email Buyer email.
	 * @return int Rows deleted.
	 */
	public static function delete_rows_by_buyer_email( $email ) {
		global $wpdb;

		$email = sanitize_email( (string) $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return 0;
		}

		$table = esc_sql( self::table_name() );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom payment table; name from helper.
		$sql = $wpdb->prepare( "DELETE FROM {$table} WHERE LOWER(buyer_email) = LOWER(%s)", $email );
		$del = (int) $wpdb->query( $sql );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return $del;
	}
}
