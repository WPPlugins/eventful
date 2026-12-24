<?php
/**
 * One event in the list and day views.
 * Override: {theme}/eventful/standalone/event-card.php
 *
 * @var \WP_Post $event
 * @var string   $context list|day
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;

defined( 'ABSPATH' ) || exit;

$eid      = $event->ID;
$status   = Format::status_label( $eid );
$cost     = Format::cost( $eid );
$venue    = (int) get_post_meta( $eid, Ids::eventful( 'META_VENUE_ID' ), true );
$featured = '1' === get_post_meta( $eid, Ids::eventful( 'META_FEATURED' ), true );
?>
<article class="eventful-event<?php echo $featured ? ' eventful-event--featured' : ''; ?><?php echo $status ? ' eventful-event--' . esc_attr( (string) get_post_meta( $eid, Ids::eventful( 'META_STATUS' ), true ) ) : ''; ?>" id="eventful-event-<?php echo esc_attr( $eid ); ?>">
	<?php if ( 'list' === $context ) : ?>
		<div class="eventful-event__date" aria-hidden="true">
			<span class="eventful-event__weekday"><?php echo esc_html( Events::start_date( $eid, false, 'D' ) ); ?></span>
			<span class="eventful-event__day"><?php echo esc_html( Events::start_date( $eid, false, 'j' ) ); ?></span>
		</div>
	<?php endif; ?>
	<div class="eventful-event__main">
		<p class="eventful-event__when">
			<?php if ( $featured ) : ?><span class="eventful-event__badge"><?php esc_html_e( 'Featured', 'eventful' ); ?></span><?php endif; ?><?php echo Format::badges( $eid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Format. ?>
			<time datetime="<?php echo esc_attr( Events::start_date( $eid, false, 'Y-m-d' ) ); ?>"><?php echo esc_html( Format::schedule( $eid, $context ) ); ?></time>
		</p>
		<h3 class="eventful-event__title">
			<?php if ( $status ) : ?><span class="eventful-event__status"><?php echo esc_html( $status ); ?>:</span> <?php endif; ?>
			<a href="<?php echo esc_url( get_permalink( $event ) ); ?>" rel="bookmark"><?php echo esc_html( get_the_title( $event ) ); ?></a>
		</h3>
		<?php if ( $venue ) : ?>
			<address class="eventful-event__venue">
				<span class="eventful-event__venue-name"><?php echo esc_html( get_the_title( $venue ) ); ?></span>
				<?php $addr = trim( implode( ', ', array_filter( array( (string) get_post_meta( $venue, Ids::eventful( 'VENUE_ADDRESS' ), true ), (string) get_post_meta( $venue, Ids::eventful( 'VENUE_CITY' ), true ) ) ) ) ); ?>
				<?php if ( '' !== $addr ) : ?><span class="eventful-event__venue-address"><?php echo esc_html( $addr ); ?></span><?php endif; ?>
			</address>
		<?php endif; ?>
		<?php if ( has_excerpt( $event ) || '' !== trim( (string) $event->post_content ) ) : ?>
			<div class="eventful-event__excerpt"><?php echo wp_kses_post( wpautop( get_the_excerpt( $event ) ) ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $cost ) : ?>
			<p class="eventful-event__cost"><?php echo wp_kses_post( $cost ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( has_post_thumbnail( $event ) ) : ?>
		<a class="eventful-event__image" href="<?php echo esc_url( get_permalink( $event ) ); ?>" tabindex="-1" aria-hidden="true"><?php echo get_the_post_thumbnail( $event, 'medium_large' ); ?></a>
	<?php endif; ?>
</article>
