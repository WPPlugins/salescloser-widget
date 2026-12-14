<?php

/**
 * The first-run path: until the site is connected, the Plugins screen shows
 * "Finish setting up SalesCloser". Each admin can dismiss that notice for themselves.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The setup notice.
 */
final class SalesCloser_Widget_Setup
{
    const DISMISSED_META = 'salescloser_widget_setup_dismissed';

    const DISMISS_ACTION = 'salescloser_widget_dismiss_setup';

    /**
     * Registers the hooks.
     */
    public static function init(): void
    {
        add_action('admin_notices', [__CLASS__, 'notice']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_action('wp_ajax_'.self::DISMISS_ACTION, [__CLASS__, 'dismiss']);
    }

    /**
     * Whether the site still needs the setup: not connected, and no saved agent shows.
     */
    public static function needs_setup(): bool
    {
        return ! SalesCloser_Widget_Auth::is_connected() && ! SalesCloser_Widget_Settings::connected();
    }

    /**
     * Whether the notice shows to the current user on the current screen: the Plugins screen
     * only, as the WooCommerce.com notices guideline asks (never on the Dashboard).
     */
    public static function shows_notice(): bool
    {
        if (! current_user_can('manage_options') || ! self::needs_setup()) {
            return false;
        }

        if (get_user_meta(get_current_user_id(), self::DISMISSED_META, true)) {
            return false;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen !== null && $screen->id === 'plugins';
    }

    /**
     * "Finish setting up SalesCloser" with one button to the plugin page.
     */
    public static function notice(): void
    {
        if (! self::shows_notice()) {
            return;
        }
        ?>
		<div class="notice notice-info is-dismissible" data-scw-setup-notice data-nonce="<?php echo esc_attr(wp_create_nonce(self::DISMISS_ACTION)); ?>">
			<p><strong><?php echo esc_html__('Finish setting up SalesCloser', 'salescloser-widget'); ?></strong></p>
			<p><?php echo esc_html__('Connect your account to put your AI agent on this site. It takes about a minute.', 'salescloser-widget'); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url(SalesCloser_Widget_Admin::page_url()); ?>"><?php echo esc_html__('Finish setup', 'salescloser-widget'); ?></a></p>
		</div>
		<?php
    }

    /**
     * The small script that remembers the dismissal, only where the notice shows.
     */
    public static function enqueue(): void
    {
        if (! self::shows_notice()) {
            return;
        }

        wp_enqueue_script('salescloser-widget-notice', plugins_url('assets/notice.js', SALESCLOSER_WIDGET_FILE), [], SALESCLOSER_WIDGET_VERSION, true);
    }

    /**
     * The dismissal, for the current user only.
     */
    public static function dismiss(): void
    {
        check_ajax_referer(self::DISMISS_ACTION);

        if (! current_user_can('manage_options')) {
            wp_send_json_error([], 403);
        }

        update_user_meta(get_current_user_id(), self::DISMISSED_META, 1);
        wp_send_json_success();
    }
}

SalesCloser_Widget_Setup::init();
