<?php
/**
 * Event series (The Events Calendar Pro's; D-73): how they are stored. A series
 * is a post of its own (Ids SERIES: title, description, "show the series
 * title on its events" in SERIES_SHOW_TITLE); an event belongs to at most one
 * series (META on the event: the series' ID; every date of a recurring event
 * carries it). Eventful Pro edits and shows them; the migration copies The
 * Events Calendar Pro's. Without Pro the link stays on the events, unused.
 *
 * @package Eventful_Core
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Series {

	/** On an event: its series' ID. */
	const META = '_eventful_series';

	/**
	 * The series an event belongs to (0: none, or the series is gone).
	 *
	 * @param int $event Event.
	 * @return int
	 */
	public static function of( $event ) {
		$id = (int) get_post_meta( (int) $event, self::META, true );
		return $id && Ids::eventful( 'SERIES' ) === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Put an event in a series (0 takes it out).
	 *
	 * @param int $event  Event.
	 * @param int $series Series.
	 * @return void
	 */
	public static function set( $event, $series ) {
		$series = (int) $series;
		if ( $series && Ids::eventful( 'SERIES' ) === get_post_type( $series ) ) {
			update_post_meta( (int) $event, self::META, $series );
		} else {
			delete_post_meta( (int) $event, self::META );
		}
	}

	/**
	 * Events of a series, by start.
	 *
	 * @param int   $series   Series.
	 * @param array $statuses Statuses.
	 * @return int[]
	 */
	public static function events( $series, array $statuses = array( 'publish', 'future', 'draft', 'pending', 'private' ) ) {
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
					'meta_query'       => array( array( 'key' => self::META, 'value' => (string) (int) $series ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the series.
				)
			)
		);
	}
}
