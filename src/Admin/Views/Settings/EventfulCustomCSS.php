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
				'icon'   => 'fas fa-code',
				'fields' => array(
					array(
						'id'       => 'eventful_custom_css',
						'type'     => 'code_editor',
						'title'    => esc_html__('Custom CSS', 'eventful'),
						'settings' => array(
							'icon'  => 'fas fa-sliders',
							'theme' => 'mbo',
							'mode'  => 'css',
						),
					),
					array(
						'id'       => 'eventful_custom_js',
						'type'     => 'code_editor',
						'title'    => esc_html__('Custom JS', 'eventful'),
						'settings' => array(
							'icon'  => 'fas fa-sliders',
							'theme' => 'monokai',
							'mode'  => 'javascript',
						),
					),
				),
			)
		);
	}
}
