<?php

/**
 * The SalesCloser mark: the two slanted strokes of the dashboard logo (public/mcp-icons/icon.svg),
 * each in the purple-to-red brand gradient. The directory icon and banner use the same mark.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The brand mark.
 */
final class SalesCloser_Widget_Brand
{
    const MARK_TOP = 'M79.45,197.19H0L133.5,25.22C145.85,9.31,164.86,0,185.01,0h79.45l-133.5,171.96c-12.35,15.91-31.37,25.22-51.51,25.22Z';

    const MARK_BOTTOM = 'M146.05,291.97l-79.45.32L199.4,119.79c12.29-15.96,31.26-25.35,51.41-25.43l79.45-.32-132.8,172.5c-12.29,15.96-31.26,25.35-51.41,25.43Z';

    /**
     * The mark in the brand gradient, decorative (the page title names the product).
     *
     * @param  int  $size  The size in pixels.
     */
    public static function mark(int $size = 28): void
    {
        static $count = 0;
        $count++;
        $top = 'scw-mark-'.$count.'-top';
        $bottom = 'scw-mark-'.$count.'-bottom';
        ?>
		<svg class="scw-mark" width="<?php echo (int) $size; ?>" height="<?php echo (int) $size; ?>" viewBox="0 0 330.26 292.29" aria-hidden="true" focusable="false">
			<defs>
				<linearGradient id="<?php echo esc_attr($top); ?>" x1="0" y1="98.59" x2="264.46" y2="98.59" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#964bff"/><stop offset="1" stop-color="#ff4b4b"/></linearGradient>
				<linearGradient id="<?php echo esc_attr($bottom); ?>" x1="66.6" y1="193.17" x2="330.26" y2="193.17" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#964bff"/><stop offset="1" stop-color="#ff4b4b"/></linearGradient>
			</defs>
			<path fill="url(#<?php echo esc_attr($top); ?>)" d="<?php echo esc_attr(self::MARK_TOP); ?>"/>
			<path fill="url(#<?php echo esc_attr($bottom); ?>)" d="<?php echo esc_attr(self::MARK_BOTTOM); ?>"/>
		</svg>
		<?php
    }
}
