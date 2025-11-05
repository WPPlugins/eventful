<?php

namespace ThemeAtelier\Eventful\Helpers;

use ThemeAtelier\Eventful\Helpers\EventfulFunctions;
use ThemeAtelier\Eventful\Helpers\EventfulQueryInside;

/**
 * The file of query insides.
 *
 * @package Eventful
 * @subpackage Eventful/public
 *
 * @since 2.0.0
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
	die;
}
/**
 * Event all html method.
 *
 * @since 2.0.0
 */
class EventfulLoopHtml
{
	/**
	 * Event title html.
	 *
	 * @param string $layout layout preset.
	 * @return void
	 */
	public static function eventful_event_title($sorter, $layout, $options, $event)
	{
		$event_title_setting     = EventfulFunctions::eventful_metabox_value('eventful_event_title', $sorter);
		$show_event_title     = EventfulFunctions::eventful_metabox_value('show_event_title', $event_title_setting);
		$eventful_page_link_type = EventfulFunctions::eventful_metabox_value('eventful_page_link_type', $options);
		$eventful_link_rel       = EventfulFunctions::eventful_metabox_value('eventful_link_rel', $options);
		$eventful_link_rel_text  = '1' === $eventful_link_rel ? "rel='nofollow'" : '';
		$eventful_link_target 	 = EventfulFunctions::eventful_metabox_value('eventful_link_target', $options);

		$eventful_event_title = get_the_title($event->ID);

		if ($show_event_title && !empty($eventful_event_title)) {
			// Event Title Settings.
			$event_title_tag    = EventfulFunctions::eventful_metabox_value('event_title_tag', $event_title_setting, 'h2');
			$event_title_limit = EventfulFunctions::eventful_metabox_value('event_title_limit', $event_title_setting);
			if ($event_title_limit) {
				$event_title_length     = EventfulFunctions::eventful_metabox_value('eventful_title_length', $event_title_setting);
				$eventful_event_title    = EventfulFunctions::event_title_limit($eventful_event_title, $event_title_length);
			}

			$allowed_html_tags = array(
				'em'     => array(),
				'strong' => array(),
				'sup'    => array(),
				'i'      => array(),
				'small'  => array(),
				'del'    => array(),
				'ins'    => array(),
				'span'   => array(
					'style' => array(),
					'class' => array(),
				),
			);
			ob_start();
			include EventfulFunctions::eventful_locate_template('item/title.php');
			$title = apply_filters('eventful_item_title', ob_get_clean());
			echo wp_kses_post($title);
		}
	}

	/**
	 * Show Event Content html.
	 *
	 * @param array $options options.
	 * @return void
	 */
	public static function eventful_content_html($sorter, $options, $event)
	{
		$event_content_setting     = EventfulFunctions::eventful_metabox_value('eventful_event_content', $sorter);
		$show_event_content     = EventfulFunctions::eventful_metabox_value('show_event_content', $event_content_setting);

		$show_read_more                = EventfulFunctions::eventful_metabox_value('show_read_more', $event_content_setting);
		$eventful_content_type              = EventfulFunctions::eventful_metabox_value('post_content_type', $event_content_setting);

		if ($show_event_content || $show_read_more) {
			ob_start();
			include EventfulFunctions::eventful_locate_template('item/content.php');
			$description = apply_filters('eventful_item_description', ob_get_clean());
			echo wp_kses_post($description);
		}
	}

	/**
	 * Read more function
	 *
	 * @param array $content_type The content type.
	 * @param array $options The parent of this field.
	 */
	public static function eventful_readmore($event_content_setting, $options, $content_type, $event)
	{
		$eventful_event_content = isset($event_content_setting['eventful_event_content']) ? $event_content_setting['eventful_event_content'] : '';
		$show_read_more = isset($eventful_event_content['show_read_more']) ? $eventful_event_content['show_read_more'] : '';

		if (!$show_read_more || 'full_content' === $content_type) {
			return '';
		}
		$read_more_type     = isset($eventful_event_content['read_more_type']) ? $eventful_event_content['read_more_type'] : '';
		$eventful_read_label     = isset($eventful_event_content['eventful_read_label']) ? $eventful_event_content['eventful_read_label'] : '';
		$eventful_page_link_type = EventfulFunctions::eventful_metabox_value('eventful_page_link_type', $options);
		$eventful_link_rel       = EventfulFunctions::eventful_metabox_value('eventful_link_rel', $options);
		$eventful_link_rel_text  = '';
		if ($eventful_link_rel) {
			$eventful_link_rel_text = "rel='nofollow'";
		}
		$readmore_target = EventfulFunctions::eventful_metabox_value('eventful_link_target', $options);

		ob_start();
		include EventfulFunctions::eventful_locate_template('item/read-more.php');
		$read_more_button = apply_filters('eventful_read_more_btn', ob_get_clean(), $link = get_permalink($event));
		echo wp_kses_post($read_more_button);
	}

	/**
	 * Event thumb HTML.
	 *
	 * @param int   $scode_id Shortcode ID.
	 * @param int   $slide_id The slide/post ID.
	 * @param array $options The slide/post ID.
	 * @return void
	 */
	public static function eventful_event_thumb_html($sorter, $scode_id, $event, $options, $layout)
	{
		$_event_thumb_setting = EventfulFunctions::eventful_metabox_value('eventful_event_thumb', $sorter);
		$eventful_page_link_type  = EventfulFunctions::eventful_metabox_value('eventful_page_link_type', $options);
		$eventful_link_rel        = EventfulFunctions::eventful_metabox_value('eventful_link_rel', $sorter);
		$eventful_post_type       = 'tribe_events';

		$is_attachment       = false;
		if ('attachment' === $eventful_post_type) {
			$is_attachment = true;
		}
		$eventful_link_rel_text    = '1' === $eventful_link_rel ? "rel='nofollow'" : '';
		$eventful_link_target      = EventfulFunctions::eventful_metabox_value('eventful_link_target', $options);
		if (EventfulFunctions::eventful_metabox_value('event_thumb_show', $_event_thumb_setting)) {
			$eventful_image_attr  = EventfulFunctions::eventful_sized_thumb($_event_thumb_setting, $event->ID, $is_attachment);

			$thumb_url       = $eventful_image_attr['src'];

			$retina_img_src  = $eventful_image_attr['2x_src'];
			$retina_img_attr = '';
			if (!empty($retina_img_src)) {
				$retina_img_attr = 'srcset="' . esc_attr($thumb_url) . ', ' . esc_attr($retina_img_src) . ' 2x"';
			}

			$alter_text       = EventfulFunctions::eventful_thumb_alter_text($event->ID);
			if (!empty($thumb_url)) {
				ob_start();
				include EventfulFunctions::eventful_locate_template('item/thumbnail.php');
				$item_thumb = apply_filters('eventful_item_thumbnail', ob_get_clean());
				echo $item_thumb; // phpcs:ignore
			}
		}
	}

	/**
	 * Event Social Html
	 *
	 * @param array  $field_id event content option array.
	 * @param array  $options options.
	 * @param object $event event.
	 * @return void
	 */
	public static function eventful_social_share_html($sorter, $options, $event)
	{
		$eventful_event_social_share   = EventfulFunctions::eventful_metabox_value('eventful_event_social_share', $sorter);
		$social_share_media   = EventfulFunctions::eventful_metabox_value('social_sharing_media', $eventful_event_social_share);
		$social_icon_shape    = EventfulFunctions::eventful_metabox_value('social_icon_shape', $eventful_event_social_share);
		if ($social_share_media) {
			ob_start();
			include EventfulFunctions::eventful_locate_template('item/social-share.php');
			$social_share = apply_filters('eventful_item_social_share', ob_get_clean());
			echo wp_kses_post($social_share);
		}
	}

	/**
	 * Event fildes HTML
	 *
	 * @return void
	 */
	public static function eventful_event_meta_html($sorter, $options, $event)
	{
		$eventful_event_meta 	= EventfulFunctions::eventful_metabox_value('eventful_event_meta', $sorter);
		$event_fildes_fields 	= EventfulFunctions::eventful_metabox_value('eventful_event_fildes_group', $eventful_event_meta);
		$show_event_fildes   	= EventfulFunctions::eventful_metabox_value('show_event_fildes', $eventful_event_meta);
		$event_meta_separator  = EventfulFunctions::eventful_metabox_value('event_meta_separator', $eventful_event_meta);

		if ($event_fildes_fields && $show_event_fildes) {
			ob_start();
			include EventfulFunctions::eventful_locate_template('item/event-meta.php');
			$item_meta = apply_filters('eventful_item_meta', ob_get_clean());
			echo wp_kses_post($item_meta);
		}
	}

	/**
	 * Event content with thumb.
	 *
	 * @param string $layout Layout preset.
	 * @param int    $scode_id The Shortcode ID.
	 * @param object $event The Event object.
	 * @return void
	 */
	public static function eventful_post_content_with_thumb($sorter, $layout, $scode_id, $event, $options)
	{

		if ($sorter) {
			foreach ($sorter as $style_key => $style_value) {
				switch ($style_key) {
					case 'eventful_event_thumb':
						self::eventful_event_thumb_html($sorter, $scode_id, $event, $options, $layout);
						break;
					case 'eventful_event_title':
						self::eventful_event_title($sorter, $layout, $options, $event);
						break;
					case 'eventful_event_content':
						self::eventful_content_html($sorter, $options, $event);
						break;
					case 'eventful_event_meta':
						self::eventful_event_meta_html($sorter, $options, $event);
						break;
					case 'eventful_event_social_share':
						self::eventful_social_share_html($sorter, $options, $event);
						break;
				}
			}
		}
	}

	/**
	 * Event content without thumb.
	 *
	 * @param string $layout Layout preset.
	 * @param object $event visitor number.
	 * @param array  $options Shortcode options.
	 * @return void
	 */
	public static function eventful_post_content_without_thumb($sorter, $layout, $scode_id, $event, $options)
	{
		if ($sorter) {
			foreach ($sorter as $style_key => $style_value) {
				switch ($style_key) {
					case 'eventful_event_title':
						self::eventful_event_title($sorter, $layout, $options, $event);
						break;
					case 'eventful_event_content':
						self::eventful_content_html($sorter, $options, $event);
						break;
					case 'eventful_event_meta':
						self::eventful_event_meta_html($sorter, $options, $event);
						break;
					case 'eventful_event_social_share':
						self::eventful_social_share_html($sorter, $options, $event);
						break;
				}
			}
		}
	}

	/**
	 * HTML classes for Event.
	 *
	 * @return string
	 */
	public static function eventful_alt_post_class($options, $layout_preset)
	{
		if ('carousel_layout' === $layout_preset || 'grid_layout' === $layout_preset) {
			$eventful_alt_post_class = 'eventful__item';
		} else {
			$eventful_alt_post_class = 'eventful__item';
		}
		return apply_filters('post_post_class_name', $eventful_alt_post_class);
	}

	/**
	 * Pagination function
	 *
	 * @param object $loop Query array.
	 * @param array  $layout layout.
	 * @param array  $views_id id.
	 * @param array  $paged paged.
	 * @param array  $on_screen screen type.
	 */
	public static function eventful_pagination_bar($events_found, $options, $layout, $views_id, $paged = null, $on_screen = null)
	{
		$event_offset   = isset($options['eventful_event_offset']) ? $options['eventful_event_offset'] : 0;
		$events_found   = (int) $events_found - (int) $event_offset;
		$event_limit    = isset($options['eventful_event_limit']) ? $options['eventful_event_limit'] : 100000;
		$event_limit    = ($event_limit > 0 && $events_found > $event_limit) ? $event_limit : $events_found;
		$event_per_page = isset($options['post_per_page']) ? $options['post_per_page'] : 12;
		$event_per_page = ($event_per_page > $event_limit) ? $event_limit : $event_per_page;

		$layout_preset = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		// Event display settings.
		if ('filter_layout' === $layout_preset) {
			$pagination_type = isset($options['filter_pagination_type']) ? $options['filter_pagination_type'] : '';
		} else {
			$pagination_type = isset($options['event_pagination_type']) ? $options['event_pagination_type'] : 'ajax_load_more';
			if ('on_mobile' === $on_screen) {
				$pagination_type = isset($options['event_pagination_type_mobile']) ? $options['event_pagination_type_mobile'] : 'infinite_scroll';
			}
		}
		$event_limit = (int) $event_limit;
		if ($event_limit < 1) {
			$pages = 0;
		} else {
			$pages = EventfulFunctions::eventful_max_pages($event_limit, $event_per_page);
		}
		$big = 999999999; // need an unlikely integer.
		if ($pages > 1) {
			$page_current     = max(1, get_query_var('paged'));
			$filter_url_value = isset($_SERVER['QUERY_STRING']) ? wp_unslash($_SERVER['QUERY_STRING']) : ''; //phpcs:ignore
			if (!empty($filter_url_value)) {
				$shortcode_id = isset($_GET['efp']) ? wp_unslash(sanitize_text_field($_GET['efp'])) : ''; //phpcs:ignore
				if ($shortcode_id == $views_id) {
					$eventful_page = isset($_GET['eventful_page']) ? wp_unslash(sanitize_text_field($_GET['eventful_page'])) : ''; //phpcs:ignore
					if (!empty($eventful_page)) {
						$page_current = $eventful_page;
					}
				}
			}

			$page_links = paginate_links(
				array(
					'base'      => str_replace($big, '%#%', esc_url(get_pagenum_link($big))),
					'format'    => '?paged=%#%',
					'current'   => $page_current,
					'total'     => $pages,
					'show_all'  => true,
					'prev_next' => false,
					'type'      => 'array',
					'prev_text' => '<i class="icofont-rounded-left"></i>',
					'next_text' => '<i class="icofont-rounded-right"></i>',
				)
			);
			$html       = '';
			$p_num      = 1;
			foreach ($page_links as $link) {
				$class = 'page-numbers ';
				if (strpos($link, 'current') !== false) {
					$class .= 'active';
				}
				if (strpos($link, 'next') !== false) {
					$data_page = 'data-page="next"';
					$class    .= 'eventful_next ';
				} elseif (strpos($link, 'prev') !== false) {
					$data_page = 'data-page="prev"';
					$class    .= 'eventful_prev active';
				} else {
					$data_page = 'data-page="' . $p_num . '"';
				}
				$link  = preg_replace('/<span[^>]*>/', '<a href="#" class="' . $class . '" ' . $data_page . '>', $link);
				$link  = preg_replace('/<a [^>]*>/', '<a href="#" class="' . $class . '" ' . $data_page . '>', $link);
				$link  = str_replace('</span>', '</a>', $link);
				$html .= $link;
				$p_num++;
			}
			echo wp_kses_post($html); //phpcs:ignore
		}
	}

	/**
	 * Section title
	 *
	 * @param int $eventful_id Shortcode id.
	 * @return void
	 */

	public static function eventful_section_title($options, $section_title_text, $show_section_title)
	{
		if ($show_section_title) {
			$section_title_text = apply_filters('eventful_section_title_text', $section_title_text);
			ob_start();
			do_action('eventful_before_section_title');
			include EventfulFunctions::eventful_locate_template('section-title.php');
			do_action('eventful_after_section_title');
			$section_title = apply_filters('eventful_filter_section_title', ob_get_clean());
			echo wp_kses_post($section_title);
		}
	}

	/**
	 * Preloader
	 *
	 * @param bool $preloader show preloader.
	 * @return void
	 */
	public static function eventful_preloader($preloader)
	{
		if ($preloader) {
			ob_start();
			include EventfulFunctions::eventful_locate_template('preloader.php');
			$preloader = apply_filters('eventful_preloader', ob_get_clean());
			echo wp_kses_post($preloader);
		}
	}

	/**
	 * Get all query posts.
	 *
	 * @param array $options Views options.
	 * @param array $layout Layout preset.
	 * @param object $eventful_query post query.
	 * @param int   $view_id Shortcode ID.
	 * @return void
	 */
	public static function eventful_get_posts($options, $layout, $sorter, $eventful_query, $view_id)
	{
		$eventful_count = 1;
		foreach ($eventful_query as $key => $event) {
			self::eventful_post_loop($options, $layout, $sorter, $eventful_count, $view_id, $event);
			$eventful_count++;

			// Collect event data
			$event_id       = $event->ID;
			$event_title    = get_the_title($event_id);
			$event_desc     = get_the_excerpt($event_id);
			$event_url      = get_permalink($event_id);
			$event_start    = get_post_meta($event_id, '_EventStartDate', true);
			$event_end      = get_post_meta($event_id, '_EventEndDate', true);
			$event_location = get_post_meta($event_id, '_EventVenueID', true);

			$venue_name     = $event_location ? get_the_title($event_location) : '';
			$venue_address  = $event_location ? get_post_meta($event_location, '_VenueAddress', true) : '';

			// Build schema array
			$event_schema = [
				'@context' => 'https://schema.org',
				'@type'    => 'Event',
				'name'     => $event_title,
				'description' => $event_desc,
				'url'      => $event_url,
				'startDate' => $event_start,
				'endDate'   => $event_end,
				'location'  => [
					'@type'  => 'Place',
					'name'   => $venue_name,
					'address' => $venue_address
				],
			];

			// Output JSON-LD schema
			echo '<script type="application/ld+json">' . wp_json_encode($event_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
		}
	}

	/**
	 * Event responsive columns class.
	 *
	 * @param string $layout Layout preset.
	 * @param string $columns Columns number.
	 * @return string
	 */
	public static function eventful_post_responsive_columns($layout, $columns)
	{
		$column_lg_desktop = !empty($columns['lg_desktop']) ? $columns['lg_desktop'] : '3';
		$column_desktop = !empty($columns['desktop']) ? $columns['desktop'] : '3';
		$column_tablet = !empty($columns['tablet']) ? $columns['tablet'] : '2';
		$column_mobile_landscape = !empty($columns['mobile_landscape']) ? $columns['mobile_landscape'] : '1';
		$column_mobile = !empty($columns['mobile']) ? $columns['mobile'] : '1';

		$eventful_post_columns = '';
		if ('carousel_layout' === $layout) {
			$eventful_post_columns .= 'swiper-slide swiper-lazy eventful__carousel_item';
		} else {
			$eventful_post_columns .= " ta-col-xs-$column_mobile ta-col-sm-$column_mobile_landscape ta-col-md-$column_tablet ta-col-lg-$column_desktop ta-col-xl-$column_lg_desktop";
		}
		return $eventful_post_columns;
	}

	/**
	 * Event Loop.
	 *
	 * @param array  $options Views options.
	 * @param string $layout Layout preset.
	 * @param int    $scode_id Shortcode ID.
	 * @return void
	 */
	public static function eventful_post_loop($options, $layout, $sorter, $eventful_count, $scode_id, $event)
	{
		$number_of_columns = EventfulFunctions::eventful_metabox_value('eventful_number_of_columns', $options);
		$content_template_style         = EventfulFunctions::eventful_metabox_value('content_template_style', $options);
		$_event_thumb_setting = EventfulFunctions::eventful_metabox_value('eventful_event_thumb', $sorter);
		$event_thumb_zoom        = isset($_event_thumb_setting['event_thumb_zoom']) ? $_event_thumb_setting['event_thumb_zoom'] : 'none';
		$event_thumb_gray_scale        = isset($_event_thumb_setting['event_thumb_gray_scale']) ? $_event_thumb_setting['event_thumb_gray_scale'] : 'none';

		// Items main class
		$item_wrapper_class = "eventful__item eventful-item-{$event->ID}";
		$is_featured = get_post_meta($event->ID, '_tribe_featured', true);
		if ($is_featured) {
			$item_wrapper_class .= " eventful_featured";
		}
		if ($event_thumb_zoom != "none") {
			$item_wrapper_class .= " {$event_thumb_zoom}";
		}
		if ($event_thumb_gray_scale != "none") {
			$item_wrapper_class .= " {$event_thumb_gray_scale}";
		}

		if (('carousel_layout' === $layout || 'grid_layout' === $layout)) {
			echo '<div class="' . esc_attr(self::eventful_post_responsive_columns($layout, $number_of_columns)) . '">';
			if ('default' === $content_template_style) {
				echo '<div class="' . esc_attr($item_wrapper_class) . '" data-id="' . esc_attr($event->ID) . '">';
				self::eventful_post_content_with_thumb($sorter, $layout, $scode_id, $event, $options);
				echo '</div>';
			}
			echo '</div>';
		}
	}

	/**
	 * EFP shortcode markup wrapper classes.
	 *
	 * @param string $layout_preset The selected layout name.
	 * @param int    $shortcode_id The shortcode ID.
	 *
	 */
	public static function eventful_wrapper_classes($options, $layout_preset, $eventful_gl_id, $item_same_height_class = '')
	{
		$wrapper_class = "ta-eventful-section ta-container eventful-wrapper-{$eventful_gl_id}";
		switch ($layout_preset) {
			case 'carousel_layout':
				$wrapper_class .= " eventful__carousel_wrapper{$item_same_height_class}";
				break;
			case 'grid_layout':
				$wrapper_class .= $item_same_height_class;
				break;
		}
		echo esc_attr($wrapper_class);
	}

	/**
	 * Shortcode Wrapper data attributes.
	 *
	 * @param int    $shortcode_id The shortcode ID.
	 * @return void
	 */
	public static function wrapper_data($pagination_type, $pagination_type_mobile, $shortcode_id)
	{
		$wrapper_data = '';
		if ($pagination_type) {
			$wrapper_data .= " data-pagination={$pagination_type}";
		}
		if ($pagination_type_mobile) {
			$wrapper_data .= " data-pagination_mobile={$pagination_type_mobile}";
		}
		if ($shortcode_id) {
			$wrapper_data .= " data-sid={$shortcode_id}";
		}
		echo esc_html($wrapper_data);
	}
	/**
	 * Full html show.
	 *
	 * @param array  $options all options.
	 * @param array  $layout show layout.
	 * @param array  $eventful_gl_id Shortcode ID.
	 * @param array  $section_title section title.
	 * @param object $query layout query.
	 */
	public static function eventful_html_show($options, $layout, $eventful_gl_id, $section_title = '', $query = array())
	{
		$layout_preset        = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : 'carousel_layout';
		$eventful_settings         = get_option('eventful_settings');
		$event_content_sorter  = isset($options['event_content_sorter']) ? $options['event_content_sorter'] : '';
		$show_section_title   = isset($options['section_title']) ? $options['section_title'] : false;
		$margin_between_event  = isset($options['margin_between_event']['all']) ? $options['margin_between_event']['all'] : '';
		$show_preloader       = isset($options['show_preloader']) ? $options['show_preloader'] : 0;

		$item_same_height_class = isset($options['item_same_height']) && $options['item_same_height'] ? ' eventful_same_height ' : '';

		if (is_object($query) && !empty($query)) {
			$query_args       = array();
			$eventful_query        = $query;
			$events_found = $eventful_query->post_count;
		} else {
			$query_args       = EventfulQueryInside::get_filtered_content($options, $eventful_gl_id, $layout_preset);
			$eventful_query        = tribe_get_events($query_args);
			$query_args['posts_per_page'] = -1;
			$events_found = count(tribe_get_events($query_args));
		}
		// Pagination.
		$show_pagination = isset($options['show_post_pagination']) ? $options['show_post_pagination'] : true;
		if ('filter_layout' === $layout_preset) {
			$pagination_type        = isset($options['filter_pagination_type']) ? $options['filter_pagination_type'] : '';
			$pagination_type_mobile = isset($options['filter_pagination_type']) ? $options['filter_pagination_type'] : '';
		} else {
			$pagination_type        = isset($options['event_pagination_type']) ? $options['event_pagination_type'] : 'ajax_load_more';
			$pagination_type_mobile = isset($options['event_pagination_type_mobile']) ? $options['event_pagination_type_mobile'] : 'infinite_scroll';
		}
		$accordion_mode  = isset($options['accordion_mode']) ? $options['accordion_mode'] : '';
		$advanced_filter = isset($options['eventful_advanced_filter']) ? $options['eventful_advanced_filter'] : false;
		// Enqueue Settings.
		$swiper_js   = isset($eventful_settings['eventful_swiper_js']) ? $eventful_settings['eventful_swiper_js'] : true;

		$eventful_icofont_css = isset($eventful_settings['eventful_icofont_css']) ? $eventful_settings['eventful_icofont_css'] : true;
		if ($eventful_icofont_css) {
			wp_enqueue_style('eventful-icofont');
		}
		wp_enqueue_style('eventful-grid');
		wp_enqueue_style('eventful-style');

		$custom_css      = '';
		$setting_options = get_option('eventful_settings');
		$eventful_custom_css  = isset($setting_options['eventful_custom_css']) ? $setting_options['eventful_custom_css'] : '';

		// Make sure you pull the layout options for the current shortcode:
		$test_layout_options = get_post_meta($eventful_gl_id, 'eventful_view_options', true);

		global $eventful_google_fonts;
		if (! isset($eventful_google_fonts)) {
			$eventful_google_fonts = array();
		}

		$section_title_typography = isset($test_layout_options['section_title_typography']) ? $test_layout_options['section_title_typography'] : array();
		$event_title_typography   = isset($test_layout_options['event_title_typography']) ? $test_layout_options['event_title_typography'] : array();
		$event_content_typography = isset($test_layout_options['event_content_typography']) ? $test_layout_options['event_content_typography'] : array();
		$read_more_typography     = isset($test_layout_options['read_more_typography']) ? $test_layout_options['read_more_typography'] : array();

		$eventful_typography = array(
			$section_title_typography,
			$event_title_typography,
			$event_content_typography,
			$read_more_typography,
		);

		foreach ($eventful_typography as $font) {
			if (isset($font['font-family'], $font['type']) && 'google' === $font['type'] && ! empty($font['font-family'])) {
				$family  = str_replace(' ', '+', $font['font-family']);
				$variant = ! empty($font['font-weight']) ? ':' . $font['font-weight'] : '';
				$eventful_google_fonts[] = $family . $variant;
			}
		}

		if (!empty($eventful_custom_css)) {
			$custom_css .= $eventful_custom_css;
		}
		// Add dynamic style.
		wp_add_inline_style('eventful-style', $custom_css);

		wp_enqueue_script('eventful-script');
		$eventful_custom_js = isset($eventful_settings['eventful_custom_js']) ? $eventful_settings['eventful_custom_js'] : '';
		if (!empty($eventful_custom_js)) {
			wp_add_inline_script('eventful-script', $eventful_custom_js);
		}
		$ta_eventful_lang = '';
		if (function_exists('pll_current_language')) {
			$ta_eventful_lang = pll_current_language();
		}

		$margin_between_event      = isset($options['margin_between_event']['all']) ? (int) $options['margin_between_event']['all'] : 20;
		$margin_between_event_half = $margin_between_event / 2;

		$eventful_background_overlay       = EventfulFunctions::eventful_metabox_value('eventful_background_overlay', $options);
		$event_inner_padding       = EventfulFunctions::eventful_metabox_value('eventful_event_inner_padding', $options);
		$event_inner_padding_top = isset($event_inner_padding['top']) ? $event_inner_padding['top'] : '0';
		$event_inner_padding_right = isset($event_inner_padding['right']) ? $event_inner_padding['right'] : '0';
		$event_inner_padding_bottom = isset($event_inner_padding['bottom']) ? $event_inner_padding['bottom'] : '0';
		$event_inner_padding_left = isset($event_inner_padding['left']) ? $event_inner_padding['left'] : '0';

		$event_inner_padding = "{$event_inner_padding_top}px {$event_inner_padding_right}px {$event_inner_padding_bottom}px {$event_inner_padding_left}px";

		$content_template_style         = EventfulFunctions::eventful_metabox_value('content_template_style', $options);
		$eventful_event_background         = isset($options['eventful_event_background']) ? $options['eventful_event_background'] : 'transparent';
		$eventful_event_background_color         = isset($eventful_event_background['color']) ? $eventful_event_background['color'] : 'transparent';
		$eventful_event_background_hover_color         = isset($eventful_event_background['hover_color']) ? $eventful_event_background['hover_color'] : 'transparent';
		$eventful_featured_event_background         = isset($options['eventful_featured_event_background']) ? $options['eventful_featured_event_background'] : '';
		$eventful_featured_event_background_color = !empty($eventful_featured_event_background['color']) ? $eventful_featured_event_background['color'] : $eventful_event_background_color;
		$eventful_featured_event_background_hover_color = !empty($eventful_featured_event_background['hover_color']) ? $eventful_featured_event_background['hover_color'] : $eventful_event_background_hover_color;
		$show_eventful_event_box_shadow = EventfulFunctions::eventful_metabox_value('show_eventful_event_box_shadow', $options, false);
		$eventful_event_box_shadow_property = '';
		if ($show_eventful_event_box_shadow) {
			$eventful_event_box_shadow = EventfulFunctions::eventful_metabox_value(
				'eventful_event_box_shadow',
				$options,
				array(
					'horizontal' => '0',
					'vertical'   => '2',
					'blur'       => '8',
					'spread'     => '-2',
					'color'      => 'rgb(187, 187, 187)',
				)
			);
			$box_shadow_h             = EventfulFunctions::eventful_metabox_value('horizontal', $eventful_event_box_shadow);
			$box_shadow_v             = EventfulFunctions::eventful_metabox_value('vertical', $eventful_event_box_shadow);
			$box_shadow_blur          = EventfulFunctions::eventful_metabox_value('blur', $eventful_event_box_shadow);
			$box_shadow_spread        = EventfulFunctions::eventful_metabox_value('spread', $eventful_event_box_shadow);
			$box_shadow_color         = EventfulFunctions::eventful_metabox_value('color', $eventful_event_box_shadow);
			$box_shadow_style         = 'outset' === $eventful_event_box_shadow['style'] ? '' : $eventful_event_box_shadow['style'];
			$box_shadow_margin_top    = 'inset' === $box_shadow_style ? '0' : ($box_shadow_spread - $box_shadow_v + 0.5 * $box_shadow_blur);
			$box_shadow_margin_right  = 'inset' === $box_shadow_style ? '0' : ($box_shadow_spread + $box_shadow_h + 0.5 * $box_shadow_blur);
			$box_shadow_margin_bottom = 'inset' === $box_shadow_style ? '0' : ($box_shadow_spread + $box_shadow_v + 0.5 * $box_shadow_blur);
			$box_shadow_margin_left   = 'inset' === $box_shadow_style ? '0' : ($box_shadow_spread - $box_shadow_h + 0.5 * $box_shadow_blur);

			$event_item_box_shadow = "{$box_shadow_h}px {$box_shadow_v}px {$box_shadow_blur}px {$box_shadow_spread}px {$box_shadow_color} {$box_shadow_style}";
			$event_item_box_margin = "{$box_shadow_margin_top}px {$box_shadow_margin_right}px {$box_shadow_margin_bottom}px {$box_shadow_margin_left}px";
			$eventful_event_box_shadow_property = "--eventful_box_shadow: $event_item_box_shadow; --eventful_box_margin: $event_item_box_margin;";
		}
		$_eventful_event_border_radius         = EventfulFunctions::eventful_metabox_value(
			'eventful_event_border_radius',
			$options,
			array(
				'all' => '0',
			)
		);
		$eventful_event_border_radius_unit     = EventfulFunctions::eventful_metabox_value('unit', $_eventful_event_border_radius);
		$eventful_event_border_radius_length   = EventfulFunctions::eventful_metabox_value('all', $_eventful_event_border_radius);
		$eventful_event_border_radius = $eventful_event_border_radius_length > 0 ? $eventful_event_border_radius_length . $eventful_event_border_radius_unit : '0';

		$eventful_event_border     = EventfulFunctions::eventful_metabox_value(
			'eventful_event_border',
			$options,
			array(
				'all' => '0',
				'style' => 'solid',
				'color' => 'transparent',
			)
		);
		$all     = EventfulFunctions::eventful_metabox_value('all', $eventful_event_border);
		$style   = EventfulFunctions::eventful_metabox_value('style', $eventful_event_border);
		$color   = EventfulFunctions::eventful_metabox_value('color', $eventful_event_border);
		$eventful_event_border = "{$all}px {$style} {$color}";
		$item_style_var = "--eventful_event_border: $eventful_event_border;--eventful_event_border_radius: $eventful_event_border_radius;--event_inner_padding: $event_inner_padding;$eventful_event_box_shadow_property";

		$item_style_var .= "--eventful_event_background_color: $eventful_event_background_color;--eventful_event_background_hover_color: $eventful_event_background_hover_color;--eventful_featured_event_background_color: $eventful_featured_event_background_color;--eventful_featured_event_background_hover_color: $eventful_featured_event_background_hover_color;--margin_between_event: {$margin_between_event}px;--margin_between_event_half: {$margin_between_event_half}px;";

		if ('carousel_layout' === $layout_preset) {
			include EventfulFunctions::eventful_locate_template('carousel.php');
		} elseif ('grid_layout' === $layout_preset) {
			include EventfulFunctions::eventful_locate_template('grid.php');
		}
	}
}
