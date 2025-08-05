<?php

namespace ThemeAtelier\Eventful\Admin\Views\Generator;

use ThemeAtelier\Eventful\Admin\Framework\Classes\Eventful;

if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The Typography class.
 */
class EventfulTypography
{

	/**
	 * Typography section metabox.
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function section($prefix)
	{
		Eventful::createSection(
			$prefix,
			array(
				'title'           => esc_html__('Typography', 'eventful'),
				'icon'            => 'icofont-font',
				'enqueue_webfont' => true,
				'fields'          => array(
					array(
						'id'         => 'section_title_typography',
						'type'       => 'typography',
						'title'      => esc_html__('Section Title', 'eventful'),
						'subtitle'   => esc_html__('Set item showcase section title font properties.', 'eventful'),
						'default'    => array(
							'color'              => '#444',
							'font-family'        => '',
							'font-weight'        => '',
							'subset'             => '',
							'font-size'          => '24',
							'tablet-font-size'   => '15',
							'mobile-font-size'   => '18',
							'line-height'        => '28',
							'tablet-line-height' => '24',
							'mobile-line-height' => '15',
							'letter-spacing'     => '0',
							'text-align'         => 'left',
							'text-transform'     => 'none',
							'type'               => '',
							'unit'               => 'px',
						),
						'dependency' => array('section_title', '==', 'true', 'all'),
					),
					array(
						'id'          => 'event_date_typography',
						'type'        => 'typography',
						'title'       => esc_html__('Event Date', 'eventful'),
						'subtitle'    => esc_html__('Set event date font properties.', 'eventful'),
						'hover_color' => true,
						'default'     => array(
							'color'              => '#111111',
							'hover_color'        => '#0015b5',
							'font-family'        => '',
							'font-weight'        => 'bold',
							'subset'             => '',
							'font-size'          => '18',
							'tablet-font-size'   => '18',
							'mobile-font-size'   => '16',
							'line-height'        => '24',
							'tablet-line-height' => '22',
							'mobile-line-height' => '15',
							'letter-spacing'     => '0',
							'text-align'         => 'left',
							'text-transform'     => 'none',
							'type'               => '',
							'unit'               => 'px',
						),
						'dependency'  => array('show_event_date', '==', 'true', 'all'),
					),
					array(
						'id'          => 'event_title_typography',
						'type'        => 'typography',
						'title'       => esc_html__('Title', 'eventful'),
						'subtitle'    => esc_html__('Set title font properties.', 'eventful'),
						'hover_color' => true,
						'default'     => array(
							'color'              => '#111111',
							'hover_color'        => '#0015b5',
							'font-family'        => '',
							'font-weight'        => '',
							'subset'             => '',
							'font-size'          => '22',
							'tablet-font-size'   => '18',
							'mobile-font-size'   => '16',
							'line-height'        => '24',
							'tablet-line-height' => '22',
							'mobile-line-height' => '15',
							'letter-spacing'     => '0',
							'text-align'         => 'left',
							'text-transform'     => 'none',
							'type'               => '',
							'unit'               => 'px',
						),
						'dependency'  => array('show_event_title', '==', 'true', 'all'),
					),
					array(
						'id'          => 'event_meta_typography',
						'type'        => 'typography',
						'title'       => esc_html__('Event Meta Fields', 'eventful'),
						'subtitle'    => esc_html__('Set event meta fields typography.', 'eventful'),
						'hover_color' => true,
						'default'     => array(
							'color'              => '#111111',
							'hover_color'        => '#0015b5',
							'font-family'        => '',
							'font-weight'        => '',
							'subset'             => '',
							'font-size'          => '13',
							'tablet-font-size'   => '13',
							'mobile-font-size'   => '12',
							'line-height'        => '19',
							'tablet-line-height' => '19',
							'mobile-line-height' => '18',
							'letter-spacing'     => '0',
							'text-align'         => 'left',
							'text-transform'     => 'none',
							'type'               => '',
							'unit'               => 'px',
						),
						'dependency'  => array('show_event_fildes', '==', 'true', 'all'),
					),
					array(
						'id'         => 'event_content_typography',
						'type'       => 'typography',
						'title'      => esc_html__('Event Content', 'eventful'),
						'subtitle'   => esc_html__('Set event content font properties.', 'eventful'),
						'default'    => array(
							'color'              => '#111111',
							'font-family'        => '',
							'font-weight'        => '',
							'subset'             => '',
							'font-size'          => '16',
							'tablet-font-size'   => '14',
							'mobile-font-size'   => '12',
							'line-height'        => '22',
							'tablet-line-height' => '20',
							'mobile-line-height' => '18',
							'letter-spacing'     => '0',
							'text-align'         => 'left',
							'text-transform'     => 'none',
							'type'               => '',
							'unit'               => 'px',
						),
						'dependency' => array('show_event_content', '==', 'true', 'all'),
					),
					array(
						'id'         => 'read_more_typography',
						'type'       => 'typography',
						'title'      => esc_html__('Read More', 'eventful'),
						'subtitle'   => esc_html__('Set read more font properties.', 'eventful'),
						'color'      => false,
						'default'    => array(
							'font-family'        => '',
							'font-weight'        => '600',
							'subset'             => '',
							'font-size'          => '12',
							'tablet-font-size'   => '12',
							'mobile-font-size'   => '10',
							'line-height'        => '18',
							'tablet-line-height' => '18',
							'mobile-line-height' => '16',
							'letter-spacing'     => '0',
							'text-align'         => 'left',
							'text-transform'     => 'uppercase',
							'type'               => '',
							'unit'               => 'px',
						),
						'dependency' => array('show_read_more', '==', 'true', 'all'),
					),
				), // End of fields array.
			)
		);
	}
}
