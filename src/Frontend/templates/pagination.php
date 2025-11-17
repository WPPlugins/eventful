<?php

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulLoopHtml;

/**
 * Pagination display provider
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/pagination.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */

if (! defined('ABSPATH')) {
	exit;
}

if ($show_pagination) {
	// Paged argument.
	if (get_query_var('paged')) {
		$eventful_paged = get_query_var('paged');
	} elseif (get_query_var('page')) {
		$eventful_paged = get_query_var('page');
	} else {
		$eventful_paged = 1;
	}
	$load_more_button_text    = isset($options['load_more_button_text']) ? $options['load_more_button_text'] : 'Load More';
	$load_more_ending_message = isset($options['load_more_ending_message']) ? $options['load_more_ending_message'] : 'No more events available';
	$pagination_alignment = isset($options['pagination_alignment']) ? $options['pagination_alignment'] : 'left';
	$eventful_pagination_btn_color = isset($options['eventful_pagination_btn_color']) ? $options['eventful_pagination_btn_color'] : array();
	$eventful_loadmore_btn_color = isset($options['eventful_loadmore_btn_color']) ? $options['eventful_loadmore_btn_color'] : array();
	
	
	$load_more_text_color = isset($eventful_loadmore_btn_color['text_color']) ? $eventful_loadmore_btn_color['text_color'] : '#5e5e5e';
	$load_more_text_hcolor = isset($eventful_loadmore_btn_color['text_hcolor']) ? $eventful_loadmore_btn_color['text_hcolor'] : '#ffffff';
	$load_more_border_color = isset($eventful_loadmore_btn_color['border_color']) ? $eventful_loadmore_btn_color['border_color'] : '#bbbbbb';
	$load_more_border_hcolor = isset($eventful_loadmore_btn_color['border_hcolor']) ? $eventful_loadmore_btn_color['border_hcolor'] : '#0015b5';
	$load_more_background = isset($eventful_loadmore_btn_color['background']) ? $eventful_loadmore_btn_color['background'] : '#ffffff';
	$load_more_active_background = isset($eventful_loadmore_btn_color['active_background']) ? $eventful_loadmore_btn_color['active_background'] : '#0015b5';
	
	$eventful_pagination_btn_color = isset($options['eventful_pagination_btn_color']) ? $options['eventful_pagination_btn_color'] : array();
	$pagination_btn_text_color = isset($eventful_pagination_btn_color['text_color']) ? $eventful_pagination_btn_color['text_color'] : '#5e5e5e';
	$pagination_btn_text_acolor = isset($eventful_pagination_btn_color['text_acolor']) ? $eventful_pagination_btn_color['text_acolor'] : '#ffffff';
	$pagination_btn_border_color = isset($eventful_pagination_btn_color['border_color']) ? $eventful_pagination_btn_color['border_color'] : '#bbbbbb';
	$pagination_btn_border_acolor = isset($eventful_pagination_btn_color['border_acolor']) ? $eventful_pagination_btn_color['border_acolor'] : '#0015b5';
	$pagination_btn_background = isset($eventful_pagination_btn_color['background']) ? $eventful_pagination_btn_color['background'] : '#ffffff';
	$pagination_btn_active_background = isset($eventful_pagination_btn_color['active_background']) ? $eventful_pagination_btn_color['active_background'] : '#0015b5';
	

	echo '<div style="
		--load_more_text_color: ' . esc_attr($load_more_text_color) . ';
		--load_more_text_hcolor: ' . esc_attr($load_more_text_hcolor) . ';
		--load_more_border_color: ' . esc_attr($load_more_border_color) . ';
		--load_more_border_hcolor: ' . esc_attr($load_more_border_hcolor) . ';
		--load_more_background: ' . esc_attr($load_more_background) . ';
		--load_more_active_background: ' . esc_attr($load_more_active_background) . ';
		--pagination_btn_text_color: ' . esc_attr($pagination_btn_text_color) . ';
		--pagination_btn_text_acolor: ' . esc_attr($pagination_btn_text_acolor) . ';
		--pagination_btn_border_color: ' . esc_attr($pagination_btn_border_color) . ';
		--pagination_btn_border_acolor: ' . esc_attr($pagination_btn_border_acolor) . ';
		--pagination_btn_background: ' . esc_attr($pagination_btn_background) . ';
		--pagination_btn_active_background: ' . esc_attr($pagination_btn_active_background) . ';
		--pagination_alignment: ' . esc_attr($pagination_alignment) . ';
	">'
?>
	<span class="ta-eventful-pagination-data" style="display:none;" data-loadmoretext="<?php echo esc_attr($load_more_button_text); ?>" data-endingtext="<?php echo esc_attr($load_more_ending_message); ?>"></span>

	<nav class="eventful__event_pagination eventful-on-desktop <?php echo esc_attr($pagination_type); ?>">
		<?php EventfulLoopHtml::eventful_pagination_bar($events_found, $options, $layout, $eventful_gl_id, $eventful_paged); ?>
	</nav>
	<?php if ('filter_layout' !== $layout_preset) { ?>
		<nav class="eventful__event_pagination eventful-on-mobile <?php echo esc_attr($pagination_type_mobile); ?>">
			<?php EventfulLoopHtml::eventful_pagination_bar($events_found, $options, $layout, $eventful_gl_id, $eventful_paged, 'on_mobile'); ?>
		</nav>
<?php
	}
	echo '</div>';
}
?>