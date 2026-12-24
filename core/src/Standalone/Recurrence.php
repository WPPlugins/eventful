<?php
/**
 * Recurring events: how they are stored (D-71). Each date of a recurring event
 * is its own event post, so every list, view, layout, feed and search shows
 * them with no special query. The first event (the "series root") keeps the
 * rules; the other dates point to it. Eventful Pro edits and generates them;
 * the migration copies The Events Calendar Pro's (D-72). Without Pro they are
 * plain events, with all their dates.
 *
 * Fixed dates (D-72): a series copied from The Events Calendar Pro whose dates
 * Eventful's rules do not make exactly keeps its dates as they were copied
 * (META_FIXED). Its dates are then not made again from the rules until the
 * rules are changed; a change of the first event's time moves every date.
 *
 * @package Eventful_Core
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Recurrence {

	/** On the root: the rules (JSON: { rules: [], exclusions: [] }). */
	const META_RULES = '_eventful_recurrence';

	/** On another date: its root's ID (also its post_parent). */
	const META_OF = '_eventful_occurrence_of';

	/** On another date: the start it was made for (local Y-m-d H:i:s), the key for regenerating. */
	const META_KEY = '_eventful_occurrence_key';

	/** On a root: its dates are kept as copied (JSON fingerprint of the first event's time, see fingerprint()). */
	const META_FIXED = '_eventful_recurrence_fixed';

	/**
	 * The rules of a root (empty when it does not repeat).
	 *
	 * @param int $id Event.
	 * @return array{rules: array, exclusions: array}
	 */
	public static function rules( $id ) {
		$raw = get_post_meta( (int) $id, self::META_RULES, true );
		$val = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		return array(
			'rules'      => is_array( $val ) && isset( $val['rules'] ) && is_array( $val['rules'] ) ? array_values( $val['rules'] ) : array(),
			'exclusions' => is_array( $val ) && isset( $val['exclusions'] ) && is_array( $val['exclusions'] ) ? array_values( $val['exclusions'] ) : array(),
		);
	}

	/**
	 * Store a root's rules (none: delete).
	 *
	 * @param int   $id    Event.
	 * @param array $rules { rules, exclusions }.
	 * @return void
	 */
	public static function set_rules( $id, array $rules ) {
		if ( empty( $rules['rules'] ) ) {
			delete_post_meta( (int) $id, self::META_RULES );
			delete_post_meta( (int) $id, self::META_FIXED );
			return;
		}
		update_post_meta(
			(int) $id,
			self::META_RULES,
			wp_slash( wp_json_encode( array( 'rules' => array_values( $rules['rules'] ), 'exclusions' => array_values( isset( $rules['exclusions'] ) ? $rules['exclusions'] : array() ) ) ) )
		);
	}

	/**
	 * The root of an event: itself when it is a root or a single event.
	 *
	 * @param int $id Event.
	 * @return int
	 */
	public static function root_of( $id ) {
		$of = (int) get_post_meta( (int) $id, self::META_OF, true );
		return $of && Ids::eventful( 'EVENT' ) === get_post_type( $of ) ? $of : (int) $id;
	}

	/**
	 * Whether an event is another date of a recurring event.
	 *
	 * @param int $id Event.
	 * @return bool
	 */
	public static function is_occurrence( $id ) {
		return self::root_of( $id ) !== (int) $id;
	}

	/**
	 * Whether an event is the root of a recurring event.
	 *
	 * @param int $id Event.
	 * @return bool
	 */
	public static function is_root( $id ) {
		return '' !== (string) get_post_meta( (int) $id, self::META_RULES, true );
	}

	/**
	 * The other dates of a root (IDs, by start), any status but trash unless asked.
	 *
	 * @param int   $root     Root.
	 * @param array $statuses Post statuses.
	 * @return int[]
	 */
	public static function occurrences( $root, array $statuses = array( 'publish', 'future', 'draft', 'pending', 'private' ) ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => Ids::eventful( 'EVENT' ),
					'post_status'      => $statuses,
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'meta_key'         => Ids::eventful( 'META_START' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- by start.
					'orderby'          => array( 'meta_value' => 'ASC', 'ID' => 'ASC' ),
					'meta_query'       => array( array( 'key' => self::META_OF, 'value' => (string) (int) $root ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the series.
				)
			)
		);
	}

	/**
	 * A fixed series' fingerprint (null when its dates follow the rules).
	 *
	 * @param int $id Root.
	 * @return array|null { time: H:i:s, length: seconds, all_day: bool, timezone: string }.
	 */
	public static function fixed( $id ) {
		$raw = get_post_meta( (int) $id, self::META_FIXED, true );
		$val = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $val ) ? $val : null;
	}

	/**
	 * Mark a root's dates as fixed (with its current time) or as following the rules (false).
	 *
	 * @param int  $id    Root.
	 * @param bool $fixed Fixed.
	 * @return void
	 */
	public static function set_fixed( $id, $fixed ) {
		if ( $fixed ) {
			update_post_meta( (int) $id, self::META_FIXED, wp_slash( wp_json_encode( self::fingerprint( $id ) ) ) );
		} else {
			delete_post_meta( (int) $id, self::META_FIXED );
		}
	}

	/**
	 * An event's time of day, length, all-day flag and time zone.
	 *
	 * @param int $id Event.
	 * @return array
	 */
	public static function fingerprint( $id ) {
		$start = (string) get_post_meta( (int) $id, Ids::eventful( 'META_START' ), true );
		$end   = (string) get_post_meta( (int) $id, Ids::eventful( 'META_END' ), true );
		$s     = strtotime( $start . ' UTC' );
		$e     = strtotime( ( '' === $end ? $start : $end ) . ' UTC' );
		return array(
			'time'     => strlen( $start ) >= 19 ? substr( $start, 11, 8 ) : '00:00:00',
			'length'   => false !== $s && false !== $e ? max( 0, $e - $s ) : 0,
			'all_day'  => Event_Writer::truthy( get_post_meta( (int) $id, Ids::eventful( 'META_ALL_DAY' ), true ) ),
			'timezone' => (string) get_post_meta( (int) $id, Ids::eventful( 'META_TIMEZONE' ), true ),
		);
	}
}
