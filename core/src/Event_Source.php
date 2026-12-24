<?php
/**
 * Event data source used by every Eventful edition and add-on.
 *
 * Each method mirrors one The Events Calendar template function (named in its
 * docblock) and takes the same arguments in the same order. Arguments are
 * passed through untouched, so an implementation sees exactly what the caller
 * passed and applies its own defaults. See docs/architecture-decisions.md, ADR-6.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Event_Source {

	/**
	 * Whether this source can serve events in the current request.
	 *
	 * @return bool
	 */
	public function is_ready();

	/**
	 * Whether an optional capability is available, e.g. `gcal_link`,
	 * `tickets`, `tec_pro`. Callers that guarded a call before use this.
	 *
	 * @param string $feature Feature key (a method name of this interface, or a named capability).
	 * @return bool
	 */
	public function supports( $feature );

	/**
	 * Events matching WP_Query-style args (TEC-shaped in TEC mode).
	 *
	 * TEC equivalent: tribe_get_events().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function query( ...$args );

	/**
	 * Formatted start date: ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 *
	 * TEC equivalent: tribe_get_start_date().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function start_date( ...$args );

	/**
	 * Formatted end date: ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 *
	 * TEC equivalent: tribe_get_end_date().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function end_date( ...$args );

	/**
	 * Whether the event runs all day: ( $event = null ).
	 *
	 * TEC equivalent: tribe_event_is_all_day().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function is_all_day( ...$args );

	/**
	 * Whether the event spans several days: ( $event = null ).
	 *
	 * TEC equivalent: tribe_event_is_multiday().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function is_multiday( ...$args );

	/**
	 * Whether the event has ended: ( $event = null ).
	 *
	 * TEC equivalent: tribe_is_past_event().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function is_past( ...$args );

	/**
	 * Event cost: ( $event = null, $with_currency_symbol = false ).
	 *
	 * TEC equivalent: tribe_get_cost().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function cost( ...$args );

	/**
	 * Venue name: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_venue().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function venue( ...$args );

	/**
	 * Venue post ID: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_venue_id().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function venue_id( ...$args );

	/**
	 * Venue name/address/linked name parts: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_venue_details().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function venue_details( ...$args );

	/**
	 * Venue link (HTML, or URL when $full_link is false): ( $post_id = null, $full_link = true ).
	 *
	 * TEC equivalent: tribe_get_venue_link().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function venue_link( ...$args );

	/**
	 * Street address: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_address().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function address( ...$args );

	/**
	 * City: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_city().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function city( ...$args );

	/**
	 * State or province: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_stateprovince().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function state_province( ...$args );

	/**
	 * Region (state or province by country): ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_region().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function region( ...$args );

	/**
	 * Postal code: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_zip().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function zip( ...$args );

	/**
	 * Country: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_country().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function country( ...$args );

	/**
	 * Venue phone: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_phone().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function phone( ...$args );

	/**
	 * Formatted full address (HTML): ( $post_id = null, $include_venue_name = false ).
	 *
	 * TEC equivalent: tribe_get_full_address().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function full_address( ...$args );

	/**
	 * Google Maps URL for the venue: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_map_link().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function map_link( ...$args );

	/**
	 * Venue posts: ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 *
	 * TEC equivalent: tribe_get_venues().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function venues( ...$args );

	/**
	 * Organizer name(s): ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_organizer().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function organizer( ...$args );

	/**
	 * Organizer website URL: ( $post_id = null ).
	 *
	 * TEC equivalent: tribe_get_organizer_website_url().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function organizer_website_url( ...$args );

	/**
	 * Organizer posts: ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 *
	 * TEC equivalent: tribe_get_organizers().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function organizers( ...$args );

	/**
	 * Organizer IDs of an event: ( $event_id = null ).
	 *
	 * TEC equivalent: tribe_get_organizer_ids().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function organizer_ids( ...$args );

	/**
	 * "Add to Google Calendar" URL: ( $postId = null ).
	 *
	 * TEC equivalent: tribe_get_gcal_link().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function gcal_link( ...$args );

	/**
	 * Time format for event times: ().
	 *
	 * TEC equivalent: tribe_get_time_format().
	 *
	 * @param mixed ...$args Same arguments as the TEC function (none).
	 * @return mixed
	 */
	public function time_format( ...$args );

	/**
	 * Event website URL: ( $event = null ).
	 *
	 * TEC equivalent: tribe_get_event_website_url().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function website_url( ...$args );

	/**
	 * Events archive URL: ( $context = 'href' ).
	 *
	 * TEC equivalent: tribe_get_events_link().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function archive_url( ...$args );

	/**
	 * Calendar setting: ( $option_name, $default = '' ).
	 *
	 * TEC equivalent: tribe_get_option().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function option( ...$args );

	/**
	 * Loose truthiness as the calendar stores it ('yes', '1', 'on', true…): ( $var ).
	 *
	 * TEC equivalent: tribe_is_truthy().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function is_truthy( ...$args );

	/**
	 * Series post of a recurring event (calendar Pro): ( $event ).
	 *
	 * TEC equivalent: tec_event_series().
	 *
	 * @param mixed ...$args Same arguments as the TEC function.
	 * @return mixed
	 */
	public function series( ...$args );


	/**
	 * Ticket/RSVP counts of an event (Event Tickets): ( $event_id ).
	 *
	 * @param mixed ...$args Arguments.
	 * @return mixed
	 */
	public function ticket_counts( ...$args );

	/**
	 * Event Tickets / calendar setting via the settings manager: ( $option_name, $default = '' ).
	 *
	 * @param mixed ...$args Arguments.
	 * @return mixed
	 */
	public function tickets_option( ...$args );

	/**
	 * The post ID an event object stands for. For a recurring-event occurrence
	 * (TEC custom tables) that is the occurrence's post; otherwise `$event->ID`.
	 *
	 * @param \WP_Post $event Event object as returned by query().
	 * @return int
	 */
	public function source_post_id( $event );

	/**
	 * Remove the calendar Pro "Related Events" section so Eventful can render
	 * its own in the same place (Replace Layout). No-op when not applicable.
	 *
	 * @return void
	 */
	public function detach_related_events();
}
