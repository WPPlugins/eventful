<?php
/**
 * Event source backed by The Events Calendar (TEC compatibility mode).
 *
 * A pass-through: each method calls the same TEC function Eventful called
 * before the provider seam existed, with the same arguments, so output is
 * unchanged. This is the only class in Eventful that calls TEC functions.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Providers;

use ThemeAtelier\EventfulCore\Event_Source;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Calls into The Events Calendar's public API by design.

final class Tec_Event_Source implements Event_Source {

	/**
	 * Interface method => TEC function it wraps.
	 *
	 * @var array<string,string>
	 */
	const FUNCTIONS = array(
		'query' => 'tribe_get_events',
		'start_date' => 'tribe_get_start_date',
		'end_date' => 'tribe_get_end_date',
		'is_all_day' => 'tribe_event_is_all_day',
		'is_multiday' => 'tribe_event_is_multiday',
		'is_past' => 'tribe_is_past_event',
		'cost' => 'tribe_get_cost',
		'venue' => 'tribe_get_venue',
		'venue_id' => 'tribe_get_venue_id',
		'venue_details' => 'tribe_get_venue_details',
		'venue_link' => 'tribe_get_venue_link',
		'address' => 'tribe_get_address',
		'city' => 'tribe_get_city',
		'state_province' => 'tribe_get_stateprovince',
		'region' => 'tribe_get_region',
		'zip' => 'tribe_get_zip',
		'country' => 'tribe_get_country',
		'phone' => 'tribe_get_phone',
		'full_address' => 'tribe_get_full_address',
		'map_link' => 'tribe_get_map_link',
		'venues' => 'tribe_get_venues',
		'organizer' => 'tribe_get_organizer',
		'organizer_website_url' => 'tribe_get_organizer_website_url',
		'organizers' => 'tribe_get_organizers',
		'organizer_ids' => 'tribe_get_organizer_ids',
		'gcal_link' => 'tribe_get_gcal_link',
		'time_format' => 'tribe_get_time_format',
		'website_url' => 'tribe_get_event_website_url',
		'archive_url' => 'tribe_get_events_link',
		'option' => 'tribe_get_option',
		'is_truthy' => 'tribe_is_truthy',
		'series' => 'tec_event_series',
	);

	/**
	 * TEC has loaded its template functions (same test Eventful always used).
	 *
	 * @return bool
	 */
	public function is_ready() {
		return function_exists( 'tribe_get_events' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Function-backed features are available when TEC defines the function;
	 * `tickets` when Event Tickets is loaded; `tec_pro` when Events Calendar
	 * Pro is active (same checks the call sites made before).
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public function supports( $feature ) {
		if ( isset( self::FUNCTIONS[ $feature ] ) ) {
			return function_exists( self::FUNCTIONS[ $feature ] );
		}
		switch ( $feature ) {
			case 'tickets':
				return class_exists( 'Tribe__Tickets__Main' );
			case 'tec_pro':
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
				return is_plugin_active( 'events-calendar-pro/events-calendar-pro.php' ) || is_plugin_active_for_network( 'events-calendar-pro/events-calendar-pro.php' );
		}
		return false;
	}

	/**
	 * Events matching WP_Query-style args (TEC-shaped in TEC mode).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function query( ...$args ) {
		return tribe_get_events( ...$args );
	}

	/**
	 * Formatted start date: ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function start_date( ...$args ) {
		return tribe_get_start_date( ...$args );
	}

	/**
	 * Formatted end date: ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function end_date( ...$args ) {
		return tribe_get_end_date( ...$args );
	}

	/**
	 * Whether the event runs all day: ( $event = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function is_all_day( ...$args ) {
		return tribe_event_is_all_day( ...$args );
	}

	/**
	 * Whether the event spans several days: ( $event = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function is_multiday( ...$args ) {
		return tribe_event_is_multiday( ...$args );
	}

	/**
	 * Whether the event has ended: ( $event = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function is_past( ...$args ) {
		return tribe_is_past_event( ...$args );
	}

	/**
	 * Event cost: ( $event = null, $with_currency_symbol = false ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function cost( ...$args ) {
		return tribe_get_cost( ...$args );
	}

	/**
	 * Venue name: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function venue( ...$args ) {
		return tribe_get_venue( ...$args );
	}

	/**
	 * Venue post ID: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function venue_id( ...$args ) {
		return tribe_get_venue_id( ...$args );
	}

	/**
	 * Venue name/address/linked name parts: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function venue_details( ...$args ) {
		return tribe_get_venue_details( ...$args );
	}

	/**
	 * Venue link (HTML, or URL when $full_link is false): ( $post_id = null, $full_link = true ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function venue_link( ...$args ) {
		return tribe_get_venue_link( ...$args );
	}

	/**
	 * Street address: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function address( ...$args ) {
		return tribe_get_address( ...$args );
	}

	/**
	 * City: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function city( ...$args ) {
		return tribe_get_city( ...$args );
	}

	/**
	 * State or province: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function state_province( ...$args ) {
		return tribe_get_stateprovince( ...$args );
	}

	/**
	 * Region (state or province by country): ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function region( ...$args ) {
		return tribe_get_region( ...$args );
	}

	/**
	 * Postal code: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function zip( ...$args ) {
		return tribe_get_zip( ...$args );
	}

	/**
	 * Country: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function country( ...$args ) {
		return tribe_get_country( ...$args );
	}

	/**
	 * Venue phone: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function phone( ...$args ) {
		return tribe_get_phone( ...$args );
	}

	/**
	 * Formatted full address (HTML): ( $post_id = null, $include_venue_name = false ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function full_address( ...$args ) {
		return tribe_get_full_address( ...$args );
	}

	/**
	 * Google Maps URL for the venue: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function map_link( ...$args ) {
		return tribe_get_map_link( ...$args );
	}

	/**
	 * Venue posts: ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function venues( ...$args ) {
		return tribe_get_venues( ...$args );
	}

	/**
	 * Organizer name(s): ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function organizer( ...$args ) {
		return tribe_get_organizer( ...$args );
	}

	/**
	 * Organizer website URL: ( $post_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function organizer_website_url( ...$args ) {
		return tribe_get_organizer_website_url( ...$args );
	}

	/**
	 * Organizer posts: ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function organizers( ...$args ) {
		return tribe_get_organizers( ...$args );
	}

	/**
	 * Organizer IDs of an event: ( $event_id = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function organizer_ids( ...$args ) {
		return tribe_get_organizer_ids( ...$args );
	}

	/**
	 * "Add to Google Calendar" URL: ( $postId = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function gcal_link( ...$args ) {
		return tribe_get_gcal_link( ...$args );
	}

	/**
	 * Time format for event times: ().
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function time_format( ...$args ) {
		return tribe_get_time_format( ...$args );
	}

	/**
	 * Event website URL: ( $event = null ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function website_url( ...$args ) {
		return tribe_get_event_website_url( ...$args );
	}

	/**
	 * Events archive URL: ( $context = 'href' ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function archive_url( ...$args ) {
		return tribe_get_events_link( ...$args );
	}

	/**
	 * Calendar setting: ( $option_name, $default = '' ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function option( ...$args ) {
		return tribe_get_option( ...$args );
	}

	/**
	 * Loose truthiness as the calendar stores it ('yes', '1', 'on', true…): ( $var ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function is_truthy( ...$args ) {
		return tribe_is_truthy( ...$args );
	}

	/**
	 * Series post of a recurring event (calendar Pro): ( $event ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function series( ...$args ) {
		return tec_event_series( ...$args );
	}


	/**
	 * Ticket/RSVP counts of an event (Event Tickets): ( $event_id ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function ticket_counts( ...$args ) {
		return \Tribe__Tickets__Tickets::get_ticket_counts( ...$args );
	}

	/**
	 * Event Tickets / calendar setting via the settings manager: ( $option_name, $default = '' ).
	 *
	 * @param mixed ...$args Passed through.
	 * @return mixed
	 */
	public function tickets_option( ...$args ) {
		return \Tribe__Settings_Manager::get_option( ...$args );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $event Event object.
	 * @return int
	 */
	public function source_post_id( $event ) {
		if ( isset( $event->_tec_occurrence ) && $event->_tec_occurrence instanceof \TEC\Events\Custom_Tables\V1\Models\Occurrence ) {
			return $event->_tec_occurrence->post_id;
		}
		return $event->ID;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	public function detach_related_events() {
		if ( class_exists( 'Tribe__Events__Pro__Main' ) && method_exists( 'Tribe__Events__Pro__Main', 'instance' ) ) {
			$pro_main = \Tribe__Events__Pro__Main::instance();
			remove_action( 'tribe_events_single_event_after_the_meta', array( $pro_main, 'register_related_events_view' ) );
		}
	}
}
