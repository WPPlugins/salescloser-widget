<?php

/**
 * Uninstall: revokes this site's connection on the SalesCloser dashboard, deletes the store keys
 * that "Connect WooCommerce" made, then deletes every option and transient the plugin stored.
 */
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__.'/includes/class-salescloser-widget-settings.php';
require_once __DIR__.'/includes/class-salescloser-widget-auth.php';
require_once __DIR__.'/includes/class-salescloser-widget.php';
require_once __DIR__.'/includes/class-salescloser-widget-woocommerce.php';

SalesCloser_Widget_Auth::disconnect();
SalesCloser_Widget_WooCommerce::revoke_store_keys();

delete_option(SalesCloser_Widget_Settings::OPTION_BASE_URL);
delete_option(SalesCloser_Widget_Settings::OPTION_AGENT_UUID);
delete_option(SalesCloser_Widget_Settings::OPTION_EMBED);
delete_option(SalesCloser_Widget_Auth::OPTION_TOKENS);
delete_transient('salescloser_widget_connect_state');
delete_metadata('user', 0, 'salescloser_widget_setup_dismissed', '', true);

global $wpdb;
$salescloser_widget_like = $wpdb->esc_like('_transient_salescloser_widget_').'%';
$salescloser_widget_timeout_like = $wpdb->esc_like('_transient_timeout_salescloser_widget_').'%';
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $salescloser_widget_like, $salescloser_widget_timeout_like)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall clears this plugin's own pending-connect and notice transients, which have per-state names.
