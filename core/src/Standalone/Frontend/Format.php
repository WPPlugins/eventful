<?php
/**
 * Display helpers shared by the Standalone templates.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Format {

	/**
	 * The event's schedule line, e.g. "November 18 @ 8:00 am - 5:00 pm".
	 *
	 * @param int    $id      Event.
	 * @param string $context list|month|day|single (for "remove end time").
	 * @return string Plain text.
	 */
	public static function schedule( $id, $context = 'single' ) {
		$all_day  = Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) );
		$hide_end = in_array( $context, (array) Settings::get( 'hide_end_time', array() ), true );
		$range    = ' ' . trim( (string) Settings::get( 'time_range_separator', ' - ' ) ) . ' ';
		$tf       = (string) get_option( 'time_format', 'g:i a' );
		$start_d  = Events::start_date( $id, false );
		$end_d    = Events::end_date( $id, false );
		$same_day = Events::start_date( $id, false, 'Y-m-d' ) === Events::end_date( $id, false, 'Y-m-d' );

		if ( $all_day ) {
			$out = ( $same_day || $hide_end ) ? $start_d : $start_d . $range . $end_d;
		} elseif ( $hide_end ) {
			$out = Events::start_date( $id );
		} elseif ( $same_day || ! Events::is_multiday( $id ) ) {
			$out = Events::start_date( $id ) . $range . Events::end_date( $id, false, $tf );
		} else {
			$out = Events::start_date( $id ) . $range . Events::end_date( $id );
		}
		if ( ! $all_day && Settings::get( 'show_timezone' ) ) {
			$abbr = self::timezone_abbr( $id );
			$out .= '' !== $abbr ? ' ' . $abbr : '';
		}
		return $out;
	}

	/**
	 * Time zone abbreviation shown with times.
	 *
	 * @param int $id Event.
	 * @return string
	 */
	public static function timezone_abbr( $id ) {
		if ( 'site' === Settings::get( 'timezone_mode' ) ) {
			return (string) wp_date( 'T' );
		}
		$abbr = (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE_ABBR' ), true );
		return '' !== $abbr ? $abbr : (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true );
	}

	/**
	 * Status label for canceled/postponed events ('' when scheduled).
	 *
	 * @param int $id Event.
	 * @return string
	 */
	public static function status_label( $id ) {
		$status = (string) get_post_meta( $id, Ids::eventful( 'META_STATUS' ), true );
		switch ( $status ) {
			case 'canceled':
				$label = __( 'Canceled', 'eventful' );
				break;
			case 'postponed':
				$label = __( 'Postponed', 'eventful' );
				break;
			default:
				$label = '';
		}
		/**
		 * An event's status label in the calendar views and on its page ('' for
		 * none). Eventful Pro labels "moved-online" (D-83).
		 *
		 * @param string $label  Label.
		 * @param string $status Stored status.
		 * @param int    $id     Event ID.
		 */
		return (string) apply_filters( 'eventful_standalone_status_label', $label, $status, (int) $id );
	}

	/**
	 * Small labels shown with an event in the calendar views, after
	 * "Featured" (none from Eventful itself; Eventful Pro adds "Virtual" /
	 * "Hybrid", D-74).
	 *
	 * @param int $id Event ID.
	 * @return string HTML ('' when there are none).
	 */
	public static function badges( $id ) {
		/**
		 * Labels for an event in the calendar views.
		 *
		 * @param array[] $badges [ key, label ] pairs, or [ key, label, url,
		 *                        accessible name ] for a label that links
		 *                        (the name should start with the label).
		 * @param int     $id     Event ID.
		 */
		$out = '';
		foreach ( (array) apply_filters( 'eventful_standalone_event_badges', array(), (int) $id ) as $b ) {
			if ( ! is_array( $b ) || ! isset( $b[0], $b[1] ) || '' === (string) $b[1] ) {
				continue;
			}
			$class = 'eventful-event__badge eventful-event__badge--' . sanitize_html_class( (string) $b[0] );
			if ( ! empty( $b[2] ) ) {
				$name = isset( $b[3] ) && '' !== (string) $b[3] ? ' aria-label="' . esc_attr( (string) $b[3] ) . '"' : '';
				$out .= '<a class="' . esc_attr( $class . ' eventful-event__badge--link' ) . '" href="' . esc_url( (string) $b[2] ) . '"' . $name . '>' . esc_html( (string) $b[1] ) . '</a>';
			} else {
				$out .= '<span class="' . esc_attr( $class ) . '">' . esc_html( (string) $b[1] ) . '</span>';
			}
		}
		return $out;
	}

	/**
	 * Map embed URL for a venue ('' when there is no address or maps are off).
	 *
	 * @param int $event Event ID.
	 * @return string
	 */
	public static function map_embed_url( $event ) {
		if ( ! Settings::get( 'embed_maps' ) || 'false' === get_post_meta( $event, Ids::eventful( 'META_SHOW_MAP' ), true ) ) {
			return '';
		}
		return self::venue_map_embed_url( (int) get_post_meta( $event, Ids::eventful( 'META_VENUE_ID' ), true ) );
	}

	/**
	 * Map embed URL for a venue ('' when maps are off or it has no address).
	 *
	 * @param int $venue Venue ID.
	 * @return string
	 */
	public static function venue_map_embed_url( $venue ) {
		if ( ! $venue || ! Settings::get( 'embed_maps' ) || 'false' === get_post_meta( $venue, Ids::eventful( 'VENUE_SHOW_MAP' ), true ) ) {
			return '';
		}
		$parts = array();
		foreach ( array( Ids::eventful( 'VENUE_ADDRESS' ), Ids::eventful( 'VENUE_CITY' ), Ids::eventful( 'VENUE_STATE_PROVINCE' ), Ids::eventful( 'VENUE_ZIP' ), Ids::eventful( 'VENUE_COUNTRY' ) ) as $k ) {
			$v = trim( (string) get_post_meta( $venue, $k, true ) );
			if ( '' !== $v ) {
				$parts[] = $v;
			}
		}
		if ( ! $parts ) {
			return '';
		}
		$q    = implode( ', ', $parts );
		$zoom = (int) Settings::get( 'maps_zoom', 10 );
		$key  = trim( (string) Settings::get( 'maps_api_key', '' ) );
		if ( '' !== $key ) {
			return 'https://www.google.com/maps/embed/v1/place?' . http_build_query( array( 'key' => $key, 'q' => $q, 'zoom' => $zoom ) );
		}
		return 'https://maps.google.com/maps?' . http_build_query( array( 'q' => $q, 'z' => $zoom, 'output' => 'embed' ) );
	}

	/**
	 * Address of a venue's or organizer's page ('' when they have none, as in
	 * The Events Calendar's free plugin; Eventful Pro adds the pages).
	 *
	 * @param int $id Venue or organizer ID.
	 * @return string
	 */
	public static function linked_url( $id ) {
		/**
		 * URL of a venue's or organizer's page.
		 *
		 * @param string $url '' (no page).
		 * @param int    $id  Venue or organizer ID.
		 */
		return (string) apply_filters( 'eventful_standalone_linked_url', '', (int) $id );
	}

	/**
	 * A venue's or organizer's name, linked to its page when it has one (HTML).
	 *
	 * @param int $id Venue or organizer ID.
	 * @return string
	 */
	public static function linked_name( $id ) {
		$url  = self::linked_url( $id );
		$name = esc_html( get_the_title( $id ) );
		return '' === $url ? $name : '<a href="' . esc_url( $url ) . '">' . $name . '</a>';
	}

	/**
	 * Whether to show the venue's "map" link.
	 *
	 * @param int $event Event ID.
	 * @return bool
	 */
	public static function show_map_link( $event ) {
		$venue = (int) get_post_meta( $event, Ids::eventful( 'META_VENUE_ID' ), true );
		return $venue && 'false' !== get_post_meta( $event, Ids::eventful( 'META_SHOW_MAP_LINK' ), true ) && 'false' !== get_post_meta( $venue, Ids::eventful( 'VENUE_SHOW_MAP_LINK' ), true );
	}

	/**
	 * Cost with the currency applied ('' when none).
	 *
	 * @param int $id Event.
	 * @return string
	 */
	public static function cost( $id ) {
		return (string) Events::cost( $id, true );
	}
}
