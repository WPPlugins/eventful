<?php
/**
 * Saved layout configuration that contains identifier names (D-38).
 *
 * Layouts store some post type, taxonomy and meta key names as option values
 * (order by `_EventStartDate`, a filter on `tribe_events_cat`, …), and the
 * demo import ships them with The Events Calendar's names. When a layout is
 * read, names from the other set are translated into the active set, so a
 * layout saved in TEC mode works in Standalone and the other way round. The
 * stored value is never rewritten.
 *
 * In Standalone, URL filter parameters with TEC names (`tx_tribe_events_cat`)
 * are also accepted as their Eventful equivalents, so shared filter links
 * keep working.
 *
 * Replace Layout page keys (`post_type-tribe_events`, `tax-tribe_events_cat`)
 * are configuration keys, not identifiers, and are not translated (D-15).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Saved_Config {

	/** Layout post meta that may contain identifier names. */
	const META_KEYS = array( 'eventful_view_options', 'eventful_layouts' );

	/**
	 * Re-entrancy guard.
	 *
	 * @var bool
	 */
	private static $busy = false;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'get_post_metadata', array( __CLASS__, 'filter_meta' ), 10, 4 );
		add_action( 'init', array( __CLASS__, 'alias_query_args' ), 1 );
	}

	/**
	 * Translate layout meta on read.
	 *
	 * @param mixed  $value    Short-circuit value (null = not handled).
	 * @param int    $post_id  Post.
	 * @param string $meta_key Key.
	 * @param bool   $single   Single.
	 * @return mixed
	 */
	public static function filter_meta( $value, $post_id, $meta_key, $single ) {
		if ( null !== $value || self::$busy || ! in_array( $meta_key, self::META_KEYS, true ) ) {
			return $value;
		}
		self::$busy = true;
		$raw        = get_post_meta( $post_id, $meta_key, $single );
		self::$busy = false;
		$out        = self::translate( $raw );
		// get_metadata() unwraps index 0 of a short-circuit value when $single.
		return $single ? array( $out ) : $out;
	}

	/**
	 * Translate identifier names (values and keys, recursively) into the
	 * active set.
	 *
	 * @param mixed       $data Data.
	 * @param string|null $to   Target set (default active).
	 * @return mixed
	 */
	public static function translate( $data, $to = null ) {
		if ( is_string( $data ) ) {
			return Ids::translate( $data, $to );
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( $data as $k => $v ) {
			$out[ is_string( $k ) ? Ids::translate( $k, $to ) : $k ] = self::translate( $v, $to );
		}
		return $out;
	}

	/**
	 * Standalone: accept `tx_{TEC name}` filter parameters as `tx_{Eventful
	 * name}` (front end only; never overwrites a given value).
	 *
	 * @return void
	 */
	public static function alias_query_args() {
		if ( Ids::SET_EVENTFUL !== Ids::active_set() || empty( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only aliasing of public filter links.
			return;
		}
		foreach ( array( 'CATEGORY', 'META_VENUE_ID', 'META_ORGANIZER_ID', 'META_START' ) as $name ) {
			$old = 'tx_' . Ids::tec( $name );
			$new = 'tx_' . Ids::eventful( $name );
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- see above.
			if ( isset( $_GET[ $old ] ) && ! isset( $_GET[ $new ] ) ) {
				$_GET[ $new ]     = $_GET[ $old ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- copied as is; sanitized where read.
				$_REQUEST[ $new ] = $_GET[ $old ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- copied as is; sanitized where read.
			}
			// phpcs:enable
		}
	}
}
