<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template files are included from inside a method, so these variables are local, not globals. Their names are part of the theme-override contract.

/**
 * Social share
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/item/social-share.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

$template_style   = isset($options['template_style']) ? $options['template_style'] : 'custom';
$eventful_event_social_share   = EventfulFunctions::eventful_metabox_value('eventful_event_social_share', $sorter);
$social_share_media   = EventfulFunctions::eventful_metabox_value('social_sharing_media', $eventful_event_social_share);
$social_icon_shape    = EventfulFunctions::eventful_metabox_value('social_icon_shape', $eventful_event_social_share);
$show_social_media    = EventfulFunctions::eventful_metabox_value('show_social_media', $eventful_event_social_share);

$event_social_share_margin = EventfulFunctions::eventful_metabox_value('social_margin', $eventful_event_social_share);
$event_social_share_margin_top = EventfulFunctions::eventful_metabox_value('top', $event_social_share_margin);
$event_social_share_margin_right = EventfulFunctions::eventful_metabox_value('right', $event_social_share_margin);
$event_social_share_margin_bottom = EventfulFunctions::eventful_metabox_value('bottom', $event_social_share_margin);
$event_social_share_margin_left = EventfulFunctions::eventful_metabox_value('left', $event_social_share_margin);
if ('custom' === $template_style) {
	$event_social_share_margin = "{$event_social_share_margin_top}px {$event_social_share_margin_right}px {$event_social_share_margin_bottom}px {$event_social_share_margin_left}px;";
} else {
	$event_social_share_margin = '';
}

$social_icon_custom_color = EventfulFunctions::eventful_metabox_value('social_icon_custom_color', $eventful_event_social_share);
$social_position = EventfulFunctions::eventful_metabox_value('social_position', $eventful_event_social_share);

// The row is a flex box, so text-align never moved the icons: map Alignment to justify-content. "Inherit" follows
// the card's text alignment, so that row is laid out inline instead (PLUGIN-ISSUES #29, 2026-11-30).
$social_justify = array('left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end');
$social_justify = isset($social_justify[$social_position]) ? $social_justify[$social_position] : '';
$social_inherit_class = $social_justify ? '' : ' social-inherit';
if ($show_social_media && !empty($social_share_media) && is_array($social_share_media)) {
	echo '<div class="eventful__item__social-share' . esc_attr($social_inherit_class) . '"
style="
--event_social_share_margin: ' . esc_attr($event_social_share_margin) . ';
--social_position: ' . esc_attr($social_position) . ';
' . ($social_justify ? '--social_justify: ' . esc_attr($social_justify) . ';' : '') . '
"
>';
	do_action('eventful_add_first_socials');
	// One link per service, built by EventfulFunctions::share_url() (encoded URL and title). The popup opens the
	// link's own href, so the event title never goes into JavaScript (PLUGIN-ISSUES #24, 2026-11-30).
	$eventful_share_services = array(
		'facebook' => array('Facebook', 'facebook', 'icofont-facebook'),
		'twitter' => array('Twitter', 'twitter', 'icofont-twitter'),
		'linkedIn' => array('linkedIn', 'linkedin', 'icofont-linkedin'),
		'pinterest' => array('Pinterest', 'pinterest', 'icofont-pinterest'),
		'email' => array('Email', 'envelope', 'icofont-envelope'),
		'instagram' => array('Instagram', 'instagram', 'icofont-instagram'),
		'whatsapp' => array('WhatsApp', 'whatsapp', 'icofont-brand-whatsapp'),
		'reddit' => array('Reddit', 'reddit', 'icofont-reddit'),
		'tumblr' => array('tumblr', 'tumblr', 'icofont-tumblr'),
		'digg' => array('digg', 'digg', 'icofont-digg'),
		'vk' => array('VK', 'vk', 'icofont-vk'),
		'xing' => array('Xing', 'xing', 'icofont-xing'),
		'pocket' => array('Pocket', 'pocket', 'icofont-brand-target'),
	);
	foreach ($social_share_media as $style_key => $style_value) {
		if (!isset($eventful_share_services[$style_value])) {
			continue;
		}
		list($eventful_share_label, $eventful_share_class, $eventful_share_icon) = $eventful_share_services[$style_value];
		$eventful_share_href  = EventfulFunctions::share_url($style_value, $event);
		$eventful_share_popup = 'email' === $style_value ? '' : ' onClick="window.open(this.href, \'eventful-share\', \'width=600,height=500,left=\'+(screen.availWidth/2-300)+\',top=\'+(screen.availHeight/2-250)); return false;"';
		echo '<a rel="nofollow noopener" title="' . esc_attr($eventful_share_label) . '" href="' . esc_url($eventful_share_href) . '"' . $eventful_share_popup . ' class="eventful-social-icon eventful-' . esc_attr($eventful_share_class) . ' ' . esc_attr($social_icon_shape) . '"><i class="' . esc_attr($eventful_share_icon) . '" aria-hidden="true"></i></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $eventful_share_popup is a fixed string
	}
	do_action('eventful_add_last_socials');
	?>
	</div>
<?php }
