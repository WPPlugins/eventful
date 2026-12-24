<?php
/**
 * Theme safety before a switch to Standalone (5.10). Read-only.
 *
 * Known cases found in validation (V2, approach-b-validation-plan.md):
 *  - Nightingale always calls The Events Calendar's functions in its
 *    breadcrumbs → fatal error on /events/ and single events without TEC.
 *  - Kadence calls them in its single-event breadcrumb when that element is
 *    turned on (theme mod `tribe_events_title_element_breadcrumb`, off by
 *    default) → fatal error on single events without TEC.
 * Plus the generic scanner result: any unguarded TEC function call in the
 * active theme (or its parent).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Compat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Theme_Check {

	/**
	 * Theme warnings.
	 *
	 * @param array|null $scan_themes Scanner::theme() result (computed if null).
	 * @return array[] Each: id, severity (fatal|warning), title, detail, fix.
	 */
	public static function warnings( $scan_themes = null ) {
		$slugs = array_unique( array( get_stylesheet(), get_template() ) );
		$out   = array();

		if ( in_array( 'nightingale', $slugs, true ) ) {
			$out[] = array(
				'id'       => 'nightingale',
				'severity' => 'fatal',
				'title'    => __( 'Nightingale theme', 'eventful' ),
				'detail'   => __( 'Nightingale\'s breadcrumbs call The Events Calendar\'s functions directly. Without The Events Calendar, the events page and every single event page show a fatal error.', 'eventful' ),
				'fix'      => __( 'Switch to another theme before deactivating The Events Calendar, or keep The Events Calendar (TEC Compatibility Mode).', 'eventful' ),
			);
		}

		if ( in_array( 'kadence', $slugs, true ) && self::kadence_event_breadcrumb() ) {
			$out[] = array(
				'id'       => 'kadence-breadcrumb',
				'severity' => 'fatal',
				'title'    => __( 'Kadence: event breadcrumbs are turned on', 'eventful' ),
				'detail'   => __( 'With its single-event breadcrumb enabled, Kadence calls The Events Calendar\'s functions. Without The Events Calendar, single event pages show a fatal error. (Kadence\'s default is off.)', 'eventful' ),
				'fix'      => __( 'In Appearance → Customize, open the single event layout and turn off the Breadcrumb element before deactivating The Events Calendar, or keep The Events Calendar.', 'eventful' ),
			);
		}

		if ( null === $scan_themes ) {
			$scan_themes = Scanner::theme();
		}
		foreach ( (array) $scan_themes as $theme ) {
			$known = 'nightingale' === $theme['theme'] || ( 'kadence' === $theme['theme'] );
			if ( $known || empty( $theme['unguarded'] ) ) {
				continue;
			}
			$files = array_unique( array_map( static function ( $f ) {
				return isset( $f['file'] ) ? $f['file'] : '';
			}, (array) $theme['unguarded'] ) );
			$out[] = array(
				'id'       => 'unguarded-' . sanitize_key( $theme['theme'] ),
				'severity' => 'warning',
				/* translators: %s: theme folder */
				'title'    => sprintf( __( 'Theme "%s" calls The Events Calendar directly', 'eventful' ), $theme['theme'] ),
				/* translators: %s: file list */
				'detail'   => sprintf( __( 'Unguarded calls in: %s. Pages that run this code may show errors without The Events Calendar.', 'eventful' ), implode( ', ', array_filter( array_slice( $files, 0, 8 ) ) ) ),
				'fix'      => __( 'Ask the theme author for a version that checks for The Events Calendar first, test on a staging copy, or keep The Events Calendar.', 'eventful' ),
			);
		}
		return $out;
	}

	/**
	 * Whether Kadence's single-event breadcrumb element is enabled.
	 *
	 * @return bool
	 */
	public static function kadence_event_breadcrumb() {
		$el = get_theme_mod( 'tribe_events_title_element_breadcrumb', array() );
		if ( is_array( $el ) && ! empty( $el['enabled'] ) ) {
			$order = get_theme_mod( 'tribe_events_title_elements', array() );
			return ! is_array( $order ) || ! $order || in_array( 'breadcrumb', $order, true );
		}
		return false;
	}

	/**
	 * Whether any warning would break pages (needs acknowledgement).
	 *
	 * @param array[] $warnings Warnings.
	 * @return bool
	 */
	public static function has_fatal( array $warnings ) {
		foreach ( $warnings as $w ) {
			if ( 'fatal' === $w['severity'] ) {
				return true;
			}
		}
		return false;
	}
}
