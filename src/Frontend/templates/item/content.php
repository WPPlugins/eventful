<?php
/**
 * Content
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/item/content.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */
use ThemeAtelier\Eventful\Helpers\EventfulFunctions;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

?>
<div class="eventful__item__content">
	<?php
	if ( $show_post_content ) {

		echo wp_kses( EventfulFunctions::eventful_content( $post_content_setting, $eventful_content_type, $post ), apply_filters( 'eventful_allowed_tags', EventfulFunctions::allowed_tags() ) );
	}
	?>
</div>
