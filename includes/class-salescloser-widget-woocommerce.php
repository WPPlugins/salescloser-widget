<?php

/**
 * The WooCommerce section of the settings page.
 *
 * "Connect WooCommerce" gives SalesCloser read-only access to the store's products and orders.
 * The plugin asks the dashboard for a one-time state (through the site's OAuth connection), then
 * sends the owner to the store's own WooCommerce consent screen (/wc-auth/v1/authorize, scope
 * read). WooCommerce then POSTs the read-only keys to the dashboard's callback URL. This plugin
 * never sees or stores the keys.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The WooCommerce section: status, connect and disconnect.
 */
final class SalesCloser_Widget_WooCommerce
{
    const ACTION_CONNECT = 'salescloser_widget_wc_connect';

    const ACTION_DISCONNECT = 'salescloser_widget_wc_disconnect';

    const NOTICE_TRANSIENT = 'salescloser_widget_wc_notice_';

    const RETURN_FLAG = 'salescloser_wc';

    const PAGE = 'options-general.php?page=salescloser-widget';

    /**
     * Registers the section and its two form handlers.
     */
    public static function init(): void
    {
        add_action('salescloser_widget_admin_sections', [self::class, 'render']);
        add_action('admin_post_'.self::ACTION_CONNECT, [self::class, 'handle_connect']);
        add_action('admin_post_'.self::ACTION_DISCONNECT, [self::class, 'handle_disconnect']);
    }

    /**
     * The section markup. Nothing shows when WooCommerce is not active.
     *
     * @param  bool  $connected  Whether the site is connected to SalesCloser.
     */
    public static function render($connected): void
    {
        if (! class_exists('WooCommerce') || ! current_user_can('manage_options')) {
            return;
        }

        $status = $connected ? SalesCloser_Widget_Auth::api('GET', 'woocommerce?site_url='.rawurlencode(home_url())) : null;
        $store = is_array($status) && ! empty($status['connected']) && isset($status['store']) && is_array($status['store']) ? $status['store'] : null;

        echo '<section class="scw-card scw-section scw-woo" data-scw-woo aria-labelledby="scw-woo-title">';
        self::heading($store);
        self::render_notice();
        self::render_return_notice();

        if (! $connected) {
            echo '<p class="scw-sub">'.esc_html__('Connect this site to SalesCloser first. Then connect your store here, so the agent can show your products and add them to the cart.', 'salescloser-widget').'</p></section>';

            return;
        }

        if (is_wp_error($status)) {
            echo '<div class="scw-notice scw-notice-error" role="alert"><p>'.esc_html($status->get_error_message()).'</p></div>';
            self::connect_form(__('Connect WooCommerce', 'salescloser-widget'));
            echo '</section>';

            return;
        }

        if ($store === null) {
            self::benefits();
            self::connect_form(__('Connect WooCommerce', 'salescloser-widget'));
            echo '</section>';

            return;
        }

        self::connected($store);
        echo '</section>';
    }

    /**
     * The title, one line on what it is for, and the store status.
     *
     * @param  array|null  $store  The connected store, if any.
     */
    private static function heading(?array $store): void
    {
        $state = $store === null ? 'none' : (isset($store['status']) && $store['status'] !== 'active' ? 'warning' : 'live');
        $labels = [
            'none' => __('Not connected', 'salescloser-widget'),
            'warning' => __('Needs attention', 'salescloser-widget'),
            'live' => __('Connected', 'salescloser-widget'),
        ];
        echo '<div class="scw-section-head"><div>';
        echo '<h2 id="scw-woo-title" class="scw-h2">'.esc_html__('WooCommerce', 'salescloser-widget').'</h2>';
        echo '<p class="scw-sub">'.esc_html__('Let your agent sell from the chat.', 'salescloser-widget').'</p>';
        echo '</div><span class="scw-pill" data-state="'.esc_attr($state).'"><span class="scw-pill-dot" aria-hidden="true"></span>'.esc_html($labels[$state]).'</span></div>';
    }

    /**
     * What the store connection gives the agent. Before connect it sells the connection, after
     * connect it says what the agent does in the store now.
     *
     * @param  bool  $connected  Whether the store is connected.
     */
    private static function benefits(bool $connected = false): void
    {
        $items = [
            [__('Shows your products', 'salescloser-widget'), __('The agent finds the right product and shows it in the chat, with its photo and price.', 'salescloser-widget')],
            [__('Adds them to the cart', 'salescloser-widget'), __('Visitors add items to the cart without leaving the conversation.', 'salescloser-widget')],
            [__('Answers about orders', 'salescloser-widget'), __('It reads the order status, so it can answer "where is my order?".', 'salescloser-widget')],
        ];
        if ($connected) {
            echo '<h3 class="scw-h3">'.esc_html__('What your agent does in your store', 'salescloser-widget').'</h3>';
        }
        echo '<dl class="scw-benefits">';
        foreach ($items as [$title, $text]) {
            echo '<div><dt>'.esc_html($title).'</dt><dd>'.esc_html($text).'</dd></div>';
        }
        echo '</dl>';
        echo '<p class="scw-help">'.esc_html($connected
            ? __('SalesCloser reads your products and orders. It never changes your store.', 'salescloser-widget')
            : __('WooCommerce asks you to approve read-only access. SalesCloser never changes your store.', 'salescloser-widget')).'</p>';
    }

    /**
     * "Connect WooCommerce": a one-time state from the dashboard, then the store's consent screen.
     */
    public static function handle_connect(): void
    {
        self::guard(self::ACTION_CONNECT);

        $body = ['site_url' => home_url()];
        $settings = SalesCloser_Widget_Settings::get();
        if ($settings['agent_uuid'] !== '') {
            $body['agent_uuid'] = $settings['agent_uuid'];
        }

        $answer = SalesCloser_Widget_Auth::api('POST', 'woocommerce/connect', $body);
        if (is_wp_error($answer)) {
            self::back('error', $answer->get_error_message());
        }

        $state = isset($answer['state']) ? (string) $answer['state'] : '';
        $callback_url = isset($answer['callback_url']) ? (string) $answer['callback_url'] : '';
        if ($state === '' || ! self::is_dashboard_url($callback_url)) {
            self::back('error', __('The SalesCloser dashboard sent an answer this plugin cannot use. Try again in a minute.', 'salescloser-widget'));
        }

        // wc-auth sends the state back as user_id, and POSTs the keys to the callback_url,
        // which carries the state and the store's home_url.
        wp_safe_redirect(home_url('/wc-auth/v1/authorize').'?'.http_build_query([
            'app_name' => 'SalesCloser',
            'scope' => 'read',
            'user_id' => $state,
            'return_url' => add_query_arg([self::RETURN_FLAG => 'return'], admin_url(self::PAGE)),
            'callback_url' => $callback_url,
        ], '', '&', PHP_QUERY_RFC3986));
        exit;
    }

    /**
     * "Disconnect store": the dashboard drops the store's keys. The site stays connected.
     */
    public static function handle_disconnect(): void
    {
        self::guard(self::ACTION_DISCONNECT);

        $answer = SalesCloser_Widget_Auth::api('DELETE', 'woocommerce', ['site_url' => home_url()]);
        if (is_wp_error($answer)) {
            self::back('error', $answer->get_error_message());
        }

        self::revoke_store_keys();

        self::back('success', __('Your store is disconnected. The agent no longer reads your products and orders.', 'salescloser-widget'));
    }

    /**
     * Deletes the read-only keys that "Connect WooCommerce" created in this store. wc-auth names
     * them "SalesCloser - API (date)". WooCommerce has no REST call that revokes a key, so this
     * deletes the rows the way the Revoke link in WooCommerce does. Run it only after the
     * dashboard dropped its copy of the keys.
     */
    public static function revoke_store_keys(): void
    {
        global $wpdb;

        if (! class_exists('WooCommerce') || ! isset($wpdb)) {
            return;
        }

        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s AND permissions = %s", $wpdb->esc_like('SalesCloser - API (').'%', 'read')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce keeps API keys in its own table and has no API to delete one.
    }

    /**
     * The connected store: its address, its agent, and the buttons.
     *
     * @param  array  $store  The store the dashboard reported.
     */
    private static function connected(array $store): void
    {
        $needs_reconnect = isset($store['status']) && $store['status'] !== 'active';
        $host = isset($store['host']) ? (string) $store['host'] : '';
        $agent = isset($store['agent_name']) ? (string) $store['agent_name'] : '';

        if ($needs_reconnect) {
            echo '<div class="scw-notice scw-notice-warning" role="alert"><p>'.esc_html__('SalesCloser cannot read this store any more. The keys were removed or changed. Connect the store again.', 'salescloser-widget').'</p></div>';
        }

        echo '<dl class="scw-facts"><div><dt>'.esc_html__('Store', 'salescloser-widget').'</dt><dd>'.esc_html($host).'</dd></div>';
        if ($agent !== '') {
            echo '<div><dt>'.esc_html__('Agent', 'salescloser-widget').'</dt><dd>'.esc_html($agent).'</dd></div>';
        }
        echo '</dl>';
        if (! $needs_reconnect) {
            self::benefits(true);
        }
        echo '<div class="scw-actions">';

        if ($needs_reconnect) {
            self::connect_form(__('Connect WooCommerce again', 'salescloser-widget'));
        }

        self::form(self::ACTION_DISCONNECT, __('Disconnect store', 'salescloser-widget'), 'scw-danger-link', __('Disconnect your store? The agent stops showing your products.', 'salescloser-widget'));
        echo '</div>';
    }

    /**
     * The "Connect WooCommerce" form.
     *
     * @param  string  $label  The button text.
     */
    private static function connect_form(string $label): void
    {
        self::form(self::ACTION_CONNECT, $label, 'button');
    }

    /**
     * One admin-post form with its nonce.
     *
     * @param  string  $action  The admin-post action.
     * @param  string  $label  The button text.
     * @param  string  $class  The button classes.
     * @param  string  $confirm  The question the page script asks first, if any.
     */
    private static function form(string $action, string $label, string $class, string $confirm = ''): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="scw-inline"'.($confirm !== '' ? ' data-scw-confirm="'.esc_attr($confirm).'"' : '').'>';
        echo '<input type="hidden" name="action" value="'.esc_attr($action).'">';
        wp_nonce_field($action);
        echo '<button type="submit" class="'.esc_attr($class).'">'.esc_html($label).'</button>';
        echo '</form>';
    }

    /**
     * The callback URL must be HTTPS on the dashboard this site is connected to, so the store
     * never POSTs its keys anywhere else.
     *
     * @param  string  $url  The callback URL from the dashboard.
     */
    private static function is_dashboard_url(string $url): bool
    {
        $dashboard_host = strtolower((string) wp_parse_url(SalesCloser_Widget_Auth::dashboard_url(), PHP_URL_HOST));

        return $dashboard_host !== ''
            && strtolower((string) wp_parse_url($url, PHP_URL_SCHEME)) === 'https'
            && strtolower((string) wp_parse_url($url, PHP_URL_HOST)) === $dashboard_host;
    }

    /**
     * Stops a request without the capability or a valid nonce.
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
     * Back to the settings page with a notice for the current user.
     *
     * @param  string  $type  success or error.
     * @param  string  $message  The notice text.
     */
    private static function back(string $type, string $message): void
    {
        set_transient(self::NOTICE_TRANSIENT.get_current_user_id(), ['type' => $type, 'message' => $message], MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url(self::PAGE));
        exit;
    }

    /**
     * The notice the last action left, once.
     */
    private static function render_notice(): void
    {
        $key = self::NOTICE_TRANSIENT.get_current_user_id();
        $notice = get_transient($key);
        if (! is_array($notice)) {
            return;
        }
        delete_transient($key);

        $type = $notice['type'] === 'error' ? 'error' : 'success';
        echo '<div class="scw-notice scw-notice-'.esc_attr($type).'" role="status"><p>'.esc_html((string) $notice['message']).'</p></div>';
    }

    /**
     * The notice for the return from the WooCommerce consent screen. WooCommerce adds success=0
     * when the owner denied the approval. Read only, so no nonce: it changes nothing.
     */
    private static function render_return_notice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from the wc-auth return.
        if (! isset($_GET[self::RETURN_FLAG], $_GET['success'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from the wc-auth return.
        if (sanitize_text_field(wp_unslash((string) $_GET['success'])) === '0') {
            echo '<div class="scw-notice scw-notice-warning" role="status"><p>'.esc_html__('The store was not connected: the approval was not given in WooCommerce. Try again when you are ready.', 'salescloser-widget').'</p></div>';

            return;
        }

        echo '<div class="scw-notice scw-notice-success" role="status"><p>'.esc_html__('WooCommerce approved the connection. Your agent can now show your products.', 'salescloser-widget').'</p></div>';
    }
}

SalesCloser_Widget_WooCommerce::init();
