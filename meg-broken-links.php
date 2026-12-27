<?php
/**
 * Plugin Name:          MEG Broken Link Reports for WooCommerce
 * Description:          Visitors report broken pages and downloads; missing addresses are counted and redirected; product links are checked in the background.
 * Version:              1.0.0
 * Requires at least:    7.1
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               MEG Venture
 * Author URI:           https://megventure.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          meg-broken-links
 * Domain Path:          /languages
 * WC requires at least: 10.0
 * WC tested up to:      11.4
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

define( 'MEGV_BL_VERSION', '1.0.0' );
define( 'MEGV_BL_FILE', __FILE__ );
define( 'MEGV_BL_PATH', plugin_dir_path( __FILE__ ) );

require_once MEGV_BL_PATH . 'includes/class-rules.php';
require_once MEGV_BL_PATH . 'includes/class-settings.php';
require_once MEGV_BL_PATH . 'includes/class-store.php';
require_once MEGV_BL_PATH . 'includes/class-reports.php';
require_once MEGV_BL_PATH . 'includes/class-storefront.php';
require_once MEGV_BL_PATH . 'includes/class-not-found.php';
require_once MEGV_BL_PATH . 'includes/class-suggestions.php';
require_once MEGV_BL_PATH . 'includes/class-scanner.php';
require_once MEGV_BL_PATH . 'includes/class-mail.php';
require_once MEGV_BL_PATH . 'includes/class-admin.php';
require_once MEGV_BL_PATH . 'includes/class-privacy.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MEGV_BL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MEGV_BL_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', __NAMESPACE__ . '\\missing_woocommerce_notice' );
			return;
		}

		add_action( 'init', array( Store::class, 'maybe_install' ), 5 );

		( new Settings() )->register();
		( new Reports() )->register();
		( new Storefront() )->register();
		( new Not_Found() )->register();
		( new Scanner() )->register();
		( new Mail() )->register();
		( new Privacy() )->register();

		if ( is_admin() ) {
			( new Admin() )->register();
		}
	}
);

register_activation_hook( __FILE__, array( Store::class, 'maybe_install' ) );

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'megv_bl' );
		}
	}
);

/**
 * Version of a style or script: the plugin version and the time the file last changed, so that a
 * reinstalled file is not served from a browser or CDN cache.
 *
 * @param string $path File, relative to the plugin folder.
 * @return string
 */
function asset_version( $path ) {
	$file = MEGV_BL_PATH . $path;

	return file_exists( $file ) ? MEGV_BL_VERSION . '.' . filemtime( $file ) : MEGV_BL_VERSION;
}

/**
 * Tell administrators that WooCommerce is needed.
 *
 * @return void
 */
function missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'MEG Broken Link Reports for WooCommerce needs WooCommerce to be installed and active.', 'meg-broken-links' )
	);
}
