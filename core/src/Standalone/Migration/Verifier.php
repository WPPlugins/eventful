<?php
/**
 * Migration verification (D-38): compares every copy with its source.
 * Read-only.
 *
 * Checks: counts, unfinished copies, fields (title, content, excerpt, status,
 * author, dates), event dates and the other mapped meta, venue and organizer
 * links, categories and tags, featured images, comments, old URLs (each old
 * address reaches the copy: same slug, or a 301 from the mapping table), and
 * a sample of single event pages rendered from the copies.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Single;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Verifier {

	/** Sample size for the render check. */
	const SAMPLE = 3;

	/**
	 * Run every check.
	 *
	 * @return array{ok:bool,checks:array[]}
	 */
	public static function run() {
		$checks = array_merge(
			self::counts(),
			array(
				self::partial(),
				self::fields(),
				self::meta(),
				self::links(),
				self::terms(),
				self::comments(),
				self::urls(),
				self::render_sample(),
			)
		);
		$ok = true;
		foreach ( $checks as $c ) {
			if ( false === $c['ok'] ) {
				$ok = false;
			}
		}
		return array( 'ok' => $ok, 'checks' => $checks, 'at' => time() );
	}

	/**
	 * A check result.
	 *
	 * @param string    $id     Id.
	 * @param string    $label  Label.
	 * @param bool|null $ok     Result (null = information only).
	 * @param string    $detail Detail.
	 * @return array
	 */
	private static function check( $id, $label, $ok, $detail = '' ) {
		return array( 'id' => $id, 'label' => $label, 'ok' => $ok, 'detail' => $detail );
	}

	/**
	 * IDs list for details.
	 *
	 * @param array $ids IDs.
	 * @return string
	 */
	private static function ids( array $ids ) {
		return implode( ', ', array_slice( array_map( 'intval', $ids ), 0, 20 ) ) . ( count( $ids ) > 20 ? ' …' : '' );
	}

	/**
	 * Source vs copy counts per kind.
	 *
	 * @return array[]
	 */
	private static function counts() {
		global $wpdb;
		$table = Map::table();
		$out   = array();
		$label = array(
			'venue'     => __( 'Venues copied', 'eventful' ),
			'organizer' => __( 'Organizers copied', 'eventful' ),
			'event'     => __( 'Events copied', 'eventful' ),
			'series'    => __( 'Event series copied', 'eventful' ),
		);
		foreach ( Copier::post_kinds() as $kind => $types ) {
			if ( ! Copier::copies( $kind ) ) {
				continue;
			}
			$src = Copier::source_count( $kind );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
			$copies = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} m INNER JOIN {$wpdb->posts} p ON p.ID = m.new_id AND p.post_type = %s INNER JOIN {$wpdb->posts} s ON s.ID = m.old_id AND s.post_type = %s WHERE m.kind = %s AND m.status = 'done'", $types[1], $types[0], $kind ) );
			$detail = sprintf(
				/* translators: 1: copies, 2: source items, 3: skipped (trash, auto-draft) */
				__( '%1$d of %2$d copied (%3$d in the trash or unfinished drafts are not copied).', 'eventful' ),
				$copies,
				$src['copy'],
				$src['skip']
			);
			$out[] = self::check( 'count_' . $kind, $label[ $kind ], $copies === $src['copy'], $detail );
		}
		if ( Occurrences::supported() ) {
			$out[] = self::occurrences();
			$out[] = self::series_links();
		}
		$terms = count( Copier::source_terms() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$copied = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} m INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.new_id AND tt.taxonomy = %s WHERE m.kind = 'category' AND m.status = 'done'", Ids::eventful( 'CATEGORY' ) ) );
		/* translators: 1: copies, 2: source */
		$out[] = self::check( 'count_category', __( 'Event categories copied', 'eventful' ), $copied === $terms, sprintf( __( '%1$d of %2$d copied.', 'eventful' ), $copied, $terms ) );
		return $out;
	}

	/**
	 * Every date of every recurring event is an event in its series (D-72).
	 *
	 * @return array
	 */
	private static function occurrences() {
		global $wpdb;
		$src    = Occurrences::source_count();
		$want   = $src['rows'] + $src['children'];
		$marker = Copier::MARKER;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read-only check of our own copies.
		$rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value LIKE %s INNER JOIN {$wpdb->postmeta} o ON o.post_id = p.ID AND o.meta_key = %s WHERE p.post_type = %s", $marker, $wpdb->esc_like( Occurrences::PREFIX ) . '%', \ThemeAtelier\EventfulCore\Standalone\Recurrence::META_OF, Ids::eventful( 'EVENT' ) ) );
		$kids = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value NOT LIKE %s INNER JOIN {$wpdb->postmeta} o ON o.post_id = p.ID AND o.meta_key = %s INNER JOIN {$wpdb->posts} s ON s.ID = m.meta_value AND s.post_type = %s AND s.post_parent > 0 WHERE p.post_type = %s", $marker, $wpdb->esc_like( Occurrences::PREFIX ) . '%', \ThemeAtelier\EventfulCore\Standalone\Recurrence::META_OF, Ids::tec( 'EVENT' ), Ids::eventful( 'EVENT' ) ) );
		// phpcs:enable
		$have = $rows + $kids;
		return self::check(
			'count_occurrence',
			__( 'Dates of recurring events copied', 'eventful' ),
			$have === $want,
			/* translators: 1: copied dates, 2: source dates */
			sprintf( __( '%1$d of %2$d dates (after each event\'s first) are events in their series.', 'eventful' ), $have, $want )
		);
	}

	/**
	 * Every copied event that was in a series is in that series' copy (D-73).
	 *
	 * @return array
	 */
	private static function series_links() {
		global $wpdb;
		$table = $wpdb->prefix . 'tec_series_relationships';
		$map   = Map::table();
		$bad   = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only check; tables from $wpdb->prefix and our own.
		$has = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		$n   = 0;
		if ( $has ) {
			$rows = (array) $wpdb->get_results(
				"SELECT r.event_post_id, ms.new_id AS series_copy, me.new_id AS event_copy
				 FROM `{$table}` r
				 INNER JOIN {$map} me ON me.kind = 'event' AND me.old_id = r.event_post_id AND me.status = 'done'
				 INNER JOIN {$map} ms ON ms.kind = 'series' AND ms.old_id = r.series_post_id AND ms.status = 'done'",
				ARRAY_A
			);
			foreach ( $rows as $r ) {
				++$n;
				if ( (int) get_post_meta( (int) $r['event_copy'], \ThemeAtelier\EventfulCore\Standalone\Series::META, true ) !== (int) $r['series_copy'] ) {
					$bad[] = (int) $r['event_post_id'];
				}
			}
		}
		// phpcs:enable
		return self::check(
			'series_links',
			__( 'Events are in their series', 'eventful' ),
			! $bad,
			/* translators: %d: events */
			sprintf( __( '%d events in a series.', 'eventful' ), $n ) . ( $bad ? ' ' . sprintf( /* translators: %s: IDs */ __( 'Not in their series: %s', 'eventful' ), self::ids( $bad ) ) : '' )
		);
	}

	/**
	 * No copy left half-written.
	 *
	 * @return array
	 */
	private static function partial() {
		global $wpdb;
		$table = Map::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$rows = (array) $wpdb->get_col( "SELECT old_id FROM {$table} WHERE status <> 'done'" );
		/* translators: %s: IDs */
		return self::check( 'partial', __( 'Every copy is complete', 'eventful' ), ! $rows, $rows ? sprintf( __( 'Unfinished copies of these IDs: %s. Run the migration again to finish them.', 'eventful' ), self::ids( $rows ) ) : '' );
	}

	/**
	 * Post fields equal.
	 *
	 * @return array
	 */
	private static function fields() {
		global $wpdb;
		$table = Map::table();
		$cols  = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_author', 'post_date', 'post_date_gmt', 'post_modified_gmt', 'menu_order', 'comment_status', 'post_password' );
		$diff  = implode( ' OR ', array_map( static function ( $c ) {
			return "NOT (s.{$c} <=> c.{$c})";
		}, $cols ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column list; our own table.
		$bad = (array) $wpdb->get_col( "SELECT m.old_id FROM {$table} m INNER JOIN {$wpdb->posts} s ON s.ID = m.old_id INNER JOIN {$wpdb->posts} c ON c.ID = m.new_id WHERE m.kind IN ('event','venue','organizer','series') AND m.status = 'done' AND ( {$diff} ) LIMIT 100" );
		/* translators: %s: IDs */
		return self::check( 'fields', __( 'Titles, content, excerpts, statuses, authors and dates match', 'eventful' ), ! $bad, $bad ? sprintf( __( 'Different on source IDs: %s', 'eventful' ), self::ids( $bad ) ) : '' );
	}

	/**
	 * Mapped meta (dates, time zone, cost, URL, map flags, featured, venue
	 * and organizer details) equal.
	 *
	 * @return array
	 */
	private static function meta() {
		global $wpdb;
		$table = Map::table();
		$bad   = array();
		$skip  = array( 'META_VENUE_ID', 'META_ORGANIZER_ID' );
		foreach ( array( 'event', 'venue', 'organizer', 'series' ) as $kind ) {
			foreach ( Ids::group( $kind ) as $name ) {
				if ( in_array( $name, $skip, true ) ) {
					continue;
				}
				// Compare the value lists (GROUP_CONCAT keeps multi-value keys honest).
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
				$rows = (array) $wpdb->get_col( $wpdb->prepare(
					"SELECT m.old_id FROM {$table} m
					 LEFT JOIN ( SELECT post_id, GROUP_CONCAT(meta_value ORDER BY meta_id SEPARATOR '\n') v FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY post_id ) s ON s.post_id = m.old_id
					 LEFT JOIN ( SELECT post_id, GROUP_CONCAT(meta_value ORDER BY meta_id SEPARATOR '\n') v FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY post_id ) c ON c.post_id = m.new_id
					 WHERE m.kind = %s AND m.status = 'done' AND NOT ( s.v <=> c.v ) LIMIT 50",
					Ids::tec( $name ),
					Ids::eventful( $name ),
					$kind
				) );
				if ( $rows ) {
					$bad[ $name ] = $rows;
				}
			}
		}
		$detail = array();
		foreach ( $bad as $name => $rows ) {
			$detail[] = Ids::eventful( $name ) . ': ' . self::ids( $rows );
		}
		return self::check( 'meta', __( 'Event dates, time zones, costs, links, map settings, featured flags and venue and organizer details match', 'eventful' ), ! $bad, implode( '; ', $detail ) );
	}

	/**
	 * Venue and organizer links point to the copies of the same records.
	 *
	 * @return array
	 */
	private static function links() {
		global $wpdb;
		$table = Map::table();
		$bad   = array();
		foreach ( array( 'META_VENUE_ID' => 'venue', 'META_ORGANIZER_ID' => 'organizer' ) as $name => $rel ) {
			// Expected: every non-zero source link whose target was copied, mapped.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
			$rows = (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT m.old_id FROM {$table} m
				 LEFT JOIN ( SELECT sm.post_id, GROUP_CONCAT(r.new_id ORDER BY r.new_id SEPARATOR ',') v FROM {$wpdb->postmeta} sm INNER JOIN {$table} r ON r.kind = %s AND r.old_id = sm.meta_value AND r.status = 'done' WHERE sm.meta_key = %s GROUP BY sm.post_id ) s ON s.post_id = m.old_id
				 LEFT JOIN ( SELECT post_id, GROUP_CONCAT(meta_value + 0 ORDER BY meta_value + 0 SEPARATOR ',') v FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY post_id ) c ON c.post_id = m.new_id
				 WHERE m.kind = 'event' AND m.status = 'done' AND NOT ( s.v <=> c.v ) LIMIT 50",
				$rel,
				Ids::tec( $name ),
				Ids::eventful( $name )
			) );
			if ( $rows ) {
				$bad[ $rel ] = $rows;
			}
		}
		$detail = array();
		foreach ( $bad as $rel => $rows ) {
			$detail[] = $rel . ': ' . self::ids( $rows );
		}
		return self::check( 'links', __( 'Venue and organizer links point to the copied venues and organizers', 'eventful' ), ! $bad, implode( '; ', $detail ) );
	}

	/**
	 * Categories (mapped), tags (same terms) and featured images equal.
	 *
	 * @return array
	 */
	private static function terms() {
		global $wpdb;
		$table = Map::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$cats = (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT m.old_id FROM {$table} m
			 LEFT JOIN ( SELECT s.object_id, GROUP_CONCAT(r.new_id ORDER BY r.new_id) v FROM ( SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s ) s INNER JOIN {$table} r ON r.kind = 'category' AND r.old_id = s.term_id GROUP BY s.object_id ) a ON a.object_id = m.old_id
			 LEFT JOIN ( SELECT c.object_id, GROUP_CONCAT(c.term_id ORDER BY c.term_id) v FROM ( SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s ) c GROUP BY c.object_id ) b ON b.object_id = m.new_id
			 WHERE m.kind = 'event' AND m.status = 'done' AND NOT ( a.v <=> b.v ) LIMIT 50",
			Ids::tec( 'CATEGORY' ),
			Ids::eventful( 'CATEGORY' )
		) );
		$tags = (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT m.old_id FROM {$table} m
			 LEFT JOIN ( SELECT s.object_id, GROUP_CONCAT(s.term_id ORDER BY s.term_id) v FROM ( SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s ) s GROUP BY s.object_id ) a ON a.object_id = m.old_id
			 LEFT JOIN ( SELECT c.object_id, GROUP_CONCAT(c.term_id ORDER BY c.term_id) v FROM ( SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s ) c GROUP BY c.object_id ) b ON b.object_id = m.new_id
			 WHERE m.kind = 'event' AND m.status = 'done' AND NOT ( a.v <=> b.v ) LIMIT 50",
			Ids::tec( 'TAG' ),
			Ids::eventful( 'TAG' )
		) );
		$thumbs = (array) $wpdb->get_col(
			"SELECT m.old_id FROM {$table} m
			 LEFT JOIN {$wpdb->postmeta} s ON s.post_id = m.old_id AND s.meta_key = '_thumbnail_id'
			 LEFT JOIN {$wpdb->postmeta} c ON c.post_id = m.new_id AND c.meta_key = '_thumbnail_id'
			 WHERE m.kind IN ('event','venue','organizer','series') AND m.status = 'done' AND NOT ( s.meta_value <=> c.meta_value ) LIMIT 50"
		);
		// phpcs:enable
		$detail = array();
		if ( $cats ) {
			$detail[] = __( 'categories', 'eventful' ) . ': ' . self::ids( $cats );
		}
		if ( $tags ) {
			$detail[] = __( 'tags', 'eventful' ) . ': ' . self::ids( $tags );
		}
		if ( $thumbs ) {
			$detail[] = __( 'featured images', 'eventful' ) . ': ' . self::ids( $thumbs );
		}
		return self::check( 'terms', __( 'Categories, tags and featured images match', 'eventful' ), ! $detail, implode( '; ', $detail ) );
	}

	/**
	 * Comment counts per event equal.
	 *
	 * @return array
	 */
	private static function comments() {
		global $wpdb;
		$table = Map::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$bad = (array) $wpdb->get_col(
			"SELECT m.old_id FROM {$table} m
			 LEFT JOIN ( SELECT comment_post_ID p, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved IN ('0','1') GROUP BY comment_post_ID ) s ON s.p = m.old_id
			 LEFT JOIN ( SELECT comment_post_ID p, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved IN ('0','1') GROUP BY comment_post_ID ) c ON c.p = m.new_id
			 WHERE m.kind IN ('event','venue','organizer','series') AND m.status = 'done' AND NOT ( IFNULL(s.n,0) = IFNULL(c.n,0) ) LIMIT 50"
		);
		/* translators: %s: IDs */
		return self::check( 'comments', __( 'Comments copied', 'eventful' ), ! $bad, $bad ? sprintf( __( 'Different comment counts on source IDs: %s', 'eventful' ), self::ids( $bad ) ) : '' );
	}

	/**
	 * Every old event and category address reaches its copy.
	 *
	 * @return array
	 */
	private static function urls() {
		global $wpdb;
		$table = Map::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$rows  = (array) $wpdb->get_results( "SELECT kind, old_id, new_id, old_slug, new_slug FROM {$table} WHERE kind IN ('event','category') AND status = 'done' AND old_slug <> ''", ARRAY_A );
		$bad     = array();
		$moved   = 0;
		$checked = 0;
		foreach ( $rows as $r ) {
			$single = 'event' === $r['kind'];
			if ( $single && 'publish' !== get_post_status( (int) $r['new_id'] ) ) {
				continue; // Not public: no address to keep.
			}
			$checked++;
			if ( $r['old_slug'] !== $r['new_slug'] ) {
				$moved++;
				$target = Redirects::target( $single ? array( Ids::eventful( 'EVENT' ) => $r['old_slug'] ) : array( Ids::eventful( 'CATEGORY' ) => $r['old_slug'] ), true );
				if ( ! $target ) {
					$bad[] = $r['old_id'];
				}
			}
			if ( $single && ! Redirects::target( array( 'p' => $r['old_id'] ) ) ) {
				$bad[] = $r['old_id'];
			}
		}
		// A public copy shares its slug with no other Eventful event, so its
		// address shows this event and not another one (D-43).
		$free = "'" . implode( "','", Slugs::FREE_STATUSES ) . "'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table; fixed status list.
		$shared = (array) $wpdb->get_col( "SELECT DISTINCT m.old_id FROM {$table} m INNER JOIN {$wpdb->posts} c ON c.ID = m.new_id AND c.post_status = 'publish' INNER JOIN {$wpdb->posts} o ON o.post_type = c.post_type AND o.post_name = c.post_name AND o.ID <> c.ID AND o.post_status NOT IN ({$free}) WHERE m.kind = 'event' AND m.status = 'done' LIMIT 50" );
		$bad    = array_merge( $bad, array_map( 'intval', $shared ) );
		$detail = sprintf(
			/* translators: 1: addresses kept, 2: addresses redirected */
			__( '%1$d addresses kept their slug; %2$d changed slug and redirect (301) to the copy. Old ?p= links redirect too.', 'eventful' ),
			max( 0, $checked - $moved ),
			$moved
		);
		if ( $bad ) {
			/* translators: %s: IDs */
			$detail .= ' ' . sprintf( __( 'No address for source IDs: %s', 'eventful' ), self::ids( array_unique( $bad ) ) );
		}
		return self::check( 'urls', __( 'Old addresses keep working', 'eventful' ), ! $bad, $detail );
	}

	/**
	 * Render a few copied events with Eventful's single event template and
	 * check that the title, start date and venue from the source show.
	 *
	 * @return array
	 */
	private static function render_sample() {
		global $wpdb;
		$table = Map::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.old_id, m.new_id FROM {$table} m INNER JOIN {$wpdb->posts} p ON p.ID = m.new_id AND p.post_status = 'publish' WHERE m.kind = 'event' AND m.status = 'done' ORDER BY m.old_id ASC LIMIT %d", self::SAMPLE ), ARRAY_A );
		if ( ! $rows ) {
			return self::check( 'render', __( 'Sample event pages render', 'eventful' ), null, __( 'No published events to render.', 'eventful' ) );
		}
		$bad  = array();
		$seen = array();
		foreach ( $rows as $r ) {
			$old   = (int) $r['old_id'];
			$copy  = get_post( (int) $r['new_id'] );
			$start = (string) get_post_meta( $old, Ids::tec( 'META_START' ), true );
			$venue = (int) get_post_meta( $old, Ids::tec( 'META_VENUE_ID' ), true );
			$want  = array();
			$text  = self::first_line( (string) get_post_field( 'post_content', $old ) );
			if ( '' !== $text ) {
				$want[] = $text;
			}
			if ( '' !== $start ) {
				$want[] = self::sample_dates( $start );
			}
			if ( $venue && get_post( $venue ) && Map::new_id( 'venue', $venue ) ) {
				$want[] = esc_html( get_the_title( $venue ) );
			}
			$cats = Map::exists() ? self::source_category_names( $old ) : array();
			if ( $cats ) {
				$want[] = esc_html( $cats[0] );
			}
			$html = Events::with_source( new Standalone_Event_Source(), static function () use ( $copy ) {
				return Single::render( $copy, (string) $copy->post_content );
			} );
			$page    = self::plain( $html );
			$missing = array();
			foreach ( $want as $w ) {
				$found = false;
				foreach ( (array) $w as $alt ) {
					$alt = self::plain( $alt );
					if ( '' === $alt || false !== strpos( $page, $alt ) ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					$missing[] = wp_html_excerpt( html_entity_decode( (string) ( is_array( $w ) ? reset( $w ) : $w ), ENT_QUOTES, 'UTF-8' ), 80, '…' );
				}
			}
			if ( $missing ) {
				$bad[] = $old . ' (' . implode( ', ', $missing ) . ')';
			}
			$seen[] = $old;
		}
		$detail = sprintf(
			/* translators: %s: IDs */
			__( 'Rendered from the copies of source IDs %s.', 'eventful' ),
			implode( ', ', $seen )
		);
		if ( $bad ) {
			$detail .= ' ' . __( 'Missing on the page:', 'eventful' ) . ' ' . implode( '; ', $bad );
		}
		return self::check( 'render', __( 'Sample event pages show the same content, date, venue and category', 'eventful' ), ! $bad, $detail );
	}

	/**
	 * The first line of text of the source content (BUG-022): shortcodes
	 * and tags removed, empty lines skipped.
	 *
	 * @param string $content Source post content.
	 * @return string
	 */
	private static function first_line( $content ) {
		$text = wp_strip_all_tags( strip_shortcodes( $content ) );
		foreach ( preg_split( '/\R/u', $text ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				return $line;
			}
		}
		return '';
	}

	/**
	 * Text as a visitor reads it, for comparing the source with the page
	 * (BUG-022). The page HTML keeps inline formatting (`<strong>Lorem
	 * Ipsum</strong> is…`) and entities (`&#038;`), and on a site where the
	 * content filters run, wptexturize's typography (curly quotes, dashes for
	 * `--`, `…`, `×`, `©`). Both sides are reduced to the same plain form:
	 * tags out (image alt text kept), entities decoded, typography back to
	 * ASCII, whitespace collapsed, lower case.
	 *
	 * @param string $s HTML or text.
	 * @return string
	 */
	private static function plain( $s ) {
		$s = preg_replace( '/<img\b[^>]*\balt=(["\'])(.*?)\1[^>]*>/is', ' $2 ', (string) $s );
		$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$s = strtr(
			$s,
			array(
				"\u{2018}" => "'",
				"\u{2019}" => "'",
				"\u{201A}" => "'",
				"\u{2032}" => "'",
				"\u{201C}" => '"',
				"\u{201D}" => '"',
				"\u{201E}" => '"',
				"\u{2033}" => '"',
				"\u{00AB}" => '"',
				"\u{00BB}" => '"',
				"\u{2013}" => '-',
				"\u{2014}" => '-',
				"\u{2026}" => '...',
				"\u{00D7}" => 'x',
				"\u{00A9}" => '(c)',
				"\u{00AE}" => '(r)',
				"\u{2122}" => '(tm)',
				"\u{00A0}" => ' ',
			)
		);
		$s = preg_replace( '/-+/', '-', $s );
		$s = preg_replace( '/\s+/u', ' ', $s );
		return trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s ) );
	}

	/**
	 * The source start date as the single event page writes it. Like The
	 * Events Calendar, the page leaves the year out for events in the current
	 * year (Standalone_Event_Source::format_date()), so the year rule and the
	 * formats come from the same settings. The site's own date format is
	 * accepted as well.
	 *
	 * @param string $start Source start, 'Y-m-d H:i:s' (local).
	 * @return string[] Accepted forms, escaped as on the page.
	 */
	private static function sample_dates( $start ) {
		$ts        = strtotime( $start . ' UTC' );
		$with_year = gmdate( 'Y', $ts ) !== current_time( 'Y' );
		$forms     = array(
			(string) Settings::get( $with_year ? 'date_with_year' : 'date_without_year' ),
			(string) get_option( 'date_format' ),
		);
		$out = array();
		foreach ( array_unique( array_filter( $forms ) ) as $format ) {
			$out[] = esc_html( date_i18n( $format, $ts ) );
		}
		return $out;
	}

	/**
	 * Names of a source event's categories (SQL: the taxonomy may be
	 * unregistered).
	 *
	 * @param int $post_id Source event.
	 * @return string[]
	 */
	private static function source_category_names( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only check.
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT t.name FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id = %d ORDER BY t.name ASC", Ids::tec( 'CATEGORY' ), $post_id ) );
	}
}
