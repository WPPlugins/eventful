<?php

use ThemeAtelier\EventfulCore\Ids;

use ThemeAtelier\EventfulCore\Events;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template files are included from inside a method, so these variables are local, not globals. Their names are part of the theme-override contract.

/**
 * Theme Four
 *
 * Table-style rows: event type label, title with a short description, date and a register link.
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/theme/minimal-list/theme-four.php
 *
 * @link       https://themeatelier.net/
 * @since      2.4.4
 * @version    2.4.4
 *
 * @package    eventful
 * @subpackage eventful/Frontend/templates
 */

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

$list_content_postion = !empty($options['list_template']) ? $options['list_template'] : 'left_thumb';
$g_options = get_option('eventful_settings');
$pre_made_theme_color_scheme = isset($g_options['pre_made_theme_color_scheme']) ? $g_options['pre_made_theme_color_scheme'] : array();
$featured = isset($pre_made_theme_color_scheme['featured']) ? $pre_made_theme_color_scheme['featured'] : '#222222';
$non_featured = isset($pre_made_theme_color_scheme['non_featured']) ? $pre_made_theme_color_scheme['non_featured'] : '#222222';

$event_thumb_meta_color = isset($options['event_thumb_meta_color']) ? $options['event_thumb_meta_color'] : array();
$featured = !empty($event_thumb_meta_color['featured']) ? $event_thumb_meta_color['featured'] : $featured;
$non_featured = !empty($event_thumb_meta_color['non_featured']) ? $event_thumb_meta_color['non_featured'] : $non_featured;
$content_alignment = isset($options['content_alignment']) ? $options['content_alignment'] : 'left';

$event_title = get_the_title($event->ID);
$event_title_display      = isset($options['event_title_display']) ? $options['event_title_display'] : true;
$event_title_limit      = isset($options['template_title_limit']) ? $options['template_title_limit'] : '';
$event_title_limit_limit      = isset($event_title_limit['all']) ? $event_title_limit['all'] : '';
$event_title_limit_unit      = isset($event_title_limit['unit']) ? $event_title_limit['unit'] : 'words';
if ($event_title_limit_limit > 0) {
    $event_title_limit_after = apply_filters('eventful_event_title_limit_after', '...');
    // Limit event title by words.
    if ('words' === $event_title_limit_unit) {
        $event_title = wp_trim_words(get_the_title($event->ID), (int) $event_title_limit_limit, $event_title_limit_after);
    } elseif ('characters' === $event_title_limit_unit) { // Limit event title by characters.
        $event_title = wp_html_excerpt(get_the_title($event->ID), $event_title_limit_limit, $event_title_limit_after);
    } else { // Limit event title by lines. It is done with custom css.
        $event_title = get_the_title($event->ID);
    }
} else {
    $event_title = get_the_title($event->ID);
}

$event_content_display = isset($options['event_content_display']) ? $options['event_content_display'] : true;
$template_content_length_type      = isset($options['template_content_length_type']) ? $options['template_content_length_type'] : '';
$template_content_length_limit      = isset($template_content_length_type['all']) ? $template_content_length_type['all'] : '20';
$template_content_length_unit      = isset($template_content_length_type['unit']) ? $template_content_length_type['unit'] : 'words';

$template_content_type = isset($options['template_content_type']) ? $options['template_content_type'] : '';

$event_content_ellipsis        = ' [...]';
$is_page_content = false;
$is_page_content = apply_filters('eventful_strip_shortcode_in_page_content', $is_page_content);
if ('excerpt' === $template_content_type) {
    $eventful_post_content = get_the_excerpt($event);
} elseif ('full_content' === $template_content_type) {
    if ($is_page_content) {
        $event_content = apply_filters('eventful_the_content', strip_shortcodes($event->post_content));
    } else {
        $event_content = apply_filters('eventful_the_content', $event->post_content);
    }
    $eventful_post_content = $event_content;
} else {
    if ($is_page_content) {
        $event_content = apply_filters('eventful_the_content', strip_shortcodes($event->post_content));
    } else {
        $event_content = apply_filters('eventful_the_content', $event->post_content);
    }
    if ($template_content_length_limit > 0) {
        if ('characters' === $template_content_length_unit) {
            $_trimmed_content = EventfulFunctions::limit_content_chr($event_content, $template_content_length_limit, $event_content_ellipsis);
        } else if ('words' === $template_content_length_unit) {
            $_trimmed_content = EventfulFunctions::eventful_limit_text($event_content, $template_content_length_limit, $event_content_ellipsis);
        } else {
            $_trimmed_content = $event_content;
        }
    } else {
        $_trimmed_content = $event_content;
    }
    $eventful_post_content = force_balance_tags($_trimmed_content);
}

$event_link = get_the_permalink($event->ID);
$event_read_more_button_display = isset($options['event_read_more_button_display']) ? $options['event_read_more_button_display'] : true;
$event_read_more_button_label = isset($options['event_read_more_button_label']) ? $options['event_read_more_button_label'] : '';

$eventful_page_link_type = !empty($options['eventful_page_link_type']) ? $options['eventful_page_link_type'] : 'single_page';
if ($eventful_page_link_type === 'popup') {
    $link_attr = 'class="popup-modal"';
} elseif ($eventful_page_link_type === 'none') {
    $link_attr = '';
} else {
    $link_attr = 'href="' . esc_url($event_link) . '"';
}

// Event type label: virtual events (The Events Calendar: Virtual Events) or in-person.
$is_virtual_event = Events::supports('is_truthy') && Events::is_truthy(get_post_meta($event->ID, Ids::META_IS_VIRTUAL(), true));
$event_type_label = $is_virtual_event ? esc_html__('Virtual Event', 'eventful') : esc_html__('In-Person Event', 'eventful');
$event_type_label = apply_filters('eventful_minimal_list_theme_four_type_label', $event_type_label, $event, $is_virtual_event);

// Date, plus the time range unless it is an all-day event.
if (Events::is_multiday($event->ID)) {
    $event_schedule = Events::start_date($event->ID, false, 'F j') . ' - ' . Events::end_date($event->ID, false, 'F j, Y');
} else {
    $event_schedule = Events::start_date($event->ID, false, 'F j, Y');
    if (!Events::is_all_day($event->ID)) {
        $event_schedule .= ', ' . Events::start_date($event->ID, false, 'g:i A') . ' - ' . Events::end_date($event->ID, false, 'g:i A');
    }
}

$is_past_event = Events::supports('is_past') && Events::is_past($event);
$ended_label   = apply_filters('eventful_minimal_list_theme_four_ended_label', esc_html__('Event Ended', 'eventful'), $event);

echo '<div style="--featured: ' . esc_attr($featured) . '; --non_featured: ' . esc_attr($non_featured) . ';  --content_alignment: ' . esc_attr($content_alignment) . ';" class="' . esc_attr($item_wrapper_class . ' ' . $theme_style_minimal_list . ' content_' . $content_alignment . ' ' . $list_content_postion) . '" data-id="' . esc_attr($event->ID) . '">';
echo '<div class="event__type"><span class="event__type-icon"><i class="icofont-ui-calendar"></i></span><span class="event__type-label">' . esc_html($event_type_label) . '</span></div>';
echo '<div class="event__wrapper">';
if ($event_title_display) {
// Title tag from the layout's "Title HTML Tag" setting (default h2), as in the custom template.
$eventful_title_tag = isset($sorter['eventful_event_title']['event_title_tag']) && in_array($sorter['eventful_event_title']['event_title_tag'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'), true) ? $sorter['eventful_event_title']['event_title_tag'] : 'h2';
    echo '<div class="event__title"><' . tag_escape($eventful_title_tag) . '><a ' . wp_kses_post($link_attr) . '>' . wp_kses_post($event_title) . '</a></' . tag_escape($eventful_title_tag) . '></div>';
}
if ($event_content_display) {
    echo '<div class="event__content">' . wp_kses($eventful_post_content, EventfulFunctions::allowed_tags()) . '</div>';
}
echo '</div>';
echo '<div class="event__schedule">' . esc_html($event_schedule) . '</div>';
if ($event_read_more_button_display) {
    echo '<div class="event__buttons">';
    if ($is_past_event) {
        echo '<span class="event__btn event__btn--ended">' . esc_html($ended_label) . '</span>';
    } else {
        $read_more_label = !empty($event_read_more_button_label) ? $event_read_more_button_label : esc_html__('Register', 'eventful');
        echo '<a class="event__btn ' . ($eventful_page_link_type === 'popup' ? 'popup-modal' : '') . '" target="_self" ' . (in_array($eventful_page_link_type, array('single_page', 'custom'), true) ? 'href="' . esc_url($event_link) . '"' : '') . '>' . wp_kses_post(EventfulFunctions::read_more_text($read_more_label, $event)) . '<i class="icofont-long-arrow-right"></i></a>';
    }
    echo '</div>';
}
echo '</div>';
