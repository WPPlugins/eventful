<?php

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulLoopHtml;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;

/**
 *  List view file
 *
 * This template can be overridden by copying it to yourtheme/eventful-pro/templates/list.php
 *
 * @package    eventful-pro
 * @subpackage eventful-pro/Frontend/templates
 */

if (!defined('ABSPATH')) {
	exit;
}

$g_option                  = get_option( 'eventful_settings' );
$responsive_screen_setting = isset( $g_option['responsive_screen_setting'] ) ? $g_option['responsive_screen_setting'] : '';
$desktop_screen_size           = isset( $responsive_screen_setting ['desktop'] ) ? $responsive_screen_setting ['desktop'] : '1200';
$tablet_screen_size            = isset( $responsive_screen_setting ['tablet'] ) ? $responsive_screen_setting ['tablet'] : '992';
$mobile_land_screen_size       = isset( $responsive_screen_setting ['mobile_landscape'] ) ? $responsive_screen_setting ['mobile_landscape'] : '768';
$mobile_screen_size            = isset( $responsive_screen_setting ['mobile'] ) ? $responsive_screen_setting ['mobile'] : '576';
?>
<div id="eventful_<?php echo esc_attr($eventful_gl_id); ?>" class="<?php self::eventful_wrapper_classes($options, $layout_preset, $eventful_gl_id, $item_same_height_class); ?>" <?php self::wrapper_data($pagination_type, $pagination_type_mobile, $eventful_gl_id); ?> data-sid="<?php echo esc_attr($eventful_gl_id); ?>" data-lang="<?php echo esc_attr($ta_eventful_lang); ?>"
style="
--desktop_screen_size: <?php echo esc_attr($desktop_screen_size) ?>px;
--tablet_screen_size: <?php echo esc_attr($tablet_screen_size) ?>px;
--mobile_land_screen_size: <?php echo esc_attr($mobile_land_screen_size) ?>px;
--mobile_screen_size: <?php echo esc_attr($mobile_screen_size) ?>px;
"
>
	<?php
	EventfulLoopHtml::eventful_section_title($options,$section_title, $show_section_title);
	EventfulLoopHtml::eventful_preloader($show_preloader);
	?>
	<?php require EventfulFunctions::eventful_locate_template('filter-bar.php'); ?>
	<div class="eventful" style="<?php echo esc_attr($item_style_var) ?>">
		<div class="ta-row">
			<?php self::eventful_get_posts($options, $layout_preset, $event_content_sorter, $eventful_query, $eventful_gl_id); ?>
		</div>
	</div>
	<?php require EventfulFunctions::eventful_locate_template('pagination.php'); ?>
</div>