<?php
/**
 * List view (upcoming or past), grouped by month.
 * Override: {theme}/eventful/standalone/list.php
 *
 * @var \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Template;
use ThemeAtelier\EventfulCore\Standalone\Settings;

defined( 'ABSPATH' ) || exit;

$events = $view->events();
if ( ! $events ) :
	$latest = $view->latest_past();
	?>
	<p class="eventful-events__notice">
		<?php
		if ( '' !== $view->keyword ) {
			/* translators: %s: search keyword */
			echo esc_html( sprintf( __( 'There were no results found for "%s".', 'eventful' ), $view->keyword ) );
		} elseif ( $view->past ) {
			esc_html_e( 'There are no past events.', 'eventful' );
		} else {
			esc_html_e( 'There are no upcoming events.', 'eventful' );
		}
		?>
	</p>
	<?php if ( $latest ) : ?>
		<section class="eventful-events__latest-past">
			<h3 class="eventful-events__subheading"><?php esc_html_e( 'Latest Past Events', 'eventful' ); ?></h3>
			<?php foreach ( $latest as $event ) : ?>
				<?php echo Template::render( 'event-card', array( 'event' => $event, 'context' => 'list' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
	<?php
	return;
endif;

$month = '';
foreach ( $events as $event ) :
	$this_month = Events::start_date( $event->ID, false, 'Y-m' );
	if ( $this_month !== $month ) :
		$month = $this_month;
		?>
		<h3 class="eventful-events__month-separator"><time datetime="<?php echo esc_attr( $month ); ?>"><?php echo esc_html( date_i18n( (string) Settings::get( 'month_year', 'F Y' ), strtotime( $month . '-01 UTC' ) ) ); ?></time></h3>
	<?php endif; ?>
	<?php echo Template::render( 'event-card', array( 'event' => $event, 'context' => 'list' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
<?php endforeach; ?>
