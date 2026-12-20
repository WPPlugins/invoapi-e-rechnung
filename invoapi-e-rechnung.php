<?php
/**
 * Plugin Name:       invoapi E-Rechnung
 * Plugin URI:        https://invoapi.de/integrationen/woocommerce
 * Description:       Validated e-invoices (XRechnung, ZUGFeRD) for every WooCommerce order, created via invoapi.de and sent by email.
 * Version:           0.7.1
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            invoapi
 * Author URI:        https://invoapi.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       invoapi-e-rechnung
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.2
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

define( 'INVOAPI_WC_VERSION', '0.7.1' );
define( 'INVOAPI_WC_FILE', __FILE__ );
define( 'INVOAPI_WC_DIR', plugin_dir_path( __FILE__ ) );

require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-settings.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-api.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-invoice-builder.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-storage.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-mailer.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-invoices.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-checkout.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-order-admin.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-invoice-list.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-order-list.php';
require_once INVOAPI_WC_DIR . 'includes/class-invoapi-wc-customer.php';

// Before the WooCommerce check: updates must keep working even while WooCommerce is off.

// Works with WooCommerce's order tables (HPOS) as well as the classic post storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', INVOAPI_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', INVOAPI_WC_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Invoapi_WC_Storage', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
					if ( ! $screen || 'plugins' !== $screen->id ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'invoapi E-Rechnung benötigt WooCommerce. Bitte installieren und aktivieren Sie WooCommerce.', 'invoapi-e-rechnung' ) . '</p></div>';
				}
			);
			return;
		}
		Invoapi_WC_Settings::init();
		Invoapi_WC_Invoices::init();
		Invoapi_WC_Checkout::init();
		Invoapi_WC_Customer::init();
		if ( is_admin() ) {
			Invoapi_WC_Order_Admin::init();
			Invoapi_WC_Order_List::init();
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		$url = admin_url( 'admin.php?page=wc-settings&tab=' . Invoapi_WC_Settings::TAB );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Einstellungen', 'invoapi-e-rechnung' ) . '</a>' );
		return $links;
	}
);
