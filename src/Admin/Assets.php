<?php

/**
 * Centralized admin asset loader for the React SPA.
 *
 * Single owner of the React admin bundle (CSS + JS), the media library, script
 * translations, and the `window.eventfulAdmin` config the SPA reads. Feature
 * controllers keep only their domain logic.
 *
 * @package eventful
 * @subpackage eventful/src/Admin
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin;

use ThemeAtelier\Eventful\Admin\Rest\SettingsRest;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;

if (! defined('ABSPATH')) {
    die;
}

class Assets
{
    /**
     * The React admin bundle handle.
     */
    const HANDLE = 'eventful-admin-app';

    /**
     * The top-level admin page slug the SPA is mounted on.
     */
    const PAGE_SLUG = 'eventful';

    /**
     * The id of the element React mounts into.
     */
    const ROOT_ID = 'eventful_admin_app';

    /**
     * Wire the enqueue.
     */
    public function __construct()
    {
        \add_action('admin_enqueue_scripts', [$this, 'enqueue'], 100);
    }

    /**
     * Cache-busting version for a built admin asset.
     *
     * The plugin version alone is not enough: the React bundle is rebuilt
     * whenever the admin is worked on, but the version constant only moves at
     * release, so between releases every browser that already loaded the SPA
     * would keep serving the bundle it cached. The file's own mtime moves with
     * the build, which is exactly the signal a cache needs.
     *
     * @param string $file File name inside the built-assets directory.
     * @return string
     */
    private static function asset_version(string $file): string
    {
        $path  = EVENTFUL_DIR_PATH . 'src/Admin/assets/app/' . $file;
        $mtime = \is_readable($path) ? \filemtime($path) : false;

        return $mtime
            ? EVENTFUL_VERSION . '.' . $mtime
            : EVENTFUL_VERSION;
    }

    /**
     * Whether the current admin screen is the Eventful React SPA.
     *
     * @param string $hook Current admin page hook.
     * @return bool
     */
    public function is_eventful_admin_page($hook): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? \sanitize_key(\wp_unslash($_GET['page'])) : '';

        return 'toplevel_page_' . self::PAGE_SLUG === $hook
            || \in_array($page, [self::PAGE_SLUG, 'eventful-settings', 'eventful-tools', 'eventful-help'], true);
    }

    /**
     * Enqueue the React bundle and inject the SPA's runtime config.
     *
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function enqueue($hook): void
    {
        if (! $this->is_eventful_admin_page($hook)) {
            return;
        }

        // Printed on admin_print_scripts rather than attached to the bundle
        // handle: in development the app is served by Vite, so the handle is
        // never enqueued and an inline script bound to it would never print.
        \add_action('admin_print_scripts', function () {
            \wp_print_inline_script_tag($this->inline_data());
        });

        // The React editor's media (image) fields open the media modal.
        \wp_enqueue_media();

        $base_url = EVENTFUL_DIR_URL . 'src/Admin/assets/app/';

        // Styles in <head> so they apply before first paint; the bundle itself
        // loads in the footer.
        \wp_enqueue_style(
            self::HANDLE,
            $base_url . 'eventful-admin-app.css',
            [],
            self::asset_version('eventful-admin-app.css')
        );

        \wp_enqueue_script(
            self::HANDLE,
            $base_url . 'eventful-admin-app.js',
            ['wp-i18n'],
            self::asset_version('eventful-admin-app.js'),
            true
        );

        \wp_set_script_translations(
            self::HANDLE,
            'eventful',
            EVENTFUL_DIR_PATH . 'languages'
        );
    }

    /**
     * Build the JS that assigns the SPA's `window.eventfulAdmin` config.
     *
     * @return string
     */
    private function inline_data(): string
    {
        $config = [
            'restUrl'   => \esc_url_raw(\rest_url(\ThemeAtelier\Eventful\Admin\Rest\AbstractRestController::NS)),
            'nonce'     => \wp_create_nonce('wp_rest'),
            'ajaxUrl'   => \admin_url('admin-ajax.php'),
            'adminUrl'  => \admin_url(),
            'dirUrl'    => EVENTFUL_DIR_URL,
            'version'   => EVENTFUL_VERSION,
            'pageSlug'  => self::PAGE_SLUG,
            'docsUrl'   => EVENTFUL_DEMO_URL . 'docs/',
            // Where a locked control's "Pro" badge points. One place, so the
            // campaign or path can change without touching the React app.
            'proUrl'    => \apply_filters('eventful_pro_upgrade_url', 'https://wpeventful.com/pricing/'),
            // The one-time "setup tips by email" card.
            'signup'    => \ThemeAtelier\Eventful\Admin\Rest\SignupRest::config(),
            'canManage' => \current_user_can(EventfulFunctions::eventful_dashboard_capability()),
            // The settings sidebars, fields stripped. Inlined so the settings
            // screens can draw their nav on the first paint instead of holding
            // the whole screen behind a GET.
            'settingsNav'      => SettingsRest::nav_tree(),
            'replaceLayoutNav' => SettingsRest::nav_tree(
                \ThemeAtelier\Eventful\Admin\Rest\AbstractRestController::REPLACE_LAYOUT_KEY
            ),
            // The first GET each option screen would make, answered before it
            // asks. A REST call costs a whole WordPress bootstrap, and the
            // screen stays blank until it returns; this data is already built
            // while the page renders, so sending it along saves that round trip
            // on the screen the user opens first. The screens still fetch
            // normally afterwards — after a save, an import, or a manual
            // refresh — so nothing here can go stale in place.
            'bootstrap' => [
                '/settings' => SettingsRest::screen_payload(
                    \ThemeAtelier\Eventful\Admin\Rest\AbstractRestController::SETTINGS_KEY
                ),
                '/replace-layout' => SettingsRest::screen_payload(
                    \ThemeAtelier\Eventful\Admin\Rest\AbstractRestController::REPLACE_LAYOUT_KEY
                ),
            ],
        ];

        return 'window.eventfulAdmin = ' . \wp_json_encode($config) . ';';
    }
}
