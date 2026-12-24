<?php

use ThemeAtelier\EventfulCore\Ids;

use ThemeAtelier\EventfulCore\Events;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template files are included from inside a method, so these variables are local, not globals. Their names are part of the theme-override contract.

/**
 * Theme Five — Launch Countdown
 *
 * Each row leads with a live flip-clock (days / hours / minutes / seconds) that ticks
 * down to the start in the browser, turns into a pulsing "Live now" while the event is
 * on and an "Ended" stamp afterwards. Beside it: the date and time, the title and the
 * venue, a "Remind me" link that adds the event to Google Calendar, and an arrow to the
 * event. A fuse along the bottom burns down over the last 30 days before the start.
 *
 * The values are rendered here, so the clock is right on load without JavaScript;
 * scripts.js only keeps it ticking (rows are found by `.eventful-countdown[data-start]`).
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/theme/minimal-list/theme-five.php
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
$event_link = get_the_permalink($event->ID);

$eventful_page_link_type = !empty($options['eventful_page_link_type']) ? $options['eventful_page_link_type'] : 'single_page';
if ($eventful_page_link_type === 'popup') {
    $link_attr = 'class="popup-modal"';
} elseif ($eventful_page_link_type === 'none') {
    $link_attr = '';
} else {
    $link_attr = 'href="' . esc_url($event_link) . '"';
}

// When: date and time on one line above the title.
$time_format = get_option('time_format', 'g:i a');
if (Events::is_multiday($event->ID)) {
    $event_when = Events::start_date($event->ID, false, 'D, M j') . ' – ' . Events::end_date($event->ID, false, 'D, M j');
} elseif (Events::is_all_day($event->ID)) {
    $event_when = Events::start_date($event->ID, false, 'D, M j') . ' · ' . esc_html__('All day', 'eventful');
} else {
    $event_when = Events::start_date($event->ID, false, 'D, M j') . ' · ' . Events::start_date($event->ID, false, $time_format);
}

$is_virtual_event = Events::supports('is_truthy') && Events::is_truthy(get_post_meta($event->ID, Ids::META_IS_VIRTUAL(), true));
$venue_id = Events::venue_id($event->ID);
$event_where = '';
if ($is_virtual_event) {
    $event_where = esc_html__('Online', 'eventful');
} elseif (!empty($venue_id)) {
    $event_where = get_the_title($venue_id);
}

// The clock: counting down, live, or over — and its starting values.
$event_times = EventfulFunctions::event_timestamps($event);
$now = time();
if ($event_times['start'] && $now < $event_times['start']) {
    $clock_state = 'counting';
} elseif ($event_times['start'] && $now <= $event_times['end']) {
    $clock_state = 'live';
} else {
    $clock_state = 'ended';
}
$remaining = ('counting' === $clock_state) ? $event_times['start'] - $now : 0;
$clock_units = array(
    'd' => array((int) floor($remaining / DAY_IN_SECONDS), esc_html__('Days', 'eventful')),
    'h' => array((int) floor(($remaining % DAY_IN_SECONDS) / HOUR_IN_SECONDS), esc_html__('Hrs', 'eventful')),
    'm' => array((int) floor(($remaining % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS), esc_html__('Min', 'eventful')),
    's' => array((int) ($remaining % MINUTE_IN_SECONDS), esc_html__('Sec', 'eventful')),
);
// The fuse: how much of the last 30 days before the start has gone by.
$fuse_window = 30 * DAY_IN_SECONDS;
$fuse = ('counting' === $clock_state) ? max(0.03, 1 - min($remaining, $fuse_window) / $fuse_window) : 1;

$remind_link = ('ended' !== $clock_state && Events::supports('gcal_link')) ? Events::gcal_link($event->ID) : '';

echo '<div style="--featured: ' . esc_attr($featured) . '; --non_featured: ' . esc_attr($non_featured) . '; --content_alignment: ' . esc_attr($content_alignment) . '; --fuse: ' . esc_attr(round($fuse, 4)) . ';" class="' . esc_attr($item_wrapper_class . ' ' . $theme_style_minimal_list . ' eventful-countdown content_' . $content_alignment . ' ' . $list_content_postion) . '" data-id="' . esc_attr($event->ID) . '" data-state="' . esc_attr($clock_state) . '" data-start="' . esc_attr($event_times['start']) . '" data-end="' . esc_attr($event_times['end']) . '">';

/* translators: %s: the event's date and time. */
echo '<div class="event__clock" role="timer" aria-label="' . esc_attr(sprintf(__('Starts %s', 'eventful'), wp_strip_all_tags($event_when))) . '">';
echo '<div class="event__clock-units" aria-hidden="true">';
foreach ($clock_units as $unit_key => $unit) {
    $unit_value = ('d' === $unit_key) ? (string) $unit[0] : str_pad((string) $unit[0], 2, '0', STR_PAD_LEFT);
    echo '<span class="event__clock-unit"><span class="event__clock-value" data-unit="' . esc_attr($unit_key) . '">' . esc_html($unit_value) . '</span><span class="event__clock-label">' . esc_html($unit[1]) . '</span></span>';
}
echo '</div>';
echo '<span class="event__clock-live">' . esc_html__('Live now', 'eventful') . '</span>';
echo '<span class="event__clock-ended">' . esc_html__('Ended', 'eventful') . '</span>';
echo '</div>';

echo '<div class="event__wrapper">';
echo '<div class="event__kicker"><i class="icofont-ui-calendar"></i>' . esc_html($event_when) . '</div>';
// Title tag from the layout's "Title HTML Tag" setting (default h2), as in the custom template.
$eventful_title_tag = isset($sorter['eventful_event_title']['event_title_tag']) && in_array($sorter['eventful_event_title']['event_title_tag'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'), true) ? $sorter['eventful_event_title']['event_title_tag'] : 'h2';
echo '<div class="event__title"><' . tag_escape($eventful_title_tag) . '><a ' . wp_kses_post($link_attr) . '>' . wp_kses_post($event_title) . '</a></' . tag_escape($eventful_title_tag) . '></div>';
if ('' !== $event_where) {
    echo '<div class="event__facts"><span class="event__fact"><i class="' . ($is_virtual_event ? 'icofont-laptop' : 'icofont-google-map') . '"></i>' . esc_html($event_where) . '</span></div>';
}
echo '</div>';

echo '<div class="event__actions">';
if ('' !== $remind_link) {
    echo '<a class="event__remind" href="' . esc_url($remind_link) . '" target="_blank" rel="noopener nofollow"><i class="icofont-wall-clock"></i><span>' . esc_html__('Remind me', 'eventful') . '</span></a>';
}
if ('none' !== $eventful_page_link_type) {
    /* translators: %s: event title. */
    echo '<a class="event__go ' . ($eventful_page_link_type === 'popup' ? 'popup-modal' : '') . '" ' . (in_array($eventful_page_link_type, array('single_page', 'custom'), true) ? 'href="' . esc_url($event_link) . '"' : '') . ' aria-label="' . esc_attr(sprintf(__('View %s', 'eventful'), wp_strip_all_tags($event_title))) . '"><i class="icofont-long-arrow-right"></i></a>';
}
echo '</div>';

echo '<div class="event__fuse" aria-hidden="true"><span class="event__fuse-bar"></span></div>';

echo '</div>';
