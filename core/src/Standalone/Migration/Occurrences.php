<?php
/**
 * Copies the dates of The Events Calendar Pro's recurring events (D-72).
 *
 * READS The Events Calendar's occurrence table, posts and meta; WRITES only
 * Eventful's own posts. Runs after the events step: the first date of a
 * recurring event is the event's copy (the series root); every other date
 * becomes an event post of its own that points to the root (core
 * Recurrence), with the root's content, meta and terms and its own dates.
 *
 * - Custom tables (TEC 6+, `tec_occurrences`): one post per occurrence row,
 *   with that row's dates exactly as The Events Calendar Pro made them.
 *   Mapping kind `occurrence`, keyed by the occurrence ID; the first row maps
 *   to the root itself.
 * - Older Pro versions (child event posts with a post_parent): the children
 *   were copied as events; they are linked to their parent's copy.
 *
 * The rules come from the edition that edits recurring events (Eventful Pro,
 * filter `eventful_migration_recurrence_rules`): rules that make exactly the
 * copied dates are kept as they are; otherwise the dates are kept as copied
 * (core Recurrence::META_FIXED). Without an edition that supports recurring
 * events the migration does not start while there are any (Preflight).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Occurrences {

	/** Mapping kind. */
	const KIND = 'occurrence';

	/** Marker value prefix on a date's copy (`_eventful_migrated_from`). */
	const PREFIX = 'occurrence:';

	/** The Events Calendar Pro's provisional post ID base (option, default). */
	const BASE_OPTION  = 'tec_custom_tables_v1_provisional_post_base_provisional_id';
	const BASE_DEFAULT = 10000000;

	/** Date meta that is each date's own (not copied from the root). */
	const DATE_KEYS = array( 'META_START', 'META_END', 'META_START_UTC', 'META_END_UTC', 'META_DURATION' );

	/**
	 * Whether an active edition can edit recurring events (Eventful Pro).
	 * Without it, recurring events block the migration.
	 *
	 * @return bool
	 */
	public static function supported() {
		return (bool) apply_filters( 'eventful_migration_recurring_supported', false );
	}

	/**
	 * The occurrence table, when there is one.
	 *
	 * @return string Table name, or ''.
	 */
	public static function table() {
		global $wpdb;
		static $cache = array();
		$t = $wpdb->prefix . 'tec_occurrences';
		if ( ! isset( $cache[ $t ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration read.
			$cache[ $t ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
		}
		return $cache[ $t ] ? $t : '';
	}

	/**
	 * Status list for SQL.
	 *
	 * @return string
	 */
	private static function statuses() {
		return "'" . implode( "','", Copier::STATUSES ) . "'";
	}

	/**
	 * Source events with more than one date, after a cursor.
	 *
	 * @param int $after Last processed ID.
	 * @param int $limit Batch size.
	 * @return int[]
	 */
	public static function source_ids( $after, $limit ) {
		global $wpdb;
		$type   = Ids::tec( 'EVENT' );
		$status = self::statuses();
		$ids    = array();
		$table  = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- migration read; table from $wpdb->prefix, fixed status list.
		if ( $table ) {
			$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT o.post_id FROM `{$table}` o INNER JOIN {$wpdb->posts} p ON p.ID = o.post_id AND p.post_type = %s AND p.post_status IN ({$status}) WHERE o.post_id > %d GROUP BY o.post_id HAVING COUNT(*) > 1 ORDER BY o.post_id ASC LIMIT %d", $type, $after, $limit ) );
		}
		$parents = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT c.post_parent FROM {$wpdb->posts} c INNER JOIN {$wpdb->posts} p ON p.ID = c.post_parent AND p.post_type = %s AND p.post_status IN ({$status}) WHERE c.post_type = %s AND c.post_status IN ({$status}) AND c.post_parent > %d ORDER BY c.post_parent ASC LIMIT %d", $type, $type, $after, $limit ) );
		// phpcs:enable
		$ids = array_unique( array_map( 'intval', array_merge( $ids, $parents ) ) );
		sort( $ids );
		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Dates that become posts of their own: occurrence rows other than each
	 * copied event's first, and child events of older Pro versions.
	 *
	 * @return array{rows:int,children:int}
	 */
	public static function source_count() {
		global $wpdb;
		$type   = Ids::tec( 'EVENT' );
		$status = self::statuses();
		$table  = self::table();
		$rows   = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- migration read.
		if ( $table ) {
			$rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(n - 1), 0) FROM (SELECT COUNT(*) AS n FROM `{$table}` o INNER JOIN {$wpdb->posts} p ON p.ID = o.post_id AND p.post_type = %s AND p.post_status IN ({$status}) GROUP BY o.post_id HAVING COUNT(*) > 1) t", $type ) );
		}
		$children = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} c INNER JOIN {$wpdb->posts} p ON p.ID = c.post_parent AND p.post_type = %s AND p.post_status IN ({$status}) WHERE c.post_type = %s AND c.post_status IN ({$status}) AND c.post_parent > 0", $type, $type ) );
		// phpcs:enable
		return array( 'rows' => $rows, 'children' => $children );
	}

	/**
	 * Recurring events in the source (for the preflight).
	 *
	 * @return int
	 */
	public static function source_series() {
		$n = 0;
		$after = 0;
		do {
			$ids    = self::source_ids( $after, 500 );
			$n     += count( $ids );
			$after  = $ids ? end( $ids ) : 0;
		} while ( count( $ids ) === 500 );
		return $n;
	}

	/**
	 * Copy (or re-sync) the dates of one recurring event.
	 *
	 * @param int    $old_id Source event (the series' post).
	 * @param string $run_id Run.
	 * @return array<string,int> created, updated, unchanged, skipped, deleted.
	 */
	public static function copy_series( $old_id, $run_id ) {
		$stats = array( 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'deleted' => 0 );
		$row   = Map::get( 'event', $old_id );
		$root  = $row && 'done' === $row['status'] ? (int) $row['new_id'] : 0;
		if ( ! $root || ! Map::is_copy( 'event', $root, $old_id ) ) {
			Copier::report_problem( self::KIND, $old_id, 'the event was not copied, so its other dates were not either' );
			++$stats['skipped'];
			return $stats;
		}

		$dates = array();
		$table = self::table();
		$rows  = $table ? self::rows( $old_id ) : array();
		if ( count( $rows ) > 1 ) {
			$stats = self::copy_rows( $old_id, $root, $rows, $run_id, $stats );
		}
		$stats = self::link_children( $old_id, $root, $stats );

		foreach ( Recurrence::occurrences( $root ) as $id ) {
			$dates[] = array( (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ), (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true ) );
		}
		self::write_rules( $old_id, $root, $dates );
		return $stats;
	}

	/**
	 * Occurrence rows of a source event, by start.
	 *
	 * @param int $old_id Source event.
	 * @return array[]
	 */
	private static function rows( $old_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- migration read; table from $wpdb->prefix.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT occurrence_id, start_date, end_date, start_date_utc, end_date_utc, duration FROM `{$table}` WHERE post_id = %d ORDER BY start_date ASC, occurrence_id ASC", $old_id ), ARRAY_A );
	}

	/**
	 * Custom tables: one post per row (the first row is the root).
	 *
	 * @param int    $old_id Source event.
	 * @param int    $root   Root copy.
	 * @param array  $rows   Rows.
	 * @param string $run_id Run.
	 * @param array  $stats  Stats.
	 * @return array Stats.
	 */
	private static function copy_rows( $old_id, $root, array $rows, $run_id, array $stats ) {
		global $wpdb;
		$root_start = (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true );
		$first      = -1;
		foreach ( $rows as $i => $r ) {
			if ( $r['start_date'] === $root_start ) {
				$first = $i;
				break;
			}
		}
		if ( $first < 0 ) {
			// The calendar's first date is not the event's own (a rule with its
			// own time also moves the first date): the copy keeps the event's own
			// date, as The Events Calendar's event page shows it.
			$first = 0;
			Copier::report_problem( self::KIND, $old_id, sprintf( 'the first date in The Events Calendar Pro\'s calendar was %1$s; the copy keeps the event\'s own date, %2$s', $rows[0]['start_date'], $root_start ) );
		}
		$root_row  = Map::get( 'event', $old_id );
		$root_post = get_post( $root );
		$slug      = $root_row ? (string) $root_row['old_slug'] : '';
		$keep      = array();
		foreach ( $rows as $i => $r ) {
			$oid = (int) $r['occurrence_id'];
			if ( $i === $first ) {
				Map::put( self::KIND, $oid, array( 'new_id' => $root, 'old_slug' => self::old_slug( $slug, $r['start_date'] ), 'new_slug' => '', 'source_hash' => '', 'status' => 'done', 'run_id' => $run_id ) );
				continue;
			}
			$hash  = md5( wp_json_encode( array( $r, $root_row ? $root_row['source_hash'] : '', $root_post->post_name ) ) );
			$have  = Map::get( self::KIND, $oid );
			$id    = $have ? (int) $have['new_id'] : 0;
			$ours  = $id && self::is_ours( $id, $oid );
			if ( $ours && 'done' === $have['status'] && $have['source_hash'] === $hash && (int) get_post_meta( $id, Recurrence::META_OF, true ) === $root ) {
				$keep[] = $id;
				++$stats['unchanged'];
				continue;
			}
			$action = $ours ? 'updated' : 'created';
			if ( ! $ours ) {
				$id = wp_insert_post(
					array(
						'post_type'   => Ids::eventful( 'EVENT' ),
						'post_status' => 'draft',
						'post_title'  => $root_post->post_title,
						'post_author' => (int) $root_post->post_author,
						'meta_input'  => array( Copier::MARKER => self::PREFIX . $oid ),
					),
					true
				);
				if ( is_wp_error( $id ) || ! $id ) {
					Copier::report_problem( self::KIND, $oid, is_wp_error( $id ) ? $id->get_error_message() : 'insert failed' );
					++$stats['skipped'];
					continue;
				}
			}
			Map::put( self::KIND, $oid, array( 'new_id' => (int) $id, 'old_slug' => self::old_slug( $slug, $r['start_date'] ), 'new_slug' => '', 'source_hash' => '', 'status' => 'partial', 'run_id' => $run_id ) );
			$fields = array(
				'post_title'            => $root_post->post_title,
				'post_content'          => $root_post->post_content,
				'post_excerpt'          => $root_post->post_excerpt,
				'post_content_filtered' => $root_post->post_content_filtered,
				'post_status'           => $root_post->post_status,
				'post_author'           => (int) $root_post->post_author,
				'post_date'             => $root_post->post_date,
				'post_date_gmt'         => $root_post->post_date_gmt,
				'post_modified'         => $root_post->post_modified,
				'post_modified_gmt'     => $root_post->post_modified_gmt,
				'post_password'         => $root_post->post_password,
				'menu_order'            => (int) $root_post->menu_order,
				'comment_status'        => $root_post->comment_status,
				'ping_status'           => $root_post->ping_status,
				'post_parent'           => $root,
				'post_name'             => '' !== $root_post->post_name ? wp_unique_post_slug( $root_post->post_name . '-' . substr( $r['start_date'], 0, 10 ), $id, $root_post->post_status, Ids::eventful( 'EVENT' ), $root ) : '',
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact copy into our own post (no publishing hooks).
			$wpdb->update( $wpdb->posts, $fields, array( 'ID' => $id ) );
			clean_post_cache( $id );
			wp_clear_scheduled_hook( 'publish_future_post', array( (int) $id ) );
			if ( 'future' === $fields['post_status'] ) {
				wp_schedule_single_event( strtotime( $fields['post_date_gmt'] . ' GMT' ), 'publish_future_post', array( (int) $id ) );
			}
			self::copy_meta( $root, $id, $oid, $r );
			foreach ( array( 'CATEGORY', 'TAG' ) as $tax ) {
				$terms = wp_get_object_terms( $root, Ids::eventful( $tax ), array( 'fields' => 'ids' ) );
				wp_set_object_terms( $id, is_wp_error( $terms ) ? array() : $terms, Ids::eventful( $tax ) );
			}
			Map::put( self::KIND, $oid, array( 'new_id' => (int) $id, 'old_slug' => self::old_slug( $slug, $r['start_date'] ), 'new_slug' => $fields['post_name'], 'source_hash' => $hash, 'status' => 'done', 'run_id' => $run_id ) );
			$keep[] = (int) $id;
			++$stats[ $action ];
		}

		// Dates that are gone from the source (a re-run after it changed).
		$wanted = array();
		foreach ( $rows as $r ) {
			$wanted[] = (int) $r['occurrence_id'];
		}
		foreach ( Recurrence::occurrences( $root ) as $id ) {
			$marker = (string) get_post_meta( $id, Copier::MARKER, true );
			if ( 0 !== strpos( $marker, self::PREFIX ) || in_array( $id, $keep, true ) ) {
				continue;
			}
			$oid = (int) substr( $marker, strlen( self::PREFIX ) );
			if ( ! in_array( $oid, $wanted, true ) ) {
				wp_clear_scheduled_hook( 'publish_future_post', array( (int) $id ) );
				wp_delete_post( $id, true );
				Map::delete( self::KIND, $oid );
				++$stats['deleted'];
			}
		}
		return $stats;
	}

	/**
	 * A date's meta: the root's (without its dates and series data), then its own dates.
	 *
	 * @param int   $root Root copy.
	 * @param int   $id   Date copy.
	 * @param int   $oid  Occurrence ID.
	 * @param array $r    Row.
	 * @return void
	 */
	private static function copy_meta( $root, $id, $oid, array $r ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own copy's meta.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key <> %s", $id, Copier::MARKER ) );
		$skip = array( Copier::MARKER, Recurrence::META_RULES, Recurrence::META_FIXED, Recurrence::META_OF, Recurrence::META_KEY, '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_status', '_wp_trash_meta_time' );
		foreach ( self::DATE_KEYS as $name ) {
			$skip[] = Ids::eventful( $name );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read our own copy's meta, raw.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id ASC", $root ), ARRAY_A ) as $m ) {
			if ( ! in_array( $m['meta_key'], $skip, true ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- raw copy (values are already stored form).
				$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $m['meta_key'], 'meta_value' => $m['meta_value'] ) );
			}
		}
		$utc_start = '' !== (string) $r['start_date_utc'] ? $r['start_date_utc'] : $r['start_date'];
		$utc_end   = '' !== (string) $r['end_date_utc'] ? $r['end_date_utc'] : $r['end_date'];
		$own       = array(
			Ids::eventful( 'META_START' )     => $r['start_date'],
			Ids::eventful( 'META_END' )       => $r['end_date'],
			Ids::eventful( 'META_START_UTC' ) => $utc_start,
			Ids::eventful( 'META_END_UTC' )   => $utc_end,
			Ids::eventful( 'META_DURATION' )  => (string) max( 0, (int) $r['duration'] ),
			Recurrence::META_OF               => (string) $root,
			Recurrence::META_KEY              => $r['start_date'],
		);
		foreach ( $own as $k => $v ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- raw copy.
			$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $k, 'meta_value' => $v ) );
		}
		wp_cache_delete( $id, 'post_meta' );
	}

	/**
	 * Older Pro versions: child events (copied as events) join their parent's copy.
	 *
	 * @param int   $old_id Source parent.
	 * @param int   $root   Root copy.
	 * @param array $stats  Stats.
	 * @return array Stats.
	 */
	private static function link_children( $old_id, $root, array $stats ) {
		global $wpdb;
		$status = self::statuses();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- migration read; fixed status list.
		$children = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ({$status}) ORDER BY ID ASC", $old_id, Ids::tec( 'EVENT' ) ) );
		foreach ( $children as $child ) {
			$copy = Map::new_id( 'event', (int) $child );
			if ( ! $copy || ! Map::is_copy( 'event', $copy, (int) $child ) ) {
				Copier::report_problem( self::KIND, (int) $child, 'a date of a recurring event was not copied' );
				++$stats['skipped'];
				continue;
			}
			$start   = (string) get_post_meta( $copy, Ids::eventful( 'META_START' ), true );
			$changed = (int) get_post_meta( $copy, Recurrence::META_OF, true ) !== (int) $root || (int) get_post_field( 'post_parent', $copy ) !== (int) $root;
			update_post_meta( $copy, Recurrence::META_OF, (int) $root );
			update_post_meta( $copy, Recurrence::META_KEY, $start );
			// Every date is in the first event's series (D-73).
			\ThemeAtelier\EventfulCore\Standalone\Series::set( $copy, (int) get_post_meta( $root, \ThemeAtelier\EventfulCore\Standalone\Series::META, true ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own copy (no hooks).
			$wpdb->update( $wpdb->posts, array( 'post_parent' => (int) $root ), array( 'ID' => $copy ) );
			clean_post_cache( $copy );
			++$stats[ $changed ? 'updated' : 'unchanged' ];
		}
		return $stats;
	}

	/**
	 * The root's rules (from the edition that edits recurring events) and,
	 * when they don't make exactly these dates, fixed dates.
	 *
	 * @param int     $old_id Source event.
	 * @param int     $root   Root copy.
	 * @param array[] $dates  Copied dates other than the first: [ start, end ].
	 * @return void
	 */
	private static function write_rules( $old_id, $root, array $dates ) {
		if ( ! $dates ) {
			Recurrence::set_rules( $root, array( 'rules' => array() ) );
			return;
		}
		$raw = get_post_meta( $old_id, Ids::tec( 'META_RECURRENCE' ), true );
		/**
		 * The Eventful rules for a copied recurring event.
		 *
		 * @param array|null $result  { set: {rules, exclusions}, exact: bool } or null.
		 * @param mixed      $raw     The Events Calendar Pro's rules (`_EventRecurrence`).
		 * @param int        $root    The root copy (its dates are the first event's).
		 * @param array[]    $dates   The other copied dates, by start.
		 * @param int        $old_id  Source event.
		 */
		$r = apply_filters( 'eventful_migration_recurrence_rules', null, $raw, $root, $dates, $old_id );
		if ( ! is_array( $r ) || empty( $r['set']['rules'] ) ) {
			// No edition converts rules: the dates stay as copied.
			$last = substr( $dates[ count( $dates ) - 1 ][0], 0, 10 );
			$r    = array(
				'set'   => array( 'rules' => array( array( 'type' => 'daily', 'interval' => 1, 'end' => array( 'type' => 'on', 'date' => $last ), 'time' => array( 'same' => true ) ) ), 'exclusions' => array() ),
				'exact' => false,
			);
		}
		Recurrence::set_rules( $root, $r['set'] );
		Recurrence::set_fixed( $root, empty( $r['exact'] ) );
		if ( empty( $r['exact'] ) ) {
			Copier::report_note( 'recurrence_fixed', 'events' );
		}
	}

	/**
	 * The Events Calendar Pro's address of a date: {slug}/{Y-m-d}.
	 *
	 * @param string $slug  Event slug.
	 * @param string $start Start.
	 * @return string
	 */
	private static function old_slug( $slug, $start ) {
		return '' === $slug ? '' : $slug . '/' . substr( (string) $start, 0, 10 );
	}

	/**
	 * Whether a post is this migration's copy of an occurrence.
	 *
	 * @param int $id  Post.
	 * @param int $oid Occurrence ID.
	 * @return bool
	 */
	public static function is_ours( $id, $oid ) {
		$post = get_post( $id );
		return $post && Ids::eventful( 'EVENT' ) === $post->post_type && self::PREFIX . (int) $oid === (string) get_post_meta( $id, Copier::MARKER, true );
	}

	/**
	 * The copy a provisional post ID of The Events Calendar Pro points to.
	 *
	 * @param int $id Requested ID.
	 * @return int Copy (0 when it is not one).
	 */
	public static function by_provisional_id( $id ) {
		$base = (int) get_option( self::BASE_OPTION, self::BASE_DEFAULT );
		if ( $base <= 0 || $id <= $base ) {
			return 0;
		}
		$row = Map::get( self::KIND, $id - $base );
		return $row && 'done' === $row['status'] ? (int) $row['new_id'] : 0;
	}

	/**
	 * The copy of a dated address /{event slug}/{Y-m-d}/: that date of the
	 * series (the root when it is the first date, or when the date is gone).
	 *
	 * @param string $slug Old event slug.
	 * @param string $day  Y-m-d.
	 * @return int Copy (0 when the event was not copied).
	 */
	public static function by_dated_slug( $slug, $day ) {
		$row = Map::by_old_slug( self::KIND, $slug . '/' . $day );
		if ( $row && 'done' === $row['status'] && $row['new_id'] ) {
			return (int) $row['new_id'];
		}
		$ev = Map::by_old_slug( 'event', $slug );
		if ( ! $ev || ! Map::is_copy( 'event', (int) $ev['new_id'], (int) $ev['old_id'] ) ) {
			return 0;
		}
		$root = Recurrence::root_of( (int) $ev['new_id'] );
		foreach ( Recurrence::occurrences( $root ) as $id ) {
			if ( substr( (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ), 0, 10 ) === $day ) {
				return $id;
			}
		}
		return $root;
	}
}
