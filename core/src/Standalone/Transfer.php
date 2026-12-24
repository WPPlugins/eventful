<?php
/**
 * Export and import of Eventful's own calendar records (Tools screen, D-62):
 * events, venues, organizers, event categories and tags, as one JSON
 * section (`records`) that travels with layouts and settings in the Tools
 * export file.
 *
 * What a record carries:
 * - posts: title, content, excerpt, address (slug), status, author (by login),
 *   dates, order (sticky in month view), comment and ping status, password,
 *   every post meta value, the featured image (by its file in Uploads), and
 *   for events their category and tag ids and their comments;
 * - terms: name, address (slug), description, parent and term meta.
 *
 * Every id in a file is the source site's. The import keeps a map from those
 * ids to this site's (`$maps`), and rewrites through it: an event's venue and
 * organizers, its categories and tags, a category's parent, a comment's
 * parent. The caller uses the same maps for the ids inside layouts and the
 * Replace Layout setting (remap_layout_options()).
 *
 * Matching: an item whose address (slug) already exists here is the same item.
 * It is skipped (default) or updated from the file ("update"); either way the
 * file's references to it lead to it. Nothing here deletes anything.
 *
 * Only in Standalone mode: The Events Calendar's events are its own data, and
 * Eventful never writes them (D-03).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Transfer {

	/** Version of the `records` section. */
	const FORMAT = 1;

	/** Kinds in the order they are imported (what others point to, first). */
	const KINDS = array( 'categories', 'tags', 'venues', 'organizers', 'events' );

	/** Post statuses that are exported (not trash, auto-draft or revisions). */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Meta that describes the editing session or the source site, not the
	 * item: never exported. `_thumbnail_id` travels as `thumbnail` instead.
	 */
	const SKIP_META = array( '_edit_lock', '_edit_last', '_encloseme', '_pingme', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_thumbnail_id', Migration\Copier::MARKER );

	/** At most this many problems are listed in a report. */
	const MAX_PROBLEMS = 50;

	/**
	 * Report of the running import.
	 *
	 * @var array
	 */
	private static $report = array();

	/* ── What there is ─────────────────────────────────────────────────── */

	/**
	 * Whether events, venues, organizers and categories can be exported and
	 * imported here.
	 *
	 * @return bool
	 */
	public static function available() {
		return Mode::standalone_owns_data() && post_type_exists( Ids::eventful( 'EVENT' ) ) && taxonomy_exists( Ids::eventful( 'CATEGORY' ) );
	}

	/**
	 * Post type of a post kind.
	 *
	 * @param string $kind events|venues|organizers.
	 * @return string
	 */
	public static function post_type( $kind ) {
		$map = array( 'events' => 'EVENT', 'venues' => 'VENUE', 'organizers' => 'ORGANIZER' );
		return Ids::eventful( $map[ $kind ] );
	}

	/**
	 * Taxonomy of a term kind.
	 *
	 * @param string $kind categories|tags.
	 * @return string
	 */
	public static function taxonomy( $kind ) {
		return Ids::eventful( 'categories' === $kind ? 'CATEGORY' : 'TAG' );
	}

	/**
	 * How many of each kind this site has (what an export of it would hold).
	 *
	 * @return array kind => count.
	 */
	public static function counts() {
		$out = array_fill_keys( self::KINDS, 0 );
		if ( ! self::available() ) {
			return $out;
		}
		foreach ( array( 'events', 'venues', 'organizers' ) as $kind ) {
			$counts = (array) wp_count_posts( self::post_type( $kind ) );
			foreach ( self::STATUSES as $s ) {
				$out[ $kind ] += isset( $counts[ $s ] ) ? (int) $counts[ $s ] : 0;
			}
		}
		foreach ( array( 'categories', 'tags' ) as $kind ) {
			$n            = wp_count_terms( array( 'taxonomy' => self::taxonomy( $kind ), 'hide_empty' => false ) );
			$out[ $kind ] = is_wp_error( $n ) ? 0 : (int) $n;
		}
		return $out;
	}

	/* ── Export ────────────────────────────────────────────────────────── */

	/**
	 * The `records` section for the chosen kinds. Events bring the venues,
	 * organizers, categories (with their parents) and tags they use, so a file
	 * of events alone imports complete.
	 *
	 * @param string[] $kinds Kinds to export.
	 * @return array
	 */
	public static function export( array $kinds ) {
		$kinds = array_values( array_intersect( self::KINDS, $kinds ) );
		$out   = array( 'format' => self::FORMAT );
		if ( ! $kinds || ! self::available() ) {
			return $out;
		}

		$ids = array_fill_keys( self::KINDS, array() );
		foreach ( array( 'events', 'venues', 'organizers' ) as $kind ) {
			if ( in_array( $kind, $kinds, true ) ) {
				$ids[ $kind ] = self::post_ids( $kind );
			}
		}
		foreach ( array( 'categories', 'tags' ) as $kind ) {
			if ( in_array( $kind, $kinds, true ) ) {
				$ids[ $kind ] = array_map( 'intval', (array) get_terms( array( 'taxonomy' => self::taxonomy( $kind ), 'hide_empty' => false, 'fields' => 'ids' ) ) );
			}
		}

		$events = array();
		foreach ( $ids['events'] as $id ) {
			$item     = self::export_post( 'events', $id );
			$events[] = $item;
			// What the event points to comes along.
			foreach ( $item['meta'] as $key => $values ) {
				if ( Ids::eventful( 'META_VENUE_ID' ) === $key ) {
					$ids['venues'] = array_merge( $ids['venues'], array_map( 'intval', $values ) );
				} elseif ( Ids::eventful( 'META_ORGANIZER_ID' ) === $key ) {
					$ids['organizers'] = array_merge( $ids['organizers'], array_map( 'intval', $values ) );
				}
			}
			$ids['categories'] = array_merge( $ids['categories'], $item['categories'] );
			$ids['tags']       = array_merge( $ids['tags'], $item['tags'] );
		}
		// A category's parents come along with it.
		$ids['categories'] = self::with_ancestors( $ids['categories'] );

		foreach ( array( 'categories', 'tags' ) as $kind ) {
			$out[ $kind ] = array();
			foreach ( array_unique( array_filter( $ids[ $kind ] ) ) as $id ) {
				$term = self::export_term( $kind, (int) $id );
				if ( $term ) {
					$out[ $kind ][] = $term;
				}
			}
		}
		foreach ( array( 'venues', 'organizers' ) as $kind ) {
			$out[ $kind ] = array();
			foreach ( array_unique( array_filter( $ids[ $kind ] ) ) as $id ) {
				$post = get_post( (int) $id );
				if ( $post && self::post_type( $kind ) === $post->post_type && in_array( $post->post_status, self::STATUSES, true ) ) {
					$out[ $kind ][] = self::export_post( $kind, (int) $id );
				}
			}
		}
		$out['events'] = $events;

		// Empty kinds are left out, so the file says what it holds.
		return array_filter(
			$out,
			static function ( $v ) {
				return ! is_array( $v ) || $v;
			}
		);
	}

	/**
	 * IDs of every exportable post of a kind.
	 *
	 * @param string $kind Kind.
	 * @return int[]
	 */
	private static function post_ids( $kind ) {
		global $wpdb;
		// Straight from the table: the calendar's own query filters (upcoming
		// only, dates required, …) must not decide what a backup holds.
		$in = implode( ',', array_fill( 0, count( self::STATUSES ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$in}) ORDER BY ID ASC", array_merge( array( self::post_type( $kind ) ), self::STATUSES ) ) ) );
	}

	/**
	 * Category ids plus all their ancestors.
	 *
	 * @param int[] $ids Term ids.
	 * @return int[]
	 */
	private static function with_ancestors( array $ids ) {
		$out = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$out[] = $id;
			foreach ( get_ancestors( $id, self::taxonomy( 'categories' ), 'taxonomy' ) as $a ) {
				$out[] = (int) $a;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * One term as exported.
	 *
	 * @param string $kind categories|tags.
	 * @param int    $id   Term id.
	 * @return array|null
	 */
	private static function export_term( $kind, $id ) {
		$t = get_term( $id, self::taxonomy( $kind ) );
		if ( ! $t || is_wp_error( $t ) ) {
			return null;
		}
		$meta = array();
		foreach ( (array) get_term_meta( $id ) as $key => $values ) {
			$meta[ $key ] = array_map( 'maybe_unserialize', (array) $values );
		}
		return array(
			'id'          => (int) $t->term_id,
			'name'        => $t->name,
			'slug'        => $t->slug,
			'description' => $t->description,
			'parent'      => (int) $t->parent,
			'meta'        => (object) $meta,
		);
	}

	/**
	 * One post as exported.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Post id.
	 * @return array
	 */
	private static function export_post( $kind, $id ) {
		$p      = get_post( $id );
		$author = $p->post_author ? get_userdata( (int) $p->post_author ) : false;
		$meta   = array();
		foreach ( (array) get_post_meta( $id ) as $key => $values ) {
			if ( in_array( $key, self::SKIP_META, true ) ) {
				continue;
			}
			$meta[ $key ] = array_map( 'maybe_unserialize', (array) $values );
		}
		$item = array(
			'id'             => (int) $p->ID,
			'title'          => $p->post_title,
			'slug'           => $p->post_name,
			'status'         => $p->post_status,
			'content'        => $p->post_content,
			'excerpt'        => $p->post_excerpt,
			'author'         => $author ? $author->user_login : '',
			'date'           => $p->post_date,
			'date_gmt'       => $p->post_date_gmt,
			'menu_order'     => (int) $p->menu_order,
			'comment_status' => $p->comment_status,
			'ping_status'    => $p->ping_status,
			'password'       => $p->post_password,
			'meta'           => $meta,
			'thumbnail'      => self::export_thumbnail( $id ),
		);
		if ( 'events' === $kind ) {
			foreach ( array( 'categories', 'tags' ) as $tk ) {
				$terms       = wp_get_object_terms( $id, self::taxonomy( $tk ), array( 'fields' => 'ids' ) );
				$item[ $tk ] = is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
			}
			$item['comments'] = self::export_comments( $id );
		}
		return $item;
	}

	/**
	 * The featured image, as what identifies it on any site: its file in
	 * Uploads and its address.
	 *
	 * @param int $id Post id.
	 * @return array|null
	 */
	private static function export_thumbnail( $id ) {
		$att = (int) get_post_thumbnail_id( $id );
		if ( ! $att || ! get_post( $att ) ) {
			return null;
		}
		return array(
			'id'    => $att,
			'file'  => (string) get_post_meta( $att, '_wp_attached_file', true ),
			'url'   => (string) wp_get_attachment_url( $att ),
			'title' => get_the_title( $att ),
			'alt'   => (string) get_post_meta( $att, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * An event's comments (approved and waiting), oldest first.
	 *
	 * @param int $id Post id.
	 * @return array
	 */
	private static function export_comments( $id ) {
		$out = array();
		foreach ( get_comments( array( 'post_id' => $id, 'status' => 'all', 'orderby' => 'comment_ID', 'order' => 'ASC' ) ) as $c ) {
			if ( ! in_array( (string) $c->comment_approved, array( '0', '1' ), true ) ) {
				continue;
			}
			$meta = array();
			foreach ( (array) get_comment_meta( $c->comment_ID ) as $key => $values ) {
				$meta[ $key ] = array_map( 'maybe_unserialize', (array) $values );
			}
			$out[] = array(
				'id'           => (int) $c->comment_ID,
				'parent'       => (int) $c->comment_parent,
				'author'       => $c->comment_author,
				'author_email' => $c->comment_author_email,
				'author_url'   => $c->comment_author_url,
				'date'         => $c->comment_date,
				'date_gmt'     => $c->comment_date_gmt,
				'content'      => $c->comment_content,
				'approved'     => (string) $c->comment_approved,
				'type'         => $c->comment_type,
				'meta'         => (object) $meta,
			);
		}
		return $out;
	}

	/* ── Import ────────────────────────────────────────────────────────── */

	/**
	 * What a `records` section holds, by kind.
	 *
	 * @param mixed $records The section.
	 * @return array kind => count.
	 */
	public static function contents( $records ) {
		$out = array();
		foreach ( self::KINDS as $kind ) {
			if ( is_array( $records ) && ! empty( $records[ $kind ] ) && is_array( $records[ $kind ] ) ) {
				$out[ $kind ] = count( $records[ $kind ] );
			}
		}
		return $out;
	}

	/**
	 * Import the chosen kinds of a `records` section. Importing events also
	 * imports the venues, organizers, categories and tags in the file that
	 * they use (whatever else was chosen), so their links hold.
	 *
	 * @param array    $records The section.
	 * @param string[] $kinds   Kinds chosen.
	 * @param array    $opts    `existing` => skip|update; `images` => bool
	 *                          (download a featured image that is not on this
	 *                          site from its address).
	 * @return array { report: kind => {created, updated, skipped, failed},
	 *                 problems: string[], maps: kind => [old id => new id] }
	 */
	public static function import( array $records, array $kinds, array $opts = array() ) {
		$update = isset( $opts['existing'] ) && 'update' === $opts['existing'];
		$images = ! empty( $opts['images'] );
		$kinds  = array_values( array_intersect( self::KINDS, $kinds ) );
		$maps   = array_fill_keys( self::KINDS, array() );

		self::$report = array( 'report' => array(), 'problems' => array() );
		if ( ! self::available() ) {
			self::problem( __( 'Events, venues, organizers and categories can only be imported while Eventful manages your events (Standalone mode).', 'eventful' ) );
			return self::$report + array( 'maps' => $maps );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled.
		}
		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );

		// What the chosen events use, by kind (old ids).
		$needed = array_fill_keys( self::KINDS, null );
		if ( in_array( 'events', $kinds, true ) ) {
			$needed = self::needed_by_events( self::items( $records, 'events' ), self::items( $records, 'categories' ) );
		}

		foreach ( self::KINDS as $kind ) {
			$chosen = in_array( $kind, $kinds, true );
			$items  = self::items( $records, $kind );
			if ( ! $chosen ) {
				// Only what the events use.
				$items = null === $needed[ $kind ] ? array() : array_values(
					array_filter(
						$items,
						static function ( $i ) use ( $needed, $kind ) {
							return isset( $i['id'] ) && in_array( (int) $i['id'], $needed[ $kind ], true );
						}
					)
				);
			}
			if ( ! $items ) {
				continue;
			}
			self::$report['report'][ $kind ] = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0 );
			if ( in_array( $kind, array( 'categories', 'tags' ), true ) ) {
				$maps[ $kind ] = self::import_terms( $kind, $items, $update );
			} else {
				foreach ( $items as $item ) {
					$new = self::import_post( $kind, $item, $update, $images, $maps );
					if ( $new && isset( $item['id'] ) ) {
						$maps[ $kind ][ (int) $item['id'] ] = $new;
					}
				}
			}
		}

		wp_defer_term_counting( false );
		wp_defer_comment_counting( false );
		if ( ! empty( self::$report['report']['categories'] ) ) {
			clean_taxonomy_cache( self::taxonomy( 'categories' ) );
		}

		return self::$report + array( 'maps' => $maps );
	}

	/**
	 * The well-formed items of a kind in a section.
	 *
	 * @param array  $records Section.
	 * @param string $kind    Kind.
	 * @return array[]
	 */
	private static function items( array $records, $kind ) {
		if ( empty( $records[ $kind ] ) || ! is_array( $records[ $kind ] ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$records[ $kind ],
				static function ( $i ) {
					return is_array( $i ) && isset( $i['id'] );
				}
			)
		);
	}

	/**
	 * Old ids, by kind, that the given events point to (categories with the
	 * parents the file lists for them).
	 *
	 * @param array[] $events Events.
	 * @return array
	 */
	private static function needed_by_events( array $events, array $categories = array() ) {
		$out = array( 'categories' => array(), 'tags' => array(), 'venues' => array(), 'organizers' => array(), 'events' => null );
		foreach ( $events as $e ) {
			$meta = isset( $e['meta'] ) && is_array( $e['meta'] ) ? $e['meta'] : array();
			foreach ( array( 'META_VENUE_ID' => 'venues', 'META_ORGANIZER_ID' => 'organizers' ) as $name => $kind ) {
				$key = Ids::eventful( $name );
				if ( isset( $meta[ $key ] ) ) {
					$out[ $kind ] = array_merge( $out[ $kind ], array_map( 'intval', (array) $meta[ $key ] ) );
				}
			}
			foreach ( array( 'categories', 'tags' ) as $kind ) {
				if ( isset( $e[ $kind ] ) ) {
					$out[ $kind ] = array_merge( $out[ $kind ], array_map( 'intval', (array) $e[ $kind ] ) );
				}
			}
		}
		// A category's parents (as the file has them) come along, or an update
		// would take the category out of its parent.
		$parents = array();
		foreach ( $categories as $c ) {
			$parents[ (int) $c['id'] ] = isset( $c['parent'] ) ? (int) $c['parent'] : 0;
		}
		$todo = $out['categories'];
		while ( $todo ) {
			$id = (int) array_pop( $todo );
			$p  = isset( $parents[ $id ] ) ? $parents[ $id ] : 0;
			if ( $p && ! in_array( $p, $out['categories'], true ) ) {
				$out['categories'][] = $p;
				$todo[]              = $p;
			}
		}
		foreach ( array( 'categories', 'tags', 'venues', 'organizers' ) as $kind ) {
			$out[ $kind ] = array_values( array_unique( $out[ $kind ] ) );
		}
		return $out;
	}

	/**
	 * Import terms of one taxonomy, parents before children.
	 *
	 * @param string  $kind   categories|tags.
	 * @param array[] $items  Terms.
	 * @param bool    $update Update existing ones.
	 * @return array old id => new id.
	 */
	private static function import_terms( $kind, array $items, $update ) {
		$tax  = self::taxonomy( $kind );
		$map  = array();
		$byid = array();
		foreach ( $items as $t ) {
			$byid[ (int) $t['id'] ] = $t;
		}
		// Parents first: a term whose parent is in the file waits for it.
		$order = array();
		$visit = static function ( $id, $depth ) use ( &$visit, &$order, $byid ) {
			if ( isset( $order[ $id ] ) || $depth > 20 ) {
				return;
			}
			$parent = isset( $byid[ $id ]['parent'] ) ? (int) $byid[ $id ]['parent'] : 0;
			if ( $parent && isset( $byid[ $parent ] ) ) {
				$visit( $parent, $depth + 1 );
			}
			$order[ $id ] = true;
		};
		foreach ( array_keys( $byid ) as $id ) {
			$visit( $id, 0 );
		}

		foreach ( array_keys( $order ) as $old ) {
			$t    = $byid[ $old ];
			$name = isset( $t['name'] ) ? trim( (string) $t['name'] ) : '';
			$slug = sanitize_title( isset( $t['slug'] ) && '' !== (string) $t['slug'] ? (string) $t['slug'] : $name );
			if ( '' === $name ) {
				self::count( $kind, 'failed' );
				/* translators: %d: term id in the file. */
				self::problem( sprintf( __( 'A term without a name was skipped (#%d).', 'eventful' ), $old ) );
				continue;
			}
			$args = array( 'slug' => $slug, 'description' => isset( $t['description'] ) ? (string) $t['description'] : '' );
			if ( 'categories' === $kind ) {
				$from = isset( $t['parent'] ) ? (int) $t['parent'] : 0;
				// A parent the file names but this import did not bring keeps
				// the term where it is (an update) or at the top (a new one).
				if ( ! $from ) {
					$args['parent'] = 0;
				} elseif ( isset( $map[ $from ] ) ) {
					$args['parent'] = $map[ $from ];
				}
			}
			$have = '' !== $slug ? get_term_by( 'slug', $slug, $tax ) : false;
			if ( $have ) {
				$map[ $old ] = (int) $have->term_id;
				if ( ! $update ) {
					self::count( $kind, 'skipped' );
					continue;
				}
				$r = wp_update_term( (int) $have->term_id, $tax, wp_slash( array( 'name' => $name ) + $args ) );
				if ( is_wp_error( $r ) ) {
					self::count( $kind, 'failed' );
					self::problem( sprintf( '%1$s: %2$s', $name, $r->get_error_message() ) );
					continue;
				}
				self::count( $kind, 'updated' );
			} else {
				$r = wp_insert_term( wp_slash( $name ), $tax, wp_slash( $args ) );
				if ( is_wp_error( $r ) ) {
					// The same name under the same parent: that term is this one.
					$same = $r->get_error_data( 'term_exists' );
					if ( $same ) {
						$map[ $old ] = (int) $same;
						self::count( $kind, 'skipped' );
						continue;
					}
					self::count( $kind, 'failed' );
					self::problem( sprintf( '%1$s: %2$s', $name, $r->get_error_message() ) );
					continue;
				}
				$map[ $old ] = (int) $r['term_id'];
				self::count( $kind, 'created' );
			}
			if ( ! empty( $t['meta'] ) && is_array( $t['meta'] ) ) {
				foreach ( $t['meta'] as $key => $values ) {
					if ( ! self::valid_key( $key ) ) {
						continue;
					}
					delete_term_meta( $map[ $old ], $key );
					foreach ( (array) $values as $v ) {
						add_term_meta( $map[ $old ], $key, wp_slash( $v ) );
					}
				}
			}
		}
		return $map;
	}

	/**
	 * Import one event, venue or organizer.
	 *
	 * @param string $kind   Kind.
	 * @param array  $item   Item.
	 * @param bool   $update Update an existing one.
	 * @param bool   $images Download a missing featured image.
	 * @param array  $maps   Maps so far (venues, organizers, terms).
	 * @return int This site's id (0 when it failed).
	 */
	private static function import_post( $kind, array $item, $update, $images, array $maps ) {
		$type  = self::post_type( $kind );
		$title = isset( $item['title'] ) ? (string) $item['title'] : '';
		$slug  = isset( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : '';
		$label = '' !== $title ? $title : sprintf( '#%d', (int) $item['id'] );

		$have = self::find_post( $type, $slug, $title, isset( $item['date'] ) ? (string) $item['date'] : '' );
		if ( $have && ! $update ) {
			self::count( $kind, 'skipped' );
			return $have;
		}

		$status = isset( $item['status'] ) && in_array( $item['status'], self::STATUSES, true ) ? $item['status'] : 'draft';
		$author = 0;
		if ( ! empty( $item['author'] ) ) {
			$user   = get_user_by( 'login', (string) $item['author'] );
			$author = $user ? (int) $user->ID : 0;
		}
		$post = array(
			'post_type'      => $type,
			'post_title'     => $title,
			'post_name'      => $slug,
			'post_status'    => $status,
			'post_content'   => isset( $item['content'] ) ? (string) $item['content'] : '',
			'post_excerpt'   => isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '',
			'post_author'    => $author ? $author : get_current_user_id(),
			'menu_order'     => isset( $item['menu_order'] ) ? (int) $item['menu_order'] : 0,
			'comment_status' => isset( $item['comment_status'] ) && 'open' === $item['comment_status'] ? 'open' : 'closed',
			'ping_status'    => isset( $item['ping_status'] ) && 'open' === $item['ping_status'] ? 'open' : 'closed',
			'post_password'  => isset( $item['password'] ) ? (string) $item['password'] : '',
		);
		foreach ( array( 'date' => 'post_date', 'date_gmt' => 'post_date_gmt' ) as $from => $to ) {
			if ( ! empty( $item[ $from ] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $item[ $from ] ) ) {
				$post[ $to ] = (string) $item[ $from ];
			}
		}
		if ( $have ) {
			$post['ID'] = $have;
			$id         = wp_update_post( wp_slash( $post ), true );
		} else {
			$id = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			self::count( $kind, 'failed' );
			self::problem( sprintf( '%1$s: %2$s', $label, is_wp_error( $id ) ? $id->get_error_message() : __( 'It could not be saved.', 'eventful' ) ) );
			return 0;
		}
		$id = (int) $id;

		// Meta: the file's values replace this post's (on an update, all of them).
		if ( $have ) {
			foreach ( array_keys( (array) get_post_meta( $id ) ) as $key ) {
				if ( ! in_array( $key, array( '_edit_lock', '_edit_last', '_thumbnail_id', '_wp_old_slug' ), true ) ) {
					delete_post_meta( $id, $key );
				}
			}
		}
		$refs = array(
			Ids::eventful( 'META_VENUE_ID' )     => 'venues',
			Ids::eventful( 'META_ORGANIZER_ID' ) => 'organizers',
		);
		foreach ( isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : array() as $key => $values ) {
			if ( ! self::valid_key( $key ) || in_array( $key, self::SKIP_META, true ) ) {
				continue;
			}
			delete_post_meta( $id, $key );
			foreach ( (array) $values as $v ) {
				if ( 'events' === $kind && isset( $refs[ $key ] ) ) {
					$old = (int) $v;
					if ( ! $old ) {
						continue;
					}
					if ( empty( $maps[ $refs[ $key ] ][ $old ] ) ) {
						self::problem(
							sprintf(
								/* translators: 1: event title, 2: "venue" or "organizer". */
								__( '%1$s: its %2$s is not in the file, so the link was left out.', 'eventful' ),
								$label,
								'venues' === $refs[ $key ] ? __( 'venue', 'eventful' ) : __( 'organizer', 'eventful' )
							)
						);
						continue;
					}
					$v = (string) $maps[ $refs[ $key ] ][ $old ];
				}
				add_post_meta( $id, $key, wp_slash( $v ) );
			}
		}

		if ( 'events' === $kind ) {
			foreach ( array( 'categories', 'tags' ) as $tk ) {
				$new = array();
				foreach ( isset( $item[ $tk ] ) ? (array) $item[ $tk ] : array() as $old ) {
					if ( ! empty( $maps[ $tk ][ (int) $old ] ) ) {
						$new[] = (int) $maps[ $tk ][ (int) $old ];
					}
				}
				wp_set_object_terms( $id, $new, self::taxonomy( $tk ) );
			}
			// Comments only on a new event: an existing one keeps its own.
			if ( ! $have && ! empty( $item['comments'] ) && is_array( $item['comments'] ) ) {
				self::import_comments( $id, $item['comments'] );
			}
		}

		self::import_thumbnail( $id, isset( $item['thumbnail'] ) ? $item['thumbnail'] : null, $images, $label );
		clean_post_cache( $id );
		self::count( $kind, $have ? 'updated' : 'created' );
		return $id;
	}

	/**
	 * The post here that is the file's item: same address; for a draft that
	 * has none yet, same title and date.
	 *
	 * @param string $type  Post type.
	 * @param string $slug  Slug.
	 * @param string $title Title.
	 * @param string $date  Post date.
	 * @return int
	 */
	private static function find_post( $type, $slug, $title, $date ) {
		global $wpdb;
		if ( '' !== $slug ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact lookup by address.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY ID ASC LIMIT 1", $type, $slug ) );
		}
		if ( '' === $title || '' === $date ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact lookup.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = '' AND post_title = %s AND post_date = %s AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY ID ASC LIMIT 1", $type, $title, $date ) );
	}

	/**
	 * Set the featured image: the same file in this site's Media Library, or
	 * (when allowed) a copy downloaded from its address.
	 *
	 * @param int        $id     Post id.
	 * @param array|null $thumb  Exported image.
	 * @param bool       $images Download when missing.
	 * @param string     $label  Item name, for the report.
	 * @return void
	 */
	private static function import_thumbnail( $id, $thumb, $images, $label ) {
		if ( ! is_array( $thumb ) || ( empty( $thumb['file'] ) && empty( $thumb['url'] ) ) ) {
			return;
		}
		$att = 0;
		if ( ! empty( $thumb['file'] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- exact lookup by file.
			$att = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' AND m.meta_value = %s WHERE p.post_type = 'attachment' ORDER BY p.ID ASC LIMIT 1", (string) $thumb['file'] ) );
		}
		// The download goes through download_url(), whose safe request refuses
		// local and private addresses.
		if ( ! $att && $images && ! empty( $thumb['url'] ) && in_array( wp_parse_url( (string) $thumb['url'], PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$got = media_sideload_image( (string) $thumb['url'], $id, isset( $thumb['title'] ) ? (string) $thumb['title'] : null, 'id' );
			if ( ! is_wp_error( $got ) ) {
				$att = (int) $got;
				if ( ! empty( $thumb['alt'] ) ) {
					update_post_meta( $att, '_wp_attachment_image_alt', wp_slash( (string) $thumb['alt'] ) );
				}
			}
		}
		if ( $att ) {
			set_post_thumbnail( $id, $att );
			return;
		}
		self::problem(
			sprintf(
				/* translators: 1: item name, 2: image file. */
				__( '%1$s: its featured image (%2$s) is not in this site\'s Media Library.', 'eventful' ),
				$label,
				! empty( $thumb['file'] ) ? (string) $thumb['file'] : (string) $thumb['url']
			)
		);
	}

	/**
	 * Import an event's comments, replies under their parents.
	 *
	 * @param int     $post_id  New event.
	 * @param array[] $comments Exported comments, oldest first.
	 * @return void
	 */
	private static function import_comments( $post_id, array $comments ) {
		$map = array();
		foreach ( $comments as $c ) {
			if ( ! is_array( $c ) || ! isset( $c['content'] ) ) {
				continue;
			}
			$parent = ! empty( $c['parent'] ) && isset( $map[ (int) $c['parent'] ] ) ? $map[ (int) $c['parent'] ] : 0;
			$data   = array(
				'comment_post_ID'      => $post_id,
				'comment_parent'       => $parent,
				'comment_author'       => isset( $c['author'] ) ? (string) $c['author'] : '',
				'comment_author_email' => isset( $c['author_email'] ) ? sanitize_email( (string) $c['author_email'] ) : '',
				'comment_author_url'   => isset( $c['author_url'] ) ? esc_url_raw( (string) $c['author_url'] ) : '',
				'comment_content'      => (string) $c['content'],
				'comment_approved'     => isset( $c['approved'] ) && '1' === (string) $c['approved'] ? 1 : 0,
				'comment_type'         => isset( $c['type'] ) ? sanitize_key( (string) $c['type'] ) : 'comment',
			);
			foreach ( array( 'date' => 'comment_date', 'date_gmt' => 'comment_date_gmt' ) as $from => $to ) {
				if ( ! empty( $c[ $from ] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $c[ $from ] ) ) {
					$data[ $to ] = (string) $c[ $from ];
				}
			}
			$new = wp_insert_comment( wp_slash( $data ) );
			if ( ! $new ) {
				continue;
			}
			if ( isset( $c['id'] ) ) {
				$map[ (int) $c['id'] ] = (int) $new;
			}
			foreach ( ! empty( $c['meta'] ) && is_array( $c['meta'] ) ? $c['meta'] : array() as $key => $values ) {
				if ( self::valid_key( $key ) ) {
					foreach ( (array) $values as $v ) {
						add_comment_meta( $new, $key, wp_slash( $v ) );
					}
				}
			}
		}
	}

	/* ── Ids inside layouts and settings ───────────────────────────────── */

	/**
	 * Which layout (and Replace Layout) settings hold ids, and of what.
	 *
	 * @return array setting key => kind (events, categories, tags, venues,
	 *               organizers, layouts).
	 */
	public static function id_keys() {
		return array(
			'eventful_include_only_posts' => 'events',
			'eventful_exclude_posts'      => 'events',
			'eventful_select_categories'  => 'categories',
			'eventful_select_tags'        => 'tags',
			'eventful_select_venue'       => 'venues',
			'eventful_select_organizer'   => 'organizers',
			'which_shortcode'             => 'layouts',
		);
	}

	/**
	 * Rewrite the ids inside a layout's or the Replace Layout settings through
	 * the import maps. An id the maps do not know is left as it is (on a
	 * restore to the same site it is still right).
	 *
	 * @param mixed $value Settings (any depth).
	 * @param array $maps  kind => [old id => new id].
	 * @return mixed
	 */
	public static function remap_ids( $value, array $maps ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$keys = self::id_keys();
		foreach ( $value as $k => $v ) {
			if ( is_string( $k ) && isset( $keys[ $k ] ) && ! empty( $maps[ $keys[ $k ] ] ) ) {
				$value[ $k ] = self::remap_list( $v, $maps[ $keys[ $k ] ] );
			} elseif ( is_array( $v ) ) {
				$value[ $k ] = self::remap_ids( $v, $maps );
			}
		}
		return $value;
	}

	/**
	 * Map one id, a list of ids, or a comma-separated string of ids.
	 *
	 * @param mixed $v   Value.
	 * @param array $map old => new.
	 * @return mixed
	 */
	private static function remap_list( $v, array $map ) {
		$one = static function ( $id ) use ( $map ) {
			$n = is_numeric( $id ) ? (int) $id : 0;
			return $n && isset( $map[ $n ] ) ? ( is_int( $id ) ? (int) $map[ $n ] : (string) $map[ $n ] ) : $id;
		};
		if ( is_array( $v ) ) {
			return array_map( $one, $v );
		}
		if ( is_string( $v ) && false !== strpos( $v, ',' ) ) {
			return implode( ',', array_map( $one, array_map( 'trim', explode( ',', $v ) ) ) );
		}
		return $one( $v );
	}

	/* ── Helpers ───────────────────────────────────────────────────────── */

	/**
	 * Whether a value holds an object anywhere (a file's serialized layout
	 * settings must not bring any).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function has_object( $value ) {
		if ( is_object( $value ) ) {
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $v ) {
				if ( self::has_object( $v ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether a meta key from a file is a plain key.
	 *
	 * @param mixed $key Key.
	 * @return bool
	 */
	private static function valid_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9_\-:.]{1,191}$/', $key );
	}

	/**
	 * Count an outcome.
	 *
	 * @param string $kind Kind.
	 * @param string $what created|updated|skipped|failed.
	 * @return void
	 */
	private static function count( $kind, $what ) {
		++self::$report['report'][ $kind ][ $what ];
	}

	/**
	 * Note a problem for the report.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private static function problem( $text ) {
		if ( count( self::$report['problems'] ) < self::MAX_PROBLEMS ) {
			self::$report['problems'][] = $text;
		}
	}
}
