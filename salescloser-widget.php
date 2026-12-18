<?php

/**
 * SalesCloser Widget — plugin bootstrap.
 */

/**
 * Plugin Name: SalesCloser Widget
 * Description: Puts your SalesCloser AI agent on this site. Connect with your SalesCloser account, see your agents, choose the agent and the embed style (floating button, bottom bar, full screen, sidebar or inline), and change your assistant's settings inside wp-admin.
 * Version: 2.2.0
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: SalesCloser
 * Author URI: https://salescloser.ai
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: salescloser-widget
 * WC requires at least: 8.2
 * WC tested up to: 11.3
 */
if (! defined('ABSPATH')) {
    exit;
}

define('SALESCLOSER_WIDGET_VERSION', '2.2.0');
define('SALESCLOSER_WIDGET_FILE', __FILE__);

// The plugin never touches order storage, and its add-to-cart uses the Store API the blocks use.
add_action('before_woocommerce_init', function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', SALESCLOSER_WIDGET_FILE, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', SALESCLOSER_WIDGET_FILE, true);
    }
});

require_once __DIR__.'/includes/class-salescloser-widget-settings.php';
require_once __DIR__.'/includes/class-salescloser-widget-auth.php';
require_once __DIR__.'/includes/class-salescloser-widget-site-proof.php';
require_once __DIR__.'/includes/class-salescloser-widget.php';
require_once __DIR__.'/includes/class-salescloser-widget-embed-form.php';
require_once __DIR__.'/includes/class-salescloser-widget-overview.php';
require_once __DIR__.'/includes/class-salescloser-widget-overview-view.php';
require_once __DIR__.'/includes/class-salescloser-widget-admin-view.php';
require_once __DIR__.'/includes/class-salescloser-widget-admin.php';
require_once __DIR__.'/includes/class-salescloser-widget-assistant.php';
require_once __DIR__.'/includes/class-salescloser-widget-brand.php';
require_once __DIR__.'/includes/class-salescloser-widget-preview.php';
require_once __DIR__.'/includes/class-salescloser-widget-embed-options.php';
require_once __DIR__.'/includes/class-salescloser-widget-setup.php';
require_once __DIR__.'/includes/class-salescloser-widget-woocommerce.php';

// Each class registers its own hooks once: SalesCloser_Widget_Admin::init() runs at the end of
// its own file, so it is not called again here.
SalesCloser_Widget::init();
