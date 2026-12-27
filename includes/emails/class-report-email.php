<?php
/**
 * A new report arrived.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * To the shop, at most 10 an hour and 50 a day.
 */
class Report_Email extends Shop_Email {

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->id          = 'megv_bl_report';
		$this->title       = __( 'New problem report', 'meg-broken-links' );
		$this->description = __( 'Sent to the shop when a visitor reports a problem, at most 10 an hour and 50 a day.', 'meg-broken-links' );

		parent::__construct();

		add_action( 'megv_bl_report_created', array( $this, 'trigger' ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] A problem was reported', 'meg-broken-links' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'A problem was reported', 'meg-broken-links' );
	}

	/**
	 * Preview text.
	 *
	 * @return string[]
	 */
	protected function sample() {
		return array( __( 'A link does not work', 'meg-broken-links' ), __( 'The link to the size guide opens an empty page.', 'meg-broken-links' ) );
	}

	/**
	 * Send.
	 *
	 * @param int $id Report.
	 * @return void
	 */
	public function trigger( $id ) {
		$row  = Store::row( 'report', $id );
		$hour = 'megv_bl_mail_' . gmdate( 'YmdH' );
		$sent = (int) get_transient( $hour );
		$day  = 'megv_bl_mailday_' . gmdate( 'Ymd' );
		$all  = (int) get_transient( $day );

		if ( ! $row || $sent >= 10 || $all >= 50 ) {
			return;
		}

		set_transient( $hour, $sent + 1, HOUR_IN_SECONDS );
		set_transient( $day, $all + 1, DAY_IN_SECONDS );

		$types       = Reports::types();
		$this->lines = array( isset( $types[ $row->type ] ) ? $types[ $row->type ] : $row->type, Rules::unlink_text( $row->message ) );

		if ( '' !== $row->page_path ) {
			$this->lines[] = home_url( $row->page_path );
		}

		$this->deliver();
		$this->lines = array();
	}
}
