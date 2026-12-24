<?php

/**
 * Email sign-up for the React admin SPA.
 *
 * Backs the one optional card on the plugin's own screens (SignupCard.jsx) that
 * offers setup tips by email. Nothing is sent unless the administrator types an
 * address and clicks the button. Then this server sends that address, and
 * nothing else, to wpeventful.com. No site URL, name, version or usage data:
 * WordPress's default user agent contains the site URL, so it is replaced.
 *
 * The answer (signed up or dismissed) is kept in one option, so the card is
 * never shown again on this site.
 *
 * @package    eventful
 * @subpackage eventful/src/Admin/Rest
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Rest;

use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

class SignupRest extends AbstractRestController
{
    /** Where a sign-up is sent (eventful-util on wpeventful.com). */
    const ENDPOINT = 'https://wpeventful.com/wp-json/eventful-util/v1/setup-signup';

    /** 'subscribed' or 'dismissed' once answered; not set before that. */
    const OPTION = 'eventful_email_signup';

    public function register_routes(): void
    {
        \register_rest_route(self::NS, '/signup', [
            'methods'             => 'POST',
            'callback'            => [$this, 'subscribe'],
            'permission_callback' => [$this, 'can_sign_up'],
        ]);

        \register_rest_route(self::NS, '/signup/dismiss', [
            'methods'             => 'POST',
            'callback'            => [$this, 'dismiss'],
            'permission_callback' => [$this, 'can_sign_up'],
        ]);
    }

    /** Administrators only, whatever capability the rest of the admin uses. */
    public static function can_sign_up(): bool
    {
        return \current_user_can('manage_options');
    }

    /**
     * What the card needs, for the SPA's runtime config.
     *
     * @return array{show:bool,email:string}
     */
    public static function config(): array
    {
        $show = self::can_sign_up() && ! \defined('EVENTFUL_PRO_VERSION') && ! \get_option(self::OPTION);
        return [
            'show'  => $show,
            'email' => $show ? (string) \wp_get_current_user()->user_email : '',
        ];
    }

    /**
     * POST /signup {email, consent: true}
     */
    public function subscribe(WP_REST_Request $request): WP_REST_Response
    {
        $email = $request->get_param('email');
        $email = \is_string($email) ? \sanitize_email($email) : '';
        if (! \is_email($email)) {
            return new WP_REST_Response(['success' => false, 'message' => \__('Please enter a valid email address.', 'eventful')], 400);
        }
        if (true !== $request->get_param('consent')) {
            return new WP_REST_Response(['success' => false, 'message' => \__('Nothing was sent.', 'eventful')], 400);
        }

        $response = \wp_remote_post(self::ENDPOINT, [
            'timeout'    => 15,
            'user-agent' => 'Eventful',
            'headers'    => ['Content-Type' => 'application/json; charset=utf-8'],
            'body'       => \wp_json_encode(['email' => $email, 'consent' => true]),
        ]);

        if (\is_wp_error($response) || 200 !== (int) \wp_remote_retrieve_response_code($response)) {
            return new WP_REST_Response(['success' => false, 'message' => \__('We could not sign you up just now. Please try again later.', 'eventful')], 502);
        }

        \update_option(self::OPTION, 'subscribed', false);
        return new WP_REST_Response(['success' => true], 200);
    }

    /**
     * POST /signup/dismiss
     */
    public function dismiss(): WP_REST_Response
    {
        \update_option(self::OPTION, 'dismissed', false);
        return new WP_REST_Response(['success' => true], 200);
    }
}
