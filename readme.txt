=== SalesCloser Widget ===
Contributors: salescloser, amirscpj
Tags: chat, ai, agent, widget
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.0
WC requires at least: 8.2
WC tested up to: 11.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Puts your SalesCloser AI agent on this site. Connect your account, choose the agent and the embed style, and change your assistant's settings in wp-admin.

== Description ==

Connect the site to your SalesCloser account with one button. The plugin then shows your agents, lets you choose the agent for this site and the embed style, and links each agent to its page in your dashboard. The agent answers visitors' chats and calls, books meetings and captures leads.

The plugin requires a SalesCloser account (free trial or paid plan, see https://salescloser.ai). You can create one from the plugin when you connect. Without an account the plugin shows no widget.

Once the site is connected, the SalesCloser Assistant page under Settings shows your assistant inside wp-admin: its settings and appearance, its face and voice, its knowledge, its inbox and its analytics. Your plan and your team stay on your SalesCloser dashboard.

Embed styles:

* Floating button (bottom right or bottom left, closed or open when the page loads)
* Bottom bar
* Full screen
* Sidebar (right or left, with a width)
* Inline (where you put the [salescloser_widget] shortcode, or at the end of the page, with a width and a height)

== Installation ==

1. Install and activate the plugin, then go to Settings → SalesCloser Widget (or click "Settings" under the plugin on the Plugins screen).
2. Click "Connect with SalesCloser". Sign in, or create an account, and approve the connection.
3. Back on the Settings → SalesCloser Widget page, pick the agent and the embed style, then click "Save changes".
4. To change your assistant's settings, go to Settings → SalesCloser Assistant. It opens inside wp-admin.

== FAQ ==

= What does "Connect with SalesCloser" do? =

It opens your SalesCloser dashboard. You sign in and approve the connection for this site only. The site gets a token that can read your website agents and save the agent and the embed style of this site. It cannot read your leads, calls or billing. Click "Disconnect this site" at the bottom of the Settings → SalesCloser Widget page to revoke the token.

= Does the widget show a "Powered by SalesCloser" link? =

Only if you turn it on. The "Credit link" switch on the Settings → SalesCloser Widget page is off by default; while it is off, the widget on your site shows no credit link.

= Does the plugin call SalesCloser on every page view? =

No. The settings are kept on this site. Only the widget script loads in the visitor's browser.

= What is the SalesCloser Assistant page? =

It is the Settings → SalesCloser Assistant page. It shows your assistant inside wp-admin — its settings and appearance, its face and voice, its knowledge, its inbox and its analytics — so you do not have to open your dashboard to change it. The page is part of this plugin and loads only the files the plugin ships. While you are on it, your browser calls SalesCloser at your dashboard address with a token SalesCloser gives the plugin for your WordPress user; the token is good for one hour and lives only in that page.

== Screenshots ==

1. Connect the site to your SalesCloser account with one button.
2. Pick the agent for this site from cards, and the embed style from tiles with a live preview.
3. The agent on the front end of the site, ready to chat and call with visitors.
4. On a WooCommerce store, the agent shows products as cards in the chat and adds them to the cart.

== External services ==

This plugin connects to SalesCloser, a hosted AI sales-agent service, at your dashboard address (by default https://app.salescloser.ai).

From the settings page (administrators only), the site sends to SalesCloser:
* the site address and the address of this settings page, to register the site and connect it (OAuth 2.0 with PKCE),
* the platform of the site (WordPress, or WooCommerce when WooCommerce is active),
* when you press Connect, the email address and display name of your WordPress user and the site title, so the SalesCloser sign-up form is filled in for you (you can change them there),
* the agent and the embed style you save, and whether you turned on the "Powered by SalesCloser" credit link.
The site stores the access token, the refresh token and a site secret that SalesCloser returns. They are the only secrets the plugin stores.

While the site connects, SalesCloser calls this site once at ?rest_route=/salescloser/v1/site-proof with a one-time code. The plugin answers with a signature of that code made with the site secret. This proves that the site you connect is your own. The answer contains no other data.

When the widget is on a page, the visitor's browser loads the widget script from your dashboard. It sends to SalesCloser:
* the page address the visitor is on, and
* what the visitor types or says to the agent (name, email, phone and any lead details they share in the chat or call).

On a WooCommerce store, the WooCommerce data is shared only after an administrator clicks "Connect WooCommerce" on the settings page and approves it on the WooCommerce consent screen. WooCommerce then creates read-only REST API keys and sends them to SalesCloser (to a callback on your dashboard address). With those keys SalesCloser can read, and never change:
* the store's products (names, prices, images, stock and links), to answer questions and show products in the chat,
* the store's orders (status, items, totals, shipping, and the customer's name, email, phone and addresses), to answer questions about an order,
* the store's customers (name, email, phone and addresses), because WooCommerce's read-only access includes them.
To revoke it, click "Disconnect store" in the WooCommerce section of the settings page (SalesCloser drops the keys and the plugin deletes them from WooCommerce), click "Disconnect this site", or uninstall the plugin. You can also revoke the key under WooCommerce → Settings → Advanced → REST API.
The widget can add a product to the visitor's cart through the WooCommerce Store API on this site. The plugin prints a WooCommerce Store API nonce on the page for that.

From the SalesCloser Assistant page (administrators only, under Settings → SalesCloser Assistant), the plugin asks SalesCloser for a short-lived token for the WordPress user who opened the page: it sends your user id, your email address and your display name, and SalesCloser answers with a token that is good for one hour. While you use that page, your browser calls the SalesCloser API at your dashboard address directly with that token, to read and save your assistant's settings (its appearance, its face and voice, its knowledge, its inbox and its analytics) and the answers you type there. The page loads only the files this plugin ships: no script and no stylesheet comes from another server.

The data goes to SalesCloser to run the AI agent and store the leads it captures. It is not sent anywhere else.
* Terms of use: https://salescloser.ai/terms-of-use/
* Privacy policy: https://salescloser.ai/privacy-policy/

== Changelog ==

= 2.2.0 =
* New Settings → SalesCloser Assistant page: change your assistant's settings inside wp-admin — its appearance, its face and voice, its knowledge, its inbox and its analytics — without opening your dashboard. The page is part of the plugin and loads only the files the plugin ships.
* The assistant page calls the SalesCloser API at your dashboard address from your browser, with a short-lived token the plugin asks SalesCloser for on your behalf: your user id, email address and display name go with that request.

= 2.1.2 =
* The "Powered by SalesCloser" credit link shows in the widget only when you turn it on (new "Credit link" switch, off by default).

= 2.1.1 =
* Setup notice shows on the Plugins screen only.
* Clearer sign-in copy.

= 2.1.0 =
* Connect with SalesCloser fills in the sign-up form with your email, your name and the site title. Without an account, you can create one or log in on the same screen, then come back to the plugin.
* While the site connects, SalesCloser checks that the site is your own with a one-time signed code. A new account gets its first agent, built from the site title, after this check.
* The plugin page lives under Settings → SalesCloser Widget, with a "Settings" link on the Plugins screen. Until the site is connected, the Plugins and Dashboard screens show "Finish setting up SalesCloser", which each admin can dismiss.
* WooCommerce: the plugin declares compatibility with HPOS and the Cart and Checkout blocks.
* Connect with SalesCloser is the only way to connect. The page no longer asks for a dashboard address, and the "Troubleshooting: set the agent by hand" form is gone. An agent that an older version saved by hand still shows. Connect to change it.
* Pick the agent from cards and the embed style from visual tiles with a live preview. The page shows if the agent is live on this site.
* Save shows its result on the page. The WooCommerce section says what the store connection gives the agent. Disconnect asks first.
* The page shows the credits left on your account, and each agent card shows its conversations, leads and meetings of the last 30 and 7 days, with links to its conversations and leads in SalesCloser. The page loads them after it opens, so a slow dashboard never stops the page.

= 2.0.0 =
* Connect with SalesCloser through OAuth. The settings page shows your agents, the embed style picker and links to edit each agent in the dashboard.
* Five embed styles: floating button, bottom bar, full screen, sidebar and inline (with the [salescloser_widget] shortcode).
* Disconnect and uninstall revoke the connection.

= 1.0.0 =
* First release.
