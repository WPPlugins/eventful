<?php
/**
 * Migration preflight (D-38): what would block a copy of The Events
 * Calendar's data into Eventful, and what needs an acknowledgement.
 * Read-only.
 *
 * Blockers (the migration cannot start):
 *  - recurring events or series, unless an edition that edits recurring
 *    events is active (Eventful Pro, D-72 and D-73): Eventful alone has no recurrence,
 *    and copying only the first date would lose dates;
 *  - tickets or RSVPs while Event Tickets (or Event Tickets Plus) is active
 *    (Eventful has no ticketing; the attendee data stays tied to The Events
 *    Calendar's events). Tickets left behind by an Event Tickets that is no
 *    longer active are only a warning: nothing can sell or check them in, and
 *    the copy leaves that data where it is;
 *  - an Eventful plugin older than 3.0.0 is active (it reads only The Events
 *    Calendar's post types and would show no events after the switch);
 *  - switching is paused (off switch, D-37);
 *  - Standalone is already selected;
 *  - there is nothing to copy.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Compat\Content_Scan;
use ThemeAtelier\EventfulCore\Compat\Scanner;
use ThemeAtelier\EventfulCore\Compat\Theme_Check;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration as Migration_Screen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Preflight {

	/** First Eventful version with its own data model. */
	const MIN_PLUGIN_VERSION = '3.0.0';

	/**
	 * Versions of the active Eventful plugins (name => version), from their
	 * constants. Filterable for tests (`eventful_migration_plugin_versions`).
	 *
	 * @return array<string,string>
	 */
	public static function plugin_versions() {
		$out = array();
		if ( defined( 'EVENTFUL_VERSION' ) ) {
			$out['Eventful'] = (string) constant( 'EVENTFUL_VERSION' );
		}
		if ( defined( 'EVENTFUL_PRO_VERSION' ) ) {
			$out['Eventful Pro'] = (string) constant( 'EVENTFUL_PRO_VERSION' );
		}
		return (array) apply_filters( 'eventful_migration_plugin_versions', $out );
	}

	/**
	 * Run every check.
	 *
	 * @return array{blockers:array[],warnings:array[],acks:string[],scan:array,theme:array,counts:array,content:array,slugs:array}
	 */
	public static function run() {
		$scan     = Scanner::run();
		$theme    = Theme_Check::warnings( $scan['theme'] );
		$blockers = array();
		$warnings = array();

		if ( Mode::STANDALONE === Mode::provider() && ! Mode::can_import() ) {
			$blockers[] = array( 'already', __( 'Standalone is already selected.', 'eventful' ) );
		}
		if ( ! Migration_Screen::switch_enabled() ) {
			$blockers[] = array( 'paused', Migration_Screen::paused_message() );
		}
		$rc = $scan['recurring'];
		if ( ! empty( $rc['has_recurring'] ) && Occurrences::supported() ) {
			$dates  = Occurrences::source_count();
			$series = Copier::source_count( 'series' );
			$roots  = Occurrences::source_series();
			$notes  = array();
			if ( $roots ) {
				$notes[] = sprintf(
					/* translators: 1: recurring events, 2: their other dates */
					__( '%1$d recurring events are copied with all their dates (%2$d more dates, each an event of its own in the series). Their repeat rules are copied too, so you can edit the series in Eventful.', 'eventful' ),
					$roots,
					$dates['rows'] + $dates['children']
				);
			}
			if ( $series['copy'] ) {
				$notes[] = sprintf(
					/* translators: %d: event series */
					_n( '%d event series is copied, with its events.', '%d event series are copied, with their events.', $series['copy'], 'eventful' ),
					$series['copy']
				);
			}
			if ( $notes ) {
				$warnings[] = array( 'recurring-info', implode( ' ', $notes ) );
			}
		} elseif ( ! empty( $rc['has_recurring'] ) ) {
			$blockers[] = array(
				'recurring',
				sprintf(
					/* translators: 1: events with several dates, 2: series, 3: events with recurrence rules */
					__( 'Recurring events found (%1$d events with several dates, %2$d series, %3$d events with recurrence rules). Eventful has no recurring events, so these cannot be copied without losing dates. Keep using The Events Calendar, or end the recurrence (turn each date into a single event) first.', 'eventful' ),
					(int) $rc['events_with_multiple_dates'] + (int) $rc['legacy_child_occurrences'],
					(int) $rc['series'],
					(int) $rc['events_with_recurrence_rules']
				),
			);
		}
		$with_tickets = (int) $scan['counts']['with_tickets'];
		if ( $with_tickets && self::ticketing_active( $scan ) ) {
			$blockers[] = array(
				'tickets',
				sprintf(
					/* translators: %d: events */
					_n( '%d event has tickets or RSVPs. Eventful has no ticketing, and attendees and orders belong to The Events Calendar\'s events, so the calendar cannot be moved while Event Tickets is in use.', '%d events have tickets or RSVPs. Eventful has no ticketing, and attendees and orders belong to The Events Calendar\'s events, so the calendar cannot be moved while Event Tickets is in use.', $with_tickets, 'eventful' ),
					$with_tickets
				),
			);
		} elseif ( $with_tickets ) {
			$warnings[] = array(
				'tickets-leftover',
				sprintf(
					/* translators: %d: events */
					_n( '%d event has tickets or RSVPs left by Event Tickets, which is no longer active. Eventful has no ticketing: the event is copied without them, and the ticket and attendee data stays in the database unchanged.', '%d events have tickets or RSVPs left by Event Tickets, which is no longer active. Eventful has no ticketing: the events are copied without them, and the ticket and attendee data stays in the database unchanged.', $with_tickets, 'eventful' ),
					$with_tickets
				),
			);
		}
		foreach ( self::plugin_versions() as $name => $version ) {
			if ( version_compare( $version, self::MIN_PLUGIN_VERSION, '<' ) ) {
				$blockers[] = array(
					'versions',
					/* translators: 1: plugin name, 2: its version, 3: required version */
					sprintf( __( '%1$s %2$s is active. It reads only The Events Calendar\'s events and would show nothing after the switch. Update it to %3$s or later first.', 'eventful' ), $name, $version, self::MIN_PLUGIN_VERSION ),
				);
			}
		}
		$counts = array();
		$total  = 0;
		foreach ( array_keys( Copier::post_kinds() ) as $kind ) {
			$counts[ $kind ] = Copier::source_count( $kind );
			$total          += $counts[ $kind ]['copy'];
		}
		$counts['category'] = count( Copier::source_terms() );
		if ( 0 === $total + $counts['category'] ) {
			$blockers[] = array( 'nothing', __( 'There are no events, venues, organizers or event categories from The Events Calendar to copy.', 'eventful' ) );
		}

		foreach ( $theme as $w ) {
			$warnings[] = array( 'fatal' === $w['severity'] ? 'theme' : 'theme-info', $w['title'] . ' ' . $w['detail'] . ' ' . $w['fix'] );
		}
		$content = Content_Scan::run();
		$summary = Content_Scan::summary( $content );
		if ( '' !== $summary ) {
			$warnings[] = array( Content_Scan::needs_ack( $content ) ? 'content' : 'content-info', $summary );
		}
		$slugs = Slugs::find();
		if ( $slugs['total'] ) {
			$warnings[] = array( 'slugs', Slugs::summary( $slugs ) );
		}
		foreach ( $scan['addons']['addons'] as $a ) {
			/* translators: %s: plugin name */
			$warnings[] = array( 'addon', sprintf( __( '%s is active. It needs The Events Calendar and does not work with Eventful\'s events.', 'eventful' ), $a['name'] ) );
		}

		$acks = array( 'backup' );
		if ( Theme_Check::has_fatal( $theme ) ) {
			$acks[] = 'theme';
		}
		if ( Content_Scan::needs_ack( $content ) ) {
			// Pages and widgets that break, or lose settings, after the switch:
			// the user must say they understand (round E). Fully aliased ones
			// (Tec_Aliases) don't need it (round F).
			$acks[] = 'content';
		}
		return array(
			'blockers' => $blockers,
			'warnings' => $warnings,
			'acks'     => $acks,
			'scan'     => $scan,
			'theme'    => $theme,
			'counts'   => $counts,
			'content'  => $content,
			'slugs'    => $slugs,
		);
	}

	/**
	 * Whether a ticketing plugin for The Events Calendar is active (Event
	 * Tickets or Event Tickets Plus). Filterable for tests
	 * (`eventful_migration_ticketing_active`).
	 *
	 * @param array $scan Scanner::run().
	 * @return bool
	 */
	public static function ticketing_active( array $scan ) {
		$active = class_exists( 'Tribe__Tickets__Main', false );
		foreach ( $scan['addons']['addons'] as $a ) {
			if ( in_array( strtok( (string) $a['file'], '/' ), array( 'event-tickets', 'event-tickets-plus' ), true ) ) {
				$active = true;
			}
		}
		return (bool) apply_filters( 'eventful_migration_ticketing_active', $active );
	}

	/**
	 * Whether the migration may start.
	 *
	 * @param array $pre run().
	 * @return bool
	 */
	public static function can_start( array $pre ) {
		return ! $pre['blockers'];
	}
}
