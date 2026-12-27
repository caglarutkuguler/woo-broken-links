<?php
/**
 * Reports are being refused.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * To the shop, at most once a day.
 */
class Limit_Email extends Shop_Email {

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->id          = 'megv_bl_limit';
		$this->title       = __( 'Problem reports refused', 'meg-broken-links' );
		$this->description = __( 'Sent to the shop when the hourly limit or the largest number of kept reports is reached, at most once a day.', 'meg-broken-links' );

		parent::__construct();

		add_action( 'megv_bl_reports_refused', array( $this, 'trigger' ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Problem reports are being refused', 'meg-broken-links' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Problem reports are being refused', 'meg-broken-links' );
	}

	/**
	 * Preview text.
	 *
	 * @return string[]
	 */
	protected function sample() {
		return array( __( 'A limit was reached, so some visitors were told that their report was not saved. This can be a wave of spam. Check the reports, mark or delete the unwanted ones, and change the limits in the settings if needed.', 'meg-broken-links' ) );
	}

	/**
	 * Send.
	 *
	 * @return void
	 */
	public function trigger() {
		$this->deliver();
	}
}
