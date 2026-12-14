<?php

/**
 * Drawings of the widget on a page, in HTML and CSS only (no images, nothing remote): the welcome
 * illustration, the small drawing on each embed style tile and the live preview. All are
 * decorative (aria-hidden): the text next to them says the same thing.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The widget drawings.
 */
final class SalesCloser_Widget_Preview
{
    /**
     * The welcome illustration: a site with the chat open and a short conversation.
     */
    public static function welcome(): void
    {
        ?>
		<div class="scw-art" aria-hidden="true">
			<div class="scw-art-window">
				<div class="scw-preview-chrome"><span class="scw-dots"><i></i><i></i><i></i></span><span class="scw-preview-url"><?php echo esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)); ?></span></div>
				<div class="scw-art-page">
					<div class="scw-sk scw-sk-nav"></div>
					<div class="scw-sk scw-sk-hero"></div>
					<div class="scw-sk scw-sk-line"></div>
					<div class="scw-sk scw-sk-line scw-sk-short"></div>
					<div class="scw-sk-cards"><i></i><i></i><i></i></div>
				</div>
				<div class="scw-art-chat">
					<div class="scw-chat-head"><span class="scw-pv-avatar">A</span><span class="scw-chat-name"><?php echo esc_html__('Ava, your sales agent', 'salescloser-widget'); ?></span><span class="scw-chat-live"></span></div>
					<div class="scw-art-messages">
						<p class="scw-bubble scw-bubble-agent"><?php echo esc_html__('Hi! Looking for the right plan for your team?', 'salescloser-widget'); ?></p>
						<p class="scw-bubble scw-bubble-user"><?php echo esc_html__('Yes, we are five people.', 'salescloser-widget'); ?></p>
						<p class="scw-bubble scw-bubble-agent"><?php echo esc_html__('Then Team fits best. Want a quick call to see it?', 'salescloser-widget'); ?></p>
					</div>
				</div>
				<span class="scw-pv-pill scw-art-launcher"><span class="scw-pv-avatar">A</span><span class="scw-pv-pill-name"><?php echo esc_html__('Ava', 'salescloser-widget'); ?></span></span>
			</div>
		</div>
		<?php
    }

    /**
     * The small drawing on an embed style tile.
     *
     * @param  string  $mode  The embed mode.
     */
    public static function tile(string $mode): void
    {
        echo '<span class="scw-tile-art" data-art="'.esc_attr($mode).'" aria-hidden="true"><span class="scw-ta-line"></span><span class="scw-ta-line scw-ta-short"></span><span class="scw-ta-w"></span></span>';
    }

    /**
     * The live preview of the chosen style. The page script keeps its data attributes in step
     * with the form; without the script it shows the saved choice.
     *
     * @param  array  $embed  The current embed choice.
     * @param  string  $agent_name  The chosen agent's name.
     * @param  bool  $pill  Whether the chosen agent collapses to the pill (chat and hybrid agents; a voice/video agent keeps the round launcher).
     */
    public static function live(array $embed, string $agent_name, bool $pill = true): void
    {
        $initial = function_exists('mb_substr') ? mb_substr($agent_name, 0, 1) : substr($agent_name, 0, 1);
        ?>
		<div class="scw-preview" data-scw-preview data-mode="<?php echo esc_attr($embed['mode']); ?>" data-position="<?php echo esc_attr((string) ($embed['position'] ?? '')); ?>" data-open="<?php echo ! empty($embed['open_by_default']) ? 'true' : 'false'; ?>" data-pill="<?php echo $pill ? 'true' : 'false'; ?>" aria-hidden="true">
			<div class="scw-preview-chrome"><span class="scw-dots"><i></i><i></i><i></i></span><span class="scw-preview-url"><?php echo esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)); ?></span></div>
			<div class="scw-preview-viewport">
				<div class="scw-preview-page">
					<div class="scw-sk scw-sk-nav"></div>
					<div class="scw-sk scw-sk-hero"></div>
					<div class="scw-sk scw-sk-line"></div>
					<div class="scw-sk scw-sk-line scw-sk-short"></div>
					<div class="scw-pv-inline"><?php self::chat($agent_name, $initial); ?></div>
					<div class="scw-sk-cards"><i></i><i></i><i></i></div>
					<div class="scw-sk scw-sk-line"></div>
					<div class="scw-sk scw-sk-line scw-sk-short"></div>
					<div class="scw-sk-cards"><i></i><i></i><i></i></div>
				</div>
				<div class="scw-pv-floating"><div class="scw-pv-panel"><?php self::chat($agent_name, $initial); ?></div><span class="scw-pv-pill"><span class="scw-pv-avatar" data-scw-preview-initial><?php echo esc_html($initial); ?></span><span class="scw-pv-pill-name" data-scw-preview-name><?php echo esc_html($agent_name); ?></span></span><span class="scw-pv-bubble"></span></div>
				<div class="scw-pv-bar"><span class="scw-pv-avatar" data-scw-preview-initial><?php echo esc_html($initial); ?></span><span class="scw-pv-bar-text" data-scw-preview-name><?php echo esc_html($agent_name); ?></span><span class="scw-pv-bar-cta"></span></div>
				<div class="scw-pv-sidebar"><?php self::chat($agent_name, $initial); ?></div>
				<div class="scw-pv-full"><?php self::chat($agent_name, $initial); ?></div>
			</div>
		</div>
		<?php
    }

    /**
     * A small chat window with the agent's name and placeholder messages.
     *
     * @param  string  $agent_name  The agent's name.
     * @param  string  $initial  The first letter of the name.
     */
    private static function chat(string $agent_name, string $initial): void
    {
        ?>
		<div class="scw-chat">
			<div class="scw-chat-head"><span class="scw-pv-avatar" data-scw-preview-initial><?php echo esc_html($initial); ?></span><span class="scw-chat-name" data-scw-preview-name><?php echo esc_html($agent_name); ?></span><span class="scw-chat-live"></span></div>
			<div class="scw-chat-body"><i class="scw-msg"></i><i class="scw-msg scw-msg-user"></i><i class="scw-msg scw-msg-short"></i></div>
		</div>
		<?php
    }
}
