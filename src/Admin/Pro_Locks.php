<?php
/**
 * Pro settings Free shows locked (D-81) that live in Eventful Core's
 * Standalone settings: Events → Display's "Condense events in series" and its
 * events-bar toggle (Eventful Pro, D-82). Free only: this file runs while
 * Eventful Pro is not active.
 *
 * @package Eventful
 */

namespace ThemeAtelier\Eventful\Admin;

use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Pro_Locks {

	/**
	 * @return void
	 */
	public static function init() {
		add_filter( 'eventful_standalone_settings_sections', array( __CLASS__, 'standalone_sections' ) );
		add_filter( 'eventful_calendar_admin_config', array( __CLASS__, 'calendar_config' ) );
	}

	/**
	 * The event form's status list: Eventful Pro's "Moved online", locked
	 * (D-83). An event copied from The Events Calendar Pro with that status
	 * keeps it when saved.
	 *
	 * @param array $config `window.eventfulCalendar`.
	 * @return array
	 */
	public static function calendar_config( $config ) {
		if ( isset( $config['eventStatuses'] ) && is_array( $config['eventStatuses'] ) ) {
			$config['eventStatuses'][] = array(
				'value' => 'moved-online',
				'label' => __( 'Moved online', 'eventful' ),
				'pro'   => true,
			);
		}
		return $config;
	}

	/**
	 * The two switches, locked, after "Disable the events bar".
	 *
	 * @param array[] $sections Sections.
	 * @return array[]
	 */
	public static function standalone_sections( $sections ) {
		if ( ! class_exists( Settings::class ) ) {
			return $sections;
		}
		$p      = Settings::PREFIX;
		$fields = array(
			array(
				'id'         => $p . 'series_condense',
				'type'       => 'switcher',
				'title'      => __( 'Condense events in series (Pro)', 'eventful' ),
				'subtitle'   => __( 'Show only the next date of each series and of each recurring event in the list, photo, map, summary and day views and in the event list widgets.', 'eventful' ),
				'text_on'    => __( 'Yes', 'eventful' ),
				'text_off'   => __( 'No', 'eventful' ),
				'text_width' => 70,
				'default'    => false,
				'pro_only'   => true,
			),
			array(
				'id'         => $p . 'series_condense_toggle',
				'type'       => 'switcher',
				'title'      => __( 'Condense toggle in the events bar (Pro)', 'eventful' ),
				'subtitle'   => __( 'Visitors can switch condensing on or off in those views.', 'eventful' ),
				'text_on'    => __( 'Yes', 'eventful' ),
				'text_off'   => __( 'No', 'eventful' ),
				'text_width' => 70,
				'default'    => false,
				'pro_only'   => true,
			),
		);
		foreach ( $sections as &$s ) {
			if ( ! isset( $s['id'], $s['fields'] ) || 'events_display' !== $s['id'] ) {
				continue;
			}
			$at = count( $s['fields'] );
			foreach ( $s['fields'] as $i => $f ) {
				if ( isset( $f['id'] ) && $p . 'disable_events_bar' === $f['id'] ) {
					$at = $i + 1;
				}
			}
			array_splice( $s['fields'], $at, 0, $fields );
		}
		unset( $s );
		return $sections;
	}
}
