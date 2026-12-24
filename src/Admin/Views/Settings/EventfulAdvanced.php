<?php

/**
 * The Enqueue and Dequeue CSS and JS files setting configurations.
 *
 * @package Eventful
 * @subpackage Eventful/admin
 */

namespace ThemeAtelier\Eventful\Admin\Views\Settings;

use ThemeAtelier\Eventful\Admin\Schema\SchemaRegistry;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * The Layout building class.
 */
class EventfulAdvanced
{

	/**
	 * Advanced setting section.
	 *
	 * @param string $prefix The settings.
	 * @return void
	 */
	public static function section($prefix)
	{
		SchemaRegistry::createSection(
			$prefix,
			array(
				'title'  => esc_html__('Advanced', 'eventful'),
				'icon'   => 'icofont-code-alt',
				'fields' => array(
					array(
						'id'         => 'clean_up_data',
						'type'       => 'checkbox',
						'title'      => esc_html__('Delete All Data On Uninstall', 'eventful'),
						'subtitle'   => esc_html__('Warning: this also deletes every event, venue, organizer and event category in Eventful\'s own calendar (Standalone mode), including events copied from The Events Calendar, when the last Eventful plugin is deleted. This cannot be undone. The Events Calendar\'s own data is never deleted.', 'eventful'),
						'title_help' => '<div class="eventful-info-desc">' . esc_html__('Delete all Eventful data from the database when the plugin is deleted: layouts, settings, Replace Layout and Tools settings, Eventful\'s own events, venues, organizers and event categories (with their revisions and comments), menu items and widgets that point to them, and per-user screen settings. While Eventful and Eventful Pro are both installed, shared data is kept until the second one is deleted. Images in the Media Library, tags and The Events Calendar\'s data are kept.', 'eventful') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(EVENTFUL_DEMO_URL . 'docs/advanced/?ref=1') . '">' . esc_html__('Open Docs', 'eventful') . '</a>',
					),
					array(
						'id'       => 'timeframe_include_ongoing',
						'type'     => 'checkbox',
						'title'    => esc_html__('Include ongoing multi-day events in timeframe filters', 'eventful'),
						'label'    => esc_html__('For all layouts', 'eventful'),
						'subtitle' => esc_html__('Event Timeframe, Event Month and Specific Date, Year or Period also show events already running during the period, in every layout.', 'eventful'),
						'pro_only' => true,
					),
					array(
						'type'    => 'subheading',
						'content' => esc_html__('Scripts', 'eventful'),
					),
					array(
						'id'         => 'eventful_swiper_js',
						'subtitle'   => esc_html__('The library behind carousels and sliders. Turn it off only if your theme already loads Swiper.', 'eventful'),
						'type'       => 'switcher',
						'title'      => esc_html__('Swiper JS', 'eventful'),
						'text_on'    => esc_html__('Loaded', 'eventful'),
						'text_off'   => esc_html__('Not loaded', 'eventful'),
						'text_width' => 110,
						'default'    => true,
					),
					array(
						'id'         => 'eventful_bx_js',
						'subtitle'   => esc_html__('The library behind the ticker carousel. Turn it off only if something else already loads bxSlider.', 'eventful'),
						'type'       => 'switcher',
						'title'      => esc_html__('bxSlider JS', 'eventful'),
						'text_on'    => esc_html__('Loaded', 'eventful'),
						'text_off'   => esc_html__('Not loaded', 'eventful'),
						'text_width' => 110,
						'default'    => true,
						'pro_only'   => true,
					),
					array(
						'type'    => 'subheading',
						'content' => esc_html__('Stylesheets', 'eventful'),
					),
					array(
						'id'         => 'eventful_swiper_css',
						'subtitle'   => esc_html__('Swiper\'s own stylesheet. Turning it off while Swiper is in use will leave carousels unstyled.', 'eventful'),
						'type'       => 'switcher',
						'title'      => esc_html__('Swiper CSS', 'eventful'),
						'text_on'    => esc_html__('Loaded', 'eventful'),
						'text_off'   => esc_html__('Not loaded', 'eventful'),
						'text_width' => 110,
						'default'    => true,
					),
					array(
						'id'         => 'eventful_bx_css',
						'subtitle'   => esc_html__('bxSlider\'s own stylesheet. Turning it off while the ticker is in use will leave it unstyled.', 'eventful'),
						'type'       => 'switcher',
						'title'      => esc_html__('bxSlider CSS', 'eventful'),
						'text_on'    => esc_html__('Loaded', 'eventful'),
						'text_off'   => esc_html__('Not loaded', 'eventful'),
						'text_width' => 110,
						'default'    => true,
						'pro_only'   => true,
					),
					array(
						'id'         => 'eventful_icofont_css',
						'subtitle'   => esc_html__('The icon font used by the filter bar, event meta and carousel arrows. Off means those icons will not draw.', 'eventful'),
						'type'       => 'switcher',
						'title'      => esc_html__('IcoFont', 'eventful'),
						'text_on'    => esc_html__('Loaded', 'eventful'),
						'text_off'   => esc_html__('Not loaded', 'eventful'),
						'text_width' => 110,
						'default'    => true,
					),
				)
			)
		);
	}
}
