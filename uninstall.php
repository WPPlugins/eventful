<?php

/**
 * Fired when the plugin is uninstalled.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package eventful-pro
 * @subpackage eventful-pro/src/Admin/Views/Advance
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

// If uninstall not called from WordPress, then exit.
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Delete plugin data function.
 *
 * @return void
 */
function eventful_delete_plugin_data()
{
    // Eventful's own options.
    $options = [
        'eventful_version',
        'eventful_db_version',
        'eventful_first_version',
        'eventful_activation_date',
        'eventful_email_signup',
        'themeatelier_offer_banner_dismissed_new_year_2026',
    ];

    foreach ($options as $option_name) {
        delete_option($option_name);       // Delete regular option.
        delete_site_option($option_name); // Delete multisite option.
    }

    // Usage-tracking schedule left by older versions.
    wp_clear_scheduled_hook('eventful_tracker_send_event');

    // Layouts and the global settings are shared with Eventful Pro; leave
    // them while it is still installed (active or not).
    if (eventful_is_pro_installed()) {
        return;
    }

    // Everything Free and Pro share: settings, Replace Layout and Tools
    // options, layouts, per-user screen settings and notice dismissals,
    // transients, the Events List widget, and Eventful's own calendar data
    // (Standalone mode: events, venues, organizers, event categories, menu
    // items pointing to them, the migration mapping table, capabilities and
    // Calendar Mode options). The Events Calendar's data is never touched.
    if (!class_exists('ThemeAtelier\\EventfulCore\\Uninstall', false)) {
        require_once __DIR__ . '/core/src/Uninstall.php';
    }
    \ThemeAtelier\EventfulCore\Uninstall::load(__DIR__ . '/core');
    \ThemeAtelier\EventfulCore\Uninstall::delete_shared_data();
}

/**
 * Whether Eventful Pro is installed, active or not.
 *
 * @return bool
 */
function eventful_is_pro_installed()
{
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    foreach (get_plugins() as $plugin_data) {
        if (isset($plugin_data['TextDomain']) && 'eventful-pro' === $plugin_data['TextDomain']) {
            return true;
        }
    }
    return false;
}

// Load WPTP file.
require plugin_dir_path(__FILE__) . '/eventful.php';
$eventful_g_option = get_option('eventful_settings');
$eventful_data_delete     = isset($eventful_g_option['clean_up_data']) ? $eventful_g_option['clean_up_data'] : false;

if ($eventful_data_delete) {
    eventful_delete_plugin_data();
}
