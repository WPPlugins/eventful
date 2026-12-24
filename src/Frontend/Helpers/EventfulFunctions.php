<?php

namespace ThemeAtelier\Eventful\Frontend\Helpers;


use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Events;
use TEC\Events_Pro\Custom_Tables\V1\Models\Series_Relationship;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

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
		$text  = self::eventful_clean_text($text);
		$limit = (int) $limit;

		if ($limit < 1 || '' === $text) {
			return $text;
		}

		$word_arr = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
		if (count($word_arr) > $limit) {
			return implode(' ', array_slice($word_arr, 0, $limit)) . $ellipsis;
		}

		return $text;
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
		$text  = self::eventful_clean_text($text);
		$limit = (int) $limit;

		if ($limit < 1 || '' === $text) {
			return $text;
		}

		// Multibyte-safe length so accented/non-latin characters count as one.
		if (function_exists('mb_strlen')) {
			if (mb_strlen($text) <= $limit) {
				return $text; // Already within the limit, nothing to trim.
			}
			$visible = mb_substr($text, 0, $limit);
		} else {
			if (strlen($text) <= $limit) {
				return $text;
			}
			$visible = substr($text, 0, $limit);
		}

		// Avoid cutting a word in half: step back to the last whole word when
		// the cut lands inside one (skip if the limit is shorter than a word).
		$last_space = function_exists('mb_strrpos') ? mb_strrpos($visible, ' ') : strrpos($visible, ' ');
		if (false !== $last_space && $last_space > 0) {
			$visible = function_exists('mb_substr') ? mb_substr($visible, 0, $last_space) : substr($visible, 0, $last_space);
		}

		return rtrim($visible) . $ellipsis;
	}

	/**
	 * Normalise raw post content into clean, visible plain text.
	 *
	 * Mirrors the core excerpt pipeline: drop shortcodes, strip the blocks that
	 * should not appear in a preview, render the remaining blocks, then remove
	 * every tag and HTML/block comment. This guarantees character/word limits
	 * are applied to real text and never to markup such as `<img class="align…`
	 * or `<!-- wp:tribe/event-… -->`.
	 *
	 * @param string $text Raw content.
	 * @return string Clean, single-spaced plain text.
	 */
	private static function eventful_clean_text($text)
	{
		if (!is_string($text) || '' === $text) {
			return '';
		}

		$text = strip_shortcodes($text);

		if (function_exists('excerpt_remove_footnotes')) {
			$text = excerpt_remove_footnotes($text);
		}
		if (function_exists('excerpt_remove_blocks')) {
			$text = excerpt_remove_blocks($text);
		}
		if (function_exists('do_blocks')) {
			$text = do_blocks($text);
		}

		// wp_strip_all_tags() also removes HTML comments (block delimiters).
		$text = wp_strip_all_tags($text, true);
		// Collapse any remaining runs of whitespace into single spaces.
		$text = preg_replace('/\s+/u', ' ', $text);

		return trim($text);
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
		$eventful_content_length      = isset($event_content_setting['eventful_content_length']) ? $event_content_setting['eventful_content_length'] : '';
		$template_content_length_limit      = isset($eventful_content_length['all']) ? $eventful_content_length['all'] : '20';
		$template_content_length_unit      = isset($eventful_content_length['unit']) ? $eventful_content_length['unit'] : 'words';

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
			if ($template_content_length_limit > 0) {
				if ('characters' === $template_content_length_unit) {
					$_trimmed_content = ('strip_all' === $eventful_strip_tags) ? wp_html_excerpt($event_content, $template_content_length_limit, $event_content_ellipsis) : self::limit_content_chr($event_content, $template_content_length_limit, $event_content_ellipsis);
				} else if ('words' === $template_content_length_unit) {
					$_trimmed_content = self::eventful_limit_text($event_content, $template_content_length_limit, $event_content_ellipsis);
				} else {
					$_trimmed_content = $event_content;
				}
			} else {
				$_trimmed_content = $event_content;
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
					if (in_array($taxonomy, [Ids::CATEGORY(), Ids::TAG()])) {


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
				$query_args['tax_query'] = $tax_settings; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering events by taxonomy is the core feature; the query is paginated.
				$query_args['meta_query'] = $meta_settings; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Event dates and options live in post meta; the query is paginated.
			}
		}
		return $query_args;
	}

	/**
	 * Run an ID-only post query and memoize the result for the current request.
	 *
	 * The live filter and the AJAX search endpoints re-run the *same* expensive
	 * query many times per request (once for the base set, then once per filter
	 * group and once per term to build the counts). Each of those queries carries
	 * the full `post__in` set plus the meta/tax joins, so re-running them is what
	 * turns a single keystroke into dozens of heavy database round trips.
	 *
	 * Results are keyed on the query arguments, so identical queries within the
	 * same request hit memory instead of MySQL. Nothing is cached across requests,
	 * so filter counts stay accurate the moment an event changes.
	 *
	 * @since 2.2.7
	 *
	 * @param array $args WP_Query/get_posts arguments.
	 * @return array List of post IDs.
	 */
	public static function eventful_get_ids($args)
	{
		static $ids_cache = array();

		$args                           = is_array($args) ? $args : array();
		$args['fields']                 = 'ids';
		$args['no_found_rows']          = true;
		$args['ignore_sticky_posts']    = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;

		$cache_key = md5(maybe_serialize($args));
		if (isset($ids_cache[$cache_key])) {
			return $ids_cache[$cache_key];
		}

		$ids                   = get_posts($args);
		$ids                   = is_array($ids) ? array_map('intval', $ids) : array();
		$ids_cache[$cache_key] = $ids;

		return $ids;
	}

	/**
	 * Count the events matching a query without loading them.
	 *
	 * `count( tribe_get_events( $args ) )` with `posts_per_page => -1` hydrates
	 * every matching event — post objects, post meta and term relationships — for
	 * the sole purpose of producing an integer. On a calendar with a few thousand
	 * events that is several megabytes and a fistful of slow queries per AJAX
	 * request. Asking only for IDs returns the same number at a fraction of the
	 * cost, and the result is memoized for the current request.
	 *
	 * @since 2.2.7
	 *
	 * @param array $args WP_Query/tribe_get_events arguments.
	 * @return int Number of matching events.
	 */
	public static function eventful_count_events($args)
	{
		static $count_cache = array();

		$args                           = is_array($args) ? $args : array();
		$args['fields']                 = 'ids';
		$args['no_found_rows']          = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;

		$cache_key = md5(maybe_serialize($args));
		if (isset($count_cache[$cache_key])) {
			return $count_cache[$cache_key];
		}

		$events                  = Events::query($args);
		$count                   = is_array($events) ? count($events) : 0;
		$count_cache[$cache_key] = $count;

		return $count;
	}

	/**
	 * Thumb Sized function
	 *
	 * @param array   $event_thumb_setting Thumbnails options array.
	 * @param integer $slide_id The slide/post ID.
	 *
	 * @return string
	 */
	public static function eventful_sized_thumb($event_thumb_setting, $slide_id, $layout)
	{
		$thumb_id                  = '';
		$image                     = '';
		$show_2x_image             = isset($event_thumb_setting['load_2x_image']) ? $event_thumb_setting['load_2x_image'] : false;
		$image_resize_2x_url       = '';
		if (has_post_thumbnail($slide_id)) {
			$thumb_id = get_post_thumbnail_id($slide_id);
		}

		// Events with no featured image render no <img> at all by default. The bundled
		// placeholder is 600x450 (4:3) and can never be resized to the configured crop —
		// the resizer rejects anything outside wp-content/uploads — so it rendered several
		// times taller than real thumbnails. In a carousel the .swiper-wrapper flex row is
		// sized by its tallest slide, so one placeholder inflated every slide and left a
		// large empty area under the normal cards.
		// Return a URL from this filter to restore a placeholder.
		$placeholder_img = '';
		if (apply_filters('eventful_show_no_thumb_placeholder', false)) {
			if (function_exists('wc_placeholder_img_src')) {
				$placeholder_img = wc_placeholder_img_src();
			} else {
				$placeholder_img = EVENTFUL_DIR_URL . 'src/Frontend/assets/img/placeholder.png';
			}
		}
		$placeholder_img = apply_filters('eventful_no_thumb_placeholder', $placeholder_img);

		if (empty($thumb_id) && !empty($placeholder_img)) {
			$thumb_id = attachment_url_to_postid($placeholder_img);
		}

		if ($layout === 'slider') {
			$image_sizes       = isset($event_thumb_setting['eventful_slider_thumb_sizes']) ? $event_thumb_setting['eventful_slider_thumb_sizes'] : 'large';
			$event_image_width  = isset($event_thumb_setting['eventful_slider_image_crop_size']['top']) ? $event_thumb_setting['eventful_slider_image_crop_size']['top'] : '';
			$event_image_height = isset($event_thumb_setting['eventful_slider_image_crop_size']['right']) ? $event_thumb_setting['eventful_slider_image_crop_size']['right'] : '';
			$event_image_crop   = isset($event_thumb_setting['eventful_slider_image_crop_size']['style']) ? $event_thumb_setting['eventful_slider_image_crop_size']['style'] : '';
		} else {
			$image_sizes       = isset($event_thumb_setting['eventful_thumb_sizes']) ? $event_thumb_setting['eventful_thumb_sizes'] : 'large';
			$event_image_width  = isset($event_thumb_setting['eventful_image_crop_size']['top']) ? $event_thumb_setting['eventful_image_crop_size']['top'] : '';
			$event_image_height = isset($event_thumb_setting['eventful_image_crop_size']['right']) ? $event_thumb_setting['eventful_image_crop_size']['right'] : '';
			$event_image_crop   = isset($event_thumb_setting['eventful_image_crop_size']['style']) ? $event_thumb_setting['eventful_image_crop_size']['style'] : '';
		}
		if (!empty($thumb_id)) {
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
			$image_width  = $event_image_width;
			$image_height = $event_image_height;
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
					$google_map_link = Events::map_link($event->ID); // Google Map Link

					if (Events::venue($event->ID, true)) {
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
										$venue_name = Events::venue($event->ID); // Venue name
										break;
									case 'address':
										$venue_address = Events::address($event->ID); // Address
										break;
									case 'city':
										$venue_city = Events::city($event->ID); // City
										break;
									case 'country':
										$venue_country = Events::country($event->ID); // Country
										break;
									case 'state':
										$venue_state = Events::state_province($event->ID); // State
										break;
									case 'postal_code':
										$venue_zip = Events::zip($event->ID); // ZIP/Postal Code
										break;
									case 'phone':
										$phone = Events::phone($event->ID, true);

										if ($phone) {
											echo '<span>' . esc_html($phone) . '</span>';
										}
										break;
								}
							}

							$venue_link = Events::venue_link($event->ID);

							// Make venue name a clickable link
							if (!empty($venue_name) && !empty($venue_link)) {
								$venue_name = $venue_link;
							}

							$venue_details = trim(implode(', ', array_filter([$venue_name, $venue_address, $venue_city, $venue_state, $venue_zip, $venue_country])));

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
					if (Events::organizer($event->ID, true)) {
						echo wp_kses_post($meta_tag_start);
						echo wp_kses($meta_icon, $allowed_html);
?>
						<a href="<?php echo esc_url(Events::organizer_website_url($event->ID)); ?>"><?php echo esc_html(Events::organizer($event->ID, true));  ?></a>
					<?php
						echo wp_kses_post($meta_tag_end);
					}
					break;
				case 'price':
					if (Events::cost($event->ID)) {
						echo wp_kses_post($meta_tag_start);
						echo wp_kses($meta_icon, $allowed_html);
					?>
						<span><?php echo esc_html(Events::cost($event->ID, true)) ?></span>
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
							$event_date = Events::start_date($event->ID, false, $custom_date_format);
						} else {
							$event_date = Events::start_date($event->ID, false, $meta_date_format);
						}
					} elseif ('end_date' === $event_date_style) {
						if ('custom' === $meta_date_format) {
							$event_date = Events::end_date($event->ID, false, $custom_date_format);
						} else {
							$event_date = Events::end_date($event->ID, false, $meta_date_format);
						}
					} else {
						if ('custom' === $meta_date_format) {
							$event_date = Events::start_date($event->ID, true, $custom_date_format) . ' - ' . Events::end_date($event->ID, true, $custom_date_format);
						} else {
							$event_date = Events::start_date($event->ID, true, $meta_date_format) . ' - ' . Events::end_date($event->ID, true, $meta_date_format);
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
	 * Reject an AJAX request that failed verification.
	 *
	 * @since 4.0.0
	 * @param string $message Reason to return to the caller.
	 * @return void
	 */
	public static function eventful_ajax_denied($message = '')
	{
		if ('' === $message) {
			$message = esc_html__('Your session has expired. Please reload the page and try again.', 'eventful');
		}

		wp_send_json_error(array('message' => $message), 403);
	}

	/**
	 * Verify the caller may manage Eventful views.
	 *
	 * The admin AJAX endpoints rebuild a layout from settings supplied in the
	 * request, so a valid nonce is not enough on its own. Call this straight after
	 * the nonce check in each of those handlers.
	 *
	 * @since 4.0.0
	 * @return void
	 */
	public static function eventful_verify_admin_capability()
	{
		if (! current_user_can(self::eventful_dashboard_capability())) {
			self::eventful_ajax_denied(esc_html__('You are not allowed to do this.', 'eventful'));
		}
	}

	/**
	 * Sanitize the selected filter term list sent with an AJAX request.
	 *
	 * The payload is an array of array( 'taxonomy' => string, 'term_id' => string|array ),
	 * and it feeds straight into the tax/meta query, so every leaf is sanitized here
	 * rather than relying on the query builder further down.
	 *
	 * @since 4.0.0
	 * @param mixed $raw Unslashed value straight off the request.
	 * @return array
	 */
	public static function eventful_sanitize_term_list($raw)
	{
		if (! is_array($raw)) {
			return array();
		}

		$clean = array();

		foreach ($raw as $key => $tax_type) {
			if (! is_array($tax_type) || ! isset($tax_type['taxonomy'], $tax_type['term_id'])) {
				continue;
			}

			// term_id arrives either as a comma separated string or as an array,
			// depending on the filter style; both shapes are kept intact.
			$term_id = is_array($tax_type['term_id'])
				? array_map('sanitize_text_field', $tax_type['term_id'])
				: sanitize_text_field($tax_type['term_id']);

			$clean[$key] = array(
				'taxonomy' => sanitize_text_field($tax_type['taxonomy']),
				'term_id'  => $term_id,
			);
		}

		return $clean;
	}

	/**
	 * Allowed HTML for the live filter bar markup.
	 *
	 * Shared by the template and by the AJAX response so both paths sanitize the
	 * same way. The AJAX path used to `echo $output` raw, which turned a filter
	 * label supplied in the request into stored/reflected HTML.
	 *
	 * @since 4.0.0
	 * @return array
	 */
	/**
	 * Read-more button text with the event title for screen readers: "Read More" on screen,
	 * "Read More about Global Trade Expo" to assistive tech (WCAG 2.4.4/2.4.9, and search
	 * engines that flag a page full of identical "Read More" links).
	 *
	 * @param string           $label The button label (already chosen from the settings).
	 * @param WP_Post|int|null $event The event.
	 * @return string Escaped HTML.
	 */
	public static function read_more_text($label, $event = null)
	{
		$html  = esc_html($label);
		$title = $event ? wp_strip_all_tags(get_the_title($event)) : '';
		if ('' !== $title) {
			/* translators: %s: event title. */
			$html .= '<span class="eventful-sr-only"> ' . esc_html(sprintf(__('about %s', 'eventful'), $title)) . '</span>';
		}
		return $html;
	}

	public static function eventful_filter_bar_allowed_tags()
	{
		return array(
			'form'   => array('class' => array(), 'style' => array(), 'data-taxonomy' => array()),
			'div'    => array('class' => array(), 'style' => array(), 'data-taxonomy' => array()),
			'i'      => array('class' => array()),
			'p'      => array('class' => array()),
			'label'  => array('class' => array(), 'for' => array()),
			'span'   => array('class' => array()),
			'select' => array('id' => array(), 'class' => array(), 'data-taxonomy' => array()),
			'option' => array('value' => array(), 'selected' => array(), 'data-taxonomy' => array()),
			'input'  => array(
				'id'            => array(),
				'class'         => array(),
				'type'          => array(),
				'name'          => array(),
				'value'         => array(),
				'checked'       => array(),
				'data-taxonomy' => array(),
			),
		);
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
		$resized         = $eventful_resize->process($url, $width, $height, $crop, $single, $upscale);

		// The resizer only works on files it can find under wp-content/uploads. Hosts that
		// rewrite attachment URLs to a CDN on the frontend (WordPress.com, Jetpack Site
		// Accelerator / Photon) fail that check, and the false return printed as src="".
		// Admin requests aren't rewritten, which is why the layout preview still worked.
		// Fall back to the original image so the thumbnail always renders.
		if (false === $resized && $single) {
			return $url;
		}
		return $resized;
	}

	public static function is_the_events_calendar_installed()
	{
		$file_path = 'the-events-calendar/the-events-calendar.php';
		$installed_plugins = get_plugins();

		return isset($installed_plugins[$file_path]);
	}
	/**
	 * Show event thumb category.
	 *
	 * @param integer $event_id The event ID.
	 * @return statement.
	 */
	public static function eventful_thumb_meta(
		$event,
		$type,
		$position,
		$taxonomy = '',
		$side = '',
		$background_color = '',
		$background_gradient_color = '',
		$background_gradient_direction = '',
		$gradient = false,
		$theme_style = '',
		$options = ''
	) {
		// Gradient styles
		$gradient_style = '';
		if ($gradient) {
			$gradient_style = '--gradient_bg_start: ' . esc_attr($background_color) . ';  --gradient_bg_end: ' . esc_attr($background_gradient_color) . '; --gradient_direction: ' . esc_attr($background_gradient_direction) . ';';
		}

		// Base icon markup
		$icon = '';
		if ($type === 'taxonomy') {
			if ($taxonomy === Ids::CATEGORY()) {
				$icon = '<i class="icofont-ui-folder"></i>';
			} else {
				$icon = '<i class="icofont-tags"></i>';
			}
		} elseif ($type === 'date') {
			$icon = '<i class="icofont-clock-time"></i>';
		} elseif ($type === 'venue') {
			$icon = '<i class="icofont-google-map"></i>';
		} elseif ($type === 'organizer') {
			$icon = '<i class="icofont-user-alt-3"></i>';
		} elseif ($type === 'social_media') {
			$icon = '<i class="icofont-ui-social-link"></i>';
		}

		// ========== CONTENT GENERATION ==========
		$content = '';

		// ---- 1. TAXONOMY MODE ----
		if ($type === 'taxonomy' && !empty($taxonomy)) {

			$terms = get_the_terms($event->ID, $taxonomy);

			if (!empty($terms) && !is_wp_error($terms)) {
				$first = reset($terms);

				if ($first) {
					$content = '<a href="' . esc_url(get_tag_link($first->term_id)) . '"><span class="meta_wrapper">' .
						$icon . esc_html($first->name) .
						'</span></a>';
				}
			}
		}

		// ---- 2. DATE MODE ----
		elseif ($type === 'date') {
			if ($theme_style === 'theme-two') {
				$event_date_style    = EventfulFunctions::eventful_metabox_value('event_thumb_meta_date_type', $options);
				$meta_date_format  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_date_format', $options);
				$custom_date_format  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_custom_date_format', $options);

				if ('start_date' === $event_date_style) {
					if ('custom' === $meta_date_format) {
						$event_date = Events::start_date($event->ID, false, $custom_date_format);
					} else {
						$event_date = Events::start_date($event->ID, false, $meta_date_format);
					}
				} elseif ('end_date' === $event_date_style) {
					if ('custom' === $meta_date_format) {
						$event_date = Events::end_date($event->ID, false, $custom_date_format);
					} else {
						$event_date = Events::end_date($event->ID, false, $meta_date_format);
					}
				} else {
					if ('custom' === $meta_date_format) {
						$event_date = self::thumb_date_range($event->ID, $custom_date_format);
					} else {
						$event_date = self::thumb_date_range($event->ID, $meta_date_format);
					}
				}

				$content = '<span class="meta_wrapper">' . $icon . '
	            <span class="date">' . esc_html($event_date) . '</span></span>
	        ';
			} else {
				$day = Events::start_date($event->ID, false, 'd');
				$month = Events::start_date($event->ID, false, 'M');

				$content = '<span class="meta_wrapper">
				<span class="day">' . esc_html($day) . '</span><br>
				<span class="month">' . esc_html($month) . '</span>
				</span>';
			}
		} elseif ($type === 'venue') {
			$venue_id   = Events::venue_id($event->ID);
			// Venue pages exist only with Events Calendar Pro; link only to a real page.
			$venue_url  = is_post_type_viewable(Ids::VENUE()) ? get_permalink($venue_id) : '';
			$venue_name = get_the_title($venue_id);
			$inner      = '<span class="meta_wrapper">' . $icon . '' . esc_html($venue_name) . '</span>';
			$content    = $venue_url ? '<a href="' . esc_url($venue_url) . '">' . $inner . '</a>' : $inner;
		} elseif ($type === 'organizer') {
			$organizer   = Events::organizer($event->ID, true);
			$organizer_web_url   = Events::organizer_website_url($event->ID);
			// No website: plain text instead of a link to the current page.
			$inner   = '<span class="meta_wrapper">' . $icon . '' . esc_html($organizer) . '</span>';
			$content = $organizer_web_url ? '<a href="' . esc_url($organizer_web_url) . '">' . $inner . '</a>' : $inner;
		} elseif ($type === 'social_media') {
			$content = '<div class="social_media_wrapper">
							<div class="meta_wrapper">' . $icon . '</div>
							<ul class="social_media">
								<li><a href="' . esc_url(self::share_url('facebook', $event)) . '" target="_blank" rel="nofollow noopener" title="' . esc_attr__('Facebook', 'eventful') . '" onclick="window.open(this.href, \'facebook-share\', \'width=450,height=300,left=\'+(screen.availWidth/2-225)+\',top=\'+(screen.availHeight/2-150)); return false;"> <i class="icofont-facebook"></i></a></li>
								<li> <a href="' . esc_url(self::share_url('twitter', $event)) . '" target="_blank" rel="nofollow noopener" title="' . esc_attr__('Twitter', 'eventful') . '" onclick="window.open(this.href, \'twitter-share\', \'width=450,height=300,left=\'+(screen.availWidth/2-225)+\',top=\'+(screen.availHeight/2-150)); return false;"> <i class="icofont-twitter"></i> </a></li>
								<li><a href="' . esc_url(self::share_url('linkedin', $event)) . '" target="_blank" rel="nofollow noopener" title="' . esc_attr__('LinkedIn', 'eventful') . '" onclick="window.open(this.href, \'linkedin-share\', \'width=550,height=400,left=\'+(screen.availWidth/2-275)+\',top=\'+(screen.availHeight/2-200)); return false;"><i class="icofont-linkedin"></i></a></li>
								<li><a href="' . esc_url(self::share_url('email', $event)) . '" title="' . esc_attr__('Email', 'eventful') . '"><i class="icofont-envelope"></i></a></li>
								<li><a href="' . esc_url(self::share_url('whatsapp', $event)) . '" target="_blank" rel="nofollow noopener" title="' . esc_attr__('WhatsApp', 'eventful') . '" onclick="window.open(this.href, \'whatsapp-share\', \'width=450,height=300,left=\'+(screen.availWidth/2-225)+\',top=\'+(screen.availHeight/2-150)); return false;"><i class="icofont-whatsapp"></i></a></li>
							</ul>
						</div>';
		}
		?>
		<div class="eventful__item__thumb_meta <?php echo esc_attr($position . ' ' . $side . ' ' . $type); ?>"
			style="<?php echo wp_kses_post($gradient_style); ?>">
			<?php if (!empty($content)) : ?>
				<?php echo wp_kses_post($content); ?>
			<?php endif; ?>
		</div>
<?php
	}

	public static function category($event, $all = false)
	{
		$terms = get_the_terms($event->ID, Ids::CATEGORY());

		if (!empty($terms) && !is_wp_error($terms)) {


			if ($all) {
				$term_links = [];

				foreach ($terms as $term) {
					$term_link = get_term_link($term);

					if (!is_wp_error($term_link)) {
						$term_links[] = '<a href="' . esc_url($term_link) . '">' . esc_html($term->name) . '</a>';
					}
				}

				echo wp_kses_post( implode( ', ', $term_links ) );
			} else {
				$first = reset($terms);

				if ($first) {
					echo '<a class="event_category" href="' . esc_url(get_tag_link($first->term_id)) . '">' . esc_html($first->name) . '</a>';
				}
			}
		}
	}
	public static function date($event)
	{
		$event_start_date = Events::start_date($event->ID, false, 'g:i a');
		$event_end_date = Events::end_date($event->ID, false, 'g:i a');
		echo '<span class="event_date"><i class="icofont-clock-time"></i>' . esc_html($event_start_date) . ' - ' . esc_html($event_end_date) . '</span>';
	}

	public static function eventful_tribe_tickets_buy_button($event_id, $echo = true)
	{
		// get an array for ticket and rsvp counts
		$types = Events::ticket_counts($event_id);
		// if no rsvp or tickets return
		if (! $types) {
			return null;
		}

		$html  = array();
		$parts = array();

		// If we have tickets or RSVP, but everything is Sold Out then display the Sold Out message
		foreach ($types as $type => $data) {
			if (! $data['count']) {
				continue;
			}



			if (! $data['available']) {
				$parts[$type . '-stock'] = '<span class="tribe-out-of-stock">' . esc_html_x('Sold out', 'list view stock sold out', 'eventful') . '</span>';

				// Only re-apply if we don't have a stock yet
				if (empty($html['stock'])) {
					$html['stock'] = $parts[$type . '-stock'];
				}
			} else {
				$stock = $data['stock'];

				if ($data['unlimited'] || ! $data['stock']) {
					// if unlimited tickets, tickets with no stock and rsvp, or no tickets and rsvp unlimited - hide the remaining count
					$stock = false;
				}

				$stock_html = '';

				if ($stock) {
					$threshold = Events::tickets_option('ticket-display-tickets-left-threshold', 0);

					/**
					 * Overwrites the threshold to display "# tickets left".
					 *
					 * @param int   $threshold Stock threshold to trigger display of "# tickets left"
					 * @param array $data      Ticket data.
					 * @param int   $event_id  Event ID.
					 *
					 * @since 4.10.1
					 */
					$threshold = absint(apply_filters('tribe_display_tickets_left_threshold', $threshold, $data, $event_id)); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invokes a core / third-party hook, or a public hook kept unchanged for backward compatibility.

					if (! $threshold || $stock <= $threshold) {

						$number = number_format_i18n($stock);
						if ('rsvp' === $type) {
							/* translators: %s: number of RSVP spots remaining. */
							$text = _n('%s spot left', '%s spots left', $stock, 'eventful');
						} else {
							/* translators: %s: number of tickets remaining. */
							$text = _n('%s ticket left', '(%s tickets left)', $stock, 'eventful');
						}

						$stock_html = '<span class="tribe-tickets-left">'
							. esc_html(sprintf($text, $number))
							. '</span>';
					}
				}


				$parts[$type . '-stock'] = $html['stock'] = $stock_html;

				if ('rsvp' === $type) {
					$button_label  = __('RSVP Now', 'eventful');
					$button_anchor = '#rsvp-now';
				} else {
					$button_label  = __('Buy Now', 'eventful');
					$button_anchor = '#tpp-buy-tickets';
				}

				$permalink    = get_the_permalink($event_id);
				$query_string = wp_parse_url($permalink, PHP_URL_QUERY);
				$query_params = empty($query_string) ? array() : (array) explode('&', $query_string);

				$html['link'] = '<a href="' . esc_url($permalink . $button_anchor) . '">' . $button_label . '</a>';
			}
		}

		/**
		 * Filter the ticket count and purchase button
		 *
		 * @since  4.5
		 *
		 * @param array $html     An array with the final HTML
		 * @param array $parts    An array with all the possible parts of the HTMl button
		 * @param array $types    Ticket and RSVP count array for event
		 * @param int   $event_id Post Event ID
		 */
		$html = apply_filters('tribe_tickets_buy_button', $html, $parts, $types, $event_id); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invokes a core / third-party hook, or a public hook kept unchanged for backward compatibility.
		$html = implode("\n", $html);

		if ($echo) {
			echo wp_kses_post( $html );
		}

		return $html;
	}

	/**
	 * Where an event stands right now, for the pre-made templates that show it.
	 *
	 * Compared on calendar days in the site's timezone, so an event at 9am
	 * tomorrow reads "Tomorrow" at 11pm tonight rather than "In 0 days".
	 *
	 * @param \WP_Post|int $event The event.
	 * @return array{key:string,label:string,days:int} `key` is one of ended, live,
	 *         today, tomorrow or upcoming; `days` counts the calendar days until
	 *         the start (0 for today, live and ended).
	 */
	public static function event_status($event)
	{
		$event_id = is_object($event) ? (int) $event->ID : (int) $event;
		$timezone = wp_timezone();
		$now      = new \DateTimeImmutable('now', $timezone);
		$start    = self::event_moment($event_id, 'Start', $timezone);
		$end      = self::event_moment($event_id, 'End', $timezone);
		$end      = $end ? $end : $start;

		$status = array('key' => 'upcoming', 'label' => '', 'days' => 0);

		if (!$start) {
			$status['label'] = esc_html__('Upcoming', 'eventful');
		} elseif ($end < $now) {
			$status['key']   = 'ended';
			$status['label'] = esc_html__('Ended', 'eventful');
		} elseif ($start <= $now) {
			$status['key']   = 'live';
			$status['label'] = esc_html__('Happening Now', 'eventful');
		} else {
			$days = (int) $now->setTime(0, 0)->diff($start->setTime(0, 0))->format('%a');
			$status['days'] = $days;
			if (0 === $days) {
				$status['key']   = 'today';
				$status['label'] = esc_html__('Today', 'eventful');
			} elseif (1 === $days) {
				$status['key']   = 'tomorrow';
				$status['label'] = esc_html__('Tomorrow', 'eventful');
			} else {
				/* translators: %d: number of days until the event starts. */
				$status['label'] = sprintf(esc_html(_n('In %d day', 'In %d days', $days, 'eventful')), $days);
			}
		}

		return apply_filters('eventful_event_status', $status, $event_id);
	}

	/**
	 * An event's start and end as Unix timestamps, for countdowns.
	 *
	 * @param \WP_Post|int $event The event.
	 * @return array{start:int,end:int} 0 when a date is missing; end falls back to start.
	 */
	public static function event_timestamps($event)
	{
		$event_id = is_object($event) ? (int) $event->ID : (int) $event;
		$timezone = wp_timezone();
		$start    = self::event_moment($event_id, 'Start', $timezone);
		$end      = self::event_moment($event_id, 'End', $timezone);
		$start_ts = $start ? $start->getTimestamp() : 0;
		$end_ts   = $end ? $end->getTimestamp() : $start_ts;
		return array('start' => $start_ts, 'end' => max($start_ts, $end_ts));
	}

	/**
	 * An event's start or end as a date in the given timezone.
	 *
	 * The Events Calendar stores both a UTC and a local copy; UTC is preferred
	 * because it is unambiguous, the local copy covers events saved without it.
	 *
	 * @param int           $event_id The event ID.
	 * @param string        $which    'Start' or 'End'.
	 * @param \DateTimeZone $timezone The timezone to return the date in.
	 * @return \DateTimeImmutable|null
	 */
	protected static function event_moment($event_id, $which, $timezone)
	{
		try {
			$utc = get_post_meta($event_id, 'Start' === $which ? Ids::META_START_UTC() : Ids::META_END_UTC(), true);
			if (!empty($utc)) {
				return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($timezone);
			}
			$local = get_post_meta($event_id, 'Start' === $which ? Ids::META_START() : Ids::META_END(), true);
			if (!empty($local)) {
				return new \DateTimeImmutable($local, $timezone);
			}
		} catch (\Exception $e) {
			return null;
		}
		return null;
	}

	public static function event_price_content($event_price, $event_id)
	{
		if (empty($event_price)) {
			return '';
		}

		$price_html  = '<span class="event_price">';
		$price_html .= '<span><i class="icofont-air-ticket"></i>' . esc_html($event_price) . '</span>';

		if (Events::supports('tickets')) {
			$price_html .= '<span class="ect-ticket-info">';
			$price_html .= EventfulFunctions::eventful_tribe_tickets_buy_button($event_id, false);
			$price_html .= '</span>';
		}

		$price_html .= '</span>';

		return $price_html;
	}

    /**
     * Venue line and map link for the pre-made templates.
     *
     * Pre-made templates used to print tribe_get_venue_details() (name plus the full
     * address) and always add "+ Google Map", ignoring the layout's Meta Fields → Venue
     * settings. They now follow the same settings as the custom templates: the venue
     * fields chosen there (venue name, address, city, state, country, postal code, phone)
     * and the "Show Map Link" switch (on unless it was saved as off, as its default is on).
     * A layout without a Venue meta field keeps the previous output.
     *
     * @param \WP_Post|object $event   The event.
     * @param array            $options The layout's view options.
     * @return array{details:string,map_link:string} details is HTML (the venue name is linked).
     */
    public static function premade_venue($event, $options)
    {
        $groups = isset($options['event_content_sorter']['eventful_event_meta']['eventful_event_fildes_group']) ? (array) $options['event_content_sorter']['eventful_event_meta']['eventful_event_fildes_group'] : array();
        $venue  = null;
        foreach ($groups as $group) {
            if (is_array($group) && isset($group['select_event_fildes']) && 'venue' === $group['select_event_fildes']) {
                $venue = $group;
                break;
            }
        }

        if (null === $venue || empty($venue['meta_venue_settings'])) {
            $details = Events::venue_details($event->ID);
            return array(
                'details'  => (is_array($details) && array_key_exists('linked_name', $details)) ? implode(',', $details) : '',
                'map_link' => (string) Events::map_link($event->ID),
            );
        }

        if (!Events::venue($event->ID, true)) {
            return array('details' => '', 'map_link' => '');
        }

        $parts = array();
        foreach ((array) $venue['meta_venue_settings'] as $setting) {
            switch ($setting) {
                case 'venue_name':
                    $link    = Events::venue_link($event->ID);
                    $parts[] = $link ? $link : esc_html(Events::venue($event->ID));
                    break;
                case 'address':
                    $parts[] = esc_html(Events::address($event->ID));
                    break;
                case 'city':
                    $parts[] = esc_html(Events::city($event->ID));
                    break;
                case 'state':
                    $parts[] = esc_html(Events::state_province($event->ID));
                    break;
                case 'country':
                    $parts[] = esc_html(Events::country($event->ID));
                    break;
                case 'postal_code':
                    $parts[] = esc_html(Events::zip($event->ID));
                    break;
                case 'phone':
                    $parts[] = esc_html(Events::phone($event->ID, true));
                    break;
            }
        }

        $show_map = array_key_exists('meta_venue_map_link', $venue) ? !empty($venue['meta_venue_map_link']) : true;

        return array(
            'details'  => implode(', ', array_filter(array_map('trim', $parts))),
            'map_link' => $show_map ? (string) Events::map_link($event->ID) : '',
        );
    }

	/**
	 * Share link for one service, with the event's URL and title encoded as query values (PLUGIN-ISSUES #24,
	 * 2026-11-30). The old links put the raw title into the URL and into window.open() strings, so a title with a
	 * space, "&", "#" or an apostrophe broke the link or the popup; VK opened an empty form and Digg had a stray "%".
	 * Returns an unescaped URL: escape it with esc_url() where it is printed.
	 */
	public static function share_url($service, $event)
	{
		$url   = rawurlencode((string) get_permalink($event));
		$title = rawurlencode(wp_strip_all_tags(html_entity_decode((string) get_the_title($event), ENT_QUOTES, 'UTF-8')));
		switch ($service) {
			case 'facebook':
				return 'https://www.facebook.com/sharer/sharer.php?u=' . $url;
			case 'twitter':
				return 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title;
			case 'linkedIn':
			case 'linkedin':
				return 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url;
			case 'pinterest':
				$image = (string) get_the_post_thumbnail_url($event, 'large');
				return 'https://pinterest.com/pin/create/button/?url=' . $url . '&description=' . $title . ('' !== $image ? '&media=' . rawurlencode($image) : '');
			case 'email':
				return 'mailto:?subject=' . $title . '&body=' . $url;
			case 'instagram':
				return 'https://instagram.com/?url=' . $url . '&text=' . $title;
			case 'whatsapp':
				return 'https://api.whatsapp.com/send?text=' . $title . '%20' . $url;
			case 'reddit':
				return 'https://reddit.com/submit?url=' . $url . '&title=' . $title;
			case 'tumblr':
				return 'https://www.tumblr.com/widgets/share/tool?canonicalUrl=' . $url . '&title=' . $title;
			case 'digg':
				return 'https://digg.com/submit?url=' . $url . '&title=' . $title;
			case 'vk':
				return 'https://vk.com/share.php?url=' . $url . '&title=' . $title;
			case 'xing':
				return 'https://www.xing.com/spi/shares/new?url=' . $url;
			case 'pocket':
				return 'https://getpocket.com/edit?url=' . $url;
		}
		return '';
	}

	/**
	 * A carousel's columns before Swiper starts (PLUGIN-ISSUES #25, 2026-11-30). Swiper sizes the slides only when
	 * its script runs; until then every slide is 100% wide, so a two- or three-column carousel first showed one big
	 * card and then jumped (a layout shift). This prints a small style block that gives the slides their real width,
	 * at the layout's own breakpoints, while the carousel is not yet .swiper-initialized. Standard one-row carousels
	 * only: ticker, center and multi-row ones lay out differently. Returns '' when it does not apply.
	 */
	public static function carousel_pre_size_style($element_id, $mode, $is_center, $rows, $cols, $breakpoints, $gap)
	{
		if ('standard' !== $mode || $is_center) {
			return '';
		}
		foreach ((array) $rows as $row) {
			if ((int) $row > 1) {
				return '';
			}
		}
		$gap = max(0, (int) $gap);
		$sel = '#' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $element_id) . ':not(.swiper-initialized)';
		$width = function ($n) use ($gap) {
			$n = max(1, min(8, (int) $n));
			return 'flex:0 0 calc((100% - ' . (($n - 1) * $gap) . 'px) / ' . $n . ')';
		};
		$css  = $sel . '{overflow:hidden}' . $sel . '>.swiper-wrapper{display:flex;gap:' . $gap . 'px}';
		$css .= $sel . '>.swiper-wrapper>.swiper-slide{' . $width($cols['mobile'] ?? 1) . ';width:auto;margin-right:0}';
		foreach (array('mobile_landscape', 'tablet', 'desktop', 'lg_desktop') as $key) {
			$min = (int) ($breakpoints[$key] ?? 0);
			if ($min > 0) {
				$css .= '@media (min-width:' . $min . 'px){' . $sel . '>.swiper-wrapper>.swiper-slide{' . $width($cols[$key] ?? 1) . '}}';
			}
		}
		return '<style id="eventful-pre-size-' . esc_attr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $element_id)) . '">' . $css . '</style>';
	}

	/**
	 * Start and end of an event for the date bar on the image (pre-made Template Two). A one-day event repeats only the
	 * end time, as The Events Calendar does ("December 1 @ 6:30 pm - 9:30 pm"); a one-day all-day event shows its date
	 * once. Before, both ends carried the full date and the bar broke onto two lines on most cards (2026-11-30).
	 *
	 * @param int    $event_id    Event ID.
	 * @param string $date_format Date format, as for tribe_get_start_date().
	 * @return string
	 */
	public static function thumb_date_range($event_id, $date_format)
	{
		$start    = Events::start_date($event_id, true, $date_format);
		$same_day = Events::start_date($event_id, false, 'Y-m-d') === Events::end_date($event_id, false, 'Y-m-d');
		if ($same_day && Events::is_all_day($event_id)) {
			return $start;
		}
		if ($same_day) {
			return $start . ' - ' . Events::end_date($event_id, false, Events::time_format());
		}
		return $start . ' - ' . Events::end_date($event_id, true, $date_format);
	}
}
