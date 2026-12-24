<?php
/**
 * Eventful's own capabilities for its event, venue and organizer post types
 * and the event category taxonomy (D-38).
 *
 * Granted like The Events Calendar grants its own: administrators and editors
 * get everything; authors manage their own events, venues and organizers;
 * contributors edit their own unpublished ones. Granted once (versioned) when
 * Standalone is in use or a migration copies data; removed on uninstall.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Capabilities {

	/**
	 * Capability type (singular, plural) of a post type, for
	 * register_post_type(): edit_eventful_events, edit_eventful_venues, …
	 *
	 * @param string $what event|venue|organizer.
	 * @return string[]
	 */
	public static function type( $what ) {
		switch ( $what ) {
			case 'venue':
				return array( Ids::eventful( 'VENUE' ), 'eventful_venues' );
			case 'organizer':
				return array( Ids::eventful( 'ORGANIZER' ), 'eventful_organizers' );
			default:
				return array( 'eventful_event', Ids::eventful( 'EVENT' ) );
		}
	}

	/**
	 * Whether the current user may create a venue or organizer (from the
	 * event screen). Eventful's own publish capability, or The Events
	 * Calendar's capability of the same meaning (publish_tribe_venues,
	 * publish_tribe_organizers), so roles set up for TEC keep working
	 * (D-45). Not publish_posts: that is the capability for blog posts.
	 *
	 * @param string $what venue|organizer.
	 * @return bool
	 */
	public static function can_create_linked( $what ) {
		$type = self::type( $what );
		$tec  = Ids::tec( 'venue' === $what ? 'VENUE' : 'ORGANIZER' ) . 's';
		return current_user_can( 'publish_' . $type[1] ) || current_user_can( 'publish_' . $tec );
	}

	/** Term capability for the event category taxonomy. */
	const MANAGE_TERMS = 'manage_eventful_event_terms';

	/** Version of the role grants (bump to re-grant). */
	const VERSION = 1;
	const OPTION  = 'eventful_caps_version';

	/**
	 * Primitive capabilities of a capability type.
	 *
	 * @param array $type (singular, plural).
	 * @return array<string,string[]> Level => capabilities (all, own, contributor).
	 */
	private static function primitives( array $type ) {
		$p = $type[1];
		return array(
			'contributor' => array( "edit_{$p}", "delete_{$p}" ),
			'own'         => array( "edit_{$p}", "delete_{$p}", "publish_{$p}", "edit_published_{$p}", "delete_published_{$p}" ),
			'all'         => array(
				"edit_{$p}", "delete_{$p}", "publish_{$p}", "edit_published_{$p}", "delete_published_{$p}",
				"edit_others_{$p}", "delete_others_{$p}", "read_private_{$p}", "edit_private_{$p}", "delete_private_{$p}",
			),
		);
	}

	/**
	 * Capability names per role.
	 *
	 * @return array<string,string[]>
	 */
	public static function grants() {
		$all = array( self::MANAGE_TERMS );
		$own = array();
		$con = array();
		foreach ( array( 'event', 'venue', 'organizer' ) as $what ) {
			$p   = self::primitives( self::type( $what ) );
			$all = array_merge( $all, $p['all'] );
			$own = array_merge( $own, $p['own'] );
			$con = array_merge( $con, $p['contributor'] );
		}
		return array(
			'administrator' => $all,
			'editor'        => $all,
			'author'        => $own,
			'contributor'   => $con,
		);
	}

	/**
	 * Every capability Eventful adds.
	 *
	 * @return string[]
	 */
	public static function all() {
		$g = self::grants();
		return array_values( array_unique( $g['administrator'] ) );
	}

	/**
	 * Taxonomy capabilities.
	 *
	 * @return array
	 */
	public static function term_caps() {
		return array(
			'manage_terms' => self::MANAGE_TERMS,
			'edit_terms'   => self::MANAGE_TERMS,
			'delete_terms' => self::MANAGE_TERMS,
			'assign_terms' => 'edit_' . Ids::eventful( 'EVENT' ),
		);
	}

	/**
	 * Grant the capabilities once per VERSION.
	 *
	 * @param bool $force Grant even when already granted.
	 * @return void
	 */
	public static function ensure( $force = false ) {
		if ( ! $force && (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}
		foreach ( self::grants() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				if ( empty( $role->capabilities[ $cap ] ) ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( self::OPTION, self::VERSION );
		// The current user's capabilities were read before the grant.
		if ( function_exists( 'wp_get_current_user' ) && did_action( 'set_current_user' ) ) {
			$user = wp_get_current_user();
			if ( $user && $user->exists() ) {
				$user->get_role_caps();
			}
		}
	}

	/**
	 * Remove every Eventful capability from every role (uninstall).
	 *
	 * @return void
	 */
	public static function remove() {
		$roles = wp_roles();
		foreach ( array_keys( $roles->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				if ( isset( $role->capabilities[ $cap ] ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
		delete_option( self::OPTION );
	}
}
