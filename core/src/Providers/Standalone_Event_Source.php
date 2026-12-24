<?php
/**
 * Event source backed by Eventful's own data layer (Standalone mode).
 *
 * Independent implementation of the Event_Source contract: it reads the
 * TEC-compatible data (Approach B, names from Ids) with plain WordPress APIs
 * and formats it the way Eventful's layouts expect. No TEC code is used.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Providers;

use ThemeAtelier\EventfulCore\Event_Source;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Series;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Standalone_Event_Source implements Event_Source {

	/** Query args only The Events Calendar understands; dropped here. */
	const TEC_ONLY_ARGS = array( 'eventDisplay', 'tribe_render_context', 'hide_subsequent_recurrences', 'tribeHideRecurrence', 'found_posts' );

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public function supports( $feature ) {
		// Series: when Eventful Pro registers them (D-73, D-82).
		if ( 'series' === $feature ) {
			return post_type_exists( Ids::eventful( 'SERIES' ) );
		}
		// No Event Tickets, no The Events Calendar Pro.
		return ! in_array( $feature, array( 'tickets', 'tec_pro' ), true );
	}

	/* ── Query ──────────────────────────────────────────────────────────── */

	/**
	 * Events for WP_Query-style args (the same shape Eventful passes in TEC
	 * mode). Hidden-from-listings events are excluded unless asked for;
	 * `featured` and date-window args are translated to meta queries.
	 *
	 * @param mixed ...$args ( array $args ).
	 * @return array WP_Post[] (or IDs with fields=ids).
	 */
	public function query( ...$args ) {
		$q = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : array();
		$q = $this->translate_query_args( $q );
		return ( new \WP_Query( $q ) )->posts;
	}

	/**
	 * Translate TEC-shaped args to plain WP_Query args.
	 *
	 * @param array $q Args.
	 * @return array
	 */
	public function translate_query_args( array $q ) {
		if ( empty( $q['post_type'] ) ) {
			$q['post_type'] = Ids::eventful( 'EVENT' );
		}
		if ( ! isset( $q['posts_per_page'] ) ) {
			$q['posts_per_page'] = (int) Settings::get( 'events_per_page' );
		}
		$meta = isset( $q['meta_query'] ) && is_array( $q['meta_query'] ) ? $q['meta_query'] : array();

		if ( ! empty( $q['featured'] ) ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_FEATURED' ), 'value' => '1' );
		}
		unset( $q['featured'] );

		$include_hidden = isset( $q['hide_upcoming'] ) && false === $q['hide_upcoming'];
		unset( $q['hide_upcoming'] );
		if ( ! $include_hidden ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_HIDE_FROM_LISTS' ), 'compare' => 'NOT EXISTS' );
		}

		// Date windows (TEC repository vocabulary).
		$now = current_time( 'mysql' );
		foreach ( array( 'ends_after' => array( Ids::eventful( 'META_END' ), '>=' ), 'starts_after' => array( Ids::eventful( 'META_START' ), '>=' ), 'starts_before' => array( Ids::eventful( 'META_START' ), '<=' ), 'ends_before' => array( Ids::eventful( 'META_END' ), '<=' ), 'start_date' => array( Ids::eventful( 'META_END' ), '>=' ), 'end_date' => array( Ids::eventful( 'META_START' ), '<=' ) ) as $arg => $rule ) {
			if ( empty( $q[ $arg ] ) ) {
				unset( $q[ $arg ] );
				continue;
			}
			$value  = 'now' === $q[ $arg ] ? $now : gmdate( 'Y-m-d H:i:s', strtotime( (string) $q[ $arg ] ) );
			$meta[] = array( 'key' => $rule[0], 'value' => $value, 'compare' => $rule[1], 'type' => 'DATETIME' );
			unset( $q[ $arg ] );
		}

		// Ordering: event date unless something else is asked for.
		$orderby = isset( $q['orderby'] ) ? $q['orderby'] : 'event_date';
		if ( in_array( $orderby, array( 'event_date', Ids::eventful( 'META_START' ), 'start_date' ), true ) ) {
			$q['meta_key']  = Ids::eventful( 'META_START' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- event order.
			$q['meta_type'] = 'DATETIME';
			$q['orderby']   = array( 'meta_value' => isset( $q['order'] ) ? $q['order'] : 'ASC', 'ID' => 'ASC' );
		} elseif ( 'post_slug' === $orderby ) {
			$q['orderby'] = 'name';
		}
		if ( ! isset( $q['order'] ) ) {
			$q['order'] = 'ASC';
		}

		// The Events Calendar Pro's "only the next date of each series":
		// Eventful Pro condenses queries with this flag (D-82).
		if ( ! empty( $q['hide_subsequent_recurrences'] ) && 'false' !== $q['hide_subsequent_recurrences'] ) {
			$q['eventful_condense_series'] = true;
		}
		foreach ( self::TEC_ONLY_ARGS as $key ) {
			unset( $q[ $key ] );
		}
		if ( $meta ) {
			if ( ! isset( $meta['relation'] ) ) {
				$meta['relation'] = 'AND';
			}
			$q['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- events live in post meta.
		}
		$q['suppress_filters'] = isset( $q['suppress_filters'] ) ? $q['suppress_filters'] : false;
		// Already shaped: skip the front-end defaults (Query_Compat), as The
		// Events Calendar's own repository does.
		$q['eventful_suppress_query_filters'] = true;
		return $q;
	}

	/* ── Dates ──────────────────────────────────────────────────────────── */

	/**
	 * Formatted start date. With an explicit format the format is used as
	 * is; otherwise the calendar date (and time) formats apply.
	 *
	 * @param mixed ...$args ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 * @return string
	 */
	public function start_date( ...$args ) {
		return $this->format_date( 'start', $args );
	}

	/**
	 * Formatted end date (see start_date()).
	 *
	 * @param mixed ...$args ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 * @return string
	 */
	public function end_date( ...$args ) {
		return $this->format_date( 'end', $args );
	}

	/**
	 * Whether the event runs all day.
	 *
	 * @param mixed ...$args ( $event ).
	 * @return bool
	 */
	public function is_all_day( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		return $id ? Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) ) : false;
	}

	/**
	 * Whether the event ends after the end of its start day (honoring the
	 * end-of-day cutoff setting).
	 *
	 * @param mixed ...$args ( $event ).
	 * @return bool
	 */
	public function is_multiday( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return false;
		}
		$start = $this->local( $id, 'start' );
		$end   = $this->local( $id, 'end' );
		if ( ! $start || ! $end ) {
			return false;
		}
		list( $h, $m ) = array_map( 'intval', explode( ':', (string) Settings::get( 'multiday_cutoff', '00:00' ) ) );
		$day_start     = $start->setTime( $h, $m, 0 );
		if ( $start < $day_start ) {
			$day_start = $day_start->modify( '-1 day' );
		}
		$day_end = $day_start->modify( '+1 day' )->modify( '-1 second' );
		return $end > $day_end;
	}

	/**
	 * Whether the event has ended (in the event's time zone).
	 *
	 * @param mixed ...$args ( $event ).
	 * @return bool
	 */
	public function is_past( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return false;
		}
		$end = $this->local( $id, 'end' );
		return $end ? new \DateTimeImmutable( 'now', $end->getTimezone() ) > $end : false;
	}

	/* ── Cost ───────────────────────────────────────────────────────────── */

	/**
	 * Cost: "Free" for zero; "$10"; ranges "$10 – $20".
	 *
	 * @param mixed ...$args ( $event, $with_currency_symbol = false ).
	 * @return string
	 */
	public function cost( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return '';
		}
		$with_symbol = ! empty( $args[1] );
		$raw         = trim( (string) get_post_meta( $id, Ids::eventful( 'META_COST' ), true ) );
		if ( '' === $raw ) {
			return '';
		}
		$numbers = Event_Writer::cost_numbers( $raw );
		if ( ! $numbers || preg_match( '/[^\d\s.,\-–$€£¥]/u', preg_replace( '/^\D+|\D+$/u', '', $raw ) ) ) {
			return esc_html( $raw ); // Free text, e.g. "Donation".
		}
		$min = min( $numbers );
		$max = max( $numbers );
		if ( 0.0 === (float) $max ) {
			return esc_html__( 'Free', 'eventful' );
		}
		$fmt = function ( $n ) use ( $id, $with_symbol ) {
			$s = ( floor( $n ) == $n ) ? number_format_i18n( $n ) : number_format_i18n( $n, 2 ); // phpcs:ignore Universal.Operators.StrictComparisons -- float/int compare.
			return $with_symbol ? $this->with_currency( $s, $id ) : $s;
		};
		return $min === $max ? $fmt( $min ) : $fmt( $min ) . ' – ' . $fmt( $max );
	}

	/* ── Venue ──────────────────────────────────────────────────────────── */

	/**
	 * Venue name.
	 *
	 * @param mixed ...$args ( $post_id ).
	 * @return string
	 */
	public function venue( ...$args ) {
		$vid = $this->venue_id( ...$args );
		return $vid ? get_the_title( $vid ) : '';
	}

	/**
	 * Venue post ID of an event (or the ID itself for a venue).
	 *
	 * @param mixed ...$args ( $post_id ).
	 * @return int
	 */
	public function venue_id( ...$args ) {
		$id = $this->post_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return 0;
		}
		if ( Ids::eventful( 'VENUE' ) === get_post_type( $id ) ) {
			return $id;
		}
		$vid = absint( get_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), true ) );
		return $vid && Ids::eventful( 'VENUE' ) === get_post_type( $vid ) ? $vid : 0;
	}

	/**
	 * Venue parts: linked_name and address (HTML).
	 *
	 * @param mixed ...$args ( $post_id ).
	 * @return array
	 */
	public function venue_details( ...$args ) {
		$vid = $this->venue_id( ...$args );
		if ( ! $vid ) {
			return array();
		}
		$out = array( 'linked_name' => get_the_title( $vid ) );
		$address = $this->full_address( $vid );
		if ( '' !== trim( wp_strip_all_tags( $address ) ) ) {
			$out['address'] = $address;
		}
		return $out;
	}

	/**
	 * Venue name, linked when the venue has a page (Eventful Pro; venues have
	 * no public pages in TEC free).
	 *
	 * @param mixed ...$args ( $post_id, $full_link = true ).
	 * @return string
	 */
	public function venue_link( ...$args ) {
		$full = ! isset( $args[1] ) || $args[1];
		$vid  = $this->venue_id( ...$args );
		if ( ! $vid ) {
			return '';
		}
		return $full ? \ThemeAtelier\EventfulCore\Standalone\Frontend\Format::linked_name( $vid ) : \ThemeAtelier\EventfulCore\Standalone\Frontend\Format::linked_url( $vid );
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function address( ...$args ) {
		return $this->venue_meta( $args, Ids::eventful( 'VENUE_ADDRESS' ) );
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function city( ...$args ) {
		return $this->venue_meta( $args, Ids::eventful( 'VENUE_CITY' ) );
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function state_province( ...$args ) {
		$v = $this->venue_meta( $args, Ids::eventful( 'VENUE_STATE_PROVINCE' ) );
		if ( '' === $v ) {
			$v = $this->venue_meta( $args, Ids::eventful( 'VENUE_STATE' ) );
		}
		return '' === $v ? $this->venue_meta( $args, Ids::eventful( 'VENUE_PROVINCE' ) ) : $v;
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function region( ...$args ) {
		return $this->state_province( ...$args );
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function zip( ...$args ) {
		return $this->venue_meta( $args, Ids::eventful( 'VENUE_ZIP' ) );
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function country( ...$args ) {
		return $this->venue_meta( $args, Ids::eventful( 'VENUE_COUNTRY' ) );
	}

	/** @param mixed ...$args ( $post_id ). @return string */
	public function phone( ...$args ) {
		return $this->venue_meta( $args, Ids::eventful( 'VENUE_PHONE' ) );
	}

	/**
	 * Formatted address (HTML, microformat-like classes).
	 *
	 * @param mixed ...$args ( $post_id, $include_venue_name = false ).
	 * @return string
	 */
	public function full_address( ...$args ) {
		$vid = $this->venue_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $vid ) {
			return '';
		}
		$parts  = array();
		$street = (string) get_post_meta( $vid, Ids::eventful( 'VENUE_ADDRESS' ), true );
		$city   = (string) get_post_meta( $vid, Ids::eventful( 'VENUE_CITY' ), true );
		$region = $this->state_province( $vid );
		$zip    = (string) get_post_meta( $vid, Ids::eventful( 'VENUE_ZIP' ), true );
		$cntry  = (string) get_post_meta( $vid, Ids::eventful( 'VENUE_COUNTRY' ), true );
		if ( ! empty( $args[1] ) ) {
			$parts[] = '<span class="tribe-venue">' . esc_html( get_the_title( $vid ) ) . '</span>';
		}
		if ( '' !== $street ) {
			$parts[] = '<span class="tribe-street-address">' . esc_html( $street ) . '</span>';
		}
		$line = '';
		if ( '' !== $city ) {
			$line .= '<span class="tribe-locality">' . esc_html( $city ) . '</span>';
			if ( '' !== $region || '' !== $zip ) {
				$line .= '<span class="tribe-delimiter">,</span>';
			}
		}
		if ( '' !== $region ) {
			$line .= ' <abbr class="tribe-region tribe-events-abbr" title="' . esc_attr( \ThemeAtelier\EventfulCore\Standalone\Regions::full_name( $region, $cntry ) ) . '">' . esc_html( $region ) . '</abbr>';
		}
		if ( '' !== $zip ) {
			$line .= ' <span class="tribe-postal-code">' . esc_html( $zip ) . '</span>';
		}
		if ( '' !== $cntry ) {
			$line .= ' <span class="tribe-country-name">' . esc_html( $cntry ) . '</span>';
		}
		if ( '' !== trim( $line ) ) {
			$parts[] = ( $parts ? '<br>' : '' ) . trim( $line );
		}
		return $parts ? '<span class="tribe-address">' . implode( ' ', $parts ) . '</span>' : '';
	}

	/**
	 * Google Maps search URL for the venue address.
	 *
	 * @param mixed ...$args ( $post_id ).
	 * @return string
	 */
	public function map_link( ...$args ) {
		$vid = $this->venue_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $vid ) {
			return '';
		}
		$query = trim( implode( ' ', array_filter( array(
			(string) get_post_meta( $vid, Ids::eventful( 'VENUE_ADDRESS' ), true ),
			(string) get_post_meta( $vid, Ids::eventful( 'VENUE_CITY' ), true ),
			$this->state_province( $vid ),
			(string) get_post_meta( $vid, Ids::eventful( 'VENUE_ZIP' ), true ),
			(string) get_post_meta( $vid, Ids::eventful( 'VENUE_COUNTRY' ), true ),
		), 'strlen' ) ) );
		if ( '' === $query ) {
			$query = get_the_title( $vid );
		}
		return 'https://maps.google.com/maps?f=q&source=s_q&hl=en&geocode=&q=' . urlencode( $query ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- form encoding, as maps.google.com expects.
	}

	/**
	 * Venue posts.
	 *
	 * @param mixed ...$args ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 * @return \WP_Post[]
	 */
	public function venues( ...$args ) {
		return $this->linked_posts( Ids::eventful( 'VENUE' ), $args );
	}

	/* ── Organizers ─────────────────────────────────────────────────────── */

	/**
	 * Name of the event's (first) organizer, or of an organizer post.
	 *
	 * @param mixed ...$args ( $post_id ).
	 * @return string
	 */
	public function organizer( ...$args ) {
		$oid = $this->first_organizer( isset( $args[0] ) ? $args[0] : null );
		return $oid ? get_the_title( $oid ) : '';
	}

	/**
	 * Website of the event's (first) organizer.
	 *
	 * @param mixed ...$args ( $post_id ).
	 * @return string
	 */
	public function organizer_website_url( ...$args ) {
		$oid = $this->first_organizer( isset( $args[0] ) ? $args[0] : null );
		return $oid ? esc_url( (string) get_post_meta( $oid, Ids::eventful( 'ORGANIZER_WEBSITE' ), true ) ) : '';
	}

	/**
	 * Organizer posts.
	 *
	 * @param mixed ...$args ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 * @return \WP_Post[]
	 */
	public function organizers( ...$args ) {
		return $this->linked_posts( Ids::eventful( 'ORGANIZER' ), $args );
	}

	/**
	 * Organizer IDs of an event, in saved order.
	 *
	 * @param mixed ...$args ( $event_id ).
	 * @return int[]
	 */
	public function organizer_ids( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return array();
		}
		return array_values( array_filter( array_map( 'absint', (array) get_post_meta( $id, Ids::eventful( 'META_ORGANIZER_ID' ) ) ), static function ( $oid ) {
			return $oid && Ids::eventful( 'ORGANIZER' ) === get_post_type( $oid );
		} ) );
	}

	/* ── Links ──────────────────────────────────────────────────────────── */

	/**
	 * "Add to Google Calendar" URL.
	 *
	 * @param mixed ...$args ( $postId ).
	 * @return string
	 */
	public function gcal_link( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return '';
		}
		return \ThemeAtelier\EventfulCore\Standalone\Calendar_Links::google( $id );
	}

	/**
	 * Time format for event times: the site's time format, as TEC uses
	 * without a filter (the Standalone date formats use the same option).
	 *
	 * @param mixed ...$args Unused.
	 * @return string
	 */
	public function time_format( ...$args ) {
		return (string) get_option( 'time_format', 'g:i a' );
	}

	/**
	 * Event website URL.
	 *
	 * @param mixed ...$args ( $event ).
	 * @return string
	 */
	public function website_url( ...$args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		return $id ? esc_url( (string) get_post_meta( $id, Ids::eventful( 'META_URL' ), true ) ) : '';
	}

	/**
	 * Events archive URL.
	 *
	 * @param mixed ...$args ( $context = 'href' ).
	 * @return string
	 */
	public function archive_url( ...$args ) {
		$slug = (string) Settings::get( 'events_slug', 'events' );
		return get_option( 'permalink_structure' ) ? trailingslashit( home_url( $slug ) ) : add_query_arg( 'post_type', Ids::eventful( 'EVENT' ), home_url( '/' ) );
	}

	/* ── Options, utilities ─────────────────────────────────────────────── */

	/**
	 * Calendar option (TEC name) mapped to Standalone settings.
	 *
	 * @param mixed ...$args ( $option_name, $default = '' ).
	 * @return mixed
	 */
	public function option( ...$args ) {
		return Settings::tec_option( isset( $args[0] ) ? (string) $args[0] : '', isset( $args[1] ) ? $args[1] : '' );
	}

	/**
	 * Loose truthiness.
	 *
	 * @param mixed ...$args ( $var ).
	 * @return bool
	 */
	public function is_truthy( ...$args ) {
		return Event_Writer::truthy( isset( $args[0] ) ? $args[0] : false );
	}

	/**
	 * The published series an event is in (Eventful Pro's series, D-73), or null.
	 *
	 * @param mixed ...$args ( $event ).
	 * @return \WP_Post|null
	 */
	public function series( ...$args ) {
		$series = isset( $args[0] ) ? Series::of( (int) $args[0] ) : 0;
		return $series && 'publish' === get_post_status( $series ) ? get_post( $series ) : null;
	}

	/** @param mixed ...$args Unused. @return array */
	public function ticket_counts( ...$args ) {
		return array();
	}

	/** @param mixed ...$args ( $option_name, $default ). @return mixed */
	public function tickets_option( ...$args ) {
		return isset( $args[1] ) ? $args[1] : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $event Event.
	 * @return int
	 */
	public function source_post_id( $event ) {
		return (int) $event->ID;
	}

	/**
	 * Nothing to detach in Standalone.
	 *
	 * @return void
	 */
	public function detach_related_events() {}

	/* ── Helpers ────────────────────────────────────────────────────────── */

	/**
	 * Format a start/end date per the calendar rules.
	 *
	 * @param string $which start|end.
	 * @param array  $args  ( $event, $display_time = true, $date_format = '', $timezone = null ).
	 * @return string
	 */
	private function format_date( $which, array $args ) {
		$id = $this->event_id( isset( $args[0] ) ? $args[0] : null );
		if ( ! $id ) {
			return '';
		}
		$display_time = ! isset( $args[1] ) || (bool) $args[1];
		$format       = isset( $args[2] ) ? (string) $args[2] : '';
		$date         = $this->local( $id, $which, isset( $args[3] ) ? $args[3] : null );
		if ( ! $date ) {
			return '';
		}
		if ( $this->is_all_day( $id ) ) {
			$display_time = false;
		}
		if ( '' === $format ) {
			$with_year = $date->format( 'Y' ) !== current_time( 'Y' );
			$format    = (string) Settings::get( $with_year ? 'date_with_year' : 'date_without_year' );
			if ( $display_time ) {
				$format .= ' ' . $this->escape_format( (string) Settings::get( 'datetime_separator' ) ) . ' ' . get_option( 'time_format', 'g:i a' );
				$format  = preg_replace( '/\s+/', ' ', $format );
			}
		}
		// Format the wall-clock time as stored (no conversion), like the
		// calendar does in "event time zone" mode.
		return date_i18n( $format, strtotime( $date->format( 'Y-m-d H:i:s' ) . ' UTC' ) );
	}

	/**
	 * Escape literal text for use inside a date format.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function escape_format( $text ) {
		return preg_replace( '/([a-zA-Z])/', '\\\\$1', trim( $text ) );
	}

	/**
	 * Local start/end as a DateTimeImmutable in the right time zone.
	 *
	 * @param int         $id       Event ID.
	 * @param string      $which    start|end.
	 * @param string|null $timezone Mode override ('site' | 'event').
	 * @return \DateTimeImmutable|null
	 */
	private function local( $id, $which, $timezone = null ) {
		$local = (string) get_post_meta( $id, 'start' === $which ? Ids::eventful( 'META_START' ) : Ids::eventful( 'META_END' ), true );
		if ( '' === $local ) {
			if ( 'end' === $which ) {
				return $this->local( $id, 'start', $timezone );
			}
			return null;
		}
		$tz   = Event_Writer::timezone( (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true ) );
		$mode = null === $timezone ? Settings::get( 'timezone_mode', 'event' ) : $timezone;
		try {
			$date = new \DateTimeImmutable( $local, $tz );
		} catch ( \Exception $e ) {
			return null;
		}
		return 'site' === $mode ? $date->setTimezone( wp_timezone() ) : $date;
	}

	/**
	 * Add the currency symbol (event's own, else the default) in position.
	 *
	 * @param string $amount Formatted amount.
	 * @param int    $id     Event ID.
	 * @return string
	 */
	private function with_currency( $amount, $id ) {
		$symbol   = (string) get_post_meta( $id, Ids::eventful( 'META_CURRENCY_SYMBOL' ), true );
		$symbol   = '' === $symbol ? (string) Settings::get( 'currency_symbol', '$' ) : $symbol;
		$position = (string) get_post_meta( $id, Ids::eventful( 'META_CURRENCY_POSITION' ), true );
		$position = '' === $position ? (string) Settings::get( 'currency_position', 'prefix' ) : $position;
		return 'postfix' === $position ? $amount . $symbol : $symbol . $amount;
	}

	/**
	 * Meta of the event's venue.
	 *
	 * @param array  $args ( $post_id ).
	 * @param string $key  Venue meta key.
	 * @return string
	 */
	private function venue_meta( array $args, $key ) {
		$vid = $this->venue_id( isset( $args[0] ) ? $args[0] : null );
		return $vid ? (string) get_post_meta( $vid, $key, true ) : '';
	}

	/**
	 * First organizer of an event (or the organizer itself).
	 *
	 * @param mixed $post Post or ID.
	 * @return int
	 */
	private function first_organizer( $post ) {
		$id = $this->post_id( $post );
		if ( ! $id ) {
			return 0;
		}
		if ( Ids::eventful( 'ORGANIZER' ) === get_post_type( $id ) ) {
			return $id;
		}
		$ids = $this->organizer_ids( $id );
		return $ids ? $ids[0] : 0;
	}

	/**
	 * Venue/organizer post lists.
	 *
	 * @param string $type Post type.
	 * @param array  $args ( $only_with_upcoming = false, $posts_per_page = -1, $suppress_filters = true, array $args = [] ).
	 * @return \WP_Post[]
	 */
	private function linked_posts( $type, array $args ) {
		$query = array(
			'post_type'        => $type,
			'post_status'      => 'publish',
			'posts_per_page'   => isset( $args[1] ) ? (int) $args[1] : -1,
			// Same order the calendar returns: newest first, ties by ID.
			'orderby'          => array( 'date' => 'DESC', 'ID' => 'ASC' ),
			'suppress_filters' => isset( $args[2] ) ? (bool) $args[2] : true,
		);
		if ( isset( $args[3] ) && is_array( $args[3] ) ) {
			$query = array_merge( $query, $args[3] );
		}
		return get_posts( $query );
	}

	/**
	 * Post ID of an event argument (null = current post).
	 *
	 * @param mixed $event Post, ID or null.
	 * @return int
	 */
	private function event_id( $event ) {
		$id = $this->post_id( $event );
		return $id && Ids::eventful( 'EVENT' ) === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Post ID of any post argument (null = current post).
	 *
	 * @param mixed $post Post, ID or null.
	 * @return int
	 */
	private function post_id( $post ) {
		if ( null === $post ) {
			$post = get_post();
		}
		if ( $post instanceof \WP_Post ) {
			return (int) $post->ID;
		}
		return is_numeric( $post ) ? (int) $post : 0;
	}
}
