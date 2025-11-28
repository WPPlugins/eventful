<?php

namespace ThemeAtelier\Eventful\Admin\Views\Settings;

use ThemeAtelier\Eventful\Admin\Framework\Classes\Eventful;

if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

class EventfulCustomCSS
{

	/**
	 * Custom CSS & JS settings.
	 *
	 * @param string $prefix The settings.
	 * @return void
	 */
	public static function section($prefix)
	{
		Eventful::createSection(
			$prefix,
			array(
				'title'  => esc_html__('Custom CSS & JS', 'eventful'),
				'icon'   => 'icofont-file-css',
				'fields' => array(
					array(
						'id'       => 'eventful_custom_css',
						'type'     => 'code_editor',
						'title'    => esc_html__('Custom CSS', 'eventful'),
						'title_help' => '<div class="eventful-info-label">' . esc_html__('Add your own CSS rules here to style the domain for sale page without modifying theme files.', 'eventful') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(EVENTFUL_DEMO_URL . 'docs/custom-css-js/?ref=1') . '">' . esc_html__('Open Docs', 'eventful') . '</a>',
						'settings' => array(
							'icon'  => 'icofont-edit',
							'theme' => 'mbo',
							'mode'  => 'css',
						),
					),
					array(
						'id'       => 'eventful_custom_js',
						'type'     => 'code_editor',
						'title'    => esc_html__('Custom JavaScript', 'eventful'),
						'title_help' => '<div class="eventful-info-label">' . esc_html__('Insert custom JavaScript for extra functionality or tracking. Be careful — incorrect code may break the site.', 'eventful') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(EVENTFUL_DEMO_URL . 'docs/custom-css-js/?ref=1') . '">' . esc_html__('Open Docs', 'eventful') . '</a>',
						'settings' => array(
							'icon'  => 'icofont-edit',
							'theme' => 'monokai',
							'mode'  => 'javascript',
						),
					),
				),
			)
		);
	}
}
