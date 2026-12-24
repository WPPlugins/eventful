<?php
/**
 * Front-end event queries behave as they do with The Events Calendar, so
 * code that queries events with plain WP_Query/get_posts (themes, other
 * plugins, Eventful's own Replace Layout) gets the same results after a
 * switch:
 *
 *  - a non-single front-end query for events only, without its own event
 *    date clauses, lists events that have not ended yet, ordered by start
 *    date (then post date) after any order it asks for;
 *  - the main tag archive includes events.
 *
 * Queries can opt out with `eventful_suppress_query_filters` (or TEC's
 * `tribe_suppress_query_filters`). Eventful's event source opts out, as The
 * Events Calendar's own repository does.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Query_Compat {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'parse_query', array( __CLASS__, 'parse_query' ), 1000 );
	}

	/**
	 * Whether a query opted out.
	 *
	 * @param \WP_Query $q Query.
	 * @return bool
	 */
	private static function suppressed( $q ) {
		return (bool) $q->get( 'eventful_suppress_query_filters', false ) || (bool) $q->get( 'tribe_suppress_query_filters', false );
	}

	/**
	 * Adjust front-end event queries.
	 *
	 * @param \WP_Query $q Query.
	 * @return void
	 */
	public static function parse_query( $q ) {
		if ( ! $q instanceof \WP_Query || is_admin() || ! Router::active() || self::suppressed( $q ) ) {
			return;
		}
		$types = (array) $q->get( 'post_type' );

		// Main tag archive: include events.
		if ( $q->is_main_query() && $q->is_tag() && array( 'any' ) !== $types && array( Ids::eventful( 'EVENT' ) ) !== $types && ! $q->get( 'eventDisplay' ) ) {
			$types = array_values( array_filter( $types ) );
			$q->set( 'post_type', array_values( array_unique( array_merge( $types ? $types : array( 'post' ), array( Ids::eventful( 'EVENT' ) ) ) ) ) );
			return;
		}

		if ( array( Ids::eventful( 'EVENT' ) ) !== $types || $q->is_single || $q->is_singular() ) {
			return;
		}
		// Layouts' "Condense Events in Series": Eventful Pro condenses (D-82).
		$hide = $q->get( 'hide_subsequent_recurrences' );
		if ( ! empty( $hide ) && 'false' !== $hide ) {
			$q->set( 'eventful_condense_series', true );
		}
		if ( $q->is_main_query() && Router::is_view_query( $q ) && ! $q->is_feed() ) {
			return; // Calendar views build their own queries (Router).
		}
		$vars = $q->query_vars;
		foreach ( array( Ids::eventful( 'META_START' ), Ids::eventful( 'META_END' ), Ids::eventful( 'META_START_UTC' ), Ids::eventful( 'META_END_UTC' ) ) as $key ) {
			if ( false !== strpos( serialize( $vars ), $key ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- clause detection only.
				return;
			}
		}
		if ( in_array( $q->get( 'orderby' ), array( 'none', 'rand' ), true ) ) {
			return;
		}

		$meta                     = isset( $vars['meta_query'] ) && is_array( $vars['meta_query'] ) ? $vars['meta_query'] : array();
		$meta['eventful_start']   = array( 'key' => Ids::eventful( 'META_START' ), 'compare' => 'EXISTS' );
		$meta['eventful_end']     = array( 'key' => Ids::eventful( 'META_END' ), 'value' => current_time( 'mysql' ), 'compare' => '>=', 'type' => 'DATETIME' );
		$order                    = isset( $vars['order'] ) ? $vars['order'] : null;
		$orderby                  = array();
		foreach ( (array) ( isset( $vars['orderby'] ) ? $vars['orderby'] : '' ) as $by => $dir ) {
			if ( empty( $dir ) ) {
				continue;
			}
			if ( is_numeric( $by ) ) {
				$by  = $dir;
				$dir = $order;
			}
			// The given order: WordPress ignores a direction for these, but in an array it reads none as DESC (BUG-036).
			if ( in_array( $by, array( 'post__in', 'post_name__in', 'post_parent__in' ), true ) ) {
				$dir = 'ASC';
			}
			$orderby[ $by ] = $dir;
		}
		$orderby['eventful_start'] = 'ASC';
		$orderby['post_date']      = 'ASC';

		$q->query_vars['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- events live in post meta.
		$q->query_vars['orderby']    = $orderby;
		$q->query['meta_query']      = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- mirrors query_vars.
		$q->query['orderby']         = $orderby;
	}
}
