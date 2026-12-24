<?php
/**
 * Standalone read-only REST API (D-19): eventful/v1/events, /venues,
 * /organizers, /categories, /tags (and /{id} for events, venues,
 * organizers). Writes go through core's wp/v2 routes (show_in_rest with
 * registered meta).
 *
 * Public: published content only; password-protected events don't expose
 * their content. Registered only while Standalone owns the data.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rest {

	const NS       = 'eventful/v1';
	const MAX_PAGE = 50;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_prepare_' . Ids::eventful( 'ORGANIZER' ), array( __CLASS__, 'organizer_email_wp_v2' ), 10, 2 );
	}

	/**
	 * Whether the REST API shows organizer email addresses to people who
	 * cannot edit the organizer. On by default, like The Events Calendar.
	 * Turn off with:
	 *
	 *     add_filter( 'eventful_rest_expose_organizer_email', '__return_false' );
	 *
	 * Covers Eventful's own routes (/eventful/v1/organizers, the organizers
	 * of /eventful/v1/events) and the core /wp/v2 organizer route. Editors of
	 * an organizer still see its email. The iCal export is not affected.
	 *
	 * @param int $organizer_id Organizer.
	 * @return bool
	 */
	public static function expose_organizer_email( $organizer_id ) {
		if ( current_user_can( 'edit_post', $organizer_id ) ) {
			return true;
		}
		/**
		 * Filters whether organizer emails appear in REST responses for
		 * visitors who cannot edit the organizer.
		 *
		 * @param bool $expose       Default true.
		 * @param int  $organizer_id Organizer post ID.
		 */
		return (bool) apply_filters( 'eventful_rest_expose_organizer_email', true, (int) $organizer_id );
	}

	/**
	 * Remove the email meta from a core /wp/v2 organizer response when it
	 * is not exposed.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Organizer.
	 * @return \WP_REST_Response
	 */
	public static function organizer_email_wp_v2( $response, $post ) {
		$data = $response->get_data();
		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) && array_key_exists( Ids::eventful( 'ORGANIZER_EMAIL' ), $data['meta'] ) && ! self::expose_organizer_email( $post->ID ) ) {
			unset( $data['meta'][ Ids::eventful( 'ORGANIZER_EMAIL' ) ] );
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function routes() {
		if ( ! Mode::standalone_owns_data() ) {
			return;
		}
		$public = '__return_true';
		$paging = array(
			'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ),
			'per_page' => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => self::MAX_PAGE, 'sanitize_callback' => 'absint' ),
			'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
		);
		register_rest_route( self::NS, '/events', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'events' ),
			'permission_callback' => $public,
			'args'                => $paging + array(
				'start_date' => array( 'type' => 'string', 'description' => __( 'Events ending on or after this date/time (default: now).', 'eventful' ), 'sanitize_callback' => 'sanitize_text_field' ),
				'end_date'   => array( 'type' => 'string', 'description' => __( 'Events starting on or before this date/time.', 'eventful' ), 'sanitize_callback' => 'sanitize_text_field' ),
				'categories' => array( 'type' => 'string', 'description' => __( 'Category IDs or slugs, comma-separated.', 'eventful' ), 'sanitize_callback' => 'sanitize_text_field' ),
				'tags'       => array( 'type' => 'string', 'description' => __( 'Tag IDs or slugs, comma-separated.', 'eventful' ), 'sanitize_callback' => 'sanitize_text_field' ),
				'venue'      => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'organizer'  => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'featured'   => array( 'type' => 'boolean' ),
				'status'     => array( 'type' => 'string', 'enum' => Event_Writer::STATUSES ),
				'order'      => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ), 'default' => 'asc' ),
			),
		) );
		register_rest_route( self::NS, '/events/(?P<id>\d+)', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'event' ),
			'permission_callback' => $public,
		) );
		foreach ( array( 'venues' => Ids::eventful( 'VENUE' ), 'organizers' => Ids::eventful( 'ORGANIZER' ) ) as $route => $type ) {
			register_rest_route( self::NS, '/' . $route, array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static function ( $req ) use ( $type ) {
					return Rest::linked_list( $req, $type );
				},
				'permission_callback' => $public,
				'args'                => $paging,
			) );
			register_rest_route( self::NS, '/' . $route . '/(?P<id>\d+)', array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static function ( $req ) use ( $type ) {
					return Rest::linked_one( $req, $type );
				},
				'permission_callback' => $public,
			) );
		}
		foreach ( array( 'categories' => Ids::eventful( 'CATEGORY' ), 'tags' => Ids::eventful( 'TAG' ) ) as $route => $tax ) {
			register_rest_route( self::NS, '/' . $route, array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static function ( $req ) use ( $tax ) {
					return Rest::terms( $req, $tax );
				},
				'permission_callback' => $public,
				'args'                => $paging,
			) );
		}
	}

	/* ── Events ─────────────────────────────────────────────────────────── */

	/**
	 * GET /events.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function events( $req ) {
		$args = array(
			'post_status'    => 'publish',
			'posts_per_page' => (int) $req['per_page'],
			'paged'          => (int) $req['page'],
			'order'          => 'desc' === $req['order'] ? 'DESC' : 'ASC',
			'hide_upcoming'  => false, // Hidden-from-listings events are not secret; they carry a flag.
		);
		foreach ( array( 'start_date' => 'ends_after', 'end_date' => 'starts_before' ) as $param => $arg ) {
			if ( ! empty( $req[ $param ] ) ) {
				if ( false === strtotime( (string) $req[ $param ] ) ) {
					/* translators: %s: parameter name */
					return new \WP_Error( 'eventful_rest_bad_date', sprintf( __( 'Invalid %s.', 'eventful' ), $param ), array( 'status' => 400 ) );
				}
				$args[ $arg ] = wp_date( 'Y-m-d H:i:s', strtotime( (string) $req[ $param ] ), new \DateTimeZone( 'UTC' ) );
			}
		}
		if ( empty( $args['ends_after'] ) ) {
			$args['ends_after'] = 'now';
		}
		if ( ! empty( $req['search'] ) ) {
			$args['s'] = $req['search'];
		}
		$tax = array();
		foreach ( array( 'categories' => Ids::eventful( 'CATEGORY' ), 'tags' => Ids::eventful( 'TAG' ) ) as $param => $taxonomy ) {
			if ( ! empty( $req[ $param ] ) ) {
				$tax[] = self::tax_clause( (string) $req[ $param ], $taxonomy );
			}
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- REST filter.
		}
		$meta = array();
		if ( ! empty( $req['venue'] ) ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_VENUE_ID' ), 'value' => array_map( 'absint', explode( ',', (string) $req['venue'] ) ), 'compare' => 'IN' );
		}
		if ( ! empty( $req['organizer'] ) ) {
			$meta[] = array( 'key' => Ids::eventful( 'META_ORGANIZER_ID' ), 'value' => array_map( 'absint', explode( ',', (string) $req['organizer'] ) ), 'compare' => 'IN' );
		}
		if ( ! empty( $req['status'] ) ) {
			$meta[] = 'scheduled' === $req['status']
				? array( 'relation' => 'OR', array( 'key' => Ids::eventful( 'META_STATUS' ), 'compare' => 'NOT EXISTS' ), array( 'key' => Ids::eventful( 'META_STATUS' ), 'value' => array( 'canceled', 'postponed' ), 'compare' => 'NOT IN' ) )
				: array( 'key' => Ids::eventful( 'META_STATUS' ), 'value' => $req['status'] );
		}
		if ( $meta ) {
			$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- REST filter.
		}
		if ( null !== $req['featured'] ) {
			if ( $req['featured'] ) {
				$args['featured'] = true;
			} else {
				$args['meta_query'][] = array( 'key' => Ids::eventful( 'META_FEATURED' ), 'compare' => 'NOT EXISTS' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- REST filter.
			}
		}
		$q     = new \WP_Query( ( new Standalone_Event_Source() )->translate_query_args( $args ) );
		$items = array_map( array( __CLASS__, 'event_data' ), $q->posts );
		$res   = rest_ensure_response( array(
			'events'      => $items,
			'total'       => (int) $q->found_posts,
			'total_pages' => (int) $q->max_num_pages,
		) );
		$res->header( 'X-WP-Total', (string) (int) $q->found_posts );
		$res->header( 'X-WP-TotalPages', (string) (int) $q->max_num_pages );
		return $res;
	}

	/**
	 * GET /events/{id}.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function event( $req ) {
		$post = get_post( (int) $req['id'] );
		if ( ! $post || Ids::eventful( 'EVENT' ) !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'eventful_rest_not_found', __( 'Event not found.', 'eventful' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::event_data( $post ) );
	}

	/**
	 * Tax query clause from "1,2" or "music,jazz".
	 *
	 * @param string $list     Values.
	 * @param string $taxonomy Taxonomy.
	 * @return array
	 */
	private static function tax_clause( $list, $taxonomy ) {
		$vals = array_filter( array_map( 'trim', explode( ',', $list ) ), 'strlen' );
		$ids  = array_filter( $vals, 'ctype_digit' );
		return count( $ids ) === count( $vals )
			? array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => array_map( 'intval', $ids ) )
			: array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => array_map( 'sanitize_title', $vals ) );
	}

	/**
	 * One event as REST data.
	 *
	 * @param \WP_Post $p Event.
	 * @return array
	 */
	public static function event_data( $p ) {
		$m       = static function ( $k ) use ( $p ) {
			return (string) get_post_meta( $p->ID, $k, true );
		};
		$tz      = Event_Writer::timezone( $m( Ids::eventful( 'META_TIMEZONE' ) ) );
		$venue   = (int) $m( Ids::eventful( 'META_VENUE_ID' ) );
		$locked  = post_password_required( $p );
		$numbers = Event_Writer::cost_numbers( $m( Ids::eventful( 'META_COST' ) ) );
		$iso     = static function ( $local ) use ( $tz ) {
			return '' === $local ? null : ( new \DateTimeImmutable( $local, $tz ) )->format( 'c' );
		};
		$data = array(
			'id'                 => $p->ID,
			'title'              => get_the_title( $p ),
			'slug'               => $p->post_name,
			'url'                => get_permalink( $p ),
			'description'        => $locked ? '' : apply_filters( 'the_content', $p->post_content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.
			'excerpt'            => $locked ? '' : get_the_excerpt( $p ),
			'image'              => get_the_post_thumbnail_url( $p, 'full' ) ? get_the_post_thumbnail_url( $p, 'full' ) : null,
			'all_day'            => Event_Writer::truthy( $m( Ids::eventful( 'META_ALL_DAY' ) ) ),
			'start_date'         => $m( Ids::eventful( 'META_START' ) ),
			'end_date'           => $m( Ids::eventful( 'META_END' ) ),
			'utc_start_date'     => $m( Ids::eventful( 'META_START_UTC' ) ),
			'utc_end_date'       => $m( Ids::eventful( 'META_END_UTC' ) ),
			'start'              => $iso( $m( Ids::eventful( 'META_START' ) ) ),
			'end'                => $iso( $m( Ids::eventful( 'META_END' ) ) ),
			'timezone'           => $tz->getName(),
			'timezone_abbr'      => $m( Ids::eventful( 'META_TIMEZONE_ABBR' ) ),
			'cost'               => wp_strip_all_tags( html_entity_decode( (string) Events::cost( $p->ID, true ), ENT_QUOTES, 'UTF-8' ) ),
			'cost_details'       => array(
				'currency_symbol'   => '' !== $m( Ids::eventful( 'META_CURRENCY_SYMBOL' ) ) ? $m( Ids::eventful( 'META_CURRENCY_SYMBOL' ) ) : (string) Settings::get( 'currency_symbol' ),
				'currency_code'     => '' !== $m( Ids::eventful( 'META_CURRENCY_CODE' ) ) ? $m( Ids::eventful( 'META_CURRENCY_CODE' ) ) : (string) Settings::get( 'currency_code' ),
				'currency_position' => '' !== $m( Ids::eventful( 'META_CURRENCY_POSITION' ) ) ? $m( Ids::eventful( 'META_CURRENCY_POSITION' ) ) : (string) Settings::get( 'currency_position' ),
				'values'            => array_values( array_map( 'strval', $numbers ) ),
			),
			'website'            => $m( Ids::eventful( 'META_URL' ) ),
			'show_map'           => 'false' !== $m( Ids::eventful( 'META_SHOW_MAP' ) ),
			'show_map_link'      => 'false' !== $m( Ids::eventful( 'META_SHOW_MAP_LINK' ) ),
			'featured'           => '1' === $m( Ids::eventful( 'META_FEATURED' ) ),
			'sticky'             => -1 === (int) $p->menu_order,
			'hide_from_listings' => Event_Writer::truthy( $m( Ids::eventful( 'META_HIDE_FROM_LISTS' ) ) ),
			'status'             => '' !== $m( Ids::eventful( 'META_STATUS' ) ) ? $m( Ids::eventful( 'META_STATUS' ) ) : 'scheduled',
			'status_reason'      => $m( Ids::eventful( 'META_STATUS_REASON' ) ),
			'categories'         => self::term_list( $p->ID, Ids::eventful( 'CATEGORY' ) ),
			'tags'               => self::term_list( $p->ID, Ids::eventful( 'TAG' ) ),
			'venue'              => $venue && 'publish' === get_post_status( $venue ) ? self::linked_data( get_post( $venue ) ) : null,
			'organizers'         => array_values( array_filter( array_map( static function ( $id ) {
				return 'publish' === get_post_status( $id ) ? Rest::linked_data( get_post( $id ) ) : null;
			}, Events::organizer_ids( $p->ID ) ) ) ),
			'ical_url'           => Calendar_Links::ical( $p->ID ),
			'google_calendar_url' => Calendar_Links::google( $p->ID ),
			'date'               => mysql_to_rfc3339( $p->post_date ),
			'modified'           => mysql_to_rfc3339( $p->post_modified ),
		);
		/**
		 * Filter one event in the Standalone REST API.
		 *
		 * @param array    $data Data.
		 * @param \WP_Post $p    Event.
		 */
		return apply_filters( 'eventful_standalone_rest_event', $data, $p );
	}

	/**
	 * Terms of an event.
	 *
	 * @param int    $id       Event.
	 * @param string $taxonomy Taxonomy.
	 * @return array[]
	 */
	private static function term_list( $id, $taxonomy ) {
		$terms = get_the_terms( $id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}
		return array_map( array( __CLASS__, 'term_data' ), array_values( $terms ) );
	}

	/**
	 * One term as REST data.
	 *
	 * @param \WP_Term $t Term.
	 * @return array
	 */
	public static function term_data( $t ) {
		return array(
			'id'          => (int) $t->term_id,
			'name'        => $t->name,
			'slug'        => $t->slug,
			'description' => $t->description,
			'parent'      => (int) $t->parent,
			'count'       => (int) $t->count,
			'url'         => get_term_link( $t ),
		);
	}

	/* ── Venues and organizers ──────────────────────────────────────────── */

	/**
	 * One venue/organizer as REST data.
	 *
	 * @param \WP_Post $p Venue or organizer.
	 * @return array
	 */
	public static function linked_data( $p ) {
		$keys = Ids::eventful( 'VENUE' ) === $p->post_type ? Ids::venue_meta_keys( Ids::SET_EVENTFUL ) : Ids::organizer_meta_keys( Ids::SET_EVENTFUL );
		$data = array(
			'id'    => $p->ID,
			'name'  => get_the_title( $p ),
			'slug'  => $p->post_name,
			'image' => get_the_post_thumbnail_url( $p, 'full' ) ? get_the_post_thumbnail_url( $p, 'full' ) : null,
		);
		$names = array(
			Ids::eventful( 'VENUE_ADDRESS' )        => 'address',
			Ids::eventful( 'VENUE_CITY' )           => 'city',
			Ids::eventful( 'VENUE_STATE_PROVINCE' ) => 'state_province',
			Ids::eventful( 'VENUE_STATE' )          => 'state',
			Ids::eventful( 'VENUE_PROVINCE' )       => 'province',
			Ids::eventful( 'VENUE_ZIP' )            => 'zip',
			Ids::eventful( 'VENUE_COUNTRY' )        => 'country',
			Ids::eventful( 'VENUE_PHONE' )          => 'phone',
			Ids::eventful( 'VENUE_URL' )            => 'website',
			Ids::eventful( 'VENUE_SHOW_MAP' )       => 'show_map',
			Ids::eventful( 'VENUE_SHOW_MAP_LINK' )  => 'show_map_link',
			Ids::eventful( 'ORGANIZER_EMAIL' )      => 'email',
			Ids::eventful( 'ORGANIZER_PHONE' )      => 'phone',
			Ids::eventful( 'ORGANIZER_WEBSITE' )    => 'website',
		);
		foreach ( $keys as $k ) {
			if ( Ids::eventful( 'ORGANIZER_EMAIL' ) === $k && ! self::expose_organizer_email( $p->ID ) ) {
				continue;
			}
			if ( isset( $names[ $k ] ) ) {
				$v = (string) get_post_meta( $p->ID, $k, true );
				$data[ $names[ $k ] ] = in_array( $k, array( Ids::eventful( 'VENUE_SHOW_MAP' ), Ids::eventful( 'VENUE_SHOW_MAP_LINK' ) ), true ) ? 'false' !== $v : $v;
			}
		}
		return $data;
	}

	/**
	 * GET /venues, /organizers.
	 *
	 * @param \WP_REST_Request $req  Request.
	 * @param string           $type Post type.
	 * @return \WP_REST_Response
	 */
	public static function linked_list( $req, $type ) {
		$q = new \WP_Query( array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'posts_per_page' => (int) $req['per_page'],
			'paged'          => (int) $req['page'],
			's'              => (string) $req['search'],
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		$key = Ids::eventful( 'VENUE' ) === $type ? 'venues' : 'organizers';
		$res = rest_ensure_response( array(
			$key          => array_map( array( __CLASS__, 'linked_data' ), $q->posts ),
			'total'       => (int) $q->found_posts,
			'total_pages' => (int) $q->max_num_pages,
		) );
		$res->header( 'X-WP-Total', (string) (int) $q->found_posts );
		$res->header( 'X-WP-TotalPages', (string) (int) $q->max_num_pages );
		return $res;
	}

	/**
	 * GET /venues/{id}, /organizers/{id}.
	 *
	 * @param \WP_REST_Request $req  Request.
	 * @param string           $type Post type.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function linked_one( $req, $type ) {
		$p = get_post( (int) $req['id'] );
		if ( ! $p || $type !== $p->post_type || 'publish' !== $p->post_status ) {
			return new \WP_Error( 'eventful_rest_not_found', __( 'Not found.', 'eventful' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::linked_data( $p ) );
	}

	/**
	 * GET /categories, /tags (tags: only those used on events).
	 *
	 * @param \WP_REST_Request $req      Request.
	 * @param string           $taxonomy Taxonomy.
	 * @return \WP_REST_Response
	 */
	public static function terms( $req, $taxonomy ) {
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => (int) $req['per_page'],
			'offset'     => ( (int) $req['page'] - 1 ) * (int) $req['per_page'],
			'search'     => (string) $req['search'],
			'orderby'    => 'name',
		);
		if ( Ids::eventful( 'TAG' ) === $taxonomy ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tags used on events.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s AND p.post_type = %s AND p.post_status = 'publish'", Ids::eventful( 'TAG' ), Ids::eventful( 'EVENT' ) ) );
			$args['include'] = $ids ? array_map( 'intval', $ids ) : array( 0 );
		}
		$total = (int) wp_count_terms( array_merge( $args, array( 'number' => 0, 'offset' => 0 ) ) );
		$terms = get_terms( $args );
		$res   = rest_ensure_response( array(
			Ids::eventful( 'TAG' ) === $taxonomy ? 'tags' : 'categories' => is_wp_error( $terms ) ? array() : array_map( array( __CLASS__, 'term_data' ), $terms ),
			'total'       => $total,
			'total_pages' => (int) ceil( $total / max( 1, (int) $req['per_page'] ) ),
		) );
		$res->header( 'X-WP-Total', (string) $total );
		return $res;
	}
}
