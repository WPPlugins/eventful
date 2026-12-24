<?php
/**
 * Registers Eventful's own event data structures (D-38): the event, venue and
 * organizer post types, the event category taxonomy, tags on events, the
 * REST-visible meta and Eventful's own capabilities. All names come from
 * Ids::eventful() and never collide with The Events Calendar's, so both
 * plugins can be active at the same time.
 *
 * - Standalone selected: registered with admin screens and URLs. If The
 *   Events Calendar is still active and uses the same events or single-event
 *   slug, Eventful's URLs are left out (slug_collision()) until TEC is
 *   deactivated or a slug is changed, and an admin notice says so.
 * - Otherwise (TEC mode): registered hidden (no screens, no URLs), so a
 *   migration in progress, its verification and a rollback work on real,
 *   registered types. Nothing is written in TEC mode.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Registrar {

	/**
	 * Hook registration (init priority 5, like most content plugins).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
	}

	/**
	 * Register everything (no-op unless Standalone owns the data).
	 *
	 * @return void
	 */
	public static function register() {
		if ( post_type_exists( Ids::eventful( 'EVENT' ) ) ) {
			return;
		}
		$visible = Mode::standalone_owns_data();
		$urls    = $visible && ! self::slug_collision();
		$slug    = (string) Settings::get( 'events_slug', 'events' );
		$single  = (string) Settings::get( 'single_slug', 'event' );
		if ( $visible ) {
			Capabilities::ensure();
		}

		register_post_type(
			Ids::eventful( 'EVENT' ),
			array(
				'labels'          => self::labels( __( 'Event', 'eventful' ), __( 'Events', 'eventful' ) ),
				'public'             => $visible,
				'publicly_queryable' => $urls,
				'show_ui'            => $visible,
				'show_in_menu'       => $visible,
				'show_in_nav_menus'  => $visible,
				'menu_position'      => 6,
				'menu_icon'          => 'dashicons-calendar',
				'show_in_rest'       => $visible,
				'has_archive'        => $urls ? $slug : false,
				'rewrite'            => $urls ? array( 'slug' => $single, 'with_front' => false ) : false,
				'query_var'          => $urls,
				'supports'           => self::event_supports(),
				'taxonomies'         => array( Ids::eventful( 'TAG' ) ),
				'capability_type'    => Capabilities::type( 'event' ),
				'map_meta_cap'       => true,
			)
		);

		$linked = array(
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => $visible,
			'show_in_menu'        => $visible ? 'edit.php?post_type=' . Ids::eventful( 'EVENT' ) : false,
			'show_in_rest'        => $visible,
			'supports'            => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
			'map_meta_cap'        => true,
			'rewrite'             => false,
		);
		// Same permalink shape as the calendar (/venue/{slug}/, /organizer/{slug}/),
		// though, as in The Events Calendar's free plugin, they are not public.
		register_post_type( Ids::eventful( 'VENUE' ), array_merge( $linked, array( 'labels' => self::labels( __( 'Venue', 'eventful' ), __( 'Venues', 'eventful' ) ), 'capability_type' => Capabilities::type( 'venue' ) ) ) );
		register_post_type( Ids::eventful( 'ORGANIZER' ), array_merge( $linked, array( 'labels' => self::labels( __( 'Organizer', 'eventful' ), __( 'Organizers', 'eventful' ) ), 'capability_type' => Capabilities::type( 'organizer' ) ) ) );

		register_taxonomy(
			Ids::eventful( 'CATEGORY' ),
			Ids::eventful( 'EVENT' ),
			array(
				'labels'            => array(
					'name'          => __( 'Event Categories', 'eventful' ),
					'singular_name' => __( 'Event Category', 'eventful' ),
					'menu_name'     => __( 'Event Categories', 'eventful' ),
					'all_items'     => __( 'All Event Categories', 'eventful' ),
					'edit_item'     => __( 'Edit Event Category', 'eventful' ),
					'add_new_item'  => __( 'Add New Event Category', 'eventful' ),
					'search_items'  => __( 'Search Event Categories', 'eventful' ),
				),
				'hierarchical'       => true,
				'public'             => $visible,
				'publicly_queryable' => $urls,
				'show_ui'            => $visible,
				'show_admin_column'  => $visible,
				'show_in_rest'       => $visible,
				'query_var'          => $urls,
				'rewrite'            => $urls ? array( 'slug' => $slug . '/category', 'with_front' => false, 'hierarchical' => true ) : false,
				'capabilities'       => Capabilities::term_caps(),
			)
		);
		register_taxonomy_for_object_type( Ids::eventful( 'TAG' ), Ids::eventful( 'EVENT' ) );

		// Venue and organizer categories (The Events Calendar Pro's): the data
		// moves with the migration in both editions; Eventful Pro edits and
		// shows them (D-69). No screens or addresses of their own here.
		foreach ( array( 'VENUE' => __( 'Venue Categories', 'eventful' ), 'ORGANIZER' => __( 'Organizer Categories', 'eventful' ) ) as $kind => $name ) {
			register_taxonomy(
				Ids::eventful( $kind . '_CATEGORY' ),
				Ids::eventful( $kind ),
				array(
					'labels'            => array( 'name' => $name ),
					'hierarchical'      => true,
					'public'            => false,
					'show_ui'           => false,
					'show_in_rest'      => false,
					'show_in_nav_menus' => false,
					'query_var'         => false,
					'rewrite'           => false,
					'capabilities'      => Capabilities::term_caps(),
				)
			);
		}

		self::register_meta();
	}

	/**
	 * Whether The Events Calendar is loaded in this request and uses the same
	 * events slug or single-event slug as Eventful. Then Eventful registers no
	 * URLs (TEC keeps answering them) until TEC is deactivated.
	 *
	 * @return bool
	 */
	public static function slug_collision() {
		if ( ! Mode::tec_loaded() || ! function_exists( 'tribe_get_option' ) ) {
			return false;
		}
		$ours   = array( (string) Settings::get( 'events_slug', 'events' ), (string) Settings::get( 'single_slug', 'event' ) );
		$theirs = array( (string) tribe_get_option( 'eventsSlug', 'events' ), (string) tribe_get_option( 'singleEventSlug', 'event' ) );
		return (bool) array_intersect( array_map( 'sanitize_title', $ours ), array_map( 'sanitize_title', $theirs ) );
	}

	/**
	 * Event post type supports.
	 *
	 * @return string[]
	 */
	private static function event_supports() {
		// custom-fields is always supported: core's REST API only exposes the
		// registered event meta for post types that support it. The
		// "Custom fields box" setting controls the classic box (Editor).
		return array( 'title', 'editor', 'excerpt', 'author', 'thumbnail', 'revisions', 'comments', 'custom-fields' );
	}

	/**
	 * REST-visible meta (writes go through the editor / Event_Writer rules).
	 *
	 * @return void
	 */
	private static function register_meta() {
		$auth = static function ( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		};
		$string = array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => $auth, 'sanitize_callback' => 'sanitize_text_field' );
		foreach ( Ids::event_meta_keys( Ids::SET_EVENTFUL ) as $key ) {
			if ( Ids::eventful( 'META_ORGANIZER_ID' ) === $key ) {
				register_post_meta( Ids::eventful( 'EVENT' ), $key, array( 'type' => 'integer', 'single' => false, 'show_in_rest' => true, 'auth_callback' => $auth, 'sanitize_callback' => 'absint' ) );
				continue;
			}
			register_post_meta( Ids::eventful( 'EVENT' ), $key, $string );
		}
		foreach ( Ids::venue_meta_keys( Ids::SET_EVENTFUL ) as $key ) {
			register_post_meta( Ids::eventful( 'VENUE' ), $key, $string );
		}
		foreach ( Ids::organizer_meta_keys( Ids::SET_EVENTFUL ) as $key ) {
			register_post_meta( Ids::eventful( 'ORGANIZER' ), $key, Ids::eventful( 'ORGANIZER_EMAIL' ) === $key ? array_merge( $string, array( 'sanitize_callback' => 'sanitize_email' ) ) : $string );
		}
	}

	/**
	 * Post type labels.
	 *
	 * @param string $one  Singular.
	 * @param string $many Plural.
	 * @return array
	 */
	private static function labels( $one, $many ) {
		return array(
			'name'               => $many,
			'singular_name'      => $one,
			'menu_name'          => $many,
			'all_items'          => sprintf( /* translators: %s: plural label */ __( 'All %s', 'eventful' ), $many ),
			'add_new'            => __( 'Add New', 'eventful' ),
			'add_new_item'       => sprintf( /* translators: %s: singular label */ __( 'Add New %s', 'eventful' ), $one ),
			'edit_item'          => sprintf( /* translators: %s: singular label */ __( 'Edit %s', 'eventful' ), $one ),
			'new_item'           => sprintf( /* translators: %s: singular label */ __( 'New %s', 'eventful' ), $one ),
			'view_item'          => sprintf( /* translators: %s: singular label */ __( 'View %s', 'eventful' ), $one ),
			'search_items'       => sprintf( /* translators: %s: plural label */ __( 'Search %s', 'eventful' ), $many ),
			'not_found'          => sprintf( /* translators: %s: plural label */ __( 'No %s found.', 'eventful' ), strtolower( $many ) ),
			'not_found_in_trash' => sprintf( /* translators: %s: plural label */ __( 'No %s found in Trash.', 'eventful' ), strtolower( $many ) ),
		);
	}
}
