<?php
/**
 * E-mails to the shop and the daily task.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table.

/**
 * Registers the e-mail classes and runs the daily clean up, weekly summary and weekly check.
 */
class Mail {

	const DAILY = 'megv_bl_daily';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_email_classes', array( $this, 'classes' ) );
		add_action( 'init', array( $this, 'schedule' ), 20 );
		add_action( self::DAILY, array( $this, 'daily' ) );
	}

	/**
	 * Add the e-mails.
	 *
	 * @param array $emails E-mails.
	 * @return array
	 */
	public function classes( $emails ) {
		require_once MEGV_BL_PATH . 'includes/emails/class-shop-email.php';
		require_once MEGV_BL_PATH . 'includes/emails/class-report-email.php';
		require_once MEGV_BL_PATH . 'includes/emails/class-summary-email.php';
		require_once MEGV_BL_PATH . 'includes/emails/class-limit-email.php';

		$emails['megv_bl_report']  = new Report_Email();
		$emails['megv_bl_summary'] = new Summary_Email();
		$emails['megv_bl_limit']   = new Limit_Email();

		return $emails;
	}

	/**
	 * Plan the daily task.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::DAILY, array(), 'megv_bl' ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::DAILY, array(), 'megv_bl' );
		}
	}

	/**
	 * Clean up; once a week the summary and the check, when switched on.
	 *
	 * @return void
	 */
	public function daily() {
		Store::purge();

		WC()->mailer();
		do_action( 'megv_bl_weekly_summary' );

		$state = Scanner::state();

		if ( Settings::on( 'weekly_scan' ) && ! $state['running'] && $state['started'] < time() - WEEK_IN_SECONDS + HOUR_IN_SECONDS ) {
			Scanner::start();
		}
	}
}
