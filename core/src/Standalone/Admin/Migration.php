<?php
/**
 * The migration to Standalone (D-38): scan → preview → backup → confirm →
 * copy (in batches) → verify → switch, plus the rollback and the return to
 * TEC Compatibility Mode.
 *
 * Eventful has its own post types, taxonomy and meta. The migration COPIES The
 * Events Calendar's events, venues, organizers, categories, tags and comments
 * into them (Migration\Engine). The Events Calendar's data is only read, so
 * switching back is always safe. The Events Calendar is never deactivated for
 * the user; they do it themselves when ready.
 *
 * Guards: preflight blockers (recurring events, tickets, old Eventful
 * versions, off switch) disable the start; the user confirms a backup (and a
 * theme fix when needed) and types SWITCH.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;
use ThemeAtelier\EventfulCore\Standalone\Settings;
use ThemeAtelier\EventfulCore\Standalone\Settings_Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Migration {

	/**
	 * Emergency off switch (plan v2 G3), shipped value. A plugin update can set
	 * this to false to pause new migrations to Standalone on every site,
	 * without any remote call. Sites already in Standalone, a migration in
	 * progress, the rollback and the return to TEC are never affected.
	 */
	const SWITCH_ENABLED_DEFAULT = true;

	/** Per-site override: a falsy value pauses new migrations on this site. */
	const SWITCH_OPTION = 'eventful_migration_enabled';

	const STEPS    = array( 'scan', 'preview', 'backup', 'confirm', 'copy', 'report' );
	const CONFIRM  = 'SWITCH';
	const ROLLBACK = 'ROLLBACK';

	/** Seconds of work per admin request before the page reloads. */
	const SECONDS_PER_REQUEST = 8;

	/**
	 * Whether a migration of existing calendar data to Standalone may start.
	 *
	 * The shipped default, then the site option (which can only pause), then
	 * the `eventful_migration_enabled` filter (developers; can do either).
	 *
	 * @return bool
	 */
	public static function switch_enabled() {
		$on  = self::SWITCH_ENABLED_DEFAULT;
		$opt = get_option( self::SWITCH_OPTION, null );
		if ( null !== $opt && ! in_array( strtolower( trim( (string) $opt ) ), array( '1', 'true', 'yes', 'on' ), true ) ) {
			$on = false;
		}
		return (bool) apply_filters( 'eventful_migration_enabled', $on );
	}

	/**
	 * Standalone mode and the migration are a beta in 3.0.0 (owner decision,
	 * 2026-12-14). Shown on the Calendar Mode page and every migration step.
	 *
	 * @return string
	 */
	public static function beta_note() {
		return __( 'Beta: Standalone mode and the move from The Events Calendar are new in Eventful 3.0.0. Make a full backup before you start, and if anything looks wrong, send the diagnostic report (Eventful → Migration → Download diagnostic report) to Eventful support. You can return to The Events Calendar at any time.', 'eventful' );
	}

	/**
	 * Text shown wherever a migration would start while it is paused.
	 *
	 * @return string
	 */
	public static function paused_message() {
		if ( Map::total() || Engine::in_progress() ) {
			// A run started (or finished and was returned from) before the pause:
			// its copies exist, so "nothing was changed" would not be true.
			return __( 'Moving to Standalone is paused in this version of Eventful. Your calendar keeps running with The Events Calendar. A migration started before the pause left copies of your events (not shown to visitors): roll it back to delete them, or keep them until an update turns moving back on. The Events Calendar\'s data was not changed.', 'eventful' );
		}
		return __( 'Moving to Standalone is paused in this version of Eventful. Your calendar keeps running with The Events Calendar, and nothing on your site was changed. An update will turn it back on.', 'eventful' );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_eventful_migration_start', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_eventful_migration_continue', array( __CLASS__, 'handle_continue' ) );
		add_action( 'admin_post_eventful_migration_verify', array( __CLASS__, 'handle_verify' ) );
		add_action( 'admin_post_eventful_migration_rollback', array( __CLASS__, 'handle_rollback' ) );
		add_action( 'admin_post_eventful_mode_return', array( __CLASS__, 'handle_return' ) );
	}

	/* ── Steps ──────────────────────────────────────────────────────────── */

	/**
	 * Render one step.
	 *
	 * @param string $step Step.
	 * @return void
	 */
	public static function render_step( $step ) {
		if ( 'copy' === $step || 'report' === $step ) {
			'copy' === $step ? self::render_progress() : self::render_report();
			return;
		}
		if ( Engine::in_progress() ) {
			self::render_progress();
			return;
		}
		if ( Mode::STANDALONE === Mode::provider() ) {
			echo '<p>' . esc_html__( 'Standalone is already selected.', 'eventful' ) . ' <a href="' . esc_url( Mode_Page::url() ) . '">' . esc_html__( 'Back to Migration', 'eventful' ) . '</a></p>';
			return;
		}
		if ( ! self::switch_enabled() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( self::paused_message() ) . '</p></div><p><a href="' . esc_url( Mode_Page::url() ) . '">' . esc_html__( 'Back to Migration', 'eventful' ) . '</a></p>';
			return;
		}
		$pre    = Preflight::run();
		$labels = array(
			'scan'    => __( '1. Scan', 'eventful' ),
			'preview' => __( '2. Preview', 'eventful' ),
			'backup'  => __( '3. Backup', 'eventful' ),
			'confirm' => __( '4. Copy', 'eventful' ),
		);
		echo '<h2>' . esc_html__( 'Move to Standalone (beta)', 'eventful' ) . '</h2>';
		echo '<div class="notice notice-warning inline"><p>' . esc_html( self::beta_note() ) . '</p></div><p>';
		foreach ( $labels as $k => $label ) {
			echo $k === $step ? '<strong>' . esc_html( $label ) . '</strong>' : esc_html( $label );
			echo ' &rsaquo; ';
		}
		echo esc_html__( '5. Verify and switch', 'eventful' ) . '</p>';
		switch ( $step ) {
			case 'scan':
				self::render_scan( $pre );
				break;
			case 'preview':
				self::render_preview( $pre );
				break;
			case 'backup':
				self::render_backup( $pre );
				break;
			case 'confirm':
				self::render_confirm( $pre );
				break;
		}
	}

	/**
	 * Next-step button.
	 *
	 * @param string $step  Next step.
	 * @param string $label Label.
	 * @return void
	 */
	private static function next( $step, $label ) {
		printf(
			'<p><a class="button button-primary" href="%1$s">%2$s</a> <a class="button" href="%3$s">%4$s</a></p>',
			esc_url( Mode_Page::url( array( 'step' => $step ) ) ),
			esc_html( $label ),
			esc_url( Mode_Page::url() ),
			esc_html__( 'Cancel', 'eventful' )
		);
	}

	/**
	 * Blockers (start disabled) and warnings.
	 *
	 * @param array $pre Preflight::run().
	 * @return void
	 */
	private static function render_findings( array $pre ) {
		foreach ( $pre['blockers'] as $b ) {
			printf( '<div class="notice notice-error inline"><p><strong>%1$s</strong> %2$s</p></div>', esc_html__( 'Cannot start:', 'eventful' ), esc_html( $b[1] ) );
		}
		foreach ( $pre['warnings'] as $w ) {
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', in_array( $w[0], array( 'theme', 'content' ), true ) ? 'error' : ( in_array( $w[0], array( 'content-info', 'recurring-info' ), true ) ? 'info' : 'warning' ), esc_html( $w[1] ) );
		}
		if ( ! $pre['blockers'] && ! $pre['warnings'] ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Nothing found that would stop the move to Standalone.', 'eventful' ) . '</p></div>';
		}
	}

	/**
	 * Step 1: scan results.
	 *
	 * @param array $pre Preflight.
	 * @return void
	 */
	private static function render_scan( array $pre ) {
		$c = $pre['counts'];
		?>
		<p><?php esc_html_e( 'This scan only reads your site. Nothing is changed.', 'eventful' ); ?></p>
		<h3><?php esc_html_e( 'The Events Calendar\'s data', 'eventful' ); ?></h3>
		<ul class="ul-disc">
			<?php /* translators: 1: count, 2: skipped */ ?>
			<li><?php echo esc_html( sprintf( __( '%1$d events to copy (%2$d in the trash are not copied)', 'eventful' ), $c['event']['copy'], $c['event']['skip'] ) ); ?></li>
			<?php /* translators: %d: count */ ?>
			<li><?php echo esc_html( sprintf( __( '%d venues', 'eventful' ), $c['venue']['copy'] ) ); ?></li>
			<?php /* translators: %d: count */ ?>
			<li><?php echo esc_html( sprintf( __( '%d organizers', 'eventful' ), $c['organizer']['copy'] ) ); ?></li>
			<?php /* translators: 1: categories, 2: tags */ ?>
			<li><?php echo esc_html( sprintf( __( '%1$d event categories, %2$d tags used on events', 'eventful' ), $c['category'], $pre['scan']['counts']['tags'] ) ); ?></li>
		</ul>
		<h3><?php esc_html_e( 'Findings', 'eventful' ); ?></h3>
		<?php self::render_findings( $pre ); ?>
		<p class="description"><?php esc_html_e( 'The full report (theme and plugin code, template overrides) is under Eventful → Tools → Compatibility scan.', 'eventful' ); ?></p>
		<?php
		if ( $pre['blockers'] ) {
			echo '<p><a class="button" href="' . esc_url( Mode_Page::url() ) . '">' . esc_html__( 'Back to Migration', 'eventful' ) . '</a></p>';
			return;
		}
		self::next( 'preview', __( 'Continue to preview', 'eventful' ) );
	}

	/**
	 * Step 2: what is copied, what stays.
	 *
	 * @param array $pre Preflight.
	 * @return void
	 */
	private static function render_preview( array $pre ) {
		$plan = Settings_Import::plan();
		$slug = isset( $plan['values']['events_slug'] ) ? (string) $plan['values']['events_slug'] : (string) Settings::get( 'events_slug', 'events' );
		?>
		<h3><?php esc_html_e( 'What is copied', 'eventful' ); ?></h3>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'Events, venues, organizers and event categories are copied into Eventful\'s own events, venues, organizers and categories: titles, content, excerpts, slugs, statuses, authors, dates, featured images, event details, categories (with their order), tags and comments.', 'eventful' ); ?></li>
			<li><?php esc_html_e( 'Copies keep their slugs, so event and category addresses stay the same. If an event or category you created in Eventful already uses a slug, it is listed below.', 'eventful' ); ?></li>
			<?php /* translators: 1: events slug */ ?>
			<li><?php echo esc_html( sprintf( __( 'Calendar addresses stay the same: /%1$s/, /%1$s/month/, /%1$s/category/…, single events, iCal links.', 'eventful' ), $slug ) ); ?></li>
			<li><?php esc_html_e( 'Calendar settings are copied to Eventful → Settings → Events (see below).', 'eventful' ); ?></li>
			<li><?php esc_html_e( 'Data from other plugins that has no place in Eventful is listed in the report after the copy.', 'eventful' ); ?></li>
		</ul>
		<h3><?php esc_html_e( 'What stays as it is', 'eventful' ); ?></h3>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'The Events Calendar\'s events, venues, organizers, categories, settings and tables. Nothing of it is changed or deleted, so you can return to The Events Calendar at any time.', 'eventful' ); ?></li>
			<li><?php esc_html_e( 'Your Eventful layouts, shortcodes, blocks and Replace Layout settings.', 'eventful' ); ?></li>
		</ul>
		<h3><?php esc_html_e( 'After the move', 'eventful' ); ?></h3>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'You edit events in Eventful → Events. Changes made there are not copied back to The Events Calendar.', 'eventful' ); ?></li>
			<li><?php esc_html_e( 'Once The Events Calendar is deactivated, Eventful shows the calendar pages (list, month, day, single events) with its own templates and styles.', 'eventful' ); ?></li>
			<li><?php esc_html_e( 'Not available in Standalone: recurring events, tickets/RSVP, Filter Bar, week/photo/map views, venue and organizer pages, and other add-ons for The Events Calendar.', 'eventful' ); ?></li>
		</ul>
		<?php self::render_settings_plan( $plan ); ?>
		<?php self::render_slug_conflicts( $pre['slugs'] ); ?>
		<?php self::render_content_scan( $pre['content'] ); ?>
		<h3><?php esc_html_e( 'Check before you start', 'eventful' ); ?></h3>
		<?php
		self::render_findings( $pre );
		if ( ! $pre['blockers'] ) {
			self::next( 'backup', __( 'Continue', 'eventful' ) );
		}
	}

	/**
	 * Slugs already used by Eventful's own events or categories (D-43).
	 *
	 * @param array $found Migration\Slugs::find().
	 * @return void
	 */
	private static function render_slug_conflicts( array $found ) {
		echo '<h3>' . esc_html__( 'Slugs already used in Eventful', 'eventful' ) . '</h3>';
		if ( ! $found['total'] ) {
			echo '<p>' . esc_html__( 'None: every copy keeps its slug and address.', 'eventful' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'These events or categories you created in Eventful use the same slug as one of The Events Calendar\'s. The old address keeps showing The Events Calendar\'s published event or category: your Eventful item moves to the new slug shown. A draft or private event had no public address, so its copy gets the new slug instead. A rollback gives your Eventful items their slugs back.', 'eventful' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Old address', 'eventful' ) . '</th><th>' . esc_html__( 'Already used by (Eventful)', 'eventful' ) . '</th><th>' . esc_html__( 'What happens', 'eventful' ) . '</th></tr></thead><tbody>';
		foreach ( $found['items'] as $i ) {
			$ex    = $i['existing'];
			$title = '' !== $ex['title'] ? $ex['title'] : '#' . $ex['id'];
			$edit  = 'event' === $i['kind'] ? get_edit_post_link( $ex['id'], 'raw' ) : get_edit_term_link( $ex['id'] );
			if ( 'existing_moved' === $i['action'] ) {
				/* translators: %s: new slug */
				$what = sprintf( __( 'The copy keeps this address. Your Eventful item moves to the slug %s.', 'eventful' ), $i['new_slug'] );
			} else {
				/* translators: 1: post status, 2: new slug */
				$what = sprintf( __( 'Not public in The Events Calendar (%1$s): the copy gets the slug %2$s, your Eventful item keeps the address.', 'eventful' ), $i['old_status'], $i['new_slug'] );
			}
			printf(
				'<tr><td><code>%1$s</code></td><td>%2$s%3$s</td><td>%4$s</td></tr>',
				esc_html( $i['old_url'] ),
				$edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ),
				'' !== $ex['status'] ? ' <span class="description">(' . esc_html( $ex['status'] ) . ')</span>' : '',
				esc_html( $what )
			);
		}
		echo '</tbody></table>';
		if ( $found['total'] > count( $found['items'] ) ) {
			/* translators: %d: number of conflicts not listed */
			echo '<p class="description">' . esc_html( sprintf( __( 'And %d more.', 'eventful' ), $found['total'] - count( $found['items'] ) ) ) . '</p>';
		}
	}

	/**
	 * Content using The Events Calendar's shortcodes or blocks (G6).
	 *
	 * @param array $scan Compat\Content_Scan::run().
	 * @return void
	 */
	private static function render_content_scan( array $scan ) {
		echo '<h3>' . esc_html__( 'Pages that use The Events Calendar\'s shortcodes or blocks', 'eventful' ) . '</h3>';
		if ( ! $scan['total'] && ! $scan['widgets'] ) {
			echo '<p>' . esc_html__( 'None found.', 'eventful' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Eventful shows [tribe:event-details] and The Events Calendar\'s Events List widget itself. Every other shortcode and block of The Events Calendar will break after the switch: it shows nothing, or the shortcode as text. Replace those with an Eventful layout (shortcode or block), before or after the move.', 'eventful' ) . '</p>';
		if ( $scan['items'] ) {
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Title', 'eventful' ) . '</th><th>' . esc_html__( 'Type', 'eventful' ) . '</th><th>' . esc_html__( 'Status', 'eventful' ) . '</th><th>' . esc_html__( 'Uses', 'eventful' ) . '</th><th>' . esc_html__( 'After the switch', 'eventful' ) . '</th></tr></thead><tbody>';
			foreach ( $scan['items'] as $item ) {
				$edit  = get_edit_post_link( $item['id'], 'raw' );
				$title = '' !== $item['title'] ? $item['title'] : '#' . $item['id'];
				$uses  = array_merge(
					array_map(
						static function ( $n ) {
							return '[' . $n . ']';
						},
						$item['shortcodes']
					),
					$item['blocks']
				);
				printf(
					'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td><code>%4$s</code></td><td>%5$s</td></tr>',
					$edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ),
					esc_html( $item['type'] ),
					esc_html( $item['status'] ),
					esc_html( implode( ' ', $uses ) ),
					esc_html( self::content_result( isset( $item['result'] ) ? $item : array( 'result' => 'breaks', 'ignored' => array() ) ) )
				);
			}
			echo '</tbody></table>';
			if ( $scan['total'] > count( $scan['items'] ) ) {
				/* translators: %d: number of items not listed */
				echo '<p class="description">' . esc_html( sprintf( __( 'And %d more.', 'eventful' ), $scan['total'] - count( $scan['items'] ) ) ) . '</p>';
			}
		}
		if ( $scan['widgets'] ) {
			$list = array();
			foreach ( $scan['widgets'] as $id ) {
				$r      = isset( $scan['results'][ $id ] ) ? $scan['results'][ $id ] : array( 'result' => 'breaks', 'ignored' => array() );
				$list[] = $id . ' (' . self::content_result( $r ) . ')';
			}
			/* translators: %s: widget IDs, each with its result */
			echo '<p>' . esc_html( sprintf( __( 'Widgets (Appearance → Widgets): %s', 'eventful' ), implode( '; ', $list ) ) ) . '</p>';
		}
	}

	/**
	 * Plain-words result of a scanned page or widget.
	 *
	 * @param array $r Keys result (rendered|partly|breaks) and ignored.
	 * @return string
	 */
	private static function content_result( array $r ) {
		if ( 'rendered' === $r['result'] ) {
			return __( 'Shown by Eventful', 'eventful' );
		}
		if ( 'partly' === $r['result'] ) {
			/* translators: %s: setting names */
			return sprintf( __( 'Shown by Eventful; ignored settings: %s', 'eventful' ), implode( ', ', $r['ignored'] ) );
		}
		return __( 'Will break', 'eventful' );
	}

	/**
	 * Preview of the settings copied from The Events Calendar.
	 *
	 * @param array $plan Settings_Import::plan().
	 * @return void
	 */
	private static function render_settings_plan( array $plan ) {
		?>
		<h3><?php esc_html_e( 'Calendar settings copied from The Events Calendar', 'eventful' ); ?></h3>
		<?php if ( ! $plan['values'] ) : ?>
			<p><?php esc_html_e( 'This site uses The Events Calendar\'s default settings, which are also Eventful\'s defaults. Nothing needs copying.', 'eventful' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'These settings are copied when you switch. The Events Calendar\'s own settings are not changed.', 'eventful' ); ?></p>
			<table class="widefat striped" style="max-width:720px">
				<tbody>
				<?php foreach ( $plan['values'] as $key => $value ) : ?>
					<tr>
						<td><code><?php echo esc_html( $key ); ?></code></td>
						<td><?php echo esc_html( is_array( $value ) ? implode( ', ', $value ) : ( is_bool( $value ) ? ( $value ? __( 'on', 'eventful' ) : __( 'off', 'eventful' ) ) : (string) $value ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php if ( $plan['skipped'] ) : ?>
			<ul class="ul-disc">
				<?php foreach ( $plan['skipped'] as $reason ) : ?>
					<li><?php echo esc_html( $reason ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * Step 3: backup reminder.
	 *
	 * @param array $pre Preflight.
	 * @return void
	 */
	private static function render_backup( array $pre ) {
		?>
		<div class="notice notice-warning inline"><p>
			<strong><?php esc_html_e( 'Make a full backup of your database first.', 'eventful' ); ?></strong>
			<?php esc_html_e( 'The copy does not change The Events Calendar\'s data, and a rollback removes the copies again. A backup is still the only complete way back to this exact state.', 'eventful' ); ?>
		</p></div>
		<p><?php esc_html_e( 'Use your host\'s backup tool or a backup plugin, and check that the backup finished.', 'eventful' ); ?></p>
		<?php
		if ( ! $pre['blockers'] ) {
			self::next( 'confirm', __( 'I have a backup — continue', 'eventful' ) );
		}
	}

	/**
	 * Step 4: confirmations and the start form.
	 *
	 * @param array $pre Preflight.
	 * @return void
	 */
	private static function render_confirm( array $pre ) {
		$text = array(
			'backup'  => __( 'I have a current, complete backup of this site\'s database.', 'eventful' ),
			'theme'   => __( 'I will fix the theme problem listed above before deactivating The Events Calendar.', 'eventful' ),
			'content' => __( 'I understand that the pages and widgets the preview lists as "will break" will break after the switch (they show nothing, or the shortcode as text), and that those listed with ignored settings lose those settings, until I replace them.', 'eventful' ),
		);
		self::render_findings( $pre );
		$blocked = (bool) $pre['blockers'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'eventful_migration_start' ); ?>
			<input type="hidden" name="action" value="eventful_migration_start">
			<?php foreach ( $pre['acks'] as $ack ) : ?>
				<p><label><input type="checkbox" name="ack[]" value="<?php echo esc_attr( $ack ); ?>" required<?php disabled( $blocked ); ?>> <?php echo esc_html( $text[ $ack ] ); ?></label></p>
			<?php endforeach; ?>
			<p>
				<label for="eventful-confirm">
					<?php
					/* translators: %s: the word to type */
					echo esc_html( sprintf( __( 'Type %s to confirm:', 'eventful' ), self::CONFIRM ) );
					?>
				</label>
				<input type="text" id="eventful-confirm" name="confirm" autocomplete="off" required pattern="<?php echo esc_attr( self::CONFIRM ); ?>"<?php disabled( $blocked ); ?>>
			</p>
			<p class="description"><?php esc_html_e( 'The copy runs in small batches. Keep this page open until it finishes; if it is interrupted, it continues where it stopped.', 'eventful' ); ?></p>
			<p><button type="submit" class="button button-primary"<?php disabled( $blocked ); ?>><?php esc_html_e( 'Start migration', 'eventful' ); ?></button>
			<a class="button" href="<?php echo esc_url( Mode_Page::url() ); ?>"><?php esc_html_e( 'Cancel', 'eventful' ); ?></a></p>
			<?php if ( $blocked ) : ?>
				<p class="description"><?php esc_html_e( 'Start migration is disabled until the problems above are solved.', 'eventful' ); ?></p>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Progress page: counts and the "continue" form (submitted automatically).
	 *
	 * @return void
	 */
	private static function render_progress() {
		$s = Engine::state();
		if ( ! $s ) {
			echo '<p>' . esc_html__( 'No migration is running.', 'eventful' ) . ' <a href="' . esc_url( Mode_Page::url() ) . '">' . esc_html__( 'Back to Migration', 'eventful' ) . '</a></p>';
			return;
		}
		$rolling = 'rollback' === $s['mode'];
		echo '<h2>' . esc_html( $rolling ? __( 'Rolling back the migration', 'eventful' ) : __( 'Copying your calendar data', 'eventful' ) ) . '</h2>';
		self::render_counts( $s );
		if ( ! Engine::in_progress() ) {
			self::render_report();
			return;
		}
		if ( ! $rolling && ! self::switch_enabled() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( self::paused_message() ) . ' ' . esc_html__( 'This migration stopped where it was: nothing was switched.', 'eventful' ) . '</p></div>';
			self::render_rollback();
			return;
		}
		/* translators: %s: step name */
		echo '<p>' . esc_html( sprintf( __( 'Working on: %s. This page continues by itself.', 'eventful' ), $s['step'] ) ) . '</p>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="eventful-migration-continue">
			<?php wp_nonce_field( 'eventful_migration_continue' ); ?>
			<input type="hidden" name="action" value="eventful_migration_continue">
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'eventful' ); ?></button></p>
		</form>
		<script>setTimeout(function(){var f=document.getElementById('eventful-migration-continue');if(f){f.submit();}},400);</script>
		<?php
	}

	/**
	 * Count table.
	 *
	 * @param array $s State.
	 * @return void
	 */
	private static function render_counts( array $s ) {
		if ( empty( $s['counts'] ) ) {
			return;
		}
		echo '<table class="widefat striped" style="max-width:720px"><thead><tr><th></th><th>' . esc_html__( 'Copied', 'eventful' ) . '</th><th>' . esc_html__( 'Updated', 'eventful' ) . '</th><th>' . esc_html__( 'Unchanged', 'eventful' ) . '</th><th>' . esc_html__( 'Deleted', 'eventful' ) . '</th><th>' . esc_html__( 'Skipped', 'eventful' ) . '</th></tr></thead><tbody>';
		foreach ( $s['counts'] as $kind => $c ) {
			printf( '<tr><td>%1$s</td><td>%2$d</td><td>%3$d</td><td>%4$d</td><td>%5$d</td><td>%6$d</td></tr>', esc_html( $kind ), (int) $c['created'], (int) $c['updated'], (int) $c['unchanged'], (int) $c['deleted'], (int) $c['skipped'] );
		}
		echo '</tbody></table>';
	}

	/**
	 * Report: verification and everything that was not copied.
	 *
	 * @return void
	 */
	public static function render_report() {
		$s = Engine::state();
		if ( ! $s ) {
			return;
		}
		if ( 'rolled_back' === $s['status'] ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The migration was rolled back: its copies are deleted and The Events Calendar runs the calendar again. The Events Calendar\'s data was never changed.', 'eventful' ) . '</p></div>';
			return;
		}
		if ( ! empty( $s['verify']['checks'] ) ) {
			echo '<h3>' . esc_html__( 'Verification', 'eventful' ) . '</h3><table class="widefat striped" style="max-width:900px"><tbody>';
			foreach ( $s['verify']['checks'] as $c ) {
				$icon = true === $c['ok'] ? '✅' : ( null === $c['ok'] ? 'ℹ️' : '⚠️' );
				printf( '<tr><td style="width:2em">%1$s</td><td><strong>%2$s</strong>%3$s</td></tr>', esc_html( $icon ), esc_html( $c['label'] ), '' !== $c['detail'] ? '<br>' . esc_html( $c['detail'] ) : '' );
			}
			echo '</tbody></table>';
		}
		$r = isset( $s['report'] ) ? $s['report'] : array();
		if ( ! empty( $r['unmapped_meta'] ) ) {
			echo '<h3>' . esc_html__( 'Not copied (no place for it in Eventful)', 'eventful' ) . '</h3><p class="description">' . esc_html__( 'Fields stored by The Events Calendar or other plugins that Eventful does not use. They stay on The Events Calendar\'s events.', 'eventful' ) . '</p><ul class="ul-disc">';
			foreach ( $r['unmapped_meta'] as $key => $n ) {
				/* translators: 1: field name, 2: count */
				echo '<li>' . esc_html( sprintf( __( '%1$s (on %2$d items)', 'eventful' ), $key, $n ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( ! empty( $r['recurrence_fixed']['events'] ) ) {
			/* translators: %d: recurring events */
			echo '<p>' . esc_html( sprintf( __( '%d recurring events keep their dates exactly as The Events Calendar Pro made them: Eventful\'s repeat rules would make other dates. Their dates are made again from the rules only when you change the rules.', 'eventful' ), (int) $r['recurrence_fixed']['events'] ) ) . '</p>';
		}
		if ( ! empty( $r['unmapped_taxonomies'] ) ) {
			/* translators: %s: taxonomy names */
			echo '<p>' . esc_html( sprintf( __( 'Other taxonomies on events, not copied: %s', 'eventful' ), implode( ', ', array_keys( $r['unmapped_taxonomies'] ) ) ) ) . '</p>';
		}
		if ( ! empty( $r['slug_conflicts'] ) ) {
			echo '<h3>' . esc_html__( 'Slugs already used in Eventful', 'eventful' ) . '</h3><ul class="ul-disc">';
			foreach ( $r['slug_conflicts'] as $c ) {
				if ( 'kept_shared_term' === $c['action'] ) {
					/* translators: 1: Eventful term ID, 2: slug, 3: TEC ID */
					echo '<li>' . esc_html( sprintf( __( 'Eventful category %1$d keeps %2$s (its term is shared with another taxonomy); the copy of %3$d got a new slug.', 'eventful' ), $c['existing'], $c['slug'], $c['old_id'] ) ) . '</li>';
					continue;
				}
				echo '<li>' . esc_html(
					'existing_moved' === $c['action']
						/* translators: 1: kind, 2: Eventful ID, 3: old slug, 4: new slug, 5: TEC ID */
						? sprintf( __( 'Eventful %1$s %2$d moved from %3$s to %4$s; the copy of %5$d keeps the address.', 'eventful' ), $c['kind'], $c['existing'], $c['slug'], $c['new_slug'], $c['old_id'] )
						/* translators: 1: kind, 2: TEC ID, 3: new slug, 4: old slug */
						: sprintf( __( 'The copy of %1$s %2$d (not public) got the slug %3$s; %4$s stays with your Eventful item.', 'eventful' ), $c['kind'], $c['old_id'], $c['new_slug'], $c['slug'] )
				) . '</li>';
			}
			echo '</ul>';
		}
		if ( ! empty( $r['problems'] ) ) {
			echo '<h3>' . esc_html__( 'Items that need a look', 'eventful' ) . '</h3><ul class="ul-disc">';
			foreach ( $r['problems'] as $p ) {
				echo '<li>' . esc_html( sprintf( '%1$s %2$d: %3$s', $p['kind'], $p['old_id'], $p['text'] ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( 'verify_failed' === $s['status'] ) {
			?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'The verification found differences, so the site was NOT switched: The Events Calendar still runs your calendar. Check the items above, then run the verification again, or roll back.', 'eventful' ); ?></p></div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<?php wp_nonce_field( 'eventful_migration_verify' ); ?>
				<input type="hidden" name="action" value="eventful_migration_verify">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Copy again and verify', 'eventful' ); ?></button>
			</form>
			<?php
		}
		if ( Map::total() ) {
			self::render_rollback();
		}
	}

	/* ── Actions ────────────────────────────────────────────────────────── */

	/**
	 * Validate a start request (pure: used by the handler and the tests).
	 *
	 * @param array $post Submitted fields (unslashed).
	 * @param array $pre  Preflight::run().
	 * @return true|\WP_Error
	 */
	public static function validate_start( array $post, array $pre ) {
		if ( Mode::STANDALONE === Mode::provider() && ! Mode::can_import() ) {
			return new \WP_Error( 'eventful_already', __( 'Standalone is already selected.', 'eventful' ) );
		}
		if ( ! self::switch_enabled() ) {
			return new \WP_Error( 'eventful_paused', self::paused_message() );
		}
		if ( $pre['blockers'] ) {
			return new \WP_Error( 'eventful_blocked', implode( ' ', wp_list_pluck( $pre['blockers'], 1 ) ) );
		}
		if ( ! isset( $post['confirm'] ) || self::CONFIRM !== trim( (string) $post['confirm'] ) ) {
			return new \WP_Error( 'eventful_confirm', __( 'The confirmation did not match.', 'eventful' ) );
		}
		$given = isset( $post['ack'] ) ? array_map( 'sanitize_key', (array) $post['ack'] ) : array();
		$miss  = array_diff( $pre['acks'], $given );
		if ( $miss ) {
			/* translators: %s: missing confirmations */
			return new \WP_Error( 'eventful_ack', sprintf( __( 'Missing confirmation: %s.', 'eventful' ), implode( ', ', $miss ) ) );
		}
		return true;
	}

	/**
	 * Permission and nonce check for a POST action.
	 *
	 * @param string $nonce Nonce action.
	 * @return void
	 */
	private static function guard( $nonce ) {
		if ( ! current_user_can( Mode_Page::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to change the calendar mode.', 'eventful' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	/**
	 * POST: start the migration.
	 *
	 * @return void
	 */
	public static function handle_start() {
		self::guard( 'eventful_migration_start' );
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in validate_start().
		$pre  = Preflight::run();
		$ok   = self::validate_start( $post, $pre );
		if ( is_wp_error( $ok ) ) {
			wp_safe_redirect( Mode_Page::url( array( 'step' => 'confirm', 'done' => 'confirm' ) ) );
			exit;
		}
		$state = Engine::start( array_map( 'sanitize_key', (array) $post['ack'] ) );
		if ( is_wp_error( $state ) ) {
			wp_safe_redirect( Mode_Page::url( array( 'step' => 'confirm', 'done' => 'confirm' ) ) );
			exit;
		}
		wp_safe_redirect( Mode_Page::url( array( 'step' => 'copy' ) ) );
		exit;
	}

	/**
	 * POST: run batches for a few seconds, then come back.
	 *
	 * @return void
	 */
	public static function handle_continue() {
		self::guard( 'eventful_migration_continue' );
		Engine::run( self::SECONDS_PER_REQUEST );
		$s = Engine::state();
		if ( isset( $s['status'] ) && 'done' === $s['status'] ) {
			wp_safe_redirect( Mode_Page::url( array( 'done' => 'switched' ) ) );
			exit;
		}
		if ( isset( $s['status'] ) && 'rolled_back' === $s['status'] ) {
			wp_safe_redirect( Mode_Page::url( array( 'done' => 'rolled-back' ) ) );
			exit;
		}
		wp_safe_redirect( Mode_Page::url( array( 'step' => Engine::in_progress() ? 'copy' : 'report' ) ) );
		exit;
	}

	/**
	 * POST: copy again (re-sync) and verify after a failed verification.
	 *
	 * @return void
	 */
	public static function handle_verify() {
		self::guard( 'eventful_migration_verify' );
		$s = Engine::state();
		if ( isset( $s['status'] ) && 'verify_failed' === $s['status'] ) {
			$s['status'] = 'running';
			$s['step']   = 'categories';
			$s['cursor'] = 0;
			update_option( Engine::STATE, $s, false );
		}
		wp_safe_redirect( Mode_Page::url( array( 'step' => 'copy' ) ) );
		exit;
	}

	/**
	 * POST: roll back.
	 *
	 * @return void
	 */
	public static function handle_rollback() {
		self::guard( 'eventful_migration_rollback' );
		$typed = isset( $_POST['confirm'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) ) : '';
		if ( self::ROLLBACK !== $typed || empty( $_POST['understood'] ) ) {
			wp_safe_redirect( Mode_Page::url( array( 'done' => 'unchanged' ) ) );
			exit;
		}
		$s = Engine::start_rollback();
		wp_safe_redirect( Mode_Page::url( is_wp_error( $s ) ? array( 'done' => 'unchanged' ) : array( 'step' => 'copy' ) ) );
		exit;
	}

	/**
	 * POST: return to TEC Compatibility Mode, keeping Eventful's copies.
	 *
	 * @return void
	 */
	public static function handle_return() {
		self::guard( 'eventful_mode_return' );
		if ( empty( $_POST['understood'] ) || Mode::STANDALONE !== Mode::provider() ) {
			wp_safe_redirect( Mode_Page::url( array( 'done' => 'unchanged' ) ) );
			exit;
		}
		self::return_now();
		wp_safe_redirect( Mode_Page::url( array( 'done' => 'returned' ) ) );
		exit;
	}

	/**
	 * Return to TEC Compatibility Mode (provider only; copies are kept).
	 *
	 * @return void
	 */
	public static function return_now() {
		Mode::set_migration( array( 'returned_at' => time() ) );
		Mode::set_provider( Mode::TEC, 'return' );
	}

	/* ── Standalone page blocks ─────────────────────────────────────────── */

	/**
	 * Last migration's verification on the Standalone page.
	 *
	 * @return void
	 */
	public static function render_verify_summary() {
		$s = Engine::state();
		if ( empty( $s['verify'] ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Migration report', 'eventful' ) . '</h2>';
		self::render_counts( $s );
		self::render_report();
	}

	/**
	 * Rollback form.
	 *
	 * @return void
	 */
	public static function render_rollback() {
		?>
		<h2><?php esc_html_e( 'Roll back the migration', 'eventful' ); ?></h2>
		<p><?php esc_html_e( 'Deletes every event, venue, organizer, category and comment the migration copied, then selects TEC Compatibility Mode again. The Events Calendar\'s own data was never changed and is used again as it was.', 'eventful' ); ?></p>
		<p><strong><?php esc_html_e( 'Changes you made to the copied events in Eventful are lost. Events you added in Eventful yourself are kept.', 'eventful' ); ?></strong></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'eventful_migration_rollback' ); ?>
			<input type="hidden" name="action" value="eventful_migration_rollback">
			<p><label><input type="checkbox" name="understood" value="1" required> <?php esc_html_e( 'I understand that the copies and my changes to them are deleted.', 'eventful' ); ?></label></p>
			<p>
				<label for="eventful-rollback-confirm">
					<?php
					/* translators: %s: the word to type */
					echo esc_html( sprintf( __( 'Type %s to confirm:', 'eventful' ), self::ROLLBACK ) );
					?>
				</label>
				<input type="text" id="eventful-rollback-confirm" name="confirm" autocomplete="off" required pattern="<?php echo esc_attr( self::ROLLBACK ); ?>">
			</p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Roll back', 'eventful' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * "Return to TEC Compatibility Mode" form (copies kept).
	 *
	 * @return void
	 */
	public static function render_return() {
		?>
		<h2><?php esc_html_e( 'Return to TEC Compatibility Mode', 'eventful' ); ?></h2>
		<p><?php esc_html_e( 'The Events Calendar runs the calendar again once it is active, with its own data as it was before the migration. Eventful keeps its copies (hidden) so you can move back later; events added or changed in Eventful are not copied to The Events Calendar.', 'eventful' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'eventful_mode_return' ); ?>
			<input type="hidden" name="action" value="eventful_mode_return">
			<p><label><input type="checkbox" name="understood" value="1" required> <?php esc_html_e( 'I understand that I need to activate The Events Calendar myself.', 'eventful' ); ?></label></p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Return to TEC Compatibility Mode', 'eventful' ); ?></button></p>
		</form>
		<?php
	}
}
