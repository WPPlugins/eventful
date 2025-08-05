<?php

/**
 * 
 * @package    iDonate - blood donor management system WordPress Plugin
 * @version    1.0
 * @author     ThemeAtelier
 * @Websites: https://themeatelier.net/
 *
 */

// Blocking direct access
if (!defined('ABSPATH')) {
	die(esc_html__('You should not access this file directly.!', 'eventful'));
}

use ThemeAtelier\Eventful\Helpers\EventfulImageResizer;

/**
 * Eventful dashboard capability.
 *
 * @return string
 */
function eventful_dashboard_capability()
{
    return apply_filters('eventful_dashboard_capability', 'manage_options');
}


if (! function_exists('eventful_resize')) {
	/**
	 * This is just a tiny wrapper function for the class above so that there is no
	 * need to change any code in your own WP themes. Usage is still the same :)
	 *
	 * @param  mixed $url image url.
	 * @param  mixed $width image width.
	 * @param  mixed $height height.
	 * @param  mixed $crop crop.
	 * @param  mixed $single single.
	 * @param  mixed $upscale upscale.
	 * @return statement
	 */
	function eventful_resize($url, $width = null, $height = null, $crop = null, $single = true, $upscale = false)
	{
		$eventful_resize = EventfulImageResizer::getInstance();
		return $eventful_resize->process($url, $width, $height, $crop, $single, $upscale);
	}
}

if (!function_exists('_is_the_events_calendar_installed')) {

	function _is_the_events_calendar_installed()
	{
		$file_path = 'the-events-calendar/the-events-calendar.php';
		$installed_plugins = get_plugins();

		return isset($installed_plugins[$file_path]);
	}
}