<?php
/**
 * Writes event data in the same formats The Events Calendar stores, so a
 * Standalone site's events stay readable if the site goes back to TEC
 * (Approach B). Used by the editor, REST and tests.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Event_Writer {

	/**
	 * Event statuses that are kept (The Events Calendar's, plus The Events
	 * Calendar Pro's "moved-online", which Eventful Pro offers; Free keeps it
	 * when an event copied from The Events Calendar Pro is saved).
	 */
	const STATUSES = array( 'scheduled', 'canceled', 'postponed', 'moved-online' );

	/**
	 * Save event fields.
	 *
	 * Keys (all optional except start/end on create):
	 *  start, end            local 'Y-m-d H:i[:s]' in the event's time zone
	 *  all_day               bool
	 *  timezone              IANA name (default: site time zone, or UTC±H)
	 *  cost, currency_symbol, currency_code, currency_position (prefix|postfix)
	 *  url                   event website
	 *  venue_id              int (0 = none)
	 *  organizer_ids         int[]
	 *  featured, hide_from_listings, sticky, show_map, show_map_link   bool
	 *  status                '' | scheduled | canceled | postponed | moved-online
	 *  status_reason         string
	 *  origin                string (default 'eventful' on first save)
	 *
	 * @param int   $post_id Event post ID.
	 * @param array $data    Fields.
	 * @return true|\WP_Error
	 */
	public static function save( $post_id, array $data ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || Ids::eventful( 'EVENT' ) !== get_post_type( $post_id ) ) {
			return new \WP_Error( 'eventful_not_event', __( 'Not an event.', 'eventful' ) );
		}

		if ( isset( $data['start'] ) || isset( $data['end'] ) || isset( $data['all_day'] ) || isset( $data['timezone'] ) ) {
			$result = self::save_dates( $post_id, $data );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( array_key_exists( 'cost', $data ) ) {
			$cost = sanitize_text_field( (string) $data['cost'] );
			self::set( $post_id, Ids::eventful( 'META_COST' ), $cost );
			$numbers = self::cost_numbers( $cost );
			self::set( $post_id, Ids::eventful( 'META_COST_MIN' ), $numbers ? (string) min( $numbers ) : '' );
			self::set( $post_id, Ids::eventful( 'META_COST_MAX' ), $numbers ? (string) max( $numbers ) : '' );
		}
		foreach ( array( 'currency_symbol' => Ids::eventful( 'META_CURRENCY_SYMBOL' ), 'currency_code' => Ids::eventful( 'META_CURRENCY_CODE' ) ) as $key => $meta ) {
			if ( array_key_exists( $key, $data ) ) {
				self::set( $post_id, $meta, sanitize_text_field( (string) $data[ $key ] ) );
			}
		}
		if ( array_key_exists( 'currency_position', $data ) ) {
			self::set( $post_id, Ids::eventful( 'META_CURRENCY_POSITION' ), in_array( $data['currency_position'], array( 'prefix', 'postfix' ), true ) ? $data['currency_position'] : '' );
		}
		if ( array_key_exists( 'url', $data ) ) {
			self::set( $post_id, Ids::eventful( 'META_URL' ), esc_url_raw( (string) $data['url'] ) );
		}
		if ( array_key_exists( 'venue_id', $data ) || array_key_exists( 'venue_ids', $data ) ) {
			self::save_venues( $post_id, $data );
		}
		if ( array_key_exists( 'organizer_ids', $data ) ) {
			delete_post_meta( $post_id, Ids::eventful( 'META_ORGANIZER_ID' ) );
			foreach ( array_unique( array_map( 'absint', (array) $data['organizer_ids'] ) ) as $org ) {
				if ( $org && Ids::eventful( 'ORGANIZER' ) === get_post_type( $org ) ) {
					add_post_meta( $post_id, Ids::eventful( 'META_ORGANIZER_ID' ), $org );
				}
			}
		}
		if ( array_key_exists( 'featured', $data ) ) {
			self::set( $post_id, Ids::eventful( 'META_FEATURED' ), $data['featured'] ? '1' : '' );
		}
		if ( array_key_exists( 'hide_from_listings', $data ) ) {
			self::set( $post_id, Ids::eventful( 'META_HIDE_FROM_LISTS' ), $data['hide_from_listings'] ? 'yes' : '' );
		}
		foreach ( array( 'show_map' => Ids::eventful( 'META_SHOW_MAP' ), 'show_map_link' => Ids::eventful( 'META_SHOW_MAP_LINK' ) ) as $key => $meta ) {
			if ( array_key_exists( $key, $data ) ) {
				self::set( $post_id, $meta, $data[ $key ] ? '1' : 'false' );
			}
		}
		if ( array_key_exists( 'status', $data ) ) {
			$status = in_array( $data['status'], self::STATUSES, true ) ? $data['status'] : '';
			self::set( $post_id, Ids::eventful( 'META_STATUS' ), $status );
		}
		if ( array_key_exists( 'status_reason', $data ) ) {
			self::set( $post_id, Ids::eventful( 'META_STATUS_REASON' ), sanitize_textarea_field( (string) $data['status_reason'] ) );
		}
		if ( array_key_exists( 'sticky', $data ) ) {
			// The Events Calendar marks "sticky in month view" with menu_order -1.
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'menu_order' => $data['sticky'] ? -1 : 0 ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- avoids a save_post loop.
			clean_post_cache( $post_id );
		}
		if ( '' === (string) get_post_meta( $post_id, Ids::eventful( 'META_ORIGIN' ), true ) ) {
			self::set( $post_id, Ids::eventful( 'META_ORIGIN' ), isset( $data['origin'] ) ? sanitize_key( $data['origin'] ) : 'eventful' );
		}
		return true;
	}

	/**
	 * Store dates: local, UTC, duration, time zone and abbreviation.
	 *
	 * @param int   $post_id Event ID.
	 * @param array $data    Fields.
	 * @return true|\WP_Error
	 */
	private static function save_dates( $post_id, array $data ) {
		$tz_name = isset( $data['timezone'] ) && '' !== $data['timezone'] ? (string) $data['timezone'] : (string) get_post_meta( $post_id, Ids::eventful( 'META_TIMEZONE' ), true );
		$tz      = self::timezone( $tz_name );
		$all_day = array_key_exists( 'all_day', $data ) ? (bool) $data['all_day'] : self::truthy( get_post_meta( $post_id, Ids::eventful( 'META_ALL_DAY' ), true ) );
		$start_s = isset( $data['start'] ) ? (string) $data['start'] : (string) get_post_meta( $post_id, Ids::eventful( 'META_START' ), true );
		$end_s   = isset( $data['end'] ) ? (string) $data['end'] : (string) get_post_meta( $post_id, Ids::eventful( 'META_END' ), true );

		try {
			$start = new \DateTimeImmutable( $start_s, $tz );
			$end   = new \DateTimeImmutable( '' === $end_s ? $start_s : $end_s, $tz );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'eventful_bad_date', __( 'The event date is not valid.', 'eventful' ) );
		}
		if ( $all_day ) {
			$start = $start->setTime( 0, 0, 0 );
			$end   = $end->setTime( 23, 59, 59 );
		}
		if ( $end < $start ) {
			$end = $start;
		}
		$utc = new \DateTimeZone( 'UTC' );
		self::set( $post_id, Ids::eventful( 'META_START' ), $start->format( 'Y-m-d H:i:s' ) );
		self::set( $post_id, Ids::eventful( 'META_END' ), $end->format( 'Y-m-d H:i:s' ) );
		self::set( $post_id, Ids::eventful( 'META_START_UTC' ), $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
		self::set( $post_id, Ids::eventful( 'META_END_UTC' ), $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
		self::set( $post_id, Ids::eventful( 'META_DURATION' ), (string) ( $end->getTimestamp() - $start->getTimestamp() ) );
		self::set( $post_id, Ids::eventful( 'META_TIMEZONE' ), $tz->getName() );
		self::set( $post_id, Ids::eventful( 'META_TIMEZONE_ABBR' ), $start->format( 'T' ) );
		self::set( $post_id, Ids::eventful( 'META_ALL_DAY' ), $all_day ? 'yes' : '' );
		return true;
	}

	/**
	 * Time zone object from a name; falls back to the site time zone.
	 *
	 * @param string $name IANA name or UTC±H.
	 * @return \DateTimeZone
	 */
	public static function timezone( $name ) {
		$name = (string) $name;
		if ( '' !== $name ) {
			if ( preg_match( '/^UTC([+-])(\d{1,2})(?:[:.](\d{1,2}))?$/', $name, $m ) ) {
				return new \DateTimeZone( sprintf( '%s%02d:%02d', $m[1], $m[2], isset( $m[3] ) ? ( '5' === $m[3] ? 30 : (int) $m[3] ) : 0 ) );
			}
			try {
				return new \DateTimeZone( $name );
			} catch ( \Exception $e ) {
				unset( $e ); // Fall through to the site time zone.
			}
		}
		return wp_timezone();
	}

	/**
	 * Numbers in a cost string ("10-20", "$5", "Free" → []).
	 *
	 * @param string $cost Cost.
	 * @return float[]
	 */
	public static function cost_numbers( $cost ) {
		preg_match_all( '/\d+(?:[.,]\d+)?/', (string) $cost, $m );
		return array_map( static function ( $n ) {
			return (float) str_replace( ',', '.', $n );
		}, $m[0] );
	}

	/**
	 * Loose truthiness as calendar meta stores it.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function truthy( $v ) {
		if ( is_bool( $v ) ) {
			return $v;
		}
		return in_array( strtolower( (string) $v ), array( '1', 'yes', 'true', 'on', 'y' ), true );
	}

	/**
	 * The event's venues: `venue_id` sets the first, `venue_ids` all of them
	 * (one meta row each, as The Events Calendar Pro stores them).
	 *
	 * @param int   $post_id Event.
	 * @param array $data    Data.
	 * @return void
	 */
	private static function save_venues( $post_id, array $data ) {
		$key   = Ids::eventful( 'META_VENUE_ID' );
		$valid = static function ( $id ) {
			$id = absint( $id );
			return $id && Ids::eventful( 'VENUE' ) === get_post_type( $id ) ? $id : 0;
		};
		$now = array_values( array_filter( array_map( 'absint', (array) get_post_meta( $post_id, $key ) ) ) );
		/**
		 * Whether an event may have more than one venue (Eventful Pro, as The
		 * Events Calendar Pro). Then `venue_ids` sets them all, in order.
		 *
		 * @param bool $multiple Multiple venues.
		 */
		if ( array_key_exists( 'venue_ids', $data ) && apply_filters( 'eventful_standalone_multiple_venues', false ) ) {
			$ids   = array_map( $valid, (array) $data['venue_ids'] );
			$first = array_key_exists( 'venue_id', $data ) ? $valid( $data['venue_id'] ) : 0;
			if ( $first ) {
				array_unshift( $ids, $first ); // `venue_id`, when sent, is the first venue.
			}
			$ids = array_values( array_unique( array_filter( $ids ) ) );
		} elseif ( array_key_exists( 'venue_id', $data ) ) {
			// The first venue; more venues (copied from The Events Calendar Pro) are kept.
			$first = $valid( $data['venue_id'] );
			$ids   = $first ? array_values( array_unique( array_merge( array( $first ), array_filter( array_map( $valid, array_slice( $now, 1 ) ) ) ) ) ) : array();
		} else {
			return;
		}
		if ( $ids === $now ) {
			return;
		}
		delete_post_meta( $post_id, $key );
		foreach ( $ids as $id ) {
			add_post_meta( $post_id, $key, $id );
		}
	}

	/**
	 * Update or delete (empty) a meta value.
	 *
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @return void
	 */
	private static function set( $post_id, $key, $value ) {
		if ( '' === $value || null === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, $value );
	}
}
