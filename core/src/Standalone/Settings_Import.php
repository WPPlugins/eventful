<?php
/**
 * Copy The Events Calendar's calendar settings into the Standalone settings
 * (plan v2 G2). Runs when a site switches to Standalone, so the calendar keeps
 * the slugs (URLs), views, formats and display options it had with TEC.
 *
 * Rules:
 * - Reads TEC's option only; never writes it.
 * - Copies only settings the site saved in TEC; the rest keep the Standalone
 *   defaults, which match TEC's own defaults.
 * - TEC's values replace existing `ev_*` values: until the switch, the site runs
 *   on TEC's settings, so this keeps its output. The replaced values are
 *   returned so the caller can store them (reversible).
 * - Values go through Settings::sanitize(); views and keys Standalone can't use
 *   are reported, not copied.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings_Import {

	/** TEC's settings option (read only). */
	const TEC_OPTION = 'tribe_events_calendar_options';

	/**
	 * TEC setting => Standalone setting, for values that copy as they are.
	 *
	 * @var array<string,string>
	 */
	const DIRECT = array(
		'eventsSlug'                       => 'events_slug',
		'singleEventSlug'                  => 'single_slug',
		'showEventsInMainLoop'             => 'show_in_main_loop',
		'monthEventAmount'                 => 'month_events_per_day',
		'showComments'                     => 'show_comments',
		'tribeDisableTribeBar'             => 'disable_events_bar',
		'tribeEventsBeforeHTML'            => 'before_html',
		'tribeEventsAfterHTML'             => 'after_html',
		'defaultCurrencySymbol'            => 'currency_symbol',
		'defaultCurrencyCode'              => 'currency_code',
		'dateWithYearFormat'               => 'date_with_year',
		'dateWithoutYearFormat'            => 'date_without_year',
		'monthAndYearFormat'               => 'month_year',
		'dateTimeSeparator'                => 'datetime_separator',
		'timeRangeSeparator'               => 'time_range_separator',
		'multiDayCutoff'                   => 'multiday_cutoff',
		'embedGoogleMaps'                  => 'embed_maps',
		'embedGoogleMapsZoom'              => 'maps_zoom',
		'tribe_events_timezone_mode'       => 'timezone_mode',
		'tribe_events_timezones_show_zone' => 'show_timezone',
		'disable_metabox_custom_fields'    => 'custom_fields_box', // TEC's label: "Show Custom Fields metabox".
	);

	/**
	 * TEC stores the compact date format as an index into this list.
	 *
	 * @var string[]
	 */
	const DATEPICKER = array( 'Y-m-d', 'n/j/Y', 'm/d/Y', 'j/n/Y', 'd/m/Y', 'n-j-Y', 'm-d-Y', 'j-n-Y', 'd-m-Y', 'Y.m.d', 'm.d.Y', 'd.m.Y' );

	/**
	 * Views Standalone provides (D-10).
	 *
	 * @var string[]
	 */
	const VIEWS = array( 'list', 'month', 'day' );

	/**
	 * Work out the import (pure: no reads, no writes).
	 *
	 * @param array  $tec         TEC's saved option.
	 * @param string $default_key TEC's bundled Google Maps key, never copied ('' if unknown).
	 * @return array{values: array, skipped: array<string,string>} `values` are
	 *               sanitized Standalone settings (unprefixed keys); `skipped` maps a
	 *               TEC setting to the reason it was not copied.
	 */
	public static function map( array $tec, $default_key = '' ) {
		$raw     = array();
		$skipped = array();

		foreach ( self::DIRECT as $from => $to ) {
			if ( array_key_exists( $from, $tec ) ) {
				$raw[ $to ] = $tec[ $from ];
			}
		}

		// Events per page: TEC reads posts_per_page first, then postsPerPage.
		foreach ( array( 'posts_per_page', 'postsPerPage' ) as $from ) {
			if ( isset( $tec[ $from ] ) && '' !== (string) $tec[ $from ] ) {
				$raw['events_per_page'] = $tec[ $from ];
				break;
			}
		}

		if ( array_key_exists( 'reverseCurrencyPosition', $tec ) ) {
			$raw['currency_position'] = self::truthy( $tec['reverseCurrencyPosition'] ) ? 'postfix' : 'prefix';
		}

		if ( isset( $tec['tribeEnableViews'] ) ) {
			$views = array_values( array_map( 'strval', (array) $tec['tribeEnableViews'] ) );
			$kept  = array_values( array_intersect( $views, Frontend\View::slugs() ) );
			$lost  = array_diff( $views, Frontend\View::slugs() );
			if ( $kept ) {
				$raw['enabled_views'] = $kept;
			}
			if ( $lost ) {
				/* translators: %s: view names */
				$skipped['tribeEnableViews'] = sprintf( __( 'Not available in Standalone: %s view.', 'eventful' ), implode( ', ', $lost ) );
			}
		}

		if ( isset( $tec['viewOption'] ) ) {
			$view = (string) $tec['viewOption'];
			if ( in_array( $view, Frontend\View::slugs(), true ) ) {
				$raw['default_view'] = $view;
			} else {
				/* translators: %s: view name */
				$skipped['viewOption'] = sprintf( __( 'Default view "%s" is not available in Standalone; the list view is used.', 'eventful' ), $view );
			}
		}

		if ( isset( $tec['datepickerFormat'] ) ) {
			$i = (string) $tec['datepickerFormat'];
			if ( ctype_digit( $i ) && isset( self::DATEPICKER[ (int) $i ] ) ) {
				$raw['datepicker'] = self::DATEPICKER[ (int) $i ];
			} else {
				$skipped['datepickerFormat'] = __( 'Unknown compact date format; the default is used.', 'eventful' );
			}
		}

		if ( isset( $tec['remove_event_end_time'] ) ) {
			$raw['hide_end_time'] = array_map(
				static function ( $v ) {
					return 'single-event' === $v ? 'single' : $v;
				},
				array_values( (array) $tec['remove_event_end_time'] )
			);
		}

		// stylesheet_mode (TEC 5.x+): tribe | skeleton. Older sites: stylesheetOption.
		$style = isset( $tec['stylesheet_mode'] ) && '' !== $tec['stylesheet_mode'] ? $tec['stylesheet_mode'] : ( isset( $tec['stylesheetOption'] ) ? $tec['stylesheetOption'] : null );
		if ( null !== $style ) {
			$raw['stylesheet'] = 'skeleton' === $style ? 'minimal' : 'full';
		}

		if ( isset( $tec['google_maps_js_api_key'] ) && '' !== trim( (string) $tec['google_maps_js_api_key'] ) ) {
			$key = trim( (string) $tec['google_maps_js_api_key'] );
			if ( '' === $default_key ) {
				$skipped['google_maps_js_api_key'] = __( 'The Google Maps API key was not copied (The Events Calendar is not active, so it could not be checked). Add your own key in the Events settings.', 'eventful' );
			} elseif ( $default_key === $key ) {
				$skipped['google_maps_js_api_key'] = __( 'The Events Calendar\'s built-in Google Maps key is not copied; maps use the basic embed. Add your own key in the Events settings.', 'eventful' );
			} else {
				$raw['maps_api_key'] = $key;
			}
		}

		/**
		 * More settings to import from The Events Calendar's option (an edition's own).
		 *
		 * @param array $raw      Standalone setting => value (before sanitizing).
		 * @param array $tec      The Events Calendar's option.
		 * @param array $skipped  Skipped so far.
		 */
		$raw   = (array) apply_filters( 'eventful_settings_import', $raw, $tec, $skipped );
		$clean = Settings::sanitize( $raw );
		return array(
			'values'  => array_intersect_key( $clean, $raw ),
			'skipped' => $skipped,
		);
	}

	/**
	 * The import for this site, from TEC's saved option.
	 *
	 * @return array{values: array, skipped: array<string,string>, changes: array}
	 *               `changes`: Standalone setting => [ current, imported ] where they differ.
	 */
	public static function plan() {
		$tec     = get_option( self::TEC_OPTION, array() );
		$default = class_exists( '\Tribe__Events__Google__Maps_API_Key', false ) ? (string) \Tribe__Events__Google__Maps_API_Key::$default_api_key : '';
		$plan    = self::map( is_array( $tec ) ? $tec : array(), $default );
		$current = Settings::all();
		$changes = array();
		foreach ( $plan['values'] as $key => $value ) {
			if ( $current[ $key ] !== $value ) {
				$changes[ $key ] = array( $current[ $key ], $value );
			}
		}
		$plan['changes'] = $changes;
		return $plan;
	}

	/**
	 * Write the import into `eventful_settings`. Never touches TEC's option.
	 *
	 * @return array{imported: string[], previous: array, skipped: array<string,string>}
	 *               `previous`: the `ev_*` values that were replaced or absent (null).
	 */
	public static function run() {
		$plan  = self::plan();
		$saved = get_option( Settings::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$prev  = array();
		foreach ( $plan['values'] as $key => $value ) {
			$opt          = Settings::PREFIX . $key;
			$prev[ $key ] = array_key_exists( $opt, $saved ) ? $saved[ $opt ] : null;
			$saved[ $opt ] = $value;
		}
		if ( $plan['values'] ) {
			update_option( Settings::OPTION, $saved );
			Settings::flush();
			update_option( 'eventful_rewrite_flush', 1 );
		}
		return array(
			'imported' => array_keys( $plan['values'] ),
			'previous' => $prev,
			'skipped'  => $plan['skipped'],
		);
	}

	/**
	 * TEC's checkbox values: true/false, "1"/"0", "yes", "on".
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	private static function truthy( $v ) {
		return is_bool( $v ) ? $v : in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
