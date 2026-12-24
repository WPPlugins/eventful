<?php

/**
 * The admin-facing functionality of the plugin.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package eventful
 * @subpackage eventful/Admin
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin;

use ThemeAtelier\Eventful\Admin\Assets;
use ThemeAtelier\Eventful\Admin\DBUpdates;
use ThemeAtelier\Eventful\Admin\Rest\LayoutsRest;
use ThemeAtelier\Eventful\Admin\Rest\SettingsRest;
use ThemeAtelier\Eventful\Admin\Rest\ToolsRest;
use ThemeAtelier\Eventful\Admin\Rest\SignupRest;
use ThemeAtelier\Eventful\Admin\Eventful_Duplicator;
use ThemeAtelier\Eventful\Admin\Helpers\ReviewNotice;
use ThemeAtelier\Eventful\Admin\HelpPage\Help;
use ThemeAtelier\Eventful\Admin\Preview\Preview;
use ThemeAtelier\Eventful\Admin\Views\EventfulMetaboxes;
use ThemeAtelier\Eventful\Admin\Views\EventfulSettings;
use ThemeAtelier\Eventful\Admin\Views\EventfulTools;
use ThemeAtelier\Eventful\Admin\Views\EventfulReplaceLayout;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
use ThemeAtelier\Eventful\Admin\Helpers\ThemeAtelier_Offer_Banner;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

class Admin
{
    protected $suffix;
    private $plugin_name;
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->suffix      = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG || defined('WP_DEBUG') && WP_DEBUG ? '' : '.min';
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action('admin_menu', array($this, 'eventful_support_submenu'));
        // This app has Eventful Core's calendar screens (core/admin-src, D-53).
        add_filter('eventful_admin_calendar_screens', '__return_true');
        // The React admin: its own top-level menu, the redirects that keep
        // every old bookmark working, the asset loader and the REST
        // controllers that feed it. Mirrors Eventful Pro exactly.
        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_init', array($this, 'redirect_classic_screens_to_spa'));
        add_action('admin_head', array($this, 'suppress_admin_notices'));
        new Assets();
        new SettingsRest();
        new LayoutsRest();
        new ToolsRest();
        new SignupRest();
        add_action('init', array($this, 'register_eventful_post_type'));
        add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
        add_action('after_setup_theme', array($this, 'initialize_metabox_configs'));
        new ReviewNotice();
        // Pro's Standalone settings, shown locked (D-81, D-82).
        Pro_Locks::init();
        Help::instance();
        // Schema/data updates and the layout preview need an event source
        // (TEC loaded, or Standalone). Without one, the admin still loads —
        // layouts, settings, Tools, compatibility scan — but changes nothing.
        if (\ThemeAtelier\EventfulCore\Events::is_ready()) {
            new DBUpdates();
        }
        if (\ThemeAtelier\EventfulCore\Events::is_ready()) {
            new Preview();
        }
        new Eventful_Duplicator();
        if (! defined('THEMEATELIER_OFFER_BANNER_LOADED')) {
            define('THEMEATELIER_OFFER_BANNER_LOADED', true);
            ThemeAtelier_Offer_Banner::instance();
        }
    }

    public function initialize_metabox_configs()
    {
        EventfulMetaboxes::layout_metabox('eventful_layouts');
        EventfulMetaboxes::option_metabox('eventful_view_options');
        EventfulMetaboxes::shortcode_metabox('eventful_display_shortcode');
        EventfulMetaboxes::page_builders_metabox('eventful_page_builders_metabox');
        EventfulMetaboxes::promotional_metabox('eventful_promotional_metabox');
        EventfulSettings::settings('eventful_settings');
        EventfulReplaceLayout::settings('eventful_replace_layout');
        EventfulTools::settings('eventful_tools');

        $active_plugins = get_option('active_plugins');
        foreach ($active_plugins as $active_plugin) {
            $_temp = strpos($active_plugin, 'eventful.php');
            if (false != $_temp) {
                add_filter('admin_footer_text', array($this, 'eventful_admin_footer'), 1, 2);
                add_filter('plugin_action_links_' . $active_plugin, array($this, 'add_plugin_action_links'));
                add_filter('plugin_row_meta', array($this, 'after_eventful_row_meta'), 10, 4);
            }
        }
    }



    public function eventful_support_submenu()
    {
        add_submenu_page(
            'edit.php?post_type=eventful',
            esc_html__('Settings', 'eventful'),
            esc_html__('Settings', 'eventful'),
            'manage_options', // More permissive for testing
            'eventful-settings',
            array($this, 'eventful_settings')
        );
        add_submenu_page(
            'edit.php?post_type=eventful',
            esc_html__('Replace Layout', 'eventful'),
            esc_html__('Replace Layout', 'eventful'),
            'manage_options', // More permissive for testing
            'eventful-replace-layout',
            array($this, 'eventful_replace_layout')
        );
        add_submenu_page(
            'edit.php?post_type=eventful',
            esc_html__('Tools', 'eventful'),
            esc_html__('Tools', 'eventful'),
            'manage_options', // More permissive for testing
            'eventful-tools',
            array($this, 'eventful_tools')
        );

        do_action('eventful_recommended_page_menu');
    }

    public function eventful_settings() {}
    public function eventful_replace_layout() {}
    public function eventful_tools() {}

    /**
     * Enqueue admin scripts
     */
    public function admin_scripts()
    {
        // Review notice CSS
        wp_enqueue_style('eventful-review-notice', EVENTFUL_DIR_URL . 'src/Admin/assets/css/review-notice' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
        // The classic admin's stylesheet and script used to load here too. Both
        // only ever addressed the options framework's DOM — #eventful_layouts,
        // .eventful-metabox, the section-tab nav, the #eventful-show-preview
        // button and the theme_style_* <select> image swap — none of which
        // exists now that the framework is gone and React renders these screens.
        // They were still being downloaded on every admin page to match nothing.
    }


    /**
     * Eventful post type
     */
    public function register_eventful_post_type()
    {
        if (post_type_exists('eventful')) {
            return;
        }
        $capability = EventfulFunctions::eventful_dashboard_capability();
        // Set the Eventful post type labels.
        $labels = apply_filters(
            'eventful_post_type_labels',
            array(
                'name'               => esc_html__('Eventful Layout', 'eventful'),
                'singular_name'      => esc_html__('Shortcode', 'eventful'),
                'menu_name'          => esc_html__('Eventful', 'eventful'),
                'all_items'          => esc_html__('All Layouts', 'eventful'),
                'add_new'            => esc_html__('Add Layout', 'eventful'),
                'add_new_item'       => esc_html__('Add New Layout', 'eventful'),
                'new_item'           => esc_html__('Add New Layout', 'eventful'),
                'edit_item'          => esc_html__('Edit Generated Shortcode', 'eventful'),
                'view_item'          => esc_html__('View Generated Shortcode', 'eventful'),
                'name_admin_bar'     => esc_html__('Eventful Generator', 'eventful'),
                'search_items'       => esc_html__('Search Generated Shortcode', 'eventful'),
                'parent_item_colon'  => esc_html__('Parent Generated Shortcode:', 'eventful'),
                'not_found'          => esc_html__('No Shortcode found.', 'eventful'),
                'not_found_in_trash' => esc_html__('No Shortcode found in Trash.', 'eventful')
            )
        );

        $args      = apply_filters(
            'eventful_post_type_args',
            array(
                'label'           => esc_html__('Eventful Shortcode', 'eventful'),
                'description'     => esc_html__('Eventful Shortcode', 'eventful'),
                'public'          => false,
                'show_ui'         => true,
                // The React admin's menu (register_admin_menu) is the only
                // one; its screens replace the classic list, as in Pro.
                'show_in_menu'    => false,
                'menu_icon'       => 'dashicons-calendar',
                'hierarchical'    => false,
                'query_var'       => false,
                'menu_position'   => 7,
                'supports'        => array('title'),
                'capabilities'    => array(
                    'publish_posts'       => $capability,
                    'edit_posts'          => $capability,
                    'edit_others_posts'   => $capability,
                    'delete_posts'        => $capability,
                    'delete_others_posts' => $capability,
                    'read_private_posts'  => $capability,
                    'edit_post'           => $capability,
                    'delete_post'         => $capability,
                    'read_post'           => $capability,
                ),
                'capability_type' => 'post',
                // 'rewrite'         => true,
                'labels'          => $labels,
            )
        );

        register_post_type('eventful', $args);
    }

    /**
     * Add plugin row action link.
     *
     * @since 2.0
     *
     * @param array  $plugin_action .
     * @param string $file .
     *
     * @return array
     */
    public function add_plugin_action_links($links)
    {
        $new_links = array(
            sprintf('<a href="%s">%s</a>', admin_url('post-new.php?post_type=eventful'), esc_html__('Add New', 'eventful')),
            sprintf('<a target="_blank" href="https://wordpress.org/support/plugin/eventful/#new-topic-0">' . esc_html__('Support', 'eventful') . '</a>'),
            // sprintf('<a style="font-weight: bold;color:#263ad0" target="_blank" href="https://wpeventful.com/pricing/?utm_source=eventful_plugin&utm_medium=action_link&utm_campaign=regular">' . esc_html__('Go Pro', 'eventful') . '</a>'),
        );
        $links[] = sprintf('<a style="font-weight: bold;color:#35b747" target="_blank" href="https://wpeventful.com/pricing/?utm_source=eventful_plugin&utm_medium=action_link&utm_campaign=regular">%s</a>', esc_html__('Go Pro!', 'eventful'));
        return array_merge($new_links, $links);
    }
    /**
     * Add plugin row meta link.
     *
     * @since 2.0
     *
     * @param array  $plugin_meta .
     * @param string $file .
     *
     * @return array
     */
    public function after_eventful_row_meta($plugin_meta, $file)
    {

        if (EVENTFUL_BASENAME === $file) {
            $plugin_meta[] = '<a href="' . EVENTFUL_DEMO_URL . 'lite-version-demo/" target="_blank">' . __('Live Demo', 'eventful') . '</a>';
        }

        return $plugin_meta;
    }

    /**
     * Review Text.
     *
     * @param string $text text.
     *
     * @return string
     */
    public function eventful_admin_footer($text)
    {

        $screen = get_current_screen();
        if ('eventful' === $screen->post_type || 'eventful_page_eventful-tools' === $screen->id || 'eventful_page_eventful-settings' === $screen->id) {
            $text = '<i>' . sprintf(
                /* translators: 1: start strong tag, 2: close strong tag. 3: start link 4: close link */
                __('Enjoying %1$sEventful?%2$s Please rate us %3$sWordPress.org%4$s. Your positive feedback will help us grow more. Thank you! 😊', 'eventful'),
                '<strong>',
                '</strong>',
                '<span class="greet-footer-text-star">★★★★★</span> <a href="https://wordpress.org/support/plugin/eventful/reviews/#new-post" target="_blank">',
                '</a>'
            ) . '</i>';
        }

        return $text;
    }

    public function register_admin_menu()
    {
        $capability = EventfulFunctions::eventful_dashboard_capability();

        add_menu_page(
            esc_html__('Eventful', 'eventful'),
            esc_html__('Eventful', 'eventful'),
            $capability,
            Assets::PAGE_SLUG,
            array($this, 'render_react_app'),
            'dashicons-calendar-alt',
            26
        );

        // Replaces the duplicate first item WordPress generates for a top-level
        // menu by reusing the parent slug.
        add_submenu_page(
            Assets::PAGE_SLUG,
            esc_html__('Events Layout', 'eventful'),
            esc_html__('Events Layout', 'eventful'),
            $capability,
            Assets::PAGE_SLUG,
            array($this, 'render_react_app')
        );

        // The calendar items: in Standalone Events, Event Categories, Event Tags,
        // Venues, Organizers (and the items Eventful Pro adds); Migration is
        // moved before Get Help by Eventful Core when it shows. Events Layout is moved after them
        // below. Same order as the app's top bar.
        \ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page::add_submenu(Assets::PAGE_SLUG);

        // "Add New Layout" lives on the layouts screen (its Add New button), and
        // Replace Layout is a section of Settings, so neither has an item here.
        $routes = array(
            'settings' => esc_html__('Settings', 'eventful'),
            'tools'    => esc_html__('Tools', 'eventful'),
        );

        foreach ($routes as $route => $title) {
            add_submenu_page(
                Assets::PAGE_SLUG,
                $title,
                $title,
                $capability,
                Assets::PAGE_SLUG . '#/' . $route,
                array($this, 'render_react_app')
            );
        }

        // Get Help is always the last item.
        add_submenu_page(
            Assets::PAGE_SLUG,
            esc_html__('Get Help', 'eventful'),
            esc_html__('Get Help', 'eventful'),
            $capability,
            Assets::PAGE_SLUG . '#/help',
            array($this, 'render_react_app')
        );

        self::move_layouts_item();
    }

    /**
     * Put Events Layout after the calendar items, right before Settings.
     *
     * It is registered first because it reuses the parent slug (so WordPress
     * adds no duplicate "Eventful" item). WordPress links the top-level menu
     * to the first item, so "Eventful" opens Events in Standalone mode.
     *
     * @return void
     */
    private static function move_layouts_item()
    {
        global $submenu;
        if (empty($submenu[Assets::PAGE_SLUG]) || !is_array($submenu[Assets::PAGE_SLUG])) {
            return;
        }
        $items  = array_values($submenu[Assets::PAGE_SLUG]);
        $slugs  = array_column($items, 2);
        $from   = array_search(Assets::PAGE_SLUG, $slugs, true);
        $before = array_search(Assets::PAGE_SLUG . '#/settings', $slugs, true);
        if (false === $from || false === $before || $before <= $from + 1) {
            return;
        }
        $layouts = array_splice($items, $from, 1);
        array_splice($items, $before - 1, 0, $layouts);
        $submenu[Assets::PAGE_SLUG] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering the plugin's own submenu.
    }
    public function render_react_app()
    {
        // The mount point carries a plain-HTML skeleton of the toolbar and the
        // section rail — the two things every screen draws in the same place.
        // Without it the pane is blank from the moment the page arrives until
        // the bundle has downloaded, parsed and mounted, which is the pause
        // this fills. React replaces the whole subtree on mount, so nothing
        // here has to agree with any particular screen's contents; it only has
        // to occupy the same shape.
        //
        // Inline styles rather than classes: the app stylesheet is what styles
        // these elements once React takes over, but this markup has to be
        // correct on its own before any of the app's CSS has been parsed.
        echo '<div id="' . esc_attr(Assets::ROOT_ID) . '">'
            . '<div style="display:flex;height:calc(100vh - 32px);background:#fff;border:1px solid #e5e7eb;border-radius:8px;margin:20px 20px 0 0;overflow:hidden;">'
                . '<div style="width:230px;flex-shrink:0;border-right:1px solid #e5e7eb;padding:16px 12px;">';
        for ($i = 0; $i < 7; $i++) {
            echo '<div style="height:34px;margin-bottom:6px;border-radius:6px;background:#f1f3f5;"></div>';
        }
        echo '</div>'
                . '<div style="flex:1;min-width:0;display:flex;flex-direction:column;">'
                    . '<div style="height:61px;flex-shrink:0;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;padding:0 16px;">'
                        . '<div style="height:14px;width:140px;border-radius:4px;background:#f1f3f5;"></div>'
                    . '</div>'
                    . '<div style="flex:1;padding:24px 16px;">';
        for ($i = 0; $i < 5; $i++) {
            echo '<div style="height:52px;margin-bottom:14px;border-radius:6px;background:#f6f7f8;"></div>';
        }
        echo '</div>'
                . '</div>'
            . '</div>'
        . '</div>';
    }
    /**
     * Which SPA routes are finished enough to send people to.
     *
     * The React admin is being built screen by screen. Until a screen exists,
     * the classic one is still the real one, and redirecting to a placeholder
     * would take a working editor away from someone who has layouts to edit —
     * their settings would look lost even though nothing had been touched.
     *
     * So the redirect is driven by this list rather than by the routes merely
     * existing. Phase 4 adds a key here as each page lands; when every key is
     * present the behaviour matches Eventful Pro's exactly, and this method
     * can go.
     *
     * Filterable so a site can opt into the new screens early, or stay on the
     * classic ones after they ship.
     *
     * @return string[] Route keys: 'views', 'views/new', 'editor',
     *                  'settings', 'tools', 'help'.
     */
    public function spa_migrated_routes(): array
    {
        // Every screen has a React implementation now, so the classic ones
        // hand over. The list stays because it is what makes the handover
        // reversible: a site can drop a route to fall back, and the filter is
        // the supported way to do it.
        $migrated = array('views', 'views/new', 'editor', 'settings', 'tools', 'help');

        return (array) \apply_filters('eventful_spa_migrated_routes', $migrated);
    }

    /**
     * Whether one route may take over from its classic screen.
     *
     * @param string $route The route key.
     * @return bool
     */
    protected function spa_route_ready($route): bool
    {
        return \in_array($route, $this->spa_migrated_routes(), true);
    }

    public function redirect_classic_screens_to_spa()
    {
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return;
        }

        if (! current_user_can(EventfulFunctions::eventful_dashboard_capability())) {
            return;
        }

        $spa = admin_url('admin.php?page=' . Assets::PAGE_SLUG);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $classic = isset($_GET['classic']) ? sanitize_key(wp_unslash($_GET['classic'])) : '';
        if ($classic) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        // The framework's option pages, by their historical slugs.
        $page_routes = array(
            'eventful-settings' => 'settings',
            'eventful-tools'    => 'tools',
            'eventful-help'     => 'help',
        );

        if (isset($page_routes[$page]) && $this->spa_route_ready($page_routes[$page])) {
            wp_safe_redirect($spa . '#/' . $page_routes[$page]);
            exit;
        }

        global $pagenow;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action    = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';

        if ('edit.php' === $pagenow && 'eventful' === $post_type && $this->spa_route_ready('views')) {
            wp_safe_redirect($spa . '#/views');
            exit;
        }

        if ('post-new.php' === $pagenow && 'eventful' === $post_type && $this->spa_route_ready('views/new')) {
            wp_safe_redirect($spa . '#/views/new');
            exit;
        }

        // Only the edit action: trash, restore and the rest are left to
        // WordPress, which handles them and redirects on its own.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ('post.php' === $pagenow && isset($_GET['post']) && ('' === $action || 'edit' === $action)
            && $this->spa_route_ready('editor')) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $post_id = (int) $_GET['post'];
            if ('eventful' === get_post_type($post_id)) {
                wp_safe_redirect($spa . '#/views/' . $post_id);
                exit;
            }
        }
    }

    /**
     * Clear third-party admin notices from this plugin's own screens.
     *
     * The React admin draws a full-page application — a header, its own nav,
     * cards laid out to a grid. WordPress prints every registered notice above
     * all of that, and on a site running a few plugins from the same author
     * that is a stack of opt-in prompts, sale banners and unrelated warnings
     * pushing the actual screen below the fold. The screenshot that prompted
     * this had four of them before the app began.
     *
     * Scoped to this plugin's page only. A notice is how WordPress tells
     * someone something important, and silencing them site-wide would be a
     * plugin deciding it knows better; on its own screen, where it controls
     * the layout, it is housekeeping. Every notice still shows everywhere else,
     * including this plugin's own — the review prompt, the offer banner and the
     * Appsero opt-in all appear on Dashboard, Plugins and the rest.
     *
     * Matches Eventful Pro, which does the same on its screen.
     *
     * @return void
     */
    public function suppress_admin_notices()
    {
        // Read-only screen targeting; no state changes, so no nonce applies.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        if (Assets::PAGE_SLUG !== $page) {
            return;
        }

        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        remove_all_actions('network_admin_notices');
        remove_all_actions('user_admin_notices');
    }
}
