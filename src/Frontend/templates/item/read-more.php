<?php

/**
 * Read more
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/item/read-more.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */

$template_style   = isset($options['template_style']) ? $options['template_style'] : 'custom';
$eventful_event_content = isset($event_content_setting['eventful_event_content']) ? $event_content_setting['eventful_event_content'] : '';
$read_more_btn_border = isset($eventful_event_content['read_more_btn_border']) ? $eventful_event_content['read_more_btn_border'] : '';
$border_width = isset($read_more_btn_border['all']) ? $read_more_btn_border['all'] : '';
$border_style = isset($read_more_btn_border['style']) ? $read_more_btn_border['style'] : '';
$border_color = isset($read_more_btn_border['color']) ? $read_more_btn_border['color'] : '';
$border_hover_color = isset($read_more_btn_border['hover_color']) ? $read_more_btn_border['hover_color'] : '';
$border_radius = isset($read_more_btn_border['border_radius']) ? $read_more_btn_border['border_radius'] : '';
$read_more_btn_border = "{$border_width}px {$border_style} {$border_color}";

$readmore_padding        = isset($eventful_event_content['readmore_padding']) ? $eventful_event_content['readmore_padding'] : array();
$readmore_padding_top = !empty($readmore_padding['top']) ? $readmore_padding['top'] : '7';
$readmore_padding_right = !empty($readmore_padding['right']) ? $readmore_padding['right'] : '15';
$readmore_padding_bottom = !empty($readmore_padding['bottom']) ? $readmore_padding['bottom'] : '7';
$readmore_padding_left = !empty($readmore_padding['left']) ? $readmore_padding['left'] : '15';
$readmore_padding = "{$readmore_padding_top}px {$readmore_padding_right}px {$readmore_padding_bottom}px {$readmore_padding_left}px;";
$event_readmore_margin        = isset($eventful_event_content['event_readmore_margin']) ? $eventful_event_content['event_readmore_margin'] : array();
$event_readmore_margin_top = !empty($event_readmore_margin['top']) ? $event_readmore_margin['top'] : '0';
$event_readmore_margin_right = !empty($event_readmore_margin['right']) ? $event_readmore_margin['right'] : '0';
$event_readmore_margin_bottom = !empty($event_readmore_margin['bottom']) ? $event_readmore_margin['bottom'] : '0';
$event_readmore_margin_left = !empty($event_readmore_margin['left']) ? $event_readmore_margin['left'] : '0';
if ('custom' === $template_style) {
	$event_readmore_margin = "{$event_readmore_margin_top}px {$event_readmore_margin_right}px {$event_readmore_margin_bottom}px {$event_readmore_margin_left}px;";
} else {
	$event_readmore_margin = '';
}

$_read_more_typography   = isset($options['read_more_typography']) ? $options['read_more_typography'] : array();
$event_readmore_color = isset($_read_more_typography['color']) ? $_read_more_typography['color'] : '#444444';
$event_readmore_font_family = isset($_read_more_typography['font-family']) ? $_read_more_typography['font-family'] : '';
$event_readmore_font_weight = !empty($_read_more_typography['font-weight']) ? $_read_more_typography['font-weight'] : '400';
$event_readmore_font_style = !empty($_read_more_typography['font-style']) ? $_read_more_typography['font-style'] : 'normal';
$event_readmore_subset = isset($_read_more_typography['subset']) ? $_read_more_typography['subset'] : '';
$event_readmore_font_size = isset($_read_more_typography['font-size']) ? $_read_more_typography['font-size'] : '12';
$event_readmore_tablet_font_size = isset($_read_more_typography['tablet-font-size']) ? $_read_more_typography['tablet-font-size'] : '12';
$event_readmore_mobile_font_size = isset($_read_more_typography['mobile-font-size']) ? $_read_more_typography['mobile-font-size'] : '10';
$event_readmore_line_height = isset($_read_more_typography['line-height']) ? $_read_more_typography['line-height'] : '18';
$event_readmore_tablet_line_height = isset($_read_more_typography['tablet-line-height']) ? $_read_more_typography['tablet-line-height'] : '18';
$event_readmore_mobile_line_height = isset($_read_more_typography['mobile-line-height']) ? $_read_more_typography['mobile-line-height'] : '16';
$event_readmore_letter_spacing = isset($_read_more_typography['letter-spacing']) ? $_read_more_typography['letter-spacing'] : '0';
$event_readmore_text_align = isset($_read_more_typography['text-align']) ? $_read_more_typography['text-align'] : 'left';
$event_readmore_text_transform = isset($_read_more_typography['text-transform']) ? $_read_more_typography['text-transform'] : 'none';

$event_content_margin        = isset($eventful_event_content['event_content_margin']) ? $eventful_event_content['event_content_margin'] : array();
$event_content_margin_top = !empty($event_content_margin['top']) ? $event_content_margin['top'] : '0';
$event_content_margin_right = !empty($event_content_margin['right']) ? $event_content_margin['right'] : '0';
$event_content_margin_bottom = !empty($event_content_margin['bottom']) ? $event_content_margin['bottom'] : '15';
$event_content_margin_left = !empty($event_content_margin['left']) ? $event_content_margin['left'] : '0';
$event_content_margin = "{$event_content_margin_top}px {$event_content_margin_right}px {$event_content_margin_bottom}px {$event_content_margin_left}px;";
$readmore_typography = '';
if ($event_readmore_font_family) {
    $readmore_typography = "--event_readmore_font_family: $event_readmore_font_family; --event_readmore_font_weight: $event_readmore_font_weight; --event_readmore_font_style: $event_readmore_font_style";
}

$read_more_type = isset($eventful_event_content['read_more_type']) ? $eventful_event_content['read_more_type'] : '';
$readmore_color_button = isset($eventful_event_content['readmore_color_button']) ? $eventful_event_content['readmore_color_button'] : '';
$read_more_color_text = isset($readmore_color_button['text']) ? $readmore_color_button['text'] : '#111111';
$read_more_color_hover_text = isset($readmore_color_button['hover_text']) ? $readmore_color_button['hover_text'] : '#ffffff';
$read_more_color_bg = isset($readmore_color_button['bg']) ? $readmore_color_button['bg'] : 'transparent';
$read_more_color_hover_bg = isset($readmore_color_button['hover_bg']) ? $readmore_color_button['hover_bg'] : '#222222';

$readmore_color_text = isset($eventful_event_content['readmore_color_text']) ? $eventful_event_content['readmore_color_text'] : '';
$readmore_color_text_color = isset($readmore_color_text['color']) ? $readmore_color_text['color'] : '#111111';
$read_more_color_text_hover_color = isset($readmore_color_text['hover_color']) ? $readmore_color_text['hover_color'] : '#222222';

if ($read_more_type === 'button') {
    $read_more_color = "--read_more_color_text: $read_more_color_text; --read_more_color_hover_text: $read_more_color_hover_text; --read_more_color_bg: $read_more_color_bg; --read_more_color_hover_bg: $read_more_color_hover_bg;";
} else {
    $read_more_color = "--read_more_color_text: $readmore_color_text_color; --read_more_color_hover_text: $read_more_color_text_hover_color;";
}

if ('text_link' === $read_more_type) {
    if ('popup' === $eventful_page_link_type) { ?>
        <a style="<?php echo esc_attr($read_more_color); ?>" class="popup-modal eventful__item__link" target="<?php echo esc_attr($readmore_target); ?>" <?php echo esc_html($eventful_link_rel_text); ?>><?php echo esc_html($eventful_read_label); ?></a>
    <?php } elseif ('none' === $eventful_page_link_type) { ?>
        <a style="<?php echo esc_attr($read_more_color); ?>" class="eventful__item__link" target="<?php echo esc_attr($readmore_target); ?>" <?php echo esc_html($eventful_link_rel_text); ?>><?php echo esc_html($eventful_read_label); ?></a>
    <?php } else { ?>
        <a style="<?php echo esc_attr($read_more_color); ?>" class="eventful__item__link" target="<?php echo esc_attr($readmore_target); ?>" ta rel="<?php echo esc_attr($eventful_link_rel); ?>" href="<?php the_permalink($event); ?>" <?php echo esc_html($eventful_link_rel_text); ?>>
            <?php echo esc_html($eventful_read_label); ?> </a>
    <?php }
} else {
    echo '<div class="eventful__item__readmore"
    style="
    --read_more_btn_border: ' . esc_attr($read_more_btn_border) . ';
    --border_hover_color: ' . esc_attr($border_hover_color) . ';
    --border_radius: ' . esc_attr($border_radius) . 'px;
    --readmore_padding: ' . esc_attr($readmore_padding) . ';
    --event_readmore_margin: ' . esc_attr($event_readmore_margin) . ';
    --event_readmore_color: ' . esc_attr($event_readmore_color) . ';
    ' . wp_kses_post($readmore_typography) . '
    --event_readmore_subset: ' . esc_attr($event_readmore_subset) . ';
    --event_readmore_font_size: ' . esc_attr($event_readmore_font_size) . 'px;
    --event_readmore_tablet_font_size: ' . esc_attr($event_readmore_tablet_font_size) . 'px;
    --event_readmore_mobile_font_size: ' . esc_attr($event_readmore_mobile_font_size) . 'px;
    --event_readmore_line_height: ' . esc_attr($event_readmore_line_height) . 'px;
    --event_readmore_tablet_line_height: ' . esc_attr($event_readmore_tablet_line_height) . 'px;
    --event_readmore_mobile_line_height: ' . esc_attr($event_readmore_mobile_line_height) . 'px;
    --event_readmore_letter_spacing: ' . esc_attr($event_readmore_letter_spacing) . 'px;
    --event_readmore_text_align: ' . esc_attr($event_readmore_text_align) . ';
    --event_readmore_text_transform: ' . esc_attr($event_readmore_text_transform) . ';
    --event_content_margin: ' . esc_attr($event_content_margin) . ';
    ' . wp_kses_post($read_more_color) . '
    "
>';
    if ('popup' === $eventful_page_link_type) { ?>
        <a class="popup-modal eventful__item__btn" href="<?php the_permalink($event); ?>" target="<?php echo esc_attr($readmore_target); ?>" <?php echo esc_html($eventful_link_rel_text); ?>><?php echo esc_html($eventful_read_label); ?></a>
    <?php } elseif ('none' === $eventful_page_link_type) { ?>
        <a class="eventful__item__btn" target="<?php echo esc_attr($readmore_target); ?>" <?php echo esc_html($eventful_link_rel_text); ?>><?php echo esc_html($eventful_read_label); ?></a>
    <?php } else { ?>
        <a class="eventful__item__btn" target="<?php echo esc_attr($readmore_target); ?>" href="<?php the_permalink($event); ?>" <?php echo esc_html($eventful_link_rel_text); ?>><?php echo esc_html($eventful_read_label); ?></a>
<?php }
    echo '</div>';
}
