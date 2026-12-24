<?php
/**
 * Day view: all-day / multi-day events first, then by start time.
 * Override: {theme}/eventful/standalone/day.php
 *
 * @var \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Template;

defined( 'ABSPATH' ) || exit;

$events = $view->events();
if ( ! $events ) :
	?>
	<p class="eventful-events__notice"><?php echo esc_html( '' !== $view->keyword ? sprintf( /* translators: %s: keyword */ __( 'There were no results found for "%s" on this day.', 'eventful' ), $view->keyword ) : __( 'No events scheduled for this day.', 'eventful' ) ); ?></p>
	<?php
	return;
endif;

$groups = array();
foreach ( $events as $event ) {
	$long = Event_Writer::truthy( get_post_meta( $event->ID, Ids::eventful( 'META_ALL_DAY' ), true ) ) || Events::start_date( $event->ID, false, 'Y-m-d' ) !== $view->day();
	$key  = $long ? '' : Events::start_date( $event->ID, false, 'H:i' );
	$groups[ $key ][] = $event;
}
ksort( $groups, SORT_STRING );
foreach ( $groups as $time => $group ) :
	?>
	<h3 class="eventful-events__time-separator">
		<?php echo esc_html( '' === $time ? __( 'All Day', 'eventful' ) : date_i18n( (string) get_option( 'time_format', 'g:i a' ), strtotime( '2000-01-01 ' . $time . ' UTC' ) ) ); ?>
	</h3>
	<?php foreach ( $group as $event ) : ?>
		<?php echo Template::render( 'event-card', array( 'event' => $event, 'context' => 'day' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
	<?php endforeach; ?>
<?php endforeach; ?>
