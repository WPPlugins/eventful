<?php
/**
 * WP-CLI: calendar mode and support (plan v2 G4, G7).
 *
 *     wp eventful mode status [--format=<table|json>]
 *     wp eventful mode choose <tec|standalone>
 *     wp eventful mode return [--yes]
 *     wp eventful diagnostics [--file=<path>]
 *
 * Moving The Events Calendar's data is `wp eventful migrate` (D-38).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

use ThemeAtelier\EventfulCore\Standalone\Admin\Diagnostics;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Show or change Eventful's calendar mode.
 */
final class Cli {

	/**
	 * Register the commands.
	 *
	 * @return void
	 */
	public static function register() {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'eventful mode', __CLASS__ );
			\WP_CLI::add_command( 'eventful diagnostics', array( __CLASS__, 'diagnostics' ) );
		}
	}

	/**
	 * Show the calendar mode, who serves the calendar, and event counts.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public function status( $args, $assoc ) {
		$run  = Engine::state();
		$data = array(
			'mode'           => Mode::provider(),
			'served_by'      => Mode_Page::served_by(),
			'tec'            => Mode_Page::tec(),
			'tec_data'       => Mode_Page::counts( Ids::SET_TEC ),
			'eventful_data'  => Mode_Page::counts( Ids::SET_EVENTFUL ),
			'switch_enabled' => Migration::switch_enabled(),
			'migration'      => $run ? $run['status'] : null,
		);
		if ( 'json' === ( isset( $assoc['format'] ) ? $assoc['format'] : '' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $data ) );
			return;
		}
		\WP_CLI::line( 'Mode:              ' . $data['mode'] );
		\WP_CLI::line( 'Calendar served by: ' . $data['served_by'] );
		\WP_CLI::line( 'The Events Calendar: ' . ( $data['tec']['loaded'] ? 'active ' . $data['tec']['version'] : ( $data['tec']['installed'] ? 'installed, not active' : 'not installed' ) ) );
		foreach ( array( 'tec_data' => 'TEC data', 'eventful_data' => 'Eventful data' ) as $k => $label ) {
			\WP_CLI::line( sprintf( '%-18s %d events, %d venues, %d organizers', $label . ':', $data[ $k ]['events'], $data[ $k ]['venues'], $data[ $k ]['organizers'] ) );
		}
		\WP_CLI::line( 'Moving to Standalone: ' . ( $data['switch_enabled'] ? 'enabled' : 'paused' ) );
		\WP_CLI::line( 'Last migration:    ' . ( $data['migration'] ? $data['migration'] : 'none' ) );
	}

	/**
	 * Choose the mode on an install that has not chosen yet (onboarding).
	 * A site with The Events Calendar's data moves with `wp eventful migrate run`.
	 *
	 * ## OPTIONS
	 *
	 * <mode>
	 * : tec or standalone.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public function choose( $args, $assoc ) {
		$want = isset( $args[0] ) ? (string) $args[0] : '';
		if ( ! in_array( $want, array( Mode::TEC, Mode::STANDALONE ), true ) ) {
			\WP_CLI::error( 'Use tec or standalone.' );
		}
		$r = Mode_Page::choose( $want );
		switch ( $r ) {
			case 'chose-tec':
			case 'chose-standalone':
				\WP_CLI::success( 'Mode: ' . Mode::provider() . '.' );
				return;
			case 'migrate':
				\WP_CLI::error( 'This site has The Events Calendar\'s data. Run `wp eventful migrate preflight`, then `wp eventful migrate run`.' );
				return;
			case 'paused':
				\WP_CLI::error( Migration::paused_message() );
				return;
			default:
				\WP_CLI::error( 'The mode was already chosen (' . Mode::provider() . '). Use `wp eventful migrate` or `wp eventful mode return`.' );
		}
	}

	/**
	 * Return to TEC Compatibility Mode. Eventful keeps its copies (hidden);
	 * The Events Calendar's data is as it was. Activate The Events Calendar
	 * yourself.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @subcommand return
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public function return_( $args, $assoc ) {
		if ( Mode::STANDALONE !== Mode::provider() ) {
			\WP_CLI::error( 'Standalone is not selected (mode: ' . Mode::provider() . ').' );
		}
		if ( empty( $assoc['yes'] ) ) {
			\WP_CLI::confirm( 'Return to TEC Compatibility Mode? Events added or changed in Eventful are not copied to The Events Calendar.' );
		}
		Migration::return_now();
		\WP_CLI::success( 'Mode: tec. Activate The Events Calendar if it is not active.' );
	}

	/**
	 * Write the diagnostic report (JSON, no personal data) to a file or the
	 * screen.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write to this file instead of the screen.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public static function diagnostics( $args, $assoc ) {
		$json = (string) wp_json_encode( Diagnostics::report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( empty( $assoc['file'] ) ) {
			\WP_CLI::line( $json );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI output file chosen by the user.
		if ( false === file_put_contents( (string) $assoc['file'], $json ) ) {
			\WP_CLI::error( 'Could not write ' . $assoc['file'] . '.' );
		}
		\WP_CLI::success( 'Written to ' . $assoc['file'] . '.' );
	}
}
