<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package    Eventful
 * @subpackage Eventful/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Eventful
 * @subpackage Eventful/admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin;

use ThemeAtelier\Eventful\Admin\Views\EventfulMetaboxes;
use ThemeAtelier\Eventful\Admin\Views\EventfulSettings;
use ThemeAtelier\Eventful\Admin\HelpPage\Help;
use ThemeAtelier\Eventful\Admin\Preview\Preview;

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
		add_action( 'after_setup_theme', array( $this, 'initialize_metabox_configs' ) );
	}

	public function initialize_metabox_configs(){
		EventfulMetaboxes::eventful_layout_metabox('eventful_layouts');
		EventfulMetaboxes::eventful_option_metabox('eventful_view_options');
		EventfulMetaboxes::eventful_shortcode_metabox('eventful_display_shortcode');
		EventfulSettings::settings('eventful_settings');
		Help::instance();
		new Preview();
		
	}

	public function eventful_support_submenu()
	{
		add_submenu_page(
			'edit.php?post_type=eventful',
			esc_html__('Settings', 'eventful'),
			esc_html__('Settings', 'eventful'),
			'manage_options', // More permissive for testing
			'eventful_settings',
			array($this, 'eventful_settings'),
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
		$the_current_post_type = $current_screen->post_type;
		if ('eventful' == $the_current_post_type) {
			$eventful_settings        = get_option('eventful_settings');
            $eventful_icofont_css = isset($eventful_settings['eventful_icofont_css']) ? $eventful_settings['eventful_icofont_css'] : true;
            $eventful_swiper_css      = isset($eventful_settings['eventful_swiper_css']) ? $eventful_settings['eventful_swiper_css'] : true;
            $eventful_bxslider_css    = isset($eventful_settings['eventful_bxSlider_css']) ? $eventful_settings['eventful_bxSlider_css'] : true;
            $eventful_like_css        = isset($eventful_settings['eventful_like_css']) ? $eventful_settings['eventful_like_css'] : true;

			wp_enqueue_style('eventful-admin', EVENTFUL_URL . 'src/Admin/assets/css/eventful-admin' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
			if ($eventful_icofont_css) {
                wp_enqueue_style('icofont', EVENTFUL_URL . 'src/assets/css/icofont.min.css', array(), EVENTFUL_VERSION, 'all');
            }
			if ($eventful_swiper_css) {
                wp_enqueue_style('swiper-bundle', EVENTFUL_URL . 'src/assets/css/swiper-bundle' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            }
            if ($eventful_bxslider_css) {
                wp_enqueue_style('bxslider', EVENTFUL_URL . 'src/assets/css/jquery.bxslider' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            }
            if ($eventful_like_css) {
                wp_enqueue_style('eventful-likes', EVENTFUL_URL . 'src/assets/css/eventful-likes-public' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            }
            wp_enqueue_style('style', EVENTFUL_URL . 'src/assets/css/style' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            wp_enqueue_style('eventful-grid', EVENTFUL_URL . 'src/assets/css/ta-grid' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            wp_enqueue_style('admin-preview', EVENTFUL_URL . 'src/Admin/assets/css/admin-preview' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
            wp_enqueue_style('eventful-style', EVENTFUL_URL . 'src/assets/css/style' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
		}

		wp_enqueue_style('admin-custom', EVENTFUL_URL . 'src/assets/css/admin-custom' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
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
		$current_screen        	= get_current_screen();
		$the_current_post_type 	= $current_screen->post_type;
		if ('eventful' == $the_current_post_type) {
			wp_enqueue_script('eventful-swiper', EVENTFUL_URL . 'src/assets/js/swiper-bundle' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-bxslider', EVENTFUL_URL . 'src/assets/js/jquery.bxslider' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-lazy', EVENTFUL_URL . 'src/assets/js/eventful-lazyload' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-script', EVENTFUL_URL . 'src/Admin/assets/js/preview' . $this->suffix . '.js', array('eventful-swiper', 'eventful-bxslider'), EVENTFUL_VERSION, true);
            wp_enqueue_script('eventful-admin', EVENTFUL_URL . 'src/Admin/assets/js/eventful-admin' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);

            wp_localize_script(
                'eventful-admin',
                'ta_eventful',
                array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce'   => wp_create_nonce('ta_eventful_nonce'),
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
	public function eventful_filter_admin_column()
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
	 * @param string $event_id The event ID.
	 * @return void
	 */
	public function eventful_display_admin_fields($column, $post_id)
	{
		$eventful_layouts     = get_post_meta($post_id, 'eventful_layouts', true);

		$eventfuls_types = isset($eventful_layouts['eventful_layout_preset']) ? $eventful_layouts['eventful_layout_preset'] : '';
		switch ($column) {
			case 'shortcode':
				$allowed_tags = array(
					'input' => array(
						'class' => array(),
						'style' => array(),
						'type' => array(),
						'onClick' => array(),
						'readonly' => array(),
						'value' => array(),
					),
					'div' => array(
						'class' => array(),
					),
					'i' => array(
						'class' => array(),
					),
				);
				$column_field = '<input  class="eventful_input" style="width: 230px;padding: 4px 8px;cursor: pointer;" type="text" onClick="this.select();" readonly="readonly" value="[eventful id=&quot;' . $post_id . '&quot;]"/> <div class="eventful-after-copy-text"><i class="far fa-check-circle"></i> ' . esc_html('Shortcode Copied to Clipboard!', 'eventful') . ' </div>';
				echo wp_kses($column_field, $allowed_tags);
				break;
			case 'eventful_layout':
				$layout = ucwords(str_replace('_layout', ' ', $eventfuls_types));
				esc_html($layout);
				break;
		} // end switch.
	}



	public function filter_eventful_admin_column()
	{

		$admin_columns['cb']         = '<input type="checkbox" />';
		$admin_columns['title']      = esc_html__('Title', 'eventful');
		$admin_columns['shortcode']  = esc_html__('Shortcode', 'eventful');
		$admin_columns['efp_layout'] = esc_html__('Layout', 'eventful');
		$admin_columns['date']       = esc_html__('Date', 'eventful');

		return $admin_columns;
	}

	/**
	 * Display admin columns for the eventfuls.
	 *
	 * @param mix    $column The columns.
	 * @param string $event_id The event ID.
	 * @return void
	 */
	public function display_eventful_admin_fields($column, $post_id)
	{
		$efp_layouts     = get_post_meta($post_id, 'eventful_layouts', true);
		$eventfuls_types = isset($efp_layouts['eventful_layout_preset']) ? $efp_layouts['eventful_layout_preset'] : '';
		switch ($column) {
			case 'shortcode':
				$column_field = '<input  class="eventful_input" style="width: 230px;padding: 4px 8px;cursor: pointer;" type="text" onClick="this.select();" readonly="readonly" value="[eventful id=&quot;' . $post_id . '&quot;]"/> <div class="eventful-after-copy-text"><i class="far fa-check-circle"></i> ' . esc_html('Shortcode Copied to Clipboard!', 'eventful') . ' </div>';
				echo $column_field;
				break;
			case 'efp_layout':
				$layout = ucwords(str_replace('_layout', ' ', $eventfuls_types));
				esc_html_e($layout, 'eventful');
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
