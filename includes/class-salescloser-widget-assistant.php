<?php

/**
 * Settings → SalesCloser Assistant: the shared store admin, built from the dashboard and bundled
 * with the plugin, mounted inside wp-admin. There is no iframe. The page asks the dashboard for a
 * short-lived session on the site's own OAuth connection, prints that token for the bundled
 * script, and the browser then calls the SalesCloser API at the dashboard address with it.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The in-app admin page.
 */
final class SalesCloser_Widget_Assistant
{
    /**
     * The page slug, under Settings.
     */
    const PAGE = 'salescloser-widget-assistant';

    /**
     * Script and style handles of the bundled store admin.
     */
    const HANDLE = 'salescloser-store-admin';

    /**
     * Where the built store admin lives inside the plugin: its assets and their manifest.json.
     */
    const ASSET_DIR = 'assets/admin/';

    /**
     * The admin page hook add_options_page() returned, once the menu is registered.
     *
     * @var string|null
     */
    private static $hook = null;

    /**
     * The bundle manifest, read once: an array, false when it is missing or unusable, null before.
     *
     * @var array|false|null
     */
    private static $manifest = null;

    /**
     * Registers the hooks.
     */
    public static function init(): void
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_filter('script_loader_tag', [__CLASS__, 'module_tag'], 10, 3);
    }

    /**
     * The page under Settings, next to the plugin page.
     */
    public static function menu(): void
    {
        $hook = add_options_page(
            __('SalesCloser Assistant', 'salescloser-widget'),
            __('SalesCloser Assistant', 'salescloser-widget'),
            'manage_options',
            self::PAGE,
            [__CLASS__, 'render']
        );

        self::$hook = is_string($hook) ? $hook : null;
    }

    /**
     * The header stylesheet and the bundled store admin, on this page only, and only once the
     * site is connected (before that the page shows the way to the settings page and needs none).
     *
     * @param  string  $hook  The admin page hook.
     */
    public static function enqueue(string $hook): void
    {
        if (self::$hook === null || $hook !== self::$hook || ! SalesCloser_Widget_Auth::is_connected()) {
            return;
        }

        $manifest = self::manifest();
        if ($manifest === null) {
            return;
        }

        wp_enqueue_style('salescloser-widget-admin', plugins_url('assets/admin.css', SALESCLOSER_WIDGET_FILE), [], SALESCLOSER_WIDGET_VERSION);
        wp_enqueue_style(self::HANDLE, plugins_url(self::ASSET_DIR.$manifest['css'], SALESCLOSER_WIDGET_FILE), [], SALESCLOSER_WIDGET_VERSION);
        wp_enqueue_script(self::HANDLE, plugins_url(self::ASSET_DIR.$manifest['entry'], SALESCLOSER_WIDGET_FILE), [], SALESCLOSER_WIDGET_VERSION, ['in_footer' => true]);
    }

    /**
     * The bundled store admin is an ES module, so its script tag needs type="module".
     * WordPress prints no type attribute for the scripts it enqueues, and none of ours may sit
     * on the tag already.
     *
     * The string WordPress hands this filter is not only the entry tag: it is the handle's inline
     * scripts too (translations, then the "before" script carrying the admin token, then the entry
     * tag, then the "after" script — see WP_Scripts::do_item()). The token script must stay a
     * classic script, so the type goes on the one tag that carries the entry script's own id,
     * never on whichever tag happens to come first. Script modules (WordPress 6.5+) are not an
     * option here: this plugin supports 6.3, and for an enqueued script this filter is the way
     * the type reaches the tag.
     *
     * @param  string  $tag  The script tag HTML.
     * @param  string  $handle  The script handle.
     * @param  string  $src  The script source URL (unused; the tag carries it).
     */
    public static function module_tag(string $tag, string $handle, string $src): string // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the filter's 3rd arg is required by the signature.
    {
        if ($handle !== self::HANDLE) {
            return $tag;
        }

        // The id WordPress gives the enqueued script's own tag: "{$handle}-js". The inline tags
        // share the prefix but carry "-js-before", "-js-after" or "-js-translations".
        $id = self::HANDLE.'-js';

        return (string) preg_replace_callback('/<script\b[^>]*>/i', static function (array $tag) use ($id): string {
            $open = $tag[0];
            // Only this handle's entry script: a tag whose id attribute is exactly the script id.
            if (preg_match('/\sid=(["\']?)'.preg_quote($id, '/').'\1(?=[\s\/>])/i', $open) !== 1) {
                return $open;
            }

            $attributes = preg_replace('/\stype=("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', substr($open, 0, -1));

            return '<script type="module"'.substr((string) $attributes, strlen('<script')).'>';
        }, $tag);
    }

    /**
     * The page markup: the way to the settings page before the site is connected, the assistant
     * itself once it is, and a plain admin notice with a way back on any error.
     */
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<div class="scw scw-assistant">';
        SalesCloser_Widget_Admin_View::header();
        echo '<p class="scw-sub">'.esc_html__('Your assistant, here in wp-admin: its settings, its face and voice, its knowledge, its inbox and its analytics.', 'salescloser-widget').'</p>';

        if (! SalesCloser_Widget_Auth::is_connected()) {
            self::connect_prompt();
            echo '</div></div>';

            return;
        }

        if (self::manifest() === null) {
            self::error_notice(__('The files of this page are missing from this copy of the plugin. Reinstall SalesCloser Widget.', 'salescloser-widget'));
            echo '</div></div>';

            return;
        }

        $session = self::session();
        if (is_wp_error($session)) {
            self::error_notice($session->get_error_message());
            echo '</div></div>';

            return;
        }

        echo '</div>';

        // Printed before the module runs: the bundled script reads the token off the window (no
        // query string, no stored value), and wp-admin sends no-store headers, so neither the
        // token nor the page outlives this request.
        wp_add_inline_script(self::HANDLE, 'window.__scStoreAdminToken = '.wp_json_encode($session['token']).';', 'before');

        // The shared admin reads where it is and what it may call off this element: the platform
        // it renders for, the absolute API base (the shell runs on the site's own origin, where a
        // relative /shopify/api would be a WordPress URL), and hash history, because the page's
        // own path and query belong to wp-admin.
        echo '<div id="app" data-platform="'.esc_attr($session['platform']).'" data-api-base="'.esc_url($session['api_base']).'" data-history="hash"></div>';
        echo '</div>';
    }

    /**
     * The store-admin session for the wp-admin user who opened the page: the dashboard mints it
     * on this site's own connection, for this user, and names the API the browser calls.
     *
     * @return array{token: string, platform: string, api_base: string}|WP_Error
     */
    private static function session()
    {
        $user = wp_get_current_user();
        $session = SalesCloser_Widget_Auth::api('POST', 'admin-session', [
            'user_id' => get_current_user_id(),
            'user_email' => (string) $user->user_email,
            'user_name' => (string) $user->display_name,
        ]);
        if (is_wp_error($session)) {
            return $session;
        }

        $token = isset($session['token']) && is_string($session['token']) ? $session['token'] : '';
        $api_base = isset($session['api_base']) && is_string($session['api_base']) ? $session['api_base'] : '';

        // The browser sends this token to the address the answer names, so it may only be the
        // https dashboard the plugin connects to (http on a local site, as everywhere else), and
        // only that same host: an answer naming another host is refused, never followed.
        if ($token === '' || $api_base === '' || ! SalesCloser_Widget_Auth::is_allowed_dashboard($api_base) || ! self::is_connected_host($api_base)) {
            return new WP_Error('salescloser_admin_session', __('SalesCloser did not answer with an assistant session. Try again.', 'salescloser-widget'));
        }

        return [
            'token' => $token,
            'platform' => isset($session['platform']) && is_string($session['platform']) && $session['platform'] !== '' ? $session['platform'] : SalesCloser_Widget::platform(),
            'api_base' => $api_base,
        ];
    }

    /**
     * Whether an absolute URL names the host this site is connected to, compared without case
     * (host names are not case-sensitive). A URL without a host is not that host.
     *
     * @param  string  $url  The URL to check.
     */
    private static function is_connected_host(string $url): bool
    {
        $host = wp_parse_url($url, PHP_URL_HOST);
        $dashboard = wp_parse_url(SalesCloser_Widget_Auth::dashboard_url(), PHP_URL_HOST);

        if (! is_string($host) || ! is_string($dashboard)) {
            return false;
        }

        $host = strtolower($host);
        $dashboard = strtolower($dashboard);

        return $host !== '' && $host === $dashboard;
    }

    /**
     * Before connect: the settings page holds the one Connect button and the OAuth return comes
     * back to it, so this page sends the owner there.
     */
    private static function connect_prompt(): void
    {
        ?>
			<section class="scw-card">
				<h2 class="scw-h2"><?php echo esc_html__('Connect SalesCloser first', 'salescloser-widget'); ?></h2>
				<p class="scw-sub"><?php echo esc_html__('Your assistant belongs to your SalesCloser account. Connect this site on the SalesCloser Widget settings page, then come back here.', 'salescloser-widget'); ?></p>
				<div class="scw-actions">
					<a class="button button-primary" href="<?php echo esc_url(SalesCloser_Widget_Admin::page_url()); ?>"><?php echo esc_html__('Open the SalesCloser settings', 'salescloser-widget'); ?></a>
				</div>
			</section>
		<?php
    }

    /**
     * A plain admin notice with the reason and the way back to the settings page.
     *
     * @param  string  $message  What went wrong.
     */
    private static function error_notice(string $message): void
    {
        echo '<div class="notice notice-error"><p>'.esc_html($message)
            .' <a href="'.esc_url(SalesCloser_Widget_Admin::page_url()).'">'.esc_html__('Open the SalesCloser settings', 'salescloser-widget').'</a></p></div>';
    }

    /**
     * The bundle manifest: the entry script, its stylesheet and the chunks the entry imports,
     * each a file name inside assets/admin/. Null when the manifest or a file it names is
     * missing, so a broken copy of the plugin says so instead of drawing an empty page.
     *
     * @return array{entry: string, css: string, chunks: array}|null
     */
    private static function manifest(): ?array
    {
        if (self::$manifest !== null) {
            return is_array(self::$manifest) ? self::$manifest : null;
        }
        self::$manifest = false;

        $dir = dirname(__DIR__).'/'.self::ASSET_DIR;
        $raw = is_readable($dir.'manifest.json') ? (string) file_get_contents($dir.'manifest.json') : '';
        $manifest = json_decode($raw, true);
        if (! is_array($manifest) || ! isset($manifest['entry'], $manifest['css']) || ! is_string($manifest['entry']) || ! is_string($manifest['css'])) {
            return null;
        }

        $chunks = isset($manifest['chunks']) && is_array($manifest['chunks']) ? array_values(array_filter($manifest['chunks'], 'is_string')) : [];
        foreach (array_merge([$manifest['entry'], $manifest['css']], $chunks) as $file) {
            // A plain file name inside assets/admin/, never a path this page could be sent to.
            if ($file === '' || basename($file) !== $file || ! is_file($dir.$file)) {
                return null;
            }
        }

        self::$manifest = ['entry' => $manifest['entry'], 'css' => $manifest['css'], 'chunks' => $chunks];

        return self::$manifest;
    }
}

SalesCloser_Widget_Assistant::init();
