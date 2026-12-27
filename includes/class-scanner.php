<?php
/**
 * The link check of product descriptions and download files.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table and a keyset walk over products.

/**
 * A few products and a few requests per background step.
 */
class Scanner {

	const HOOK = 'megv_bl_scan_step';

	const PRODUCTS = 20;

	const REQUESTS = 10;

	const SECONDS = 20;

	const MAX_ROWS = 5000;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::HOOK, array( $this, 'step' ) );
	}

	/**
	 * State of the last or running check.
	 *
	 * @return array
	 */
	public static function state() {
		return wp_parse_args(
			(array) get_option( 'megv_bl_scan', array() ),
			array(
				'running'  => false,
				'cursor'   => 0,
				'read'     => false,
				'products' => 0,
				'checked'  => 0,
				'started'  => 0,
				'finished' => 0,
				'capped'   => false,
			)
		);
	}

	/**
	 * Begin a new check.
	 *
	 * @return void
	 */
	public static function start() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Store::table( 'link' ) ) );

		update_option(
			'megv_bl_scan',
			array(
				'running' => true,
				'started' => time(),
			),
			false
		);

		as_unschedule_all_actions( self::HOOK, array(), 'megv_bl' );
		as_enqueue_async_action( self::HOOK, array(), 'megv_bl' );
	}

	/**
	 * Stop the running check.
	 *
	 * @return void
	 */
	public static function stop() {
		$state            = self::state();
		$state['running'] = false;

		update_option( 'megv_bl_scan', $state, false );
		as_unschedule_all_actions( self::HOOK, array(), 'megv_bl' );
	}

	/**
	 * One background step: read some products, check some addresses, plan the next step.
	 *
	 * @return void
	 */
	public function step() {
		global $wpdb;

		$state = self::state();

		if ( ! $state['running'] ) {
			return;
		}

		if ( ! $state['read'] ) {
			$ids = array_map(
				'intval',
				$wpdb->get_col(
					$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", $state['cursor'], self::PRODUCTS )
				)
			);

			foreach ( $ids as $id ) {
				$this->read( $id, $state );
				$state['cursor'] = $id;
				++$state['products'];
			}

			$state['read'] = count( $ids ) < self::PRODUCTS;
		}

		$state['checked'] += $this->check();

		$pending = Store::count( 'link', 'state', 'pending' );

		if ( $state['read'] && ! $pending ) {
			$state['running']  = false;
			$state['finished'] = time();
			// Only broken addresses are kept.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE state IN ('ok','external','unchecked')", Store::table( 'link' ) ) );
		}

		// A stop pressed while this step ran wins.
		wp_cache_delete( 'megv_bl_scan', 'options' );

		if ( ! self::state()['running'] ) {
			return;
		}

		update_option( 'megv_bl_scan', $state, false );

		if ( $state['running'] ) {
			as_schedule_single_action( time() + 30, self::HOOK, array(), 'megv_bl' );
		}
	}

	/**
	 * Collect the addresses of one product.
	 *
	 * @param int   $id    Product.
	 * @param array $state State, for the row limit.
	 * @return void
	 */
	private function read( $id, array &$state ) {
		$product = wc_get_product( $id );

		if ( ! $product ) {
			return;
		}

		$page  = $product->get_permalink();
		$links = array();

		foreach ( Rules::links( $product->get_description() . "\n" . $product->get_short_description() ) as $link ) {
			$links[] = array( Rules::absolute( $link, home_url(), $page ), 'text' );
		}

		$items = array( $product );

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child ) {
				$variation = wc_get_product( $child );

				if ( $variation ) {
					$items[] = $variation;
				}
			}
		}

		foreach ( $items as $item ) {
			if ( ! $item->is_downloadable() ) {
				continue;
			}

			foreach ( $item->get_downloads() as $download ) {
				$file = trim( (string) $download->get_file() );

				// Shortcodes are resolved by other code and cannot be checked.
				if ( '' !== $file && '[' !== $file[0] ) {
					$links[] = array( $file, 'download' );
				}
			}
		}

		if ( $links ) {
			$this->add( $id, $links, $state );
		}
	}

	/**
	 * Store the addresses to check.
	 *
	 * @param int   $id    Product.
	 * @param array $links Pairs of address and place.
	 * @param array $state State.
	 * @return void
	 */
	private function add( $id, array $links, array &$state ) {
		global $wpdb;

		foreach ( $links as $link ) {
			list( $url, $place ) = $link;

			if ( Store::count( 'link' ) >= self::MAX_ROWS ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE state IN ('ok','external','unchecked')", Store::table( 'link' ) ) );

				if ( Store::count( 'link' ) >= self::MAX_ROWS ) {
					$state['capped'] = true;
					return;
				}
			}

			$url = Rules::cut( $url, 2000 );

			$wpdb->query(
				$wpdb->prepare( 'INSERT IGNORE INTO %i (url_hash, url, product_id, place) VALUES (%s, %s, %d, %s)', Store::table( 'link' ), md5( $url ), $url, $id, $place )
			);
		}
	}

	/**
	 * Check waiting addresses.
	 *
	 * @return int Addresses decided.
	 */
	private function check() {
		global $wpdb;

		$table    = Store::table( 'link' );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT url_hash, url, place, MAX(attempts) AS attempts FROM %i WHERE state = 'pending' GROUP BY url_hash, url, place ORDER BY MIN(attempts), MIN(id) LIMIT 200", $table ) );
		$start    = time();
		$requests = 0;
		$decided  = 0;
		$done     = array();

		foreach ( $rows as $row ) {
			if ( $requests >= self::REQUESTS || time() - $start >= self::SECONDS ) {
				break;
			}

			if ( isset( $done[ $row->url_hash ] ) ) {
				continue;
			}

			$done[ $row->url_hash ] = true;

			// An address already decided in this check is not asked for again.
			$known = $wpdb->get_row( $wpdb->prepare( "SELECT state, code FROM %i WHERE url_hash = %s AND state <> 'pending' LIMIT 1", $table, $row->url_hash ) );

			if ( $known ) {
				$state = $known->state;
				$code  = (int) $known->code;
			} else {
				list( $state, $code, $used ) = $this->look( $row->url, $row->place );
				$requests                   += $used;
			}

			// No answer or a server error gets one more try in a later step.
			if ( in_array( $state, array( 'silent', 'error' ), true ) && (int) $row->attempts < 1 && ! $known ) {
				$wpdb->update(
					$table,
					array( 'attempts' => 1 ),
					array(
						'url_hash' => $row->url_hash,
						'state'    => 'pending',
					)
				);
				continue;
			}

			$wpdb->update(
				$table,
				array(
					'state' => $state,
					'code'  => $code,
				),
				array(
					'url_hash' => $row->url_hash,
					'state'    => 'pending',
				)
			);
			++$decided;
		}

		return $decided;
	}

	/**
	 * A file of this server behind an address or a path, if there is one.
	 *
	 * @param string $url   Address or path.
	 * @param string $place "text" or "download".
	 * @return string|null File path; null when the address is not a local file.
	 */
	private static function local_file( $url, $place ) {
		$uploads = wp_get_upload_dir();
		$base    = preg_replace( '#^https?:#i', '', $uploads['baseurl'] );
		$clean   = preg_replace( '#^https?:#i', '', explode( '?', $url, 2 )[0] );

		if ( 0 === strpos( $clean, $base . '/' ) ) {
			$relative = rawurldecode( substr( $clean, strlen( $base ) ) );

			return false === strpos( $relative, '..' ) ? $uploads['basedir'] . $relative : null;
		}

		// Download files may be given as a path on the server or below the WordPress folder.
		if ( 'download' === $place && ! preg_match( '#^([a-z][a-z0-9+.-]*:)?//#i', $url ) ) {
			return false === strpos( $url, '..' ) && 0 === strpos( $url, WP_CONTENT_DIR ) ? $url : ABSPATH . ltrim( $url, '/' );
		}

		return null;
	}

	/**
	 * Decide about one address.
	 *
	 * @param string $url   Address.
	 * @param string $place "text" or "download".
	 * @return array State, HTTP status and number of requests made.
	 */
	private function look( $url, $place ) {
		$file = self::local_file( $url, $place );

		if ( null !== $file ) {
			return file_exists( $file ) ? array( 'ok', 0, 0 ) : array( 'missing', 404, 0 );
		}

		$own      = Rules::host( home_url() );
		$external = Settings::on( 'external' );
		$used     = 0;

		for ( $hop = 0; $hop < 4; $hop++ ) {
			$host = Rules::host( $url );

			if ( '' === $host ) {
				return array( 'unchecked', 0, $used );
			}

			if ( $host !== $own && ! $external ) {
				// After a redirect the site's own link works; where it leads is not asked for.
				return array( $hop ? 'ok' : 'external', 0, $used );
			}

			$args     = array(
				'timeout'             => 5,
				'redirection'         => 0,
				'user-agent'          => Not_Found::AGENT,
				'limit_response_size' => 1024,
			);
			$response = wp_safe_remote_head( $url, $args );
			++$used;

			if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 403, 405, 501 ), true ) ) {
				$response = wp_safe_remote_get( $url, $args );
				++$used;
			}

			if ( is_wp_error( $response ) ) {
				return array( 'silent', 0, $used );
			}

			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );

			if ( $code >= 300 && $code < 400 && '' !== $location ) {
				$url = \WP_Http::make_absolute_url( $location, $url );
				continue;
			}

			return array( Rules::verdict( $code ), $code, $used );
		}

		// Too many redirects.
		return array( 'error', 310, $used );
	}
}
