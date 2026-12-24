<?php
/**
 * Slug conflicts between The Events Calendar's events/categories and objects
 * Eventful already has (D-43).
 *
 * A conflict: a TEC event (or event category) whose slug is already used by
 * an Eventful event (or category) that is not its own copy. Such Eventful
 * objects exist only from an earlier Standalone period (created there, then
 * the site returned to The Events Calendar), because Eventful's own events
 * are hidden in TEC Compatibility Mode.
 *
 * Rule: the address follows what visitors reached right before the move.
 *  - A published (or scheduled) TEC event, and every TEC category: the copy
 *    keeps the slug, so /event/{slug}/ keeps showing the same event. The
 *    Eventful object that held the slug moves to the next free slug; the
 *    move is recorded in the mapping table (kind `event_moved` /
 *    `category_moved`) and undone by a rollback.
 *  - A TEC event that is not public (draft, pending, private): it had no
 *    public address, so the Eventful object keeps the slug and the copy gets
 *    the next free slug.
 *  - Two TEC events that both own a slug (possible only through imports):
 *    the first copy keeps it, the later one gets the next free slug.
 * A new slug is never one that another TEC event or Eventful object uses.
 *
 * Venues and organizers have no pages in Eventful (D-10): their copies get a
 * free slug as before (wp_unique_post_slug), with nothing listed.
 *
 * The Events Calendar's data is only read.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Slugs {

	/** TEC event statuses whose address is (or will be) public. */
	const OWNER_STATUSES = array( 'publish', 'future' );

	/** Eventful statuses that do not hold a slug. */
	const FREE_STATUSES = array( 'trash', 'auto-draft', 'inherit' );

	/** Mapping-table kinds that record a moved Eventful object. */
	const MOVED = array(
		'event'    => 'event_moved',
		'category' => 'category_moved',
	);

	/** Most conflicts listed by find() (all are counted). */
	const LIST_LIMIT = 200;

	/**
	 * Eventful objects that hold $slug and may move: every Eventful event
	 * (any status but trash/auto-draft) or category with that slug, except
	 * $exclude (the copy itself) and except copies of a TEC object that owns
	 * the same slug (those keep it: first come, first served).
	 *
	 * @param string $kind    event|category.
	 * @param string $slug    Slug.
	 * @param int    $exclude Eventful ID to leave out (the copy).
	 * @return int[]
	 */
	public static function holders( $kind, $slug, $exclude = 0 ) {
		global $wpdb;
		if ( '' === (string) $slug ) {
			return array();
		}
		if ( 'category' === $kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
			return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT t.term_id FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = %s
				WHERE t.slug = %s AND t.term_id <> %d
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->termmeta} tm
					INNER JOIN {$wpdb->terms} s ON s.term_id = tm.meta_value AND s.slug = t.slug
					INNER JOIN {$wpdb->term_taxonomy} stt ON stt.term_id = s.term_id AND stt.taxonomy = %s
					WHERE tm.term_id = t.term_id AND tm.meta_key = %s
				)
				ORDER BY t.term_id ASC",
				Ids::eventful( 'CATEGORY' ),
				$slug,
				(int) $exclude,
				Ids::tec( 'CATEGORY' ),
				Copier::MARKER
			) ) );
		}
		$free  = "'" . implode( "','", self::FREE_STATUSES ) . "'";
		$owner = "'" . implode( "','", self::OWNER_STATUSES ) . "'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed status lists; read-only lookup.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			WHERE p.post_type = %s AND p.post_name = %s AND p.ID <> %d AND p.post_status NOT IN ({$free})
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} s ON s.ID = pm.meta_value AND s.post_type = %s AND s.post_name = p.post_name AND s.post_status IN ({$owner})
				WHERE pm.post_id = p.ID AND pm.meta_key = %s
			)
			ORDER BY p.ID ASC",
			Ids::eventful( 'EVENT' ),
			$slug,
			(int) $exclude,
			Ids::tec( 'EVENT' ),
			Copier::MARKER
		) );
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Whether an Eventful event other than $exclude and $movable uses $slug
	 * (a copy of another TEC event that owns the slug).
	 *
	 * @param string $slug    Slug.
	 * @param int    $exclude The copy.
	 * @param int[]  $movable holders().
	 * @return bool
	 */
	private static function kept_by_other_copy( $slug, $exclude, array $movable ) {
		global $wpdb;
		$free = "'" . implode( "','", self::FREE_STATUSES ) . "'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed status list.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND ID <> %d AND post_status NOT IN ({$free})", Ids::eventful( 'EVENT' ), $slug, (int) $exclude ) ) );
		return (bool) array_diff( $ids, $movable );
	}

	/**
	 * Whether a slug is used by any event or category, in The Events
	 * Calendar's or Eventful's data.
	 *
	 * @param string $kind event|category.
	 * @param string $slug Slug.
	 * @return bool
	 */
	private static function used( $kind, $slug ) {
		global $wpdb;
		if ( 'category' === $kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy IN (%s, %s) WHERE t.slug = %s LIMIT 1", Ids::tec( 'CATEGORY' ), Ids::eventful( 'CATEGORY' ), $slug ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND post_name = %s LIMIT 1", Ids::tec( 'EVENT' ), Ids::eventful( 'EVENT' ), $slug ) );
	}

	/**
	 * The next free slug: {slug}-2, {slug}-3, … not used by any event (or
	 * category) in either data set, nor in $reserved.
	 *
	 * @param string   $kind     event|category.
	 * @param string   $slug     Base slug.
	 * @param string[] $reserved Slugs already promised (preflight list).
	 * @return string
	 */
	public static function free_slug( $kind, $slug, array $reserved = array() ) {
		for ( $n = 2; $n < 10000; $n++ ) {
			$suffix = '-' . $n;
			$try    = _truncate_post_slug( $slug, 200 - strlen( $suffix ) ) . $suffix;
			if ( ! in_array( $try, $reserved, true ) && ! self::used( $kind, $try ) ) {
				return $try;
			}
		}
		return $slug . '-' . strtolower( wp_generate_password( 6, false ) );
	}

	/**
	 * The slug an event copy gets, moving Eventful events out of the way when
	 * the TEC event owns the address (see the class comment). Called by
	 * Copier::copy_post() for events.
	 *
	 * @param int    $old_id TEC event.
	 * @param string $slug   Its slug (not empty).
	 * @param string $status Its status.
	 * @param int    $new_id The copy.
	 * @param string $run_id Run.
	 * @return string
	 */
	public static function claim_event( $old_id, $slug, $status, $new_id, $run_id ) {
		$type    = Ids::eventful( 'EVENT' );
		$movable = self::holders( 'event', $slug, $new_id );
		$kept    = self::kept_by_other_copy( $slug, $new_id, $movable );
		if ( ! $movable && ! $kept ) {
			return wp_unique_post_slug( $slug, $new_id, $status, $type, 0 );
		}
		if ( in_array( $status, self::OWNER_STATUSES, true ) && ! $kept ) {
			foreach ( $movable as $holder ) {
				self::move( 'event', $holder, $slug, (int) $old_id, $run_id );
			}
			return wp_unique_post_slug( $slug, $new_id, $status, $type, 0 );
		}
		$to = self::renamed_copy_slug( $slug, $new_id );
		if ( '' !== $to ) {
			return $to; // Renamed by an earlier run: keep it.
		}
		$to = self::free_slug( 'event', $slug );
		self::record( 'event', (int) $old_id, $movable ? $movable[0] : 0, $slug, $to, 'copy_renamed' );
		return $to;
	}

	/**
	 * The slug an earlier run gave a copy instead of $slug ({slug}-N, used by
	 * no other event), or ''.
	 *
	 * @param string $slug    The TEC event's slug.
	 * @param int    $copy_id The copy.
	 * @return string
	 */
	private static function renamed_copy_slug( $slug, $copy_id ) {
		global $wpdb;
		if ( ! $copy_id ) {
			return '';
		}
		$current = (string) get_post_field( 'post_name', $copy_id );
		if ( ! preg_match( '/^' . preg_quote( $slug, '/' ) . '-\d+$/', $current ) ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
		$other = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND post_name = %s AND ID <> %d AND post_status NOT IN ('trash','auto-draft','inherit') LIMIT 1", Ids::tec( 'EVENT' ), Ids::eventful( 'EVENT' ), $current, (int) $copy_id ) );
		return $other ? '' : $current;
	}

	/**
	 * Before a category copy takes its slug: move Eventful categories that
	 * hold it. Called by Copier::copy_term().
	 *
	 * @param int    $old_id  TEC category.
	 * @param string $slug    Its slug.
	 * @param int    $copy_id The copy (0 when not created yet).
	 * @param string $run_id  Run.
	 * @return void
	 */
	public static function claim_category( $old_id, $slug, $copy_id, $run_id ) {
		foreach ( self::holders( 'category', $slug, $copy_id ) as $holder ) {
			self::move( 'category', $holder, $slug, (int) $old_id, $run_id );
		}
	}

	/**
	 * Move one Eventful object to the next free slug, and record it.
	 *
	 * @param string $kind   event|category.
	 * @param int    $id     Eventful object.
	 * @param string $slug   Its current slug.
	 * @param int    $for    The TEC object that takes the slug.
	 * @param string $run_id Run.
	 * @return void
	 */
	private static function move( $kind, $id, $slug, $for, $run_id ) {
		global $wpdb;
		if ( 'category' === $kind && self::shared_term( $id ) ) {
			// A term row shared with another taxonomy (data from before
			// WordPress 4.2): changing its slug would change the other
			// taxonomy's term too. Leave it; the copy gets a new slug instead.
			self::record( $kind, $for, $id, $slug, '', 'kept_shared_term' );
			return;
		}
		$to = self::free_slug( $kind, $slug );
		// Raw updates of Eventful's own rows: no publishing or term hooks.
		if ( 'category' === $kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own term.
			$wpdb->update( $wpdb->terms, array( 'slug' => $to ), array( 'term_id' => (int) $id ) );
			clean_term_cache( (int) $id, Ids::eventful( 'CATEGORY' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own post.
			$wpdb->update( $wpdb->posts, array( 'post_name' => $to ), array( 'ID' => (int) $id ) );
			clean_post_cache( (int) $id );
		}
		$row = Map::get( self::MOVED[ $kind ], $id );
		Map::put(
			self::MOVED[ $kind ],
			$id,
			array(
				'new_id'      => (int) $for,
				'old_slug'    => $row ? $row['old_slug'] : $slug, // The first slug, if moved twice.
				'new_slug'    => $to,
				'source_hash' => '',
				'status'      => 'done',
				'run_id'      => $run_id,
			)
		);
		self::record( $kind, $for, $id, $slug, $to, 'existing_moved' );
	}

	/**
	 * Whether a term row is used by more than one taxonomy (shared terms
	 * from before WordPress 4.2, not yet split).
	 *
	 * @param int $term_id Term.
	 * @return bool
	 */
	public static function shared_term( $term_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
		return 1 < (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", (int) $term_id ) );
	}

	/**
	 * Add a conflict to the run report.
	 *
	 * @param string $kind   event|category.
	 * @param int    $old_id TEC object.
	 * @param int    $holder Eventful object.
	 * @param string $slug   Slug.
	 * @param string $to     New slug (of the holder or of the copy).
	 * @param string $action existing_moved|copy_renamed.
	 * @return void
	 */
	private static function record( $kind, $old_id, $holder, $slug, $to, $action ) {
		if ( ! isset( Copier::$report['slug_conflicts'] ) ) {
			Copier::$report['slug_conflicts'] = array();
		}
		if ( count( Copier::$report['slug_conflicts'] ) < self::LIST_LIMIT ) {
			Copier::$report['slug_conflicts'][] = array(
				'kind'     => $kind,
				'old_id'   => (int) $old_id,
				'existing' => (int) $holder,
				'slug'     => $slug,
				'new_slug' => $to,
				'action'   => $action,
			);
		}
	}

	/**
	 * Undo the slug moves (rollback, after the copies are deleted). An object
	 * whose slug was changed since, or whose old slug is taken again, keeps
	 * its slug and is reported.
	 *
	 * @param int $limit Rows per batch.
	 * @return array{done:int,kept:array[],more:bool}
	 */
	public static function restore( $limit = 50 ) {
		global $wpdb;
		$out = array( 'done' => 0, 'kept' => array(), 'more' => false );
		foreach ( self::MOVED as $kind => $map_kind ) {
			$rows = Map::rows( $map_kind, $limit );
			foreach ( $rows as $row ) {
				$id = (int) $row['old_id'];
				if ( 'category' === $kind ) {
					$term = get_term( $id, Ids::eventful( 'CATEGORY' ) );
					$ok   = $term && ! is_wp_error( $term ) && $term->slug === $row['new_slug'] && ! self::shared_term( $id ) && ! self::holders( 'category', $row['old_slug'], $id );
					if ( $ok ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own term.
						$wpdb->update( $wpdb->terms, array( 'slug' => $row['old_slug'] ), array( 'term_id' => $id ) );
						clean_term_cache( $id, Ids::eventful( 'CATEGORY' ) );
					}
					$exists = $term && ! is_wp_error( $term );
				} else {
					$post   = get_post( $id );
					$exists = $post && Ids::eventful( 'EVENT' ) === $post->post_type;
					$ok     = $exists && $post->post_name === $row['new_slug'] && ! self::kept_by_other_copy( $row['old_slug'], $id, array() );
					if ( $ok ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own post.
						$wpdb->update( $wpdb->posts, array( 'post_name' => $row['old_slug'] ), array( 'ID' => $id ) );
						clean_post_cache( $id );
					}
				}
				if ( $ok ) {
					$out['done']++;
				} elseif ( $exists ) {
					$out['kept'][] = array( 'kind' => $kind, 'id' => $id, 'slug' => $row['new_slug'], 'wanted' => $row['old_slug'] );
				}
				Map::delete( $map_kind, $id );
			}
			if ( count( $rows ) >= $limit ) {
				$out['more'] = true;
				return $out;
			}
		}
		return $out;
	}

	/* ── Preflight ─────────────────────────────────────────────────────── */

	/**
	 * Every conflict, as the copy would resolve it (read-only).
	 *
	 * @return array{total:int,items:array[]} items: kind, old_id, slug,
	 *               old_url, public, old_status, existing{id,title,status}, action
	 *               (existing_moved|copy_renamed), new_slug.
	 */
	public static function find() {
		global $wpdb;
		$out      = array( 'total' => 0, 'items' => array() );
		$reserved = array();
		$add      = static function ( array $item ) use ( &$out ) {
			$out['total']++;
			if ( count( $out['items'] ) < self::LIST_LIMIT ) {
				$out['items'][] = $item;
			}
		};

		// Categories first, like the copy.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only scan.
		$cats = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT s.term_id, s.slug FROM {$wpdb->terms} s
			INNER JOIN {$wpdb->term_taxonomy} stt ON stt.term_id = s.term_id AND stt.taxonomy = %s
			INNER JOIN {$wpdb->terms} e ON e.slug = s.slug
			INNER JOIN {$wpdb->term_taxonomy} ett ON ett.term_id = e.term_id AND ett.taxonomy = %s
			ORDER BY s.term_id ASC",
			Ids::tec( 'CATEGORY' ),
			Ids::eventful( 'CATEGORY' )
		), ARRAY_A );
		foreach ( $cats as $c ) {
			$copy = self::category_copy( (int) $c['term_id'] );
			foreach ( self::holders( 'category', $c['slug'], $copy ) as $holder ) {
				$to         = self::free_slug( 'category', $c['slug'], $reserved );
				$reserved[] = $to;
				$term       = get_term( $holder );
				$add( array(
					'kind'     => 'category',
					'old_id'   => (int) $c['term_id'],
					'slug'     => $c['slug'],
					'old_url'  => self::url( 'category', $c['slug'] ),
					'public'     => true,
					'old_status' => '',
					'existing' => array( 'id' => $holder, 'title' => $term && ! is_wp_error( $term ) ? $term->name : '', 'status' => '' ),
					'action'   => 'existing_moved',
					'new_slug' => $to,
				) );
			}
		}

		$status = "'" . implode( "','", Copier::STATUSES ) . "'";
		$free   = "'" . implode( "','", self::FREE_STATUSES ) . "'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed status lists; read-only scan.
		$events = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT s.ID, s.post_name, s.post_status FROM {$wpdb->posts} s
			INNER JOIN {$wpdb->posts} e ON e.post_name = s.post_name AND e.post_type = %s AND e.post_status NOT IN ({$free})
			WHERE s.post_type = %s AND s.post_status IN ({$status}) AND s.post_name <> ''
			ORDER BY s.ID ASC",
			Ids::eventful( 'EVENT' ),
			Ids::tec( 'EVENT' )
		), ARRAY_A );
		// phpcs:enable
		foreach ( $events as $ev ) {
			$copy    = self::event_copy( (int) $ev['ID'] );
			$movable = self::holders( 'event', $ev['post_name'], $copy );
			$kept    = self::kept_by_other_copy( $ev['post_name'], $copy, $movable );
			if ( ! $movable && ! $kept ) {
				continue;
			}
			$public = in_array( $ev['post_status'], self::OWNER_STATUSES, true );
			if ( ( ! $public || $kept ) && '' !== self::renamed_copy_slug( $ev['post_name'], $copy ) ) {
				continue; // Resolved by an earlier run (the copy has its own slug).
			}
			$item   = array(
				'kind'    => 'event',
				'old_id'  => (int) $ev['ID'],
				'slug'    => $ev['post_name'],
				'old_url'    => self::url( 'event', $ev['post_name'] ),
				'public'     => $public,
				'old_status' => $ev['post_status'],
			);
			if ( $public && ! $kept ) {
				foreach ( $movable as $holder ) {
					$to         = self::free_slug( 'event', $ev['post_name'], $reserved );
					$reserved[] = $to;
					$add( array_merge( $item, array( 'existing' => self::post_info( $holder ), 'action' => 'existing_moved', 'new_slug' => $to ) ) );
				}
				continue;
			}
			$to         = self::free_slug( 'event', $ev['post_name'], $reserved );
			$reserved[] = $to;
			$holder     = $movable ? $movable[0] : self::first_holder( $ev['post_name'], $copy );
			$add( array_merge( $item, array( 'existing' => self::post_info( $holder ), 'action' => 'copy_renamed', 'new_slug' => $to ) ) );
		}
		return $out;
	}

	/**
	 * One-line summary for the preflight warnings ('' when none).
	 *
	 * @param array $found find().
	 * @return string
	 */
	public static function summary( array $found ) {
		if ( ! $found['total'] ) {
			return '';
		}
		$moved = 0;
		foreach ( $found['items'] as $i ) {
			if ( 'existing_moved' === $i['action'] ) {
				$moved++;
			}
		}
		return sprintf(
			/* translators: 1: number of conflicts, 2: number of Eventful items that get a new slug */
			_n(
				'%1$d slug is already used by an event or category you created in Eventful. The old address keeps showing The Events Calendar\'s event or category. Eventful items that move to a new slug: %2$d (a rollback moves them back). The list is in the preview step.',
				'%1$d slugs are already used by events or categories you created in Eventful. Old addresses keep showing The Events Calendar\'s events and categories. Eventful items that move to a new slug: %2$d (a rollback moves them back). The list is in the preview step.',
				$found['total'],
				'eventful'
			),
			$found['total'],
			$moved
		);
	}

	/**
	 * The address a slug has on the calendar (The Events Calendar's slugs
	 * while it is active, else Eventful's).
	 *
	 * @param string $kind event|category.
	 * @param string $slug Slug.
	 * @return string
	 */
	public static function url( $kind, $slug ) {
		$tec    = function_exists( 'tribe_get_option' );
		$single = $tec ? (string) tribe_get_option( 'singleEventSlug', 'event' ) : (string) Settings::get( 'single_slug', 'event' );
		$events = $tec ? (string) tribe_get_option( 'eventsSlug', 'events' ) : (string) Settings::get( 'events_slug', 'events' );
		$path   = 'category' === $kind ? $events . '/category/' . $slug : $single . '/' . $slug;
		return home_url( user_trailingslashit( '/' . $path ) );
	}

	/**
	 * ID of an event's copy (mapping table, else marker), 0 when none.
	 *
	 * @param int $old_id TEC event.
	 * @return int
	 */
	private static function event_copy( $old_id ) {
		global $wpdb;
		$id = Map::new_id( 'event', $old_id );
		if ( $id ) {
			return $id;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- marker lookup.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s WHERE p.post_type = %s LIMIT 1", Copier::MARKER, (string) (int) $old_id, Ids::eventful( 'EVENT' ) ) );
	}

	/**
	 * ID of a category's copy, 0 when none.
	 *
	 * @param int $old_id TEC category.
	 * @return int
	 */
	private static function category_copy( $old_id ) {
		global $wpdb;
		$id = Map::new_id( 'category', $old_id );
		if ( $id ) {
			return $id;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- marker lookup.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT tm.term_id FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id AND tt.taxonomy = %s WHERE tm.meta_key = %s AND tm.meta_value = %s LIMIT 1", Ids::eventful( 'CATEGORY' ), Copier::MARKER, (string) (int) $old_id ) );
	}

	/**
	 * Any Eventful event using a slug (other than $exclude).
	 *
	 * @param string $slug    Slug.
	 * @param int    $exclude ID.
	 * @return int
	 */
	private static function first_holder( $slug, $exclude ) {
		global $wpdb;
		$free = "'" . implode( "','", self::FREE_STATUSES ) . "'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed status list.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND ID <> %d AND post_status NOT IN ({$free}) ORDER BY ID ASC LIMIT 1", Ids::eventful( 'EVENT' ), $slug, (int) $exclude ) );
	}

	/**
	 * ID, title and status of an Eventful event.
	 *
	 * @param int $id Post.
	 * @return array{id:int,title:string,status:string}
	 */
	private static function post_info( $id ) {
		$post = $id ? get_post( $id ) : null;
		return array(
			'id'     => (int) $id,
			'title'  => $post ? (string) $post->post_title : '',
			'status' => $post ? (string) $post->post_status : '',
		);
	}
}
