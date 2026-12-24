<?php
/**
 * Downloadable diagnostic report for support (plan v2 G7).
 *
 * What it holds: versions (WordPress, PHP, database, Eventful, Eventful Pro,
 * Eventful Core, The Events Calendar), active plugins and theme (names and
 * versions), Calendar Mode state and history, the last migration run (status,
 * step, counts, verification, problems), mapping table counts, preflight
 * blockers and warnings, slug conflicts (IDs only), content-scan totals and Eventful's calendar
 * settings.
 *
 * What it leaves out (no personal data): site and home URLs, user names, user
 * IDs, email addresses, API keys, post content, event titles and slugs,
 * verification details, problem texts and the before/after HTML settings;
 * items are referred to by ID. The migration run is built from an allow-list
 * (run_summary()), not exported as stored.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Compat\Content_Scan;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Diagnostics {

	const ACTION = 'eventful_diagnostics';

	/** Keys removed wherever they appear (personal data or secrets). */
	const DROP_KEYS = array( 'user', 'switched_by', 'by', 'email', 'admin_email', 'maps_api_key', 'ev_maps_api_key', 'title', 'post_title' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
	}

	/**
	 * Download URL (nonce included).
	 *
	 * @return string
	 */
	public static function url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	/**
	 * The report.
	 *
	 * @return array
	 */
	public static function report() {
		global $wpdb, $wp_version;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all     = get_plugins();
		$plugins = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$plugins[ $file ] = isset( $all[ $file ]['Version'] ) ? (string) $all[ $file ]['Version'] : '';
		}
		$theme = wp_get_theme();
		$pre   = Preflight::run();
		$scan  = $pre['content'];
		$state = Engine::state();

		$report = array(
			'report'      => array(
				'format'    => 1,
				'generated' => gmdate( 'c' ),
			),
			'environment' => array(
				'wordpress' => (string) $wp_version,
				'php'       => PHP_VERSION,
				'database'  => (string) $wpdb->db_server_info(),
				'multisite' => is_multisite(),
				'locale'    => get_locale(),
				'timezone'  => wp_timezone_string(),
				'memory'    => WP_MEMORY_LIMIT,
				'theme'     => array(
					'name'    => (string) $theme->get( 'Name' ),
					'version' => (string) $theme->get( 'Version' ),
					'parent'  => $theme->parent() ? (string) $theme->parent()->get( 'Name' ) : '',
					'block'   => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
				),
				'plugins'   => $plugins,
			),
			'eventful'    => array(
				'free'          => defined( 'EVENTFUL_VERSION' ) ? (string) constant( 'EVENTFUL_VERSION' ) : '',
				'pro'           => defined( 'EVENTFUL_PRO_VERSION' ) ? (string) constant( 'EVENTFUL_PRO_VERSION' ) : '',
				'core'          => class_exists( '\EventfulCore_Versions' ) && method_exists( '\EventfulCore_Versions', 'loaded_version' ) ? (string) \EventfulCore_Versions::loaded_version() : '',
				'names'         => Ids::active_set(),
				'switch_enabled' => Migration::switch_enabled(),
			),
			'tec'         => Mode_Page::tec(),
			'mode'        => array(
				'state'     => Mode::state(),
				'served_by' => Mode_Page::served_by(),
				'counts'    => array(
					'tec'      => Mode_Page::counts( Ids::SET_TEC ),
					'eventful' => Mode_Page::counts( Ids::SET_EVENTFUL ),
				),
			),
			'migration'   => array(
				'run'       => self::run_summary( $state ),
				'map'       => Map::exists() ? Map::counts() : null,
				'locked'    => Engine::locked(),
				'preflight' => array(
					'blockers' => $pre['blockers'],
					'warnings' => $pre['warnings'],
					'acks'     => $pre['acks'],
					'counts'   => $pre['counts'],
				),
				'content'   => array(
					'total'      => $scan['total'],
					'ids'        => wp_list_pluck( $scan['items'], 'id' ),
					'shortcodes' => $scan['shortcodes'],
					'blocks'     => $scan['blocks'],
					'widgets'    => $scan['widgets'],
					'counts'     => isset( $scan['counts'] ) ? $scan['counts'] : null,
				),
				'slugs'     => array(
					'total' => $pre['slugs']['total'],
					'items' => array_map(
						static function ( $i ) {
							return array( 'kind' => $i['kind'], 'old_id' => $i['old_id'], 'existing_id' => $i['existing']['id'], 'public' => $i['public'], 'action' => $i['action'] );
						},
						$pre['slugs']['items']
					),
				),
				'recurring' => $pre['scan']['recurring'],
			),
			'settings'    => self::settings(),
		);
		return self::scrub( $report );
	}

	/**
	 * The migration run, by allow-list (security review 2026-12-10): status,
	 * steps, counts and IDs only. Verification details, problem texts and
	 * slugs can hold event content or titles and are left out.
	 *
	 * @param array|null $state Engine::state().
	 * @return array|null
	 */
	public static function run_summary( $state ) {
		if ( ! is_array( $state ) ) {
			return null;
		}
		$out = array();
		foreach ( array( 'mode', 'status', 'step', 'started_at', 'acks', 'switch', 'sources', 'counts', 'batches', 'from_status' ) as $k ) {
			if ( array_key_exists( $k, $state ) ) {
				$out[ $k ] = $state[ $k ];
			}
		}
		if ( ! empty( $state['verify'] ) && is_array( $state['verify'] ) ) {
			$out['verify'] = array(
				'ok'     => ! empty( $state['verify']['ok'] ),
				'checks' => array_map(
					static function ( $c ) {
						return array( 'id' => isset( $c['id'] ) ? (string) $c['id'] : '', 'ok' => isset( $c['ok'] ) ? $c['ok'] : null );
					},
					isset( $state['verify']['checks'] ) ? (array) $state['verify']['checks'] : array()
				),
			);
		}
		$r      = isset( $state['report'] ) ? (array) $state['report'] : array();
		$ids    = static function ( $rows, array $keys ) {
			$list = array();
			foreach ( (array) $rows as $row ) {
				$list[] = array_intersect_key( (array) $row, array_flip( $keys ) );
			}
			return $list;
		};
		$report = array();
		foreach ( array( 'unmapped_meta', 'unmapped_taxonomies', 'orphan_links', 'slug_changes' ) as $k ) {
			if ( isset( $r[ $k ] ) ) {
				$report[ $k ] = (array) $r[ $k ]; // Field, taxonomy and kind names with counts.
			}
		}
		$report['slug_conflicts'] = $ids( isset( $r['slug_conflicts'] ) ? $r['slug_conflicts'] : array(), array( 'kind', 'old_id', 'existing', 'action' ) );
		$report['problems']       = $ids( isset( $r['problems'] ) ? $r['problems'] : array(), array( 'kind', 'old_id' ) );
		$report['kept']           = $ids( isset( $r['kept'] ) ? $r['kept'] : array(), array( 'kind', 'id' ) );
		$report['slugs_kept']     = $ids( isset( $r['slugs_kept'] ) ? $r['slugs_kept'] : array(), array( 'kind', 'id' ) );
		$out['report']            = $report;
		return $out;
	}

	/**
	 * Eventful's calendar settings, without free-form HTML (only whether it
	 * is set).
	 *
	 * @return array
	 */
	private static function settings() {
		$all = Settings::all();
		foreach ( array( 'before_html', 'after_html' ) as $k ) {
			if ( array_key_exists( $k, $all ) ) {
				$all[ $k ] = '' !== trim( (string) $all[ $k ] ) ? '(set)' : '';
			}
		}
		return $all;
	}

	/**
	 * Remove personal data and secrets, recursively.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function scrub( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( is_string( $k ) && in_array( strtolower( $k ), self::DROP_KEYS, true ) ) {
					continue;
				}
				$out[ $k ] = self::scrub( $v );
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			$hosts = array_unique( array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ) ) );
			foreach ( $hosts as $host ) {
				$value = str_ireplace( (string) $host, '[site]', $value );
			}
			$value = (string) preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $value );
		}
		return $value;
	}

	/**
	 * The report as a JSON file download.
	 *
	 * @return void
	 */
	public static function handle_download() {
		if ( ! current_user_can( Mode_Page::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to download the diagnostic report.', 'eventful' ), 403 );
		}
		check_admin_referer( self::ACTION );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="eventful-diagnostics-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( self::report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		exit;
	}
}
