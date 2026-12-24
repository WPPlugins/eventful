<?php
/**
 * Subscribe / export links under a view.
 * Override: {theme}/eventful/standalone/subscribe.php
 *
 * @var \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Standalone\Calendar_Links;

defined( 'ABSPATH' ) || exit;

$feed  = $view->ical_url();
$links = Calendar_Links::subscribe( $feed );
?>
<div class="eventful-events__subscribe">
	<details>
		<summary><?php esc_html_e( 'Subscribe to calendar', 'eventful' ); ?></summary>
		<ul>
			<li><a href="<?php echo esc_url( $links['google'] ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'Google Calendar', 'eventful' ); ?></a></li>
			<li><a href="<?php echo esc_url( $links['webcal'], array( 'webcal', 'http', 'https' ) ); ?>" rel="nofollow"><?php esc_html_e( 'iCalendar', 'eventful' ); ?></a></li>
			<li><a href="<?php echo esc_url( $links['outlook_365'] ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'Outlook 365', 'eventful' ); ?></a></li>
			<li><a href="<?php echo esc_url( $links['outlook_live'] ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'Outlook Live', 'eventful' ); ?></a></li>
			<li><a href="<?php echo esc_url( $feed ); ?>" rel="nofollow" download><?php esc_html_e( 'Export .ics file', 'eventful' ); ?></a></li>
		</ul>
	</details>
</div>
