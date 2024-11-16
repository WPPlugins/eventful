<?php
/**
 * Meta
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/item/event-fildes.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */
use ThemeAtelier\Eventful\Helpers\EventfulFunctions;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

 echo '<div class="eventful__item--meta event_meta">';

 EventfulFunctions::eventful_get_event_fildes( $post, $event_fildes_fields, $visitor_count, $_event_meta_separator, $is_table );

echo '</div>';
