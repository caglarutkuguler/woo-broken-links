<?php
/**
 * Addresses that are not found: redirect them, or count them.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing happens for pages that exist.
 */
class Not_Found {

	/**
	 * User agent mark of the plugin's own link check.
	 */
	const AGENT = 'MEGVLinkCheck';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		// Before WordPress guesses an address for a missing page.
		add_action( 'template_redirect', array( $this, 'redirect' ), 5 );
		// After every redirect of WordPress and other plugins had its chance.
		add_action( 'template_redirect', array( $this, 'record' ), 999 );
	}

	/**
	 * The current request, when it is a page view that was not found.
	 *
	 * @return array|null Path and raw query.
	 */
	private function request() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';

		if ( ! is_404() || ! in_array( $method, array( 'get', 'head' ), true ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalized by Rules::split(); sanitizing would change the address.
		return Rules::split( wp_unslash( $_SERVER['REQUEST_URI'] ), (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	}

	/**
	 * Robot or not.
	 *
	 * @return string The user agent, only looked at.
	 */
	private function agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/**
	 * Whether the browser fetches the page ahead of a click.
	 *
	 * @return bool
	 */
	private static function prefetch() {
		return isset( $_SERVER['HTTP_SEC_PURPOSE'] ) || isset( $_SERVER['HTTP_PURPOSE'] ) || isset( $_SERVER['HTTP_X_MOZ'] );
	}

	/**
	 * Follow a redirect of the shop manager.
	 *
	 * @return void
	 */
	public function redirect() {
		$request = $this->request();

		if ( ! $request ) {
			return;
		}

		list( $path, $query ) = $request;

		$found = '' !== $query ? Store::redirect_for( Rules::lower( $path . '?' . $query ) ) : null;
		$found = $found ? $found : Store::redirect_for( Rules::lower( $path ) );

		if ( ! $found ) {
			return;
		}

		// The stored target is a path on this site; check again before use.
		$target = Rules::internal_target( $found->target, home_url() );

		if ( '' === $target || Rules::key( $target ) === Rules::key( $path ) ) {
			return;
		}

		// Neither the link check nor a browser fetching ahead of a click used the redirect.
		if ( false === strpos( $this->agent(), self::AGENT ) && ! self::prefetch() ) {
			Store::count_redirect( (int) $found->id );
		}

		wp_safe_redirect( home_url( $target ), 301, 'MEG Broken Link Reports' );
		exit;
	}

	/**
	 * Count the visit.
	 *
	 * @return void
	 */
	public function record() {
		if ( ! Settings::on( 'log_404' ) || is_favicon() || is_robots() ) {
			return;
		}

		$request = $this->request();
		$agent   = $this->agent();

		if ( ! $request || false !== strpos( $agent, self::AGENT ) ) {
			return;
		}

		// Browsers fetching pages ahead of a click are not visits.
		if ( self::prefetch() ) {
			return;
		}

		list( $path, $query ) = $request;

		if ( Rules::ignored( $path, preg_split( '/\R/', Settings::get( 'ignore' ) ) ) ) {
			return;
		}

		$bot = Rules::is_bot( $agent );

		if ( $bot && ! Settings::on( 'log_bots' ) ) {
			return;
		}

		$stored = Rules::mask_path( $path );

		if ( Settings::on( 'keep_query' ) ) {
			$masked  = Rules::mask_query( $query );
			$stored .= '' !== $masked ? '?' . $masked : '';
		}

		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$host     = Rules::host( $referrer );
		$internal = '' !== $host && Rules::host( home_url() ) === $host;
		$clean    = '';

		if ( '' !== $host ) {
			$clean = $host . Rules::mask_path( (string) rawurldecode( (string) wp_parse_url( $referrer, PHP_URL_PATH ) ) );
			$clean = Rules::cut( 'https://' . $clean, 500 );
		}

		Store::count_missing( Rules::cut( $stored, 1600 ), $bot, $internal, $clean, Settings::number( 'max_404' ) );
	}
}
