<?php
/**
 * Admin REST API for the React screens: events, venues, organizers, event
 * categories and tags (`eventful/v1/admin/...`). Registered only while
 * Eventful owns the calendar data (Standalone). Every route checks the post
 * type's or taxonomy's own capabilities, so roles set up for The Events
 * Calendar keep working (Capabilities).
 *
 * Fields are read and written through Standalone\Records, the same code the
 * block editor panel and the classic meta boxes use.
 *
 * @package Eventful
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin\Rest;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Admin\Editor;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Records;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Records_Rest {

	const NS = 'eventful/v1';

	/** Statuses the lists show under "All". */
	const LISTED = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Bulk actions. */
	const BULK = array( 'trash', 'restore', 'delete', 'publish', 'draft' );

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'details_field' ) );
	}

	/**
	 * Post type of a list kind.
	 *
	 * @param string $kind event|venue|organizer.
	 * @return string
	 */
	private static function type( $kind ) {
		return 'event' === $kind ? Ids::eventful( 'EVENT' ) : Records::post_type( $kind );
	}

	/**
	 * A capability of a post type (edit_posts, delete_posts, publish_posts…).
	 *
	 * @param string $kind event|venue|organizer.
	 * @param string $cap  Capability name in the post type's cap object.
	 * @return bool
	 */
	private static function can( $kind, $cap = 'edit_posts' ) {
		$obj = get_post_type_object( self::type( $kind ) );
		return $obj && current_user_can( $obj->cap->$cap );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public static function routes() {
		if ( ! Mode::standalone_owns_data() ) {
			return;
		}
		$id = '(?P<id>\d+)';
		foreach ( array( 'event' => 'events', 'venue' => 'venues', 'organizer' => 'organizers' ) as $kind => $path ) {
			$can = static function () use ( $kind ) {
				return self::can( $kind );
			};
			register_rest_route( self::NS, "/admin/{$path}", array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function ( $r ) use ( $kind ) {
						return self::list_items( $kind, $r );
					},
					'permission_callback' => $can,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function ( $r ) use ( $kind ) {
						return self::create( $kind, $r );
					},
					'permission_callback' => $can,
				),
			) );
			register_rest_route( self::NS, "/admin/{$path}/bulk", array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static function ( $r ) use ( $kind ) {
					return self::bulk( $kind, $r );
				},
				'permission_callback' => $can,
			) );
			register_rest_route( self::NS, "/admin/{$path}/{$id}", array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function ( $r ) use ( $kind ) {
						return self::get_item( $kind, (int) $r['id'] );
					},
					'permission_callback' => static function ( $r ) use ( $kind ) {
						return self::owns( $kind, (int) $r['id'] ) && current_user_can( 'edit_post', (int) $r['id'] );
					},
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => static function ( $r ) use ( $kind ) {
						return self::update( $kind, (int) $r['id'], $r );
					},
					'permission_callback' => static function ( $r ) use ( $kind ) {
						return self::owns( $kind, (int) $r['id'] ) && current_user_can( 'edit_post', (int) $r['id'] );
					},
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => static function ( $r ) use ( $kind ) {
						return self::delete( $kind, (int) $r['id'], ! empty( $r['force'] ) );
					},
					'permission_callback' => static function ( $r ) use ( $kind ) {
						return self::owns( $kind, (int) $r['id'] ) && current_user_can( 'delete_post', (int) $r['id'] );
					},
				),
			) );
		}
		register_rest_route( self::NS, "/admin/events/{$id}/duplicate", array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => static function ( $r ) {
				$new = Editor::duplicate_event( (int) $r['id'] );
				return is_wp_error( $new ) ? $new : array( 'id' => $new );
			},
			'permission_callback' => static function ( $r ) {
				return self::owns( 'event', (int) $r['id'] ) && current_user_can( 'edit_post', (int) $r['id'] ) && self::can( 'event' );
			},
		) );
		register_rest_route( self::NS, '/admin/lookups', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'lookups' ),
			'permission_callback' => static function () {
				return self::can( 'event' );
			},
		) );
		/**
		 * Term screens: REST path => taxonomy (Eventful Pro adds the venue and
		 * organizer categories).
		 *
		 * @param array $screens Screens.
		 */
		$screens = (array) apply_filters( 'eventful_standalone_term_screens', array( 'categories' => Ids::eventful( 'CATEGORY' ), 'tags' => Ids::eventful( 'TAG' ) ) );
		foreach ( $screens as $path => $tax ) {
			if ( ! taxonomy_exists( $tax ) || ! preg_match( '/^[a-z-]+$/', (string) $path ) ) {
				continue;
			}
			$cap = static function ( $what ) use ( $tax ) {
				return static function () use ( $tax, $what ) {
					$t = get_taxonomy( $tax );
					return $t && current_user_can( $t->cap->$what );
				};
			};
			register_rest_route( self::NS, "/admin/{$path}", array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function ( $r ) use ( $tax ) {
						return self::list_terms( $tax, $r );
					},
					'permission_callback' => $cap( 'assign_terms' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function ( $r ) use ( $tax ) {
						return self::save_term( $tax, 0, $r );
					},
					'permission_callback' => $cap( 'edit_terms' ),
				),
			) );
			register_rest_route( self::NS, "/admin/{$path}/{$id}", array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => static function ( $r ) use ( $tax ) {
						return self::save_term( $tax, (int) $r['id'], $r );
					},
					'permission_callback' => $cap( 'edit_terms' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => static function ( $r ) use ( $tax ) {
						return self::delete_term( $tax, (int) $r['id'] );
					},
					'permission_callback' => $cap( 'delete_terms' ),
				),
			) );
		}
	}

	/**
	 * Whether an ID is a post of the kind.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Post ID.
	 * @return bool
	 */
	private static function owns( $kind, $id ) {
		return $id > 0 && self::type( $kind ) === get_post_type( $id );
	}

	/* ── Lists ──────────────────────────────────────────────────────────── */

	/**
	 * GET /admin/{events|venues|organizers}.
	 *
	 * @param string           $kind Kind.
	 * @param \WP_REST_Request $r    Request.
	 * @return array
	 */
	public static function list_items( $kind, $r ) {
		$type     = self::type( $kind );
		$status   = sanitize_key( (string) $r->get_param( 'status' ) );
		$status   = in_array( $status, array_merge( self::LISTED, array( 'trash' ) ), true ) ? $status : 'all';
		$per_page = min( 100, max( 1, absint( $r->get_param( 'per_page' ) ? $r->get_param( 'per_page' ) : 20 ) ) );
		$page     = max( 1, absint( $r->get_param( 'page' ) ? $r->get_param( 'page' ) : 1 ) );
		$order    = 'asc' === strtolower( (string) $r->get_param( 'order' ) ) ? 'ASC' : 'DESC';
		$orderby  = sanitize_key( (string) $r->get_param( 'orderby' ) );
		$args     = array(
			'post_type'      => $type,
			'post_status'    => 'all' === $status ? self::LISTED : $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			's'              => sanitize_text_field( (string) $r->get_param( 'search' ) ),
			'no_found_rows'  => false,
			'orderby'        => 'title' === $orderby ? 'title' : 'date',
			'order'          => $order,
		);
		if ( 'event' === $kind ) {
			self::event_query( $args, $r, $orderby, $order );
		}
		$q     = new \WP_Query( $args );
		$items = array();
		$ids   = wp_list_pluck( $q->posts, 'ID' );
		$used  = 'event' === $kind ? array() : Records::event_counts( $kind, $ids );
		foreach ( $q->posts as $p ) {
			$items[] = 'event' === $kind ? self::event_row( $p ) : self::linked_row( $kind, $p, isset( $used[ $p->ID ] ) ? $used[ $p->ID ] : 0 );
		}
		$counts = (array) wp_count_posts( $type );
		$tabs   = array( 'all' => 0, 'trash' => isset( $counts['trash'] ) ? (int) $counts['trash'] : 0 );
		foreach ( self::LISTED as $s ) {
			$n            = isset( $counts[ $s ] ) ? (int) $counts[ $s ] : 0;
			$tabs[ $s ]   = $n;
			$tabs['all'] += $n;
		}
		return array(
			'items'  => $items,
			'total'  => (int) $q->found_posts,
			'pages'  => max( 1, (int) $q->max_num_pages ),
			'counts' => $tabs,
		);
	}

	/**
	 * Event list filters and order.
	 *
	 * @param array            $args    Query args (by reference).
	 * @param \WP_REST_Request $r       Request.
	 * @param string           $orderby Requested order.
	 * @param string           $order   ASC|DESC.
	 * @return void
	 */
	private static function event_query( array &$args, $r, $orderby, $order ) {
		$meta = array();
		$when = sanitize_key( (string) $r->get_param( 'when' ) );
		$now  = gmdate( 'Y-m-d H:i:s' );
		if ( 'upcoming' === $when ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_END_UTC' ), 'value' => $now, 'compare' => '>=', 'type' => 'DATETIME' );
		} elseif ( 'past' === $when ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_END_UTC' ), 'value' => $now, 'compare' => '<', 'type' => 'DATETIME' );
		}
		// A date range (Eventful Pro's admin calendar): events on any of these days.
		$day  = static function ( $d ) {
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ? (string) $d : '';
		};
		$from = $day( $r->get_param( 'from' ) );
		$to   = $day( $r->get_param( 'to' ) );
		if ( '' !== $from ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_END' ), 'value' => $from . ' 00:00:00', 'compare' => '>=', 'type' => 'DATETIME' );
		}
		if ( '' !== $to ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_START' ), 'value' => $to . ' 23:59:59', 'compare' => '<=', 'type' => 'DATETIME' );
		}
		$venue = absint( $r->get_param( 'venue' ) );
		if ( $venue ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_VENUE_ID' ), 'value' => (string) $venue );
		}
		$org = absint( $r->get_param( 'organizer' ) );
		if ( $org ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_ORGANIZER_ID' ), 'value' => (string) $org );
		}
		if ( $r->get_param( 'featured' ) ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_FEATURED' ), 'value' => '1' );
		}
		$tax = array();
		$cat = absint( $r->get_param( 'category' ) );
		if ( $cat ) {
			$tax[] = array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'term_id', 'terms' => $cat );
		}
		$tag = absint( $r->get_param( 'tag' ) );
		if ( $tag ) {
			$tax[] = array( 'taxonomy' => Ids::eventful( 'TAG' ), 'field' => 'term_id', 'terms' => $tag );
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- admin list filter.
		}
		if ( 'title' !== $orderby && 'date' !== $orderby ) {
			// Default: by start date; upcoming soonest first, everything else latest first.
			$meta['start'] = array( 'key' => Ids::eventful( 'META_START' ), 'type' => 'DATETIME', 'compare' => 'EXISTS' );
			$args['orderby'] = array( 'start' => '' === $orderby && 'upcoming' === $when ? 'ASC' : ( '' === $orderby ? 'DESC' : $order ) );
		}
		if ( $meta ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin list filter.
		}
	}

	/**
	 * One event row.
	 *
	 * @param \WP_Post $p Event.
	 * @return array
	 */
	private static function event_row( $p ) {
		$d     = Records::event_details( $p->ID );
		$venue = $d['venue_id'] ? get_post( $d['venue_id'] ) : null;
		$row   = array(
			'id'           => $p->ID,
			'title'        => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'status'       => $p->post_status,
			'when'         => self::schedule( $p->ID ),
			'start'        => $d['start_date'] . ' ' . $d['start_time'],
			'end'          => $d['end_date'] . ' ' . $d['end_time'],
			'all_day'      => (bool) $d['all_day'],
			'end_utc'      => (string) get_post_meta( $p->ID, Ids::eventful( 'META_END_UTC' ), true ),
			'venue'        => $venue ? array( 'id' => $venue->ID, 'title' => html_entity_decode( get_the_title( $venue ), ENT_QUOTES, 'UTF-8' ) ) : null,
			'categories'   => wp_get_object_terms( $p->ID, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'names' ) ),
			'featured'     => $d['featured'],
			'event_status' => $d['status'],
			'hidden'       => $d['hide_from_listings'],
			'sticky'       => $d['sticky'],
			'thumbnail'    => (string) get_the_post_thumbnail_url( $p->ID, 'thumbnail' ),
			'view_url'     => 'publish' === $p->post_status ? get_permalink( $p ) : get_preview_post_link( $p ),
			'content_url'  => (string) get_edit_post_link( $p->ID, 'raw' ),
			'badges'       => array(),
		);
		/**
		 * An event's row in the Events list. Eventful Pro adds `badges`
		 * (`[ key, label ]` pairs shown after the title).
		 *
		 * @param array    $row Row.
		 * @param \WP_Post $p   Event.
		 */
		return (array) apply_filters( 'eventful_standalone_event_row', $row, $p );
	}

	/**
	 * The event's date line, as the calendar writes it.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	private static function schedule( $id ) {
		$html = (string) Events::with_source( new Standalone_Event_Source(), static function () use ( $id ) {
			return Format::schedule( $id, 'list' );
		} );
		// Plain text: the React list prints it as text, never as HTML.
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * One venue/organizer row.
	 *
	 * @param string   $kind  Kind.
	 * @param \WP_Post $p     Post.
	 * @param int      $count Events using it.
	 * @return array
	 */
	private static function linked_row( $kind, $p, $count ) {
		$v = Records::linked_values( $kind, $p->ID );
		if ( 'venue' === $kind ) {
			$sub = implode( ', ', array_filter( array( $v['address'], $v['city'], $v['country'] ) ) );
		} else {
			$sub = implode( ' · ', array_filter( array( $v['email'], $v['phone'] ) ) );
		}
		return array(
			'id'       => $p->ID,
			'title'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'status'   => $p->post_status,
			'subtitle' => $sub,
			'events'   => (int) $count,
			'date'     => mysql_to_rfc3339( $p->post_date ),
		);
	}

	/* ── Single records ─────────────────────────────────────────────────── */

	/**
	 * GET one record.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   ID.
	 * @return array
	 */
	public static function get_item( $kind, $id ) {
		$p   = get_post( $id );
		$out = array(
			'id'          => $p->ID,
			'title'       => $p->post_title,
			'status'      => $p->post_status,
			'slug'        => $p->post_name,
			'content'     => $p->post_content,
			'excerpt'     => $p->post_excerpt,
			'date'        => $p->post_date,
			'view_url'    => 'publish' === $p->post_status ? get_permalink( $p ) : get_preview_post_link( $p ),
			'content_url' => (string) get_edit_post_link( $p->ID, 'raw' ),
		);
		if ( 'event' === $kind ) {
			$thumb                  = (int) get_post_thumbnail_id( $p->ID );
			$out['details']         = Records::event_details( $p->ID );
			$out['thumbnail_id']    = $thumb;
			$out['thumbnail_url']   = $thumb ? (string) wp_get_attachment_image_url( $thumb, 'medium' ) : '';
			$out['categories']      = array_map( 'intval', wp_get_object_terms( $p->ID, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'ids' ) ) );
			$out['tags']            = wp_get_object_terms( $p->ID, Ids::eventful( 'TAG' ), array( 'fields' => 'names' ) );
			$out['has_blocks']      = has_blocks( $p->post_content );
			$out['comment_status']  = $p->comment_status;
		} else {
			$out['fields'] = Records::linked_values( $kind, $p->ID );
		}
		return $out;
	}

	/**
	 * POST create.
	 *
	 * @param string           $kind Kind.
	 * @param \WP_REST_Request $r    Request.
	 * @return array|\WP_Error
	 */
	public static function create( $kind, $r ) {
		$title = sanitize_text_field( (string) $r->get_param( 'title' ) );
		if ( '' === $title ) {
			return new \WP_Error( 'eventful_no_title', __( 'Enter a title.', 'eventful' ), array( 'status' => 400 ) );
		}
		$status = self::allowed_status( $kind, (string) $r->get_param( 'status' ), 'draft' );
		$insert = array(
			'post_type'   => self::type( $kind ),
			'post_title'  => $title,
			'post_status' => $status,
		);
		if ( null !== $r->get_param( 'excerpt' ) ) {
			$insert['post_excerpt'] = wp_kses_post( (string) $r->get_param( 'excerpt' ) );
		}
		// As on update: WordPress makes it unique (event → event-2).
		if ( null !== $r->get_param( 'slug' ) && '' !== (string) $r->get_param( 'slug' ) ) {
			$insert['post_name'] = sanitize_title( (string) $r->get_param( 'slug' ) );
		}
		// wp_insert_post() removes one level of slashes: without wp_slash(), "C:\tmp" was saved as "C:tmp" (BUG-033).
		$id = wp_insert_post( wp_slash( $insert ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$result = self::apply( $kind, (int) $id, $r, true );
		if ( is_wp_error( $result ) ) {
			wp_delete_post( (int) $id, true );
			return $result;
		}
		return self::get_item( $kind, (int) $id );
	}

	/**
	 * POST/PUT update.
	 *
	 * @param string           $kind Kind.
	 * @param int              $id   ID.
	 * @param \WP_REST_Request $r    Request.
	 * @return array|\WP_Error
	 */
	public static function update( $kind, $id, $r ) {
		$post = array( 'ID' => $id );
		if ( null !== $r->get_param( 'title' ) ) {
			$title = sanitize_text_field( (string) $r->get_param( 'title' ) );
			if ( '' === $title ) {
				return new \WP_Error( 'eventful_no_title', __( 'Enter a title.', 'eventful' ), array( 'status' => 400 ) );
			}
			$post['post_title'] = $title;
		}
		if ( null !== $r->get_param( 'status' ) ) {
			$post['post_status'] = self::allowed_status( $kind, (string) $r->get_param( 'status' ), get_post_status( $id ) );
		}
		if ( null !== $r->get_param( 'slug' ) ) {
			$post['post_name'] = sanitize_title( (string) $r->get_param( 'slug' ) );
		}
		if ( null !== $r->get_param( 'excerpt' ) ) {
			$post['post_excerpt'] = wp_kses_post( (string) $r->get_param( 'excerpt' ) );
		}
		if ( 'event' !== $kind && null !== $r->get_param( 'content' ) ) {
			$post['post_content'] = wp_kses_post( (string) $r->get_param( 'content' ) );
		}
		if ( null !== $r->get_param( 'comment_status' ) ) {
			$post['comment_status'] = 'open' === $r->get_param( 'comment_status' ) ? 'open' : 'closed';
		}
		if ( count( $post ) > 1 ) {
			$res = wp_update_post( wp_slash( $post ), true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		$result = self::apply( $kind, $id, $r, false );
		return is_wp_error( $result ) ? $result : self::get_item( $kind, $id );
	}

	/**
	 * Write meta, terms and image from a request.
	 *
	 * @param string           $kind   Kind.
	 * @param int              $id     ID.
	 * @param \WP_REST_Request $r      Request.
	 * @param bool             $is_new Just created.
	 * @return true|\WP_Error
	 */
	private static function apply( $kind, $id, $r, $is_new ) {
		if ( 'event' !== $kind ) {
			$fields = $r->get_param( 'fields' );
			if ( is_array( $fields ) ) {
				Records::save_linked( $kind, $id, $fields );
			}
			if ( $is_new && null !== $r->get_param( 'content' ) ) {
				wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => wp_kses_post( (string) $r->get_param( 'content' ) ) ) ) );
			}
			return true;
		}
		$details = $r->get_param( 'details' );
		if ( $is_new && ! is_array( $details ) ) {
			$details = array();
		}
		if ( is_array( $details ) ) {
			if ( $is_new ) {
				// A new event always gets dates, so it shows in the calendar.
				$details = array_merge( Records::event_details( $id ), $details );
			}
			$res = Records::save_event_details( $id, $details );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		$cats = $r->get_param( 'categories' );
		if ( is_array( $cats ) ) {
			wp_set_object_terms( $id, array_values( array_filter( array_map( 'absint', $cats ) ) ), Ids::eventful( 'CATEGORY' ) );
		}
		$tags = $r->get_param( 'tags' );
		if ( is_array( $tags ) ) {
			wp_set_object_terms( $id, array_values( array_filter( array_map( 'sanitize_text_field', $tags ) ) ), Ids::eventful( 'TAG' ) );
		}
		$thumb = $r->get_param( 'thumbnail_id' );
		if ( null !== $thumb ) {
			$thumb = absint( $thumb );
			if ( $thumb && wp_attachment_is_image( $thumb ) ) {
				set_post_thumbnail( $id, $thumb );
			} else {
				delete_post_thumbnail( $id );
			}
		}
		/**
		 * After an event is saved from the event form, with its terms and
		 * image (Eventful Pro's recurring events act on the whole event here).
		 *
		 * @param int  $id     Event ID.
		 * @param bool $is_new Just created.
		 */
		do_action( 'eventful_standalone_event_saved', $id, $is_new );
		return true;
	}

	/**
	 * A status the current user may set.
	 *
	 * @param string $kind     Kind.
	 * @param string $want     Requested.
	 * @param string $fallback Used when not allowed.
	 * @return string
	 */
	private static function allowed_status( $kind, $want, $fallback ) {
		$want = sanitize_key( $want );
		if ( in_array( $want, array( 'publish', 'future', 'private' ), true ) ) {
			return self::can( $kind, 'publish_posts' ) ? $want : 'pending';
		}
		return in_array( $want, array( 'draft', 'pending' ), true ) ? $want : $fallback;
	}

	/**
	 * DELETE: trash, or delete for good.
	 *
	 * @param string $kind  Kind.
	 * @param int    $id    ID.
	 * @param bool   $force Delete for good.
	 * @return array|\WP_Error
	 */
	public static function delete( $kind, $id, $force ) {
		$done = $force || 'trash' === get_post_status( $id ) ? wp_delete_post( $id, true ) : wp_trash_post( $id );
		return $done ? array( 'deleted' => $force, 'id' => $id ) : new \WP_Error( 'eventful_delete_failed', __( 'It could not be deleted.', 'eventful' ), array( 'status' => 500 ) );
	}

	/**
	 * POST bulk.
	 *
	 * @param string           $kind Kind.
	 * @param \WP_REST_Request $r    Request.
	 * @return array|\WP_Error
	 */
	public static function bulk( $kind, $r ) {
		$action = sanitize_key( (string) $r->get_param( 'action' ) );
		if ( ! in_array( $action, self::BULK, true ) ) {
			return new \WP_Error( 'eventful_bad_action', __( 'Unknown action.', 'eventful' ), array( 'status' => 400 ) );
		}
		$done = 0;
		foreach ( array_map( 'absint', (array) $r->get_param( 'ids' ) ) as $id ) {
			if ( ! self::owns( $kind, $id ) ) {
				continue;
			}
			switch ( $action ) {
				case 'trash':
					$ok = current_user_can( 'delete_post', $id ) && wp_trash_post( $id );
					break;
				case 'restore':
					$ok = current_user_can( 'delete_post', $id ) && wp_untrash_post( $id );
					break;
				case 'delete':
					$ok = current_user_can( 'delete_post', $id ) && wp_delete_post( $id, true );
					break;
				default:
					$ok = current_user_can( 'edit_post', $id ) && ! is_wp_error( wp_update_post( array( 'ID' => $id, 'post_status' => self::allowed_status( $kind, $action, 'draft' ) ), true ) );
			}
			$done += $ok ? 1 : 0;
		}
		return array( 'affected' => $done );
	}

	/* ── Lookups ────────────────────────────────────────────────────────── */

	/**
	 * A venue's or organizer's one-line summary: city, region and country (or
	 * the street address) for a venue; email (or phone) for an organizer. The
	 * event form's JS builds the same line after a save (linkedDetail()).
	 *
	 * @param string $kind   venue|organizer.
	 * @param array  $values Records::linked_values().
	 * @return string
	 */
	public static function linked_detail( $kind, array $values ) {
		$v = static function ( $k ) use ( $values ) {
			return isset( $values[ $k ] ) ? trim( (string) $values[ $k ] ) : '';
		};
		if ( 'venue' === $kind ) {
			$place = implode( ', ', array_filter( array( $v( 'city' ), $v( 'state_province' ), $v( 'country' ) ) ) );
			return '' !== $place ? $place : $v( 'address' );
		}
		return '' !== $v( 'email' ) ? $v( 'email' ) : $v( 'phone' );
	}

	/**
	 * GET /admin/lookups: what the event form chooses from.
	 *
	 * @return array
	 */
	public static function lookups() {
		$posts = static function ( $kind ) {
			$out = array();
			foreach ( get_posts( array( 'post_type' => Records::post_type( $kind ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
				$out[] = array(
					'id'       => $p->ID,
					'title'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
					// The second line of its card in the event form.
					'detail'   => self::linked_detail( $kind, Records::linked_values( $kind, $p->ID ) ),
					'can_edit' => current_user_can( 'edit_post', $p->ID ),
				);
			}
			return $out;
		};
		$cats = array();
		foreach ( get_terms( array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'hide_empty' => false ) ) as $t ) {
			$cats[] = array( 'id' => $t->term_id, 'name' => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ), 'parent' => (int) $t->parent );
		}
		$tags = array();
		foreach ( get_terms( array( 'taxonomy' => Ids::eventful( 'TAG' ), 'hide_empty' => false, 'number' => 500, 'orderby' => 'count', 'order' => 'DESC' ) ) as $t ) {
			$tags[] = html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' );
		}
		return array(
			'venues'           => $posts( 'venue' ),
			'organizers'       => $posts( 'organizer' ),
			'categories'       => $cats,
			'tags'             => $tags,
			'timezones'        => self::timezones(),
			'site_timezone'    => wp_timezone_string(),
			'currency_symbol'  => (string) \ThemeAtelier\EventfulCore\Standalone\Settings::get( 'currency_symbol' ),
			'currency_code'    => (string) \ThemeAtelier\EventfulCore\Standalone\Settings::get( 'currency_code' ),
			'can_create_venue' => \ThemeAtelier\EventfulCore\Standalone\Capabilities::can_create_linked( 'venue' ),
			'can_create_org'   => \ThemeAtelier\EventfulCore\Standalone\Capabilities::can_create_linked( 'organizer' ),
			'can_publish'      => self::can( 'event', 'publish_posts' ),
		);
	}

	/**
	 * Time zone choices: named zones grouped by region, then UTC offsets
	 * (the values wp_timezone_choice() offers).
	 *
	 * @return array[] { value, label, group }.
	 */
	private static function timezones() {
		$out = array();
		foreach ( timezone_identifiers_list() as $zone ) {
			$parts = explode( '/', $zone, 2 );
			if ( 2 !== count( $parts ) || ! in_array( $parts[0], array( 'Africa', 'America', 'Antarctica', 'Arctic', 'Asia', 'Atlantic', 'Australia', 'Europe', 'Indian', 'Pacific' ), true ) ) {
				continue;
			}
			$out[] = array( 'value' => $zone, 'label' => str_replace( array( '_', '/' ), array( ' ', ' / ' ), $parts[1] ), 'group' => $parts[0] );
		}
		$out[] = array( 'value' => 'UTC', 'label' => 'UTC', 'group' => 'UTC' );
		foreach ( range( -12, 14, 0.5 ) as $h ) {
			if ( 0.0 === (float) $h ) {
				continue;
			}
			$label = 'UTC' . ( $h >= 0 ? '+' : '-' ) . str_replace( array( '.5' ), array( ':30' ), (string) abs( $h ) );
			$out[] = array( 'value' => $label, 'label' => $label, 'group' => __( 'Manual offsets', 'eventful' ) );
		}
		return $out;
	}

	/* ── Terms ──────────────────────────────────────────────────────────── */

	/**
	 * GET terms.
	 *
	 * @param string           $tax Taxonomy.
	 * @param \WP_REST_Request $r   Request.
	 * @return array
	 */
	public static function list_terms( $tax, $r ) {
		$items = array();
		$args  = array( 'taxonomy' => $tax, 'hide_empty' => false, 'orderby' => 'name' );
		$s     = sanitize_text_field( (string) $r->get_param( 'search' ) );
		if ( '' !== $s ) {
			$args['search'] = $s;
		}
		if ( Ids::eventful( 'TAG' ) === $tax ) {
			$args['number'] = 500;
		}
		foreach ( get_terms( $args ) as $t ) {
			$items[] = array(
				'id'          => $t->term_id,
				'name'        => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				'slug'        => $t->slug,
				'parent'      => (int) $t->parent,
				'description' => $t->description,
				'count'       => self::term_event_count( $t ),
				'view_url'    => get_taxonomy( $tax )->public ? (string) get_term_link( $t ) : '',
			);
		}
		return array( 'items' => $items, 'hierarchical' => is_taxonomy_hierarchical( $tax ) );
	}

	/**
	 * Events in a term (tags are shared with posts, so count events only).
	 *
	 * @param \WP_Term $t Term.
	 * @return int
	 */
	private static function term_event_count( $t ) {
		if ( Ids::eventful( 'TAG' ) !== $t->taxonomy ) {
			return (int) $t->count;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin count.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft') WHERE tr.term_taxonomy_id = %d", Ids::eventful( 'EVENT' ), $t->term_taxonomy_id ) );
	}

	/**
	 * Create or update a term.
	 *
	 * @param string           $tax Taxonomy.
	 * @param int              $id  Term ID (0 = new).
	 * @param \WP_REST_Request $r   Request.
	 * @return array|\WP_Error
	 */
	public static function save_term( $tax, $id, $r ) {
		$name = sanitize_text_field( (string) $r->get_param( 'name' ) );
		$args = array();
		foreach ( array( 'slug' => 'sanitize_title', 'description' => 'sanitize_textarea_field' ) as $k => $fn ) {
			if ( null !== $r->get_param( $k ) ) {
				$args[ $k ] = call_user_func( $fn, (string) $r->get_param( $k ) );
			}
		}
		if ( is_taxonomy_hierarchical( $tax ) && null !== $r->get_param( 'parent' ) ) {
			$args['parent'] = absint( $r->get_param( 'parent' ) );
			if ( $id && $args['parent'] === $id ) {
				return new \WP_Error( 'eventful_bad_parent', __( 'A category cannot be its own parent.', 'eventful' ), array( 'status' => 400 ) );
			}
		}
		if ( $id ) {
			$term = get_term( $id, $tax );
			if ( ! $term || is_wp_error( $term ) ) {
				return new \WP_Error( 'eventful_no_term', __( 'Not found.', 'eventful' ), array( 'status' => 404 ) );
			}
			if ( '' !== $name ) {
				$args['name'] = $name;
			}
			$res = wp_update_term( $id, $tax, $args );
		} else {
			if ( '' === $name ) {
				return new \WP_Error( 'eventful_no_name', __( 'Enter a name.', 'eventful' ), array( 'status' => 400 ) );
			}
			$res = wp_insert_term( $name, $tax, $args );
		}
		if ( is_wp_error( $res ) ) {
			$res->add_data( array( 'status' => 400 ) );
			return $res;
		}
		$t = get_term( $res['term_id'], $tax );
		return array( 'id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'parent' => (int) $t->parent, 'description' => $t->description );
	}

	/**
	 * Delete a term.
	 *
	 * @param string $tax Taxonomy.
	 * @param int    $id  Term ID.
	 * @return array|\WP_Error
	 */
	public static function delete_term( $tax, $id ) {
		$res = wp_delete_term( $id, $tax );
		if ( ! $res || is_wp_error( $res ) ) {
			return new \WP_Error( 'eventful_delete_failed', __( 'It could not be deleted.', 'eventful' ), array( 'status' => 400 ) );
		}
		return array( 'deleted' => true, 'id' => $id );
	}

	/* ── Block editor: the `eventful_details` field ─────────────────────── */

	/**
	 * Register `eventful_details` on the event post type (core /wp/v2 route),
	 * so the block editor's panel saves with the post.
	 *
	 * @return void
	 */
	public static function details_field() {
		if ( ! Mode::standalone_owns_data() ) {
			return;
		}
		register_rest_field( Ids::eventful( 'EVENT' ), 'eventful_details', array(
			'get_callback'    => static function ( $post ) {
				return Records::event_details( (int) $post['id'] );
			},
			'update_callback' => static function ( $value, $post ) {
				if ( ! is_array( $value ) || ! current_user_can( 'edit_post', $post->ID ) ) {
					return true;
				}
				$res = Records::save_event_details( $post->ID, $value );
				return is_wp_error( $res ) ? $res : true;
			},
			'schema'          => array(
				'description' => __( 'Event details (Eventful).', 'eventful' ),
				'type'        => 'object',
				'context'     => array( 'edit' ),
			),
		) );
	}
}
