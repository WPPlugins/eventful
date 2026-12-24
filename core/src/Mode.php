<?php
/**
 * Install classification and provider (operating mode) state.
 *
 * Stored once in the `eventful_install` option (ADR-4). Classification runs
 * when Eventful Core loads (plugins_loaded -100, or in the activation
 * request), before any Eventful code writes an option, and only on admin,
 * cron and CLI requests. Existing installs are always `tec`. Nothing ever
 * switches the provider automatically after the first classification.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mode {

	const OPTION       = 'eventful_install';
	const SCHEMA       = 1;
	const TEC_PLUGIN   = 'the-events-calendar/the-events-calendar.php';
	const TEC          = 'tec';
	const STANDALONE   = 'standalone';
	const PENDING      = 'pending';
	const HISTORY_SIZE = 20;

	/**
	 * Options whose presence proves Eventful (Free or Pro) ran here before.
	 * The ThemeAtelier offer-banner option is shared across products and is
	 * deliberately NOT a marker.
	 */
	const MARKERS = array(
		'eventful_settings', 'eventful_version', 'eventful_db_version', 'eventful_first_version',
		'eventful_activation_date', 'eventful_pro_version', 'eventful_pro_db_version',
		'eventful_pro_first_version', 'eventful_pro_activation_date', 'eventful_replace_layout',
		'eventful_review_notice_dismiss', 'eventful_tracking_notice', 'eventful_allow_tracking',
		'eventful_tracking_last_send', 'eventful_pro_license_key_status', 'ta_eventful_settings',
	);

	/**
	 * Stored state (empty before classification).
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * The selected provider: tec | standalone | pending. Unclassified → tec.
	 *
	 * @return string
	 */
	public static function provider() {
		$state = self::state();
		return isset( $state['provider'] ) && in_array( $state['provider'], array( self::TEC, self::STANDALONE, self::PENDING ), true )
			? $state['provider']
			: self::TEC;
	}

	/**
	 * Whether The Events Calendar has loaded its functions (reliable from
	 * plugins_loaded priority 0 on).
	 *
	 * @return bool
	 */
	public static function tec_loaded() {
		return function_exists( 'tribe_get_events' );
	}

	/**
	 * Whether Eventful's own event data layer serves this request: Standalone
	 * selected. Eventful's post types and meta never collide with The Events
	 * Calendar's (D-38), so this no longer depends on TEC being inactive; only
	 * the calendar URLs wait while TEC uses the same slug
	 * (Standalone\Registrar::slug_collision()).
	 *
	 * @return bool
	 */
	public static function standalone_owns_data() {
		return self::STANDALONE === self::provider();
	}

	/**
	 * Forget per-request caches that depend on the provider.
	 *
	 * @return void
	 */
	public static function provider_changed() {
		Ids::reset();
		Events::reset();
	}

	/**
	 * Classify this install once (no-op when already classified or on a
	 * front-end request).
	 *
	 * @return void
	 */
	public static function classify_if_needed() {
		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}
		$cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! ( is_admin() || wp_doing_cron() || $cli ) ) {
			return; // Front end reads only; unclassified behaves as `tec`.
		}

		$signals = self::existing_signals();
		if ( $signals ) {
			$status   = 'existing';
			$provider = self::TEC;
		} else {
			$status   = 'new';
			// D-55: the choice is offered only where The Events Calendar is
			// active, or installed with events of its own. Without it,
			// Eventful manages events from the start; events it left in the
			// database can be copied in later (can_import()).
			$provider = self::offers_choice() ? self::PENDING : self::STANDALONE;
		}

		$version = class_exists( 'EventfulCore_Versions', false ) ? \EventfulCore_Versions::loaded_version() : '';
		if ( self::STANDALONE === $provider ) {
			update_option( 'eventful_rewrite_flush', 1 );
		}
		add_option(
			self::OPTION,
			array(
				'schema'                => self::SCHEMA,
				'status'                => $status,
				'provider'              => $provider,
				'classified_at'         => time(),
				'classified_by_version' => $version,
				'signals'               => $signals,
				'provider_set_at'       => time(),
				'provider_set_by'       => 'auto',
				'history'               => array(),
				'migration'             => array(),
			),
			'',
			'yes'
		);
	}

	/**
	 * Change the provider on an explicit user action. Never called
	 * automatically.
	 *
	 * @param string $provider tec|standalone.
	 * @param string $reason   Short machine reason (onboarding, switch, return).
	 * @param string $by       user | auto (only auto_standalone()).
	 * @return bool
	 */
	public static function set_provider( $provider, $reason, $by = 'user' ) {
		if ( ! in_array( $provider, array( self::TEC, self::STANDALONE ), true ) ) {
			return false;
		}
		$state = self::state();
		$from  = isset( $state['provider'] ) ? $state['provider'] : self::TEC;
		$state['history']   = isset( $state['history'] ) && is_array( $state['history'] ) ? $state['history'] : array();
		$state['history'][] = array(
			'from'   => $from,
			'to'     => $provider,
			'at'     => time(),
			'user'   => get_current_user_id(),
			'reason' => sanitize_key( $reason ),
		);
		$state['history']         = array_slice( $state['history'], -self::HISTORY_SIZE );
		$state['provider']        = $provider;
		$state['provider_set_at'] = time();
		$state['provider_set_by'] = 'auto' === $by ? 'auto' : 'user';
		update_option( self::OPTION, $state );
		update_option( 'eventful_rewrite_flush', 1 );
		self::provider_changed();
		return true;
	}

	/**
	 * D-55: a site without The Events Calendar runs Standalone.
	 *
	 * Runs on admin, cron and WP-CLI requests. Switches only when the mode was
	 * set automatically (never a choice the user made), The Events Calendar's
	 * plugin is not installed, and no copies from a move exist (a move that
	 * stopped, e.g. at verification, is finished or rolled back on Calendar
	 * Mode first). Then TEC Compatibility Mode can show nothing, and
	 * Standalone is what a new install without The Events Calendar gets
	 * (classify_if_needed()). Events The Events Calendar left in the database
	 * are not touched; Calendar Mode offers to copy them in (can_import()).
	 * Filter `eventful_auto_standalone` (false) keeps the site as it is.
	 *
	 * @return bool Whether the mode changed.
	 */
	public static function auto_standalone() {
		$state = self::state();
		if ( empty( $state ) || self::STANDALONE === self::provider() ) {
			return false;
		}
		if ( isset( $state['provider_set_by'] ) && 'auto' !== $state['provider_set_by'] ) {
			return false;
		}
		$cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! ( is_admin() || wp_doing_cron() || $cli ) ) {
			return false;
		}
		if ( self::tec_installed() || ! apply_filters( 'eventful_auto_standalone', true ) ) {
			return false;
		}
		if ( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::in_progress() || \ThemeAtelier\EventfulCore\Standalone\Migration\Map::total() > 0 ) {
			return false; // Copies from a move exist: Calendar Mode decides.
		}
		return self::set_provider( self::STANDALONE, 'no-tec', 'auto' );
	}

	/**
	 * The way back from auto_standalone() (2026-12-15 audit, D-55 case 3b):
	 * The Events Calendar's plugin is installed again, and the site is in
	 * Standalone only because auto_standalone() moved it there while the
	 * plugin was missing (a common case: deleting The Events Calendar to
	 * reinstall it). Nothing was made in Eventful since: no event, venue,
	 * organizer or event category of Eventful's own, no copies, no move in
	 * progress. Then TEC Compatibility Mode comes back on its own, so the
	 * site's layouts keep showing The Events Calendar's events. Otherwise
	 * Calendar Mode decides (Return). Filter `eventful_auto_standalone`
	 * (false) turns both directions off.
	 *
	 * @return bool Whether the mode changed.
	 */
	public static function auto_return() {
		$state = self::state();
		if ( self::STANDALONE !== self::provider() || ! isset( $state['provider_set_by'] ) || 'auto' !== $state['provider_set_by'] ) {
			return false;
		}
		$history = isset( $state['history'] ) && is_array( $state['history'] ) ? $state['history'] : array();
		$last    = $history ? end( $history ) : null;
		if ( ! is_array( $last ) || ! isset( $last['reason'] ) || 'no-tec' !== $last['reason'] ) {
			return false;
		}
		$cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! ( is_admin() || wp_doing_cron() || $cli ) ) {
			return false;
		}
		if ( ! self::tec_installed() || ! apply_filters( 'eventful_auto_standalone', true ) ) {
			return false;
		}
		if ( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::in_progress() || \ThemeAtelier\EventfulCore\Standalone\Migration\Map::total() > 0 ) {
			return false;
		}
		if ( self::own_records_exist() ) {
			return false; // Made in Eventful since: Calendar Mode decides.
		}
		return self::set_provider( self::TEC, 'tec-back', 'auto' );
	}

	/**
	 * Whether Eventful holds events, venues, organizers or event categories
	 * of its own (any status but auto-draft, the trash included).
	 *
	 * @return bool
	 */
	public static function own_records_exist() {
		global $wpdb;
		$types = array( Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cheap existence check.
		$post = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s,%s,%s) AND post_status <> 'auto-draft' LIMIT 1", $types ) );
		if ( $post ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cheap existence check.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s LIMIT 1", Ids::eventful( 'CATEGORY' ) ) );
	}

	/**
	 * Whether a new install is offered the choice between The Events
	 * Calendar and Eventful (D-55): The Events Calendar is active, or its
	 * plugin is installed and its events are in the database. A plugin
	 * folder left inactive with no events has nothing to move.
	 *
	 * @return bool
	 */
	public static function offers_choice() {
		return self::tec_active() || ( self::tec_installed() && self::tec_data_present() );
	}

	/**
	 * Whether The Events Calendar's data can be copied in while Standalone is
	 * selected (D-55): The Events Calendar is not installed, so there is no
	 * TEC Compatibility Mode to move from, only its rows left in the
	 * database.
	 *
	 * @return bool
	 */
	public static function can_import() {
		return self::STANDALONE === self::provider() && ! self::tec_installed();
	}

	/**
	 * Whether The Events Calendar's plugin is on this site (active or not).
	 *
	 * @return bool
	 */
	public static function tec_installed() {
		$installed = self::tec_active() || class_exists( 'Tribe__Events__Main', false )
			|| ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . self::TEC_PLUGIN ) );
		if ( ! $installed ) {
			// Active from a renamed folder (e.g. the-events-calendar-6.18).
			foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
				if ( '/the-events-calendar.php' === substr( (string) $plugin, -24 ) ) {
					$installed = true;
					break;
				}
			}
		}
		return (bool) apply_filters( 'eventful_tec_installed', $installed );
	}

	/**
	 * Whether Calendar Mode has anything to do on this site: The Events
	 * Calendar is installed, its data exists, a migration ran, or the mode is
	 * not Standalone. A site that started without The Events Calendar has
	 * no Calendar Mode menu (D-55); the page stays reachable by its address.
	 *
	 * @return bool
	 */
	public static function tec_footprint() {
		if ( self::tec_installed() ) {
			return true;
		}
		$state = self::state();
		if ( ! empty( $state['migration'] ) ) {
			return true;
		}
		foreach ( isset( $state['history'] ) && is_array( $state['history'] ) ? $state['history'] : array() as $h ) {
			if ( isset( $h['reason'] ) && in_array( $h['reason'], array( 'migration', 'return', 'rollback' ), true ) ) {
				return true; // A move, return or rollback happened here.
			}
		}
		return self::tec_data_present();
	}

	/**
	 * Store migration bookkeeping (migration screen only).
	 *
	 * @param array $migration Data to merge.
	 * @return void
	 */
	public static function set_migration( array $migration ) {
		$state              = self::state();
		$state['migration'] = array_merge( isset( $state['migration'] ) && is_array( $state['migration'] ) ? $state['migration'] : array(), $migration );
		update_option( self::OPTION, $state );
	}

	/**
	 * Markers that prove an existing Eventful install.
	 *
	 * @return string[]
	 */
	public static function existing_signals() {
		global $wpdb;
		$found = array();
		foreach ( self::MARKERS as $option ) {
			if ( false !== get_option( $option, false ) ) {
				$found[] = 'option:' . $option;
			}
		}
		// Direct SQL: post types/statuses are not registered this early.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time read.
		if ( $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'eventful' LIMIT 1" ) ) {
			$found[] = 'posts:eventful';
		}
		return $found;
	}

	/**
	 * Whether The Events Calendar is active (site or network), from the
	 * active plugin lists (it may not have loaded yet at this point).
	 *
	 * @return bool
	 */
	public static function tec_active() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( self::TEC_PLUGIN, $active, true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			return isset( $network[ self::TEC_PLUGIN ] );
		}
		return false;
	}

	/**
	 * Whether any of The Events Calendar's event rows exist (TEC active or
	 * not). Always TEC's names: this detects data to migrate.
	 *
	 * @return bool
	 */
	public static function tec_data_present() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time read.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", Ids::tec( 'EVENT' ) ) );
	}
}
