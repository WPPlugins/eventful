<?php

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;

/**
 * Item thumbnail
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/item/thumbnail.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */

$lazy_load = isset($_event_thumb_setting['eventful_img_lazy_load']) ? $_event_thumb_setting['eventful_img_lazy_load'] : true;
$lazy_load = apply_filters('eventful_img_lazy_load', $lazy_load);

$event_thumb_margin        = isset($_event_thumb_setting['event_thumb_margin']) ? $_event_thumb_setting['event_thumb_margin'] : array();
$event_thumb_margin_top = !empty($event_thumb_margin['top']) ? $event_thumb_margin['top'] : '0';
$event_thumb_margin_right = !empty($event_thumb_margin['right']) ? $event_thumb_margin['right'] : '0';
$event_thumb_margin_bottom = !empty($event_thumb_margin['bottom']) ? $event_thumb_margin['bottom'] : '15';
$event_thumb_margin_left = !empty($event_thumb_margin['left']) ? $event_thumb_margin['left'] : '0';
$event_thumb_margin = "{$event_thumb_margin_top}px {$event_thumb_margin_right}px {$event_thumb_margin_bottom}px {$event_thumb_margin_left}px;";
$event_thumb_border_radius        = isset($_event_thumb_setting['event_thumb_border_radius']) ? $_event_thumb_setting['event_thumb_border_radius'] : array();
$event_thumb_border_radius_top = !empty($event_thumb_border_radius['top']) ? $event_thumb_border_radius['top'] : '0';
$event_thumb_border_radius_right = !empty($event_thumb_border_radius['right']) ? $event_thumb_border_radius['right'] : '0';
$event_thumb_border_radius_bottom = !empty($event_thumb_border_radius['bottom']) ? $event_thumb_border_radius['bottom'] : '0';
$event_thumb_border_radius_left = !empty($event_thumb_border_radius['left']) ? $event_thumb_border_radius['left'] : '0';
$event_thumb_border_radius_unit = !empty($event_thumb_border_radius['unit']) ? $event_thumb_border_radius['unit'] : 'px';
$event_thumb_border_radius = "{$event_thumb_border_radius_top}{$event_thumb_border_radius_unit} {$event_thumb_border_radius_right}{$event_thumb_border_radius_unit} {$event_thumb_border_radius_bottom}{$event_thumb_border_radius_unit} {$event_thumb_border_radius_left}{$event_thumb_border_radius_unit}";
$event_thumb_border        = isset($_event_thumb_setting['event_thumb_border']) ? $_event_thumb_setting['event_thumb_border'] : array();
$all        = isset($event_thumb_border['all']) ? $event_thumb_border['all'] : '';
$style        = isset($event_thumb_border['style']) ? $event_thumb_border['style'] : 'solid';
$color        = isset($event_thumb_border['color']) ? $event_thumb_border['color'] : 'transparent';
$event_thumb_border = "{$all}px {$style} {$color};";
$thumbnail_background = isset($_event_thumb_setting['thumbnail_background']) ? $_event_thumb_setting['thumbnail_background'] : '';
$eventful_lazy_load = isset($options['eventful_lazy_load']) ? $options['eventful_lazy_load'] : '';
$preloader_color = isset($options['preloader_color']) ? $options['preloader_color'] : '';

if ('carousel_layout' !== $layout && $lazy_load && !is_admin()) {
	wp_enqueue_script('eventful-lazy');
	$image = sprintf('<img data-eventful_src="%1$s" %5$s class="eventful-lazyload" width="%2$s"  height="%3$s" alt="%4$s">', $thumb_url, $eventful_image_attr['width'], $eventful_image_attr['height'], $alter_text, $retina_img_attr);
} else {
	if ('carousel_layout' == $layout) {
		$lazy_loading = $eventful_lazy_load ? 'loading="lazy"' : '';
		$image = sprintf('<img ' . wp_kses_post($lazy_loading) . ' %5$s src="%1$s" width="%2$s" height="%3$s" alt="%4$s">', $thumb_url, $eventful_image_attr['width'], $eventful_image_attr['height'], $alter_text, $retina_img_attr);
	} else {
		$image = sprintf('<img %5$s src="%1$s" width="%2$s" height="%3$s" alt="%4$s">', $thumb_url, $eventful_image_attr['width'], $eventful_image_attr['height'], $alter_text, $retina_img_attr);
	}
}
?>

<div class="eventful__item--thumbnail"
	style="
	position:relative;
	--eventful-thumb-background: <?php echo esc_attr($thumbnail_background); ?>;
	--event_thumb_margin: <?php echo esc_attr($event_thumb_margin); ?>;
	--event_thumb_border: <?php echo esc_attr($event_thumb_border); ?>;
	--event_thumb_border_radius: <?php echo esc_attr($event_thumb_border_radius); ?>;
	--preloader_color: <?php echo esc_attr($preloader_color); ?>;
	">
	<?php if ($eventful_lazy_load && 'carousel_layout' === $layout) {
		echo '<div class="swiper-lazy-preloader" style="--swiper-preloader-color: ' . esc_attr($preloader_color) . '"></div>';
	}
	?>

	<?php if ('none' === $eventful_page_link_type) { ?>
		<a class="ta-eventful-thumb" <?php echo esc_attr($eventful_link_rel_text); ?>>
		<?php } else { ?>
			<a class="ta-eventful-thumb" href="<?php the_permalink($event); ?>" target="<?php echo esc_attr($eventful_link_target); ?>" <?php echo esc_attr($eventful_link_rel_text); ?>>
			<?php
		}
		echo wp_kses_post($image);
	?>
			</a>
</div>