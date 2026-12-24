<?php
/**
 * 301 redirects from The Events Calendar's addresses to the copies (D-38).
 *
 * Events and categories keep their slugs, and the events slug is copied from
 * The Events Calendar's settings, so /event/{slug}/ and /events/category/
 * {slug}/ normally stay the same. This handles what changes:
 *  - a slug that had to change (already taken in Eventful's post type),
 *  - ?p={old ID}, ?tribe_events={slug}, ?tribe_events_cat={slug} links,
 *  - ?tribe_venue= / ?tribe_organizer= links: to the copy's page with
 *    Eventful Pro, else to the calendar (no such pages, D-10).
 *
 * Active only while Eventful serves the calendar (Router::active()).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Redirects {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 0 );
	}

	/**
	 * Where a request with these query variables should go (null: nowhere).
	 *
	 * @param array $vars      Query variables (and GET parameters).
	 * @param bool  $not_found The request found nothing (404).
	 * @return string|null
	 */
	public static function target( array $vars, $not_found = true ) {
		if ( ! Map::exists() ) {
			return null;
		}
		// ?p=123 (also ?post_type=tribe_events&p=123).
		if ( ! empty( $vars['p'] ) && is_numeric( $vars['p'] ) ) {
			$id = (int) $vars['p'];
			$ev = Map::get( 'event', $id );
			if ( $ev && 'done' === $ev['status'] && Map::is_copy( 'event', (int) $ev['new_id'], $id ) ) {
				return self::post_link( (int) $ev['new_id'] );
			}
			foreach ( array( 'venue', 'organizer' ) as $kind ) {
				$row = Map::get( $kind, $id );
				if ( $row ) {
					return self::linked_link( $row );
				}
			}
			// A series (D-73).
			$row = Map::get( 'series', $id );
			if ( $row && 'done' === $row['status'] && Map::is_copy( 'series', (int) $row['new_id'], $id ) ) {
				return self::post_link( (int) $row['new_id'] );
			}
			// A date of a recurring event (The Events Calendar Pro's provisional ID, D-72).
			$copy = Occurrences::by_provisional_id( $id );
			if ( $copy ) {
				return self::post_link( $copy );
			}
		}
		// A date of a recurring event: /{event base}/{slug}/{Y-m-d}/ (D-72).
		$path = isset( $vars['eventful_request'] ) ? trim( (string) $vars['eventful_request'], '/' ) : '';
		if ( '' !== $path && preg_match( '#^(?:[^/]+/)+([^/]+)/(\d{4}-\d{2}-\d{2})$#', $path, $m ) ) {
			$copy = Occurrences::by_dated_slug( sanitize_title( $m[1] ), $m[2] );
			if ( $copy ) {
				return self::post_link( $copy );
			}
		}
		// The Events Calendar's query variables.
		$slug = self::var( $vars, Ids::tec( 'EVENT' ) );
		if ( '' !== $slug ) {
			$row = Map::by_old_slug( 'event', $slug );
			return $row && Map::is_copy( 'event', (int) $row['new_id'], (int) $row['old_id'] ) ? self::post_link( (int) $row['new_id'] ) : null;
		}
		// The Events Calendar Pro's series address (D-73).
		$slug = self::var( $vars, Ids::tec( 'SERIES' ) );
		if ( '' !== $slug ) {
			$row = Map::by_old_slug( 'series', $slug );
			return $row && Map::is_copy( 'series', (int) $row['new_id'], (int) $row['old_id'] ) ? self::post_link( (int) $row['new_id'] ) : null;
		}
		$slug = self::var( $vars, Ids::tec( 'CATEGORY' ) );
		if ( '' !== $slug ) {
			$row = Map::by_old_slug( 'category', self::last_segment( $slug ) );
			return $row && Map::is_copy( 'category', (int) $row['new_id'], (int) $row['old_id'] ) ? self::term_link( (int) $row['new_id'] ) : null;
		}
		foreach ( array( 'venue' => 'VENUE', 'organizer' => 'ORGANIZER' ) as $kind => $id_name ) {
			$slug = self::var( $vars, Ids::tec( $id_name ) );
			if ( '' !== $slug ) {
				return self::linked_link( Map::by_old_slug( $kind, $slug ) );
			}
		}
		if ( ! $not_found ) {
			return null;
		}
		// A slug that changed in the copy: /event/{old slug}/.
		$slug = self::var( $vars, Ids::eventful( 'EVENT' ) );
		if ( '' === $slug && isset( $vars['post_type'] ) && Ids::eventful( 'EVENT' ) === $vars['post_type'] ) {
			$slug = self::var( $vars, 'name' );
		}
		if ( '' !== $slug ) {
			$row = Map::by_old_slug( 'event', $slug );
			if ( $row && $row['new_slug'] !== $row['old_slug'] && Map::is_copy( 'event', (int) $row['new_id'], (int) $row['old_id'] ) ) {
				return self::post_link( (int) $row['new_id'] );
			}
		}
		$slug = self::var( $vars, Ids::eventful( 'CATEGORY' ) );
		if ( '' !== $slug ) {
			$row = Map::by_old_slug( 'category', self::last_segment( $slug ) );
			if ( $row && $row['new_slug'] !== $row['old_slug'] && Map::is_copy( 'category', (int) $row['new_id'], (int) $row['old_id'] ) ) {
				return self::term_link( (int) $row['new_id'] );
			}
		}
		return null;
	}

	/**
	 * A copied venue's or organizer's page (Eventful Pro), else the calendar
	 * (they have no pages without it, D-10).
	 *
	 * @param array|null $row Mapping row.
	 * @return string
	 */
	private static function linked_link( $row ) {
		$url = $row && ! empty( $row['new_id'] ) ? \ThemeAtelier\EventfulCore\Standalone\Frontend\Format::linked_url( (int) $row['new_id'] ) : '';
		return '' !== $url ? $url : Events::archive_url();
	}

	/**
	 * Redirect the current request when it is an old address.
	 *
	 * @return void
	 */
	public static function maybe_redirect() {
		if ( ! Router::active() || ! Map::exists() ) {
			return;
		}
		global $wp;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing of public links.
		$vars = array_merge( array_map( 'strval', array_filter( (array) wp_unslash( $_GET ), 'is_scalar' ) ), is_object( $wp ) ? (array) $wp->query_vars : array() );
		if ( is_404() && is_object( $wp ) && isset( $wp->request ) ) {
			$vars['eventful_request'] = (string) $wp->request; // Dated addresses of recurring events.
		}
		$to   = self::target( $vars, is_404() );
		if ( $to && wp_safe_redirect( $to, 301, 'Eventful' ) ) {
			exit;
		}
	}

	/**
	 * A scalar query variable.
	 *
	 * @param array  $vars Vars.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function var( array $vars, $key ) {
		if ( ! isset( $vars[ $key ] ) || ! is_scalar( $vars[ $key ] ) ) {
			return '';
		}
		return implode( '/', array_filter( array_map( 'sanitize_title', explode( '/', (string) $vars[ $key ] ) ) ) );
	}

	/**
	 * Last segment of a hierarchical term path (parent/child).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function last_segment( $path ) {
		$parts = array_filter( explode( '/', (string) $path ) );
		return (string) end( $parts );
	}

	/**
	 * Permalink of a copy (null when it is not public).
	 *
	 * @param int $id Post.
	 * @return string|null
	 */
	private static function post_link( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return null;
		}
		$link = get_permalink( $post );
		return $link ? $link : null;
	}

	/**
	 * Link of a category copy.
	 *
	 * @param int $id Term.
	 * @return string|null
	 */
	private static function term_link( $id ) {
		$link = get_term_link( $id, Ids::eventful( 'CATEGORY' ) );
		return is_wp_error( $link ) ? null : $link;
	}
}
