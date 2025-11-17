<?php

namespace ThemeAtelier\Eventful\Admin\Views\Generator;

use ThemeAtelier\Eventful\Admin\Framework\Classes\Eventful;

if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The Popup settings class.
 */
class EventfulDetailSettings
{

	/**
	 * Popup settings section metabox.
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function section($prefix)
	{
		Eventful::createSection(
			$prefix,
			array(
				'title'  => esc_html__('Detail page Settings', 'eventful'),
				'icon'   => 'icofont-external-link',
				'fields' => array(
					array(
						'id'       => 'eventful_page_link_type',
						'type'     => 'radio',
						'title'    => esc_html__('Detail Page Link Type', 'eventful'),
						'subtitle' => esc_html__('Choose a link type for the (item) detail page.', 'eventful'),
						'options'  => array(
							'popup' 	  => esc_html__('Popup (Pro)', 'eventful'),
							'single_page' => esc_html__('Single Page', 'eventful'),
							'none'        => esc_html__('None (no link action)', 'eventful'),
						),
						'default'  => 'single_page',
					),
					array(
						'id'         => 'eventful_link_target',
						'type'       => 'radio',
						'title'      => esc_html__('Target', 'eventful'),
						'subtitle'   => esc_html__('Set a target for the item link.', 'eventful'),
						'options'    => array(
							'_self'   => esc_html__('Current Tab', 'eventful'),
							'_blank'  => esc_html__('New Tab', 'eventful'),
							'_parent' => esc_html__('Parent', 'eventful'),
							'_top'    => esc_html__('Top', 'eventful'),
						),
						'default'    => '_self',
						'dependency' => array('eventful_page_link_type', '==', 'single_page'),
					),
					array(
						'id'      => 'eventful_link_rel',
						'type'    => 'checkbox',
						'title'   => esc_html__('Add rel="nofollow" to item links', 'eventful'),
						'default' => 'false',
						'dependency' => array('eventful_page_link_type', '==', 'single_page'),
					),
					array(
						'id'         => 'eventful_popup_type',
						'type'       => 'layout_preset',
						'title'      => __('Popup Type', 'eventful'),
						'class'      => 'content_template_style',
						'subtitle'   => __('Choose a popup type.', 'eventful'),
						'options'  => array(
							'single_popup' => array(
								'image'    => EVENTFUL_DIR_URL . 'src/Admin/Framework/assets/img/single_popup.svg',
								'text'     => __('Single Popup', 'eventful'),
								'option_demo_url' => EVENTFUL_DEMO_URL . 'event-details-in-popup/#single-popup',
								'pro_only' => true,
							),
							'multi_popup'  => array(
								'image'    => EVENTFUL_DIR_URL . 'src/Admin/Framework/assets/img/multi_popup.svg',
								'text'     => __('Multi Popup', 'eventful'),
								'option_demo_url' => EVENTFUL_DEMO_URL . 'event-details-in-popup/#multi-popup',
								'pro_only' => true,
							),
						),
						'default'    => 'single_popup',
					),
					array(
						'id'       => 'popup_post_content_sorter',
						'type'     => 'sortable',
						'title'    => esc_html__('Popup Fields', 'eventful'),
						'subtitle' => esc_html__('Show/Hide content fields in the popup. These fields are also sortable.', 'eventful'),
						'class'    => 'post_content_sorter_sortable',
						'default'  => array(
							'popup_show_post_thumb' => true,
							'popup_show_post_title' => true,
							'popup_show_post_meta' => true,
							'popup_show_post_content' => true,
							'popup_show_social_share' => true,
						),
						'fields'   => array(
							array(
								'id'         => 'popup_show_post_thumb',
								'type'       => 'switcher',
								'title'      => esc_html__('Image', 'eventful'),
								'text_on'    => esc_html__('Show', 'eventful'),
								'text_off'   => esc_html__('Hide', 'eventful'),
								'text_width' => 80,
								'class'    => 'switcher_pro_only',
							),
							array(
								'id'         => 'popup_show_post_title',
								'type'       => 'switcher',
								'title'      => esc_html__('Title', 'eventful'),
								'text_on'    => esc_html__('Show', 'eventful'),
								'text_off'   => esc_html__('Hide', 'eventful'),
								'text_width' => 80,
								'class'    => 'switcher_pro_only',
							),
							array(
								'id'         => 'popup_show_post_meta',
								'type'       => 'switcher',
								'title'      => esc_html__('Meta Data', 'eventful'),
								'text_on'    => esc_html__('Show', 'eventful'),
								'text_off'   => esc_html__('Hide', 'eventful'),
								'text_width' => 80,
								'class'    => 'switcher_pro_only',
							),
							array(
								'id'         => 'popup_show_post_content',
								'type'       => 'switcher',
								'title'      => esc_html__('Content', 'eventful'),
								'text_on'    => esc_html__('Show', 'eventful'),
								'text_off'   => esc_html__('Hide', 'eventful'),
								'text_width' => 80,
								'class'    => 'switcher_pro_only',
							),
							array(
								'id'         => 'popup_show_social_share',
								'type'       => 'switcher',
								'title'      => esc_html__('Social Share', 'eventful'),
								'text_on'    => esc_html__('Show', 'eventful'),
								'text_off'   => esc_html__('Hide', 'eventful'),
								'text_width' => 80,
								'class'    => 'switcher_pro_only',
							),
							array(
								'id'         => 'popup_show_custom_fields',
								'type'       => 'switcher',
								'title'      => esc_html__('Custom Fields', 'eventful'),
								'text_on'    => esc_html__('Show', 'eventful'),
								'text_off'   => esc_html__('Hide', 'eventful'),
								'text_width' => 80,
								'class'    => 'switcher_pro_only',
							),
						),
					),
					array(
						'id'       => 'popup_content_color',
						'type'     => 'color_group',
						'title'    => esc_html__('Content Color', 'eventful'),
						'subtitle' => esc_html__('Set the popup content color.', 'eventful'),
						'sanitize' => 'spf_eventful_sanitize_color_group_field',
						'class'    => 'eventful-pro-options',
						'options'  => array(
							'post-title'    => esc_html__('Post Title', 'eventful'),
							'post-meta'     => esc_html__('Post Meta', 'eventful'),
							'post-content'  => esc_html__('Post Content', 'eventful'),
							'custom-fields' => esc_html__('Custom Fields', 'eventful'),
						),
						'default'  => array(
							'post-title'    => '#111',
							'post-meta'     => '#888',
							'post-content'  => '#444',
							'custom-fields' => '#888',
						),
					),
					array(
						'id'       => 'popup_bg_color',
						'type'     => 'color',
						'class'    => 'eventful-pro-options',
						'title'    => esc_html__('Background Color', 'eventful'),
						'subtitle' => esc_html__('Change the popup background color.', 'eventful'),
						'default'  => '#fff',
					),
					array(
						'id'       => 'popup_overlay_color',
						'type'     => 'color',
						'class'    => 'eventful-pro-options',
						'title'    => esc_html__('Overlay Color', 'eventful'),
						'subtitle' => esc_html__('Change the popup overlay color.', 'eventful'),
						'default'  => 'rgba(11,11,11,0.8)',
					),
					array(
						'id'         => 'popup_close_button',
						'type'       => 'switcher',
						'title'      => esc_html__('Close Button', 'eventful'),
						'subtitle'   => esc_html__('Enable/Disable popup close button.', 'eventful'),
						'text_on'    => esc_html__('Enabled', 'eventful'),
						'text_off'   => esc_html__('Disabled', 'eventful'),
						'text_width' => 100,
						'default'    => true,
						'class'    => 'switcher_pro_only',
					),
					array(
						'id'       => 'popup_close_button_color',
						'type'     => 'color_group',
						'class'    => 'eventful-pro-options',
						'title'    => esc_html__('Close Button Color', 'eventful'),
						'subtitle' => esc_html__('Change the popup close button color.', 'eventful'),
						'sanitize' => 'spf_eventful_sanitize_color_group_field',
						'options'  => array(
							'color'       => esc_html__('Color', 'eventful'),
							'hover-color' => esc_html__('Hover Color', 'eventful'),
						),
						'default'  => array(
							'color'       => '#111',
							'hover-color' => '#111',
						),
					),
					array(
						'id'       => 'popup_nav_color',
						'type'     => 'color_group',
						'title'    => esc_html__('Navigation Color', 'eventful'),
						'subtitle' => esc_html__('Change the popup navigation color.', 'eventful'),
						'sanitize' => 'spf_eventful_sanitize_color_group_field',
						'class'    => 'eventful-pro-options',
						'options'  => array(
							'color'       => esc_html__('Color', 'eventful'),
							'hover-color' => esc_html__('Hover Color', 'eventful'),
							'bg'          => esc_html__('Background', 'eventful'),
							'hover-bg'    => esc_html__('Hover Background', 'eventful'),
						),
						'default'  => array(
							'color'       => '#aaa',
							'hover-color' => '#fff',
							'bg'          => 'rgba(0,0,0,0.5)',
							'hover-bg'    => 'rgba(0,0,0,0.5)',
						),
					),
					array(
						'id'       => 'eventful_popup_width',
						'type'     => 'spacing',
						'title'    => esc_html__('Popup Width', 'eventful'),
						'subtitle' => esc_html__('Set maximum popup width.', 'eventful'),
						'sanitize' => 'eventful_sanitize_number_array_field',
						'class'    => 'eventful-pro-options eventful-popup-size',
						'all'      => true,
						'only_pro' => true,
						'min'      => 0,
						'max'      => 3000,
						'all_icon' => '<i class="icofont-long-arrow-up"></i><i class="icofont-long-arrow-down"></i>',
						'units'    => array('px', '%'),
						'default'  => array(
							'all' => '1024',
						),
					),
					array(
						'id'       => 'eventful_popup_height',
						'type'     => 'spacing',
						'title'    => esc_html__('Popup Height', 'eventful'),
						'subtitle' => esc_html__('Set maximum popup height.', 'eventful'),
						'sanitize' => 'eventful_sanitize_number_array_field',
						'class'    => 'eventful-pro-options eventful-popup-size',
						'all'      => true,
						'only_pro' => true,
						'min'      => 0,
						'max'      => 3000,
						'all_icon' => '<i class="icofont-long-arrow-left"></i><i class="icofont-long-arrow-right"></i>',
						'units'    => array('vh', 'px', '%'),
						'default'  => array(
							'all' => '700',
						),
					),
				), // End of fields array.
			)
		); // Display settings section end.
	}
}
