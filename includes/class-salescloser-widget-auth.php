<?php

/**
 * OAuth 2.0 connection to the SalesCloser dashboard: Authorization Code with PKCE (S256).
 *
 * Every site is a public client: it registers its own client id with the dashboard
 * (POST {dashboard}/oauth2/register/wordpress), the owner approves the "sites:connect" scope on
 * the dashboard's consent screen, and this server exchanges the code with the PKCE verifier.
 * The tokens and the site secret (it answers the dashboard's ownership challenge, see
 * SalesCloser_Widget_Site_Proof) are the only secrets the plugin stores, in one option that is
 * not autoloaded.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The OAuth connection and the authenticated calls to the plugin API.
 */
final class SalesCloser_Widget_Auth
{
    /**
     * The plugin API base, relative to the dashboard URL. api() paths are relative to it:
     * api('GET', 'agents') calls {dashboard}/api/v2/wordpress/agents. Routes: GET agents,
     * POST site (connect), GET site, PUT site/embed, DELETE site (disconnect).
     */
    const API_BASE = '/api/v2/wordpress/';

    const SCOPE = 'sites:connect';

    const OPTION_TOKENS = 'salescloser_widget_oauth';

    const PENDING_PREFIX = 'salescloser_widget_oauth_';

    const PENDING_TTL = 600;

    const REFRESH_MARGIN = 60;

    const TIMEOUT = 15;

    /**
     * Whether the site holds a refresh token for a dashboard.
     */
    public static function is_connected(): bool
    {
        $tokens = self::tokens();

        return $tokens['refresh_token'] !== '' && $tokens['client_id'] !== '' && $tokens['dashboard_url'] !== '';
    }

    /**
     * The dashboard the site is connected to. Before connect: the SALESCLOSER_DASHBOARD_URL
     * constant, which a developer defines in wp-config.php for a local or staging dashboard,
     * else the default. start() checks the constant like any other dashboard URL.
     */
    public static function dashboard_url(): string
    {
        $tokens = self::tokens();
        if ($tokens['dashboard_url'] !== '') {
            return $tokens['dashboard_url'];
        }

        if (defined('SALESCLOSER_DASHBOARD_URL')) {
            return untrailingslashit((string) constant('SALESCLOSER_DASHBOARD_URL'));
        }

        return SalesCloser_Widget_Settings::DEFAULT_DASHBOARD;
    }

    /**
     * The plugin settings page: the one redirect URI the site registers.
     */
    public static function redirect_uri(): string
    {
        return admin_url('options-general.php?page=salescloser-widget');
    }

    /**
     * Whether a dashboard URL may receive the connection: https, or http on a local WordPress.
     *
     * @param  string  $url  The dashboard URL.
     */
    public static function is_allowed_dashboard(string $url): bool
    {
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        $host = wp_parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        return $scheme === 'https' || ($scheme === 'http' && wp_get_environment_type() === 'local');
    }

    /**
     * Registers this site's client with the dashboard and returns the authorize URL to send the
     * owner to. The state and the PKCE verifier wait in a transient keyed by the state.
     *
     * @param  string  $dashboard  The dashboard URL.
     * @return string|WP_Error
     */
    public static function start(string $dashboard)
    {
        $dashboard = untrailingslashit(esc_url_raw($dashboard));
        if (! self::is_allowed_dashboard($dashboard)) {
            /* translators: %s: the name of the PHP constant, SALESCLOSER_DASHBOARD_URL. */
            return new WP_Error('salescloser_dashboard', sprintf(__('The %s constant in wp-config.php must start with https://.', 'salescloser-widget'), 'SALESCLOSER_DASHBOARD_URL'));
        }

        $registered = self::post_json($dashboard.'/oauth2/register/wordpress', [
            'site_url' => home_url(),
            'redirect_uri' => self::redirect_uri(),
        ]);
        if (is_wp_error($registered)) {
            return $registered;
        }
        if (empty($registered['client_id']) || ! is_string($registered['client_id'])) {
            return new WP_Error('salescloser_register', __('The dashboard did not register this site. Try again.', 'salescloser-widget'));
        }

        $state = wp_generate_password(32, false);
        $verifier = wp_generate_password(64, false);
        set_transient(self::PENDING_PREFIX.md5($state), [
            'verifier' => $verifier,
            'client_id' => $registered['client_id'],
            'site_secret' => isset($registered['site_verification_secret']) && is_string($registered['site_verification_secret']) ? $registered['site_verification_secret'] : '',
            'dashboard_url' => $dashboard,
            'user_id' => get_current_user_id(),
        ], self::PENDING_TTL);

        $admin = wp_get_current_user();

        return add_query_arg(
            [
                'response_type' => 'code',
                'client_id' => rawurlencode($registered['client_id']),
                'redirect_uri' => rawurlencode(self::redirect_uri()),
                'scope' => rawurlencode(self::SCOPE),
                'state' => $state,
                'code_challenge' => self::challenge($verifier),
                'code_challenge_method' => 'S256',
                'plugin_version' => rawurlencode(SALESCLOSER_WIDGET_VERSION),
                // Prefill only: the dashboard shows them in its "Create account" form and never
                // treats them as proof of who the owner is.
                'login_hint' => rawurlencode((string) $admin->user_email),
                'name_hint' => rawurlencode((string) $admin->display_name),
                'site_name' => rawurlencode(self::site_name()),
                'site_platform' => SalesCloser_Widget::platform(),
            ],
            $dashboard.'/oauth2/authorize'
        );
    }

    /**
     * The return from the consent screen: checks the state, exchanges the code with the
     * verifier, stores the tokens and connects the site row on the dashboard.
     *
     * @param  string  $code  The authorization code.
     * @param  string  $state  The state the dashboard echoed back.
     * @return true|WP_Error
     */
    public static function complete(string $code, string $state)
    {
        $key = self::PENDING_PREFIX.md5($state);
        $pending = get_transient($key);
        delete_transient($key);

        if (! is_array($pending) || (int) $pending['user_id'] !== get_current_user_id()) {
            return new WP_Error('salescloser_state', __('This connection request expired. Click "Connect with SalesCloser" again.', 'salescloser-widget'));
        }

        $tokens = self::post_json($pending['dashboard_url'].'/oauth2/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $pending['client_id'],
            'code' => $code,
            'redirect_uri' => self::redirect_uri(),
            'code_verifier' => $pending['verifier'],
        ]);
        if (is_wp_error($tokens)) {
            return $tokens;
        }

        // Stored before the site connects: the dashboard checks the site secret during that call.
        self::store_tokens($pending['dashboard_url'], $pending['client_id'], $tokens, (string) ($pending['site_secret'] ?? ''));

        // The dashboard builds the first agent from the site title, after the site proves it is
        // this site.
        $connected = self::api('POST', 'site', [
            'site_url' => home_url(),
            'platform' => SalesCloser_Widget::platform(),
            'site_name' => self::site_name(),
        ]);
        if (is_wp_error($connected)) {
            self::forget();

            return $connected;
        }

        // The dashboard's answer replaces the local copy: a site that changed workspace must not
        // keep showing the agent of the workspace that disconnected it.
        $site = isset($connected['site']) && is_array($connected['site']) ? $connected['site'] : [];
        SalesCloser_Widget_Settings::save($pending['dashboard_url'], (string) ($site['agent_uuid'] ?? ''));
        SalesCloser_Widget_Settings::save_embed($site['embed'] ?? []);

        return true;
    }

    /**
     * One authenticated call to the plugin API. Refreshes the access token when it is about to
     * expire, and once more when the dashboard answers 401.
     *
     * @param  string  $method  The HTTP method.
     * @param  string  $path  The path relative to API_BASE, for example "agents" or "site/embed".
     * @param  array  $body  The JSON body for POST and PUT.
     * @return array|WP_Error The decoded response ([] for a 204), or the error.
     */
    public static function api(string $method, string $path, array $body = [])
    {
        if (! self::is_connected()) {
            return new WP_Error('salescloser_not_connected', __('This site is not connected to SalesCloser.', 'salescloser-widget'));
        }

        $tokens = self::tokens();
        if (time() >= $tokens['expires_at'] - self::REFRESH_MARGIN) {
            $refreshed = self::refresh();
            if (is_wp_error($refreshed)) {
                return $refreshed;
            }
        }

        $response = self::request($method, $path, $body);
        if (wp_remote_retrieve_response_code($response) === 401) {
            $refreshed = self::refresh();
            if (is_wp_error($refreshed)) {
                return $refreshed;
            }
            $response = self::request($method, $path, $body);
        }

        return self::decode($response);
    }

    /**
     * Trades the refresh token for a new pair. A refused refresh token means the connection is
     * gone (revoked on the dashboard, or unused for 30 days): the tokens are dropped.
     *
     * @return true|WP_Error
     */
    public static function refresh()
    {
        $tokens = self::tokens();
        $fresh = self::post_json($tokens['dashboard_url'].'/oauth2/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $tokens['client_id'],
            'refresh_token' => $tokens['refresh_token'],
        ]);

        if (is_wp_error($fresh)) {
            $data = $fresh->get_error_data();
            if (is_array($data) && isset($data['status']) && in_array((int) $data['status'], [400, 401], true)) {
                self::forget();
            }

            return $fresh;
        }

        self::store_tokens($tokens['dashboard_url'], $tokens['client_id'], $fresh, $tokens['site_secret']);

        return true;
    }

    /**
     * Disconnects: the dashboard revokes this site's client and every token it holds. When the
     * dashboard cannot be reached that way, the refresh token is revoked directly. The local
     * tokens are dropped either way.
     */
    public static function disconnect(): void
    {
        if (! self::is_connected()) {
            self::forget();

            return;
        }

        $tokens = self::tokens();
        $result = self::api('DELETE', 'site');

        if (is_wp_error($result) && $tokens['refresh_token'] !== '') {
            self::post_json($tokens['dashboard_url'].'/oauth2/revoke', [
                'client_id' => $tokens['client_id'],
                'token' => $tokens['refresh_token'],
                'token_type_hint' => 'refresh_token',
            ]);
        }

        self::forget();
    }

    /**
     * The client id and the site secret the dashboard checks in the ownership challenge.
     *
     * @return array{client_id: string, site_secret: string}
     */
    public static function site_secret(): array
    {
        $tokens = self::tokens();

        return ['client_id' => $tokens['client_id'], 'site_secret' => $tokens['site_secret']];
    }

    /**
     * Drops the stored tokens.
     */
    public static function forget(): void
    {
        delete_option(self::OPTION_TOKENS);
    }

    /**
     * The stored tokens, with every key present.
     */
    private static function tokens(): array
    {
        $stored = get_option(self::OPTION_TOKENS, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'dashboard_url' => isset($stored['dashboard_url']) ? (string) $stored['dashboard_url'] : '',
            'client_id' => isset($stored['client_id']) ? (string) $stored['client_id'] : '',
            'access_token' => isset($stored['access_token']) ? (string) $stored['access_token'] : '',
            'refresh_token' => isset($stored['refresh_token']) ? (string) $stored['refresh_token'] : '',
            'expires_at' => isset($stored['expires_at']) ? (int) $stored['expires_at'] : 0,
            'site_secret' => isset($stored['site_secret']) ? (string) $stored['site_secret'] : '',
        ];
    }

    /**
     * Stores a token response. The option is not autoloaded: only admin requests read it.
     *
     * @param  string  $dashboard  The dashboard URL.
     * @param  string  $client_id  The site's client id.
     * @param  array  $response  The token endpoint response.
     * @param  string  $site_secret  The site secret from the client registration.
     */
    private static function store_tokens(string $dashboard, string $client_id, array $response, string $site_secret): void
    {
        $value = [
            'dashboard_url' => $dashboard,
            'client_id' => $client_id,
            'access_token' => (string) ($response['access_token'] ?? ''),
            'refresh_token' => (string) ($response['refresh_token'] ?? ''),
            'expires_at' => time() + (int) ($response['expires_in'] ?? 0),
            'site_secret' => $site_secret,
        ];

        if (get_option(self::OPTION_TOKENS, null) === null) {
            add_option(self::OPTION_TOKENS, $value, '', false);

            return;
        }

        update_option(self::OPTION_TOKENS, $value, false);
    }

    /**
     * One raw request to the plugin API with the current access token.
     *
     * @param  string  $method  The HTTP method.
     * @param  string  $path  The path relative to API_BASE.
     * @param  array  $body  The JSON body.
     * @return array|WP_Error
     */
    private static function request(string $method, string $path, array $body)
    {
        $tokens = self::tokens();
        $args = [
            'method' => strtoupper($method),
            'timeout' => self::TIMEOUT,
            'headers' => [
                'Authorization' => 'Bearer '.$tokens['access_token'],
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ];
        if ($body !== []) {
            $args['body'] = wp_json_encode($body);
        }

        return wp_remote_request($tokens['dashboard_url'].self::API_BASE.ltrim($path, '/'), $args);
    }

    /**
     * POSTs a JSON body to a dashboard endpoint and decodes the answer.
     *
     * @param  string  $url  The endpoint.
     * @param  array  $body  The JSON body.
     * @return array|WP_Error
     */
    private static function post_json(string $url, array $body)
    {
        return self::decode(wp_remote_post($url, [
            'timeout' => self::TIMEOUT,
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            'body' => wp_json_encode($body),
        ]));
    }

    /**
     * The decoded JSON of a 2xx answer, else a WP_Error that carries the status and the
     * dashboard's own message.
     *
     * @param  array|WP_Error  $response  The HTTP response.
     * @return array|WP_Error
     */
    private static function decode($response)
    {
        if (is_wp_error($response)) {
            return new WP_Error('salescloser_unreachable', __('The SalesCloser dashboard could not be reached. Try again in a minute.', 'salescloser-widget'));
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
        $decoded = is_array($decoded) ? $decoded : [];

        if ($status >= 200 && $status < 300) {
            return $decoded;
        }

        $message = self::error_message($decoded);

        return new WP_Error('salescloser_api', $message !== '' ? $message : __('The SalesCloser dashboard refused the request.', 'salescloser-widget'), ['status' => $status]);
    }

    /**
     * The first human message of an error body (validation errors, then message, then error).
     *
     * @param  array  $decoded  The decoded error body.
     */
    private static function error_message(array $decoded): string
    {
        if (isset($decoded['errors']) && is_array($decoded['errors'])) {
            $first = reset($decoded['errors']);
            if (is_array($first) && isset($first[0]) && is_string($first[0])) {
                return sanitize_text_field($first[0]);
            }
        }

        foreach (['error_description', 'message', 'error'] as $key) {
            if (isset($decoded[$key]) && is_string($decoded[$key])) {
                return sanitize_text_field($decoded[$key]);
            }
        }

        return '';
    }

    /**
     * The site title as plain text. WordPress saves the title HTML-escaped ("Oak &amp; Loom"),
     * and the dashboard escapes it again when it shows it.
     */
    private static function site_name(): string
    {
        return wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    /**
     * The S256 code challenge of a verifier (base64url, no padding).
     *
     * @param  string  $verifier  The PKCE verifier.
     */
    private static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the PKCE S256 challenge is base64url by definition (RFC 7636).
    }
}
