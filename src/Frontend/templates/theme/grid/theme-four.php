<?php

use ThemeAtelier\EventfulCore\Ids;

use ThemeAtelier\EventfulCore\Events;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template files are included from inside a method, so these variables are local, not globals. Their names are part of the theme-override contract.

/**
 * Theme Four — Ticket
 *
 * An admission-ticket card: the image carries a live status pill (Happening Now,
 * Today, In 3 days, Ended) and the category; the body lists when and where; a
 * perforated tear-off stub holds the date, the price and the call to action.
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/theme/grid/theme-four.php
 *
 * @link       https://themeatelier.net/
 * @since      2.5.0
 * @version    2.5.0
 *
 * @package    eventful
 * @subpackage eventful/Frontend/templates
 */

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

$g_option = get_option('eventful_settings');
$pre_made_theme_color_scheme = isset($g_option['pre_made_theme_color_scheme']) ? $g_option['pre_made_theme_color_scheme'] : array();
$featured = isset($pre_made_theme_color_scheme['featured']) ? $pre_made_theme_color_scheme['featured'] : '#222222';
$non_featured = isset($pre_made_theme_color_scheme['non_featured']) ? $pre_made_theme_color_scheme['non_featured'] : '#222222';

$event_thumb_meta_color = isset($options['event_thumb_meta_color']) ? $options['event_thumb_meta_color'] : array();
$featured = !empty($event_thumb_meta_color['featured']) ? $event_thumb_meta_color['featured'] : $featured;
$non_featured = !empty($event_thumb_meta_color['non_featured']) ? $event_thumb_meta_color['non_featured'] : $non_featured;
$content_alignment = isset($options['content_alignment']) ? $options['content_alignment'] : 'left';

$event_title = get_the_title($event->ID);
$thumb_id = get_post_thumbnail_id($event->ID);
if (function_exists('wc_placeholder_img_src')) {
    $placeholder_img = wc_placeholder_img_src();
} else {
    $placeholder_img = EVENTFUL_DIR_URL . 'src/Frontend/assets/img/placeholder.png';
}
$placeholder_img = apply_filters('eventful_no_thumb_placeholder', $placeholder_img);
if (empty($thumb_id) && !empty($placeholder_img)) {
    $thumb_id = attachment_url_to_postid($placeholder_img);
}
if ($layout === 'slider') {
    $image_sizes = isset($options['slider_thumbnail_size']) ? $options['slider_thumbnail_size'] : 'full';
    $event_image_width  = isset($options['slider_thumbnail_custom_size']['top']) ? $options['slider_thumbnail_custom_size']['top'] : '';
    $event_image_height = isset($options['slider_thumbnail_custom_size']['right']) ? $options['slider_thumbnail_custom_size']['right'] : '';
    $event_image_crop   = isset($options['slider_thumbnail_custom_size']['style']) ? $options['slider_thumbnail_custom_size']['style'] : '';
} else {
    $image_sizes = isset($options['thumbnail_size']) ? $options['thumbnail_size'] : 'custom';
    $event_image_width  = isset($options['thumbnail_custom_size']['top']) ? $options['thumbnail_custom_size']['top'] : '';
    $event_image_height = isset($options['thumbnail_custom_size']['right']) ? $options['thumbnail_custom_size']['right'] : '';
    $event_image_crop   = isset($options['thumbnail_custom_size']['style']) ? $options['thumbnail_custom_size']['style'] : '';
}
$thumbnail_load_2x = isset($options['thumbnail_load_2x']) ? $options['thumbnail_load_2x'] : '';
$image_resize_2x_url       = '';
$hard_crop = 'Hard-crop' === $event_image_crop ? true : false;
if (!empty($thumb_id)) {
    $thumb_full_src    = wp_get_attachment_image_src($thumb_id, 'full');
    $thumb_full_src    = is_array($thumb_full_src) ? $thumb_full_src : array('', '', '');
    $image_src         = wp_get_attachment_image_src($thumb_id, $image_sizes);
    $image_src         = is_array($image_src) ? $image_src : array('', '', '');

    if (('custom' === $image_sizes) && (!empty($event_image_width) && $thumb_full_src[1] >= $event_image_width) && (!empty($event_image_height) && $thumb_full_src[2] >= $event_image_height)) {

        $image = EventfulFunctions::eventful_resize($thumb_full_src[0], $event_image_width, $event_image_height, $hard_crop);
        if ($thumbnail_load_2x && ($thumb_full_src[1] >= ($event_image_width * 2)) && $thumb_full_src[2] >= ($event_image_height * 2)) {
            $image_resize_2x_url = EventfulFunctions::eventful_resize($thumb_full_src[0], $event_image_width * 2, $event_image_height * 2, $hard_crop);
        } elseif ($thumbnail_load_2x && (($event_image_width * 2) === $thumb_full_src[1]) && ($event_image_height * 2) === $thumb_full_src[2]) {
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

$event_price_display = isset($options['event_price_display']) ? $options['event_price_display'] : true;
$event_read_more_button_label = isset($options['event_read_more_button_label']) ? $options['event_read_more_button_label'] : '';

$template_content_type = isset($options['template_content_type']) ? $options['template_content_type'] : 'words';
$event_content_ellipsis        = ' [...]';
$is_page_content = false;
$is_page_content = apply_filters('eventful_strip_shortcode_in_page_content', $is_page_content);
if ('excerpt' === $template_content_type) {
    $eventful_post_content = get_the_excerpt($event);
} else {
    if ($is_page_content) {
        $event_content = apply_filters('eventful_the_content', strip_shortcodes($event->post_content));
    } else {
        $event_content = apply_filters('eventful_the_content', $event->post_content);
    }
    if ('full_content' === $template_content_type) {
        $eventful_post_content = $event_content;
    } else {
        $_trimmed_content = EventfulFunctions::eventful_limit_text($event_content, 30, $event_content_ellipsis);
        $eventful_post_content = force_balance_tags($_trimmed_content);
    }
}

$event_link = get_the_permalink($event->ID);
$event_price = Events::cost($event->ID, true);

$eventful_page_link_type = !empty($options['eventful_page_link_type']) ? $options['eventful_page_link_type'] : 'single_page';
if ($eventful_page_link_type === 'popup') {
    $link_attr = 'class="popup-modal"';
} elseif ($eventful_page_link_type === 'none') {
    $link_attr = '';
} else {
    $link_attr = 'href="' . esc_url($event_link) . '"';
}

// When: one line, shaped by the kind of event.
$time_format = get_option('time_format', 'g:i a');
if (Events::is_multiday($event->ID)) {
    $event_when = Events::start_date($event->ID, false, 'D, M j') . ' – ' . Events::end_date($event->ID, false, 'D, M j');
} elseif (Events::is_all_day($event->ID)) {
    $event_when = Events::start_date($event->ID, false, 'D, M j') . ' · ' . esc_html__('All day', 'eventful');
} else {
    $event_when = Events::start_date($event->ID, false, 'D, M j') . ' · ' . Events::start_date($event->ID, false, $time_format) . ' – ' . Events::end_date($event->ID, false, $time_format);
}

// Where: "Online" for virtual events, otherwise the venue and its city.
$is_virtual_event = Events::supports('is_truthy') && Events::is_truthy(get_post_meta($event->ID, Ids::META_IS_VIRTUAL(), true));
$venue_id   = Events::venue_id($event->ID);
$event_where = '';
if ($is_virtual_event) {
    $event_where = esc_html__('Online', 'eventful');
} elseif (!empty($venue_id)) {
    $event_where = get_the_title($venue_id);
    $venue_city  = Events::city($event->ID);
    if (!empty($venue_city)) {
        $event_where .= ', ' . $venue_city;
    }
}

$event_status = EventfulFunctions::event_status($event);
$is_past_event = ('ended' === $event_status['key']);
$ended_label = apply_filters('eventful_grid_theme_four_ended_label', esc_html__('Event Ended', 'eventful'), $event);

echo '<div style="--featured: ' . esc_attr($featured) . '; --non_featured: ' . esc_attr($non_featured) . '; --content_alignment: ' . esc_attr($content_alignment) . ';" class="' . esc_attr($item_wrapper_class . ' ' . $theme_style . ' eventful-ticket content_' . $content_alignment . ($is_past_event ? ' is-ended' : '')) . '" data-id="' . esc_attr($event->ID) . '">';

echo '<div class="event__image">';
echo '<a target="_self" ' . wp_kses_post($link_attr) . '><img src="' . esc_url($eventful_image_attr['src']) . '" alt="' . esc_attr(wp_strip_all_tags($event_title)) . '" width="' . esc_attr($eventful_image_attr['width']) . '" height="' . esc_attr($eventful_image_attr['height']) . '" /></a>';
echo '<span class="event__status event__status--' . esc_attr($event_status['key']) . '">' . esc_html($event_status['label']) . '</span>';
ob_start();
EventfulFunctions::category($event);
echo wp_kses_post(apply_filters('eventful_thumb_after_taxonomy', ob_get_clean()));
echo '</div>';

echo '<div class="event__wrapper">';
// Title tag from the layout's "Title HTML Tag" setting (default h2), as in the custom template.
$eventful_title_tag = isset($sorter['eventful_event_title']['event_title_tag']) && in_array($sorter['eventful_event_title']['event_title_tag'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'), true) ? $sorter['eventful_event_title']['event_title_tag'] : 'h2';
echo '<div class="event__title"><' . tag_escape($eventful_title_tag) . '><a ' . wp_kses_post($link_attr) . '>' . wp_kses_post($event_title) . '</a></' . tag_escape($eventful_title_tag) . '></div>';
if ('' !== trim(wp_strip_all_tags($eventful_post_content))) {
    echo '<div class="event__content' . ('full_content' === $template_content_type ? ' event__content--full' : '') . '">' . wp_kses($eventful_post_content, EventfulFunctions::allowed_tags()) . '</div>';
}
echo '<ul class="event__facts">';
echo '<li class="event__fact"><i class="icofont-clock-time"></i><span>' . esc_html($event_when) . '</span></li>';
if ('' !== $event_where) {
    echo '<li class="event__fact"><i class="' . ($is_virtual_event ? 'icofont-laptop' : 'icofont-google-map') . '"></i><span>' . esc_html($event_where) . '</span></li>';
}
echo '</ul>';
echo '</div>';

echo '<div class="event__stub">';
echo '<div class="event__stub-date"><span class="day">' . esc_html(Events::start_date($event->ID, false, 'd')) . '</span><span class="month">' . esc_html(Events::start_date($event->ID, false, 'M')) . '</span></div>';
echo '<div class="event__stub-price">';
if ($event_price_display) {
    echo wp_kses_post(EventfulFunctions::event_price_content($event_price, $event->ID));
}
echo '</div>';
echo '<div class="event__buttons">';
if ($is_past_event) {
    echo '<span class="event__btn event__btn--ended">' . esc_html($ended_label) . '</span>';
} else {
    $read_more_label = !empty($event_read_more_button_label) ? $event_read_more_button_label : esc_html__('Get Tickets', 'eventful');
    echo '<a class="event__btn ' . ($eventful_page_link_type === 'popup' ? 'popup-modal' : '') . '" target="_self" ' . (in_array($eventful_page_link_type, array('single_page', 'custom'), true) ? 'href="' . esc_url($event_link) . '"' : '') . '>' . wp_kses_post(EventfulFunctions::read_more_text($read_more_label, $event)) . '</a>';
}
echo '</div>';
echo '</div>';

echo '</div>';
