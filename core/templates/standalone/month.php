<?php
/**
 * Month view grid.
 * Override: {theme}/eventful/standalone/month.php
 *
 * @var \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;

defined( 'ABSPATH' ) || exit;

global $wp_locale;
$grid = $view->grid();
$sow  = (int) get_option( 'start_of_week', 1 );
?>
<table class="eventful-month">
	<caption class="screen-reader-text"><?php echo esc_html( $view->heading() ); ?></caption>
	<thead>
		<tr>
			<?php for ( $i = 0; $i < 7; $i++ ) : ?>
				<?php $wd = ( $sow + $i ) % 7; ?>
				<th scope="col"><abbr title="<?php echo esc_attr( $wp_locale->get_weekday( $wd ) ); ?>"><?php echo esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $wd ) ) ); ?></abbr></th>
			<?php endfor; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $grid as $week ) : ?>
			<tr>
				<?php foreach ( $week as $day ) : ?>
					<?php
					$classes = array( 'eventful-month__day' );
					$classes[] = $day['in_month'] ? 'is-in-month' : 'is-other-month';
					if ( $day['today'] ) {
						$classes[] = 'is-today';
					}
					if ( $day['past'] ) {
						$classes[] = 'is-past';
					}
					$day_url = $view->url( array( 'view' => 'day', 'date' => $day['date'], 'page' => 1, 'past' => false ) );
					?>
					<td class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
						<?php if ( $day['events'] ) : ?>
							<a class="eventful-month__date" href="<?php echo esc_url( $day_url ); ?>"><time datetime="<?php echo esc_attr( $day['date'] ); ?>"><?php echo esc_html( (string) (int) substr( $day['date'], 8, 2 ) ); ?></time></a>
						<?php else : ?>
							<span class="eventful-month__date"><time datetime="<?php echo esc_attr( $day['date'] ); ?>"><?php echo esc_html( (string) (int) substr( $day['date'], 8, 2 ) ); ?></time></span>
						<?php endif; ?>
						<?php if ( $day['events'] ) : ?>
							<ul class="eventful-month__events">
								<?php foreach ( $day['events'] as $event ) : ?>
									<?php
									$all_day = Event_Writer::truthy( get_post_meta( $event->ID, Ids::eventful( 'META_ALL_DAY' ), true ) );
									$long    = $all_day || Events::is_multiday( $event->ID );
									?>
									<li class="eventful-month__event<?php echo $long ? ' is-multiday' : ''; ?><?php echo '1' === get_post_meta( $event->ID, Ids::eventful( 'META_FEATURED' ), true ) ? ' is-featured' : ''; ?>">
										<?php if ( ! $all_day && Events::start_date( $event->ID, false, 'Y-m-d' ) === $day['date'] ) : ?>
											<span class="eventful-month__time"><?php echo esc_html( Events::start_date( $event->ID, false, (string) get_option( 'time_format', 'g:i a' ) ) ); ?></span>
										<?php endif; ?>
										<a href="<?php echo esc_url( get_permalink( $event ) ); ?>"><?php echo esc_html( get_the_title( $event ) ); ?></a>
									<?php echo Format::badges( $event->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Format. ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php if ( $day['more'] ) : ?>
							<a class="eventful-month__more" href="<?php echo esc_url( $day_url ); ?>">
								<?php /* translators: %d: number of more events */ echo esc_html( sprintf( _n( '+ %d More', '+ %d More', $day['more'], 'eventful' ), $day['more'] ) ); ?>
							</a>
						<?php endif; ?>
					</td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
