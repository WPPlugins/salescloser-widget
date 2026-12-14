<?php

/**
 * The embed, rendered from the local copy (no dashboard call per page view). Floating loads
 * scwa-widget.js with the agent on the script tag; the other modes load sc-embed-widget.js and
 * print the data-sc-embed-agent container it mounts into. Every mode prints one container that
 * carries data-platform (the install ping names this platform) and, on a WooCommerce store, the
 * Store API nonce the widget's add-to-cart sends.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Prints the widget loader and the embed container.
 */
final class SalesCloser_Widget
{
    const LOADER_HANDLE = 'salescloser-widget-loader';

    const SHORTCODE = 'salescloser_widget';

    /**
     * On WordPress the widget always collapses to the pill: the loader shows it for every hybrid
     * or chat agent, also one set to the round launcher. Voice/video agents keep the launcher.
     */
    const COLLAPSED_STYLE = 'pill';

    /**
     * Whether the container was printed on this page (the shortcode, wp_body_open or wp_footer).
     *
     * @var bool
     */
    private static $printed = false;

    /**
     * Registers the hooks.
     */
    public static function init(): void
    {
        // No load_plugin_textdomain: since WordPress 4.6 core loads the translations of the
        // salescloser-widget text domain just in time, and WordPress.org serves them.
        if (! SalesCloser_Widget_Settings::connected()) {
            return;
        }

        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_loader'], 20);
        // script_loader_tag is a FILTER: the callback must return the tag.
        add_filter('script_loader_tag', [__CLASS__, 'loader_attributes'], 10, 3);
        add_shortcode(self::SHORTCODE, [__CLASS__, 'shortcode']);
        // Inline sits where the shortcode is, else after the content; the other modes float.
        add_action(self::mode() === 'inline' ? 'wp_footer' : 'wp_body_open', [__CLASS__, 'print_container'], 5);
        add_action('wp_footer', [__CLASS__, 'print_container'], 5);
    }

    /**
     * The async loader script from the dashboard: scwa-widget.js for floating, sc-embed-widget.js otherwise.
     */
    public static function enqueue_loader(): void
    {
        $settings = SalesCloser_Widget_Settings::get();
        $script = self::mode() === 'floating' ? '/js/scwa-widget.js' : '/js/sc-embed-widget.js';

        wp_enqueue_script(self::LOADER_HANDLE, esc_url_raw($settings['base_url'].$script), [], SALESCLOSER_WIDGET_VERSION, ['in_footer' => false]);
    }

    /**
     * The floating launcher reads its agent, position and open flag from its own script tag.
     * The embed script reads them from the container, so its tag gets async and data-platform only.
     *
     * @param  string  $tag  The script tag HTML.
     * @param  string  $handle  The script handle.
     * @param  string  $src  The script source URL (unused; the tag carries it).
     */
    public static function loader_attributes(string $tag, string $handle, string $src): string // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the filter's 3rd arg is required by the signature.
    {
        if ($handle !== self::LOADER_HANDLE) {
            return $tag;
        }

        // Both loaders pick the platform extension (the WooCommerce add to cart) from data-platform
        // on their own script tag, never from the container.
        if (self::mode() !== 'floating') {
            return str_replace(' src=', self::attributes_html(['data-platform' => self::platform()]).' async src=', $tag);
        }

        $embed = SalesCloser_Widget_Settings::get()['embed'];
        $attributes = [
            'data-agent-uuid' => SalesCloser_Widget_Settings::get()['agent_uuid'],
            'data-position' => $embed['position'] ?? 'bottom-right',
            'data-platform' => self::platform(),
            'data-sc-install-method' => 'wordpress-plugin', // phpcs:ignore WordPress.WP.CapitalPDangit -- the dashboard's expected install-method value, not prose.
            'data-collapsed-style' => self::COLLAPSED_STYLE,
        ];
        if (! empty($embed['open_by_default'])) {
            $attributes['data-open'] = 'true';
        }

        return str_replace(' src=', self::attributes_html($attributes).' async src=', $tag);
    }

    /**
     * The [salescloser_widget] shortcode: the container right here (for the inline mode).
     */
    public static function shortcode(): string
    {
        return self::container_html();
    }

    /**
     * The embed container, printed once per page.
     */
    public static function print_container(): void
    {
        echo self::container_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every attribute is escaped in attributes_html().
    }

    /**
     * The container markup, or nothing when it is already on the page.
     */
    public static function container_html(): string
    {
        if (self::$printed) {
            return '';
        }
        self::$printed = true;

        return '<div'.self::attributes_html(self::container_attributes()).'></div>'."\n";
    }

    /**
     * The container's attributes, before the salescloser_widget_container_attributes filter.
     * Floating keeps the agent on the script tag, so its container has no data-sc-embed-agent.
     */
    public static function container_attributes(): array
    {
        $settings = SalesCloser_Widget_Settings::get();
        $embed = $settings['embed'];
        $attributes = [];

        if ($embed['mode'] !== 'floating') {
            $attributes['data-sc-embed-agent'] = $settings['agent_uuid'];
            $attributes['data-style'] = $embed['mode'];
            foreach (['position', 'width', 'height'] as $option) {
                if (isset($embed[$option])) {
                    $attributes['data-'.$option] = $embed[$option];
                }
            }
            $attributes['data-collapsed-style'] = self::COLLAPSED_STYLE;
        }

        $attributes['data-platform'] = self::platform();
        $attributes['data-sc-install-method'] = 'wordpress-plugin'; // phpcs:ignore WordPress.WP.CapitalPDangit -- the dashboard's expected install-method value, not prose.

        // A classic (non-Blocks) store prints no wcBlocksMiddlewareConfig, so this attribute is
        // the only Store API nonce the widget's add-to-cart can read there.
        if (class_exists('WooCommerce')) {
            $attributes['data-wc-store-api-nonce'] = wp_create_nonce('wc_store_api');
        }

        if ($embed['mode'] === 'inline' || $embed['mode'] === 'bottom-bar') {
            $attributes['style'] = 'width:100%;';
        }

        return (array) apply_filters('salescloser_widget_container_attributes', $attributes);
    }

    /**
     * The platform name the install ping reports: the dashboard's identifiers, not prose.
     */
    public static function platform(): string
    {
        return class_exists('WooCommerce') ? 'woocommerce' : 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit -- the dashboard's expected platform identifier, not prose.
    }

    /**
     * The saved embed mode.
     */
    private static function mode(): string
    {
        return SalesCloser_Widget_Settings::get()['embed']['mode'];
    }

    /**
     * Escaped HTML attributes, each with a leading space. Keys that are not attribute names are skipped.
     *
     * @param  array  $attributes  Name => value.
     */
    private static function attributes_html(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            if (! is_string($name) || preg_match('/\A[a-z][a-z0-9-]*\z/', $name) !== 1 || ! is_scalar($value)) {
                continue;
            }
            $html .= ' '.$name.'="'.esc_attr((string) $value).'"';
        }

        return $html;
    }
}
