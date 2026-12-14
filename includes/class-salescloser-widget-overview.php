<?php

/**
 * The account overview of the plugin page: the credits and each agent's activity, from
 * GET {dashboard}/api/v2/wordpress/overview. The page never waits for it. The page script asks
 * for it after the first paint (wp_ajax_salescloser_widget_overview), and a copy stays in a
 * transient for one minute. Without the script, a link loads it with the page.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The overview: fetch, cache and the AJAX answer.
 */
final class SalesCloser_Widget_Overview
{
    const AJAX_ACTION = 'salescloser_widget_overview';

    const TRANSIENT_PREFIX = 'salescloser_widget_overview_';

    const TTL = 60;

    const LOAD_FLAG = 'scw_overview';

    /**
     * Registers the AJAX handler.
     */
    public static function init(): void
    {
        add_action('wp_ajax_'.self::AJAX_ACTION, [self::class, 'handle_ajax']);
    }

    /**
     * The overview for the first paint: the cached copy, or a fresh one when the no-script link
     * asked for it. Null means "load it after the first paint".
     */
    public static function for_page(): ?array
    {
        $cached = self::cached();
        if ($cached !== null) {
            return $cached;
        }

        if (! isset($_GET[self::LOAD_FLAG])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read that changes nothing.
            return null;
        }

        $fresh = self::fetch();

        return is_wp_error($fresh) ? null : $fresh;
    }

    /**
     * Reads the overview from the dashboard and keeps it for one minute.
     *
     * @return array|WP_Error
     */
    public static function fetch()
    {
        $answer = SalesCloser_Widget_Auth::api('GET', 'overview');
        if (is_wp_error($answer)) {
            return $answer;
        }

        if (! is_array($answer) || ! isset($answer['agents'], $answer['credits']) || ! is_array($answer['agents']) || ! is_array($answer['credits'])) {
            return new WP_Error('salescloser_overview_invalid', __('The SalesCloser dashboard sent an answer this plugin cannot use.', 'salescloser-widget'));
        }

        set_transient(self::transient(), $answer, self::TTL);

        return $answer;
    }

    /**
     * The cached copy, or null.
     */
    public static function cached(): ?array
    {
        $cached = get_transient(self::transient());

        return is_array($cached) ? $cached : null;
    }

    /**
     * Drops the cached copy. A save or a disconnect makes it old.
     */
    public static function forget(): void
    {
        delete_transient(self::transient());
    }

    /**
     * The transient name. It carries the site's OAuth client id, so a site that connects again,
     * maybe to another workspace, never shows the copy of the old connection.
     */
    public static function transient(): string
    {
        $tokens = get_option(SalesCloser_Widget_Auth::OPTION_TOKENS, []);
        $client_id = is_array($tokens) && isset($tokens['client_id']) && is_string($tokens['client_id']) ? $tokens['client_id'] : '';

        return self::TRANSIENT_PREFIX.md5($client_id);
    }

    /**
     * The page script's request: the credits and the agent stats as escaped HTML fragments.
     */
    public static function handle_ajax(): void
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You are not allowed to see this.', 'salescloser-widget')], 403);
        }

        check_ajax_referer(self::AJAX_ACTION);

        $overview = self::cached() ?? self::fetch();
        if (is_wp_error($overview)) {
            wp_send_json_error(['message' => $overview->get_error_message()], 502);
        }

        $agents = [];
        foreach ($overview['agents'] as $agent) {
            if (is_array($agent) && isset($agent['uuid']) && is_string($agent['uuid'])) {
                $agents[$agent['uuid']] = self::capture([SalesCloser_Widget_Overview_View::class, 'agent_stats'], $agent);
            }
        }

        wp_send_json_success([
            'credits' => self::capture([SalesCloser_Widget_Overview_View::class, 'credits'], $overview),
            'agents' => $agents,
        ]);
    }

    /**
     * The output of one view method, as a string.
     *
     * @param  callable  $render  The view method.
     * @param  mixed  ...$args  Its arguments.
     */
    private static function capture(callable $render, ...$args): string
    {
        ob_start();
        $render(...$args);

        return (string) ob_get_clean();
    }
}

SalesCloser_Widget_Overview::init();
