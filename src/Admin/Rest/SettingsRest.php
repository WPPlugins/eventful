<?php

/**
 * Settings REST controller for the React admin SPA.
 *
 * Exposes the normalized settings schema (read from the SchemaRegistry) plus
 * the current values, and persists changes back into the `eventful_settings`
 * option the front-end templates already read — the same key, holding the same
 * shape, that the framework screens wrote. Nothing about an existing install's
 * stored settings changes when this controller takes over from them.
 *
 * The "Replace Layout" screen is served from here too, under its own option
 * key (`eventful_replace_layout`), because it is the same read/normalize/save
 * shape applied to a second option.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Rest
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Rest;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

class SettingsRest extends AbstractRestController
{
    /**
     * Register the settings routes.
     *
     * @return void
     */
    public function register_routes(): void
    {
        \register_rest_route(self::NS, '/settings', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'save_settings'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        \register_rest_route(self::NS, '/replace-layout', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_replace_layout'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'save_replace_layout'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);
    }

    /**
     * GET /settings — the normalized schema tree and current values.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_settings(WP_REST_Request $request): WP_REST_Response
    {
        return \rest_ensure_response($this->read_option_screen(self::SETTINGS_KEY));
    }

    /**
     * POST /settings — sanitize by field type and persist to `eventful_settings`.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function save_settings(WP_REST_Request $request)
    {
        return $this->write_option_screen(self::SETTINGS_KEY, $request);
    }

    /**
     * GET /replace-layout — schema + values for the layout-replacement screen.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_replace_layout(WP_REST_Request $request): WP_REST_Response
    {
        return \rest_ensure_response($this->read_option_screen(self::REPLACE_LAYOUT_KEY));
    }

    /**
     * POST /replace-layout — persist to `eventful_replace_layout`.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function save_replace_layout(WP_REST_Request $request)
    {
        return $this->write_option_screen(self::REPLACE_LAYOUT_KEY, $request);
    }

    /**
     * Read one option-backed screen: schema, defaults-merged values.
     *
     * Values are `defaults + saved`, in that order, so a field the install has
     * never explicitly saved shows its default while every stored value wins
     * over one. This is what the framework did when it rendered a screen, so
     * the React admin opens showing exactly what the old admin showed.
     *
     * @param string $key The option key.
     * @return array{schema:array,values:array}
     */
    protected function read_option_screen(string $key): array
    {
        $sections = $this->get_registered_sections($key);
        $tree     = $this->normalize_sections($sections);
        $defaults = $this->collect_defaults($sections);

        $saved = \get_option($key, []);
        $saved = \is_array($saved) ? $saved : [];

        return [
            'schema' => $tree,
            'values' => \array_merge($defaults, $saved),
        ];
    }

    /**
     * Save one option-backed screen.
     *
     * Merges over the *existing* option rather than replacing it. Two reasons,
     * both about not losing data: the React screen may post a subset of the
     * fields, and — more importantly — the option holds keys no schema
     * declares (the license key among them, written by the licensing flow).
     * A wholesale replace would silently drop those.
     *
     * @param string          $key     The option key.
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    protected function write_option_screen(string $key, WP_REST_Request $request)
    {
        $incoming = $request->get_param('values');

        if (! \is_array($incoming)) {
            return new WP_REST_Response([
                'saved'   => false,
                'message' => \__('Invalid payload.', 'eventful'),
            ], 400);
        }

        $sections  = $this->get_registered_sections($key);
        $type_map  = $this->collect_field_types($sections);
        $sanitized = $this->sanitize_values($incoming, $type_map);

        $existing = \get_option($key, []);
        $existing = \is_array($existing) ? $existing : [];

        $data = \array_merge($existing, $sanitized);

        \update_option($key, $data);

        /**
         * Fires after an Eventful settings screen is saved from the React admin.
         *
         * @since 2.4.0
         * @param array  $data The full option value as stored.
         * @param string $key  The option key that was written.
         */
        \do_action('eventful_settings_saved', $data, $key);

        return \rest_ensure_response(['saved' => true, 'values' => $data]);
    }

    /**
     * The settings sidebar, without any field data.
     *
     * Inlined into the admin page (see {@see \ThemeAtelier\Eventful\Admin\Assets})
     * so the settings screen can draw its nav on the first paint instead of
     * holding the whole screen behind GET /settings. Derived from the same
     * normalization the REST payload uses, so the ids the nav links to cannot
     * drift from the ids the panels are keyed on.
     *
     * @param string $key The option key to describe. Defaults to the settings.
     * @return array<int,array>
     */
    /**
     * The exact payload GET /settings and GET /replace-layout return.
     *
     * Exposed so the admin page can inline it. Every REST request costs a full
     * WordPress bootstrap — around 400ms on a typical install — and the screen
     * cannot draw anything until that lands, which is most of the wait when one
     * of these screens opens. The data is already available while the page is
     * being rendered, so sending it with the page removes the round trip
     * entirely. It is the same trick `nav_tree()` above already uses for the
     * sidebar, extended to the fields and values as well.
     *
     * @param string $key The option key.
     * @return array{schema:array,values:array}
     */
    public static function screen_payload(string $key): array
    {
        return (new self())->read_option_screen($key);
    }

    public static function nav_tree(string $key = self::SETTINGS_KEY): array
    {
        $self = new self();
        $tree = $self->normalize_sections($self->get_registered_sections($key));

        foreach ($tree as &$tab) {
            unset($tab['fields']);
            foreach ($tab['subs'] as &$sub) {
                unset($sub['fields']);
            }
            unset($sub);
        }
        unset($tab);

        return $tree;
    }
}
