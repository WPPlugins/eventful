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

use ThemeAtelier\Eventful\Admin\TADiscountPage\TADiscountPage;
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
		add_action('admin_menu', array($this, 'eventful_support_submenu'));
		EventfulMetaboxes::eventful_layout_metabox('eventful_layouts');
		EventfulMetaboxes::eventful_option_metabox('eventful_view_options');
		EventfulMetaboxes::eventful_shortcode_metabox('eventful_display_shortcode');
		EventfulSettings::settings('eventful_settings');

		$active_plugins = get_option('active_plugins');
		foreach ($active_plugins as $active_plugin) {
			$_temp = strpos($active_plugin, 'eventful.php');
			if (false != $_temp) {
				add_filter('plugin_action_links_' . $active_plugin, array($this, 'eventful_add_plugin_action_links'));
			}
		}

		new TADiscountPage();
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

		do_action('eventful_before_upgrade_pro_menu');
		add_submenu_page(
			'edit.php?post_type=eventful',
			__('👑 Upgrade to Pro!', 'eventful'),
			sprintf(
				'<span style="color:green;font-weight:bold" class="eventful-text">%s</span>',
				__('👑 Upgrade to Pro!', 'eventful')
			),
			'manage_options',
			'https://1.envato.market/eventful'
		);
		do_action('after_upgrade_pro_menu');
	}

	public function eventful_settings() {}

	public function eventful_add_plugin_action_links($links)
	{
		$new_links = array(
			sprintf('<a href="%s">%s</a>', admin_url('post-new.php?post_type=eventful'), esc_html__('Add New', 'eventful')),
			sprintf('<a href="%s">%s</a>', admin_url('edit.php?post_type=eventful'), esc_html__('Settings', 'eventful')),
			sprintf('<a target="_blank" style="font-weight:bold;color:#0015B5" href="%s">%s</a>', 'https://1.envato.market/eventful', esc_html__('Get Pro!', 'eventful')),
		);
		return array_merge($new_links, $links);
	}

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
			wp_enqueue_style('eventful-admin', EVENTFUL_URL . 'src/Admin/assets/css/eventful-admin' . $this->suffix . '.css', array(), $this->version, 'all');
			wp_enqueue_style('icoFont', EVENTFUL_URL . 'src/assets/css/icofont' . $this->suffix . '.css', array(), $this->version, 'all');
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
		$current_screen        	= get_current_screen();
		$the_current_post_type 	= $current_screen->post_type;
		if ('eventful' == $the_current_post_type) {
			wp_enqueue_script('eventful-admin', EVENTFUL_URL . 'src/Admin/assets/js/eventful-admin' . $this->suffix . '.js', array('jquery'), $this->version, true);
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
	 * @param string $post_id The post ID.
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
	 * @param string $post_id The post ID.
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
