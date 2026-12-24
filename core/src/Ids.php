<?php
/**
 * The identifier map: every post type, taxonomy and meta key name Eventful
 * uses for event data. No other code may hard-code these (D-15, D-38).
 *
 * Two name sets exist (D-38):
 *  - TEC:      The Events Calendar's names. Used in TEC mode (addon mode),
 *              where Eventful only reads TEC's data, and by code that reads
 *              TEC data on purpose (Compatibility scan, migration source).
 *  - EVENTFUL: Eventful's own names. Used in Standalone mode, where Eventful
 *              registers and owns its own post types, taxonomy and meta.
 *              A switch from TEC COPIES the data into these names
 *              (Standalone\Migration\Engine); TEC's rows are never changed.
 *
 *     Ids::EVENT()          // name in the active set (follows the provider)
 *     Ids::tec( 'EVENT' )   // always The Events Calendar's name
 *     Ids::eventful( 'EVENT' ) // always Eventful's name
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	// The unit tests in tools/tests load this file without WordPress.
	if ( ! defined( 'EVENTFUL_CORE_TESTING' ) ) {
		exit;
	}
}

/**
 * @method static string EVENT()
 * @method static string VENUE()
 * @method static string ORGANIZER()
 * @method static string CATEGORY()
 * @method static string TAG()
 * @method static string META_START()
 * @method static string META_END()
 * @method static string META_START_UTC()
 * @method static string META_END_UTC()
 * @method static string META_DURATION()
 * @method static string META_ALL_DAY()
 * @method static string META_TIMEZONE()
 * @method static string META_TIMEZONE_ABBR()
 * @method static string META_VENUE_ID()
 * @method static string META_ORGANIZER_ID()
 * @method static string META_COST()
 * @method static string META_COST_MIN()
 * @method static string META_COST_MAX()
 * @method static string META_CURRENCY_SYMBOL()
 * @method static string META_CURRENCY_CODE()
 * @method static string META_CURRENCY_POSITION()
 * @method static string META_URL()
 * @method static string META_SHOW_MAP()
 * @method static string META_SHOW_MAP_LINK()
 * @method static string META_HIDE_FROM_LISTS()
 * @method static string META_FEATURED()
 * @method static string META_ORIGIN()
 * @method static string META_STATUS()
 * @method static string META_STATUS_REASON()
 * @method static string VENUE_LAT()
 * @method static string VENUE_LNG()
 * @method static string META_IS_VIRTUAL()
 * @method static string META_VIRTUAL_TYPE()
 * @method static string META_VIRTUAL_URL()
 * @method static string META_VIRTUAL_EMBED()
 * @method static string META_VIRTUAL_BUTTON()
 * @method static string META_VIRTUAL_BUTTON_TEXT()
 * @method static string META_VIRTUAL_SHOW_AT()
 * @method static string META_VIRTUAL_SHOW_TO()
 * @method static string META_VIRTUAL_SHOW_ON_EVENT()
 * @method static string META_VIRTUAL_SHOW_ON_VIEWS()
 * @method static string VENUE_ADDRESS()
 * @method static string VENUE_CITY()
 * @method static string VENUE_STATE_PROVINCE()
 * @method static string VENUE_STATE()
 * @method static string VENUE_PROVINCE()
 * @method static string VENUE_ZIP()
 * @method static string VENUE_COUNTRY()
 * @method static string VENUE_PHONE()
 * @method static string VENUE_URL()
 * @method static string VENUE_SHOW_MAP()
 * @method static string VENUE_SHOW_MAP_LINK()
 * @method static string ORGANIZER_EMAIL()
 * @method static string ORGANIZER_WEBSITE()
 * @method static string ORGANIZER_PHONE()
 * @method static string SERIES()
 * @method static string SERIES_SHOW_TITLE()
 */
final class Ids {

	const SET_TEC      = 'tec';
	const SET_EVENTFUL = 'eventful';

	/**
	 * The Events Calendar's names.
	 */
	const TEC = array(
		// Post types.
		'EVENT'                  => 'tribe_events',
		'VENUE'                  => 'tribe_venue',
		'ORGANIZER'              => 'tribe_organizer',
		'SERIES'                 => 'tribe_event_series',
		// Taxonomies.
		'CATEGORY'               => 'tribe_events_cat',
		'TAG'                    => 'post_tag',
		'VENUE_CATEGORY'         => 'tec_venue_category',
		'ORGANIZER_CATEGORY'     => 'tec_organizer_category',
		// Event meta.
		'META_START'             => '_EventStartDate',
		'META_END'               => '_EventEndDate',
		'META_START_UTC'         => '_EventStartDateUTC',
		'META_END_UTC'           => '_EventEndDateUTC',
		'META_DURATION'          => '_EventDuration',
		'META_ALL_DAY'           => '_EventAllDay',
		'META_TIMEZONE'          => '_EventTimezone',
		'META_TIMEZONE_ABBR'     => '_EventTimezoneAbbr',
		'META_VENUE_ID'          => '_EventVenueID',
		'META_ORGANIZER_ID'      => '_EventOrganizerID',
		'META_COST'              => '_EventCost',
		'META_COST_MIN'          => '_EventCostMin',
		'META_COST_MAX'          => '_EventCostMax',
		'META_CURRENCY_SYMBOL'   => '_EventCurrencySymbol',
		'META_CURRENCY_CODE'     => '_EventCurrencyCode',
		'META_CURRENCY_POSITION' => '_EventCurrencyPosition',
		'META_URL'               => '_EventURL',
		'META_SHOW_MAP'          => '_EventShowMap',
		'META_SHOW_MAP_LINK'     => '_EventShowMapLink',
		'META_HIDE_FROM_LISTS'   => '_EventHideFromUpcoming',
		'META_FEATURED'          => '_tribe_featured',
		'META_ORIGIN'            => '_EventOrigin',
		'META_STATUS'            => '_tribe_events_status',
		'META_STATUS_REASON'     => '_tribe_events_status_reason',
		'META_IS_VIRTUAL'        => '_tribe_events_is_virtual',
		// The Events Calendar Pro's virtual events (D-74): not REST meta (the link is private).
		'META_VIRTUAL_TYPE'      => '_tribe_virtual_events_type',
		'META_VIRTUAL_URL'       => '_tribe_events_virtual_url',
		'META_VIRTUAL_EMBED'     => '_tribe_events_virtual_embed_video',
		'META_VIRTUAL_BUTTON'    => '_tribe_events_virtual_linked_button',
		'META_VIRTUAL_BUTTON_TEXT' => '_tribe_events_virtual_linked_button_text',
		'META_VIRTUAL_SHOW_AT'   => '_tribe_events_virtual_show_embed_at',
		'META_VIRTUAL_SHOW_TO'   => '_tribe_events_virtual_show_embed_to',
		'META_VIRTUAL_SHOW_ON_EVENT' => '_tribe_events_virtual_show_on_event',
		'META_VIRTUAL_SHOW_ON_VIEWS' => '_tribe_events_virtual_show_on_views',
		// Venue meta.
		'VENUE_ADDRESS'          => '_VenueAddress',
		'VENUE_CITY'             => '_VenueCity',
		'VENUE_STATE_PROVINCE'   => '_VenueStateProvince',
		'VENUE_STATE'            => '_VenueState',
		'VENUE_PROVINCE'         => '_VenueProvince',
		'VENUE_ZIP'              => '_VenueZip',
		'VENUE_COUNTRY'          => '_VenueCountry',
		'VENUE_PHONE'            => '_VenuePhone',
		'VENUE_URL'              => '_VenueURL',
		'VENUE_SHOW_MAP'         => '_VenueShowMap',
		'VENUE_SHOW_MAP_LINK'    => '_VenueShowMapLink',
		// The Events Calendar Pro's venue coordinates (D-75: location search).
		'VENUE_LAT'              => '_VenueLat',
		'VENUE_LNG'              => '_VenueLng',
		// Organizer meta.
		'ORGANIZER_EMAIL'        => '_OrganizerEmail',
		'ORGANIZER_WEBSITE'      => '_OrganizerWebsite',
		'ORGANIZER_PHONE'        => '_OrganizerPhone',
		// Series meta (The Events Calendar Pro).
		'SERIES_SHOW_TITLE'      => '_tec-series-show-title',
	);

	/**
	 * Eventful's own names (Standalone). Same keys as TEC.
	 */
	const EVENTFUL = array(
		'EVENT'                  => 'eventful_events',
		'VENUE'                  => 'eventful_venue',
		'ORGANIZER'              => 'eventful_organizer',
		'SERIES'                 => 'eventful_series',
		'CATEGORY'               => 'eventful_events_cat',
		'TAG'                    => 'post_tag',
		'VENUE_CATEGORY'         => 'eventful_venue_category',
		'ORGANIZER_CATEGORY'     => 'eventful_organizer_category',
		'META_START'             => '_eventful_start_date',
		'META_END'               => '_eventful_end_date',
		'META_START_UTC'         => '_eventful_start_date_utc',
		'META_END_UTC'           => '_eventful_end_date_utc',
		'META_DURATION'          => '_eventful_duration',
		'META_ALL_DAY'           => '_eventful_all_day',
		'META_TIMEZONE'          => '_eventful_timezone',
		'META_TIMEZONE_ABBR'     => '_eventful_timezone_abbr',
		'META_VENUE_ID'          => '_eventful_venue_id',
		'META_ORGANIZER_ID'      => '_eventful_organizer_id',
		'META_COST'              => '_eventful_cost',
		'META_COST_MIN'          => '_eventful_cost_min',
		'META_COST_MAX'          => '_eventful_cost_max',
		'META_CURRENCY_SYMBOL'   => '_eventful_currency_symbol',
		'META_CURRENCY_CODE'     => '_eventful_currency_code',
		'META_CURRENCY_POSITION' => '_eventful_currency_position',
		'META_URL'               => '_eventful_url',
		'META_SHOW_MAP'          => '_eventful_show_map',
		'META_SHOW_MAP_LINK'     => '_eventful_show_map_link',
		'META_HIDE_FROM_LISTS'   => '_eventful_hide_from_upcoming',
		'META_FEATURED'          => '_eventful_featured',
		'META_ORIGIN'            => '_eventful_origin',
		'META_STATUS'            => '_eventful_status',
		'META_STATUS_REASON'     => '_eventful_status_reason',
		'META_IS_VIRTUAL'        => '_eventful_is_virtual',
		'META_VIRTUAL_TYPE'      => '_eventful_virtual_type',
		'META_VIRTUAL_URL'       => '_eventful_virtual_url',
		'META_VIRTUAL_EMBED'     => '_eventful_virtual_embed',
		'META_VIRTUAL_BUTTON'    => '_eventful_virtual_button',
		'META_VIRTUAL_BUTTON_TEXT' => '_eventful_virtual_button_text',
		'META_VIRTUAL_SHOW_AT'   => '_eventful_virtual_show_at',
		'META_VIRTUAL_SHOW_TO'   => '_eventful_virtual_show_to',
		'META_VIRTUAL_SHOW_ON_EVENT' => '_eventful_virtual_show_on_event',
		'META_VIRTUAL_SHOW_ON_VIEWS' => '_eventful_virtual_show_on_views',
		'VENUE_ADDRESS'          => '_eventful_venue_address',
		'VENUE_CITY'             => '_eventful_venue_city',
		'VENUE_STATE_PROVINCE'   => '_eventful_venue_state_province',
		'VENUE_STATE'            => '_eventful_venue_state',
		'VENUE_PROVINCE'         => '_eventful_venue_province',
		'VENUE_ZIP'              => '_eventful_venue_zip',
		'VENUE_COUNTRY'          => '_eventful_venue_country',
		'VENUE_PHONE'            => '_eventful_venue_phone',
		'VENUE_URL'              => '_eventful_venue_url',
		'VENUE_SHOW_MAP'         => '_eventful_venue_show_map',
		'VENUE_SHOW_MAP_LINK'    => '_eventful_venue_show_map_link',
		'VENUE_LAT'              => '_eventful_venue_lat',
		'VENUE_LNG'              => '_eventful_venue_lng',
		'ORGANIZER_EMAIL'        => '_eventful_organizer_email',
		'ORGANIZER_WEBSITE'      => '_eventful_organizer_website',
		'ORGANIZER_PHONE'        => '_eventful_organizer_phone',
		'SERIES_SHOW_TITLE'      => '_eventful_series_show_title',
	);

	/**
	 * TEC-only names Eventful reads for detection (no Eventful equivalent:
	 * the recurrence rules are converted by the migration, D-72).
	 */
	const TEC_ONLY = array(
		'META_RECURRENCE' => '_EventRecurrence',
	);

	/**
	 * Forced set (tests, migration), or null to follow the provider.
	 *
	 * @var string|null
	 */
	private static $forced = null;

	/**
	 * Memoized active set.
	 *
	 * @var string|null
	 */
	private static $active = null;

	/**
	 * Ids::EVENT() etc.: the name in the active set.
	 *
	 * @param string $name Key.
	 * @param array  $args Unused.
	 * @return string
	 */
	public static function __callStatic( $name, $args ) {
		return self::get( $name );
	}

	/**
	 * Name in the active set.
	 *
	 * @param string $name Key (e.g. 'EVENT').
	 * @return string
	 */
	public static function get( $name ) {
		return self::in( self::active_set(), $name );
	}

	/**
	 * Name in a given set.
	 *
	 * @param string $set  tec|eventful.
	 * @param string $name Key.
	 * @return string
	 * @throws \InvalidArgumentException Unknown key.
	 */
	public static function in( $set, $name ) {
		$map = self::SET_EVENTFUL === $set ? self::EVENTFUL : self::TEC;
		if ( isset( $map[ $name ] ) ) {
			return $map[ $name ];
		}
		if ( self::SET_TEC === $set && isset( self::TEC_ONLY[ $name ] ) ) {
			return self::TEC_ONLY[ $name ];
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a developer error with a key from our own code; also runs without WordPress in the unit tests.
		throw new \InvalidArgumentException( 'Unknown Eventful identifier: ' . $name );
	}

	/**
	 * The Events Calendar's name (always).
	 *
	 * @param string $name Key.
	 * @return string
	 */
	public static function tec( $name ) {
		return self::in( self::SET_TEC, $name );
	}

	/**
	 * Eventful's own name (always).
	 *
	 * @param string $name Key.
	 * @return string
	 */
	public static function eventful( $name ) {
		return self::in( self::SET_EVENTFUL, $name );
	}

	/**
	 * The active set: eventful when Standalone is the selected provider,
	 * tec otherwise (tec, pending, unclassified).
	 *
	 * @return string
	 */
	public static function active_set() {
		if ( null !== self::$forced ) {
			return self::$forced;
		}
		if ( null === self::$active ) {
			self::$active = ( function_exists( 'get_option' ) && class_exists( __NAMESPACE__ . '\\Mode' ) && Mode::STANDALONE === Mode::provider() ) ? self::SET_EVENTFUL : self::SET_TEC;
		}
		return self::$active;
	}

	/**
	 * Force a set (null = follow the provider again). Tests and tools only.
	 *
	 * @param string|null $set tec|eventful|null.
	 * @return void
	 */
	public static function force( $set ) {
		self::$forced = in_array( $set, array( self::SET_TEC, self::SET_EVENTFUL ), true ) ? $set : null;
	}

	/**
	 * Forget the memoized active set (provider changes).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$active = null;
	}

	/**
	 * Translate a stored identifier from the other set into the given set
	 * (default: the active set). Any other value is returned unchanged.
	 * Used for saved layout configuration (Saved_Config).
	 *
	 * @param mixed       $value Value.
	 * @param string|null $to    Target set.
	 * @return mixed
	 */
	public static function translate( $value, $to = null ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		$to   = null === $to ? self::active_set() : $to;
		$from = self::SET_EVENTFUL === $to ? self::TEC : self::EVENTFUL;
		$key  = array_search( $value, $from, true );
		if ( false === $key ) {
			return $value;
		}
		return self::in( $to, $key );
	}

	/**
	 * Key names (EVENT, META_START, …) of a group.
	 *
	 * @param string $group event|venue|organizer.
	 * @return string[]
	 */
	public static function group( $group ) {
		$names = array();
		foreach ( array_keys( self::TEC ) as $name ) {
			if ( 'event' === $group && 0 === strpos( $name, 'META_' ) ) {
				$names[] = $name;
			} elseif ( 'venue' === $group && 0 === strpos( $name, 'VENUE_' ) ) {
				$names[] = $name;
			} elseif ( 'organizer' === $group && 0 === strpos( $name, 'ORGANIZER_' ) ) {
				$names[] = $name;
			} elseif ( 'series' === $group && 0 === strpos( $name, 'SERIES_' ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Every event meta key Standalone reads or writes and exposes as REST
	 * meta. Not the virtual-event keys (META_IS_VIRTUAL, META_VIRTUAL_*,
	 * D-74): copied by the migration, edited by Eventful Pro, and the
	 * meeting link must not be readable by everyone.
	 *
	 * @param string|null $set Set (default active).
	 * @return string[]
	 */
	public static function event_meta_keys( $set = null ) {
		$set  = null === $set ? self::active_set() : $set;
		$keys = array();
		foreach ( self::group( 'event' ) as $name ) {
			if ( 'META_IS_VIRTUAL' !== $name && 0 !== strpos( $name, 'META_VIRTUAL_' ) ) {
				$keys[] = self::in( $set, $name );
			}
		}
		return $keys;
	}

	/**
	 * Venue meta keys.
	 *
	 * @param string|null $set Set (default active).
	 * @return string[]
	 */
	public static function venue_meta_keys( $set = null ) {
		$set = null === $set ? self::active_set() : $set;
		return array_map(
			static function ( $name ) use ( $set ) {
				return self::in( $set, $name );
			},
			self::group( 'venue' )
		);
	}

	/**
	 * Organizer meta keys.
	 *
	 * @param string|null $set Set (default active).
	 * @return string[]
	 */
	public static function organizer_meta_keys( $set = null ) {
		$set = null === $set ? self::active_set() : $set;
		return array_map(
			static function ( $name ) use ( $set ) {
				return self::in( $set, $name );
			},
			self::group( 'organizer' )
		);
	}

	/**
	 * Literal value => key name, both sets, used by the identifier lint
	 * (tools/tests/ids-lint.php) to find hard-coded identifiers.
	 *
	 * @return array<string,string>
	 */
	public static function literal_map() {
		$map = array();
		foreach ( array( self::TEC, self::TEC_ONLY, self::EVENTFUL ) as $set ) {
			foreach ( $set as $name => $value ) {
				$map[ $value ] = $name;
			}
		}
		return $map;
	}
}
