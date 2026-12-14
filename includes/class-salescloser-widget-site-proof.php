<?php

/**
 * Proof that this site runs the plugin that registered its SalesCloser client.
 *
 * Before the dashboard saves this site to a workspace, it sends a one-time nonce to
 * GET ?rest_route=/salescloser/v1/site-proof. The plugin answers with an HMAC of the nonce,
 * made with the site secret the dashboard returned when this site registered its client. Only
 * this site holds that secret, so another account cannot claim this site's address.
 */
if (! defined('ABSPATH')) {
    exit;
}

/**
 * The public REST endpoint that answers the dashboard's ownership challenge.
 */
final class SalesCloser_Widget_Site_Proof
{
    const ROUTE_NAMESPACE = 'salescloser/v1';

    const ROUTE = '/site-proof';

    const NONCE_PATTERN = '/^[A-Za-z0-9]{16,128}$/';

    /**
     * Registers the route when the REST API starts.
     */
    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register']);
    }

    /**
     * The route is public: the dashboard calls it with no WordPress session. It reveals nothing
     * but an HMAC of the nonce the caller sent.
     */
    public static function register(): void
    {
        register_rest_route(self::ROUTE_NAMESPACE, self::ROUTE, [
            'methods' => 'GET',
            'callback' => [self::class, 'answer'],
            'permission_callback' => '__return_true',
            'args' => [
                'nonce' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    /**
     * The REST callback.
     *
     * @param  WP_REST_Request  $request  The request with the dashboard's nonce.
     * @return array|WP_Error
     */
    public static function answer($request)
    {
        $proof = self::proof((string) $request->get_param('nonce'));

        if ($proof === '') {
            return new WP_Error('salescloser_no_proof', __('This site holds no SalesCloser connection request.', 'salescloser-widget'), ['status' => 404]);
        }

        return ['proof' => $proof];
    }

    /**
     * The HMAC the dashboard expects for a nonce, or '' when the site holds no site secret or
     * the nonce has the wrong shape. The dashboard computes the same value
     * (App\Services\Marketplace\WordPress\WordPressSiteProof::sign()).
     *
     * @param  string  $nonce  The dashboard's one-time nonce.
     */
    public static function proof(string $nonce): string
    {
        $holder = SalesCloser_Widget_Auth::site_secret();

        if ($holder['client_id'] === '' || $holder['site_secret'] === '' || ! preg_match(self::NONCE_PATTERN, $nonce)) {
            return '';
        }

        return hash_hmac('sha256', 'salescloser-site-proof|'.$holder['client_id'].'|'.$nonce, $holder['site_secret']);
    }
}

SalesCloser_Widget_Site_Proof::init();
