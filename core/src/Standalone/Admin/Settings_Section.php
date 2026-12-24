<?php
/**
 * The "Events" section of Eventful → Settings in Standalone mode (5.5).
 *
 * Every setting The Events Calendar's free plugin offers that changes how
 * events behave or display, as a schema section for the plugin's settings
 * screen. Values are stored in `eventful_settings` under `ev_`-prefixed
 * keys (D-18 revised) and read back through Standalone\Settings, which
 * sanitizes them again on every read.
 *
 * The section is added only while Standalone owns the event data, so TEC
 * mode output and settings stay exactly as they were.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings_Section {

	/**
	 * Whether the section should be shown.
	 *
	 * @return bool
	 */
	public static function applies() {
		return Mode::standalone_owns_data();
	}

	/** The parent section's id: `?section=events` opens its first sub-tab. */
	const PARENT = 'events';

	/**
	 * The section definitions for SchemaRegistry::createSection(), in order:
	 * the "Events" parent (a collapsible group in the settings rail, no fields
	 * of its own) and its sub-tabs General, Display, Date and Time, Currency
	 * and Maps. Clicking the group opens General.
	 *
	 * @return array[]
	 */
	public static function sections() {
		$d     = Settings::defaults();
		$p     = Settings::PREFIX;
		$views = array();
		foreach ( \ThemeAtelier\EventfulCore\Standalone\Frontend\View::slugs() as $view ) {
			$views[ $view ] = \ThemeAtelier\EventfulCore\Standalone\Frontend\View::label( $view );
		}
		$sw    = static function ( $key, $title, $help = '' ) use ( $d, $p ) {
			return array(
				'id'         => $p . $key,
				'type'       => 'switcher',
				'title'      => $title,
				'title_help' => '' === $help ? '' : '<div class="eventful-info-desc">' . esc_html( $help ) . '</div>',
				'text_on'    => __( 'Yes', 'eventful' ),
				'text_off'   => __( 'No', 'eventful' ),
				'text_width' => 70,
				'default'    => (bool) $d[ $key ],
			);
		};
		$text  = static function ( $key, $title, $help = '' ) use ( $d, $p ) {
			return array(
				'id'       => $p . $key,
				'type'     => 'text',
				'title'    => $title,
				'subtitle' => $help,
				'default'  => (string) $d[ $key ],
			);
		};

		$sub = static function ( $id, $title, $icon, array $fields ) {
			return array(
				'id'     => $id,
				'parent' => self::PARENT,
				'title'  => $title,
				'icon'   => $icon,
				'fields' => $fields,
			);
		};

		$sections = array(
			array(
				'id'    => self::PARENT,
				'title' => __( 'Events', 'eventful' ),
				'icon'  => 'icofont-calendar',
			),
			$sub( 'events_general', __( 'General', 'eventful' ), 'icofont-settings', array(
					$text( 'events_slug', __( 'Events URL slug', 'eventful' ), __( 'The address of the calendar, e.g. /events/. Changing it changes every event listing URL.', 'eventful' ) ),
					$text( 'single_slug', __( 'Single event URL slug', 'eventful' ), __( 'Used in each event\'s address, e.g. /event/my-event/.', 'eventful' ) ),
					$sw( 'show_in_main_loop', __( 'Include events in the main blog loop', 'eventful' ), __( 'Show events with your posts on the blog page.', 'eventful' ) ),
					$sw( 'show_comments', __( 'Show comments', 'eventful' ), __( 'Enable comments on single event pages.', 'eventful' ) ),
					$sw( 'custom_fields_box', __( 'Custom fields box', 'eventful' ), __( 'Show the WordPress custom fields box on the event editor.', 'eventful' ) ),
				) ),
			$sub( 'events_display', __( 'Display', 'eventful' ), 'icofont-eye', array(
					array(
						'id'      => $p . 'stylesheet',
						'type'    => 'button_set',
						'title'   => __( 'Default stylesheet', 'eventful' ),
						'options' => array(
							'full'    => __( 'Full styles', 'eventful' ),
							'minimal' => __( 'Minimal (layout only)', 'eventful' ),
						),
						'default' => $d['stylesheet'],
					),
					array(
						'id'       => $p . 'enabled_views',
						'type'     => 'select',
						'multiple' => true,
						'title'    => __( 'Enabled views', 'eventful' ),
						'options'  => $views,
						'default'  => $d['enabled_views'],
					),
					array(
						'id'      => $p . 'default_view',
						'type'    => 'select',
						'title'   => __( 'Default view', 'eventful' ),
						'options' => $views,
						'default' => $d['default_view'],
					),
					array(
						'id'      => $p . 'events_per_page',
						'type'    => 'number',
						'title'   => __( 'Events per page', 'eventful' ),
						'min'     => 1,
						'max'     => 100,
						'default' => (string) $d['events_per_page'],
					),
					array(
						'id'       => $p . 'month_events_per_day',
						'type'     => 'number',
						'title'    => __( 'Month view events per day', 'eventful' ),
						'subtitle' => __( 'Extra events show as a "+ more" link.', 'eventful' ),
						'min'      => 1,
						'max'      => 100,
						'default'  => (string) $d['month_events_per_day'],
					),
					$sw( 'disable_events_bar', __( 'Disable the events bar', 'eventful' ), __( 'Hide the search, date and view switcher above the calendar views.', 'eventful' ) ),
					array(
						'id'       => $p . 'hide_end_time',
						'type'     => 'select',
						'multiple' => true,
						'title'    => __( 'Remove event end time', 'eventful' ),
						'subtitle' => __( 'Show only the start time in these views.', 'eventful' ),
						'options'  => $views + array( 'single' => __( 'Single event', 'eventful' ) ),
						'default'  => $d['hide_end_time'],
					),
					array(
						'id'       => $p . 'before_html',
						'type'     => 'wp_editor',
						'title'    => __( 'HTML before event content', 'eventful' ),
						'subtitle' => __( 'Shown above the calendar views and single events.', 'eventful' ),
						'default'  => $d['before_html'],
					),
					array(
						'id'       => $p . 'after_html',
						'type'     => 'wp_editor',
						'title'    => __( 'HTML after event content', 'eventful' ),
						'default'  => $d['after_html'],
					),
				) ),
			$sub( 'events_date_time', __( 'Date and Time', 'eventful' ), 'icofont-clock-time', array(
					$text( 'date_with_year', __( 'Date with year', 'eventful' ), __( 'PHP date format, e.g. F j, Y', 'eventful' ) ),
					$text( 'date_without_year', __( 'Date without year', 'eventful' ), __( 'Used for events in the current year, e.g. F j', 'eventful' ) ),
					$text( 'month_year', __( 'Month and year format', 'eventful' ), __( 'Month view title, e.g. F Y', 'eventful' ) ),
					$text( 'datepicker', __( 'Compact date format', 'eventful' ), __( 'Used by the date search field, e.g. Y-m-d', 'eventful' ) ),
					$text( 'datetime_separator', __( 'Date/time separator', 'eventful' ) ),
					$text( 'time_range_separator', __( 'Time range separator', 'eventful' ) ),
					$text( 'multiday_cutoff', __( 'End of day cutoff', 'eventful' ), __( 'HH:MM. Events ending before this time on the next day are not shown as multi-day.', 'eventful' ) ),
					array(
						'id'      => $p . 'timezone_mode',
						'type'    => 'button_set',
						'title'   => __( 'Time zone mode', 'eventful' ),
						'options' => array(
							'event' => __( 'Each event\'s time zone', 'eventful' ),
							'site'  => __( 'Site time zone for all events', 'eventful' ),
						),
						'default' => $d['timezone_mode'],
					),
					$sw( 'show_timezone', __( 'Show time zone', 'eventful' ), __( 'Append the time zone abbreviation to event times.', 'eventful' ) ),
				) ),
			$sub( 'events_currency', __( 'Currency', 'eventful' ), 'icofont-money', array(
					$text( 'currency_symbol', __( 'Default currency symbol', 'eventful' ) ),
					$text( 'currency_code', __( 'Default currency code', 'eventful' ), __( 'ISO 4217, e.g. USD', 'eventful' ) ),
					array(
						'id'      => $p . 'currency_position',
						'type'    => 'button_set',
						'title'   => __( 'Currency symbol position', 'eventful' ),
						'options' => array(
							'prefix'  => __( 'Before cost', 'eventful' ),
							'postfix' => __( 'After cost', 'eventful' ),
						),
						'default' => $d['currency_position'],
					),
				) ),
			$sub( 'events_maps', __( 'Maps', 'eventful' ), 'icofont-location-pin', array(
					$sw( 'embed_maps', __( 'Embed maps', 'eventful' ), __( 'Show a map on single events and venues that have an address.', 'eventful' ) ),
					array(
						'id'         => $p . 'maps_zoom',
						'type'       => 'number',
						'title'      => __( 'Map zoom level', 'eventful' ),
						'min'        => 1,
						'max'        => 21,
						'default'    => (string) $d['maps_zoom'],
						'dependency' => array( $p . 'embed_maps', '==', 'true' ),
					),
					$text( 'maps_api_key', __( 'Google Maps API key', 'eventful' ), __( 'Optional. Without a key, maps use the basic embed.', 'eventful' ) ),
				) ),
		);
		/**
		 * The Standalone settings sections. Eventful Pro adds fields to these
		 * sub-tabs (ids events_general, events_display, events_date_time, events_currency, events_maps) and
		 * sub-tabs of its own (parent self::PARENT).
		 *
		 * @param array[] $sections Section definitions, in order.
		 */
		return (array) apply_filters( 'eventful_standalone_settings_sections', $sections );
	}

	/**
	 * Flush rewrite rules (once, on the next init) when a slug changes.
	 *
	 * @param mixed $old Old `eventful_settings` value.
	 * @param mixed $new New value.
	 * @return void
	 */
	public static function on_update( $old, $new ) {
		$old = is_array( $old ) ? $old : array();
		$new = is_array( $new ) ? $new : array();
		foreach ( array( 'events_slug', 'single_slug' ) as $key ) {
			$k = Settings::PREFIX . $key;
			if ( ( isset( $old[ $k ] ) ? $old[ $k ] : null ) !== ( isset( $new[ $k ] ) ? $new[ $k ] : null ) ) {
				update_option( 'eventful_rewrite_flush', 1 );
				return;
			}
		}
	}
}
