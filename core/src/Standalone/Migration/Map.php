<?php
/**
 * The migration mapping table (D-38): one row per copied object, old ID (in
 * The Events Calendar's data) → new ID (Eventful's copy).
 *
 * Used to resume without duplicates, to re-point relationships (venue,
 * organizers, categories, comment parents), to redirect old URLs, and to roll
 * back: a rollback deletes exactly the objects listed here, nothing else.
 *
 * Kinds: event, venue, organizer, category (term IDs), comment; and
 * event_moved / category_moved: an Eventful object that gave its slug to a
 * copy (old_id = that object, new_id = the TEC object, old_slug → new_slug;
 * D-43).
 * Status: partial (copy started, details not all written) or done.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Map {

	const DB_VERSION     = 1;
	const VERSION_OPTION = 'eventful_migration_map_db';
	const KINDS          = array( 'category', 'venue', 'organizer', 'series', 'event', 'comment', 'event_moved', 'category_moved', 'occurrence' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'eventful_migration_map';
	}

	/**
	 * Memoized exists() result per table name.
	 *
	 * @var array<string,bool>
	 */
	private static $exists = array();

	/**
	 * Whether the table exists.
	 *
	 * @return bool
	 */
	public static function exists() {
		global $wpdb;
		$table = self::table();
		if ( empty( self::$exists[ $table ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
			self::$exists[ $table ] = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		return self::$exists[ $table ];
	}

	/**
	 * Create or upgrade the table.
	 *
	 * @return void
	 */
	public static function install() {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::DB_VERSION && self::exists() ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(20) NOT NULL,
				old_id bigint(20) unsigned NOT NULL,
				new_id bigint(20) unsigned NOT NULL DEFAULT 0,
				old_slug varchar(200) NOT NULL DEFAULT '',
				new_slug varchar(200) NOT NULL DEFAULT '',
				source_hash char(32) NOT NULL DEFAULT '',
				status varchar(10) NOT NULL DEFAULT 'partial',
				run_id varchar(32) NOT NULL DEFAULT '',
				updated_at datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY kind_old (kind,old_id),
				KEY kind_new (kind,new_id),
				KEY kind_slug (kind,old_slug(100))
			) {$charset};"
		);
		update_option( self::VERSION_OPTION, self::DB_VERSION, false );
		self::$exists = array();
	}

	/**
	 * Drop the table (uninstall).
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		delete_option( self::VERSION_OPTION );
		self::$exists = array();
	}

	/**
	 * One row by old ID.
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Old ID.
	 * @return array|null
	 */
	public static function get( $kind, $old_id ) {
		if ( ! self::exists() ) {
			return null;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s AND old_id = %d", $kind, $old_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * One row by new ID.
	 *
	 * @param string $kind   Kind.
	 * @param int    $new_id New ID.
	 * @return array|null
	 */
	public static function by_new( $kind, $new_id ) {
		if ( ! self::exists() ) {
			return null;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s AND new_id = %d", $kind, $new_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Rows of a kind whose old slug is $slug.
	 *
	 * @param string $kind Kind.
	 * @param string $slug Old slug.
	 * @return array|null First match.
	 */
	public static function by_old_slug( $kind, $slug ) {
		if ( '' === (string) $slug || ! self::exists() ) {
			return null;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s AND old_slug = %s AND status = 'done' ORDER BY id ASC LIMIT 1", $kind, $slug ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * New ID for an old ID (0 when not copied).
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Old ID.
	 * @return int
	 */
	public static function new_id( $kind, $old_id ) {
		$row = self::get( $kind, $old_id );
		return $row && self::is_copy( $kind, (int) $row['new_id'], (int) $old_id ) ? (int) $row['new_id'] : 0;
	}

	/**
	 * Whether $new_id is still the marked copy of $old_id (BUG-019).
	 *
	 * After a restore from a backup that doesn't hold this table, its rows
	 * can point at IDs that now belong to unrelated posts, terms or comments.
	 * A row is used only when its target has the copy's type and carries the
	 * `_eventful_migrated_from` marker with the source ID. Kinds that are not
	 * copies (event_moved, category_moved) are not checked here.
	 *
	 * @param string $kind   Kind.
	 * @param int    $new_id Target ID.
	 * @param int    $old_id Source ID.
	 * @return bool
	 */
	public static function is_copy( $kind, $new_id, $old_id ) {
		if ( ! $new_id ) {
			return false;
		}
		$posts = Copier::post_kinds();
		if ( isset( $posts[ $kind ] ) ) {
			$post = get_post( $new_id );
			return $post && $posts[ $kind ][1] === $post->post_type && (int) get_post_meta( $new_id, Copier::MARKER, true ) === (int) $old_id;
		}
		if ( 'category' === $kind ) {
			$term = get_term( $new_id, \ThemeAtelier\EventfulCore\Ids::eventful( 'CATEGORY' ) );
			return $term && ! is_wp_error( $term ) && (int) get_term_meta( $new_id, Copier::MARKER, true ) === (int) $old_id;
		}
		if ( 'comment' === $kind ) {
			return get_comment( $new_id ) && (int) get_comment_meta( $new_id, Copier::MARKER, true ) === (int) $old_id;
		}
		if ( Occurrences::KIND === $kind ) {
			// A date's copy, or (the first date) the event's copy itself.
			$post = get_post( $new_id );
			return $post && \ThemeAtelier\EventfulCore\Ids::eventful( 'EVENT' ) === $post->post_type && '' !== (string) get_post_meta( $new_id, Copier::MARKER, true );
		}
		return true;
	}

	/**
	 * Delete rows that no longer describe this site (BUG-019): copy rows whose
	 * target is not the marked copy, and slug-move rows whose Eventful item no
	 * longer has the moved slug. Run when a new migration starts, so a run
	 * after a restore starts from rows that are true. Deletes rows only, never
	 * a post, term or comment.
	 *
	 * @return int Rows deleted.
	 */
	public static function prune() {
		if ( ! self::exists() ) {
			return 0;
		}
		global $wpdb;
		$table  = self::table();
		$marker = Copier::MARKER;
		$n      = 0;
		foreach ( Copier::post_kinds() as $kind => $types ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
			$n += (int) $wpdb->query( $wpdb->prepare(
				"DELETE m FROM {$table} m
				 LEFT JOIN {$wpdb->posts} p ON p.ID = m.new_id AND p.post_type = %s
				 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = m.old_id
				 WHERE m.kind = %s AND pm.meta_id IS NULL",
				$types[1],
				$marker,
				$kind
			) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$n += (int) $wpdb->query( $wpdb->prepare(
			"DELETE m FROM {$table} m
			 LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.new_id AND tt.taxonomy = %s
			 LEFT JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = %s AND tm.meta_value = m.old_id
			 WHERE m.kind = 'category' AND tm.meta_id IS NULL",
			\ThemeAtelier\EventfulCore\Ids::eventful( 'CATEGORY' ),
			$marker
		) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$n += (int) $wpdb->query( $wpdb->prepare(
			"DELETE m FROM {$table} m
			 LEFT JOIN {$wpdb->comments} c ON c.comment_ID = m.new_id
			 LEFT JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = %s AND cm.meta_value = m.old_id
			 WHERE m.kind = 'comment' AND cm.meta_id IS NULL",
			$marker
		) );
		// Dates of recurring events (D-72): the copy must still be a marked event.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$n += (int) $wpdb->query( $wpdb->prepare(
			"DELETE m FROM {$table} m
			 LEFT JOIN {$wpdb->posts} p ON p.ID = m.new_id AND p.post_type = %s
			 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
			 WHERE m.kind = %s AND pm.meta_id IS NULL",
			\ThemeAtelier\EventfulCore\Ids::eventful( 'EVENT' ),
			$marker,
			Occurrences::KIND
		) );
		// Slug moves: the Eventful item (old_id) must still carry the moved slug.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$n += (int) $wpdb->query( $wpdb->prepare(
			"DELETE m FROM {$table} m
			 LEFT JOIN {$wpdb->posts} p ON p.ID = m.old_id AND p.post_type = %s AND p.post_name = m.new_slug
			 WHERE m.kind = 'event_moved' AND p.ID IS NULL",
			\ThemeAtelier\EventfulCore\Ids::eventful( 'EVENT' )
		) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$n += (int) $wpdb->query( $wpdb->prepare(
			"DELETE m FROM {$table} m
			 LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.old_id AND tt.taxonomy = %s
			 LEFT JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = m.new_slug
			 WHERE m.kind = 'category_moved' AND t.term_id IS NULL",
			\ThemeAtelier\EventfulCore\Ids::eventful( 'CATEGORY' )
		) );
		return $n;
	}

	/**
	 * Insert or update a row.
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Old ID.
	 * @param array  $fields new_id, old_slug, new_slug, source_hash, status, run_id.
	 * @return void
	 */
	public static function put( $kind, $old_id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql', true );
		if ( self::get( $kind, $old_id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->update( self::table(), $fields, array( 'kind' => $kind, 'old_id' => (int) $old_id ) );
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		$wpdb->insert( self::table(), array_merge( array( 'kind' => $kind, 'old_id' => (int) $old_id ), $fields ) );
	}

	/**
	 * Delete a row.
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Old ID.
	 * @return void
	 */
	public static function delete( $kind, $old_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		$wpdb->delete( self::table(), array( 'kind' => $kind, 'old_id' => (int) $old_id ) );
	}

	/**
	 * Rows of a kind, by old ID, after a cursor (rollback batches).
	 *
	 * @param string $kind  Kind.
	 * @param int    $limit Max rows.
	 * @return array[]
	 */
	public static function rows( $kind, $limit = 50 ) {
		if ( ! self::exists() ) {
			return array();
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s ORDER BY id DESC LIMIT %d", $kind, $limit ), ARRAY_A );
	}

	/**
	 * Row counts per kind and status.
	 *
	 * @return array<string,array{done:int,partial:int}>
	 */
	public static function counts() {
		$out = array();
		foreach ( self::KINDS as $kind ) {
			$out[ $kind ] = array( 'done' => 0, 'partial' => 0 );
		}
		if ( ! self::exists() ) {
			return $out;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		foreach ( (array) $wpdb->get_results( "SELECT kind, status, COUNT(*) AS n FROM {$table} GROUP BY kind, status", ARRAY_A ) as $r ) {
			if ( isset( $out[ $r['kind'] ][ $r['status'] ] ) ) {
				$out[ $r['kind'] ][ $r['status'] ] = (int) $r['n'];
			}
		}
		return $out;
	}

	/**
	 * Total rows.
	 *
	 * @return int
	 */
	public static function total() {
		$n = 0;
		foreach ( self::counts() as $c ) {
			$n += $c['done'] + $c['partial'];
		}
		return $n;
	}

	/**
	 * Rows whose slug changed (redirect list).
	 *
	 * @param int $limit Max rows.
	 * @return array[]
	 */
	public static function slug_changes( $limit = 500 ) {
		if ( ! self::exists() ) {
			return array();
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, old_id, new_id, old_slug, new_slug FROM {$table} WHERE kind IN ('event','category') AND old_slug <> new_slug AND status = 'done' ORDER BY id ASC LIMIT %d", $limit ), ARRAY_A );
	}
}
