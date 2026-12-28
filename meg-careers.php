<?php
/**
 * Plugin Name:          MEG Careers – Job Listings & Applications
 * Description:          Publish job openings, take applications with a CV upload and handle them in the dashboard. Works with or without WooCommerce.
 * Version:              1.0.1
 * Requires at least:    7.1
 * Requires PHP:         7.4
 * Author:               MEG Venture
 * Author URI:           https://megventure.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          meg-careers
 * Domain Path:          /languages
 * WC tested up to:      11.4
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

define( 'MEGV_JB_VERSION', '1.0.1' );
define( 'MEGV_JB_FILE', __FILE__ );
define( 'MEGV_JB_PATH', plugin_dir_path( __FILE__ ) );

require_once MEGV_JB_PATH . 'includes/class-rules.php';
require_once MEGV_JB_PATH . 'includes/class-settings.php';
require_once MEGV_JB_PATH . 'includes/class-storage.php';
require_once MEGV_JB_PATH . 'includes/class-jobs.php';
require_once MEGV_JB_PATH . 'includes/class-applications.php';
require_once MEGV_JB_PATH . 'includes/class-mailer.php';
require_once MEGV_JB_PATH . 'includes/class-form.php';
require_once MEGV_JB_PATH . 'includes/class-frontend.php';
require_once MEGV_JB_PATH . 'includes/class-admin.php';
require_once MEGV_JB_PATH . 'includes/class-privacy.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MEGV_JB_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MEGV_JB_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		( new Jobs() )->register();
		( new Applications() )->register();
		( new Form() )->register();
		( new Frontend() )->register();
		( new Privacy() )->register();

		if ( is_admin() ) {
			( new Settings() )->register();
			( new Admin() )->register();
		}
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		( new Jobs() )->register_types();
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( Applications::CRON );
		flush_rewrite_rules();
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
	$file = MEGV_JB_PATH . $path;

	return file_exists( $file ) ? MEGV_JB_VERSION . '.' . filemtime( $file ) : MEGV_JB_VERSION;
}
