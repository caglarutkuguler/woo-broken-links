<?php
/**
 * Personal data of reports: export, erase, policy text.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table.

/**
 * The 404 log holds no personal data; reports do.
 */
class Privacy {

	const BATCH = 50;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action( 'admin_init', array( $this, 'policy' ) );
		add_action( 'deleted_user', array( $this, 'user_deleted' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function exporters( $exporters ) {
		$exporters['meg-broken-links'] = array(
			'exporter_friendly_name' => __( 'Problem reports', 'meg-broken-links' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function erasers( $erasers ) {
		$erasers['meg-broken-links'] = array(
			'eraser_friendly_name' => __( 'Problem reports', 'meg-broken-links' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Reports of a person, one batch.
	 *
	 * @param string $email  Address.
	 * @param int    $offset Rows to skip.
	 * @return object[]
	 */
	private function reports( $email, $offset ) {
		global $wpdb;

		$user = get_user_by( 'email', $email );

		// A guest may report a download of an order without typing an address: the order has it.
		$orders = '' === (string) $email ? array() : wc_get_orders(
			array(
				'billing_email' => $email,
				'limit'         => -1,
				'return'        => 'ids',
			)
		);
		$orders = $orders ? array_map( 'absint', $orders ) : array( 0 );
		$marks  = implode( ',', array_fill( 0, count( $orders ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are an array.
		return $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $marks holds only %d.
				"SELECT * FROM %i WHERE email = %s OR ( user_id > 0 AND user_id = %d ) OR ( user_id = 0 AND email = '' AND order_id > 0 AND order_id IN ($marks) ) ORDER BY id LIMIT %d OFFSET %d",
				array_merge( array( Store::table( 'report' ), $email, $user ? $user->ID : 0 ), $orders, array( self::BATCH, $offset ) )
			)
		);
	}

	/**
	 * Export.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page from 1.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$rows  = $this->reports( $email, ( max( 1, (int) $page ) - 1 ) * self::BATCH );
		$types = Reports::types();
		$data  = array();

		foreach ( $rows as $row ) {
			$fields = array(
				__( 'Date (UTC)', 'meg-broken-links' )    => $row->created_at,
				__( 'Problem', 'meg-broken-links' )       => isset( $types[ $row->type ] ) ? $types[ $row->type ] : $row->type,
				__( 'Message', 'meg-broken-links' )       => $row->message,
				__( 'Page', 'meg-broken-links' )          => $row->page_path,
				__( 'E-mail', 'meg-broken-links' )        => $row->email,
				__( 'Consent (UTC)', 'meg-broken-links' ) => (string) $row->consent_at,
				__( 'Order', 'meg-broken-links' )         => $row->order_id ? $row->order_id : '',
			);
			$item   = array();

			foreach ( $fields as $name => $value ) {
				if ( '' !== (string) $value ) {
					$item[] = array(
						'name'  => $name,
						'value' => (string) $value,
					);
				}
			}

			$data[] = array(
				'group_id'    => 'megv-bl-reports',
				'group_label' => __( 'Problem reports', 'meg-broken-links' ),
				'item_id'     => 'megv-bl-report-' . $row->id,
				'data'        => $item,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::BATCH,
		);
	}

	/**
	 * Erase. Deleted rows leave the next batch at the start, so no offset is used.
	 *
	 * @param string $email Address.
	 * @return array
	 */
	public function erase( $email ) {
		$rows = $this->reports( $email, 0 );

		foreach ( $rows as $row ) {
			Store::delete( 'report', $row->id );
		}

		return array(
			'items_removed'  => count( $rows ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $rows ) < self::BATCH,
		);
	}

	/**
	 * A deleted account leaves no link behind.
	 *
	 * @param int $user_id User.
	 * @return void
	 */
	public function user_deleted( $user_id ) {
		global $wpdb;

		$wpdb->update(
			Store::table( 'report' ),
			array(
				'user_id' => 0,
				'visitor' => '',
			),
			array( 'user_id' => (int) $user_id )
		);
	}

	/**
	 * Suggested policy text.
	 *
	 * @return void
	 */
	public function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'MEG Broken Link Reports for WooCommerce',
				wp_kses_post( '<p>' . __( 'When you report a problem, we store what you write, the page, the time, your account or (if you give it) your e-mail address, and a random number kept in a cookie for 30 days to limit misuse. Reports are deleted after the retention period. Addresses that were not found are counted without IP addresses or browser names.', 'meg-broken-links' ) . '</p>' )
			);
		}
	}
}
