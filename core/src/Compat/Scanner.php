<?php
/**
 * Compatibility scanner: a read-only report of what a switch away from The
 * Events Calendar (TEC) would have to deal with on this site.
 *
 * STRICTLY READ-ONLY. It runs only SELECT/SHOW queries, reads plugin headers
 * and theme files, and returns an array. It writes no options, transients,
 * post meta or files, and caches nothing. tools/snapshots verifies this by
 * checksumming every table before and after a scan.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Compat;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scanner {

	/** Most findings listed per category (counts are always complete). */
	const LIST_LIMIT = 200;

	/** Known TEC add-ons: plugin folder => label. */
	const KNOWN_ADDONS = array(
		'events-calendar-pro'           => 'The Events Calendar Pro',
		'event-tickets'                 => 'Event Tickets',
		'event-tickets-plus'            => 'Event Tickets Plus',
		'the-events-calendar-filterbar' => 'Filter Bar',
		'events-community'              => 'Community',
		'events-community-tickets'      => 'Community Tickets',
		'events-virtual'                => 'Virtual Events',
		'event-automator'               => 'Event Automator',
		'events-eventbrite'             => 'Eventbrite Tickets',
		'tribe-eventbrite'              => 'Eventbrite Tickets',
	);

	/** Eventful's own plugins (reported separately, not as add-ons). */
	const EVENTFUL_PLUGINS = array( 'eventful', 'eventful-pro', 'eventful-for-elementor', 'eventful-pro-for-elementor' );

	/**
	 * Run every check.
	 *
	 * @return array
	 */
	public static function run() {
		return array(
			'read_only'  => true,
			'scanned_at' => gmdate( 'c' ),
			'core'       => class_exists( 'EventfulCore_Versions', false ) ? \EventfulCore_Versions::loaded_version() : '',
			'tec'        => self::tec(),
			'addons'     => self::addons(),
			'counts'     => self::counts(),
			'recurring'  => self::recurring(),
			'theme'      => self::theme(),
			'overrides'  => self::eventful_overrides(),
		);
	}

	/**
	 * TEC status and version. (The occurrence-repair fields were removed
	 * with D-38: TEC's data is never written, so there is no repair.)
	 *
	 * @return array
	 */
	public static function tec() {
		$plugins   = self::plugins();
		$file      = 'the-events-calendar/the-events-calendar.php';
		$installed = isset( $plugins[ $file ] );
		$loaded    = Events::is_ready();
		$version   = '';
		if ( $loaded && class_exists( 'Tribe__Events__Main', false ) && defined( 'Tribe__Events__Main::VERSION' ) ) {
			$version = (string) constant( 'Tribe__Events__Main::VERSION' );
		} elseif ( $installed ) {
			$version = (string) $plugins[ $file ]['Version'];
		}
		return array(
			'installed' => $installed,
			'active'    => $installed && self::is_active( $file ),
			'loaded'    => $loaded,
			'version'   => $version,
		);
	}

	/**
	 * Active TEC add-ons and TEC integrations (Eventful's own plugins listed apart).
	 *
	 * @return array{addons:array, eventful:array}
	 */
	public static function addons() {
		$addons   = array();
		$eventful = array();
		foreach ( self::plugins() as $file => $data ) {
			if ( ! self::is_active( $file ) || 'the-events-calendar/the-events-calendar.php' === $file ) {
				continue;
			}
			$folder = strtok( $file, '/' );
			$row    = array(
				'file'    => $file,
				'name'    => (string) $data['Name'],
				'version' => (string) $data['Version'],
			);
			if ( in_array( $folder, self::EVENTFUL_PLUGINS, true ) ) {
				$eventful[] = $row;
				continue;
			}
			$requires = isset( $data['RequiresPlugins'] ) ? (string) $data['RequiresPlugins'] : '';
			if ( isset( self::KNOWN_ADDONS[ $folder ] ) ) {
				$row['kind'] = 'tec_addon';
				$row['label'] = self::KNOWN_ADDONS[ $folder ];
			} elseif ( 0 === strpos( $folder, 'tribe-ext-' ) || 0 === strpos( $folder, 'tec-' ) ) {
				$row['kind'] = 'tec_extension';
			} elseif ( preg_match( '/(^|,)\s*(the-events-calendar|event-tickets)\s*(,|$)/', $requires ) || preg_match( '/the events calendar|event tickets/i', (string) $data['Name'] ) ) {
				$row['kind'] = 'integration';
			} else {
				continue;
			}
			$addons[] = $row;
		}
		return array( 'addons' => $addons, 'eventful' => $eventful );
	}

	/**
	 * Counts of TEC data, read with SQL so they work when TEC is inactive.
	 *
	 * @return array
	 */
	public static function counts() {
		global $wpdb;
		$types = array( Ids::tec( 'EVENT' ), Ids::tec( 'VENUE' ), Ids::tec( 'ORGANIZER' ), Ids::tec( 'SERIES' ) );
		$out   = array();
		foreach ( $types as $type ) {
			$out[ $type ] = array( 'total' => 0, 'by_status' => array() );
		}
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only report; placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_type, post_status, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type IN ($placeholders) AND post_status <> 'auto-draft' GROUP BY post_type, post_status", $types ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$out[ $row['post_type'] ]['by_status'][ $row['post_status'] ] = (int) $row['n'];
			$out[ $row['post_type'] ]['total']                          += (int) $row['n'];
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read-only report.
		$out['categories']     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", Ids::tec( 'CATEGORY' ) ) );
		$out['tags']           = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT tt.term_id) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s AND p.post_type = %s", Ids::tec( 'TAG' ), Ids::tec( 'EVENT' ) ) );
		$out['featured']       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = '1' AND p.post_type = %s", Ids::tec( 'META_FEATURED' ), Ids::tec( 'EVENT' ) ) );
		$out['hidden']         = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_type = %s", Ids::tec( 'META_HIDE_FROM_LISTS' ), Ids::tec( 'EVENT' ) ) );
		// Events with a ticket or RSVP (Event Tickets stores the event ID on the
		// ticket post). Only tickets that are not in the trash, on events that
		// still exist and would be copied: a ticket left on a deleted event, or
		// a trashed ticket, is not counted.
		$out['with_tickets']   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT ev.ID) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} t ON t.ID = pm.post_id AND t.post_status NOT IN ('trash', 'auto-draft') INNER JOIN {$wpdb->posts} ev ON ev.ID = CAST(pm.meta_value AS UNSIGNED) AND ev.post_type = %s AND ev.post_status IN ('publish', 'future', 'draft', 'pending', 'private') WHERE pm.meta_key IN ('_tribe_rsvp_for_event', '_tribe_tpp_for_event', '_tec_tickets_commerce_event', '_tribe_wooticket_for_event', '_tribe_eddticket_for_event')", Ids::tec( 'EVENT' ) ) );
		// phpcs:enable
		return $out;
	}

	/**
	 * Recurring events and series (TEC Pro data), detectable with TEC off.
	 *
	 * @return array
	 */
	public static function recurring() {
		global $wpdb;
		$occurrences = $wpdb->prefix . 'tec_occurrences';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read-only report.
		$has_table = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $occurrences ) ) );
		$multi     = 0;
		if ( $has_table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
			$multi = (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT post_id FROM `{$occurrences}` GROUP BY post_id HAVING COUNT(*) > 1) t" );
		}
		$series     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('auto-draft', 'trash')", Ids::tec( 'SERIES' ) ) );
		$rule_meta  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''", Ids::tec( 'META_RECURRENCE' ) ) );
		$children   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_parent > 0 AND post_status NOT IN ('auto-draft', 'trash')", Ids::tec( 'EVENT' ) ) );
		// phpcs:enable
		return array(
			'occurrence_table'           => $has_table,
			'events_with_multiple_dates' => $multi,
			'series'                     => $series,
			'events_with_recurrence_rules' => $rule_meta,
			'legacy_child_occurrences'   => $children,
			'has_recurring'              => ( $multi + $series + $rule_meta + $children ) > 0,
		);
	}

	/**
	 * TEC calls in the active theme (and parent theme).
	 *
	 * @return array
	 */
	public static function theme() {
		$dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
		$out  = array();
		foreach ( $dirs as $dir ) {
			$result  = Tec_Call_Analyzer::analyze_dir( $dir );
			$summary = array_count_values( array_column( $result['findings'], 'status' ) );
			$out[]   = array(
				'theme'         => basename( $dir ),
				'role'          => get_stylesheet_directory() === $dir ? ( get_template_directory() === $dir ? 'active' : 'child' ) : 'parent',
				'files_scanned' => $result['files_scanned'],
				'truncated'     => $result['truncated'],
				'summary'       => $summary,
				'unguarded'     => self::limit( self::by_status( $result['findings'], array( 'unguarded' ) ) ),
				'review'        => self::limit( self::by_status( $result['findings'], array( 'file_tec_check', 'template_part_review' ) ) ),
				'tec_templates' => self::count_files( $dir, array( 'tribe-events', 'tribe' ) ),
			);
		}
		return $out;
	}

	/**
	 * Theme overrides of Eventful templates, and any TEC calls inside them.
	 *
	 * @return array<int,array>
	 */
	public static function eventful_overrides() {
		$out = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			foreach ( array( 'eventful/templates' => 'Eventful', 'eventful-pro/templates' => 'Eventful Pro' ) as $sub => $edition ) {
				$path = $dir . '/' . $sub;
				if ( ! is_dir( $path ) ) {
					continue;
				}
				$result = Tec_Call_Analyzer::analyze_dir( $path );
				$files  = array();
				foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
					if ( 'php' === strtolower( $file->getExtension() ) ) {
						$files[] = str_replace( '\\', '/', ltrim( substr( $file->getPathname(), strlen( $path ) ), '/\\' ) );
					}
				}
				sort( $files );
				$out[] = array(
					'theme'            => basename( $dir ),
					'folder'           => $sub,
					'edition'          => $edition,
					'files'            => self::limit( $files ),
					'direct_tec_calls' => self::limit( $result['findings'] ),
				);
			}
		}
		return $out;
	}

	/* ── helpers ─────────────────────────────────────────────────────────── */

	/**
	 * Installed plugins (header data). Read-only.
	 *
	 * @return array
	 */
	private static function plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return get_plugins();
	}

	/**
	 * Whether a plugin is active on this site or network-wide.
	 *
	 * @param string $file Plugin file.
	 * @return bool
	 */
	private static function is_active( $file ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $file ) || is_plugin_active_for_network( $file );
	}

	/**
	 * Findings with one of the given statuses.
	 *
	 * @param array    $findings Findings.
	 * @param string[] $statuses Statuses.
	 * @return array
	 */
	private static function by_status( array $findings, array $statuses ) {
		return array_values( array_filter( $findings, static function ( $f ) use ( $statuses ) {
			return in_array( $f['status'], $statuses, true );
		} ) );
	}

	/**
	 * Cap a list for the report.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function limit( array $items ) {
		return array_slice( $items, 0, self::LIST_LIMIT );
	}

	/**
	 * Count PHP files under the given sub-folders of a folder.
	 *
	 * @param string   $dir  Folder.
	 * @param string[] $subs Sub-folder names.
	 * @return int
	 */
	private static function count_files( $dir, array $subs ) {
		$n = 0;
		foreach ( $subs as $sub ) {
			if ( ! is_dir( $dir . '/' . $sub ) ) {
				continue;
			}
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir . '/' . $sub, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				if ( 'php' === strtolower( $file->getExtension() ) ) {
					++$n;
				}
			}
		}
		return $n;
	}
}
