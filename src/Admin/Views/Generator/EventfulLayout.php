<?php

namespace ThemeAtelier\Eventful\Admin\Views\Generator;

use ThemeAtelier\Eventful\Admin\Framework\Classes\Eventful;

if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The Layout building class.
 */
class EventfulLayout
{

	/**
	 * Layout metabox section.
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function section($prefix)
	{
		Eventful::createSection(
			$prefix,
			array(
				'fields' => array(
					array(
						'type'  => 'metabox_branding',
						'image' => EVENTFUL_URL . 'src/Admin/assets/img/eventful-logo.svg',
						'after' => '<i class="icofont-life-ring"></i> Support',
						'link'  => 'https://themeatelier.net/',
						'class' => 'eventful-admin-header',
					),
					array(
						'id'      => 'eventful_layout_preset',
						'type'    => 'layout_preset',
						'title'   => esc_html__('Layout Preset', 'eventful'),
						'class'   => 'eventful-layout-preset',
						'options' => array(
							'grid_layout'      => array(
								'image' => EVENTFUL_URL . 'src/Admin/assets/img/grid.png',
								'text'  => esc_html__('Grid', 'eventful'),
							),
							'carousel_layout'  => array(
								'image' => EVENTFUL_URL . 'src/Admin/assets/img/carousel.png',
								'text'  => esc_html__('Carousel', 'eventful'),
							),
							'list_layout'  => array(
								'image' => EVENTFUL_URL . 'src/Admin/assets/img/list.png',
								'text'  => esc_html__('List', 'eventful'),
								'pro_only'        => true,
							),
						),
						'default' => 'grid_layout',
					),
				), // End of fields array.
			)
		);
	}
}
