<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://themeatelier.net
 * @since             1.0.0
 * @package           Eventful
 *
 * @wordpress-plugin
 * Plugin Name:       Eventful
 * Plugin URI:        https://wpeventful.com/
 * Description:       Manage events and show them in sliders, grids, carousels, lists and calendars. Works on its own or with The Events Calendar.
 * Version:           3.0.3
 * Author:            ThemeAtelier
 * Author URI:        https://themeatelier.net/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Text Domain:       eventful
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if (! defined('WPINC')) {
	die;
}

require __DIR__ . '/vendor/autoload.php';
// Shared event API (newest bundled copy wins; see core/register.php).
require_once __DIR__ . '/core/register.php';

use ThemeAtelier\Eventful\Includes\Eventful;

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
if (! defined('EVENTFUL_VERSION')) {
	define('EVENTFUL_VERSION', '3.0.3');
}
if (! defined('EVENTFUL_PLUGIN_NAME')) {
	define('EVENTFUL_PLUGIN_NAME', 'eventful');
}
if (!defined('EVENTFUL_FILE')) {
	define('EVENTFUL_FILE', __FILE__);
}
if (!defined('EVENTFUL_BASENAME')) {
	define('EVENTFUL_BASENAME', plugin_basename(__FILE__));
}
if (!defined('EVENTFUL_DIR_PATH')) {
	define('EVENTFUL_DIR_PATH', plugin_dir_path(__FILE__));
}
if (!defined('EVENTFUL_DIR_URL')) {
	define('EVENTFUL_DIR_URL', plugin_dir_url(__FILE__));
}
if (!defined('EVENTFUL_DIR_URL_ADMIN')) {
	define('EVENTFUL_DIR_URL_ADMIN', EVENTFUL_DIR_URL . 'src/Admin/');
}
if (!defined('EVENTFUL_PATH')) {
	define('EVENTFUL_PATH', dirname(EVENTFUL_FILE));
}
if (!defined('EVENTFUL_DIR_NAME')) {
	define('EVENTFUL_DIR_NAME', dirname(__FILE__));
}
if (!defined('EVENTFUL_PLUGINS_URL')) {
	define('EVENTFUL_PLUGINS_URL', plugins_url('', __FILE__));
}
if (!defined('EVENTFUL_DEMO_URL')) {
	define('EVENTFUL_DEMO_URL', 'https://wpeventful.com/');
}

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * Eventful depends on The Events Calendar (`tribe_get_events`, etc.). If TEC
 * hasn't loaded, nothing that renders events is registered; a notice and
 * harmless stand-ins for the shortcode, AJAX actions and preview are instead.
 *
 * Runs at most once per request, whichever of the two start paths below
 * reaches it.
 *
 * @since    1.0.0
 */
function eventful_run()
{
	static $started = false;
	if ($started) {
		return;
	}
	$started = true;

	if (! eventful_tec_ready()) {
		eventful_tec_missing_fallback();
		// TEC mode with The Events Calendar inactive: keep the Eventful admin
		// (layouts, settings, Tools, compatibility scan, migration) available.
		new \ThemeAtelier\Eventful\Admin\Admin(EVENTFUL_BASENAME, EVENTFUL_VERSION);
		return;
	}
	$plugin = new Eventful();
	$plugin->run();
}

/**
 * Whether The Events Calendar has loaded its template functions.
 *
 * Not class_exists('Tribe__Events__Main'): TEC defines that class before it
 * decides to boot, and bails (old Event Tickets, unsupported WP or PHP)
 * without ever loading tribe_get_events(). Only reliable from
 * `plugins_loaded` priority 0, once TEC has booted.
 *
 * @return boolean
 */
function eventful_tec_ready()
{
	return \ThemeAtelier\EventfulCore\Events::is_ready();
}

/**
 * Register the notice and the stand-ins used while TEC is unavailable.
 *
 * @return void
 */
function eventful_tec_missing_fallback()
{
	add_action('admin_notices', 'eventful_tec_missing_notice');
	add_shortcode('eventful', 'eventful_tec_missing_shortcode');
	add_action('admin_post_eventful_preview', 'eventful_tec_missing_preview');

	$public_actions = array('event_grid_ajax', 'event_pagination_bar', 'event_pagination_bar_mobile', 'event_order', 'eventful_live_filter_reset');
	$admin_actions  = array('admin_event_grid_ajax', 'admin_event_pagination_bar', 'admin_event_pagination_bar_mobile', 'admin_event_order', 'eventful_admin_live_filter_reset');
	foreach (array_merge($public_actions, $admin_actions) as $action) {
		add_action('wp_ajax_' . $action, 'eventful_tec_missing_ajax');
	}
	foreach ($public_actions as $action) {
		add_action('wp_ajax_nopriv_' . $action, 'eventful_tec_missing_ajax');
	}
}

/**
 * Render an admin notice when The Events Calendar is missing, inactive or failed to load.
 *
 * @return void
 */
function eventful_tec_missing_notice()
{
	if (! current_user_can('activate_plugins')) {
		return;
	}
	$screen = get_current_screen();
	if (isset($screen->parent_file) && 'plugins.php' === $screen->parent_file && 'update' === $screen->id) {
		return;
	}

	$plugin = 'the-events-calendar/the-events-calendar.php';

	if (is_plugin_active($plugin) || is_plugin_active_for_network($plugin)) {
		$message = '<h3>' . esc_html__('Eventful plugin requires The Events Calendar plugin to finish loading', 'eventful') . '</h3>';
		$message .= '<p>' . esc_html__('The Events Calendar is active but did not load. Update The Events Calendar and check its notices for the WordPress, PHP or Event Tickets version it needs.', 'eventful') . '</p>';
		$message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', esc_url(self_admin_url('plugins.php')), esc_html__('Go to Plugins', 'eventful')) . '</p>';
	} elseif (isset(get_plugins()[$plugin])) {
		$activation_url = wp_nonce_url(self_admin_url('plugins.php?action=activate&plugin=' . $plugin), 'activate-plugin_' . $plugin);

		$message = '<h3>' . esc_html__('Eventful plugin requires activate The Events Calendar plugin', 'eventful') . '</h3>';
		$message .= '<p>' . esc_html__('Activate The Events Calendar plugin to start using all of Eventful plugin’s features.', 'eventful') . '</p>';
		$message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', $activation_url, esc_html__('Activate Now', 'eventful')) . '</p>';
	} else {
		$message = '<h3>' . esc_html__('Eventful plugin requires installing The Events Calendar plugin', 'eventful') . '</h3>';
		$message .= '<p>' . esc_html__('Install and activate The Events Calendar plugin to start using all of Eventful plugin’s features.', 'eventful') . '</p>';
		if (current_user_can('install_plugins')) {
			$install_url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=the-events-calendar'), 'install-plugin_the-events-calendar');
			$message .= '<p>' . sprintf('<a href="%s" class="button-primary">%s</a>', $install_url, esc_html__('Install Now', 'eventful')) . '</p>';
		}
	}

	// Standalone needs no other plugin: offer it next to reinstalling TEC.
	if (class_exists('\\ThemeAtelier\\EventfulCore\\Standalone\\Admin\\Mode_Page')) {
		$message .= \ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page::tec_missing_hint();
	}
	echo '<div class="notice notice-error is-dismissible">' . wp_kses_post($message) . '</div>';
}

/**
 * Stand-in for the [eventful] shortcode: nothing for visitors, a note for admins.
 *
 * @return string
 */
function eventful_tec_missing_shortcode()
{
	if (! current_user_can('activate_plugins')) {
		return '';
	}
	return '<p class="eventful-tec-missing">' . esc_html__('Eventful: this layout is hidden because The Events Calendar is not active or did not load. Only administrators see this message.', 'eventful') . '</p>';
}

/**
 * Stand-in for Eventful's AJAX actions.
 *
 * @return void
 */
function eventful_tec_missing_ajax()
{
	wp_send_json_error(array('message' => esc_html__('Eventful requires The Events Calendar, which is not active or did not load.', 'eventful')), 503);
}

/**
 * Stand-in for the standalone layout preview.
 *
 * @return void
 */
function eventful_tec_missing_preview()
{
	wp_die(esc_html__('Eventful requires The Events Calendar, which is not active or did not load.', 'eventful'), '', array('response' => 503));
}

/**
 * Pro version check.
 *
 * TEC loads its template functions during `plugins_loaded` (priority -1), so
 * start after it, and before priority 10 so the hooks Eventful adds there still
 * run. In an activation request `plugins_loaded` has already fired; start
 * straight away then, as before, so `activated_plugin` is still hooked.
 *
 * @return boolean
 */
include_once ABSPATH . 'wp-admin/includes/plugin.php';
if (! (is_plugin_active('eventful-pro/eventful-pro.php') || is_plugin_active_for_network('eventful-pro/eventful-pro.php'))) {
	if (did_action('plugins_loaded')) {
		eventful_run();
	} else {
		add_action('plugins_loaded', 'eventful_run', 5);
	}
}


/**
 * Remove what the former Appsero usage-tracking SDK stored (the SDK was removed).
 *
 * Runs only while something is left, so it is a no-op once the site is clean.
 *
 * @return void
 */
function eventful_remove_appsero_data() // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Uses the plugin's established prefix.
{
	$prefix  = 'eventful';
	$hook    = $prefix . '_tracker_send_event';
	$options = array('_allow_tracking', '_tracking_notice', '_tracking_last_send', '_tracking_skipped', '_tracker_data');
	$found   = (bool) wp_next_scheduled($hook);
	foreach ($options as $suffix) {
		if (false !== get_option($prefix . $suffix)) {
			$found = true;
			delete_option($prefix . $suffix);
		}
	}
	if ($found) {
		wp_clear_scheduled_hook($hook);
	}
}
add_action('plugins_loaded', 'eventful_remove_appsero_data');
