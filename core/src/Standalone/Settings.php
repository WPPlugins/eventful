<?php
/**
 * Standalone event settings (D-18, revised in 5.5): stored in the plugin's
 * `eventful_settings` option under `ev_`-prefixed keys, so they live on the
 * existing Eventful → Settings screen (section: Standalone\Admin\Settings_Section).
 * Defaults match what The Events Calendar ships. Read only in Standalone mode;
 * every read is sanitized.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	const OPTION = 'eventful_settings';
	const PREFIX = 'ev_';

	/**
	 * Per-request cache of all().
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Defaults (match TEC free's out-of-the-box behavior).
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'events_slug'          => 'events',
			'single_slug'          => 'event',
			'show_in_main_loop'    => false,
			'stylesheet'           => 'full',
			'enabled_views'        => array( 'list', 'month', 'day' ),
			'default_view'         => 'list',
			'month_events_per_day' => 3,
			'events_per_page'      => 12,
			'show_comments'        => false,
			'disable_events_bar'   => false,
			'before_html'          => '',
			'after_html'           => '',
			'currency_symbol'      => '$',
			'currency_code'        => 'USD',
			'currency_position'    => 'prefix',
			'date_with_year'       => 'F j, Y',
			'date_without_year'    => 'F j',
			'month_year'           => 'F Y',
			'datepicker'           => 'Y-m-d',
			'datetime_separator'   => ' @ ',
			'time_range_separator' => ' - ',
			'multiday_cutoff'      => '00:00',
			'hide_end_time'        => array(),
			'embed_maps'           => true,
			'maps_zoom'            => 10,
			'timezone_mode'        => 'event',
			'show_timezone'        => false,
			'custom_fields_box'    => false,
			'maps_api_key'         => '',
		);
		/**
		 * Standalone settings defaults. Eventful Pro adds its own keys here
		 * (stored in the same option, with the same prefix).
		 *
		 * @param array $defaults Key (without prefix) => default value.
		 */
		return (array) apply_filters( 'eventful_standalone_settings_defaults', $defaults );
	}

	/**
	 * All settings (defaults merged with saved values).
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved = get_option( self::OPTION, array() );
			$mine  = array();
			foreach ( is_array( $saved ) ? $saved : array() as $key => $value ) {
				if ( is_string( $key ) && 0 === strpos( $key, self::PREFIX ) ) {
					$mine[ substr( $key, strlen( self::PREFIX ) ) ] = $value;
				}
			}
			self::$cache = self::sanitize( $mine );
		}
		return self::$cache;
	}

	/**
	 * Forget the cached values (after the option changes).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitize a full settings array (used by the settings screen).
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$def = self::defaults();
		$out = array();
		foreach ( $def as $key => $default ) {
			if ( ! array_key_exists( $key, $in ) ) {
				$out[ $key ] = $default;
				continue;
			}
			$val = $in[ $key ];
			switch ( $key ) {
				case 'events_slug':
				case 'single_slug':
					$val = sanitize_title( (string) $val );
					$val = '' === $val ? $default : $val;
					break;
				case 'enabled_views':
				case 'hide_end_time':
					$val = array_values( array_intersect( array_map( 'sanitize_key', (array) $val ), array_merge( Frontend\View::slugs(), array( 'single' ) ) ) );
					if ( 'enabled_views' === $key && ! $val ) {
						$val = $default;
					}
					break;
				case 'default_view':
					$val = in_array( $val, Frontend\View::slugs(), true ) ? $val : $default;
					break;
				case 'stylesheet':
					$val = in_array( $val, array( 'full', 'minimal' ), true ) ? $val : $default;
					break;
				case 'currency_position':
					$val = in_array( $val, array( 'prefix', 'postfix' ), true ) ? $val : $default;
					break;
				case 'timezone_mode':
					$val = in_array( $val, array( 'event', 'site' ), true ) ? $val : $default;
					break;
				case 'month_events_per_day':
				case 'events_per_page':
					$val = max( 1, min( 100, absint( $val ) ) );
					break;
				case 'maps_zoom':
					$val = max( 1, min( 21, absint( $val ) ) );
					break;
				case 'before_html':
				case 'after_html':
					$val = wp_kses_post( (string) $val );
					break;
				case 'multiday_cutoff':
					$val = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $val ) ? $val : $default;
					break;
				case 'datetime_separator':
				case 'time_range_separator':
					// Keep one space on each side where given: " @ " must not become "@".
					$raw  = (string) $val;
					$core = sanitize_text_field( $raw );
					if ( '' === $core ) {
						$val = '' === $raw ? $default : ' ';
						break;
					}
					$val = ( preg_match( '/^\s/', $raw ) ? ' ' : '' ) . $core . ( preg_match( '/\s$/', $raw ) ? ' ' : '' );
					break;
				default:
					$val = is_bool( $default ) ? self::to_bool( $val ) : sanitize_text_field( (string) $val );
			}
			$out[ $key ] = $val;
		}
		/**
		 * Sanitized Standalone settings. A key added by the defaults filter
		 * arrives here with the generic treatment (bool or one line of text);
		 * its owner re-sanitizes it from the raw input.
		 *
		 * @param array $out Sanitized values.
		 * @param array $in  Raw values (without prefix).
		 */
		return (array) apply_filters( 'eventful_standalone_settings_sanitize', $out, $in );
	}

	/**
	 * The Events Calendar option names → Standalone values, so code that asks
	 * for a calendar option (Events::option()) works in Standalone.
	 *
	 * @param string $tec_name TEC option name.
	 * @param mixed  $default  Fallback.
	 * @return mixed
	 */
	public static function tec_option( $tec_name, $default = '' ) {
		$map = array(
			'eventsSlug'               => 'events_slug',
			'singleEventSlug'          => 'single_slug',
			'showEventsInMainLoop'     => 'show_in_main_loop',
			'postsPerPage'             => 'events_per_page',
			'posts_per_page'           => 'events_per_page',
			'monthEventAmount'         => 'month_events_per_day',
			'showComments'             => 'show_comments',
			'tribeDisableTribeBar'     => 'disable_events_bar',
			'viewOption'               => 'default_view',
			'tribeEnableViews'         => 'enabled_views',
			'defaultCurrencySymbol'    => 'currency_symbol',
			'defaultCurrencyCode'      => 'currency_code',
			'dateWithYearFormat'       => 'date_with_year',
			'dateWithoutYearFormat'    => 'date_without_year',
			'monthAndYearFormat'       => 'month_year',
			'datepickerFormat'         => 'datepicker',
			'dateTimeSeparator'        => 'datetime_separator',
			'timeRangeSeparator'       => 'time_range_separator',
			'multiDayCutoff'           => 'multiday_cutoff',
			'embedGoogleMaps'          => 'embed_maps',
			'embedGoogleMapsZoom'      => 'maps_zoom',
			'tribeEventsBeforeHTML'    => 'before_html',
			'tribeEventsAfterHTML'     => 'after_html',
			'tribe_events_timezone_mode'       => 'timezone_mode',
			'tribe_events_timezones_show_zone' => 'show_timezone',
		);
		if ( 'reverseCurrencyPosition' === $tec_name ) {
			return 'postfix' === self::get( 'currency_position' );
		}
		if ( 'hideSubsequentRecurrencesDefault' === $tec_name ) {
			// Eventful Pro's "Condense events in series" (D-82); false without it.
			return (bool) self::get( 'series_condense', false );
		}
		return isset( $map[ $tec_name ] ) ? self::get( $map[ $tec_name ], $default ) : $default;
	}

	/**
	 * Settings-screen booleans arrive as true/false, "1"/"0" or "true"/"false".
	 *
	 * @param mixed $val Value.
	 * @return bool
	 */
	private static function to_bool( $val ) {
		return is_bool( $val ) ? $val : in_array( strtolower( trim( (string) $val ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
