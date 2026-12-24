<?php
/**
 * Events, venues and organizers as plain arrays: the one place that reads and
 * writes their editable fields. Used by the React admin (Admin\Rest\Records_Rest),
 * the block editor panel (the `eventful_details` REST field) and the classic
 * meta boxes (Admin\Editor), so every screen saves the same way.
 *
 * @package Eventful
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Records {

	/**
	 * Venue fields: API key => [ Eventful identifier, input type ].
	 *
	 * @return array
	 */
	public static function venue_fields() {
		return array(
			'address'        => array( 'VENUE_ADDRESS', 'text' ),
			'city'           => array( 'VENUE_CITY', 'text' ),
			'state_province' => array( 'VENUE_STATE_PROVINCE', 'text' ),
			'zip'            => array( 'VENUE_ZIP', 'text' ),
			'country'        => array( 'VENUE_COUNTRY', 'text' ),
			'phone'          => array( 'VENUE_PHONE', 'text' ),
			'url'            => array( 'VENUE_URL', 'url' ),
		);
	}

	/**
	 * Organizer fields: API key => [ Eventful identifier, input type ].
	 *
	 * @return array
	 */
	public static function organizer_fields() {
		return array(
			'phone'   => array( 'ORGANIZER_PHONE', 'text' ),
			'website' => array( 'ORGANIZER_WEBSITE', 'url' ),
			'email'   => array( 'ORGANIZER_EMAIL', 'email' ),
		);
	}

	/* ── Events ─────────────────────────────────────────────────────────── */

	/**
	 * The editable details of an event.
	 *
	 * @param int $id Event ID.
	 * @return array
	 */
	public static function event_details( $id ) {
		$m     = static function ( $name ) use ( $id ) {
			return (string) get_post_meta( $id, Ids::eventful( $name ), true );
		};
		$start = $m( 'META_START' );
		$end   = $m( 'META_END' );
		$tz    = $m( 'META_TIMEZONE' );
		if ( '' === $start ) {
			$today = current_time( 'Y-m-d' );
			$start = $today . ' 08:00:00';
			$end   = $today . ' 17:00:00';
		}
		$details = array(
			'start_date'         => substr( $start, 0, 10 ),
			'start_time'         => substr( $start, 11, 5 ),
			'end_date'           => substr( '' === $end ? $start : $end, 0, 10 ),
			'end_time'           => substr( '' === $end ? $start : $end, 11, 5 ),
			'all_day'            => Event_Writer::truthy( $m( 'META_ALL_DAY' ) ),
			'timezone'           => '' === $tz ? wp_timezone_string() : $tz,
			'cost'               => $m( 'META_COST' ),
			'currency_symbol'    => $m( 'META_CURRENCY_SYMBOL' ),
			'currency_code'      => $m( 'META_CURRENCY_CODE' ),
			'currency_position'  => $m( 'META_CURRENCY_POSITION' ),
			'url'                => $m( 'META_URL' ),
			'venue_id'           => absint( $m( 'META_VENUE_ID' ) ),
			'organizer_ids'      => array_values( array_filter( array_map( 'absint', (array) get_post_meta( $id, Ids::eventful( 'META_ORGANIZER_ID' ) ) ) ) ),
			'featured'           => '1' === $m( 'META_FEATURED' ),
			'hide_from_listings' => Event_Writer::truthy( $m( 'META_HIDE_FROM_LISTS' ) ),
			'sticky'             => -1 === (int) get_post_field( 'menu_order', $id ),
			'show_map'           => 'false' !== $m( 'META_SHOW_MAP' ),
			'show_map_link'      => 'false' !== $m( 'META_SHOW_MAP_LINK' ),
			'status'             => $m( 'META_STATUS' ),
			'status_reason'      => $m( 'META_STATUS_REASON' ),
		);
		/**
		 * An event's editable details (the React event form, the block editor
		 * panel). Eventful Pro adds its own keys; save_event_details() passes
		 * them back through `eventful_standalone_save_event_details`.
		 *
		 * @param array $details Details.
		 * @param int   $id      Event ID.
		 */
		return (array) apply_filters( 'eventful_standalone_event_details', $details, $id );
	}

	/**
	 * Save an event's details from form input (the shape event_details()
	 * returns). Optional `new_venue` / `new_organizer` arrays (with `name`)
	 * create a venue or organizer and use it.
	 *
	 * Only keys present in the input are written, so a partial update leaves
	 * the rest as it is. Dates are written together: when any of the date
	 * keys is present, the others are taken from the current values.
	 *
	 * @param int   $id Event ID.
	 * @param array $in Input.
	 * @return true|\WP_Error
	 */
	public static function save_event_details( $id, array $in ) {
		$now  = self::event_details( $id );
		$data = array();
		$text = static function ( $k ) use ( $in ) {
			return sanitize_text_field( (string) $in[ $k ] );
		};

		$date_keys = array( 'start_date', 'start_time', 'end_date', 'end_time', 'all_day', 'timezone' );
		if ( array_intersect( $date_keys, array_keys( $in ) ) ) {
			$v = array();
			foreach ( $date_keys as $k ) {
				$v[ $k ] = array_key_exists( $k, $in ) ? $in[ $k ] : $now[ $k ];
			}
			$day  = static function ( $d ) {
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ? (string) $d : '';
			};
			$time = static function ( $t, $fallback ) {
				return preg_match( '/^\d{2}:\d{2}$/', (string) $t ) ? (string) $t : $fallback;
			};
			$start_day = $day( $v['start_date'] );
			if ( '' === $start_day ) {
				return new \WP_Error( 'eventful_bad_date', __( 'Enter a valid start date.', 'eventful' ), array( 'status' => 400 ) );
			}
			$end_day = $day( $v['end_date'] );
			$end_day = '' === $end_day ? $start_day : $end_day;
			$start   = $start_day . ' ' . $time( $v['start_time'], '08:00' ) . ':00';
			$end     = $end_day . ' ' . $time( $v['end_time'], '17:00' ) . ':00';
			$all_day = Event_Writer::truthy( $v['all_day'] );
			if ( ( $all_day ? $end_day < $start_day : $end < $start ) ) {
				return new \WP_Error( 'eventful_bad_range', __( 'The event cannot end before it starts.', 'eventful' ), array( 'status' => 400 ) );
			}
			$data['start']    = $start;
			$data['end']      = $end;
			$data['all_day']  = $all_day;
			$data['timezone'] = sanitize_text_field( (string) $v['timezone'] );
		}

		foreach ( array( 'cost', 'currency_symbol', 'currency_position', 'status' ) as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$data[ $k ] = $text( $k );
			}
		}
		if ( array_key_exists( 'currency_code', $in ) ) {
			$data['currency_code'] = strtoupper( $text( 'currency_code' ) );
		}
		if ( array_key_exists( 'url', $in ) ) {
			$data['url'] = (string) $in['url'];
		}
		if ( array_key_exists( 'status_reason', $in ) ) {
			$data['status_reason'] = (string) $in['status_reason'];
		}
		foreach ( array( 'featured', 'hide_from_listings', 'sticky', 'show_map', 'show_map_link' ) as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$data[ $k ] = Event_Writer::truthy( $in[ $k ] );
			}
		}

		if ( array_key_exists( 'venue_id', $in ) ) {
			$data['venue_id'] = absint( $in['venue_id'] );
		}
		if ( array_key_exists( 'venue_ids', $in ) ) {
			// Used only when an event may have several venues (Event_Writer).
			$data['venue_ids'] = array_map( 'absint', (array) $in['venue_ids'] );
		}
		if ( ! empty( $in['new_venue'] ) && is_array( $in['new_venue'] ) ) {
			$new = self::create_linked( 'venue', $in['new_venue'] );
			if ( $new ) {
				$data['venue_id'] = $new;
				if ( isset( $data['venue_ids'] ) ) {
					array_unshift( $data['venue_ids'], $new ); // The new venue is the first.
				}
			}
		}
		if ( array_key_exists( 'organizer_ids', $in ) ) {
			$data['organizer_ids'] = array_map( 'absint', (array) $in['organizer_ids'] );
		}
		if ( ! empty( $in['new_organizer'] ) && is_array( $in['new_organizer'] ) ) {
			$new = self::create_linked( 'organizer', $in['new_organizer'] );
			if ( $new ) {
				$data['organizer_ids'] = array_merge( isset( $data['organizer_ids'] ) ? $data['organizer_ids'] : $now['organizer_ids'], array( $new ) );
			}
		}

		$saved = $data ? Event_Writer::save( $id, $data ) : true;
		if ( true === $saved ) {
			/**
			 * After an event's details are saved from form input. Eventful Pro
			 * saves the keys it added to event_details() here.
			 *
			 * @param int   $id Event ID.
			 * @param array $in The raw input (only the keys that were sent).
			 */
			do_action( 'eventful_standalone_save_event_details', $id, $in );
		}
		return $saved;
	}

	/* ── Venues and organizers ──────────────────────────────────────────── */

	/**
	 * Fields of a linked kind.
	 *
	 * @param string $kind venue|organizer.
	 * @return array
	 */
	public static function fields( $kind ) {
		return 'venue' === $kind ? self::venue_fields() : self::organizer_fields();
	}

	/**
	 * Post type of a linked kind.
	 *
	 * @param string $kind venue|organizer.
	 * @return string
	 */
	public static function post_type( $kind ) {
		return Ids::eventful( 'venue' === $kind ? 'VENUE' : 'ORGANIZER' );
	}

	/**
	 * The editable values of a venue or organizer.
	 *
	 * @param string $kind venue|organizer.
	 * @param int    $id   Post ID.
	 * @return array
	 */
	public static function linked_values( $kind, $id ) {
		$out = array();
		foreach ( self::fields( $kind ) as $key => $f ) {
			$out[ $key ] = (string) get_post_meta( $id, Ids::eventful( $f[0] ), true );
		}
		if ( 'venue' === $kind ) {
			$out['show_map']      = 'false' !== get_post_meta( $id, Ids::eventful( 'VENUE_SHOW_MAP' ), true );
			$out['show_map_link'] = 'false' !== get_post_meta( $id, Ids::eventful( 'VENUE_SHOW_MAP_LINK' ), true );
		}
		/**
		 * The editable values of a venue or organizer (Eventful Pro adds its
		 * categories).
		 *
		 * @param array  $out  Values.
		 * @param string $kind venue|organizer.
		 * @param int    $id   Post ID.
		 */
		return (array) apply_filters( 'eventful_standalone_linked_values', $out, $kind, (int) $id );
	}

	/**
	 * Write the values of a venue or organizer (keys as linked_values()).
	 * Only keys present are written; an empty value deletes the meta.
	 *
	 * @param string $kind venue|organizer.
	 * @param int    $id   Post ID.
	 * @param array  $in   Input.
	 * @return void
	 */
	public static function save_linked( $kind, $id, array $in ) {
		foreach ( self::fields( $kind ) as $key => $f ) {
			if ( ! array_key_exists( $key, $in ) ) {
				continue;
			}
			$meta = Ids::eventful( $f[0] );
			$val  = (string) $in[ $key ];
			if ( 'url' === $f[1] ) {
				$val = esc_url_raw( $val );
			} elseif ( 'email' === $f[1] ) {
				$val = sanitize_email( $val );
			} else {
				$val = sanitize_text_field( $val );
			}
			if ( '' === $val ) {
				delete_post_meta( $id, $meta );
			} else {
				update_post_meta( $id, $meta, $val );
			}
			if ( 'state_province' === $key ) {
				// The calendar also reads State/Province separately.
				update_post_meta( $id, Ids::eventful( 'VENUE_STATE' ), $val );
			}
		}
		if ( 'venue' === $kind ) {
			foreach ( array( 'show_map' => 'VENUE_SHOW_MAP', 'show_map_link' => 'VENUE_SHOW_MAP_LINK' ) as $key => $name ) {
				if ( array_key_exists( $key, $in ) ) {
					update_post_meta( $id, Ids::eventful( $name ), Event_Writer::truthy( $in[ $key ] ) ? '1' : 'false' );
				}
			}
		}
		/**
		 * After a venue's or organizer's values are written.
		 *
		 * @param string $kind venue|organizer.
		 * @param int    $id   Post ID.
		 * @param array  $in   Input (keys as linked_values()).
		 */
		do_action( 'eventful_standalone_save_linked', $kind, (int) $id, $in );
	}

	/**
	 * Create a venue or organizer from a name and fields.
	 *
	 * @param string $kind venue|organizer.
	 * @param array  $in   `name` plus fields.
	 * @return int New ID, or 0 (no name, or not allowed).
	 */
	public static function create_linked( $kind, array $in ) {
		$name = isset( $in['name'] ) ? sanitize_text_field( (string) $in['name'] ) : '';
		if ( '' === $name || ! Capabilities::can_create_linked( $kind ) ) {
			return 0;
		}
		$id = wp_insert_post( array( 'post_type' => self::post_type( $kind ), 'post_title' => $name, 'post_status' => 'publish' ), true );
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		self::save_linked( $kind, (int) $id, $in );
		return (int) $id;
	}

	/**
	 * Number of events that use a venue or organizer.
	 *
	 * @param string $kind venue|organizer.
	 * @param int[]  $ids  Post IDs.
	 * @return array ID => count.
	 */
	public static function event_counts( $kind, array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$out = array_fill_keys( $ids, 0 );
		if ( ! $ids ) {
			return $out;
		}
		$key = Ids::eventful( 'venue' === $kind ? 'META_VENUE_ID' : 'META_ORGANIZER_ID' );
		$in  = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value AS id, COUNT(DISTINCT pm.post_id) AS n FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft') WHERE pm.meta_key = %s AND pm.meta_value IN ({$in}) GROUP BY pm.meta_value", array_merge( array( Ids::eventful( 'EVENT' ), $key ), array_map( 'strval', $ids ) ) ), ARRAY_A );
		foreach ( $rows as $r ) {
			$out[ (int) $r['id'] ] = (int) $r['n'];
		}
		return $out;
	}
}
