<?php

/**
 * The plugin page (Settings → SalesCloser Widget): "Connect with SalesCloser" runs the OAuth
 * flow; once connected, the page shows the site status, the workspace's agents as cards, the embed
 * style picker and links into the dashboard. OAuth connect is the only way to connect.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The plugin page and its form handlers.
 */
final class SalesCloser_Widget_Admin
{
    const PAGE = 'salescloser-widget';

    const HOOK = 'settings_page_salescloser-widget';

    const NOTICE_TRANSIENT = 'salescloser_widget_notice_';

    /**
     * Registers the admin hooks.
     */
    public static function init(): void
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'handle_return']);
        add_action('admin_post_salescloser_widget_connect', [__CLASS__, 'handle_connect']);
        add_action('admin_post_salescloser_widget_save', [__CLASS__, 'handle_save']);
        add_action('wp_ajax_salescloser_widget_save', [__CLASS__, 'handle_save']);
        add_action('admin_post_salescloser_widget_disconnect', [__CLASS__, 'handle_disconnect']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_filter('plugin_action_links_'.plugin_basename(SALESCLOSER_WIDGET_FILE), [__CLASS__, 'action_links']);
    }

    /**
     * The page under Settings. Its address is the OAuth redirect URI every site registers.
     */
    public static function menu(): void
    {
        add_options_page(
            __('SalesCloser Widget', 'salescloser-widget'),
            __('SalesCloser Widget', 'salescloser-widget'),
            'manage_options',
            self::PAGE,
            [__CLASS__, 'render']
        );
    }

    /**
     * A "Settings" link to the page in the plugin's row on the Plugins screen.
     *
     * @param  array  $links  The row's action links.
     */
    public static function action_links(array $links): array
    {
        return ['settings' => '<a href="'.esc_url(self::page_url()).'">'.esc_html__('Settings', 'salescloser-widget').'</a>'] + $links;
    }

    /**
     * The page's stylesheet and script, on this page only.
     *
     * @param  string  $hook  The admin page hook.
     */
    public static function enqueue(string $hook): void
    {
        if ($hook !== self::HOOK) {
            return;
        }

        wp_enqueue_style('salescloser-widget-admin', plugins_url('assets/admin.css', SALESCLOSER_WIDGET_FILE), [], SALESCLOSER_WIDGET_VERSION);
        wp_enqueue_script('salescloser-widget-admin', plugins_url('assets/admin.js', SALESCLOSER_WIDGET_FILE), [], SALESCLOSER_WIDGET_VERSION, true);
    }

    /**
     * The page markup.
     */
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $notice = self::take_notice();
        echo '<div class="wrap scw">';
        SalesCloser_Widget_Admin_View::header();
        self::render_notice($notice, 'page');

        if (SalesCloser_Widget_Auth::is_connected()) {
            SalesCloser_Widget_Admin_View::connected($notice);
        } else {
            SalesCloser_Widget_Admin_View::welcome();
        }

        do_action('salescloser_widget_admin_sections', SalesCloser_Widget_Auth::is_connected());

        SalesCloser_Widget_Admin_View::connection();
        echo '</div>';
    }

    /**
     * "Connect with SalesCloser": registers the site's client and sends the owner to the consent
     * screen on the dashboard that SalesCloser_Widget_Auth::dashboard_url() names.
     */
    public static function handle_connect(): void
    {
        self::guard('salescloser_widget_connect');

        $authorize = SalesCloser_Widget_Auth::start(SalesCloser_Widget_Auth::dashboard_url());

        if (is_wp_error($authorize)) {
            self::back('error', $authorize->get_error_message());
        }

        add_filter('allowed_redirect_hosts', [__CLASS__, 'allow_dashboard_host']);
        wp_safe_redirect($authorize);
        exit;
    }

    /**
     * Lets wp_safe_redirect() reach the dashboard host, the one external host connect sends to.
     *
     * @param  array  $hosts  The allowed hosts.
     */
    public static function allow_dashboard_host(array $hosts): array
    {
        $host = wp_parse_url(SalesCloser_Widget_Auth::dashboard_url(), PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $hosts[] = $host;
        }

        return $hosts;
    }

    /**
     * The return from the consent screen. The state, stored with the user who started the flow,
     * stands in for a nonce: the dashboard echoes it back and cannot carry one of ours.
     */
    public static function handle_return(): void
    {
        if (! isset($_GET['page'], $_GET['state']) || $_GET['page'] !== self::PAGE || ! current_user_can('manage_options')) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the OAuth state is the CSRF check (RFC 6749 10.12).
            return;
        }
        if (! isset($_GET['code']) && ! isset($_GET['error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
            return;
        }

        $state = sanitize_text_field(wp_unslash((string) $_GET['state'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
        if (isset($_GET['error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
            delete_transient(SalesCloser_Widget_Auth::PENDING_PREFIX.md5($state));
            self::back('error', __('The connection was not approved. Nothing changed on this site.', 'salescloser-widget'));
        }

        $result = SalesCloser_Widget_Auth::complete(sanitize_text_field(wp_unslash((string) $_GET['code'])), $state); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
        if (is_wp_error($result)) {
            self::back('error', $result->get_error_message());
        }

        self::back('success', __('You are connected. Pick the agent and how it shows, then save.', 'salescloser-widget'));
    }

    /**
     * Save: the dashboard stores the choice, and the answer becomes the local copy the front end
     * renders. The page script posts here through admin-ajax and gets JSON back; without the
     * script the form posts through admin-post and the page reloads with the message.
     */
    public static function handle_save(): void
    {
        self::guard('salescloser_widget_save');
        // The nonce is verified inside guard() too; this explicit call keeps the form-data
        // handling and its nonce verification in the same function (Plugin Check reads it here).
        check_admin_referer('salescloser_widget_save');

        $mode = isset($_POST['salescloser_mode']) ? sanitize_key(wp_unslash($_POST['salescloser_mode'])) : 'floating';
        $position_field = 'salescloser_position_'.$mode;
        $body = [
            'agent_uuid' => isset($_POST['salescloser_agent']) ? sanitize_text_field(wp_unslash($_POST['salescloser_agent'])) : '',
            'mode' => $mode,
            'position' => isset($_POST[$position_field]) ? sanitize_text_field(wp_unslash($_POST[$position_field])) : null,
            'open_by_default' => ! empty($_POST['salescloser_open_by_default']),
            'width' => isset($_POST['salescloser_width_'.$mode]) ? sanitize_text_field(wp_unslash($_POST['salescloser_width_'.$mode])) : null,
            'height' => isset($_POST['salescloser_height']) ? sanitize_text_field(wp_unslash($_POST['salescloser_height'])) : null,
            // The credit link shows on the public site only when the admin ticks this box.
            'show_credit' => ! empty($_POST['salescloser_show_credit']),
        ];

        $saved = SalesCloser_Widget_Auth::api('PUT', 'site/embed', $body);
        if (is_wp_error($saved)) {
            self::back('error', $saved->get_error_message(), 'save');
        }

        $site = isset($saved['site']) && is_array($saved['site']) ? $saved['site'] : [];
        SalesCloser_Widget_Overview::forget();
        SalesCloser_Widget_Settings::save(SalesCloser_Widget_Auth::dashboard_url(), (string) ($site['agent_uuid'] ?? ''));
        SalesCloser_Widget_Settings::save_embed($site['embed'] ?? []);

        self::back('success', __('Saved. Your site shows this agent now.', 'salescloser-widget'), 'save', SalesCloser_Widget_Admin_View::site_status($site));
    }

    /**
     * Disconnect: revokes the tokens on the dashboard and forgets them. The widget keeps showing
     * the last saved agent until the owner deactivates the plugin.
     */
    public static function handle_disconnect(): void
    {
        self::guard('salescloser_widget_disconnect');

        SalesCloser_Widget_Overview::forget();
        SalesCloser_Widget_Auth::disconnect();
        SalesCloser_Widget_WooCommerce::revoke_store_keys();

        self::back('success', __('This site is disconnected from SalesCloser.', 'salescloser-widget'));
    }

    /**
     * The URL of this page.
     */
    public static function page_url(): string
    {
        return admin_url('options-general.php?page='.self::PAGE);
    }

    /**
     * The notice the last action left, once, for the current user.
     *
     * @return array{type: string, message: string, context: string}|null
     */
    public static function take_notice(): ?array
    {
        $key = self::NOTICE_TRANSIENT.get_current_user_id();
        $notice = get_transient($key);
        if (! is_array($notice)) {
            return null;
        }
        delete_transient($key);

        return [
            'type' => $notice['type'] === 'error' ? 'error' : 'success',
            'message' => (string) $notice['message'],
            'context' => (string) ($notice['context'] ?? 'page'),
        ];
    }

    /**
     * Prints a notice when it belongs to this place on the page.
     *
     * @param  array|null  $notice  The notice from take_notice().
     * @param  string  $context  page (under the header) or save (in the save bar).
     */
    public static function render_notice(?array $notice, string $context): void
    {
        if ($notice === null || $notice['context'] !== $context) {
            return;
        }

        if ($context === 'save') {
            echo esc_html($notice['message']);

            return;
        }

        $role = $notice['type'] === 'error' ? 'alert' : 'status';
        echo '<div class="scw-notice scw-notice-'.esc_attr($notice['type']).'" role="'.esc_attr($role).'"><p>'.esc_html($notice['message']).'</p></div>';
    }

    /**
     * Stops a form post without the capability or the nonce.
     *
     * @param  string  $action  The nonce action.
     */
    private static function guard(string $action): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to change these settings.', 'salescloser-widget'), '', ['response' => 403]);
        }

        check_admin_referer($action);
    }

    /**
     * Back to the page with a notice for the current user, or the JSON answer for the page script.
     *
     * @param  string  $type  success or error.
     * @param  string  $message  The notice text.
     * @param  string  $context  Where the page shows it: page or save.
     * @param  array  $status  The site status, for the JSON answer of a save.
     */
    private static function back(string $type, string $message, string $context = 'page', array $status = []): void
    {
        if (wp_doing_ajax()) {
            if ($type === 'error') {
                wp_send_json_error(['message' => $message], 422);
            }
            wp_send_json_success(['message' => $message, 'status' => $status]);
        }

        set_transient(self::NOTICE_TRANSIENT.get_current_user_id(), ['type' => $type, 'message' => $message, 'context' => $context], MINUTE_IN_SECONDS);
        wp_safe_redirect(self::page_url());
        exit;
    }
}

SalesCloser_Widget_Admin::init();
