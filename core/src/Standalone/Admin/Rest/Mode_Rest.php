<?php
/**
 * Admin REST API for the React Calendar Mode screen (`eventful/v1/admin/mode`,
 * `/admin/migration/...`). Thin: every action calls the same code as the
 * WP-CLI commands and the classic page (Mode, Preflight, Engine, Migration),
 * with the same rules (manage_options, typed confirmations, the off switch).
 *
 * @package Eventful
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin\Rest;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Diagnostics;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;
use ThemeAtelier\EventfulCore\Standalone\Registrar;
use ThemeAtelier\EventfulCore\Standalone\Settings;
use ThemeAtelier\EventfulCore\Standalone\Settings_Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mode_Rest {

	const NS = 'eventful/v1';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes (all need manage_options).
	 *
	 * @return void
	 */
	public static function routes() {
		$admin = static function () {
			return current_user_can( Mode_Page::CAP );
		};
		$plugins = static function () {
			return current_user_can( Mode_Page::CAP ) && current_user_can( 'activate_plugins' );
		};
		$routes = array(
			'/admin/mode'                => array( \WP_REST_Server::READABLE, 'status', $admin ),
			'/admin/mode/choose'         => array( \WP_REST_Server::CREATABLE, 'choose', $admin ),
			'/admin/mode/return'         => array( \WP_REST_Server::CREATABLE, 'return_to_tec', $admin ),
			'/admin/mode/tec'            => array( \WP_REST_Server::CREATABLE, 'tec_plugin', $plugins ),
			'/admin/migration/preflight' => array( \WP_REST_Server::READABLE, 'preflight', $admin ),
			'/admin/migration/start'     => array( \WP_REST_Server::CREATABLE, 'start', $admin ),
			'/admin/migration/continue'  => array( \WP_REST_Server::CREATABLE, 'run', $admin ),
			'/admin/migration/verify'    => array( \WP_REST_Server::CREATABLE, 'verify', $admin ),
			'/admin/migration/rollback'  => array( \WP_REST_Server::CREATABLE, 'rollback', $admin ),
		);
		foreach ( $routes as $path => $r ) {
			register_rest_route( self::NS, $path, array(
				'methods'             => $r[0],
				'callback'            => array( __CLASS__, $r[1] ),
				'permission_callback' => $r[2],
			) );
		}
	}

	/**
	 * GET /admin/mode: everything the screen shows.
	 *
	 * @return array
	 */
	public static function status() {
		$provider = Mode::provider();
		$state    = Mode::state();
		$run      = Engine::state();
		$tec      = Mode_Page::tec();
		return array(
			'provider'        => $provider,
			'served_by'       => Mode_Page::served_by(),
			'existing'        => 'existing' === ( isset( $state['status'] ) ? $state['status'] : '' ),
			'tec'             => $tec,
			'tec_data'        => Mode::tec_data_present(),
			'counts'          => Mode_Page::counts( Mode::STANDALONE === $provider ? Ids::SET_EVENTFUL : Ids::SET_TEC ),
			'tec_counts'      => Mode_Page::counts( Ids::SET_TEC ),
			'eventful_counts' => Mode_Page::counts( Ids::SET_EVENTFUL ),
			'switch_enabled'  => Migration::switch_enabled(),
			'paused_message'  => Migration::paused_message(),
			'beta_note'       => Migration::beta_note(),
			'in_progress'     => Engine::in_progress(),
			'copies'          => Map::total(),
			'can_import'      => Mode::can_import(),
			'slug_collision'  => Mode::STANDALONE === $provider && Registrar::slug_collision(),
			'run'             => self::run_summary( $run ),
			'can_plugins'     => current_user_can( 'activate_plugins' ),
			'diagnostics_url' => Diagnostics::url(),
			'calendar_url'    => Mode::STANDALONE === $provider ? Events::archive_url() : '',
			'legacy_url'      => add_query_arg( array( 'page' => Mode_Page::SLUG, 'legacy' => 1 ), admin_url( 'admin.php' ) ),
		);
	}

	/**
	 * The run state, as the screen needs it.
	 *
	 * @param array $s Engine::state().
	 * @return array|null
	 */
	private static function run_summary( array $s ) {
		if ( ! $s ) {
			return null;
		}
		$report = isset( $s['report'] ) && is_array( $s['report'] ) ? $s['report'] : array();
		return array(
			'id'       => isset( $s['id'] ) ? (string) $s['id'] : '',
			'mode'     => isset( $s['mode'] ) ? (string) $s['mode'] : 'migrate',
			'status'   => isset( $s['status'] ) ? (string) $s['status'] : '',
			'step'     => isset( $s['step'] ) ? (string) $s['step'] : '',
			'steps'    => 'rollback' === ( isset( $s['mode'] ) ? $s['mode'] : '' ) ? Engine::ROLLBACK_STEPS : Engine::STEPS,
			'counts'   => isset( $s['counts'] ) ? $s['counts'] : array(),
			'verify'   => isset( $s['verify'] ) ? $s['verify'] : null,
			'report'   => array(
				'unmapped_meta'       => isset( $report['unmapped_meta'] ) ? $report['unmapped_meta'] : array(),
				'unmapped_taxonomies' => isset( $report['unmapped_taxonomies'] ) ? array_keys( (array) $report['unmapped_taxonomies'] ) : array(),
				'slug_conflicts'      => isset( $report['slug_conflicts'] ) ? $report['slug_conflicts'] : array(),
				'problems'            => isset( $report['problems'] ) ? $report['problems'] : array(),
			),
			'updated'  => isset( $s['updated_at'] ) ? (int) $s['updated_at'] : 0,
		);
	}

	/**
	 * GET /admin/migration/preflight: scan + preview data.
	 *
	 * @return array
	 */
	public static function preflight() {
		$pre  = Preflight::run();
		$plan = Settings_Import::plan();
		$c    = $pre['counts'];
		return array(
			'blockers'    => array_map( array( __CLASS__, 'finding' ), $pre['blockers'] ),
			'warnings'    => array_map( array( __CLASS__, 'finding' ), $pre['warnings'] ),
			'acks'        => array_values( $pre['acks'] ),
			'counts'      => array(
				'events'      => (int) $c['event']['copy'],
				'events_skip' => (int) $c['event']['skip'],
				'venues'      => (int) $c['venue']['copy'],
				'organizers'  => (int) $c['organizer']['copy'],
				'categories'  => (int) $c['category'],
				'tags'        => isset( $pre['scan']['counts']['tags'] ) ? (int) $pre['scan']['counts']['tags'] : 0,
			),
			'events_slug' => isset( $plan['values']['events_slug'] ) ? (string) $plan['values']['events_slug'] : (string) Settings::get( 'events_slug', 'events' ),
			'settings'    => $plan['values'],
			'slugs'       => self::slugs( $pre['slugs'] ),
			'content'     => self::content( $pre['content'] ),
			'confirm'     => Migration::CONFIRM,
		);
	}

	/**
	 * Blocker/warning tuple → object.
	 *
	 * @param array $f [ type, text ].
	 * @return array
	 */
	private static function finding( $f ) {
		return array( 'type' => (string) $f[0], 'text' => (string) $f[1] );
	}

	/**
	 * Slug conflicts with edit links.
	 *
	 * @param array $found Slugs::find().
	 * @return array
	 */
	private static function slugs( array $found ) {
		$items = array();
		foreach ( (array) $found['items'] as $i ) {
			$ex      = $i['existing'];
			$items[] = array(
				'kind'       => $i['kind'],
				'action'     => $i['action'],
				'old_url'    => $i['old_url'],
				'new_slug'   => $i['new_slug'],
				'old_status' => isset( $i['old_status'] ) ? $i['old_status'] : '',
				'title'      => '' !== $ex['title'] ? $ex['title'] : '#' . $ex['id'],
				'status'     => $ex['status'],
			);
		}
		return array( 'total' => (int) $found['total'], 'items' => $items );
	}

	/**
	 * Content scan rows with edit links.
	 *
	 * @param array $scan Content_Scan::run().
	 * @return array
	 */
	private static function content( array $scan ) {
		$items = array();
		foreach ( (array) $scan['items'] as $item ) {
			$items[] = array(
				'id'         => (int) $item['id'],
				'title'      => '' !== $item['title'] ? $item['title'] : '#' . $item['id'],
				'type'       => $item['type'],
				'status'     => $item['status'],
				'uses'       => array_merge(
					array_map(
						static function ( $n ) {
							return '[' . $n . ']';
						},
						(array) $item['shortcodes']
					),
					(array) $item['blocks']
				),
				'result'     => isset( $item['result'] ) ? $item['result'] : 'breaks',
				'ignored'    => isset( $item['ignored'] ) ? array_values( (array) $item['ignored'] ) : array(),
				'edit_url'   => (string) get_edit_post_link( $item['id'], 'raw' ),
			);
		}
		$widgets = array();
		foreach ( (array) $scan['widgets'] as $id ) {
			$r         = isset( $scan['results'][ $id ] ) ? $scan['results'][ $id ] : array( 'result' => 'breaks', 'ignored' => array() );
			$widgets[] = array( 'id' => $id, 'result' => $r['result'], 'ignored' => array_values( (array) $r['ignored'] ) );
		}
		return array( 'total' => (int) $scan['total'], 'items' => $items, 'widgets' => $widgets );
	}

	/**
	 * POST /admin/migration/start { ack: [], confirm }.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function start( $r ) {
		$in  = array(
			'ack'     => (array) $r->get_param( 'ack' ),
			'confirm' => (string) $r->get_param( 'confirm' ),
		);
		$ok  = Migration::validate_start( $in, Preflight::run() );
		if ( is_wp_error( $ok ) ) {
			$ok->add_data( array( 'status' => 400 ) );
			return $ok;
		}
		$state = Engine::start( array_map( 'sanitize_key', $in['ack'] ) );
		if ( is_wp_error( $state ) ) {
			$state->add_data( array( 'status' => 409 ) );
			return $state;
		}
		return self::status();
	}

	/**
	 * POST /admin/migration/continue: run batches for a few seconds.
	 *
	 * @return array|\WP_Error
	 */
	public static function run() {
		$s = Engine::state();
		if ( ! Engine::in_progress() ) {
			return self::status();
		}
		if ( 'rollback' !== ( isset( $s['mode'] ) ? $s['mode'] : '' ) && ! Migration::switch_enabled() ) {
			return new \WP_Error( 'eventful_paused', Migration::paused_message(), array( 'status' => 409 ) );
		}
		Engine::run( Migration::SECONDS_PER_REQUEST );
		return self::status();
	}

	/**
	 * POST /admin/migration/verify: copy again and verify after a failed
	 * verification (as Migration::handle_verify()).
	 *
	 * @return array|\WP_Error
	 */
	public static function verify() {
		$s = Engine::state();
		if ( ! isset( $s['status'] ) || 'verify_failed' !== $s['status'] ) {
			return new \WP_Error( 'eventful_not_failed', __( 'There is no failed verification to repeat.', 'eventful' ), array( 'status' => 409 ) );
		}
		if ( ! Migration::switch_enabled() ) {
			return new \WP_Error( 'eventful_paused', Migration::paused_message(), array( 'status' => 409 ) );
		}
		$s['status'] = 'running';
		$s['step']   = 'categories';
		$s['cursor'] = 0;
		update_option( Engine::STATE, $s, false );
		return self::status();
	}

	/**
	 * POST /admin/migration/rollback { confirm: "ROLLBACK", understood: true }.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function rollback( $r ) {
		if ( Migration::ROLLBACK !== trim( (string) $r->get_param( 'confirm' ) ) || ! $r->get_param( 'understood' ) ) {
			return new \WP_Error( 'eventful_confirm', __( 'Nothing was changed: the confirmation did not match.', 'eventful' ), array( 'status' => 400 ) );
		}
		$s = Engine::start_rollback();
		if ( is_wp_error( $s ) ) {
			$s->add_data( array( 'status' => 409 ) );
			return $s;
		}
		return self::status();
	}

	/**
	 * POST /admin/mode/return { understood: true }.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function return_to_tec( $r ) {
		if ( ! $r->get_param( 'understood' ) || Mode::STANDALONE !== Mode::provider() ) {
			return new \WP_Error( 'eventful_unchanged', __( 'Nothing was changed.', 'eventful' ), array( 'status' => 400 ) );
		}
		Migration::return_now();
		return self::status();
	}

	/**
	 * POST /admin/mode/choose { provider } (installs that have not chosen).
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array
	 */
	public static function choose( $r ) {
		$result = Mode_Page::choose( sanitize_key( (string) $r->get_param( 'provider' ) ) );
		return array_merge( self::status(), array( 'result' => $result ) );
	}

	/**
	 * POST /admin/mode/tec { action: activate|deactivate }: The Events
	 * Calendar's plugin, for finishing the move or returning to it.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function tec_plugin( $r ) {
		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$action = sanitize_key( (string) $r->get_param( 'action' ) );
		if ( 'deactivate' === $action ) {
			deactivate_plugins( Mode::TEC_PLUGIN );
			// The calendar addresses change owner: rebuild the rewrite rules
			// on the next request, when The Events Calendar's are gone.
			update_option( 'eventful_rewrite_flush', 1 );
		} elseif ( 'activate' === $action ) {
			$res = activate_plugin( Mode::TEC_PLUGIN );
			if ( is_wp_error( $res ) ) {
				$res->add_data( array( 'status' => 400 ) );
				return $res;
			}
		} else {
			return new \WP_Error( 'eventful_bad_action', __( 'Unknown action.', 'eventful' ), array( 'status' => 400 ) );
		}
		return array( 'done' => $action );
	}
}
