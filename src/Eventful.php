<?php

namespace ThemeAtelier\Eventful;

use ThemeAtelier\Eventful\Loader;
use ThemeAtelier\Eventful\Helpers\EventfulPostTypes;
use ThemeAtelier\Eventful\Admin\Admin;
use ThemeAtelier\Eventful\Frontend\Frontend;
use ThemeAtelier\Eventful\Helpers\ReviewNotice;
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://https://https://themeatelier.net
 * @since      1.0.0
 *
 * @package    Eventful
 * @subpackage Eventful/includes
 */

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Eventful
 * @subpackage Eventful/includes
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */
class Eventful
{
    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name = EVENTFUL_BASENAME;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $version    The current version of the plugin.
     */
    protected $version;

    /**
     * Plugin slug
     *
     * @since    1.0.0
     * @access   protected
     * @var string
     */
    protected $plugin_slug;

    /**
     * Main Loader.
     *
     * The loader that's responsible for maintaining and registering all hooks that empowers
     * the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var object
     */
    protected $loader;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function __construct()
    {
        $this->version     = EVENTFUL_VERSION;
        $this->plugin_slug = 'eventful';
        $this->load_dependencies();
        $this->define_constants();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_common_hooks();
        add_action('init', [$this, 'eventful_load_textdomain']);
        add_action('plugins_loaded', [$this, 'init']);
        add_action('activated_plugin', [$this, 'redirect_to']);
        new ReviewNotice();

    }

    public function eventful_load_textdomain()
    {
        load_textdomain( 'eventful', WP_LANG_DIR . '/eventful/languages/eventful' . apply_filters( 'plugin_locale', get_locale(), 'eventful' ) . '.mo' );
        load_plugin_textdomain('eventful', false, EVENTFUL_DIR_NAME . '/languages');
    }

    public function init()
    {
        if (!class_exists('Tribe__Events__Main')) {
            add_action('admin_notices', [$this, 'tribe_event_main_fail_load']);

            return;
        }
    }

    function print_error($message)
    {
        if (!$message) {
            return;
        }
        // PHPCS - $message should not be escaped
        echo '<div class="error">' . $message . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    function tribe_event_main_fail_load()
    {
        $screen = get_current_screen();
        if (isset($screen->parent_file) && 'plugins.php' === $screen->parent_file && 'update' === $screen->id) {
            return;
        }

        $plugin = 'the-events-calendar/the-events-calendar.php';

        if (_is_the_events_calendar_installed()) {
            if (!current_user_can('activate_plugins')) {
                return;
            }

            $activation_url = wp_nonce_url('plugins.php?action=activate&amp;plugin=' . $plugin . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $plugin);

            $message = '<h3>' . esc_html__('Eventful plugin requires activate The Events Calendar plugin', 'eventful') . '</h3>';
            $message .= '<p>' . esc_html__('Activate The Events Calendar plugin to start using all of Eventful plugin’s features.', 'eventful') . '</p>';
            $message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', $activation_url, esc_html__('Activate Now', 'eventful')) . '</p>';
        } else {
            if (!current_user_can('install_plugins')) {
                return;
            }

            $install_url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=the-events-calendar'), 'install-plugin_the-events-calendar');

            $message = '<h3>' . esc_html__('Eventful plugin requires installing The Events Calendar plugin', 'eventful') . '</h3>';
            $message .= '<p>' . esc_html__('Install and activate The Events Calendar plugin to start using all of Eventful plugin’s features.', 'eventful') . '</p>';
            $message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', $install_url, esc_html__('Install Now', 'eventful')) . '</p>';
        }


        $this->print_error($message);
    }

    /**
     * Define constant if not already set
     *
     * @since 2.2.0
     *
     * @param string      $name Define constant.
     * @param string|bool $value Define constant.
     */
    public function define($name, $value)
    {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    /**
     * Define constants
     *
     * @since 2.2.0
     */
    public function define_constants()
    {
        $this->define('EVENTFUL_PLUGIN_NAME', $this->plugin_name);
        $this->define('EVENTFUL_PATH', plugin_dir_path(dirname(__FILE__)));
        $this->define('EVENTFUL_URL', plugin_dir_url(dirname(__FILE__)));
        $this->define('EVENTFUL_URL_ASSETS', plugin_dir_url(dirname(__FILE__)) . '/src/assets/');
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Eventful_Loader. Orchestrates the hooks of the plugin.
     * - Eventful_i18n. Defines internationalization functionality.
     * - Eventful_Admin. Defines all hooks for the admin area.
     * - Eventful_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies()
    {

        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        $this->loader = new Loader();
    }

    /**
     * Register common hooks.
     *
     * @since 1.0.0
     * @access private
     */
    private function define_common_hooks()
    {
        $common_hooks = new EventfulPostTypes(EVENTFUL_PLUGIN_NAME, EVENTFUL_VERSION);
        $this->loader->add_action('init', $common_hooks, 'eventful_register_post_type', 10);
    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks()
    {
        $plugin_admin = new Admin(EVENTFUL_PLUGIN_NAME, EVENTFUL_VERSION);

        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts');

        $this->loader->add_filter('manage_eventful_posts_columns', $plugin_admin, 'filter_eventful_admin_column');
        $this->loader->add_action('manage_eventful_posts_custom_column', $plugin_admin, 'display_eventful_admin_fields', 10, 2);
    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks()
    {

        $plugin_public = new Frontend(EVENTFUL_PLUGIN_NAME, EVENTFUL_VERSION);

        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run()
    {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.0
     * @return    Eventful_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader()
    {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }

    public function redirect_to($plugin)
    {
        if (EVENTFUL_BASENAME === $plugin) {
            $redirect_url = admin_url('edit.php?post_type=eventful');
            exit(wp_kses_post(wp_safe_redirect($redirect_url)));
        }
    }
}
