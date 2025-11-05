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

use ThemeAtelier\Eventful\Admin\TADiscountPage\TADiscountPage;
use ThemeAtelier\Eventful\Admin\DBUpdates;
use ThemeAtelier\Eventful\Admin\HelpPage\Help;
use ThemeAtelier\Eventful\Admin\Preview\Preview;
use ThemeAtelier\Eventful\Admin\Views\EventfulMetaboxes;
use ThemeAtelier\Eventful\Admin\Views\EventfulSettings;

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
        $this->initialize_metabox_configs();
        // $this->eventful_support_submenu();

        add_action('admin_menu', array($this, 'eventful_support_submenu'));
        // add_action('after_setup_theme', array($this, 'initialize_metabox_configs'));
    }

    public function initialize_metabox_configs()
    {
        EventfulMetaboxes::layout_metabox('eventful_layouts');
        EventfulMetaboxes::option_metabox('eventful_view_options');
        EventfulMetaboxes::shortcode_metabox('eventful_display_shortcode');
        EventfulMetaboxes::page_builders_metabox('eventful_page_builders_metabox');
        EventfulMetaboxes::promotional_metabox('eventful_promotional_metabox');
        EventfulSettings::settings('eventful_settings');
        Help::instance();
        new DBUpdates();
        new Preview();
        new TADiscountPage();

        $active_plugins = get_option('active_plugins');
        foreach ($active_plugins as $active_plugin) {
            $_temp = strpos($active_plugin, 'eventful.php');
            if (false != $_temp) {
                add_filter('plugin_action_links_' . $active_plugin, array($this, 'add_plugin_action_links'));
            }
        }
    }

    public function add_plugin_action_links($links)
    {
        $new_links = array(
            sprintf('<a href="%s">%s</a>', admin_url('post-new.php?post_type=eventful'), esc_html__('Add New', 'eventful')),
            sprintf('<a href="%s">%s</a>', admin_url('edit.php?post_type=eventful&page=eventful#get-start'), esc_html__('Settings', 'eventful')),
        );
        return array_merge($new_links, $links);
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

        do_action('eventful_recommended_page_menu');
    }

    public function eventful_settings() {}

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_styles()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Eventful_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Eventful_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */
        $current_screen        = get_current_screen();
        wp_enqueue_style('eventful-review-notice', EVENTFUL_URL . 'src/Admin/assets/css/review-notice' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');

        $the_current_post_type = $current_screen->post_type;
        if ('eventful' == $the_current_post_type) {
            wp_enqueue_style('eventful-admin', EVENTFUL_URL . 'src/Admin/assets/css/eventful-admin' . $this->suffix . '.css', array(), $this->version, 'all');
            wp_enqueue_style('eventful-icofont', EVENTFUL_URL . 'src/assets/css/icofont.min.css', array(), EVENTFUL_VERSION, 'all');
            wp_enqueue_style('swiper-bundle', EVENTFUL_URL . 'src/assets/css/swiper-bundle' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            wp_enqueue_style('eventful-grid', EVENTFUL_URL . 'src/assets/css/ta-grid' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            wp_enqueue_style('eventful-style', EVENTFUL_URL . 'src/assets/css/eventful' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
        }
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Eventful_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Eventful_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */
        $current_screen        = get_current_screen();
        $the_current_post_type = $current_screen->post_type;
        if ('eventful' == $the_current_post_type) {
            wp_enqueue_script('swiper-bundle', EVENTFUL_URL . 'src/assets/js/swiper-bundle' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-lazy', EVENTFUL_URL . 'src/assets/js/eventful-lazyload' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-script', EVENTFUL_URL . 'src/Admin/assets/js/preview' . $this->suffix . '.js', array('eventful-swiper', 'eventful-bxslider'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-admin', EVENTFUL_URL . 'src/Admin/assets/js/eventful-admin' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);

            wp_localize_script(
                'eventful-admin',
                'ta_eventful',
                array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce'   => wp_create_nonce('eventful_nonce'),
                )
            );
        }
    }

    /**
     * Add eventful admin columns.
     *
     * @since 2.0.0
     * @return statement
     */
    public function filter_eventful_admin_column()
    {

        $admin_columns['cb']         = '<input type="checkbox" />';
        $admin_columns['title']      = esc_html__('Title', 'eventful');
        $admin_columns['shortcode']  = esc_html__('Shortcode', 'eventful');
        $admin_columns['eventful_layout'] = esc_html__('Layout', 'eventful');
        $admin_columns['date']       = esc_html__('Date', 'eventful');

        return $admin_columns;
    }

    /**
     * Display admin columns for the eventfuls.
     *
     * @param mix    $column The columns.
     * @param string $post_id The post ID.
     * @return void
     */
    public function display_eventful_admin_fields($column, $post_id)
    {
        $eventful_layouts     = get_post_meta($post_id, 'eventful_layouts', true);
        $eventfuls_types = isset($eventful_layouts['eventful_layout_preset']) ? $eventful_layouts['eventful_layout_preset'] : '';
        switch ($column) {
            case 'shortcode':
                $column_field = '<input  class="eventful_input" style="width: 230px;padding: 4px 8px;cursor: pointer;" type="text" onClick="this.select();" readonly="readonly" value="[eventful id=&quot;' . esc_attr($post_id) . '&quot;]"/> <div class="eventful-after-copy-text"><i class="icofont-check-circled"></i> ' . esc_html('Shortcode Copied to Clipboard!', 'eventful') . ' </div>';

                $allowed_tags = array(
                    'input' => array(
                        'class' => true,
                        'style' => true,
                        'type' => true,
                        'onclick' => true,
                        'readonly' => true,
                        'value' => true,
                    ),
                    'div' => array(
                        'class' => true,
                    ),
                    'i' => array(
                        'class' => true,
                    ),
                );

                // Output with KSES sanitization
                echo wp_kses($column_field, $allowed_tags);
                break;
            case 'eventful_layout':
                $layout = ucwords(str_replace('_layout', ' ', $eventfuls_types));
                echo esc_html($layout);
                break;
        } // end switch.
    }

    /**
     * If it is the plugins page.
     *
     * @since 2.2.0
     * @access private
     */
    private function is_plugins_screen()
    {
        return in_array(get_current_screen()->id, ['plugins', 'plugins-network']);
    }
}
