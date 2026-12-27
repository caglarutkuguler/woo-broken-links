<?php
/**
 * Receiving problem reports.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table.

/**
 * Token, limits and storage. Nothing here looks at the visitor's IP address.
 */
class Reports {

	const COOKIE = 'megv_bl_v';

	const MIN_SECONDS = 3;

	const MAX_AGE = 7200;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( array( 'token', 'send' ) as $action ) {
			add_action( 'wp_ajax_megv_bl_' . $action, array( $this, $action ) );
			add_action( 'wp_ajax_nopriv_megv_bl_' . $action, array( $this, $action ) );
		}
	}

	/**
	 * Names of the problem types.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'broken_link'  => __( 'A link does not work', 'meg-broken-links' ),
			'page_error'   => __( 'The page does not work', 'meg-broken-links' ),
			'broken_image' => __( 'An image is missing or broken', 'meg-broken-links' ),
			'wrong_price'  => __( 'The price looks wrong', 'meg-broken-links' ),
			'wrong_info'   => __( 'Information is wrong or missing', 'meg-broken-links' ),
			'download'     => __( 'A download does not work', 'meg-broken-links' ),
			'other'        => __( 'Something else', 'meg-broken-links' ),
		);
	}

	/**
	 * Names of the statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'open'      => __( 'Open', 'meg-broken-links' ),
			'progress'  => __( 'In progress', 'meg-broken-links' ),
			'resolved'  => __( 'Resolved', 'meg-broken-links' ),
			'spam'      => __( 'Spam', 'meg-broken-links' ),
			'duplicate' => __( 'Duplicate', 'meg-broken-links' ),
		);
	}

	/**
	 * Signature of a value.
	 *
	 * @param string $data Value.
	 * @return string
	 */
	private static function sign( $data ) {
		return hash_hmac( 'sha256', 'megv_bl|' . $data, wp_salt( 'nonce' ) );
	}

	/**
	 * The visitor's own random id from the cookie, if it is one this site issued.
	 *
	 * @return string
	 */
	private static function cookie_id() {
		$value = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$parts = explode( '.', $value );

		return 2 === count( $parts ) && hash_equals( substr( self::sign( $parts[0] ), 0, 32 ), $parts[1] ) ? $parts[0] : '';
	}

	/**
	 * A fresh token when the form is opened, so cached pages keep working.
	 *
	 * @return void
	 */
	public function token() {
		nocache_headers();

		if ( '' === self::cookie_id() ) {
			$id    = wp_generate_password( 24, false );
			$value = $id . '.' . substr( self::sign( $id ), 0, 32 );

			setcookie(
				self::COOKIE,
				$value,
				array(
					'expires'  => time() + 30 * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => (string) COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}

		$user    = wp_get_current_user();
		$payload = time() . '.' . wp_generate_password( 12, false );

		wp_send_json_success(
			array(
				'token'  => $payload . '.' . self::sign( $payload . '.' . $user->ID ),
				'nonce'  => wp_create_nonce( 'megv_bl_send' ),
				'member' => $user->ID > 0,
			)
		);
	}

	/**
	 * Age check of a token.
	 *
	 * @param string $token Token.
	 * @return string "", "invalid", "fast" or "old".
	 */
	private static function token_problem( $token ) {
		$parts = explode( '.', $token );

		if ( 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( self::sign( $parts[0] . '.' . $parts[1] . '.' . get_current_user_id() ), $parts[2] ) ) {
			return 'invalid';
		}

		$age = time() - (int) $parts[0];

		if ( $age > self::MAX_AGE ) {
			return 'old';
		}

		return $age < (int) apply_filters( 'megv_bl_min_seconds', self::MIN_SECONDS ) ? 'fast' : '';
	}

	/**
	 * Messages shown to the visitor.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'type'    => __( 'Choose what is wrong.', 'meg-broken-links' ),
			'short'   => __( 'Describe the problem in at least 10 characters.', 'meg-broken-links' ),
			'long'    => __( 'The description is too long. Use at most 1000 characters.', 'meg-broken-links' ),
			'links'   => __( 'Use at most three web addresses in the description.', 'meg-broken-links' ),
			'email'   => __( 'Enter a valid e-mail address, or leave the field empty.', 'meg-broken-links' ),
			'consent' => __( 'Tick the box to be contacted, or remove your e-mail address.', 'meg-broken-links' ),
			'fast'    => __( 'That was quick. Wait a few seconds and send again.', 'meg-broken-links' ),
			'limit'   => __( 'You have sent several reports in a short time. Try again in an hour.', 'meg-broken-links' ),
			'busy'    => __( 'The shop is receiving too many reports right now, so yours was not saved. Please try again later or contact the shop.', 'meg-broken-links' ),
			'full'    => __( 'The shop cannot store more reports at the moment, so yours was not saved. Please contact the shop.', 'meg-broken-links' ),
			'login'   => __( 'Sign in to send a report.', 'meg-broken-links' ),
			'done'    => __( 'Thank you. Your report has been received.', 'meg-broken-links' ),
			'error'   => __( 'The report could not be sent. Reload the page and try again.', 'meg-broken-links' ),
		);

		return $messages[ $code ];
	}

	/**
	 * Refuse with a message.
	 *
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @return void
	 */
	private static function refuse( $code, $status = 400 ) {
		wp_send_json_error(
			array(
				'code'    => $code,
				'message' => self::message( $code ),
			),
			$status
		);
	}

	/**
	 * A posted text.
	 *
	 * @param string $key Field.
	 * @return string
	 */
	private static function field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in send(), sanitized below.
		$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';

		return 'message' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * The order of a download report, when the sender may see it and it contains the product.
	 *
	 * @param int    $order_id   Order.
	 * @param string $order_key  Order key.
	 * @param int    $product_id Product or variation.
	 * @return \WC_Order|null
	 */
	private static function order( $order_id, $order_key, $product_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : false;

		if ( ! $order instanceof \WC_Order ) {
			return null;
		}

		$user  = get_current_user_id();
		$owner = $user && (int) $order->get_customer_id() === $user;
		$keyed = '' !== $order_key && hash_equals( $order->get_order_key(), $order_key );

		if ( ! $owner && ! $keyed ) {
			return null;
		}

		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product && in_array( $product_id, array( $item->get_product_id(), $item->get_variation_id() ), true ) ) {
				return $order;
			}
		}

		return null;
	}

	/**
	 * Whether the shop has received as many reports in the last hour as it accepts.
	 *
	 * The limit counts stored reports of everyone together. It does not look at the IP address,
	 * which is the same for all visitors behind many proxies and content delivery networks.
	 *
	 * @return bool
	 */
	private static function over_ceiling() {
		global $wpdb;

		$limit = (int) apply_filters( 'megv_bl_site_hourly_limit', Settings::number( 'hourly_reports' ) );

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at > %s', Store::table( 'report' ), Store::now( HOUR_IN_SECONDS ) ) ) >= $limit;
	}

	/**
	 * Add one to an unfinished report of the last day that says exactly the same.
	 *
	 * @param string $hash Content hash.
	 * @return bool False when there is none.
	 */
	private static function merge( $hash ) {
		global $wpdb;

		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE content_hash = %s AND status IN ('open','progress') AND created_at > %s ORDER BY id DESC LIMIT 1",
				Store::table( 'report' ),
				$hash,
				Store::now( DAY_IN_SECONDS )
			)
		);

		if ( ! $id ) {
			return false;
		}

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET repeats = repeats + 1, updated_at = %s WHERE id = %d', Store::table( 'report' ), Store::now(), $id ) );

		return true;
	}

	/**
	 * Refuse because the shop accepts no more, and tell the shop once a day.
	 *
	 * @param string $code   "busy" or "full".
	 * @param int    $status HTTP status.
	 * @return void
	 */
	private static function refuse_all( $code, $status ) {
		$tell = (int) get_option( 'megv_bl_ceiling_noticed' ) < time() - DAY_IN_SECONDS;

		if ( $tell ) {
			update_option( 'megv_bl_ceiling_noticed', time(), false );
		}

		// The e-mail is sent after the lock, so that others do not wait for the mail server.
		self::unlock();

		if ( $tell ) {
			WC()->mailer();
			do_action( 'megv_bl_reports_refused' );
		}

		self::refuse( $code, $status );
	}

	/**
	 * Name of the database lock of this site.
	 *
	 * @return string
	 */
	private static function lock_name() {
		global $wpdb;

		return 'megv_bl_' . md5( DB_NAME . $wpdb->prefix );
	}

	/**
	 * Let one report at a time through the limits, so that parallel requests cannot pass them together.
	 *
	 * @return bool False when another request held the lock for too long.
	 */
	private static function lock() {
		global $wpdb;

		// Databases without named locks answer null; the limits then work without it.
		return '0' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', self::lock_name() ) );
	}

	/**
	 * Release the lock.
	 *
	 * @return void
	 */
	private static function unlock() {
		global $wpdb;

		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
	}

	/**
	 * Store a report.
	 *
	 * @return void
	 */
	public function send() {
		global $wpdb;

		nocache_headers();

		if ( ! check_ajax_referer( 'megv_bl_send', 'nonce', false ) ) {
			self::refuse( 'error', 403 );
		}

		$problem = self::token_problem( self::field( 'token' ) );

		if ( 'fast' === $problem ) {
			self::refuse( 'fast' );
		}

		if ( '' !== $problem ) {
			self::refuse( 'error', 403 );
		}

		// The hidden field is left empty by people; robots are told that all went well.
		if ( '' !== self::field( 'website' ) ) {
			wp_send_json_success( array( 'message' => self::message( 'done' ) ) );
		}

		$user = wp_get_current_user();

		if ( ! $user->ID && ! Settings::on( 'guests' ) ) {
			self::refuse( 'login', 403 );
		}

		$input = array(
			'type'    => self::field( 'type' ),
			'message' => self::field( 'message' ),
			'email'   => $user->ID || ! Settings::on( 'ask_email' ) ? '' : self::field( 'email' ),
			'consent' => self::field( 'consent' ),
		);

		$problem = Rules::report_problem( $input );

		if ( '' !== $problem ) {
			self::refuse( $problem );
		}

		$product_id = Rules::id( self::field( 'product' ) );
		$order      = self::order( Rules::id( self::field( 'order' ) ), self::field( 'order_key' ), $product_id );

		// Without an order that proves a purchase, only published products can be named.
		if ( $product_id && ! $order && ( 'publish' !== get_post_status( $product_id ) || ! in_array( get_post_type( $product_id ), array( 'product', 'product_variation' ), true ) || post_password_required( $product_id ) ) ) {
			$product_id = 0;
		}

		$page = self::field( 'page' );
		$path = '';

		if ( '' !== $page && Rules::host( $page ) === Rules::host( home_url() ) ) {
			$parts = wp_parse_url( $page );
			$split = Rules::split( isset( $parts['path'] ) ? $parts['path'] : '/', (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
			$path  = Rules::mask_path( $split[0] );
		}

		$cookie   = self::cookie_id();
		$visitor  = $user->ID ? 'u' . $user->ID : ( '' !== $cookie ? 'c' . $cookie : '' );
		$order_id = $order ? $order->get_id() : 0;
		$hash     = Rules::fingerprint( array( $input['type'], $path, $product_id, $order_id, $user->ID, $input['email'] ), $input['message'] );

		if ( ! self::lock() ) {
			self::refuse( 'busy', 503 );
		}

		// The same report again is only counted: no new row, note or e-mail.
		if ( self::merge( $hash ) ) {
			self::unlock();
			wp_send_json_success( array( 'message' => self::message( 'done' ) ) );
		}

		// Per account, cookie or e-mail address. Visitors without any of these share the limit of the shop.
		$limit  = (int) apply_filters( 'megv_bl_visitor_hourly_limit', 5 );
		$recent = 0;

		foreach ( array(
			'visitor' => $visitor,
			'email'   => $input['email'],
		) as $column => $value ) {
			if ( '' !== $value ) {
				$recent = max(
					$recent,
					(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %s AND created_at > %s', Store::table( 'report' ), $column, $value, Store::now( HOUR_IN_SECONDS ) ) )
				);
			}
		}

		if ( $recent >= $limit ) {
			self::unlock();
			self::refuse( 'limit', 429 );
		}

		if ( self::over_ceiling() ) {
			self::refuse_all( 'busy', 429 );
		}

		if ( ! Store::room_for_report( Settings::number( 'max_reports' ) ) ) {
			self::refuse_all( 'full', 503 );
		}

		$now = Store::now();
		$id  = Store::add_report(
			array(
				'type'         => $input['type'],
				'status'       => 'open',
				'message'      => $input['message'],
				'note'         => '',
				'page_path'    => $path,
				'product_id'   => $product_id,
				'order_id'     => $order_id,
				'user_id'      => $user->ID,
				'email'        => $input['email'],
				'visitor'      => $visitor,
				'content_hash' => $hash,
				'consent_at'   => '' !== $input['email'] ? $now : null,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);

		self::unlock();

		if ( ! $id ) {
			self::refuse( 'error', 500 );
		}

		if ( $order ) {
			/* translators: %d: report number. */
			$order->add_order_note( sprintf( __( 'The customer reported a problem with a purchased product (report #%d under WooCommerce > Link reports).', 'meg-broken-links' ), $id ) );
		}

		// Mailer classes hook in only once WooCommerce's mailer is loaded.
		WC()->mailer();
		do_action( 'megv_bl_report_created', $id );

		wp_send_json_success( array( 'message' => self::message( 'done' ) ) );
	}
}
