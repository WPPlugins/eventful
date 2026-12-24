<?php
/**
 * Copies one object from The Events Calendar's data into Eventful's (D-38).
 *
 * READS The Events Calendar's posts, meta, terms and comments; WRITES only
 * Eventful's own copies. Source rows are never updated or deleted.
 *
 * - Posts (events, venues, organizers): title, content, excerpt, slug,
 *   status (publish, future, draft, pending, private; trash and auto-drafts
 *   are skipped), author, dates (created and modified), menu order, comment
 *   and ping status, password, featured image (same attachment).
 * - Meta: TEC keys mapped to Eventful keys (Ids), venue and organizer IDs
 *   re-pointed to the copies; SEO and other plugins' public meta copied as
 *   is; other protected meta listed in the report as not copied.
 * - Event categories (with term meta and parent/child order) and tags (core
 *   tags are shared: the same tag terms are attached to the copy).
 * - Comments (with comment meta and replies).
 *
 * Every copy carries `_eventful_migrated_from` (old ID). A rollback deletes
 * only objects that carry it AND are listed in the mapping table.
 *
 * New posts are inserted as drafts and get their final status with a direct
 * update, so publishing hooks (social sharing, notifications) never fire for
 * a copy.
 *
 * Dates come from post meta, which The Events Calendar keeps authoritative for
 * single events in both storage modes (audit V1). The other dates of a
 * recurring event (in its custom tables) are copied by Occurrences (D-72)
 * when an edition that edits recurring events is active; otherwise they
 * block the migration.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Additional_Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Copier {

	/** Marker meta on every copy (posts, terms, comments): old ID. */
	const MARKER = '_eventful_migrated_from';

	/** Statuses that are copied. */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Protected meta copied unchanged. */
	const COPY_AS_IS = array( '_thumbnail_id', '_wp_old_slug', '_wp_page_template' );

	/** Protected meta prefixes copied unchanged (SEO plugins). */
	const COPY_PREFIXES = array( '_yoast_wpseo_', '_aioseo_', '_seopress_', '_genesis_' );

	/** Editing bookkeeping that has no meaning on a copy (not reported). */
	const SKIP_SILENT = array( '_edit_lock', '_edit_last', '_encloseme', '_pingme', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_wp_old_date', self::MARKER, '_VenueGeoAddress', '_VenueOverwriteCoords' ); // The last two: The Events Calendar Pro's geocoding bookkeeping (the coordinates themselves are copied, D-75).

	/** Comment statuses copied (spam and trash are not). */
	const COMMENT_STATUSES = array( '0', '1' );

	/**
	 * Report collector (see Engine::empty_report()).
	 *
	 * @var array
	 */
	public static $report = array();

	/**
	 * Post kinds: kind => [ source post type, copy post type, meta group ].
	 *
	 * @return array
	 */
	public static function post_kinds() {
		return array(
			'venue'     => array( Ids::tec( 'VENUE' ), Ids::eventful( 'VENUE' ), 'venue' ),
			'organizer' => array( Ids::tec( 'ORGANIZER' ), Ids::eventful( 'ORGANIZER' ), 'organizer' ),
			// Copied only by an edition that edits recurring events (D-73).
			'series'    => array( Ids::tec( 'SERIES' ), Ids::eventful( 'SERIES' ), 'series' ),
			'event'     => array( Ids::tec( 'EVENT' ), Ids::eventful( 'EVENT' ), 'event' ),
		);
	}

	/**
	 * Whether a kind is copied on this site (series: only with Eventful Pro).
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public static function copies( $kind ) {
		return 'series' !== $kind || Occurrences::supported();
	}

	/**
	 * TEC meta key => Eventful meta key for a kind (plus the IS_VIRTUAL key on
	 * events, which templates read).
	 *
	 * @param string $kind event|venue|organizer.
	 * @return array<string,string>
	 */
	public static function meta_map( $kind ) {
		$map = array();
		foreach ( Ids::group( $kind ) as $name ) {
			$map[ Ids::tec( $name ) ] = Ids::eventful( $name );
		}
		return $map;
	}

	/* ── Source enumeration (SQL: works with TEC inactive) ─────────────── */

	/**
	 * Source post IDs after a cursor.
	 *
	 * @param string $kind  Kind.
	 * @param int    $after Last processed ID.
	 * @param int    $limit Batch size.
	 * @return int[]
	 */
	public static function source_ids( $kind, $after, $limit ) {
		global $wpdb;
		if ( ! self::copies( $kind ) ) {
			return array();
		}
		$kinds  = self::post_kinds();
		$status = "'" . implode( "','", self::STATUSES ) . "'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed status list.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$status}) AND ID > %d ORDER BY ID ASC LIMIT %d", $kinds[ $kind ][0], $after, $limit ) ) );
	}

	/**
	 * Count of source posts of a kind (copyable statuses), and skipped ones.
	 *
	 * @param string $kind Kind.
	 * @return array{copy:int,skip:int}
	 */
	public static function source_count( $kind ) {
		global $wpdb;
		$out = array( 'copy' => 0, 'skip' => 0 );
		if ( ! self::copies( $kind ) ) {
			return $out;
		}
		$kinds = self::post_kinds();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration count.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_status, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_status", $kinds[ $kind ][0] ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$out[ in_array( $r['post_status'], self::STATUSES, true ) ? 'copy' : 'skip' ] += (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Source event categories, parents before children (then by ID).
	 *
	 * @return array[] term_id, name, slug, description, parent.
	 */
	public static function source_terms() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration read.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.description, tt.parent FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY t.term_id ASC", Ids::tec( 'CATEGORY' ) ), ARRAY_A );
		$by   = array();
		foreach ( $rows as $r ) {
			$by[ (int) $r['term_id'] ] = $r;
		}
		$out   = array();
		$added = array();
		$visit = static function ( $id, $depth ) use ( &$visit, &$out, &$added, $by ) {
			if ( isset( $added[ $id ] ) || $depth > 50 ) {
				return;
			}
			$parent = (int) $by[ $id ]['parent'];
			if ( $parent && isset( $by[ $parent ] ) ) {
				$visit( $parent, $depth + 1 );
			}
			$added[ $id ] = true;
			$out[]        = $by[ $id ];
		};
		foreach ( array_keys( $by ) as $id ) {
			$visit( $id, 0 );
		}
		return $out;
	}

	/**
	 * Term IDs of a source post in a taxonomy (SQL: taxonomy may be unregistered).
	 *
	 * @param int    $post_id  Post.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function object_terms( $post_id, $taxonomy ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration read.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = %s ORDER BY tr.term_order ASC, tt.term_id ASC", $post_id, $taxonomy ) ) );
	}

	/**
	 * The copy of a venue or organizer category (made with its parents the
	 * first time; a category of the same name and parent is used as it is).
	 *
	 * @param string $kind   venue|organizer.
	 * @param int    $old_id Source term ID.
	 * @param int    $depth  Recursion guard.
	 * @return int Copy's term ID, or 0.
	 */
	private static function linked_term_copy( $kind, $old_id, $depth = 0 ) {
		global $wpdb;
		$from = Ids::tec( strtoupper( $kind ) . '_CATEGORY' );
		$to   = Ids::eventful( strtoupper( $kind ) . '_CATEGORY' );
		if ( $depth > 20 || ! taxonomy_exists( $to ) ) {
			return 0;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- migration read (the source taxonomy may be unregistered).
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT tm.term_id FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id AND tt.taxonomy = %s WHERE tm.meta_key = %s AND tm.meta_value = %s LIMIT 1", $to, self::MARKER, (string) (int) $old_id ) );
		if ( $id ) {
			return $id;
		}
		$src = $wpdb->get_row( $wpdb->prepare( "SELECT t.name, t.slug, tt.description, tt.parent FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = %s WHERE t.term_id = %d", $from, $old_id ), ARRAY_A );
		// phpcs:enable
		if ( ! $src ) {
			return 0;
		}
		$parent = (int) $src['parent'] ? self::linked_term_copy( $kind, (int) $src['parent'], $depth + 1 ) : 0;
		$same   = term_exists( $src['name'], $to, $parent );
		if ( $same ) {
			return (int) ( is_array( $same ) ? $same['term_id'] : $same );
		}
		$r = wp_insert_term( $src['name'], $to, array( 'slug' => $src['slug'], 'description' => $src['description'], 'parent' => $parent ) );
		if ( is_wp_error( $r ) ) {
			return 'term_exists' === $r->get_error_code() ? (int) $r->get_error_data() : 0;
		}
		add_term_meta( (int) $r['term_id'], self::MARKER, (int) $old_id, true );
		return (int) $r['term_id'];
	}

	/**
	 * After a rollback: delete the venue/organizer categories the migration
	 * made that no longer label anything (a category in use is kept).
	 *
	 * @param string $kind venue|organizer.
	 * @return int Deleted.
	 */
	public static function delete_unused_linked_terms( $kind ) {
		$tax = Ids::eventful( strtoupper( $kind ) . '_CATEGORY' );
		if ( ! taxonomy_exists( $tax ) ) {
			return 0;
		}
		$n = 0;
		// Children first, so a parent is free when its turn comes.
		$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'meta_key' => self::MARKER, 'orderby' => 'term_id', 'order' => 'DESC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- rollback.
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$used     = (bool) get_objects_in_term( $t->term_id, $tax );
			$children = get_term_children( $t->term_id, $tax );
			if ( ! $used && ! $children && true === wp_delete_term( $t->term_id, $tax ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Other taxonomies on a source post (reported, not copied).
	 *
	 * @param int $post_id Post.
	 * @return string[]
	 */
	private static function other_taxonomies( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration read.
		$tax = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tt.taxonomy FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d", $post_id ) );
		return array_values( array_diff( $tax, array( Ids::tec( 'CATEGORY' ), Ids::tec( 'TAG' ), Ids::tec( 'VENUE_CATEGORY' ), Ids::tec( 'ORGANIZER_CATEGORY' ) ) ) );
	}

	/**
	 * Source comments of a post (copied statuses), oldest first.
	 *
	 * @param int $post_id Post.
	 * @return \WP_Comment[]
	 */
	private static function source_comments( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration read.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_approved IN ('0','1') ORDER BY comment_ID ASC", $post_id ) );
		return array_filter( array_map( 'get_comment', $ids ) );
	}

	/* ── Report helpers ────────────────────────────────────────────────── */

	/**
	 * Count an item in the report.
	 *
	 * @param string $section Section.
	 * @param string $key     Key.
	 * @return void
	 */
	private static function note( $section, $key ) {
		if ( ! isset( self::$report[ $section ][ $key ] ) ) {
			self::$report[ $section ][ $key ] = 0;
		}
		self::$report[ $section ][ $key ]++;
	}

	/**
	 * Count an item in the report (for the other copy steps).
	 *
	 * @param string $section Section.
	 * @param string $key     Key.
	 * @return void
	 */
	public static function report_note( $section, $key ) {
		self::note( $section, $key );
	}

	/**
	 * Record a problem (for the other copy steps).
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Old ID.
	 * @param string $text   Text.
	 * @return void
	 */
	public static function report_problem( $kind, $old_id, $text ) {
		self::problem( $kind, $old_id, $text );
	}

	/**
	 * Record a problem with one object (first 100 kept).
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Old ID.
	 * @param string $text   Text.
	 * @return void
	 */
	private static function problem( $kind, $old_id, $text ) {
		if ( ! isset( self::$report['problems'] ) ) {
			self::$report['problems'] = array();
		}
		if ( count( self::$report['problems'] ) < 100 ) {
			self::$report['problems'][] = array( 'kind' => $kind, 'old_id' => (int) $old_id, 'text' => $text );
		}
	}

	/* ── Posts ─────────────────────────────────────────────────────────── */

	/**
	 * Copy (or re-sync) one post.
	 *
	 * @param string $kind   event|venue|organizer.
	 * @param int    $old_id Source ID.
	 * @param string $run_id Run.
	 * @return array{action:string,new_id:int} action: created|updated|unchanged|skipped.
	 */
	public static function copy_post( $kind, $old_id, $run_id ) {
		global $wpdb;
		$kinds = self::post_kinds();
		list( $from_type, $to_type ) = $kinds[ $kind ];
		$src = get_post( $old_id );
		if ( ! $src || $from_type !== $src->post_type || ! in_array( $src->post_status, self::STATUSES, true ) ) {
			return array( 'action' => 'skipped', 'new_id' => 0 );
		}

		$meta     = self::source_meta( $old_id );
		$cats     = 'event' === $kind ? self::object_terms( $old_id, Ids::tec( 'CATEGORY' ) ) : array();
		$tags     = 'event' === $kind ? self::object_terms( $old_id, Ids::tec( 'TAG' ) ) : array();
		$comments = self::source_comments( $old_id );
		$fields   = self::post_fields( $src );
		// Venue/organizer categories (The Events Calendar Pro's), D-69.
		$lterms = in_array( $kind, array( 'venue', 'organizer' ), true ) ? self::object_terms( $old_id, Ids::tec( strtoupper( $kind ) . '_CATEGORY' ) ) : array();
		$series = 'event' === $kind ? self::source_series( $old_id ) : 0;
		$parts  = array( $fields, $meta, $cats, $tags, self::comments_hash( $comments ), self::related_hash( $kind, $meta ) );
		if ( $lterms ) {
			$parts[] = $lterms; // Only then: the hash of items without categories stays as it was.
		}
		if ( $series ) {
			$parts[] = array( 'series' => Map::new_id( 'series', $series ) ); // Likewise.
		}
		$hash = md5( wp_json_encode( $parts ) );

		$row    = Map::get( $kind, $old_id );
		$new_id = $row ? (int) $row['new_id'] : self::find_copy( $to_type, $old_id );
		$copy   = $new_id ? get_post( $new_id ) : null;
		if ( $copy && ( $to_type !== $copy->post_type || (int) get_post_meta( $new_id, self::MARKER, true ) !== (int) $old_id ) ) {
			$copy = null; // Not ours (deleted and ID reused, or edited): make a new copy.
		}
		if ( $copy && $row && 'done' === $row['status'] && $row['source_hash'] === $hash ) {
			return array( 'action' => 'unchanged', 'new_id' => $new_id );
		}

		$action = $copy ? 'updated' : 'created';
		if ( ! $copy ) {
			$new_id = wp_insert_post(
				array(
					'post_type'   => $to_type,
					'post_status' => 'draft',
					'post_title'  => $src->post_title,
					'post_author' => (int) $src->post_author,
					'meta_input'  => array( self::MARKER => (int) $old_id ),
				),
				true
			);
			if ( is_wp_error( $new_id ) || ! $new_id ) {
				self::problem( $kind, $old_id, is_wp_error( $new_id ) ? $new_id->get_error_message() : 'insert failed' );
				return array( 'action' => 'skipped', 'new_id' => 0 );
			}
		}
		Map::put( $kind, $old_id, array( 'new_id' => (int) $new_id, 'old_slug' => $src->post_name, 'new_slug' => '', 'source_hash' => '', 'status' => 'partial', 'run_id' => $run_id ) );
		do_action( 'eventful_migration_item_partial', $kind, (int) $old_id, (int) $new_id );

		// Exact field values (raw update: no filters, no publishing hooks).
		$slug = $fields['post_name'];
		if ( '' !== $slug ) {
			// Events: the address follows the public TEC event (D-43).
			$slug = 'event' === $kind
				? Slugs::claim_event( $old_id, $slug, $fields['post_status'], $new_id, $run_id )
				: wp_unique_post_slug( $slug, $new_id, $fields['post_status'], $to_type, 0 );
		}
		$fields['post_name']   = $slug;
		$fields['post_parent'] = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact copy of the source fields into our own post.
		$wpdb->update( $wpdb->posts, $fields, array( 'ID' => $new_id ) );
		clean_post_cache( $new_id );
		if ( 'future' === $fields['post_status'] ) {
			// What publishing hooks would have scheduled (the raw update skips them).
			wp_clear_scheduled_hook( 'publish_future_post', array( (int) $new_id ) );
			wp_schedule_single_event( strtotime( $fields['post_date_gmt'] . ' GMT' ), 'publish_future_post', array( (int) $new_id ) );
		}

		self::write_meta( $kind, $old_id, $new_id, $meta, 'updated' === $action );
		if ( $series ) {
			// The event's series (The Events Calendar Pro keeps it in a table, D-73).
			$copy_series = Map::new_id( 'series', $series );
			if ( $copy_series ) {
				self::add_raw( $new_id, \ThemeAtelier\EventfulCore\Standalone\Series::META, (string) $copy_series );
			} else {
				self::problem( $kind, $old_id, sprintf( 'belongs to series %d, which was not copied', $series ) );
			}
		}
		if ( 'event' === $kind ) {
			$new_cats = array();
			foreach ( $cats as $cat ) {
				$n = Map::new_id( 'category', $cat );
				if ( $n ) {
					$new_cats[] = $n;
				} else {
					self::problem( $kind, $old_id, sprintf( 'event category %d was not copied', $cat ) );
				}
			}
			wp_set_object_terms( $new_id, $new_cats, Ids::eventful( 'CATEGORY' ) );
			wp_set_object_terms( $new_id, $tags, Ids::eventful( 'TAG' ) );
			foreach ( self::other_taxonomies( $old_id ) as $tax ) {
				self::note( 'unmapped_taxonomies', $tax );
			}
		} elseif ( $lterms ) {
			$new_terms = array();
			foreach ( $lterms as $term ) {
				$n = self::linked_term_copy( $kind, $term );
				if ( $n ) {
					$new_terms[] = $n;
				} else {
					self::problem( $kind, $old_id, sprintf( '%s category %d was not copied', $kind, $term ) );
				}
			}
			wp_set_object_terms( $new_id, $new_terms, Ids::eventful( strtoupper( $kind ) . '_CATEGORY' ) );
		}
		self::copy_comments( $old_id, $new_id, $comments, $run_id );

		Map::put( $kind, $old_id, array( 'new_id' => (int) $new_id, 'old_slug' => $src->post_name, 'new_slug' => $slug, 'source_hash' => $hash, 'status' => 'done', 'run_id' => $run_id ) );
		if ( $slug !== $src->post_name && '' !== $src->post_name ) {
			self::note( 'slug_changes', $kind );
		}
		do_action( 'eventful_migration_item_copied', $kind, (int) $old_id, (int) $new_id );
		return array( 'action' => $action, 'new_id' => (int) $new_id );
	}

	/**
	 * Post fields copied exactly.
	 *
	 * @param \WP_Post $src Source.
	 * @return array
	 */
	private static function post_fields( \WP_Post $src ) {
		return array(
			'post_title'            => $src->post_title,
			'post_content'          => $src->post_content,
			'post_excerpt'          => $src->post_excerpt,
			'post_content_filtered' => $src->post_content_filtered,
			'post_name'             => $src->post_name,
			'post_status'           => $src->post_status,
			'post_author'           => (int) $src->post_author,
			'post_date'             => $src->post_date,
			'post_date_gmt'         => $src->post_date_gmt,
			'post_modified'         => $src->post_modified,
			'post_modified_gmt'     => $src->post_modified_gmt,
			'post_password'         => $src->post_password,
			'menu_order'            => (int) $src->menu_order,
			'comment_status'        => $src->comment_status,
			'ping_status'           => $src->ping_status,
		);
	}

	/**
	 * All source meta, raw (key => list of values), sorted for hashing.
	 *
	 * @param int $post_id Post.
	 * @return array
	 */
	private static function source_meta( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact read (no meta filters).
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_key ASC, meta_id ASC", $post_id ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ $r['meta_key'] ][] = $r['meta_value'];
		}
		return $out;
	}

	/**
	 * The copies' IDs a source item points to (so a re-run notices when a
	 * venue or organizer copy changed).
	 *
	 * @param string $kind Kind.
	 * @param array  $meta Source meta.
	 * @return array
	 */
	private static function related_hash( $kind, array $meta ) {
		if ( 'event' !== $kind ) {
			return array();
		}
		$out = array();
		foreach ( array( 'META_VENUE_ID' => 'venue', 'META_ORGANIZER_ID' => 'organizer' ) as $name => $rel ) {
			foreach ( isset( $meta[ Ids::tec( $name ) ] ) ? $meta[ Ids::tec( $name ) ] : array() as $v ) {
				$out[] = Map::new_id( $rel, (int) $v );
			}
		}
		return $out;
	}

	/**
	 * The series a source event belongs to (The Events Calendar Pro's table).
	 *
	 * @param int $old_id Source event.
	 * @return int Source series (0: none, or not copied on this site).
	 */
	public static function source_series( $old_id ) {
		global $wpdb;
		static $has = null;
		if ( ! self::copies( 'series' ) ) {
			return 0;
		}
		$table = $wpdb->prefix . 'tec_series_relationships';
		if ( null === $has ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration read.
			$has = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		if ( ! $has ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- migration read; table from $wpdb->prefix.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.series_post_id FROM `{$table}` r INNER JOIN {$wpdb->posts} s ON s.ID = r.series_post_id AND s.post_type = %s WHERE r.event_post_id = %d ORDER BY r.relationship_id ASC LIMIT 1", Ids::tec( 'SERIES' ), $old_id ) );
	}

	/**
	 * Find a copy by its marker (resume after a copy was created but not
	 * recorded in the mapping table).
	 *
	 * @param string $type   Copy post type.
	 * @param int    $old_id Old ID.
	 * @return int
	 */
	private static function find_copy( $type, $old_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- marker lookup.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s WHERE p.post_type = %s ORDER BY p.ID ASC LIMIT 1", self::MARKER, (string) (int) $old_id, $type ) );
	}

	/**
	 * Write the copy's meta (on a re-sync, everything but the marker is
	 * replaced: the source wins).
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Source.
	 * @param int    $new_id Copy.
	 * @param array  $meta   Source meta (raw values).
	 * @param bool   $resync Copy existed.
	 * @return void
	 */
	private static function write_meta( $kind, $old_id, $new_id, array $meta, $resync ) {
		global $wpdb;
		if ( $resync ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own copy's meta.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key NOT IN (%s, '_edit_lock', '_edit_last')", $new_id, self::MARKER ) );
			wp_cache_delete( $new_id, 'post_meta' );
		}
		$map  = self::meta_map( $kind );
		$refs = array(
			Ids::tec( 'META_VENUE_ID' )     => 'venue',
			Ids::tec( 'META_ORGANIZER_ID' ) => 'organizer',
		);
		foreach ( $meta as $key => $values ) {
			$key = (string) $key;
			if ( in_array( $key, self::SKIP_SILENT, true ) ) {
				continue;
			}
			if ( 'event' === $kind && in_array( $key, array( Ids::tec( 'META_RECURRENCE' ), '_EventOccurrencesCount' ), true ) && Occurrences::supported() ) {
				continue; // Made into Eventful's rules and dates by the occurrences step.
			}
			if ( 'series' === $kind && in_array( $key, array( '_tec_autogenerated', '_tec_autogenerated_checksum' ), true ) ) {
				continue; // The Events Calendar Pro's own bookkeeping (a series it made for a recurring event).
			}
			if ( isset( $map[ $key ] ) ) {
				$to = $map[ $key ];
				foreach ( $values as $raw ) {
					if ( 'event' === $kind && isset( $refs[ $key ] ) ) {
						$ref = (int) $raw;
						if ( ! $ref ) {
							continue;
						}
						$copy = Map::new_id( $refs[ $key ], $ref );
						if ( ! $copy ) {
							self::note( 'orphan_links', $refs[ $key ] );
							self::problem( $kind, $old_id, sprintf( 'links to %1$s %2$d, which was not copied (missing or in the trash)', $refs[ $key ], $ref ) );
							continue;
						}
						$raw = (string) $copy;
					}
					self::add_raw( $new_id, $to, $raw );
				}
				continue;
			}
			// The Events Calendar Pro's additional fields (D-65): the value under
			// the field's Eventful key; the per-choice search copies are not needed.
			if ( 'event' === $kind && preg_match( '/^_ecp_custom_(\d+)$/', $key, $m ) ) {
				$fields = Additional_Fields::tec_map();
				if ( isset( $fields[ (int) $m[1] ] ) ) {
					foreach ( $values as $raw ) {
						self::add_raw( $new_id, Additional_Fields::meta_key( $fields[ (int) $m[1] ] ), $raw );
					}
				} else {
					self::note( 'unmapped_meta', $key ); // A field The Events Calendar Pro no longer defines.
				}
				continue;
			}
			if ( 'event' === $kind && 0 === strpos( $key, '__ecp_custom_' ) ) {
				continue;
			}
			if ( self::copy_as_is( $key ) ) {
				foreach ( $values as $raw ) {
					self::add_raw( $new_id, $key, $raw );
				}
				continue;
			}
			self::note( 'unmapped_meta', $key );
		}
		wp_cache_delete( $new_id, 'post_meta' );
	}

	/**
	 * Whether a meta key that has no Eventful equivalent is copied unchanged.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function copy_as_is( $key ) {
		if ( in_array( $key, self::COPY_AS_IS, true ) ) {
			return true;
		}
		foreach ( self::COPY_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		// Public meta (no leading underscore) of other plugins and custom fields,
		// except The Events Calendar's own.
		return '_' !== substr( $key, 0, 1 ) && ! preg_match( '/^(tribe|tec)_/i', $key );
	}

	/**
	 * Insert a raw (already serialized) meta value.
	 *
	 * @param int    $post_id Post.
	 * @param string $key     Key.
	 * @param string $raw     Raw DB value.
	 * @return void
	 */
	private static function add_raw( $post_id, $key, $raw ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- byte-exact meta copy into our own post.
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => (int) $post_id, 'meta_key' => $key, 'meta_value' => $raw ) );
	}

	/* ── Comments ──────────────────────────────────────────────────────── */

	/**
	 * Hash input for a post's comments.
	 *
	 * @param \WP_Comment[] $comments Comments.
	 * @return array
	 */
	private static function comments_hash( array $comments ) {
		$out = array();
		foreach ( $comments as $c ) {
			$out[] = array( $c->comment_ID, $c->comment_approved, md5( $c->comment_content ), get_comment_meta( $c->comment_ID ) );
		}
		return $out;
	}

	/**
	 * Copy comments (new ones; changed ones are updated).
	 *
	 * @param int           $old_id   Source post.
	 * @param int           $new_id   Copy.
	 * @param \WP_Comment[] $comments Source comments.
	 * @param string        $run_id   Run.
	 * @return void
	 */
	private static function copy_comments( $old_id, $new_id, array $comments, $run_id ) {
		global $wpdb;
		foreach ( $comments as $c ) {
			$data = array(
				'comment_post_ID'      => (int) $new_id,
				'comment_author'       => $c->comment_author,
				'comment_author_email' => $c->comment_author_email,
				'comment_author_url'   => $c->comment_author_url,
				'comment_author_IP'    => $c->comment_author_IP,
				'comment_date'         => $c->comment_date,
				'comment_date_gmt'     => $c->comment_date_gmt,
				'comment_content'      => $c->comment_content,
				'comment_karma'        => (int) $c->comment_karma,
				'comment_approved'     => $c->comment_approved,
				'comment_agent'        => $c->comment_agent,
				'comment_type'         => $c->comment_type,
				'comment_parent'       => $c->comment_parent ? Map::new_id( 'comment', (int) $c->comment_parent ) : 0,
				'user_id'              => (int) $c->user_id,
			);
			$hash = md5( wp_json_encode( array( $data, get_comment_meta( $c->comment_ID ) ) ) );
			$row  = Map::get( 'comment', (int) $c->comment_ID );
			$copy = $row ? get_comment( (int) $row['new_id'] ) : null;
			if ( $copy && (int) get_comment_meta( (int) $copy->comment_ID, self::MARKER, true ) !== (int) $c->comment_ID ) {
				$copy = null; // Not ours (deleted and ID reused, e.g. after a restore): make a new copy.
			}
			if ( $copy && 'done' === $row['status'] && $row['source_hash'] === $hash ) {
				continue;
			}
			if ( $copy ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact copy into our own comment.
				$wpdb->update( $wpdb->comments, $data, array( 'comment_ID' => (int) $copy->comment_ID ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own comment's meta.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id = %d AND meta_key <> %s", $copy->comment_ID, self::MARKER ) );
				$cid = (int) $copy->comment_ID;
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact copy (no comment filters, no notifications).
				$wpdb->insert( $wpdb->comments, $data );
				$cid = (int) $wpdb->insert_id;
				if ( ! $cid ) {
					self::problem( 'comment', (int) $c->comment_ID, 'insert failed' );
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- marker.
				$wpdb->insert( $wpdb->commentmeta, array( 'comment_id' => $cid, 'meta_key' => self::MARKER, 'meta_value' => (string) (int) $c->comment_ID ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- byte-exact meta copy.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->commentmeta} WHERE comment_id = %d ORDER BY meta_id ASC", $c->comment_ID ), ARRAY_A ) as $m ) {
				if ( self::MARKER !== $m['meta_key'] ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- byte-exact meta copy.
					$wpdb->insert( $wpdb->commentmeta, array( 'comment_id' => $cid, 'meta_key' => $m['meta_key'], 'meta_value' => $m['meta_value'] ) );
				}
			}
			clean_comment_cache( $cid );
			Map::put( 'comment', (int) $c->comment_ID, array( 'new_id' => $cid, 'source_hash' => $hash, 'status' => 'done', 'run_id' => $run_id ) );
		}
		wp_update_comment_count_now( $new_id );
	}

	/* ── Terms ─────────────────────────────────────────────────────────── */

	/**
	 * Copy (or re-sync) one event category.
	 *
	 * @param array  $term   Source row (source_terms()).
	 * @param string $run_id Run.
	 * @return array{action:string,new_id:int}
	 */
	public static function copy_term( array $term, $run_id ) {
		$old_id = (int) $term['term_id'];
		$to     = Ids::eventful( 'CATEGORY' );
		$meta   = get_term_meta( $old_id );
		$parent = (int) $term['parent'] ? Map::new_id( 'category', (int) $term['parent'] ) : 0;
		$hash   = md5( wp_json_encode( array( $term['name'], $term['slug'], $term['description'], $parent, $meta ) ) );
		$row    = Map::get( 'category', $old_id );
		$exists = $row ? get_term( (int) $row['new_id'], $to ) : null;
		$copy   = ( $exists && ! is_wp_error( $exists ) && (int) get_term_meta( (int) $row['new_id'], self::MARKER, true ) === $old_id ) ? $exists : null;
		if ( $copy && 'done' === $row['status'] && $row['source_hash'] === $hash ) {
			return array( 'action' => 'unchanged', 'new_id' => (int) $copy->term_id );
		}
		$args  = array( 'slug' => $term['slug'], 'description' => $term['description'], 'parent' => $parent );
		$found = $copy ? (int) $copy->term_id : self::find_term_copy( $old_id );
		// The copy keeps the category address; an Eventful category using the slug moves (D-43).
		Slugs::claim_category( $old_id, $term['slug'], $found, $run_id );
		if ( $copy ) {
			$res    = wp_update_term( (int) $copy->term_id, $to, array_merge( $args, array( 'name' => $term['name'] ) ) );
			$action = 'updated';
		} else {
			$res    = $found ? wp_update_term( $found, $to, array_merge( $args, array( 'name' => $term['name'] ) ) ) : wp_insert_term( $term['name'], $to, $args );
			$action = 'created';
		}
		if ( is_wp_error( $res ) ) {
			self::problem( 'category', $old_id, $res->get_error_message() );
			return array( 'action' => 'skipped', 'new_id' => 0 );
		}
		$new_id = (int) $res['term_id'];
		foreach ( array_keys( (array) get_term_meta( $new_id ) ) as $k ) {
			if ( self::MARKER !== $k ) {
				delete_term_meta( $new_id, $k );
			}
		}
		update_term_meta( $new_id, self::MARKER, $old_id );
		foreach ( (array) $meta as $k => $values ) {
			if ( self::MARKER === $k ) {
				continue;
			}
			foreach ( (array) $values as $v ) {
				add_term_meta( $new_id, $k, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
		$new_slug = (string) get_term( $new_id, $to )->slug;
		Map::put( 'category', $old_id, array( 'new_id' => $new_id, 'old_slug' => $term['slug'], 'new_slug' => $new_slug, 'source_hash' => $hash, 'status' => 'done', 'run_id' => $run_id ) );
		if ( $new_slug !== $term['slug'] ) {
			self::note( 'slug_changes', 'category' );
		}
		do_action( 'eventful_migration_item_copied', 'category', $old_id, $new_id );
		return array( 'action' => $action, 'new_id' => $new_id );
	}

	/**
	 * A category copy that has the marker but is not in the table.
	 *
	 * @param int $old_id Old term.
	 * @return int
	 */
	private static function find_term_copy( $old_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- marker lookup.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT tm.term_id FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id AND tt.taxonomy = %s WHERE tm.meta_key = %s AND tm.meta_value = %s LIMIT 1", Ids::eventful( 'CATEGORY' ), self::MARKER, (string) (int) $old_id ) );
	}
}
