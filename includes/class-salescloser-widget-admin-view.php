<?php
/**
 * The markup of the plugin page sections. Every value from the dashboard is escaped here.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The plugin page sections: header, welcome, connected (account, status, agents and style) and
 * connection.
 */
final class SalesCloser_Widget_Admin_View
{
    /**
     * The GET site answer of this request, kept for the connection section.
     *
     * @var array|null
     */
    private static $site = null;

    /**
     * The page header: the mark, the product name and, once connected, a quiet "Connected" chip.
     * The hr tells WordPress to put other plugins' admin notices below the header.
     */
    public static function header(): void
    {
        ?>
		<header class="scw-header">
			<?php SalesCloser_Widget_Brand::mark(32); ?>
			<h1 class="scw-title"><?php echo esc_html__('SalesCloser', 'salescloser-widget'); ?></h1>
			<?php if (SalesCloser_Widget_Auth::is_connected()) { ?>
				<span class="scw-chip"><span class="scw-chip-dot" aria-hidden="true"></span><?php echo esc_html__('Connected', 'salescloser-widget'); ?></span>
			<?php } ?>
		</header>
		<hr class="wp-header-end">
		<?php
    }

    /**
     * Before connect: what the agent does, three steps and one button. No form field: the site
     * connects to the dashboard it already knows.
     */
    public static function welcome(): void
    {
        $host = (string) wp_parse_url(SalesCloser_Widget_Auth::dashboard_url(), PHP_URL_HOST);
        ?>
		<section class="scw-card scw-welcome" aria-labelledby="scw-welcome-title">
			<div class="scw-welcome-copy">
				<h2 id="scw-welcome-title" class="scw-display"><?php echo esc_html__('Put an AI sales agent on your site', 'salescloser-widget'); ?></h2>
				<p class="scw-lead"><?php echo esc_html__('It answers visitors, books meetings and captures leads, by chat or by voice, on every page.', 'salescloser-widget'); ?></p>
				<ol class="scw-steps" role="list">
					<?php
                    self::step(1, __('Connect your account', 'salescloser-widget'), __('Sign in, or create your account. It takes a minute.', 'salescloser-widget'));
        self::step(2, __('Pick your agent', 'salescloser-widget'), __('Use an agent you built, or build one in your dashboard.', 'salescloser-widget'));
        self::step(3, __('Choose how it shows', 'salescloser-widget'), __('A chat button, a bar, a sidebar, full screen or inline.', 'salescloser-widget'));
        ?>
				</ol>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="scw-welcome-action">
					<input type="hidden" name="action" value="salescloser_widget_connect">
					<?php wp_nonce_field('salescloser_widget_connect'); ?>
					<button type="submit" class="button button-primary button-hero scw-connect"><?php echo esc_html__('Connect with SalesCloser', 'salescloser-widget'); ?></button>
					<p class="scw-fineprint">
						<?php
            /* translators: %s: the SalesCloser dashboard host, for example app.salescloser.ai. */
            echo esc_html(sprintf(__('You approve the connection on %s, then you come back here.', 'salescloser-widget'), $host));
        ?>
					</p>
					<?php if (SalesCloser_Widget_Settings::connected()) { ?>
						<p class="scw-fineprint"><?php echo esc_html__('Your site shows an agent that was saved earlier. Connect to change the agent or its style.', 'salescloser-widget'); ?></p>
					<?php } ?>
				</form>
			</div>
			<?php SalesCloser_Widget_Preview::welcome(); ?>
		</section>
		<?php
    }

    /**
     * The connected page: the site status, then the agents and the style, or an empty or an
     * error state.
     *
     * @param  array|null  $notice  The notice the last action left.
     */
    public static function connected(?array $notice): void
    {
        $site = SalesCloser_Widget_Auth::api('GET', 'site');
        $agents = is_wp_error($site) ? $site : SalesCloser_Widget_Auth::api('GET', 'agents');

        if (is_wp_error($agents)) {
            if (! SalesCloser_Widget_Auth::is_connected()) {
                echo '<div class="scw-notice scw-notice-error" role="alert"><p>'.esc_html($agents->get_error_message()).' '.esc_html__('Connect again to continue.', 'salescloser-widget').'</p></div>';
                self::welcome();

                return;
            }
            self::problem($agents->get_error_message());

            return;
        }

        self::$site = $site;
        $links = isset($agents['links']) && is_array($agents['links']) ? $agents['links'] : [];
        $list = isset($agents['agents']) && is_array($agents['agents']) ? $agents['agents'] : [];
        $current = isset($site['site']) && is_array($site['site']) ? $site['site'] : [];

        if ($list === []) {
            self::empty_state($links);

            return;
        }

        $overview = SalesCloser_Widget_Overview::for_page();
        SalesCloser_Widget_Overview_View::account($current, $overview);
        self::status(self::site_status($current), $links);

        SalesCloser_Widget_Embed_Form::render($list, $site, $links, $notice, $overview);
    }

    /**
     * The site status as one state, a label and a sentence, from the dashboard's install status:
     * live (a widget loaded), found (the code was seen, no visitor loaded it yet), waiting (an
     * agent is saved, nothing seen yet) or none (no agent saved).
     *
     * @param  array  $site  The "site" object from the plugin API.
     * @return array{state: string, label: string, detail: string}
     */
    public static function site_status(array $site): array
    {
        if (empty($site['agent_uuid'])) {
            return [
                'state' => 'none',
                'label' => __('Not on your site', 'salescloser-widget'),
                'detail' => __('Pick an agent below and save to put it on your site.', 'salescloser-widget'),
            ];
        }

        $install = isset($site['install']) && is_array($site['install']) ? $site['install'] : [];
        if (($install['state'] ?? '') === 'found') {
            return [
                'state' => 'found',
                'label' => __('Found on your site', 'salescloser-widget'),
                'detail' => __('We found your agent on your site. It turns Live when a visitor loads a page.', 'salescloser-widget'),
            ];
        }

        if (($install['state'] ?? '') !== 'live') {
            return [
                'state' => 'waiting',
                'label' => __('Waiting for the first visit', 'salescloser-widget'),
                'detail' => __('Your agent is saved. Open your site once: the status turns Live when the agent loads there.', 'salescloser-widget'),
            ];
        }

        $seen = isset($install['seen_at']) ? strtotime((string) $install['seen_at']) : false;

        return [
            'state' => 'live',
            'label' => __('Live', 'salescloser-widget'),
            'detail' => $seen
                /* translators: %s: a time span, for example "5 minutes". */
                ? sprintf(__('Visitors can talk to your agent. Last seen on your site %s ago.', 'salescloser-widget'), human_time_diff($seen))
                : __('Visitors can talk to your agent.', 'salescloser-widget'),
        ];
    }

    /**
     * The status strip with the site and dashboard links.
     *
     * @param  array  $status  From site_status().
     * @param  array  $links  The dashboard links from the plugin API.
     */
    private static function status(array $status, array $links): void
    {
        ?>
		<section class="scw-status" data-scw-status data-state="<?php echo esc_attr($status['state']); ?>" aria-labelledby="scw-status-label">
			<div class="scw-status-main">
				<span class="scw-pill" id="scw-status-label"><span class="scw-pill-dot" aria-hidden="true"></span><span data-scw-status-label><?php echo esc_html($status['label']); ?></span></span>
				<p class="scw-status-detail" data-scw-status-detail><?php echo esc_html($status['detail']); ?></p>
			</div>
			<div class="scw-status-actions">
				<?php self::external_link(home_url('/'), __('View site', 'salescloser-widget'), 'button'); ?>
				<?php self::external_link($links['agents'] ?? '', __('Open dashboard', 'salescloser-widget'), 'button'); ?>
			</div>
		</section>
		<?php
    }

    /**
     * No website agent in the workspace yet.
     *
     * @param  array  $links  The dashboard links from the plugin API.
     */
    private static function empty_state(array $links): void
    {
        ?>
		<section class="scw-card scw-empty" aria-labelledby="scw-empty-title">
			<div class="scw-empty-art" aria-hidden="true"><span></span><span></span><span></span></div>
			<h2 id="scw-empty-title" class="scw-h2"><?php echo esc_html__('Create your first agent', 'salescloser-widget'); ?></h2>
			<p class="scw-sub"><?php echo esc_html__('Your workspace has no website agent yet. Build one in your dashboard in a few minutes, then come back here to put it on your site.', 'salescloser-widget'); ?></p>
			<div class="scw-actions">
				<?php self::external_link($links['agents'] ?? '', __('Create your first agent', 'salescloser-widget'), 'button button-primary'); ?>
				<a class="button" href="<?php echo esc_url(SalesCloser_Widget_Admin::page_url()); ?>"><?php echo esc_html__('I created one, refresh', 'salescloser-widget'); ?></a>
			</div>
		</section>
		<?php
    }

    /**
     * The dashboard could not be read.
     *
     * @param  string  $message  The error message.
     */
    private static function problem(string $message): void
    {
        ?>
		<section class="scw-card scw-problem" role="alert" aria-labelledby="scw-problem-title">
			<h2 id="scw-problem-title" class="scw-h2"><?php echo esc_html__('We could not load your agents', 'salescloser-widget'); ?></h2>
			<p class="scw-sub"><?php echo esc_html($message); ?></p>
			<div class="scw-actions"><a class="button button-primary" href="<?php echo esc_url(SalesCloser_Widget_Admin::page_url()); ?>"><?php echo esc_html__('Try again', 'salescloser-widget'); ?></a></div>
		</section>
		<?php
    }

    /**
     * The connection: which workspace and dashboard, and a quiet Disconnect with a confirmation.
     */
    public static function connection(): void
    {
        if (! SalesCloser_Widget_Auth::is_connected()) {
            return;
        }

        $host = (string) wp_parse_url(SalesCloser_Widget_Auth::dashboard_url(), PHP_URL_HOST);
        $workspace = is_array(self::$site) ? (string) (self::$site['site']['workspace'] ?? '') : '';
        ?>
		<section class="scw-connection" aria-labelledby="scw-connection-title">
			<h2 id="scw-connection-title" class="scw-h3"><?php echo esc_html__('Connection', 'salescloser-widget'); ?></h2>
			<p class="scw-sub">
				<?php
                echo esc_html($workspace !== ''
                    /* translators: 1: the SalesCloser workspace name, 2: the dashboard host. */
                    ? sprintf(__('This site is connected to the workspace “%1$s” on %2$s.', 'salescloser-widget'), $workspace, $host)
                    /* translators: %s: the dashboard host. */
                    : sprintf(__('This site is connected to %s.', 'salescloser-widget'), $host));
        ?>
			</p>
			<details class="scw-confirm">
				<summary class="scw-danger-link"><?php echo esc_html__('Disconnect this site', 'salescloser-widget'); ?></summary>
				<div class="scw-confirm-panel">
					<p><?php echo esc_html__('The widget stays on your site with the last saved agent. To remove it, deactivate the plugin. You can connect again at any time.', 'salescloser-widget'); ?></p>
					<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
						<input type="hidden" name="action" value="salescloser_widget_disconnect">
						<?php wp_nonce_field('salescloser_widget_disconnect'); ?>
						<button type="submit" class="button scw-button-danger"><?php echo esc_html__('Disconnect', 'salescloser-widget'); ?></button>
					</form>
				</div>
			</details>
		</section>
		<?php
    }

    /**
     * A dashboard link that opens in a new tab, or nothing when the API gave none.
     *
     * @param  mixed  $url  The link.
     * @param  string  $label  The link text.
     * @param  string  $class  The link classes.
     * @param  string  $context  Extra screen reader text, for example the agent name.
     */
    public static function external_link($url, string $label, string $class = 'scw-link', string $context = ''): void
    {
        if (! is_string($url) || $url === '') {
            return;
        }

        $hidden = trim($context.' '.__('(opens in a new tab)', 'salescloser-widget'));
        echo '<a class="'.esc_attr($class).'" href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html($label).'<span class="scw-external" aria-hidden="true"></span><span class="screen-reader-text"> '.esc_html($hidden).'</span></a>';
    }

    /**
     * A readable agent type.
     *
     * @param  string  $type  The agent's interaction mode.
     */
    public static function type_label(string $type): string
    {
        $labels = [
            'chat_only' => __('Chat', 'salescloser-widget'),
            'hybrid' => __('Chat and voice', 'salescloser-widget'),
            'voice_video' => __('Voice and video', 'salescloser-widget'),
        ];

        return $labels[$type] ?? __('Voice and video', 'salescloser-widget');
    }

    /**
     * One numbered step of the welcome.
     *
     * @param  int  $number  The step number.
     * @param  string  $title  The step title.
     * @param  string  $text  The step sentence.
     */
    private static function step(int $number, string $title, string $text): void
    {
        echo '<li class="scw-step"><span class="scw-step-number" aria-hidden="true">'.(int) $number.'</span><span class="scw-step-text"><strong>'.esc_html($title).'</strong><span>'.esc_html($text).'</span></span></li>';
    }
}
