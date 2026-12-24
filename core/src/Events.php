<?php
/**
 * Events — the static entry point Eventful code uses for event data.
 *
 *     use ThemeAtelier\EventfulCore\Events;
 *     $date = Events::start_date( $event->ID, false, 'M j' );
 *
 * Every method forwards to the active Event_Source with the caller's
 * arguments untouched. In this release the source is always The Events
 * Calendar (Tec_Event_Source); a Standalone source arrives in a later phase.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

use ThemeAtelier\EventfulCore\Providers\Tec_Event_Source;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Events {

	/**
	 * The active source.
	 *
	 * @var Event_Source|null
	 */
	private static $source = null;

	/**
	 * The active event source.
	 *
	 * @return Event_Source
	 */
	public static function source() {
		if ( null === self::$source ) {
			// Standalone selected → Eventful's own data layer (it also reads
			// TEC-registered data if TEC is still active, ADR-2). Otherwise
			// (tec, pending, unclassified) → The Events Calendar.
			self::$source = Mode::STANDALONE === Mode::provider() ? new Providers\Standalone_Event_Source() : new Tec_Event_Source();
		}
		return self::$source;
	}

	/**
	 * Run a callback with a given source (the migration verification renders
	 * Eventful's copies before Standalone is selected).
	 *
	 * @param Event_Source $source   Source.
	 * @param callable     $callback Callback.
	 * @return mixed Callback result.
	 */
	public static function with_source( Event_Source $source, callable $callback ) {
		$prev         = self::$source;
		self::$source = $source;
		try {
			return $callback();
		} finally {
			self::$source = $prev;
		}
	}

	/**
	 * Reset the memoized source (tests and provider switches).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$source = null;
	}

	/**
	 * Whether the active source can serve events in this request.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return self::source()->is_ready();
	}

	/**
	 * Whether an optional feature is available (see Event_Source::supports()).
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public static function supports( $feature ) {
		return self::source()->supports( $feature );
	}

	/**
	 * Events matching WP_Query-style args (TEC-shaped in TEC mode).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function query( ...$args ) {
		return self::source()->query( ...$args );
	}

	/**
	 * Formatted start date: ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function start_date( ...$args ) {
		return self::source()->start_date( ...$args );
	}

	/**
	 * Formatted end date: ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function end_date( ...$args ) {
		return self::source()->end_date( ...$args );
	}

	/**
	 * Whether the event runs all day: ( $event = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function is_all_day( ...$args ) {
		return self::source()->is_all_day( ...$args );
	}

	/**
	 * Whether the event spans several days: ( $event = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function is_multiday( ...$args ) {
		return self::source()->is_multiday( ...$args );
	}

	/**
	 * Whether the event has ended: ( $event = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function is_past( ...$args ) {
		return self::source()->is_past( ...$args );
	}

	/**
	 * Event cost: ( $event = null, $with_currency_symbol = false ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function cost( ...$args ) {
		return self::source()->cost( ...$args );
	}

	/**
	 * Venue name: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function venue( ...$args ) {
		return self::source()->venue( ...$args );
	}

	/**
	 * Venue post ID: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function venue_id( ...$args ) {
		return self::source()->venue_id( ...$args );
	}

	/**
	 * Venue name/address/linked name parts: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function venue_details( ...$args ) {
		return self::source()->venue_details( ...$args );
	}

	/**
	 * Venue link (HTML, or URL when $full_link is false): ( $post_id = null, $full_link = true ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function venue_link( ...$args ) {
		return self::source()->venue_link( ...$args );
	}

	/**
	 * Street address: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function address( ...$args ) {
		return self::source()->address( ...$args );
	}

	/**
	 * City: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function city( ...$args ) {
		return self::source()->city( ...$args );
	}

	/**
	 * State or province: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function state_province( ...$args ) {
		return self::source()->state_province( ...$args );
	}

	/**
	 * Region (state or province by country): ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function region( ...$args ) {
		return self::source()->region( ...$args );
	}

	/**
	 * Postal code: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function zip( ...$args ) {
		return self::source()->zip( ...$args );
	}

	/**
	 * Country: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function country( ...$args ) {
		return self::source()->country( ...$args );
	}

	/**
	 * Venue phone: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function phone( ...$args ) {
		return self::source()->phone( ...$args );
	}

	/**
	 * Formatted full address (HTML): ( $post_id = null, $include_venue_name = false ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function full_address( ...$args ) {
		return self::source()->full_address( ...$args );
	}

	/**
	 * Google Maps URL for the venue: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function map_link( ...$args ) {
		return self::source()->map_link( ...$args );
	}

	/**
	 * Venue posts: ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function venues( ...$args ) {
		return self::source()->venues( ...$args );
	}

	/**
	 * Organizer name(s): ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function organizer( ...$args ) {
		return self::source()->organizer( ...$args );
	}

	/**
	 * Organizer website URL: ( $post_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function organizer_website_url( ...$args ) {
		return self::source()->organizer_website_url( ...$args );
	}

	/**
	 * Organizer posts: ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function organizers( ...$args ) {
		return self::source()->organizers( ...$args );
	}

	/**
	 * Organizer IDs of an event: ( $event_id = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function organizer_ids( ...$args ) {
		return self::source()->organizer_ids( ...$args );
	}

	/**
	 * "Add to Google Calendar" URL: ( $postId = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function gcal_link( ...$args ) {
		return self::source()->gcal_link( ...$args );
	}

	/**
	 * Time format for event times: ().
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function time_format( ...$args ) {
		return self::source()->time_format( ...$args );
	}

	/**
	 * Event website URL: ( $event = null ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function website_url( ...$args ) {
		return self::source()->website_url( ...$args );
	}

	/**
	 * Events archive URL: ( $context = 'href' ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function archive_url( ...$args ) {
		return self::source()->archive_url( ...$args );
	}

	/**
	 * Calendar setting: ( $option_name, $default = '' ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function option( ...$args ) {
		return self::source()->option( ...$args );
	}

	/**
	 * Loose truthiness as the calendar stores it ('yes', '1', 'on', true…): ( $var ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function is_truthy( ...$args ) {
		return self::source()->is_truthy( ...$args );
	}

	/**
	 * Series post of a recurring event (calendar Pro): ( $event ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function series( ...$args ) {
		return self::source()->series( ...$args );
	}


	/**
	 * Ticket/RSVP counts of an event (Event Tickets): ( $event_id ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function ticket_counts( ...$args ) {
		return self::source()->ticket_counts( ...$args );
	}

	/**
	 * Event Tickets / calendar setting via the settings manager: ( $option_name, $default = '' ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function tickets_option( ...$args ) {
		return self::source()->tickets_option( ...$args );
	}

	/**
	 * The post ID an event object stands for (occurrence-aware): ( $event ).
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function source_post_id( ...$args ) {
		return self::source()->source_post_id( ...$args );
	}

	/**
	 * Remove the calendar Pro Related Events section: ().
	 *
	 * @param mixed ...$args Forwarded unchanged.
	 * @return mixed
	 */
	public static function detach_related_events( ...$args ) {
		return self::source()->detach_related_events( ...$args );
	}

}
