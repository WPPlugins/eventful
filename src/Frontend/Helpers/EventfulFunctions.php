<?php

namespace ThemeAtelier\Eventful\Frontend\Helpers;

use TEC\Events_Pro\Custom_Tables\V1\Models\Series_Relationship;

/**
 * The file functions.
 *
 * @package Eventful
 * @subpackage Eventful/public/helper
 *
 * @since 2.0.0
 */

/**
 * Event views helper method.
 *
 * @since 2.0.0
 */
class EventfulFunctions
{
	/**
	 * Event title character limit.
	 *
	 * @param string  $eventful_title The post title.
	 * @param integer $limit_length The length for the title.
	 * @param string  $eventful_after_string The string after title.
	 * @return statement
	 */
	public static function event_title_limit($eventful_title, $limit_length, $eventful_after_string = '...')
	{
		return mb_strimwidth($eventful_title, 0, $limit_length, apply_filters('eventful_event_title_ellipsis', $eventful_after_string));
	}

	/**
	 * Tag name to full tag conversion.
	 *
	 * @param array $meta_tag Tag option.
	 * @return string
	 */
	public static function short_tag_to_html($meta_tag)
	{
		$exclude_tag_string = '';
		foreach ($meta_tag as $key => $value) {
			$exclude_tag_string .= '<' . $value . '>,';
		}
		return $exclude_tag_string;
	}

	/**
	 * Limit the the text.
	 *
	 * @param mixed  $text The text you want to limit.
	 * @param int    $limit The number of words to display.
	 * @param string $ellipsis The ellipsis at the end of the text.
	 * @return statement
	 */
	public static function eventful_limit_text($text, $limit, $ellipsis = '...')
	{
		$word_arr = explode(' ', $text);
		if (count($word_arr) > $limit) {
			$words = implode(' ', array_slice($word_arr, 0, $limit)) . $ellipsis;
			return $words;
		} else {
			return $text;
		}
	}

	/**
	 * Characters Limit of the text.
	 *
	 * @param mixed  $text The text you want to limit.
	 * @param int    $limit The number of words to display.
	 * @param string $ellipsis The ellipsis at the end of the text.
	 * @return statement
	 */
	public static function limit_content_chr($text, $limit, $ellipsis = '...')
	{
		$length = $limit;
		if (strlen($text) < $length + 10) {
			return $text; // don't cut if too short.
		}
		$visible = substr($text, 0, $length);
		return $visible . $ellipsis;
	}

	/**
	 * Allowed tags function of the Plugin.
	 *
	 * @since 2.0.0
	 * @return array allowed tags
	 */
	public static function allowed_tags()
	{
		$allowed_tags           = wp_kses_allowed_html('post');
		$allowed_tags['iframe'] = array(
			'src'             => array(),
			'height'          => array(),
			'width'           => array(),
			'frameborder'     => array(),
			'allowfullscreen' => array(),
			'title'           => array(),
			'alt'             => array(),
		);

		$allowed_tags['style'] = array();

		return $allowed_tags;
	}

	/**
	 * Content function.
	 *
	 * @param array  $options Read more options array.
	 * @param string $type Content type.
	 * @param  mixed  $event post.
	 * @return content
	 */
	public static function eventful_content($event_content_setting, $options, $type, $event)
	{
		$eventful_content_length_type      = isset($event_content_setting['eventful_content_length_type']) ? $event_content_setting['eventful_content_length_type'] : 'words';
		$event_content_length          = isset($event_content_setting['eventful_content_limit']) ? $event_content_setting['eventful_content_limit'] : '';
		$eventful_content_characters_limit = isset($event_content_setting['eventful_content_characters_limit']) ? $event_content_setting['eventful_content_characters_limit'] : '';

		$event_content_ellipsis        = isset($event_content_setting['post_content_ellipsis']) ? $event_content_setting['post_content_ellipsis'] : '';
		$eventful_strip_tags               = isset($event_content_setting['eventful_strip_tags']) ? $event_content_setting['eventful_strip_tags'] : '';
		$eventful_allow_tag_name           = isset($event_content_setting['eventful_allow_tag_name']) ? $event_content_setting['eventful_allow_tag_name'] : '';
		$allowed_tags                 = explode(',', $eventful_allow_tag_name);


		$is_page_content = false;
		$is_page_content = apply_filters('eventful_strip_shortcode_in_page_content', $is_page_content);

		global $wp_embed;
		if ('excerpt' === $type) {
			$eventful_post_content = get_the_excerpt($event);
		} elseif ('full_content' === $type) {


			if ($is_page_content) {
				$event_content = apply_filters('eventful_the_content', strip_shortcodes($event->post_content));
			} else {
				$event_content = apply_filters('eventful_the_content', $event->post_content);
			}
			if ('allow_some' === $eventful_strip_tags) {
				$eventful_post_content = strip_tags($event_content, self::short_tag_to_html($allowed_tags));
			} elseif ('strip_all' === $eventful_strip_tags) {
				$eventful_post_content = wp_strip_all_tags($event_content);
			} else {
				$eventful_post_content = $event_content;
			}
		} else {
			if ($is_page_content) {
				$event_content = apply_filters('eventful_the_content', strip_shortcodes($event->post_content));
			} else {
				$event_content = apply_filters('eventful_the_content', $event->post_content);
			}
			if ('characters' === $eventful_content_length_type) {
				$_trimmed_content = ('strip_all' === $eventful_strip_tags) ? wp_html_excerpt($event_content, $eventful_content_characters_limit, $event_content_ellipsis) : self::limit_content_chr($event_content, $eventful_content_characters_limit, $event_content_ellipsis);
			} else {
				$_trimmed_content = self::eventful_limit_text($event_content, $event_content_length, $event_content_ellipsis);
			}
			if ('allow_some' === $eventful_strip_tags) {
				$eventful_post_content = strip_tags($_trimmed_content, self::short_tag_to_html($allowed_tags));
			} elseif ('strip_all' === $eventful_strip_tags) {
				$eventful_post_content = wp_strip_all_tags($_trimmed_content);
			} else {
				$eventful_post_content = $_trimmed_content;
			}
			$eventful_post_content = force_balance_tags($eventful_post_content);
		}
		$eventful_post_content = do_shortcode($wp_embed->autoembed($eventful_post_content));
		return $eventful_post_content;
	}

	/**
	 * Thumb alter text
	 *
	 * @param integer $slide_id The slide/post ID.
	 *
	 * @return string
	 */
	public static function eventful_thumb_alter_text($slide_id)
	{
		$image_id = get_post_thumbnail_id($slide_id);
		$alt_text = get_post_meta($image_id, '_wp_attachment_image_alt', true);
		return $alt_text;
	}

	/**
	 * Modify query params
	 *
	 * @param  array  $query_args query_args.
	 * @param  string $keyword keyword.
	 * @param  int    $author_id author id.
	 * @param  array  $selected_term_list term_list.
	 * @param  array  $event_in post in.
	 * @param  string $lang current lang.
	 * @return array
	 */
	public static function modify_query_params($query_args, $keyword, $selected_term_list, $event_in = array(), $lang = '')
	{

		if (!empty($keyword)) {
			$query_args['s'] = $keyword;
		}
		if (!empty($lang)) {
			$query_args['lang'] = $lang;
		}

		$query_args['post__in'] = $event_in;
		if (!empty($order)) {
			$query_args['order'] = $order;
		}

		$tax_settings = array();
		$meta_settings = array();
		if (!empty($selected_term_list)) {
			if (count($selected_term_list) > 1) {
				$tax_settings['relation'] = 'AND';
				$meta_settings['relation'] = 'AND';
			}
			if (is_array($selected_term_list)) {
				foreach ($selected_term_list as $key => $tax_type) {
					$taxonomy = $tax_type['taxonomy'];
					$terms    = $tax_type['term_id'];
					if (strpos($terms, ',') !== false) {
						$terms = explode(',', $terms);
					}
					if (in_array($taxonomy, ['tribe_events_cat', 'post_tag'])) {


						if ($taxonomy && $terms) {
							$tax_settings[] = array(
								'taxonomy'         => $taxonomy,
								'field'            => 'term_id',
								'terms'            => $terms,
								'operator'         => 'IN',
								'include_children' => false,
							);
						}
					}
				}
				$query_args['tax_query'] = $tax_settings;
				$query_args['meta_query'] = $meta_settings;
			}
		}
		return $query_args;
	}

	/**
	 * Thumb Sized function
	 *
	 * @param array   $event_thumb_setting Thumbnails options array.
	 * @param integer $slide_id The slide/post ID.
	 * @param  bool    $is_attachment type attachment.
	 *
	 * @return string
	 */
	public static function eventful_sized_thumb($event_thumb_setting, $slide_id, $is_attachment = false)
	{
		$thumb_id                  = '';
		$image                     = '';
		$show_2x_image             = isset($event_thumb_setting['load_2x_image']) ? $event_thumb_setting['load_2x_image'] : false;
		$image_resize_2x_url       = '';
		if (has_post_thumbnail($slide_id)) {
			$thumb_id = get_post_thumbnail_id($slide_id);
		}

		$placeholder_img = EVENTFUL_DIR_URL . 'src/Frontend/assets/img/placeholder.png';
		$placeholder_img = apply_filters('eventful_no_thumb_placeholder', $placeholder_img);

		if (empty($thumb_id) && !empty($placeholder_img)) {
			$thumb_id = attachment_url_to_postid($placeholder_img);
		}
		if ($is_attachment) {
			$thumb_id = $slide_id;
		}
		if (!empty($thumb_id)) {
			$image_sizes       = isset($event_thumb_setting['eventful_thumb_sizes']) ? $event_thumb_setting['eventful_thumb_sizes'] : 'large';
			$event_image_width  = isset($event_thumb_setting['eventful_image_crop_size']['top']) ? $event_thumb_setting['eventful_image_crop_size']['top'] : '';
			$event_image_height = isset($event_thumb_setting['eventful_image_crop_size']['right']) ? $event_thumb_setting['eventful_image_crop_size']['right'] : '';
			$event_image_crop   = isset($event_thumb_setting['eventful_image_crop_size']['style']) ? $event_thumb_setting['eventful_image_crop_size']['style'] : '';
			$thumb_full_src    = wp_get_attachment_image_src($thumb_id, 'full');
			$thumb_full_src    = is_array($thumb_full_src) ? $thumb_full_src : array('', '', '');
			$image_src         = wp_get_attachment_image_src($thumb_id, $image_sizes);
			$image_src         = is_array($image_src) ? $image_src : array('', '', '');

			if (('custom' === $image_sizes) && (!empty($event_image_width) && $thumb_full_src[1] >= $event_image_width) && (!empty($event_image_height) && $thumb_full_src[2] >= $event_image_height)) {
				$hard_crop = 'Hard-crop' === $event_image_crop ? true : false;

				$image = self::eventful_resize($thumb_full_src[0], $event_image_width, $event_image_height, $hard_crop);
				if ($show_2x_image && ($thumb_full_src[1] >= ($event_image_width * 2)) && $thumb_full_src[2] >= ($event_image_height * 2)) {
					$image_resize_2x_url = self::eventful_resize($thumb_full_src[0], $event_image_width * 2, $event_image_height * 2, $hard_crop);
				} elseif ($show_2x_image && (($event_image_width * 2) === $thumb_full_src[1]) && ($event_image_height * 2) === $thumb_full_src[2]) {
					$image_resize_2x_url = $thumb_full_src[0];
				}
				$image_width  = $event_image_width;
				$image_height = $event_image_height;
			} else {
				$image        = !empty($image_src[0]) ? $image_src[0] : $placeholder_img;
				$image_width  = !empty($image_src[1]) ? $image_src[1] : 600;
				$image_height = !empty($image_src[2]) ? $image_src[2] : 450;
			}
		} else {
			$image        = $placeholder_img;
			$image_width  = 600;
			$image_height = 450;
		}
		$eventful_image_attr = array(
			'src'        => $image,
			'2x_src'     => $image_resize_2x_url,
			'width'      => $image_width,
			'height'     => $image_height,
		);

		return $eventful_image_attr;
	}

	/**
	 * Process all the event fildes.
	 *
	 * @param object $event The selected event.
	 * @param array  $event_fildes_fields The selected event fildes to show.
	 * @param string $fildes_separator The event fildes separator.
	 * @return void
	 */
	public static function eventful_get_event_fildes($event, $event_fildes_fields, $event_meta_separator)
	{
		$meta_wrapper_start_tag =  apply_filters('eventful_event_fildes_wrapper_start', '<span class="event_meta_wrapper">');
		$meta_wrapper_end_tag   = apply_filters('eventful_event_fildes_wrapper_end', '</span>');
		echo wp_kses_post($meta_wrapper_start_tag);
		$i = 0;
		foreach ($event_fildes_fields as $each_meta) {
			$selected_meta        = isset($each_meta['select_event_fildes']) ? $each_meta['select_event_fildes'] : '';
			$meta_venue_map_link        = isset($each_meta['meta_venue_map_link']) ? $each_meta['meta_venue_map_link'] : '';
			$venue_phone_icon        = isset($each_meta['venue_phone_icon']) ? $each_meta['venue_phone_icon'] : '';
			$meta_date_format     = isset($each_meta['event_meta_fildes_date_format']) ? $each_meta['event_meta_fildes_date_format'] : 'j F, Y';
			$event_date_style   = isset($each_meta['event_meta_fildes_date_type']) ? $each_meta['event_meta_fildes_date_type'] : 'start_date_time_with_end_date_time';
			$custom_date_format   = isset($each_meta['event_meta_fildes_custom_date_format']) ? $each_meta['event_meta_fildes_custom_date_format'] : 'j F, Y g:i A';

			$meta_icon      = !empty($each_meta['select_event_fildes_icon']) ? sprintf('<i class="' . $each_meta['select_event_fildes_icon'] . '"></i>') : '';
			$start_tag      =  	'<span class="event_meta_address">';
			$end_tag        = 	'</span>';
			$meta_tag_start = apply_filters('eventful_event_fildes_html_tag_start', $start_tag);
			$meta_tag_end   = apply_filters('eventful_event_fildes_html_tag_end', $end_tag);
			$allowed_html   = array(
				'a'    => array(
					'href'  => array(),
					'title' => array(),
				),
				'i'    => array(
					'class' => array(),
					'id'    => array(),
				),
				'span' => array(
					'class' => array(),
					'id'    => array(),
				),
				'div'  => array(
					'class' => array(),
					'id'    => array(),
				),
			);

			switch ($selected_meta) {
				case 'venue':
					if (0 < $i) {
						echo wp_kses_post($event_meta_separator);
					}
					$meta_venue_settings = isset($each_meta['meta_venue_settings']) ? $each_meta['meta_venue_settings'] : "";
					$google_map_link = tribe_get_map_link($event->ID); // Google Map Link

					if (tribe_get_venue($event->ID, true)) {
						if ($meta_venue_settings) {
							echo wp_kses_post($meta_tag_start);
							echo wp_kses($meta_icon, $allowed_html);
							$venue_name = '';
							$venue_address = '';
							$venue_city = '';
							$venue_state = '';
							$venue_country = '';
							$venue_zip = '';
							foreach ($meta_venue_settings as $venue_setting) {
								switch ($venue_setting) {

									case 'venue_name':
										$venue_name = tribe_get_venue($event->ID); // Venue name
										break;
									case 'address':
										$venue_address = tribe_get_address($event->ID); // Address
										break;
									case 'city':
										$venue_city = tribe_get_city($event->ID); // City
										break;
									case 'country':
										$venue_country = tribe_get_country($event->ID); // Country
										break;
									case 'state':
										$venue_state = tribe_get_stateprovince($event->ID); // State
										break;
									case 'postal_code':
										$venue_zip = tribe_get_zip($event->ID); // ZIP/Postal Code
										break;
									case 'phone':
										$phone = tribe_get_phone($event->ID, true);

										if ($phone) {
											echo '<span>' . esc_html($phone) . '</span>';
										}
										break;
								}
							}

							$venue_link = tribe_get_venue_link($event->ID);

							// Make venue name a clickable link
							if (!empty($venue_name) && !empty($venue_link)) {
								$venue_name = $venue_link;
							}

							$venue_details = trim(implode(', ', array_filter([$venue_name, $venue_address])));

							if (!empty($venue_details)) {
								if (!empty($google_map_link && $meta_venue_map_link)) {
									$venue_details .= '<a href="' . esc_url($google_map_link) . '" target="_blank" rel="nofollow noopener">' . __(' + Google Map', 'eventful') . '</a>';
								}
								echo wp_kses_post($venue_details);
							}

							echo wp_kses_post($meta_tag_end);
						}
					}
					break;
				case 'organizer':
					if (0 < $i) {
						echo wp_kses_post($event_meta_separator);
					}
					if (tribe_get_organizer($event->ID, true)) {
						echo wp_kses_post($meta_tag_start);
						echo wp_kses($meta_icon, $allowed_html);
?>
						<a href="<?php echo esc_url(tribe_get_organizer_website_url($event->ID)); ?>"><?php echo esc_html(tribe_get_organizer($event->ID, true));  ?></a>
					<?php
						echo wp_kses_post($meta_tag_end);
					}
					break;
				case 'price':
					if (tribe_get_cost($event->ID)) {
						echo wp_kses_post($meta_tag_start);
						echo wp_kses($meta_icon, $allowed_html);
					?>
						<span><?php echo esc_html(tribe_get_cost($event->ID, true)) ?></span>
					<?php
						echo wp_kses_post($meta_tag_end);
					}
					break;
				case 'event_time':
					if (0 < $i) {
						echo wp_kses_post($event_meta_separator);
					}
					echo wp_kses_post($meta_tag_start);
					if ('start_date' === $event_date_style) {
						if ('custom' === $meta_date_format) {
							$event_date = tribe_get_start_date($event->ID, false, $custom_date_format);
						} else {
							$event_date = tribe_get_start_date($event->ID, false, $meta_date_format);
						}
					} elseif ('end_date' === $event_date_style) {
						if ('custom' === $meta_date_format) {
							$event_date = tribe_get_end_date($event->ID, false, $custom_date_format);
						} else {
							$event_date = tribe_get_end_date($event->ID, false, $meta_date_format);
						}
					} else {
						if ('custom' === $meta_date_format) {
							$event_date = tribe_get_start_date($event->ID, true, $custom_date_format) . ' - ' . tribe_get_end_date($event->ID, true, $custom_date_format);
						} else {
							$event_date = tribe_get_start_date($event->ID, true, $meta_date_format) . ' - ' . tribe_get_end_date($event->ID, true, $meta_date_format);
						}
					}
					echo wp_kses($meta_icon, $allowed_html); ?>
					<time class="entry-date published updated"><?php echo wp_kses_post($event_date); ?></time>
		<?php
					echo wp_kses_post($meta_tag_end);
					break;
			}
			++$i;
		} // End Foreach.
		echo wp_kses_post($meta_wrapper_end_tag);
	}

	/**
	 * Maximum pages.
	 *
	 * @param int $total_post Number of total posts.
	 * @param int $event_per_page Events per page.
	 *
	 * @return void
	 */
	public static function eventful_max_pages($total_post, $event_per_page)
	{
		if (!$total_post) {
			return;
		}
		$max_num_pages = ceil($total_post / $event_per_page);
		return (int) $max_num_pages;
	}

	/**
	 * Event per page.
	 *
	 * @param int $limit Event Limit.
	 * @param int $event_per_page post per page.
	 * @param int $page paged number.
	 *
	 * @return int
	 */
	public static function eventful_post_per_page($limit, $event_per_page, $page)
	{
		$limit               = (empty($limit) || '-1' === $limit) ? 10000000 : $limit;
		$offset              = (int) $event_per_page * ($page - 1);
		$final_post_per_page = $event_per_page;
		if (intval($event_per_page) > $limit - $offset) {
			$final_post_per_page = $limit - $offset;
		}
		return $final_post_per_page;
	}

	/**
	 * Pagination last page post
	 *
	 * @param [type] $limit total post limit.
	 * @param [type] $event_per_page post per page.
	 * @param [type] $total_page last post page.
	 *
	 * @return int.
	 */
	public static function eventful_last_page_post($limit, $event_per_page, $total_page)
	{
		$limit              = (empty($limit) || '-1' === $limit) ? 10000000 : $limit;
		$offset             = $event_per_page * ($total_page - 1);
		$eventful_last_page_post = $limit - $offset;
		return $eventful_last_page_post;
	}

	/**
	 * Get view option from view ID
	 *
	 * @param string $eventful_gl_id ID of custom field.
	 *
	 * @return array
	 */
	public static function view_options($eventful_gl_id)
	{
		if (!$eventful_gl_id) {
			return;
		}
		$view_options = get_post_meta($eventful_gl_id, 'eventful_view_options', true);
		return $view_options;
	}

	/**
	 * Get value of a setting from global settings array
	 *
	 * @param string     $field        The full name of setting to get value.
	 * @param array      $array_to_get Array to get values of wanted setting.
	 * @param mixed|null $assign       The value to assign if setting is not found.
	 */
	public static function eventful_metabox_value($field, $array_to_get = null, $assign = null)
	{
		global $eventful_gl_id;
		if (empty($array_to_get)) {
			$array_to_get = self::view_options($eventful_gl_id);
		}
		return isset($array_to_get[$field]) ? $array_to_get[$field] : $assign;
	}

	/**
	 * Custom Template locator .
	 *
	 * @param  mixed $template_name template name .
	 * @param  mixed $template_path template path .
	 * @param  mixed $default_path default path .
	 * @return string
	 */
	public static function eventful_locate_template($template_name, $template_path = '', $default_path = '')
	{
		if (!$template_path) {
			$template_path = 'eventful/templates';
		}

		if (!$default_path) {
			$default_path = EVENTFUL_PATH . '/src/Frontend/templates/';
		}
		$template = locate_template(trailingslashit($template_path) . $template_name);
		// Get default template.
		if (!$template) {
			$template = $default_path . $template_name;
		}
		// Return what we found.
		return $template;
	}

	/**
	 * Eventful dashboard capability.
	 *
	 * @return string
	 */
	public static function eventful_dashboard_capability()
	{
		return apply_filters('eventful_dashboard_capability', 'manage_options');
	}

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
	public static function eventful_resize($url, $width = null, $height = null, $crop = null, $single = true, $upscale = false)
	{
		$eventful_resize = EventfulImageResizer::getInstance();
		return $eventful_resize->process($url, $width, $height, $crop, $single, $upscale);
	}

	public static function is_the_events_calendar_installed()
	{
		$file_path = 'the-events-calendar/the-events-calendar.php';
		$installed_plugins = get_plugins();

		return isset($installed_plugins[$file_path]);
	}

	public static function eventful_seo_schema_script($eventful_query)
	{
		$eventful_settings = get_option('eventful_settings');
		$seo_schema     = isset($eventful_settings['seo_schema']) ? $eventful_settings['seo_schema'] : true;
		$schema_events = []; // ← collect all event schema here

		foreach ($eventful_query as $key => $event) {
			// Collect event data
			$event_id       = $event->ID;
			$event_title    = get_the_title($event_id);
			$event_desc     = get_the_excerpt($event_id);
			$event_url      = get_permalink($event_id);
			$event_start    = tribe_get_start_date($event_id, true, 'Y-m-d H:i:s');
			$event_end      = tribe_get_end_date($event_id, true, 'Y-m-d H:i:s');
			$event_location = get_post_meta($event_id, '_EventVenueID', true);

			$venue_name     = $event_location ? get_the_title($event_location) : '';
			$venue_address  = $event_location ? get_post_meta($event_location, '_VenueAddress', true) : '';

			if ($seo_schema) {
				// Add event schema to collector array
				$schema_events[] = [
					'@type' => 'Event',
					'name'  => $event_title,
					'description' => $event_desc,
					'url'   => $event_url,
					'startDate' => $event_start,
					'endDate'   => $event_end,
					'location'  => [
						'@type'   => 'Place',
						'name'    => $venue_name,
						'address' => $venue_address
					]
				];
			}
		}

		// Only output schema if we have events
		if (!empty($schema_events) && $seo_schema) {
			$formatted_events = [];
			foreach ($schema_events as $event_schema) {
				$formatted_events[] = array_merge([
					'@context' => 'https://schema.org',
				], $event_schema);
			}

			echo '<script type="application/ld+json">'
				. wp_json_encode($formatted_events, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
				. '</script>';
		}
	}

	/**
	 * Show event thumb category.
	 *
	 * @param integer $event_id The event ID.
	 * @return statement.
	 */
	public static function eventful_thumb_meta(
		$event,
		$type, // 'taxonomy' or 'date'
		$position,
		$color,
		$bg_color,
		$taxonomy = '',
		$side = '',
		$background_color = '',
		$background_gradient_color = '',
		$background_gradient_direction = '',
		$gradient = false,
		$theme_style = '',
		$meta_alignment = '',
		$options = '',
	) {
		// Gradient styles
		$gradient_style = '';
		if ($gradient) {
			$gradient_style = '--gradient_bg_start: ' . esc_attr($background_color) . ';  --gradient_bg_end: ' . esc_attr($background_gradient_color) . '; --gradient_direction: ' . esc_attr($background_gradient_direction) . '; --meta_alignment: ' . esc_attr($meta_alignment) . ';';
		}

		// Base icon markup
		$icon = '';
		if ($type === 'taxonomy') {
			if ($taxonomy === 'tribe_events_cat') {
				$icon = '<i class="icofont-ui-folder"></i>';
			} else {
				$icon = '<i class="icofont-tags"></i>';
			}
		} elseif ($type === 'date') {
			$icon = '<i class="icofont-clock-time"></i>';
		}

		// ========== CONTENT GENERATION ==========
		$content = '';

		// ---- 1. TAXONOMY MODE ----
		if ($type === 'taxonomy' && !empty($taxonomy)) {

			$terms = get_the_terms($event->ID, $taxonomy);

			if (!empty($terms) && !is_wp_error($terms)) {
				$first = reset($terms);

				if ($first) {
					$content = '<a href="' . esc_url(get_tag_link($first->term_id)) . '"><li>' .
						$icon . esc_html($first->name) .
						'</li></a>';
				}
			}
		}

		// ---- 2. DATE MODE ----
		elseif ($type === 'date') {
			if ($theme_style === 'theme_three') {
				$event_date_style    = EventfulFunctions::eventful_metabox_value('event_thumb_meta_date_type', $options);
				$meta_date_format  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_date_format', $options);
				$custom_date_format  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_custom_date_format', $options);

				if ('start_date' === $event_date_style) {
					if ('custom' === $meta_date_format) {
						$event_date = tribe_get_start_date($event->ID, false, $custom_date_format);
					} else {
						$event_date = tribe_get_start_date($event->ID, false, $meta_date_format);
					}
				} elseif ('end_date' === $event_date_style) {
					if ('custom' === $meta_date_format) {
						$event_date = tribe_get_end_date($event->ID, false, $custom_date_format);
					} else {
						$event_date = tribe_get_end_date($event->ID, false, $meta_date_format);
					}
				} else {
					if ('custom' === $meta_date_format) {
						$event_date = tribe_get_start_date($event->ID, true, $custom_date_format) . ' - ' . tribe_get_end_date($event->ID, true, $custom_date_format);
					} else {
						$event_date = tribe_get_start_date($event->ID, true, $meta_date_format) . ' - ' . tribe_get_end_date($event->ID, true, $meta_date_format);
					}
				}

				$content = '<li>' . $icon . '
	            <span class="date">' . esc_html($event_date) . '</span></li>
	        ';
			} else {
				$day = tribe_get_start_date($event->ID, false, 'd');
				$month = tribe_get_start_date($event->ID, false, 'M');

				$content = '<li>
				<span class="day">' . esc_html($day) . '</span><br>
				<span class="month">' . esc_html($month) . '</span>
				</li>';
			}
		}

		// ========== OUTPUT WRAPPER ==========
		?>
		<div class="eventful__item--archive <?php echo esc_attr($position . ' ' . $side); ?>"
			style="--text_color: <?php echo esc_attr($color); ?>; 
                --bg_color: <?php echo esc_attr($bg_color); ?>;
                <?php echo wp_kses_post($gradient_style); ?>">
			<?php if (!empty($content)) : ?>
				<?php echo wp_kses_post($content); ?>
			<?php endif; ?>
		</div>
<?php
	}
}
