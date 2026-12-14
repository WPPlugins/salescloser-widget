<?php

/**
 * The local copy the front end renders from: the dashboard URL, the agent embed key and the
 * embed mode. The connect callback and every Save write it from the connected dashboard. It
 * stays after a disconnect, and a copy that an older version saved by hand still renders. All
 * three values are public (they end up in the page source).
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Reads and saves the local copy.
 */
final class SalesCloser_Widget_Settings
{
    const OPTION_BASE_URL = 'salescloser_widget_base_url';

    const OPTION_AGENT_UUID = 'salescloser_widget_agent_uuid';

    const OPTION_EMBED = 'salescloser_widget_embed';

    const DEFAULT_DASHBOARD = 'https://app.salescloser.ai';

    const MODES = ['floating', 'bottom-bar', 'fullscreen', 'sidebar', 'inline'];

    /**
     * The options each mode keeps. The same list as the dashboard's config/site_embed_modes.php.
     */
    const MODE_OPTIONS = [
        'floating' => ['position', 'open_by_default'],
        'bottom-bar' => [],
        'fullscreen' => [],
        'sidebar' => ['position', 'width'],
        'inline' => ['width', 'height'],
    ];

    const POSITIONS = [
        'floating' => ['bottom-right', 'bottom-left'],
        'sidebar' => ['right', 'left'],
    ];

    /**
     * The local copy, sanitized.
     */
    public static function get(): array
    {
        return [
            'base_url' => untrailingslashit(esc_url_raw((string) get_option(self::OPTION_BASE_URL, ''))),
            'agent_uuid' => sanitize_text_field((string) get_option(self::OPTION_AGENT_UUID, '')),
            'embed' => self::sanitize_embed(get_option(self::OPTION_EMBED, [])),
        ];
    }

    /**
     * Saves the dashboard URL and the agent embed key (the connect callback and a Save).
     *
     * @param  string  $base_url  The dashboard URL.
     * @param  string  $agent_uuid  The agent embed key.
     */
    public static function save(string $base_url, string $agent_uuid): void
    {
        update_option(self::OPTION_BASE_URL, untrailingslashit(esc_url_raw($base_url)));
        update_option(self::OPTION_AGENT_UUID, sanitize_text_field($agent_uuid));
    }

    /**
     * Saves the embed mode and its options.
     *
     * @param  mixed  $embed  The embed choice.
     */
    public static function save_embed($embed): void
    {
        update_option(self::OPTION_EMBED, self::sanitize_embed($embed));
    }

    /**
     * Whether the front end has what it needs to render.
     */
    public static function connected(): bool
    {
        $settings = self::get();

        return $settings['base_url'] !== '' && $settings['agent_uuid'] !== '';
    }

    /**
     * The embed choice, reduced to a known mode and the options that mode keeps, each one checked.
     *
     * @param  mixed  $embed  The raw embed choice.
     */
    public static function sanitize_embed($embed): array
    {
        $embed = is_array($embed) ? $embed : [];
        $mode = isset($embed['mode']) && is_string($embed['mode']) && in_array($embed['mode'], self::MODES, true) ? $embed['mode'] : 'floating';
        $clean = ['mode' => $mode];

        foreach (self::MODE_OPTIONS[$mode] as $option) {
            $value = self::sanitize_option($mode, $option, $embed[$option] ?? null);
            if ($value !== null) {
                $clean[$option] = $value;
            }
        }

        return $clean;
    }

    /**
     * One option value, or null when it is empty or not allowed.
     *
     * @param  string  $mode  The embed mode.
     * @param  string  $option  The option name.
     * @param  mixed  $value  The raw value.
     * @return string|bool|null
     */
    private static function sanitize_option(string $mode, string $option, $value)
    {
        if ($option === 'open_by_default') {
            return in_array($value, [true, 1, '1', 'true', 'on'], true);
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        if ($option === 'position') {
            return in_array($value, self::POSITIONS[$mode] ?? [], true) ? $value : null;
        }

        return preg_match('/\A\d{1,4}(\.\d{1,2})?(px|%|vw|vh|rem|em)?\z/', $value) === 1 ? $value : null;
    }
}
