<?php

/**
 * Theme Two
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/theme/theme-two.php
 *
 * @link       https://themeatelier.net/
 * @since      2.1.11
 * @version    2.1.11
 *
 * @package    eventful
 * @subpackage eventful/Frontend/templates
 */

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;

$event_content = isset($options['event_content']) ? $options['event_content'] : '';
$event_thumb_left_meta = !empty($options['event_thumb_left_meta']) ? $options['event_thumb_left_meta'] : 'date';
$event_thumb_right_meta = !empty($options['event_thumb_right_meta']) ? $options['event_thumb_right_meta'] : 'taxonomy';
$content_element = !empty($options['content_element']) ? $options['content_element'] : '';
$event_thumb_meta_color = isset($options['event_thumb_meta_color']) ? $options['event_thumb_meta_color'] : array();
$featured = !empty($event_thumb_meta_color['featured']) ? $event_thumb_meta_color['featured'] : '#222222';
$non_featured = !empty($event_thumb_meta_color['non_featured']) ? $event_thumb_meta_color['non_featured'] : '#222222';
$event_thumb_meta_background = isset($options['event_thumb_meta_background']) ? $options['event_thumb_meta_background'] : array();
$background_color = !empty($event_thumb_meta_background['background-color']) ? $event_thumb_meta_background['background-color'] : 'rgba(0,0,0,.8)';
$background_gradient_color = !empty($event_thumb_meta_background['background-gradient-color']) ? $event_thumb_meta_background['background-gradient-color'] : 'rgba(0,0,0,.8)';
$background_gradient_direction = !empty($event_thumb_meta_background['background-gradient-direction']) ? $event_thumb_meta_background['background-gradient-direction'] : 'to right';
$content_alignment = isset($options['content_alignment']) ? $options['content_alignment'] : 'center';
$event_price_position = !empty($options['event_price_position']) ? $options['event_price_position'] : 'right_side';

$event_title = get_the_title($event->ID);
$thumb_id = get_post_thumbnail_id($event->ID);
$thumb_src = wp_get_attachment_image_src($thumb_id, 'full');
$thumb_src_url = isset($thumb_src[0]) ? $thumb_src[0] : '';
$event_content = get_the_excerpt($event);

$google_map_link = tribe_get_map_link($event->ID);
$venue_details       = tribe_get_venue_details($event->ID);
$venue_details = implode(',', $venue_details);
$event_link = get_the_permalink($event->ID);
$event_price = tribe_get_cost($event->ID, true);

echo '<div style="--featured: ' . esc_attr($featured) . '; --non_featured: ' . esc_attr($non_featured) . '; --content_alignment: ' . esc_attr($content_alignment) . ';" class="' . esc_attr($item_wrapper_class . ' ' . $theme_style . ' content_' . $content_alignment) . '" data-id="' . esc_attr($event->ID) . '">';
echo '<div class="event__image">
<a target="_self" href="' . esc_url($event_link) . '"><img src="' . esc_url($thumb_src_url) . '" alt="' . wp_kses_post($event_title) . '" /></a>';

ob_start();
EventfulFunctions::eventful_thumb_meta(
    $event,
    'date',
    'thumb_bottom',
    '',
    '',
    $background_color,
    $background_gradient_color,
    $background_gradient_direction,
    true,
    $theme_style,
    $options
);
echo apply_filters('eventful_thumb_' . $event_thumb_meta . '', ob_get_clean());

echo '</div>';
echo '<div class="event__wrapper">';
echo '<div class="event__meta">';
ob_start();
EventfulFunctions::category($event);
echo wp_kses_post(apply_filters('eventful_thumb_after_taxonomy', ob_get_clean()));
echo '</div>';
echo '<div class="event__title"><h2><a href="' . esc_url($event_link) . '">' . wp_kses_post($event_title) . '</a></h2></div>';

if ('' == $content_element && 'no_element' !== $content_element) {
    echo '<div class="event__content">' . wp_kses_post($event_content) . '</div>';

    if (!empty($venue_details)) {
        if (!empty($google_map_link)) {
            $venue_details .= '<a href="' . esc_url($google_map_link) . '" target="_blank" rel="nofollow noopener">' . esc_html__(' + Google Map', 'eventful') . '</a>';
        }
        echo '<div class="event__venue"><i class="icofont-google-map"></i><span class="venue_content">' . wp_kses_post($venue_details) . '</span></div>';
    }
} else if ('only_excerpt' == $content_element) {
    echo '<div class="event__content">' . wp_kses_post($event_content) . '</div>';
} else if ('only_venue' == $content_element) {
    if (!empty($venue_details)) {
        if (!empty($google_map_link)) {
            $venue_details .= '<a href="' . esc_url($google_map_link) . '" target="_blank" rel="nofollow noopener">' . esc_html__(' + Google Map', 'eventful') . '</a>';
        }
        echo '<div class="event__venue"><i class="icofont-google-map"></i><span class="venue_content">' . wp_kses_post($venue_details) . '</span></div>';
    }
}

echo '<div class="event__buttons event_price_' . esc_attr($event_price_position) . '">';
if (in_array($event_price_position, ['before_read_more', 'left_side'], true)) {
    echo EventfulFunctions::event_price_content($event_price, $event->ID);
}
echo '<a class="event__btn" target="_self" href="' . esc_url($event_link) . '">'
    . esc_html__('Read More', 'eventful') .
    '</a>';
if (in_array($event_price_position, ['after_read_more', 'right_side'], true)) {
    echo EventfulFunctions::event_price_content($event_price, $event->ID);
}
echo '</div>';
echo '</div></div>';
