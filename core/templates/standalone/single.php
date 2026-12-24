<?php
/**
 * Single event: details around the event content.
 * Override: {theme}/eventful/standalone/single.php
 *
 * @var \WP_Post $event
 * @var string   $content  The event's content (already filtered).
 * @var array    $adjacent [ 'prev' => ?WP_Post, 'next' => ?WP_Post ].
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Calendar_Links;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Template;
use ThemeAtelier\EventfulCore\Standalone\Settings;

defined( 'ABSPATH' ) || exit;

$eid     = $event->ID;
$status  = (string) get_post_meta( $eid, Ids::eventful( 'META_STATUS' ), true );
$reason  = (string) get_post_meta( $eid, Ids::eventful( 'META_STATUS_REASON' ), true );
$cost    = Format::cost( $eid );
$venue   = (int) get_post_meta( $eid, Ids::eventful( 'META_VENUE_ID' ), true );
/**
 * The venues shown on the event page (Eventful Pro: every venue of an event
 * with more than one).
 *
 * @param int[] $venues Venue IDs (the first venue).
 * @param int   $eid    Event ID.
 */
$venues  = array_values( array_filter( array_map( 'absint', (array) apply_filters( 'eventful_standalone_event_venues', $venue ? array( $venue ) : array(), $eid ) ) ) );
$orgs    = Events::organizer_ids( $eid );
$map     = Format::map_embed_url( $eid );
?>
<div class="eventful-single">
	<?php echo wp_kses_post( (string) Settings::get( 'before_html' ) ); ?>
	<p class="eventful-single__back"><a href="<?php echo esc_url( Events::archive_url() ); ?>">&laquo; <?php esc_html_e( 'All Events', 'eventful' ); ?></a></p>
	<?php if ( Events::is_past( $eid ) ) : ?>
		<p class="eventful-single__notice"><?php esc_html_e( 'This event has passed.', 'eventful' ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== Format::status_label( $eid ) ) : ?>
		<div class="eventful-single__status eventful-single__status--<?php echo esc_attr( $status ); ?>">
			<strong><?php echo esc_html( Format::status_label( $eid ) ); ?></strong>
			<?php if ( '' !== $reason ) : ?><span><?php echo esc_html( $reason ); ?></span><?php endif; ?>
		</div>
	<?php endif; ?>
	<p class="eventful-single__schedule">
		<time datetime="<?php echo esc_attr( Events::start_date( $eid, false, 'Y-m-d' ) ); ?>"><?php echo esc_html( Format::schedule( $eid, 'single' ) ); ?></time>
		<?php if ( '' !== $cost ) : ?><span class="eventful-single__cost"><?php echo wp_kses_post( $cost ); ?></span><?php endif; ?>
	</p>

	<div class="eventful-single__content"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- the post content, filtered by the_content. ?></div>

	<div class="eventful-single__links">
		<a href="<?php echo esc_url( Calendar_Links::google( $eid ) ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'Google Calendar', 'eventful' ); ?></a>
		<a href="<?php echo esc_url( Calendar_Links::ical( $eid ) ); ?>" rel="nofollow" download><?php esc_html_e( 'iCalendar', 'eventful' ); ?></a>
		<a href="<?php echo esc_url( Calendar_Links::outlook( $eid, 'office' ) ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'Outlook 365', 'eventful' ); ?></a>
		<a href="<?php echo esc_url( Calendar_Links::outlook( $eid, 'live' ) ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'Outlook Live', 'eventful' ); ?></a>
	</div>

	<div class="eventful-single__meta">
		<?php echo Template::render( 'details', array( 'event' => $event ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>

		<?php if ( $orgs ) : ?>
			<section class="eventful-single__organizers">
				<h2><?php echo esc_html( _n( 'Organizer', 'Organizers', count( $orgs ), 'eventful' ) ); ?></h2>
				<?php foreach ( $orgs as $org ) : ?>
					<?php
					$phone = (string) get_post_meta( $org, Ids::eventful( 'ORGANIZER_PHONE' ), true );
					$email = (string) get_post_meta( $org, Ids::eventful( 'ORGANIZER_EMAIL' ), true );
					$site  = (string) get_post_meta( $org, Ids::eventful( 'ORGANIZER_WEBSITE' ), true );
					/**
					 * Which organizer contact details the event page shows (Eventful
					 * Pro's organizer display settings).
					 *
					 * @param bool[] $shown { phone, email }.
					 * @param int    $org   Organizer ID.
					 */
					$shown = (array) apply_filters( 'eventful_standalone_organizer_contact', array( 'phone' => true, 'email' => true ), $org );
					$phone = empty( $shown['phone'] ) ? '' : $phone;
					$email = empty( $shown['email'] ) ? '' : $email;
					?>
					<dl class="eventful-single__organizer">
						<dt class="screen-reader-text"><?php esc_html_e( 'Name:', 'eventful' ); ?></dt>
						<dd class="eventful-single__organizer-name"><?php echo Format::linked_name( $org ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Format. ?></dd>
						<?php if ( '' !== $phone ) : ?><dt><?php esc_html_e( 'Phone:', 'eventful' ); ?></dt><dd><?php echo esc_html( $phone ); ?></dd><?php endif; ?>
						<?php if ( '' !== $email ) : ?><dt><?php esc_html_e( 'Email:', 'eventful' ); ?></dt><dd><a href="<?php echo esc_url( 'mailto:' . antispambot( $email ) ); ?>"><?php echo esc_html( antispambot( $email ) ); ?></a></dd><?php endif; ?>
						<?php if ( '' !== $site ) : ?><dt><?php esc_html_e( 'Website:', 'eventful' ); ?></dt><dd><a href="<?php echo esc_url( $site ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $site ); ?></a></dd><?php endif; ?>
					</dl>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>

		<?php foreach ( $venues as $venue ) : ?>
			<?php
			$address = Events::full_address( $venue );
			$phone   = (string) get_post_meta( $venue, Ids::eventful( 'VENUE_PHONE' ), true );
			$site    = (string) get_post_meta( $venue, Ids::eventful( 'VENUE_URL' ), true );
			?>
			<section class="eventful-single__venue">
				<h2><?php echo esc_html( count( $venues ) > 1 ? sprintf( /* translators: 1: venue number, 2: number of venues. */ __( 'Venue %1$d of %2$d', 'eventful' ), array_search( $venue, $venues, true ) + 1, count( $venues ) ) : __( 'Venue', 'eventful' ) ); ?></h2>
				<dl>
					<dd class="eventful-single__venue-name"><?php echo Format::linked_name( $venue ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Format. ?></dd>
					<?php if ( '' !== trim( wp_strip_all_tags( (string) $address ) ) ) : ?>
						<dd class="eventful-single__venue-address">
							<address><?php echo wp_kses_post( $address ); ?></address>
							<?php if ( Format::show_map_link( $eid ) ) : ?>
								<a href="<?php echo esc_url( Events::map_link( $venue ) ); ?>" target="_blank" rel="noopener noreferrer">+ <?php esc_html_e( 'Google Map', 'eventful' ); ?></a>
							<?php endif; ?>
						</dd>
					<?php endif; ?>
					<?php if ( '' !== $phone ) : ?><dt><?php esc_html_e( 'Phone:', 'eventful' ); ?></dt><dd><?php echo esc_html( $phone ); ?></dd><?php endif; ?>
					<?php if ( '' !== $site ) : ?><dt><?php esc_html_e( 'Website:', 'eventful' ); ?></dt><dd><a href="<?php echo esc_url( $site ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $site ); ?></a></dd><?php endif; ?>
				</dl>
			</section>
		<?php
		endforeach;
		/**
		 * Inside the details area, after the venue (Eventful Pro's additional
		 * fields). Print a <section> like the ones above.
		 *
		 * @param int $eid Event ID.
		 */
		do_action( 'eventful_standalone_single_meta', $eid );
		?>
	</div>

	<?php if ( '' !== $map ) : ?>
		<div class="eventful-single__map">
			<iframe title="<?php echo esc_attr( sprintf( /* translators: %s: venue name */ __( 'Map of %s', 'eventful' ), get_the_title( $venue ) ) ); ?>" src="<?php echo esc_url( $map ); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
		</div>
	<?php endif; ?>

	<?php
	/**
	 * After the single event details (Replace Layout's Related Events slot).
	 *
	 * @param int $eid Event ID.
	 */
	do_action( 'eventful_standalone_single_after_details', $eid );
	?>

	<?php if ( $adjacent['prev'] || $adjacent['next'] ) : ?>
		<nav class="eventful-single__nav" aria-label="<?php esc_attr_e( 'Event navigation', 'eventful' ); ?>">
			<?php if ( $adjacent['prev'] ) : ?><a rel="prev" href="<?php echo esc_url( get_permalink( $adjacent['prev'] ) ); ?>">&laquo; <?php echo esc_html( get_the_title( $adjacent['prev'] ) ); ?></a><?php endif; ?>
			<?php if ( $adjacent['next'] ) : ?><a rel="next" href="<?php echo esc_url( get_permalink( $adjacent['next'] ) ); ?>"><?php echo esc_html( get_the_title( $adjacent['next'] ) ); ?> &raquo;</a><?php endif; ?>
		</nav>
	<?php endif; ?>
	<?php echo wp_kses_post( (string) Settings::get( 'after_html' ) ); ?>
</div>
