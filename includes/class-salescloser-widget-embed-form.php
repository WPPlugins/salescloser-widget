<?php
/**
 * The "Agent on this site" form: the agent cards, the five embed style tiles, the options of the
 * chosen style with a live preview, and the save bar. CSS shows only the options of the chosen
 * style (and assets/admin.js does the same for browsers without :has()); every input keeps its
 * own name, so the handler reads the options of the chosen style only.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The agent and embed style form.
 */
final class SalesCloser_Widget_Embed_Form
{
    /**
     * The form, filled from the dashboard's copy of this site's choice.
     *
     * @param  array  $agents  The agents from the plugin API.
     * @param  array  $site  The site response from the plugin API.
     * @param  array  $links  The dashboard links from the plugin API.
     * @param  array|null  $notice  The notice the last action left.
     * @param  array|null  $overview  The account overview, when the page already has it.
     */
    public static function render(array $agents, array $site, array $links, ?array $notice, ?array $overview = null): void
    {
        $current = isset($site['site']) && is_array($site['site']) ? $site['site'] : [];
        $install = isset($current['install']['state']) ? (string) $current['install']['state'] : 'none';
        $activity = self::activity_by_agent($overview);
        $embed = SalesCloser_Widget_Settings::sanitize_embed($current['embed'] ?? []);
        $chosen = self::chosen_agent($agents, (string) ($current['agent_uuid'] ?? ''));
        $save_state = $notice !== null && $notice['context'] === 'save' ? $notice['type'] : 'idle';
        $labels = [
            'saving' => __('Saving...', 'salescloser-widget'),
            'dirty' => __('You have unsaved changes.', 'salescloser-widget'),
            'failed' => __('The changes were not saved. Try again.', 'salescloser-widget'),
            'offline' => __('The changes were not saved. Check your connection and try again.', 'salescloser-widget'),
        ];
        $tag_labels = self::tag_labels();
        ?>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="scw-form" data-sc-embed-form data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-labels="<?php echo esc_attr((string) wp_json_encode($labels)); ?>" data-tag-labels="<?php echo esc_attr((string) wp_json_encode($tag_labels)); ?>">
			<input type="hidden" name="action" value="salescloser_widget_save">
			<?php wp_nonce_field('salescloser_widget_save'); ?>

			<section class="scw-card scw-section" aria-labelledby="scw-agents-title">
				<div class="scw-section-head">
					<div>
						<h2 id="scw-agents-title" class="scw-h2"><?php echo esc_html__('Agent on this site', 'salescloser-widget'); ?></h2>
						<p class="scw-sub"><?php echo esc_html__('Visitors talk to the agent you pick.', 'salescloser-widget'); ?></p>
					</div>
					<?php SalesCloser_Widget_Admin_View::external_link($links['agents'] ?? '', __('Create an agent', 'salescloser-widget')); ?>
				</div>
				<fieldset class="scw-fieldset">
					<legend class="screen-reader-text"><?php echo esc_html__('Agent on this site', 'salescloser-widget'); ?></legend>
					<ul class="scw-agent-grid" role="list">
						<?php
                        foreach (array_values($agents) as $index => $agent) {
                            self::agent_card($agent, $index, $chosen, $install, $activity);
                        }
        ?>
					</ul>
				</fieldset>
			</section>

			<section class="scw-card scw-section" data-scw-style-section aria-labelledby="scw-style-title">
				<div class="scw-section-head">
					<div>
						<h2 id="scw-style-title" class="scw-h2"><?php echo esc_html__('How it shows on your site', 'salescloser-widget'); ?></h2>
						<p class="scw-sub"><?php echo esc_html__('Pick a style. The preview shows how it looks.', 'salescloser-widget'); ?></p>
					</div>
				</div>
				<fieldset class="scw-fieldset">
					<legend class="screen-reader-text"><?php echo esc_html__('Embed style', 'salescloser-widget'); ?></legend>
					<div class="scw-tiles">
						<?php foreach (SalesCloser_Widget_Settings::MODES as $mode) { ?>
							<label class="scw-tile">
								<input type="radio" class="scw-tile-input" name="salescloser_mode" value="<?php echo esc_attr($mode); ?>" <?php checked($embed['mode'], $mode); ?>>
								<?php SalesCloser_Widget_Preview::tile($mode); ?>
								<span class="scw-tile-name"><?php echo esc_html(self::mode_label($mode)); ?></span>
								<span class="scw-tile-desc"><?php echo esc_html(self::mode_description($mode)); ?></span>
							</label>
						<?php } ?>
					</div>
				</fieldset>
				<div class="scw-style-detail">
					<div class="scw-options">
						<?php SalesCloser_Widget_Embed_Options::render($embed); ?>
					</div>
					<figure class="scw-preview-figure">
						<?php SalesCloser_Widget_Preview::live($embed, (string) ($chosen['name'] ?? ''), self::collapses_to_pill($chosen)); ?>
						<figcaption class="scw-help"><?php echo esc_html__('Preview. Your site keeps its own look.', 'salescloser-widget'); ?></figcaption>
					</figure>
				</div>
			</section>

			<section class="scw-card scw-section" aria-labelledby="scw-credit-title">
				<div class="scw-section-head">
					<div>
						<h2 id="scw-credit-title" class="scw-h2"><?php echo esc_html__('Credit link', 'salescloser-widget'); ?></h2>
						<p class="scw-sub"><?php echo esc_html__('Optional. Off unless you turn it on.', 'salescloser-widget'); ?></p>
					</div>
				</div>
				<div class="scw-field">
					<label class="scw-switch" for="scw-show-credit">
						<input type="checkbox" role="switch" id="scw-show-credit" name="salescloser_show_credit" value="1" aria-describedby="scw-credit-help" <?php checked(! empty($current['show_credit'])); ?>>
						<span class="scw-switch-track" aria-hidden="true"><span class="scw-switch-thumb"></span></span>
						<span class="scw-label"><?php echo esc_html__('Show "Powered by SalesCloser" in the widget', 'salescloser-widget'); ?></span>
					</label>
					<p class="scw-help" id="scw-credit-help"><?php echo esc_html__('When on, the widget on your site shows a small "Powered by SalesCloser" link to salescloser.ai. When off, the widget shows no credit link.', 'salescloser-widget'); ?></p>
				</div>
			</section>

			<div class="scw-savebar">
				<p class="scw-save-status" data-scw-save-status data-state="<?php echo esc_attr($save_state); ?>" role="status" aria-live="polite"><?php SalesCloser_Widget_Admin::render_notice($notice, 'save'); ?></p>
				<button type="submit" class="button button-primary scw-save" data-scw-save><?php echo esc_html__('Save changes', 'salescloser-widget'); ?></button>
			</div>
		</form>
		<?php
    }

    /**
     * Whether the agent collapses to the pill on this site: every chat or hybrid agent does (the
     * plugin asks the loader for the pill). A voice/video agent keeps the round launcher.
     *
     * @param  array  $agent  One agent from the plugin API.
     */
    private static function collapses_to_pill(array $agent): bool
    {
        return in_array((string) ($agent['type'] ?? ''), ['chat_only', 'hybrid'], true);
    }

    /**
     * One agent card: a radio with the avatar, the name, the type and the state on this site,
     * then the agent's activity and its dashboard links. The links stay outside the label, so a
     * click on a link never changes the choice.
     *
     * @param  array  $agent  One agent from the plugin API.
     * @param  int  $index  The card position.
     * @param  array  $chosen  The chosen agent.
     * @param  string  $install  The install state of the site's agent: none, waiting, found or live.
     * @param  array  $activity  The overview agents, by uuid. Empty while the overview loads.
     */
    private static function agent_card(array $agent, int $index, array $chosen, string $install, array $activity): void
    {
        $uuid = (string) ($agent['uuid'] ?? '');
        $name = (string) ($agent['name'] ?? '');
        $links = isset($agent['links']) && is_array($agent['links']) ? $agent['links'] : [];
        $id = 'scw-agent-'.$index;
        $tag = ! empty($agent['on_this_site']) ? $install : '';
        $tag_labels = self::tag_labels();
        ?>
		<li class="scw-agent">
			<input type="radio" class="scw-agent-input" id="<?php echo esc_attr($id); ?>" name="salescloser_agent" data-pill="<?php echo self::collapses_to_pill($agent) ? 'true' : 'false'; ?>" value="<?php echo esc_attr($uuid); ?>" data-name="<?php echo esc_attr($name); ?>" <?php checked($uuid, (string) ($chosen['uuid'] ?? '')); ?>>
			<label class="scw-agent-label" for="<?php echo esc_attr($id); ?>">
				<?php self::avatar($agent); ?>
				<span class="scw-agent-text">
					<span class="scw-agent-name"><?php echo esc_html($name); ?></span>
					<span class="scw-agent-meta">
						<span class="scw-mode"><?php echo esc_html(SalesCloser_Widget_Admin_View::type_label((string) ($agent['type'] ?? ''))); ?></span>
						<span class="scw-agent-tag" data-scw-agent-tag data-state="<?php echo esc_attr($tag); ?>"<?php echo isset($tag_labels[$tag]) ? '' : ' hidden'; ?>><span class="scw-pill-dot" aria-hidden="true"></span><span data-scw-agent-tag-label><?php echo esc_html($tag_labels[$tag] ?? ''); ?></span></span>
					</span>
				</span>
				<span class="scw-agent-pick" aria-hidden="true"><span class="scw-agent-pick-idle"><?php echo esc_html__('Use on this site', 'salescloser-widget'); ?></span><span class="scw-agent-pick-on"><?php echo esc_html__('Selected', 'salescloser-widget'); ?></span></span>
				<span class="scw-agent-check" aria-hidden="true"><svg viewBox="0 0 16 16" width="16" height="16"><path d="M6.4 11.2 3.2 8l1-1 2.2 2.2 5.4-5.4 1 1z"/></svg></span>
			</label>
			<div class="scw-agent-stats" data-scw-agent-stats="<?php echo esc_attr($uuid); ?>">
				<?php
                if (isset($activity[$uuid])) {
                    SalesCloser_Widget_Overview_View::agent_stats($activity[$uuid]);
                } else {
                    SalesCloser_Widget_Overview_View::agent_stats_loading();
                }
        ?>
			</div>
			<div class="scw-agent-links">
				<?php
                SalesCloser_Widget_Admin_View::external_link($links['edit'] ?? '', __('Open in SalesCloser', 'salescloser-widget'), 'scw-agent-link', $name);
        SalesCloser_Widget_Admin_View::external_link($links['conversations'] ?? '', __('Conversations', 'salescloser-widget'), 'scw-agent-link', $name);
        SalesCloser_Widget_Admin_View::external_link($links['leads'] ?? '', __('Leads', 'salescloser-widget'), 'scw-agent-link', $name);
        ?>
			</div>
		</li>
		<?php
    }

    /**
     * The state tag of the site's agent, by install state.
     *
     * @return array<string, string>
     */
    private static function tag_labels(): array
    {
        return [
            'live' => __('Live on this site', 'salescloser-widget'),
            'found' => __('Found on this site', 'salescloser-widget'),
            'waiting' => __('Not live yet', 'salescloser-widget'),
        ];
    }

    /**
     * The overview agents by uuid, or nothing while the overview loads.
     *
     * @param  array|null  $overview  The account overview.
     * @return array<string, array>
     */
    private static function activity_by_agent(?array $overview): array
    {
        $agents = [];
        foreach (is_array($overview['agents'] ?? null) ? $overview['agents'] : [] as $agent) {
            if (is_array($agent) && isset($agent['uuid']) && is_string($agent['uuid'])) {
                $agents[$agent['uuid']] = $agent;
            }
        }

        return $agents;
    }

    /**
     * The agent photo, or its first letter.
     *
     * @param  array  $agent  One agent from the plugin API.
     */
    private static function avatar(array $agent): void
    {
        $name = (string) ($agent['name'] ?? '');
        if (! empty($agent['avatar_url'])) {
            echo '<img class="scw-avatar" src="'.esc_url((string) $agent['avatar_url']).'" alt="" width="40" height="40" loading="lazy">';

            return;
        }

        $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1));
        echo '<span class="scw-avatar scw-avatar-initial" aria-hidden="true">'.esc_html($initial).'</span>';
    }

    /**
     * The agent the site shows, else the first one, so the form never saves without an agent.
     *
     * @param  array  $agents  The agents from the plugin API.
     * @param  string  $uuid  The saved agent.
     */
    private static function chosen_agent(array $agents, string $uuid): array
    {
        foreach ($agents as $agent) {
            if ((string) ($agent['uuid'] ?? '') === $uuid && $uuid !== '') {
                return $agent;
            }
        }

        $first = reset($agents);

        return is_array($first) ? $first : [];
    }

    /**
     * A mode's label.
     *
     * @param  string  $mode  The mode key.
     */
    public static function mode_label(string $mode): string
    {
        $labels = [
            'floating' => __('Floating button', 'salescloser-widget'),
            'bottom-bar' => __('Bottom bar', 'salescloser-widget'),
            'fullscreen' => __('Full screen', 'salescloser-widget'),
            'sidebar' => __('Sidebar', 'salescloser-widget'),
            'inline' => __('Inline', 'salescloser-widget'),
        ];

        return $labels[$mode] ?? $mode;
    }

    /**
     * A mode's one-line description.
     *
     * @param  string  $mode  The mode key.
     */
    private static function mode_description(string $mode): string
    {
        $descriptions = [
            'floating' => __('A chat button in a corner of every page.', 'salescloser-widget'),
            'bottom-bar' => __('A slim bar across the bottom of every page.', 'salescloser-widget'),
            'fullscreen' => __('The agent fills the whole page.', 'salescloser-widget'),
            'sidebar' => __('A panel docked to one side of every page.', 'salescloser-widget'),
            'inline' => __('Inside your content, where you put it.', 'salescloser-widget'),
        ];

        return $descriptions[$mode] ?? '';
    }
}
