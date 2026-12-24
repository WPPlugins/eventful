<?php
/**
 * Views saved before the move keep showing the events they picked (BUG-021).
 *
 * A view (shortcode / block) can pick events by ID ("Specific events",
 * "Exclude events") and filter by category term IDs and venue / organizer
 * IDs. Those IDs were The Events Calendar's. After the move to Standalone the
 * events, categories, venues and organizers are copies with new IDs, so such
 * a view showed "No events found".
 *
 * The view settings are not rewritten (rollback stays exact, and TEC mode keeps
 * working with them). Instead, when Eventful owns the data, the query a view
 * builds is translated: an ID that is not Eventful's own but was copied by the
 * migration is replaced by its copy (Migration\Map, which only returns rows
 * whose target still carries the copy marker, BUG-019). IDs that
 * are already Eventful's are left as they are.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translate pre-move IDs in view queries.
 */
final class View_Ids {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'eventful_query_args', array( __CLASS__, 'translate' ), 5 );
		add_filter( 'eventful_pro_query_args', array( __CLASS__, 'translate' ), 5 );
	}

	/**
	 * Translate a view's WP_Query arguments.
	 *
	 * @param mixed $args Query arguments.
	 * @return mixed
	 */
	public static function translate( $args ) {
		if ( ! is_array( $args ) || ! Mode::standalone_owns_data() || ! Map::exists() ) {
			return $args;
		}
		foreach ( array( 'post__in', 'post__not_in' ) as $key ) {
			if ( ! empty( $args[ $key ] ) && is_array( $args[ $key ] ) ) {
				$args[ $key ] = array_values( array_map( array( __CLASS__, 'event_id' ), $args[ $key ] ) );
			}
		}
		if ( ! empty( $args['tax_query'] ) && is_array( $args['tax_query'] ) ) {
			$args['tax_query'] = self::tax_query( $args['tax_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Same query, IDs translated.
		}
		if ( ! empty( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
			$args['meta_query'] = self::meta_query( $args['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Same query, IDs translated.
		}
		return $args;
	}

	/**
	 * Eventful ID for an event ID (the copy when it is a pre-move ID).
	 *
	 * @param mixed $id ID.
	 * @return mixed
	 */
	public static function event_id( $id ) {
		if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
			return $id;
		}
		if ( Ids::eventful( 'EVENT' ) === get_post_type( (int) $id ) ) {
			return (int) $id;
		}
		$copy = Map::new_id( 'event', (int) $id );
		return $copy ? $copy : (int) $id;
	}

	/**
	 * Eventful ID for a venue or organizer ID.
	 *
	 * @param string $kind venue|organizer.
	 * @param mixed  $id   ID.
	 * @return mixed
	 */
	public static function linked_id( $kind, $id ) {
		if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
			return $id;
		}
		if ( Ids::eventful( strtoupper( $kind ) ) === get_post_type( (int) $id ) ) {
			return (int) $id;
		}
		$copy = Map::new_id( $kind, (int) $id );
		return $copy ? $copy : (int) $id;
	}

	/**
	 * Translate venue / organizer IDs in a meta_query (nested clauses included).
	 *
	 * @param array $query Meta query.
	 * @return array
	 */
	private static function meta_query( array $query ) {
		$keys = array(
			Ids::META_VENUE_ID()     => 'venue',
			Ids::META_ORGANIZER_ID() => 'organizer',
		);
		foreach ( $query as $k => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && ! is_array( $clause['key'] ) ) {
				if ( isset( $keys[ $clause['key'] ], $clause['value'] ) ) {
					$kind            = $keys[ $clause['key'] ];
					$map             = static function ( $v ) use ( $kind ) {
						return self::linked_id( $kind, $v );
					};
					$clause['value'] = is_array( $clause['value'] ) ? array_values( array_map( $map, $clause['value'] ) ) : $map( $clause['value'] );
				}
				$query[ $k ] = $clause;
			} elseif ( ! isset( $clause['key'] ) ) {
				$query[ $k ] = self::meta_query( $clause );
			}
		}
		return $query;
	}

	/**
	 * Eventful ID for a category term ID.
	 *
	 * @param mixed $id Term ID.
	 * @return mixed
	 */
	public static function category_id( $id ) {
		if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
			return $id;
		}
		$tax  = Ids::eventful( 'CATEGORY' );
		$term = get_term( (int) $id, $tax );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $id;
		}
		$copy = Map::new_id( 'category', (int) $id );
		return $copy ? $copy : (int) $id;
	}

	/**
	 * Translate category term IDs in a tax_query (nested clauses included).
	 *
	 * @param array $query Tax query.
	 * @return array
	 */
	private static function tax_query( array $query ) {
		$tax = Ids::eventful( 'CATEGORY' );
		foreach ( $query as $k => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['taxonomy'] ) ) {
				$field = isset( $clause['field'] ) ? $clause['field'] : 'term_id';
				if ( $tax === $clause['taxonomy'] && in_array( $field, array( 'term_id', 'id' ), true ) && isset( $clause['terms'] ) ) {
					$clause['terms'] = is_array( $clause['terms'] )
						? array_values( array_map( array( __CLASS__, 'category_id' ), $clause['terms'] ) )
						: self::category_id( $clause['terms'] );
				}
				$query[ $k ] = $clause;
			} else {
				$query[ $k ] = self::tax_query( $clause );
			}
		}
		return $query;
	}
}
