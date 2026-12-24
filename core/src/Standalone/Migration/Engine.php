<?php
/**
 * The migration engine (D-38): copies The Events Calendar's data into
 * Eventful's own post types, step by step, in batches, idempotently and
 * resumably; and rolls a migration back.
 *
 * Steps: categories → venues → organizers → events (with meta, relationships,
 * categories, tags, comments) → verify → switch (provider = standalone).
 * The switch happens only when every verification check passes.
 *
 * - Batches of 50 (filter `eventful_migration_batch_size`).
 * - State in the `eventful_migration_run` option; a lock option keeps two
 *   requests from running batches at the same time.
 * - Interrupted at any point (timeout, fatal error, closed tab): the next
 *   call continues from the saved cursor. The mapping table prevents
 *   duplicates; half-written copies are completed.
 * - Running it again later re-syncs copies whose source changed and copies
 *   new items; unchanged items are left alone.
 * - Rollback deletes only the copies listed in the mapping table (and
 *   carrying the marker), then selects TEC mode again.
 *
 * The Events Calendar's posts, meta, terms, comments, tables and options are
 * only read.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Migration;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration as Migration_Screen;
use ThemeAtelier\EventfulCore\Standalone\Capabilities;
use ThemeAtelier\EventfulCore\Standalone\Settings_Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Engine {

	const STATE    = 'eventful_migration_run';
	const LOCK     = 'eventful_migration_lock';
	const LOCK_TTL = 300;
	const BATCH    = 50;

	const STEPS          = array( 'categories', 'venues', 'organizers', 'series', 'events', 'occurrences', 'verify', 'switch' );
	const ROLLBACK_STEPS = array( 'occurrences', 'events', 'series', 'comments', 'venues', 'organizers', 'categories', 'slugs', 'finish' );

	/** Step => mapping kind (copy steps). */
	const STEP_KIND = array( 'categories' => 'category', 'venues' => 'venue', 'organizers' => 'organizer', 'series' => 'series', 'events' => 'event', 'occurrences' => 'occurrence', 'comments' => 'comment' );

	/**
	 * Batch size.
	 *
	 * @return int
	 */
	public static function batch_size() {
		return max( 1, (int) apply_filters( 'eventful_migration_batch_size', self::BATCH ) );
	}

	/**
	 * Saved state (empty array when nothing ran or after a rollback).
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Save state.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private static function save( array $state ) {
		$state['updated_at'] = time();
		update_option( self::STATE, $state, false );
	}

	/**
	 * Whether a migration or rollback is in progress (not finished).
	 *
	 * @return bool
	 */
	public static function in_progress() {
		$s = self::state();
		return isset( $s['status'] ) && in_array( $s['status'], array( 'running', 'rolling_back' ), true );
	}

	/**
	 * Empty report.
	 *
	 * @return array
	 */
	public static function empty_report() {
		return array(
			'unmapped_meta'       => array(),
			'unmapped_taxonomies' => array(),
			'orphan_links'        => array(),
			'slug_changes'        => array(),
			'slug_conflicts'      => array(),
			'problems'            => array(),
		);
	}

	/* ── Lock ──────────────────────────────────────────────────────────── */

	/**
	 * Take the lock (a stale lock, older than LOCK_TTL, is taken over).
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', 'no' ) ) {
			return true;
		}
		$at = (int) get_option( self::LOCK, 0 );
		if ( $at && time() - $at < self::LOCK_TTL ) {
			return false;
		}
		update_option( self::LOCK, time(), false );
		return true;
	}

	/**
	 * Release the lock.
	 *
	 * @return void
	 */
	private static function unlock() {
		delete_option( self::LOCK );
	}

	/**
	 * Whether another request holds a fresh lock.
	 *
	 * @return bool
	 */
	public static function locked() {
		$at = (int) get_option( self::LOCK, 0 );
		return $at && time() - $at < self::LOCK_TTL;
	}

	/* ── Migration ─────────────────────────────────────────────────────── */

	/**
	 * Start a migration (after the preflight and the user's confirmations).
	 * An unfinished migration is resumed instead.
	 *
	 * @param string[] $acks   Given acknowledgements.
	 * @param array    $opts   switch (bool, default true): select Standalone when verified.
	 * @return array|\WP_Error State.
	 */
	public static function start( array $acks = array(), array $opts = array() ) {
		$state = self::state();
		if ( isset( $state['status'] ) && 'running' === $state['status'] ) {
			return $state; // Resume.
		}
		if ( isset( $state['status'] ) && 'rolling_back' === $state['status'] ) {
			return new \WP_Error( 'eventful_rolling_back', __( 'A rollback is in progress. Let it finish first.', 'eventful' ) );
		}
		$pre = Preflight::run();
		if ( $pre['blockers'] ) {
			return new \WP_Error( 'eventful_blocked', implode( ' ', wp_list_pluck( $pre['blockers'], 1 ) ), $pre['blockers'] );
		}
		$missing = array_diff( $pre['acks'], $acks );
		if ( $missing ) {
			/* translators: %s: missing confirmations */
			return new \WP_Error( 'eventful_ack', sprintf( __( 'Missing confirmation: %s.', 'eventful' ), implode( ', ', $missing ) ) );
		}
		Map::install();
		// Rows left by an earlier run that no longer match the site (a restore
		// from a backup that didn't hold the table): drop them first (BUG-019).
		$pruned = Map::prune();
		Capabilities::ensure();
		$state = array(
			'run_id'     => strtolower( wp_generate_password( 12, false ) ),
			'mode'       => 'migrate',
			'status'     => 'running',
			'step'       => self::STEPS[0],
			'cursor'     => 0,
			'started_at' => time(),
			'user'       => get_current_user_id(),
			'acks'       => array_values( $acks ),
			'switch'     => ! isset( $opts['switch'] ) || $opts['switch'],
			'sources'    => $pre['counts'],
			'counts'     => array(),
			'batches'    => 0,
			'report'     => self::empty_report(),
			'verify'     => null,
			'pruned'     => $pruned,
		);
		self::save( $state );
		return $state;
	}

	/**
	 * Run one batch of the current step (migration or rollback).
	 *
	 * @return array|\WP_Error State after the batch.
	 */
	public static function step() {
		$state = self::state();
		if ( ! self::in_progress() ) {
			return $state;
		}
		// Off switch (G3): a paused release continues no migration; its
		// copies stay until the run is rolled back or the switch is on again.
		if ( 'rollback' !== $state['mode'] && ! Migration_Screen::switch_enabled() ) {
			return new \WP_Error( 'eventful_paused', Migration_Screen::paused_message() );
		}
		if ( ! self::lock() ) {
			return new \WP_Error( 'eventful_locked', __( 'Another request is working on the migration. Try again in a moment.', 'eventful' ) );
		}
		try {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled.
			}
			wp_defer_term_counting( true );
			wp_defer_comment_counting( true );
			$state = 'rollback' === $state['mode'] ? self::rollback_batch( $state ) : self::migrate_batch( $state );
			$state['batches'] = isset( $state['batches'] ) ? $state['batches'] + 1 : 1;
			self::save( $state );
		} finally {
			wp_defer_term_counting( false );
			wp_defer_comment_counting( false );
			self::unlock();
		}
		return self::state();
	}

	/**
	 * Run batches until finished, stopped, or out of time.
	 *
	 * @param int           $seconds  Time budget (0 = no limit).
	 * @param callable|null $on_batch Called with the state after each batch.
	 * @param int           $max      Most batches (0 = no limit).
	 * @return array|\WP_Error
	 */
	public static function run( $seconds = 0, $on_batch = null, $max = 0 ) {
		$t0 = microtime( true );
		$n  = 0;
		$s  = self::state();
		while ( self::in_progress() ) {
			$s = self::step();
			if ( is_wp_error( $s ) ) {
				return $s;
			}
			$n++;
			if ( $on_batch ) {
				call_user_func( $on_batch, $s );
			}
			if ( ( $seconds && microtime( true ) - $t0 >= $seconds ) || ( $max && $n >= $max ) ) {
				break;
			}
		}
		return $s;
	}

	/**
	 * Count one result.
	 *
	 * @param array  $state  State.
	 * @param string $kind   Kind.
	 * @param string $action created|updated|unchanged|skipped.
	 * @return array
	 */
	private static function count( array $state, $kind, $action ) {
		if ( ! isset( $state['counts'][ $kind ] ) ) {
			$state['counts'][ $kind ] = array( 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'deleted' => 0 );
		}
		$state['counts'][ $kind ][ $action ]++;
		return $state;
	}

	/**
	 * Advance to the next step.
	 *
	 * @param array $state State.
	 * @param array $steps Step list.
	 * @return array
	 */
	private static function advance( array $state, array $steps ) {
		$i               = array_search( $state['step'], $steps, true );
		$state['step']   = isset( $steps[ $i + 1 ] ) ? $steps[ $i + 1 ] : 'end';
		$state['cursor'] = 0;
		return $state;
	}

	/**
	 * One migration batch.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function migrate_batch( array $state ) {
		$batch           = self::batch_size();
		Copier::$report  = isset( $state['report'] ) ? $state['report'] : self::empty_report();
		switch ( $state['step'] ) {
			case 'categories':
				$terms = array_slice( Copier::source_terms(), (int) $state['cursor'], $batch );
				foreach ( $terms as $term ) {
					$r     = Copier::copy_term( $term, $state['run_id'] );
					$state = self::count( $state, 'category', $r['action'] );
					$state['cursor']++;
					$state['report'] = Copier::$report;
					self::save( $state );
				}
				if ( count( $terms ) < $batch ) {
					$state = self::advance( $state, self::STEPS );
				}
				break;

			case 'venues':
			case 'organizers':
			case 'series':
			case 'events':
				$kind = self::STEP_KIND[ $state['step'] ];
				$ids  = Copier::source_ids( $kind, (int) $state['cursor'], $batch );
				foreach ( $ids as $id ) {
					$r               = Copier::copy_post( $kind, $id, $state['run_id'] );
					$state           = self::count( $state, $kind, $r['action'] );
					$state['cursor'] = $id;
					$state['report'] = Copier::$report;
					self::save( $state );
				}
				if ( count( $ids ) < $batch ) {
					$state = self::advance( $state, self::STEPS );
				}
				break;

			case 'occurrences':
				// The other dates of recurring events (D-72).
				$ids = Occurrences::supported() ? Occurrences::source_ids( (int) $state['cursor'], $batch ) : array();
				foreach ( $ids as $id ) {
					foreach ( Occurrences::copy_series( $id, $state['run_id'] ) as $action => $n ) {
						for ( $i = 0; $i < $n; $i++ ) {
							$state = self::count( $state, Occurrences::KIND, $action );
						}
					}
					$state['cursor'] = $id;
					$state['report'] = Copier::$report;
					self::save( $state );
				}
				if ( count( $ids ) < $batch ) {
					$state = self::advance( $state, self::STEPS );
				}
				break;

			case 'verify':
				$state['verify'] = Verifier::run();
				if ( $state['verify']['ok'] ) {
					$state = self::advance( $state, self::STEPS );
					if ( empty( $state['switch'] ) ) {
						$state['status'] = 'verified';
					}
				} else {
					$state['status'] = 'verify_failed';
				}
				break;

			case 'switch':
				$settings = Settings_Import::run();
				Mode::set_migration( array(
					'model'             => 'copy',
					'run_id'            => $state['run_id'],
					'switched_at'       => time(),
					'switched_by'       => get_current_user_id(),
					'acks'              => $state['acks'],
					'returned_at'       => 0,
					'settings_imported' => $settings['imported'],
					'settings_previous' => $settings['previous'],
					'settings_skipped'  => array_keys( $settings['skipped'] ),
				) );
				Mode::set_provider( Mode::STANDALONE, 'migration' );
				$state           = self::advance( $state, self::STEPS );
				$state['status'] = 'done';
				break;

			default:
				$state['status'] = 'done';
		}
		$state['report'] = Copier::$report;
		return $state;
	}

	/**
	 * Re-run the verification (after fixing a problem) and continue.
	 *
	 * @return array
	 */
	public static function retry_verify() {
		$state = self::state();
		if ( isset( $state['status'] ) && in_array( $state['status'], array( 'verify_failed', 'verified' ), true ) ) {
			$state['status'] = 'running';
			$state['step']   = 'verify';
			self::save( $state );
		}
		return self::state();
	}

	/**
	 * After a verified run without the switch (`--no-switch`): switch now.
	 *
	 * @return array
	 */
	public static function finish_switch() {
		$state = self::state();
		if ( isset( $state['status'] ) && 'verified' === $state['status'] ) {
			// Verify again first: the copies may have changed since the
			// run stopped before the switch (security review).
			$state['status'] = 'running';
			$state['step']   = 'verify';
			$state['switch'] = true;
			self::save( $state );
		}
		return self::state();
	}

	/* ── Rollback ──────────────────────────────────────────────────────── */

	/**
	 * Start a rollback, from any state (running, stopped, failed, finished).
	 *
	 * @return array|\WP_Error
	 */
	public static function start_rollback() {
		$state = self::state();
		if ( isset( $state['status'] ) && 'rolling_back' === $state['status'] ) {
			return $state; // Resume.
		}
		if ( self::locked() ) {
			return new \WP_Error( 'eventful_locked', __( 'Another request is working on the migration. Try again in a moment.', 'eventful' ) );
		}
		if ( ! Map::total() && ! $state ) {
			return new \WP_Error( 'eventful_nothing', __( 'There is no migration to roll back.', 'eventful' ) );
		}
		$state = array(
			'run_id'      => isset( $state['run_id'] ) ? $state['run_id'] : '',
			'mode'        => 'rollback',
			'status'      => 'rolling_back',
			'step'        => self::ROLLBACK_STEPS[0],
			'cursor'      => 0,
			'started_at'  => time(),
			'user'        => get_current_user_id(),
			'from_status' => isset( $state['status'] ) ? $state['status'] : '',
			'counts'      => array(),
			'batches'     => 0,
			'report'      => array( 'kept' => array() ),
		);
		self::save( $state );
		return $state;
	}

	/**
	 * One rollback batch.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function rollback_batch( array $state ) {
		$step = $state['step'];
		if ( 'finish' === $step || 'end' === $step ) {
			// Back to The Events Calendar only where it is installed (D-55); a
			// copy of the events it left behind is rolled back in Standalone.
			if ( Mode::STANDALONE === Mode::provider() && Mode::tec_installed() ) {
				Mode::set_provider( Mode::TEC, 'rollback' );
			}
			Mode::set_migration( array( 'rolled_back_at' => time(), 'returned_at' => time() ) );
			$state['status'] = 'rolled_back';
			$state['step']   = 'end';
			return $state;
		}
		if ( 'slugs' === $step ) {
			// Give Eventful's own events and categories their slugs back (D-43).
			$r = Slugs::restore( self::batch_size() );
			if ( ! isset( $state['report']['slugs_kept'] ) ) {
				$state['report']['slugs_kept'] = array();
			}
			$state['report']['slugs_kept'] = array_slice( array_merge( $state['report']['slugs_kept'], $r['kept'] ), 0, 100 );
			$state['counts']['slugs']      = array( 'restored' => ( isset( $state['counts']['slugs']['restored'] ) ? $state['counts']['slugs']['restored'] : 0 ) + $r['done'] );
			if ( ! $r['more'] ) {
				$state = self::advance( $state, self::ROLLBACK_STEPS );
			}
			return $state;
		}
		$kind = self::STEP_KIND[ $step ];
		$rows = Map::rows( $kind, self::batch_size() );
		foreach ( $rows as $row ) {
			$result = self::delete_copy( $kind, (int) $row['old_id'], (int) $row['new_id'] );
			if ( 'kept' === $result && count( $state['report']['kept'] ) < 100 ) {
				$state['report']['kept'][] = array( 'kind' => $kind, 'id' => (int) $row['new_id'] );
			}
			$state = self::count( $state, $kind, 'kept' === $result ? 'skipped' : 'deleted' );
			Map::delete( $kind, (int) $row['old_id'] );
			self::save( $state );
		}
		if ( ! $rows ) {
			if ( in_array( $kind, array( 'venue', 'organizer' ), true ) ) {
				Copier::delete_unused_linked_terms( $kind );
			}
			$state = self::advance( $state, self::ROLLBACK_STEPS );
		}
		return $state;
	}

	/**
	 * Delete one copy, only if it is ours (right type and marker).
	 *
	 * @param string $kind   Kind.
	 * @param int    $old_id Source ID (marker value).
	 * @param int    $new_id Copy ID.
	 * @return string deleted | gone (already deleted) | kept (exists but is not a copy).
	 */
	private static function delete_copy( $kind, $old_id, $new_id ) {
		if ( ! $new_id ) {
			return 'gone';
		}
		if ( 'category' === $kind ) {
			$term = get_term( $new_id, Ids::eventful( 'CATEGORY' ) );
			if ( ! $term || is_wp_error( $term ) ) {
				return 'gone';
			}
			if ( (int) get_term_meta( $new_id, Copier::MARKER, true ) !== $old_id ) {
				return 'kept';
			}
			return true === wp_delete_term( $new_id, Ids::eventful( 'CATEGORY' ) ) ? 'deleted' : 'kept';
		}
		if ( 'comment' === $kind ) {
			$c = get_comment( $new_id );
			if ( ! $c ) {
				return 'gone';
			}
			if ( (int) get_comment_meta( $new_id, Copier::MARKER, true ) !== $old_id ) {
				return 'kept';
			}
			return wp_delete_comment( $new_id, true ) ? 'deleted' : 'kept';
		}
		if ( Occurrences::KIND === $kind ) {
			// The first date is the event's own copy: the events step deletes it.
			if ( ! Occurrences::is_ours( $new_id, $old_id ) ) {
				return 'gone';
			}
			wp_clear_scheduled_hook( 'publish_future_post', array( $new_id ) );
			return wp_delete_post( $new_id, true ) ? 'deleted' : 'gone';
		}
		$types = Copier::post_kinds();
		$post  = get_post( $new_id );
		if ( ! $post ) {
			return 'gone';
		}
		if ( $types[ $kind ][1] !== $post->post_type || (int) get_post_meta( $new_id, Copier::MARKER, true ) !== $old_id ) {
			return 'kept';
		}
		wp_clear_scheduled_hook( 'publish_future_post', array( $new_id ) );
		return wp_delete_post( $new_id, true ) ? 'deleted' : 'kept';
	}

	/**
	 * Run a whole rollback now (CLI and tests).
	 *
	 * @return array|\WP_Error
	 */
	public static function rollback() {
		$s = self::start_rollback();
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		return self::run();
	}

	/**
	 * Forget a finished run's state (keeps the mapping table).
	 *
	 * @return void
	 */
	public static function clear() {
		if ( ! self::in_progress() ) {
			delete_option( self::STATE );
		}
	}
}
