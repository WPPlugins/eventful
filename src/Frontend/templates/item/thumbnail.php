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

$template_style         = EventfulFunctions::eventful_metabox_value('template_style', $options);
$theme_style         = EventfulFunctions::eventful_metabox_value('theme_style', $options);
$event_thumb_meta_taxonomy  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_taxonomy', $options);
$left_thumb_meta_taxonomy  = EventfulFunctions::eventful_metabox_value('left_thumb_meta_taxonomy', $options);
$right_thumb_meta_taxonomy  = EventfulFunctions::eventful_metabox_value('right_thumb_meta_taxonomy', $options);
$event_thumb_meta_position  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_position', $options);
$left_right_thumb_meta_position  = EventfulFunctions::eventful_metabox_value('left_right_thumb_meta_position', $options);
$event_thumb_meta_color  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_color', $options);
$color  = EventfulFunctions::eventful_metabox_value('color', $event_thumb_meta_color);
$bg_color  = EventfulFunctions::eventful_metabox_value('bg', $event_thumb_meta_color);
$event_left_thumb_meta_color  = EventfulFunctions::eventful_metabox_value('event_left_thumb_meta_color', $options);
$left_color  = EventfulFunctions::eventful_metabox_value('color', $event_left_thumb_meta_color);
$left_bg_color  = EventfulFunctions::eventful_metabox_value('bg', $event_left_thumb_meta_color);
$event_right_thumb_meta_color  = EventfulFunctions::eventful_metabox_value('event_right_thumb_meta_color', $options);
$right_color  = EventfulFunctions::eventful_metabox_value('color', $event_right_thumb_meta_color);
$right_bg_color  = EventfulFunctions::eventful_metabox_value('bg', $event_right_thumb_meta_color);
$event_thumb_meta_background  = EventfulFunctions::eventful_metabox_value('event_thumb_meta_background', $options);
$background_color  = EventfulFunctions::eventful_metabox_value('background-color', $event_thumb_meta_background);
$background_gradient_color  = EventfulFunctions::eventful_metabox_value('background-gradient-color', $event_thumb_meta_background);
$background_gradient_direction  = EventfulFunctions::eventful_metabox_value('background-gradient-direction', $event_thumb_meta_background);
$meta_alignment  = EventfulFunctions::eventful_metabox_value('meta_alignment', $options);
$left_thumb_meta  = EventfulFunctions::eventful_metabox_value('left_thumb_meta', $options);
$right_thumb_meta  = EventfulFunctions::eventful_metabox_value('right_thumb_meta', $options);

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
$border_all        = isset($event_thumb_border['all']) ? $event_thumb_border['all'] : '';
$border_style        = isset($event_thumb_border['style']) ? $event_thumb_border['style'] : 'solid';
$border_color        = isset($event_thumb_border['color']) ? $event_thumb_border['color'] : 'transparent';
$event_thumb_border = "{$border_all}px {$border_style} {$border_color};";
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
			if ($template_style === 'pre-made') {
				if ($theme_style === 'theme_one') {
					if ($event_thumb_meta === 'taxonomy') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta($event, 'taxonomy', $event_thumb_meta_position, $color, $bg_color, $event_thumb_meta_taxonomy);
						echo wp_kses_post(apply_filters('eventful_thumb_taxonomy', ob_get_clean()));
					} elseif ($event_thumb_meta === 'date') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta($event, 'date', $event_thumb_meta_position, $color, $bg_color);
						echo wp_kses_post(apply_filters('eventful_thumb_archive', ob_get_clean()));
					}
				} elseif ($theme_style === 'theme_two') {
					// LEFT
					if ($left_thumb_meta === 'taxonomy') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta($event, 'taxonomy', $left_right_thumb_meta_position, $left_color, $left_bg_color, $left_thumb_meta_taxonomy, 'thumb_left');
						echo wp_kses_post(apply_filters('eventful_thumb_taxonomy', ob_get_clean()));
					} elseif ($left_thumb_meta === 'date') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta($event, 'date', $left_right_thumb_meta_position, $left_color, $left_bg_color, '', 'thumb_left');
						echo wp_kses_post(apply_filters('eventful_thumb_archive', ob_get_clean()));
					}

					// RIGHT
					if ($right_thumb_meta === 'taxonomy') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta($event, 'taxonomy', $left_right_thumb_meta_position, $right_color, $right_bg_color, $right_thumb_meta_taxonomy, 'thumb_right');
						echo wp_kses_post(apply_filters('eventful_thumb_taxonomy', ob_get_clean()));
					} elseif ($right_thumb_meta === 'date') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta($event, 'date', $left_right_thumb_meta_position, $right_color, $right_bg_color, '', 'thumb_right');
						echo wp_kses_post(apply_filters('eventful_thumb_archive', ob_get_clean()));
					}
				} elseif ($theme_style === 'theme_three') {
					if ($event_thumb_meta === 'taxonomy') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta(
							$event,
							'taxonomy',
							'thumb_bottom',
							$color,
							$bg_color,
							$event_thumb_meta_taxonomy,
							'',
							$background_color,
							$background_gradient_color,
							$background_gradient_direction,
							true,
							$theme_style,
							$meta_alignment
						);
						echo apply_filters('eventful_thumb_taxonomy', ob_get_clean());
					} elseif ($event_thumb_meta === 'date') {
						ob_start();
						EventfulFunctions::eventful_thumb_meta(
							$event,
							'date',
							'thumb_bottom',
							$color,
							$bg_color,
							'',
							'',
							$background_color,
							$background_gradient_color,
							$background_gradient_direction,
							true,
							$theme_style,
							$meta_alignment,
							$options
						);
						echo apply_filters('eventful_thumb_archive', ob_get_clean());
					}
				}
			}
		}
		echo wp_kses_post($image);
			?>
			</a>
</div>