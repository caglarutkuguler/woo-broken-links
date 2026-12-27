<?php
/**
 * WooCommerce > Settings > Products > Link reports.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and their defaults.
 */
class Settings {

	const SECTION = 'megv_bl';

	const DEFAULTS = array(
		'product_button'  => 'yes',
		'notfound_button' => 'yes',
		'footer_link'     => 'no',
		'guests'          => 'yes',
		'ask_email'       => 'yes',
		'consent_text'    => '',
		'log_404'         => 'yes',
		'log_bots'        => 'yes',
		'keep_query'      => 'no',
		'ignore'          => "*.php\n*.map\n/favicon.ico\n/apple-touch-icon*\n/wp-admin*\n/wp-includes/*\n/wp-login*\n/.env*\n/.git*\n/.well-known/*\n/phpmyadmin*\n/cgi-bin/*",
		'max_404'         => '5000',
		'days_404'        => '90',
		'max_reports'     => '5000',
		'days_reports'    => '365',
		'hourly_reports'  => '60',
		'external'        => 'no',
		'weekly_scan'     => 'no',
		'delete_data'     => 'no',
	);

	/**
	 * Number settings: lowest, highest, default.
	 */
	const NUMBERS = array(
		'hourly_reports' => array( 5, 1000, 60 ),
		'max_404'        => array( 100, 100000, 5000 ),
		'days_404'       => array( 1, 3650, 90 ),
		'max_reports'    => array( 100, 100000, 5000 ),
		'days_reports'   => array( 1, 3650, 365 ),
	);

	/**
	 * One setting.
	 *
	 * @param string $key Key without prefix.
	 * @return string
	 */
	public static function get( $key ) {
		return (string) get_option( 'megv_bl_' . $key, self::DEFAULTS[ $key ] );
	}

	/**
	 * A yes/no setting.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * A number setting.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	public static function number( $key ) {
		list( $min, $max, $fallback ) = self::NUMBERS[ $key ];

		return Rules::bounded( self::get( $key ), $min, $max, $fallback );
	}

	/**
	 * Text of the consent box.
	 *
	 * @return string
	 */
	public static function consent_text() {
		$text = trim( self::get( 'consent_text' ) );

		return '' !== $text ? $text : __( 'I agree that my e-mail address is used to contact me about this report.', 'meg-broken-links' );
	}

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_get_sections_products', array( $this, 'section' ) );
		add_filter( 'woocommerce_get_settings_products', array( $this, 'settings' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MEGV_BL_FILE ), array( $this, 'action_links' ) );

		foreach ( self::NUMBERS as $key => $limits ) {
			add_filter( 'woocommerce_admin_settings_sanitize_option_megv_bl_' . $key, array( $this, 'sanitize_number' ), 10, 2 );
		}
	}

	/**
	 * Keep numbers inside their limits.
	 *
	 * @param mixed $value  Value.
	 * @param array $option Field.
	 * @return string
	 */
	public function sanitize_number( $value, $option ) {
		$key = substr( $option['id'], strlen( 'megv_bl_' ) );

		list( $min, $max, $fallback ) = self::NUMBERS[ $key ];

		return (string) Rules::bounded( is_scalar( $value ) ? $value : '', $min, $max, $fallback );
	}

	/**
	 * Add the section.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public function section( $sections ) {
		$sections[ self::SECTION ] = __( 'Link reports', 'meg-broken-links' );

		return $sections;
	}

	/**
	 * A check box.
	 *
	 * @param string $key   Key.
	 * @param string $title Title.
	 * @param string $desc  Label.
	 * @return array
	 */
	private function box( $key, $title, $desc ) {
		return array(
			'id'      => 'megv_bl_' . $key,
			'title'   => $title,
			'desc'    => $desc,
			'type'    => 'checkbox',
			'default' => self::DEFAULTS[ $key ],
		);
	}

	/**
	 * A number box.
	 *
	 * @param string $key   Key.
	 * @param string $title Title.
	 * @param string $desc  Help.
	 * @return array
	 */
	private function count_field( $key, $title, $desc ) {
		return array(
			'id'                => 'megv_bl_' . $key,
			'title'             => $title,
			'desc'              => $desc,
			'type'              => 'number',
			'default'           => self::DEFAULTS[ $key ],
			'css'               => 'width:8em',
			'custom_attributes' => array(
				'min'  => self::NUMBERS[ $key ][0],
				'max'  => self::NUMBERS[ $key ][1],
				'step' => 1,
			),
		);
	}

	/**
	 * Fields of the section.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Section.
	 * @return array
	 */
	public function settings( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		return array(
			array(
				'id'    => 'megv_bl_reports_title',
				'type'  => 'title',
				'title' => __( 'Problem reports', 'meg-broken-links' ),
				'desc'  => __( 'The shortcode [megv_report_problem] adds the button anywhere else. Customers also find it next to their downloads in My account.', 'meg-broken-links' ),
			),
			$this->box( 'product_button', __( 'Product pages', 'meg-broken-links' ), __( 'Show the report button on product pages', 'meg-broken-links' ) ),
			$this->box( 'notfound_button', __( '"Page not found" page', 'meg-broken-links' ), __( 'Show the report button on the page not found page', 'meg-broken-links' ) ),
			$this->box( 'footer_link', __( 'All pages', 'meg-broken-links' ), __( 'Show a report link at the bottom of every page', 'meg-broken-links' ) ),
			$this->box( 'guests', __( 'Guests', 'meg-broken-links' ), __( 'Let visitors report without an account', 'meg-broken-links' ) ),
			$this->box( 'ask_email', __( 'E-mail address', 'meg-broken-links' ), __( 'Offer guests an optional e-mail field', 'meg-broken-links' ) ),
			array(
				'id'          => 'megv_bl_consent_text',
				'title'       => __( 'Consent text', 'meg-broken-links' ),
				'type'        => 'textarea',
				'default'     => '',
				'css'         => 'width:400px;max-width:100%;height:70px',
				'placeholder' => __( 'I agree that my e-mail address is used to contact me about this report.', 'meg-broken-links' ),
			),
			$this->count_field( 'hourly_reports', __( 'Most new reports an hour', 'meg-broken-links' ), __( 'For all visitors together. Above it, visitors are told that their report was not saved, and the shop gets one e-mail a day. Identical reports are counted on one row.', 'meg-broken-links' ) ),
			$this->count_field( 'max_reports', __( 'Most reports kept', 'meg-broken-links' ), __( 'When full, finished, spam and duplicate reports are removed first.', 'meg-broken-links' ) ),
			$this->count_field( 'days_reports', __( 'Delete reports after (days)', 'meg-broken-links' ), '' ),
			array(
				'id'   => 'megv_bl_reports_title',
				'type' => 'sectionend',
			),
			array(
				'id'    => 'megv_bl_404_title',
				'type'  => 'title',
				'title' => __( 'Page not found log', 'meg-broken-links' ),
				'desc'  => __( 'IP addresses and browser names are never stored. A page served by a full-page cache is not counted again until the cache expires.', 'meg-broken-links' ),
			),
			$this->box( 'log_404', __( 'Log', 'meg-broken-links' ), __( 'Count visits to addresses that are not found', 'meg-broken-links' ) ),
			$this->box( 'log_bots', __( 'Robots', 'meg-broken-links' ), __( 'Also count visits of search engines and other robots, in their own column', 'meg-broken-links' ) ),
			$this->box( 'keep_query', __( 'Query strings', 'meg-broken-links' ), __( 'Keep the part after "?" (e-mail addresses, keys and similar values are hidden)', 'meg-broken-links' ) ),
			array(
				'id'      => 'megv_bl_ignore',
				'title'   => __( 'Never log', 'meg-broken-links' ),
				'desc'    => __( 'One pattern per line; * stands for any characters.', 'meg-broken-links' ),
				'type'    => 'textarea',
				'default' => self::DEFAULTS['ignore'],
				'css'     => 'width:400px;max-width:100%;height:200px',
			),
			$this->count_field( 'max_404', __( 'Most addresses kept', 'meg-broken-links' ), __( 'When full, the least visited and oldest addresses are removed.', 'meg-broken-links' ) ),
			$this->count_field( 'days_404', __( 'Forget addresses not visited for (days)', 'meg-broken-links' ), '' ),
			array(
				'id'   => 'megv_bl_404_title',
				'type' => 'sectionend',
			),
			array(
				'id'    => 'megv_bl_scan_title',
				'type'  => 'title',
				'title' => __( 'Link check', 'meg-broken-links' ),
				'desc'  => __( 'Checks the links and images of product descriptions and the files of downloadable products, a few at a time in the background.', 'meg-broken-links' ),
			),
			$this->box( 'external', __( 'Other sites', 'meg-broken-links' ), __( 'Also send requests to addresses on other sites (your server contacts them)', 'meg-broken-links' ) ),
			$this->box( 'weekly_scan', __( 'Schedule', 'meg-broken-links' ), __( 'Run the check every week', 'meg-broken-links' ) ),
			$this->box( 'delete_data', __( 'Uninstall', 'meg-broken-links' ), __( 'Delete reports, logs, redirects and settings when the plugin is deleted', 'meg-broken-links' ) ),
			array(
				'id'   => 'megv_bl_scan_title',
				'type' => 'sectionend',
			),
		);
	}

	/**
	 * Links in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION ) ),
				esc_html__( 'Settings', 'meg-broken-links' )
			)
		);

		return $links;
	}
}
