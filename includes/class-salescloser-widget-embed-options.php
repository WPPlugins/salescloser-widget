<?php
/**
 * The options of each embed style, one group per style, tagged with data-sc-mode-option. Each
 * group keeps its own input names (salescloser_position_floating, salescloser_width_sidebar, ...),
 * so switching styles never carries another style's value.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The option groups of the embed styles.
 */
final class SalesCloser_Widget_Embed_Options
{
    /**
     * Every group; the chosen style's group shows, the others are hidden.
     *
     * @param  array  $embed  The current embed choice.
     */
    public static function render(array $embed): void
    {
        $mode = $embed['mode'];

        self::open('floating', $mode);
        self::positions('floating', $mode === 'floating' ? (string) ($embed['position'] ?? '') : '');
        self::open_by_default(! empty($embed['open_by_default']));
        echo '</div>';

        self::open('bottom-bar', $mode);
        self::nothing(__('Nothing else to set. The bar shows on every page.', 'salescloser-widget'));
        echo '</div>';

        self::open('fullscreen', $mode);
        self::nothing(__('Nothing else to set. Use it on a page made for the agent, like a landing page.', 'salescloser-widget'));
        echo '</div>';

        self::open('sidebar', $mode);
        self::positions('sidebar', $mode === 'sidebar' ? (string) ($embed['position'] ?? '') : '');
        self::size('salescloser_width_sidebar', 'scw-width-sidebar', __('Width', 'salescloser-widget'), $mode === 'sidebar' ? (string) ($embed['width'] ?? '') : '', '380px');
        echo '</div>';

        self::open('inline', $mode);
        echo '<div class="scw-field-row">';
        self::size('salescloser_width_inline', 'scw-width-inline', __('Width', 'salescloser-widget'), $mode === 'inline' ? (string) ($embed['width'] ?? '') : '', '100%');
        self::size('salescloser_height', 'scw-height', __('Height', 'salescloser-widget'), (string) ($embed['height'] ?? ''), '600px');
        echo '</div>';
        self::shortcode();
        echo '</div>';
    }

    /**
     * The start of one style's group.
     *
     * @param  string  $group  The style of the group.
     * @param  string  $mode  The chosen style.
     */
    private static function open(string $group, string $mode): void
    {
        echo '<div class="scw-option-group" data-sc-mode-option="'.esc_attr($group).'"'.($group === $mode ? ' data-active' : '').'>';
        echo '<p class="scw-option-title">'.esc_html(SalesCloser_Widget_Embed_Form::mode_label($group)).'</p>';
    }

    /**
     * The position as a segmented control.
     *
     * @param  string  $mode  The style.
     * @param  string  $value  The saved position.
     */
    private static function positions(string $mode, string $value): void
    {
        $positions = SalesCloser_Widget_Settings::POSITIONS[$mode];
        $value = in_array($value, $positions, true) ? $value : $positions[0];
        ?>
		<fieldset class="scw-field">
			<legend class="scw-label"><?php echo esc_html__('Position', 'salescloser-widget'); ?></legend>
			<div class="scw-segmented">
				<?php foreach ($positions as $position) { ?>
					<label class="scw-segment">
						<input type="radio" name="salescloser_position_<?php echo esc_attr($mode); ?>" value="<?php echo esc_attr($position); ?>" <?php checked($value, $position); ?>>
						<span><?php echo esc_html(self::position_label($position)); ?></span>
					</label>
				<?php } ?>
			</div>
		</fieldset>
		<?php
    }

    /**
     * "Open the chat when the page loads" as a switch.
     *
     * @param  bool  $on  The saved value.
     */
    private static function open_by_default(bool $on): void
    {
        ?>
		<div class="scw-field">
			<label class="scw-switch" for="scw-open-by-default">
				<input type="checkbox" role="switch" id="scw-open-by-default" name="salescloser_open_by_default" value="1" aria-describedby="scw-open-help" <?php checked($on); ?>>
				<span class="scw-switch-track" aria-hidden="true"><span class="scw-switch-thumb"></span></span>
				<span class="scw-label"><?php echo esc_html__('Open the chat when the page loads', 'salescloser-widget'); ?></span>
			</label>
			<p class="scw-help" id="scw-open-help"><?php echo esc_html__('Visitors see the agent right away. Off: they open it with the button.', 'salescloser-widget'); ?></p>
		</div>
		<?php
    }

    /**
     * A width or height field.
     *
     * @param  string  $name  The input name.
     * @param  string  $id  The input id.
     * @param  string  $label  The label.
     * @param  string  $value  The saved value.
     * @param  string  $placeholder  The default.
     */
    private static function size(string $name, string $id, string $label, string $value, string $placeholder): void
    {
        ?>
		<div class="scw-field">
			<label class="scw-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?> <span class="scw-optional"><?php echo esc_html__('(optional)', 'salescloser-widget'); ?></span></label>
			<input id="<?php echo esc_attr($id); ?>" class="scw-input scw-input-short" name="<?php echo esc_attr($name); ?>" type="text" maxlength="12" spellcheck="false" placeholder="<?php echo esc_attr($placeholder); ?>" value="<?php echo esc_attr($value); ?>" aria-describedby="<?php echo esc_attr($id); ?>-help">
			<p class="scw-help" id="<?php echo esc_attr($id); ?>-help">
				<?php
                /* translators: %s: the default size, for example 380px. */
                echo esc_html(sprintf(__('A number with px or %%. Empty uses %s.', 'salescloser-widget'), $placeholder));
        ?>
			</p>
		</div>
		<?php
    }

    /**
     * Where the inline agent goes, with a copy button for the shortcode.
     */
    private static function shortcode(): void
    {
        ?>
		<div class="scw-field">
			<p class="scw-label" id="scw-shortcode-label"><?php echo esc_html__('Where it shows', 'salescloser-widget'); ?></p>
			<div class="scw-shortcode">
				<code id="scw-shortcode">[salescloser_widget]</code>
				<button type="button" class="button button-small" data-scw-copy="#scw-shortcode" data-copied="<?php echo esc_attr__('Copied', 'salescloser-widget'); ?>" aria-describedby="scw-shortcode-label"><?php echo esc_html__('Copy', 'salescloser-widget'); ?></button>
			</div>
			<p class="scw-help"><?php echo esc_html__('Paste the shortcode in a page or a post. Without it, the agent shows at the end of each page.', 'salescloser-widget'); ?></p>
		</div>
		<?php
    }

    /**
     * A line for the styles that take no options.
     *
     * @param  string  $text  The line.
     */
    private static function nothing(string $text): void
    {
        echo '<p class="scw-help scw-nothing">'.esc_html($text).'</p>';
    }

    /**
     * A readable position.
     *
     * @param  string  $position  The position key.
     */
    private static function position_label(string $position): string
    {
        $labels = [
            'bottom-right' => __('Bottom right', 'salescloser-widget'),
            'bottom-left' => __('Bottom left', 'salescloser-widget'),
            'right' => __('Right', 'salescloser-widget'),
            'left' => __('Left', 'salescloser-widget'),
        ];

        return $labels[$position] ?? $position;
    }
}
