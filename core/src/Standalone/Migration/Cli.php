<?php
/**
 * WP-CLI: copy The Events Calendar's data into Eventful (D-38).
 *
 *     wp eventful migrate preflight [--format=<table|json>]
 *     wp eventful migrate run [--yes] [--dry-run] [--batch-size=<n>] [--no-switch] [--max-batches=<n>]
 *     wp eventful migrate status [--format=<table|json>]
 *     wp eventful migrate verify
 *     wp eventful migrate rollback [--yes]
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copy calendar data from The Events Calendar into Eventful, check it, and
 * switch to Standalone mode (or roll back).
 */
final class Cli {

	/**
	 * Register the command.
	 *
	 * @return void
	 */
	public static function register() {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'eventful migrate', __CLASS__ );
		}
	}

	/**
	 * Check what would block the migration. Read-only.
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
	public function preflight( $args, $assoc ) {
		$pre = Preflight::run();
		if ( 'json' === ( isset( $assoc['format'] ) ? $assoc['format'] : '' ) ) {
			\WP_CLI::line( (string) wp_json_encode( array( 'can_start' => ! $pre['blockers'], 'blockers' => $pre['blockers'], 'warnings' => $pre['warnings'], 'acks' => $pre['acks'], 'counts' => $pre['counts'], 'slug_conflicts' => $pre['slugs'] ) ) );
			return;
		}
		foreach ( $pre['counts'] as $kind => $c ) {
			\WP_CLI::line( is_array( $c ) ? sprintf( '%-10s %d to copy, %d skipped (trash/auto-draft)', $kind, $c['copy'], $c['skip'] ) : sprintf( '%-10s %d to copy', $kind, $c ) );
		}
		foreach ( $pre['warnings'] as $w ) {
			\WP_CLI::warning( $w[1] );
		}
		if ( $pre['slugs']['total'] ) {
			$rows = array();
			foreach ( $pre['slugs']['items'] as $i ) {
				$rows[] = array(
					'old_address'   => $i['old_url'],
					'eventful_item' => $i['kind'] . ' ' . $i['existing']['id'] . ( '' !== $i['existing']['status'] ? ' (' . $i['existing']['status'] . ')' : '' ) . ': ' . $i['existing']['title'],
					'gets_new_slug' => 'existing_moved' === $i['action'] ? 'eventful item' : 'copy (not public in TEC)',
					'new_slug'      => $i['new_slug'],
				);
			}
			\WP_CLI::line( 'Slugs already used in Eventful (' . $pre['slugs']['total'] . '):' );
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'old_address', 'eventful_item', 'gets_new_slug', 'new_slug' ) );
		}
		if ( $pre['blockers'] ) {
			foreach ( $pre['blockers'] as $b ) {
				\WP_CLI::line( 'BLOCKED (' . $b[0] . '): ' . $b[1] );
			}
			\WP_CLI::halt( 1 );
		}
		\WP_CLI::success( 'Nothing blocks the migration. Needs confirmation of: ' . implode( ', ', $pre['acks'] ) . '.' );
	}

	/**
	 * Copy everything, verify, and switch to Standalone. Resumes an
	 * unfinished run.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Confirm that a backup exists (and any theme problem will be fixed).
	 *
	 * [--dry-run]
	 * : Show what would be copied and what blocks it; write nothing.
	 *
	 * [--batch-size=<n>]
	 * : Items per batch (default 50).
	 *
	 * [--no-switch]
	 * : Copy and verify only; stay in TEC mode. Run again without it to switch.
	 *
	 * [--max-batches=<n>]
	 * : Stop after n batches (the next run continues).
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public function run( $args, $assoc ) {
		if ( ! empty( $assoc['dry-run'] ) ) {
			\WP_CLI::line( 'Dry run: nothing is written.' );
			$this->preflight( $args, array() );
			return;
		}
		$size = isset( $assoc['batch-size'] ) ? max( 1, (int) $assoc['batch-size'] ) : 0;
		if ( $size ) {
			add_filter( 'eventful_migration_batch_size', static function () use ( $size ) {
				return $size;
			} );
		}
		$state = Engine::state();
		if ( ! Engine::in_progress() && isset( $state['status'] ) && 'verified' === $state['status'] && empty( $assoc['no-switch'] ) ) {
			$state = Engine::finish_switch();
		} elseif ( ! Engine::in_progress() ) {
			$pre = Preflight::run();
			if ( empty( $assoc['yes'] ) ) {
				\WP_CLI::confirm( 'Copy The Events Calendar\'s data into Eventful and switch to Standalone? Confirm you have a database backup' . ( in_array( 'theme', $pre['acks'], true ) ? ' and will fix the theme problem reported by the preflight' : '' ) . ( in_array( 'content', $pre['acks'], true ) ? ', and understand that the pages and widgets the preflight lists as breaking (The Events Calendar\'s shortcodes or blocks that Eventful does not show) will break, or lose the listed settings, after the switch until you replace them' : '' ) . '.' );
			}
			$state = Engine::start( $pre['acks'], array( 'switch' => empty( $assoc['no-switch'] ) ) );
			if ( is_wp_error( $state ) ) {
				\WP_CLI::error( $state->get_error_message() );
			}
		} else {
			\WP_CLI::line( 'Resuming at step ' . $state['step'] . '.' );
		}
		$max   = isset( $assoc['max-batches'] ) ? max( 1, (int) $assoc['max-batches'] ) : 0;
		$state = Engine::run( 0, static function ( $s ) {
			\WP_CLI::log( sprintf( '%s · cursor %s', $s['step'], $s['cursor'] ) );
		}, $max );
		if ( is_wp_error( $state ) ) {
			\WP_CLI::error( $state->get_error_message() );
		}
		$this->print_state( $state );
		if ( Engine::in_progress() ) {
			\WP_CLI::warning( 'Stopped before the end. Run the command again to continue.' );
			return;
		}
		if ( 'verify_failed' === $state['status'] ) {
			\WP_CLI::error( 'Verification failed: the site stays in TEC mode. Fix the problems and run again, or roll back.', false );
			\WP_CLI::halt( 1 );
		}
		\WP_CLI::success( 'done' === $state['status'] ? 'Copied, verified and switched to Standalone.' : 'Copied and verified. Run again without --no-switch to switch.' );
	}

	/**
	 * Show the migration state.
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
		$state = Engine::state();
		$data  = array(
			'provider' => Mode::provider(),
			'state'    => $state,
			'map'      => Map::counts(),
		);
		if ( 'json' === ( isset( $assoc['format'] ) ? $assoc['format'] : '' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $data ) );
			return;
		}
		\WP_CLI::line( 'Mode: ' . $data['provider'] );
		if ( ! $state ) {
			\WP_CLI::line( 'No migration has run.' );
		} else {
			$this->print_state( $state );
		}
		foreach ( $data['map'] as $kind => $c ) {
			\WP_CLI::line( sprintf( 'Mapped %-10s %d done, %d unfinished', $kind, $c['done'], $c['partial'] ) );
		}
	}

	/**
	 * Check the copies against The Events Calendar's data again. Read-only.
	 * Exits with 1 when a check fails.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public function verify( $args, $assoc ) {
		if ( ! Map::exists() || ! Map::total() ) {
			\WP_CLI::error( 'Nothing was copied yet.' );
		}
		$v = Verifier::run();
		$this->print_state( array( 'verify' => $v ) );
		if ( ! $v['ok'] ) {
			\WP_CLI::error( 'Differences found.', false );
			\WP_CLI::halt( 1 );
		}
		\WP_CLI::success( 'Every copy matches The Events Calendar\'s data.' );
	}

	/**
	 * Delete the migration's copies and return to TEC mode. The Events
	 * Calendar's data is not touched. Events created or edited in Eventful
	 * after the migration are lost if they are copies.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 * @return void
	 */
	public function rollback( $args, $assoc ) {
		if ( empty( $assoc['yes'] ) ) {
			\WP_CLI::confirm( 'Delete every copy made by the migration (including changes made to them since) and return to TEC mode?' );
		}
		$state = Engine::rollback();
		if ( is_wp_error( $state ) ) {
			\WP_CLI::error( $state->get_error_message() );
		}
		$this->print_state( $state );
		\WP_CLI::success( 'Rolled back. Mode: ' . Mode::provider() . '.' );
	}

	/**
	 * Print a state summary.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private function print_state( array $state ) {
		\WP_CLI::line( sprintf( 'Run %s: %s (step %s)', isset( $state['run_id'] ) ? $state['run_id'] : '-', isset( $state['status'] ) ? $state['status'] : '-', isset( $state['step'] ) ? $state['step'] : '-' ) );
		foreach ( isset( $state['counts'] ) ? (array) $state['counts'] : array() as $kind => $c ) {
			$parts = array();
			foreach ( $c as $k => $n ) {
				if ( $n ) {
					$parts[] = "{$k} {$n}";
				}
			}
			\WP_CLI::line( sprintf( '  %-10s %s', $kind, implode( ', ', $parts ) ) );
		}
		if ( ! empty( $state['verify']['checks'] ) ) {
			foreach ( $state['verify']['checks'] as $c ) {
				\WP_CLI::line( sprintf( '  [%s] %s%s', true === $c['ok'] ? 'ok' : ( null === $c['ok'] ? '--' : 'FAIL' ), $c['label'], '' !== $c['detail'] ? ' — ' . $c['detail'] : '' ) );
			}
		}
		if ( ! empty( $state['report']['unmapped_meta'] ) ) {
			\WP_CLI::line( '  Not copied (no Eventful equivalent): ' . implode( ', ', array_map( static function ( $k, $n ) {
				return "{$k} ×{$n}";
			}, array_keys( $state['report']['unmapped_meta'] ), $state['report']['unmapped_meta'] ) ) );
		}
		foreach ( isset( $state['report']['problems'] ) ? $state['report']['problems'] : array() as $p ) {
			\WP_CLI::line( sprintf( '  ! %s %d: %s', $p['kind'], $p['old_id'], $p['text'] ) );
		}
	}
}
