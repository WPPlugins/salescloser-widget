<?php
/**
 * The markup of the account strip and of the activity block in each agent card. Every value
 * from the dashboard is escaped here. The AJAX answer sends the same markup, so the page and
 * the script never build it twice.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The account strip and the agent activity.
 */
final class SalesCloser_Widget_Overview_View
{
    /**
     * The account strip: the workspace, the connection and the credits. The credits come from
     * the overview, or load after the first paint.
     *
     * @param  array  $site  The "site" object from GET site.
     * @param  array|null  $overview  The overview, when the page already has it.
     */
    public static function account(array $site, ?array $overview): void
    {
        $workspace = (string) ($site['workspace'] ?? '');
        $host = (string) wp_parse_url(SalesCloser_Widget_Auth::dashboard_url(), PHP_URL_HOST);
        ?>
		<section class="scw-account" aria-label="<?php echo esc_attr__('Your SalesCloser account', 'salescloser-widget'); ?>" data-scw-overview data-state="<?php echo esc_attr($overview === null ? 'loading' : 'ready'); ?>" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-action="<?php echo esc_attr(SalesCloser_Widget_Overview::AJAX_ACTION); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(SalesCloser_Widget_Overview::AJAX_ACTION)); ?>" data-unavailable="<?php echo esc_attr__('Activity is not available right now.', 'salescloser-widget'); ?>">
			<dl class="scw-account-facts">
				<?php if ($workspace !== '') { ?>
					<div class="scw-fact"><dt><?php echo esc_html__('Workspace', 'salescloser-widget'); ?></dt><dd class="scw-fact-strong"><?php echo esc_html($workspace); ?></dd></div>
				<?php } ?>
				<div class="scw-fact"><dt><?php echo esc_html__('Connection', 'salescloser-widget'); ?></dt><dd><span class="scw-chip-dot" aria-hidden="true"></span> <?php
                    /* translators: %s: the dashboard host, for example app.salescloser.ai. */
                    echo esc_html(sprintf(__('Connected to %s', 'salescloser-widget'), $host));
        ?></dd></div>
				<div class="scw-fact scw-fact-credits" data-scw-credits aria-live="polite">
					<?php
            if ($overview === null) {
                self::credits_loading();
            } else {
                self::credits($overview);
            }
        ?>
				</div>
			</dl>
			<template data-scw-credits-unavailable><?php self::credits_unavailable(); ?></template>
		</section>
		<?php
    }

    /**
     * The credits fact: what is left, when the period ends, and the billing link.
     *
     * @param  array  $overview  The overview from the dashboard.
     */
    public static function credits(array $overview): void
    {
        $credits = isset($overview['credits']) && is_array($overview['credits']) ? $overview['credits'] : [];
        $billing = isset($overview['links']['billing']) && is_string($overview['links']['billing']) ? $overview['links']['billing'] : '';
        if (isset($overview['plan']) && is_array($overview['plan'])) {
            self::plan($overview['plan'], $billing);

            return;
        }
        $state = isset($credits['state']) && is_string($credits['state']) ? $credits['state'] : 'none';
        $remaining = (int) ($credits['remaining'] ?? 0);
        $ends = isset($credits['period_ends_at']) && is_string($credits['period_ends_at']) ? strtotime($credits['period_ends_at']) : false;

        echo '<dt>'.esc_html__('Credits left', 'salescloser-widget').'</dt><dd class="scw-credits" data-state="'.esc_attr(self::credits_tone($state, $remaining)).'">';

        if ($state === 'none' || $state === 'trial_expired') {
            echo '<span class="scw-credits-note">'.esc_html($state === 'none' ? __('No active plan.', 'salescloser-widget') : __('Your free trial has ended.', 'salescloser-widget')).'</span>';
            SalesCloser_Widget_Admin_View::external_link($billing, __('Choose a plan', 'salescloser-widget'));
            echo '</dd>';

            return;
        }

        echo '<span class="scw-credits-value">'.esc_html(number_format_i18n($remaining)).'</span>';
        if ($ends) {
            $date = date_i18n((string) get_option('date_format', 'F j, Y'), $ends);
            /* translators: %s: a date, for example November 30, 2026. */
            $note = $state === 'trial' ? sprintf(__('Trial ends %s', 'salescloser-widget'), $date) : sprintf(__('Resets %s', 'salescloser-widget'), $date);
            echo '<span class="scw-credits-note">'.esc_html($note).'</span>';
        }
        SalesCloser_Widget_Admin_View::external_link($billing, ! empty($credits['can_buy_more']) ? __('Buy more credits', 'salescloser-widget') : __('Manage billing', 'salescloser-widget'));
        echo '</dd>';
    }

    /**
     * The site plan fact, in place of the credits when the site is on a site plan: the plan, the
     * trial end, the chats and minutes used, and what Free leaves out. The link opens the
     * dashboard billing page; it does not start a checkout.
     *
     * @param  array  $plan  The "plan" object from the overview.
     * @param  string  $billing  The dashboard billing link.
     */
    public static function plan(array $plan, string $billing): void
    {
        $chats = isset($plan['chats']) && is_array($plan['chats']) ? $plan['chats'] : [];
        $minutes = isset($plan['minutes']) && is_array($plan['minutes']) ? $plan['minutes'] : [];
        $used = (int) ($chats['used'] ?? 0);
        $included = isset($chats['included']) ? (int) $chats['included'] : null;
        $trialEnds = isset($plan['trial_ends_at']) && is_string($plan['trial_ends_at']) ? strtotime($plan['trial_ends_at']) : false;
        $atLimit = $included !== null && $used >= $included && ($plan['kind'] ?? '') !== 'paid';

        echo '<dt>'.esc_html__('Site plan', 'salescloser-widget').'</dt><dd class="scw-credits" data-scw-plan data-state="'.esc_attr($atLimit ? 'warning' : 'ok').'">';
        echo '<span class="scw-credits-value">'.esc_html((string) ($plan['name'] ?? '')).'</span>';
        if ($trialEnds) {
            /* translators: %s: a date, for example November 30, 2026. */
            echo '<span class="scw-credits-note">'.esc_html(sprintf(__('Trial ends %s', 'salescloser-widget'), date_i18n((string) get_option('date_format', 'F j, Y'), $trialEnds))).'</span>';
        }
        echo '<span class="scw-credits-note">'.esc_html($included === null
            /* translators: %s: the number of chats used. */
            ? sprintf(__('%s chats this period. No chat limit.', 'salescloser-widget'), number_format_i18n($used))
            /* translators: 1: the chats used, 2: the chats the plan includes. */
            : sprintf(__('%1$s of %2$s chats this period', 'salescloser-widget'), number_format_i18n($used), number_format_i18n($included))).'</span>';
        echo '<span class="scw-credits-note">'.esc_html(empty($plan['voice_video'])
            ? __('Chat only. No voice or video calls.', 'salescloser-widget')
            /* translators: 1: the call minutes used, 2: the minutes the plan includes. */
            : sprintf(__('%1$s of %2$s voice and video minutes', 'salescloser-widget'), number_format_i18n((int) ($minutes['used'] ?? 0)), number_format_i18n((int) ($minutes['included'] ?? 0)))).'</span>';
        if (! empty($plan['badge'])) {
            echo '<span class="scw-credits-note">'.esc_html__('You turned on the "Powered by SalesCloser" credit link.', 'salescloser-widget').'</span>';
        }
        if ($atLimit) {
            echo '<span class="scw-credits-note">'.esc_html__('You used all the chats of this period. New visitors cannot start a chat until the next period.', 'salescloser-widget').'</span>';
        }
        SalesCloser_Widget_Admin_View::external_link($billing, __('See plans', 'salescloser-widget'));
        echo '</dd>';
    }

    /**
     * The credits fact while the overview loads. Without the page script, a link loads it.
     */
    public static function credits_loading(): void
    {
        echo '<dt>'.esc_html__('Credits left', 'salescloser-widget').'</dt><dd class="scw-credits">';
        echo '<span class="scw-skeleton scw-skeleton-value" aria-hidden="true"></span><span class="screen-reader-text">'.esc_html__('Loading', 'salescloser-widget').'</span>';
        echo '<noscript><a class="scw-link" href="'.esc_url(add_query_arg([SalesCloser_Widget_Overview::LOAD_FLAG => '1'], SalesCloser_Widget_Admin::page_url())).'">'.esc_html__('Show credits and activity', 'salescloser-widget').'</a></noscript>';
        echo '</dd>';
    }

    /**
     * The credits fact when the dashboard did not answer: a quiet line and a retry.
     */
    public static function credits_unavailable(): void
    {
        echo '<dt>'.esc_html__('Credits left', 'salescloser-widget').'</dt><dd class="scw-credits" data-state="unavailable">';
        echo '<span class="scw-credits-note">'.esc_html__('Not available right now.', 'salescloser-widget').'</span>';
        echo '<button type="button" class="scw-link-button" data-scw-overview-retry>'.esc_html__('Try again', 'salescloser-widget').'</button>';
        echo '</dd>';
    }

    /**
     * The activity of one agent: the 30-day counts with the 7-day count under each, and the last
     * conversation. An agent with no activity gets one sentence on what to do next.
     *
     * @param  array  $agent  One agent from the overview.
     */
    public static function agent_stats(array $agent): void
    {
        $stats = isset($agent['stats']) && is_array($agent['stats']) ? $agent['stats'] : [];
        $long = isset($stats['last_30_days']) && is_array($stats['last_30_days']) ? $stats['last_30_days'] : [];
        $short = isset($stats['last_7_days']) && is_array($stats['last_7_days']) ? $stats['last_7_days'] : [];
        $last = isset($stats['last_conversation_at']) && is_string($stats['last_conversation_at']) ? strtotime($stats['last_conversation_at']) : false;

        if ((int) ($long['conversations'] ?? 0) === 0 && (int) ($long['leads'] ?? 0) === 0) {
            echo '<p class="scw-stats-empty"><span class="scw-stats-empty-title">'.esc_html__('No conversations in the last 30 days.', 'salescloser-widget').'</span> '.esc_html(self::empty_hint($agent)).'</p>';

            return;
        }

        echo '<div class="scw-stats-head"><span class="scw-stats-caption">'.esc_html__('Last 30 days', 'salescloser-widget').'</span>';
        if ($last) {
            /* translators: %s: a time span, for example "2 hours". */
            echo '<span class="scw-stats-last">'.esc_html(sprintf(__('Last conversation %s ago', 'salescloser-widget'), human_time_diff($last))).'</span>';
        }
        echo '</div><dl class="scw-stats">';
        foreach (self::stat_labels() as $key => $label) {
            echo '<div class="scw-stat"><dt>'.esc_html($label).'</dt><dd><span class="scw-stat-value">'.esc_html(number_format_i18n((int) ($long[$key] ?? 0))).'</span><span class="scw-stat-sub">';
            /* translators: %s: a count, for example 12. */
            echo esc_html(sprintf(__('%s in 7 days', 'salescloser-widget'), number_format_i18n((int) ($short[$key] ?? 0))));
            echo '</span></dd></div>';
        }
        echo '</dl>';
    }

    /**
     * The activity block while the overview loads.
     */
    public static function agent_stats_loading(): void
    {
        echo '<div class="scw-stats-loading" aria-hidden="true"><span class="scw-skeleton"></span><span class="scw-skeleton"></span><span class="scw-skeleton"></span></div>';
    }

    /**
     * The three counts and their labels.
     *
     * @return array<string, string>
     */
    private static function stat_labels(): array
    {
        return [
            'conversations' => __('Conversations', 'salescloser-widget'),
            'leads' => __('Leads', 'salescloser-widget'),
            'meetings' => __('Meetings', 'salescloser-widget'),
        ];
    }

    /**
     * What an agent with no activity needs next.
     *
     * @param  array  $agent  One agent from the overview.
     */
    private static function empty_hint(array $agent): string
    {
        if (! empty($agent['live_here'])) {
            return __('Your agent is live. New conversations show here.', 'salescloser-widget');
        }

        if (! empty($agent['on_this_site'])) {
            return __('Open your site once to start the agent there.', 'salescloser-widget');
        }

        return __('Use it on this site, or test it from SalesCloser.', 'salescloser-widget');
    }

    /**
     * The tone of the credits fact: a warning when nothing is left.
     *
     * @param  string  $state  The credits state.
     * @param  int  $remaining  The credits left.
     */
    private static function credits_tone(string $state, int $remaining): string
    {
        if ($state === 'none' || $state === 'trial_expired' || $remaining === 0) {
            return 'warning';
        }

        return 'ok';
    }
}
