<?php
/**
 * Weekly summary.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.

/**
 * Off until the shop switches it on.
 */
class Summary_Email extends Shop_Email {

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->id          = 'megv_bl_summary';
		$this->title       = __( 'Weekly link summary', 'meg-broken-links' );
		$this->description = __( 'Open reports and the most visited missing addresses of the week. Not sent when there is nothing to report.', 'meg-broken-links' );

		parent::__construct();

		add_action( 'megv_bl_weekly_summary', array( $this, 'trigger' ) );
	}

	/**
	 * Off by default.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		parent::init_form_fields();

		$this->form_fields['enabled']['default'] = 'no';
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Broken links this week', 'meg-broken-links' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Broken links this week', 'meg-broken-links' );
	}

	/**
	 * Preview text.
	 *
	 * @return string[]
	 */
	protected function sample() {
		return array( __( 'Open reports: 2', 'meg-broken-links' ), '/old-page (14)' );
	}

	/**
	 * Send when a week has passed and there is something to say.
	 *
	 * @return void
	 */
	public function trigger() {
		global $wpdb;

		if ( ! $this->is_enabled() || (int) get_option( 'megv_bl_summary_sent' ) > time() - WEEK_IN_SECONDS + HOUR_IN_SECONDS ) {
			return;
		}

		$open = Store::count( 'report', 'status', 'open' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT path, hits FROM %i WHERE status = 'new' AND hits > 0 AND last_seen > %s ORDER BY hits DESC LIMIT 10", Store::table( 'missing' ), Store::now( WEEK_IN_SECONDS ) ) );

		if ( ! $open && ! $rows ) {
			return;
		}

		/* translators: %d: number of reports. */
		$this->lines = array( sprintf( __( 'Open reports: %d', 'meg-broken-links' ), $open ) );

		if ( $rows ) {
			$this->lines[] = __( 'Missing addresses visited this week, with their total visits:', 'meg-broken-links' );

			foreach ( $rows as $row ) {
				$this->lines[] = $row->path . ' (' . (int) $row->hits . ')';
			}
		}

		update_option( 'megv_bl_summary_sent', time(), false );
		$this->deliver();
		$this->lines = array();
	}
}
