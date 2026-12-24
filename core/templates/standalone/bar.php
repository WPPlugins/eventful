<?php
/**
 * Events bar: keyword search, date, view switcher, Today. Plain GET form.
 * Override: {theme}/eventful/standalone/bar.php
 *
 * @var \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Standalone\Frontend\View;

defined( 'ABSPATH' ) || exit;

if ( 'month' === $view->kind() ) {
	$date_type  = 'month';
	$date_value = $view->month();
} elseif ( in_array( $view->kind(), array( 'day', 'week' ), true ) ) {
	$date_type  = 'date';
	$date_value = $view->day();
} else {
	$date_type  = 'date';
	$date_value = $view->bar_date;
}
$action = $view->url( array( 'date' => '', 'page' => 1, 'past' => false, 'keep' => false ) );
?>
<div class="eventful-events__bar">
	<form class="eventful-events__search" method="get" action="<?php echo esc_url( $action ); ?>" role="search">
		<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
			<?php foreach ( wp_parse_args( (string) wp_parse_url( $action, PHP_URL_QUERY ) ) as $k => $v ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
			<?php endforeach; ?>
		<?php endif; ?>
		<label class="eventful-events__field">
			<span class="screen-reader-text"><?php esc_html_e( 'Search for events', 'eventful' ); ?></span>
			<input type="search" name="tribe-bar-search" value="<?php echo esc_attr( $view->keyword ); ?>" placeholder="<?php esc_attr_e( 'Search for events', 'eventful' ); ?>">
		</label>
		<label class="eventful-events__field eventful-events__field--date">
			<span class="screen-reader-text"><?php esc_html_e( 'Date', 'eventful' ); ?></span>
			<input type="<?php echo esc_attr( $date_type ); ?>" name="tribe-bar-date" value="<?php echo esc_attr( $date_value ); ?>">
		</label>
		<?php
		/**
		 * More fields in the events bar's search form, before its button
		 * (Eventful Pro: location search).
		 *
		 * @param \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view The view.
		 */
		do_action( 'eventful_standalone_bar_fields', $view );
		?><button type="submit" class="eventful-events__button"><?php esc_html_e( 'Find Events', 'eventful' ); ?></button>
	</form>
	<div class="eventful-events__tools">
		<a class="eventful-events__today" href="<?php echo esc_url( $view->today_url() ); ?>"><?php esc_html_e( 'Today', 'eventful' ); ?></a>
		<?php if ( count( View::enabled_views() ) > 1 ) : ?>
			<nav class="eventful-events__views" aria-label="<?php esc_attr_e( 'Event views', 'eventful' ); ?>">
				<?php foreach ( View::enabled_views() as $slug ) : ?>
					<a href="<?php echo esc_url( $view->url( array( 'view' => $slug, 'date' => '', 'page' => 1, 'past' => false ) ) ); ?>" class="eventful-events__view<?php echo $slug === $view->slug ? ' is-current' : ''; ?>"<?php echo $slug === $view->slug ? ' aria-current="page"' : ''; ?>><?php echo esc_html( View::label( $slug ) ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
	</div>
</div>
