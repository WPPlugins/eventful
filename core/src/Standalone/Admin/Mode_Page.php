<?php
/**
 * Eventful → Calendar Mode: status, onboarding choice (new installs), the
 * migration to Standalone, the rollback and the way back (Migration).
 * Server-rendered; every change is a user action with a nonce, a capability
 * check and, where it matters, a typed confirmation.
 *
 * Nothing here runs automatically. A migration copies The Events Calendar's
 * data into Eventful's own post types and never changes the original (D-38).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mode_Page {

	const SLUG = 'eventful-calendar-mode';
	const CAP  = 'manage_options';

	/** User meta: notice id => hidden until (timestamp; 0 = for good). */
	const DISMISS_META = 'eventful_notice_dismissals';

	/** How long "Remind me later" hides a notice. */
	const SNOOZE = 30 * DAY_IN_SECONDS;

	/**
	 * Notices that can be dismissed, and whether "No thanks" (for good) is offered.
	 *
	 * @var array<string,bool>
	 */
	const NOTICES = array(
		'onboarding'       => true,  // Choose a calendar mode (provider pending).
		'tec-still-active' => false, // Standalone chosen, TEC still active: a real conflict, snooze only.
	);

	/** @var bool */
	private static $added = false;

	/** @var bool */
	private static $hooked = false;

	/**
	 * Hooks (once, whichever plugin calls first).
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;
		add_action( 'admin_post_eventful_mode_choose', array( __CLASS__, 'handle_choose' ) );
		add_action( 'admin_post_eventful_notice_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		Migration::init();
		Diagnostics::init();
	}

	/**
	 * Add the submenu page under the plugin's menu (called by Free and Pro).
	 *
	 * @param string $parent Parent menu slug.
	 * @return void
	 */
	public static function add_submenu( $parent ) {
		self::init();
		if ( self::$added ) {
			return;
		}
		self::$added = true;
		// The calendar screens and Calendar Mode live in the React app (D-53);
		// the classic page stays reachable with `&legacy=1`.
		Spa::add_submenus( $parent );
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		if ( ! $args && Spa::ready() ) {
			return Spa::url( 'calendar-mode' );
		}
		if ( ! Spa::ready() ) {
			return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
		}
		// Steps and results of the classic page (its forms post to admin-post.php).
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'legacy' => 1 ), $args ), admin_url( 'admin.php' ) );
	}

	/* ── State helpers ──────────────────────────────────────────────────── */

	/**
	 * The Events Calendar's plugin state.
	 *
	 * @return array{installed:bool,active:bool,loaded:bool,version:string}
	 */
	public static function tec() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();
		return array(
			// The same test the mode rules use (D-55), so the screen and the rules agree.
			'installed' => Mode::tec_installed(),
			'active'    => Mode::tec_active(),
			'loaded'    => Mode::tec_loaded(),
			'version'   => isset( $all[ Mode::TEC_PLUGIN ]['Version'] ) ? (string) $all[ Mode::TEC_PLUGIN ]['Version'] : '',
		);
	}

	/**
	 * Counts of event data (direct SQL: works whether or not the post types
	 * are registered in this request).
	 *
	 * @param string $set Ids::SET_TEC (The Events Calendar's data) or Ids::SET_EVENTFUL.
	 * @return array{events:int,venues:int,organizers:int}
	 */
	public static function counts( $set = Ids::SET_TEC ) {
		global $wpdb;
		$out = array();
		foreach ( array( 'events' => Ids::in( $set, 'EVENT' ), 'venues' => Ids::in( $set, 'VENUE' ), 'organizers' => Ids::in( $set, 'ORGANIZER' ) ) as $k => $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- status screen count.
			$out[ $k ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash','auto-draft','inherit')", $type ) );
		}
		return $out;
	}

	/**
	 * Who serves the calendar right now.
	 *
	 * @return string tec|eventful|none
	 */
	public static function served_by() {
		if ( Mode::STANDALONE === Mode::provider() && ! \ThemeAtelier\EventfulCore\Standalone\Registrar::slug_collision() ) {
			return 'eventful';
		}
		if ( Mode::tec_loaded() ) {
			return 'tec';
		}
		return 'none';
	}

	/* ── Onboarding (5.8) ───────────────────────────────────────────────── */

	/**
	 * Onboarding choice for installs that have not chosen (provider pending).
	 *
	 * @return void
	 */
	public static function handle_choose() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to change the calendar mode.', 'eventful' ), 403 );
		}
		check_admin_referer( 'eventful_mode_choose' );
		$notice = self::choose( isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '' );
		if ( 'migrate' === $notice ) {
			// Existing calendar data: go through the switch steps.
			wp_safe_redirect( self::url( array( 'step' => 'scan' ) ) );
			exit;
		}
		wp_safe_redirect( self::url( array( 'done' => $notice ) ) );
		exit;
	}

	/**
	 * Apply an onboarding choice (while the provider is pending), or start
	 * with Eventful's own events from TEC Compatibility Mode when The Events
	 * Calendar has no data to copy (D-55, reason `start-fresh`).
	 *
	 * @param string $choice tec|standalone.
	 * @return string Result: chose-tec | chose-standalone | migrate | paused | unchanged.
	 */
	public static function choose( $choice ) {
		if ( Mode::TEC === Mode::provider() && Mode::STANDALONE === $choice && ! Mode::tec_data_present() ) {
			\ThemeAtelier\EventfulCore\Standalone\Settings_Import::run();
			Mode::set_provider( Mode::STANDALONE, 'start-fresh' );
			return 'chose-standalone';
		}
		if ( Mode::PENDING !== Mode::provider() ) {
			return 'unchanged';
		}
		if ( Mode::TEC === $choice ) {
			Mode::set_provider( Mode::TEC, 'onboarding' );
			return 'chose-tec';
		}
		if ( Mode::STANDALONE === $choice ) {
			if ( Mode::tec_data_present() ) {
				if ( ! Migration::switch_enabled() ) {
					return 'paused'; // Off switch (G3): nothing changes.
				}
				return 'migrate'; // Calendar data exists: scan, preview, backup first.
			}
			// No calendar data, but TEC may be installed with saved settings (slugs).
			\ThemeAtelier\EventfulCore\Standalone\Settings_Import::run();
			Mode::set_provider( Mode::STANDALONE, 'onboarding' );
			return 'chose-standalone';
		}
		return 'unchanged';
	}

	/**
	 * Admin notices: onboarding prompt, "finish the switch", TEC inactive.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// An Eventful plugin older than 3.0.0 next to Standalone (a downgrade, or an
		// old copy restored): its layouts read only The Events Calendar's events.
		// Shown on every admin screen, not dismissible: front-end layouts are empty.
		if ( Mode::STANDALONE === Mode::provider() ) {
			foreach ( self::outdated_plugins() as $name => $version ) {
				printf(
					'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
					esc_html__( 'Eventful:', 'eventful' ),
					/* translators: 1: plugin name, 2: its version, 3: required version */
					esc_html( sprintf( __( '%1$s %2$s is active, but your calendar runs in Standalone mode. Version %2$s reads only The Events Calendar\'s events, so its layouts show no events. Update it to %3$s or later.', 'eventful' ), $name, $version, \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::MIN_PLUGIN_VERSION ) )
				);
			}
		}
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_page = $screen && false !== strpos( (string) $screen->id, self::SLUG );
		if ( $on_page ) {
			return; // The page explains everything itself.
		}
		$provider = Mode::provider();
		if ( Mode::PENDING === $provider ) {
			if ( self::is_dismissed( 'onboarding' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a> %5$s</p></div>',
				esc_html__( 'Eventful:', 'eventful' ),
				esc_html__( 'choose how your calendar runs: with The Events Calendar, or with Eventful on its own (Standalone, beta). Until you choose, nothing changes.', 'eventful' ),
				esc_url( self::url() ),
				esc_html__( 'Choose now', 'eventful' ),
				self::dismiss_links( 'onboarding' ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in dismiss_links().
			);
			return;
		}
		if ( Mode::STANDALONE === $provider && Mode::tec_loaded() && \ThemeAtelier\EventfulCore\Standalone\Registrar::slug_collision() && $screen && in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) && ! self::is_dismissed( 'tec-still-active' ) ) {
			printf(
				'<div class="notice notice-warning"><p>%1$s</p><p><a class="button" href="%2$s">%3$s</a> %4$s</p></div>',
				esc_html__( 'Eventful runs your events in Standalone mode, but The Events Calendar is still active and answers the calendar addresses, so visitors still see its pages. Deactivate The Events Calendar to finish the move. Its data stays as it was.', 'eventful' ),
				esc_url( self::url() ),
				esc_html__( 'Open Migration', 'eventful' ),
				self::dismiss_links( 'tec-still-active' ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in dismiss_links().
			);
		}
	}

	/**
	 * Active Eventful plugins older than the first version with Eventful's own
	 * data model (name => version).
	 *
	 * @return array<string,string>
	 */
	public static function outdated_plugins() {
		$out = array();
		foreach ( \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::plugin_versions() as $name => $version ) {
			if ( version_compare( $version, \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::MIN_PLUGIN_VERSION, '<' ) ) {
				$out[ $name ] = $version;
			}
		}
		return $out;
	}

	/* ── Notice dismissal (plan v2 G5) ─────────────────────────────────── */

	/**
	 * Whether the current (or given) user has hidden a notice.
	 *
	 * @param string $id      Notice id (self::NOTICES).
	 * @param int    $user_id User; 0 = current user.
	 * @return bool
	 */
	public static function is_dismissed( $id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		$all = get_user_meta( $user_id, self::DISMISS_META, true );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
			return false;
		}
		$until = (int) $all[ $id ];
		return 0 === $until || $until > time();
	}

	/**
	 * Hide a notice for a user: for 30 days ("snooze") or for good ("forever",
	 * only where the notice offers it).
	 *
	 * @param string $id      Notice id.
	 * @param string $how     snooze|forever.
	 * @param int    $user_id User; 0 = current user.
	 * @return bool False for an unknown notice or option.
	 */
	public static function dismiss( $id, $how, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! array_key_exists( $id, self::NOTICES ) ) {
			return false;
		}
		if ( 'forever' === $how && self::NOTICES[ $id ] ) {
			$until = 0;
		} elseif ( 'snooze' === $how ) {
			$until = time() + self::SNOOZE;
		} else {
			return false;
		}
		$all        = get_user_meta( $user_id, self::DISMISS_META, true );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $until;
		update_user_meta( $user_id, self::DISMISS_META, $all );
		return true;
	}

	/**
	 * GET admin-post.php?action=eventful_notice_dismiss: hide a notice, then go back.
	 *
	 * @return void
	 */
	public static function handle_dismiss() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'eventful' ), 403 );
		}
		$id  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$how = isset( $_GET['how'] ) ? sanitize_key( wp_unslash( $_GET['how'] ) ) : '';
		check_admin_referer( 'eventful_notice_dismiss_' . $id );
		self::dismiss( $id, $how );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * "Remind me in 30 days" (and "No thanks" where offered) links for a notice.
	 *
	 * @param string $id Notice id.
	 * @return string Escaped HTML.
	 */
	public static function dismiss_links( $id ) {
		$url = static function ( $how ) use ( $id ) {
			return wp_nonce_url(
				add_query_arg( array( 'action' => 'eventful_notice_dismiss', 'notice' => $id, 'how' => $how ), admin_url( 'admin-post.php' ) ),
				'eventful_notice_dismiss_' . $id
			);
		};
		$html = '<a class="button-link" style="margin-left:8px" href="' . esc_url( $url( 'snooze' ) ) . '">' . esc_html__( 'Remind me in 30 days', 'eventful' ) . '</a>';
		if ( ! empty( self::NOTICES[ $id ] ) ) {
			$html .= ' <span aria-hidden="true">·</span> <a class="button-link" href="' . esc_url( $url( 'forever' ) ) . '">' . esc_html__( 'No thanks', 'eventful' ) . '</a>';
		}
		return $html;
	}

	/**
	 * The extra line the plugins' "The Events Calendar is missing" notice
	 * shows: Standalone as the alternative to reinstalling TEC.
	 *
	 * @return string HTML.
	 */
	public static function tec_missing_hint() {
		if ( ! current_user_can( self::CAP ) || ! Migration::switch_enabled() ) {
			return '';
		}
		return '<p>' . esc_html__( 'Or run your calendar with Eventful alone: Standalone mode (beta) needs no other plugin, and your existing events, venues and organizers are copied into Eventful.', 'eventful' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Learn about Standalone mode', 'eventful' ) . '</a></p>';
	}

	/* ── Page ───────────────────────────────────────────────────────────── */

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to change the calendar mode.', 'eventful' ), 403 );
		}
		$state    = Mode::state();
		$provider = Mode::provider();
		$tec      = self::tec();
		$counts   = self::counts( Mode::STANDALONE === $provider ? Ids::SET_EVENTFUL : Ids::SET_TEC );
		$served   = self::served_by();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only parameters.
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable
		$labels = array(
			Mode::TEC        => __( 'TEC Compatibility Mode (The Events Calendar runs the calendar)', 'eventful' ),
			Mode::STANDALONE => __( 'Standalone, beta (Eventful runs the calendar)', 'eventful' ),
			Mode::PENDING    => __( 'Not chosen yet', 'eventful' ),
		);
		$served_label = array(
			'tec'      => __( 'The Events Calendar', 'eventful' ),
			'eventful' => __( 'Eventful (Standalone)', 'eventful' ),
			'none'     => __( 'Nothing — The Events Calendar is not active, and Standalone is not selected', 'eventful' ),
		);
		if ( $tec['loaded'] ) {
			/* translators: %s: version */
			$tec_label = sprintf( __( 'Active (version %s)', 'eventful' ), $tec['version'] );
		} elseif ( $tec['active'] ) {
			$tec_label = __( 'Active, but did not load', 'eventful' );
		} elseif ( $tec['installed'] ) {
			$tec_label = __( 'Installed, not active', 'eventful' );
		} else {
			$tec_label = __( 'Not installed', 'eventful' );
		}
		?>
		<div class="wrap eventful-mode">
			<h1><?php esc_html_e( 'Migrate from The Events Calendar', 'eventful' ); ?></h1>
			<?php self::done_notice( $done ); ?>
			<table class="widefat striped" style="max-width:900px">
				<tbody>
					<tr><th scope="row"><?php esc_html_e( 'Mode', 'eventful' ); ?></th><td><strong><?php echo esc_html( $labels[ $provider ] ); ?></strong></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Calendar served by', 'eventful' ); ?></th><td><?php echo esc_html( $served_label[ $served ] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'The Events Calendar', 'eventful' ); ?></th><td><?php echo esc_html( $tec_label ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Event data', 'eventful' ); ?></th><td>
						<?php
						/* translators: 1: events, 2: venues, 3: organizers */
						echo esc_html( sprintf( __( '%1$d events, %2$d venues, %3$d organizers', 'eventful' ), $counts['events'], $counts['venues'], $counts['organizers'] ) );
						?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'This install', 'eventful' ); ?></th><td><?php echo esc_html( 'existing' === ( isset( $state['status'] ) ? $state['status'] : '' ) ? __( 'Existing Eventful site', 'eventful' ) : __( 'New Eventful site', 'eventful' ) ); ?></td></tr>
				</tbody>
			</table>
			<?php
			if ( in_array( $step, Migration::STEPS, true ) ) {
				Migration::render_step( $step );
			} elseif ( Mode::PENDING === $provider ) {
				self::render_onboarding( $tec );
			} elseif ( Mode::TEC === $provider ) {
				self::render_tec_mode( $tec );
			} else {
				self::render_standalone_mode( $tec );
			}
			?>
			<h2><?php esc_html_e( 'Support', 'eventful' ); ?></h2>
			<p>
				<a class="button" href="<?php echo esc_url( Diagnostics::url() ); ?>"><?php esc_html_e( 'Download diagnostic report', 'eventful' ); ?></a>
				<span class="description"><?php esc_html_e( 'A JSON file with versions, the calendar mode, the last migration and its checks, for Eventful support. It contains no addresses, user names, email addresses, keys or event content.', 'eventful' ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Result notice after an action.
	 *
	 * @param string $done Code.
	 * @return void
	 */
	private static function done_notice( $done ) {
		$messages = array(
			'chose-tec'        => array( 'success', __( 'Eventful will use The Events Calendar for your calendar.', 'eventful' ) ),
			'chose-standalone' => array( 'success', __( 'Eventful now runs your calendar on its own. Add your first event under Events → Add New.', 'eventful' ) ),
			'switched'         => array( 'success', __( 'Your calendar data was copied, verified, and Eventful now runs in Standalone mode. See the report below.', 'eventful' ) ),
			'returned'         => array( 'success', __( 'Back in TEC Compatibility Mode. Activate The Events Calendar if it is not active; its data is as it was before the migration.', 'eventful' ) ),
			'rolled-back'      => array( 'success', __( 'The migration was rolled back: its copies are deleted, and TEC Compatibility Mode is selected again.', 'eventful' ) ),
			'unchanged'        => array( 'warning', __( 'Nothing was changed.', 'eventful' ) ),
			'paused'           => array( 'warning', Migration::paused_message() ),
			'confirm'          => array( 'error', __( 'Nothing was changed: the confirmation did not match, or something blocks the migration.', 'eventful' ) ),
		);
		if ( isset( $messages[ $done ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $messages[ $done ][0] ), esc_html( $messages[ $done ][1] ) );
		}
	}

	/**
	 * Choice for installs that have not chosen.
	 *
	 * @param array $tec TEC state.
	 * @return void
	 */
	private static function render_onboarding( array $tec ) {
		$has_data = Mode::tec_data_present();
		?>
		<h2><?php esc_html_e( 'How should Eventful run your calendar?', 'eventful' ); ?></h2>
		<p><?php esc_html_e( 'You can change this later on this page.', 'eventful' ); ?></p>
		<div style="display:flex;gap:16px;flex-wrap:wrap;max-width:900px">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card" style="flex:1 1 300px;margin:0">
				<?php wp_nonce_field( 'eventful_mode_choose' ); ?>
				<input type="hidden" name="action" value="eventful_mode_choose">
				<input type="hidden" name="provider" value="<?php echo esc_attr( Mode::TEC ); ?>">
				<h3><?php esc_html_e( 'With The Events Calendar', 'eventful' ); ?></h3>
				<p><?php esc_html_e( 'The Events Calendar manages events and its calendar pages; Eventful adds its layouts on top. Choose this if you rely on The Events Calendar or its add-ons (tickets, recurring events, Filter Bar).', 'eventful' ); ?></p>
				<?php if ( ! $tec['active'] ) : ?>
					<p class="description"><?php esc_html_e( 'You will need to install and activate The Events Calendar.', 'eventful' ); ?></p>
				<?php endif; ?>
				<p><button type="submit" class="button"><?php esc_html_e( 'Use The Events Calendar', 'eventful' ); ?></button></p>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card" style="flex:1 1 300px;margin:0">
				<?php wp_nonce_field( 'eventful_mode_choose' ); ?>
				<input type="hidden" name="action" value="eventful_mode_choose">
				<input type="hidden" name="provider" value="<?php echo esc_attr( Mode::STANDALONE ); ?>">
				<h3><?php esc_html_e( 'Eventful on its own (Standalone, beta)', 'eventful' ); ?></h3>
				<p><?php esc_html_e( 'Eventful manages events, venues and organizers and shows the calendar (list, month and day views, single events, iCal, REST API). No other plugin needed. The calendar keeps its addresses.', 'eventful' ); ?></p>
				<?php if ( $has_data && ! Migration::switch_enabled() ) : ?>
					<p class="description"><?php echo esc_html( Migration::paused_message() ); ?></p>
				<?php elseif ( $has_data ) : ?>
					<p class="description"><?php esc_html_e( 'This site already has The Events Calendar data. Choosing Standalone opens the migration steps: a compatibility scan, a preview and a backup reminder come first, then your data is copied into Eventful. The Events Calendar\'s data is not changed.', 'eventful' ); ?></p>
				<?php elseif ( $tec['active'] ) : ?>
					<p class="description"><?php esc_html_e( 'The Events Calendar is active. Deactivate it after choosing Standalone; until then it keeps running the calendar.', 'eventful' ); ?></p>
				<?php endif; ?>
				<p><button type="submit" class="button button-primary"<?php disabled( $has_data && ! Migration::switch_enabled() ); ?>><?php echo esc_html( $has_data ? __( 'Start the migration', 'eventful' ) : __( 'Use Standalone', 'eventful' ) ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * TEC Compatibility Mode: status and the way to Standalone.
	 *
	 * @param array $tec TEC state.
	 * @return void
	 */
	private static function render_tec_mode( array $tec ) {
		?>
		<h2><?php esc_html_e( 'TEC Compatibility Mode', 'eventful' ); ?></h2>
		<?php $paused = ! Migration::switch_enabled(); ?>
		<?php if ( ! $tec['loaded'] ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				if ( $paused ) {
					esc_html_e( 'The Events Calendar is not running, so your calendar and Eventful layouts are not showing events. Reactivate The Events Calendar.', 'eventful' );
				} else {
					esc_html_e( 'The Events Calendar is not running, so your calendar and Eventful layouts are not showing events. Either reactivate The Events Calendar, or switch to Standalone mode, which needs no other plugin.', 'eventful' );
				}
				?>
			</p></div>
			<?php if ( $tec['installed'] && current_user_can( 'activate_plugins' ) && ! $tec['active'] ) : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . Mode::TEC_PLUGIN ), 'activate-plugin_' . Mode::TEC_PLUGIN ) ); ?>"><?php esc_html_e( 'Reactivate The Events Calendar', 'eventful' ); ?></a></p>
			<?php endif; ?>
		<?php else : ?>
			<p><?php esc_html_e( 'The Events Calendar runs your calendar; Eventful layouts read its events. Nothing changes unless you start the switch below.', 'eventful' ); ?></p>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Move to Standalone (beta)', 'eventful' ); ?></h2>
		<div class="notice notice-warning inline"><p><?php echo esc_html( Migration::beta_note() ); ?></p></div>
		<p><?php esc_html_e( 'Standalone runs your calendar with Eventful\'s own events, venues, organizers and categories. The migration copies The Events Calendar\'s data into them and keeps the same calendar addresses. It takes five steps: scan, preview, backup, copy, verify and switch. The Events Calendar\'s data is never changed, so you can return to it at any time.', 'eventful' ); ?></p>
		<?php if ( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::in_progress() && ! $paused ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'A migration was interrupted. It continues where it stopped.', 'eventful' ); ?></p></div>
			<p><a class="button button-primary" href="<?php echo esc_url( self::url( array( 'step' => 'copy' ) ) ); ?>"><?php esc_html_e( 'Continue the migration', 'eventful' ); ?></a></p>
		<?php endif; ?>
		<?php if ( $paused ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( Migration::paused_message() ); ?></p></div>
		<?php else : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( self::url( array( 'step' => 'scan' ) ) ); ?>"><?php esc_html_e( 'Start: scan this site', 'eventful' ); ?></a></p>
		<?php endif; ?>
		<?php
		if ( \ThemeAtelier\EventfulCore\Standalone\Migration\Map::total() && ( $paused || ! \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::in_progress() ) ) {
			Migration::render_rollback();
		}
		?>
		<?php
	}

	/**
	 * Standalone: status, finishing steps, and the way back.
	 *
	 * @param array $tec TEC state.
	 * @return void
	 */
	private static function render_standalone_mode( array $tec ) {
		?>
		<h2><?php esc_html_e( 'Standalone (beta)', 'eventful' ); ?></h2>
		<div class="notice notice-warning inline"><p><?php echo esc_html( Migration::beta_note() ); ?></p></div>
		<?php if ( $tec['loaded'] && \ThemeAtelier\EventfulCore\Standalone\Registrar::slug_collision() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The Events Calendar is still active and answers the calendar addresses, so visitors still see its pages. Deactivate it to finish the move; its data stays as it was.', 'eventful' ); ?></p></div>
			<?php if ( current_user_can( 'activate_plugins' ) ) : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'plugins.php?action=deactivate&plugin=' . Mode::TEC_PLUGIN ), 'deactivate-plugin_' . Mode::TEC_PLUGIN ) ); ?>"><?php esc_html_e( 'Deactivate The Events Calendar', 'eventful' ); ?></a></p>
			<?php endif; ?>
		<?php else : ?>
			<p><?php esc_html_e( 'Eventful runs your calendar.', 'eventful' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . Ids::eventful( 'EVENT' ) ) ); ?>"><?php esc_html_e( 'Add an event', 'eventful' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Ids::eventful( 'EVENT' ) ) ); ?>"><?php esc_html_e( 'All events', 'eventful' ); ?></a>
				<a class="button" href="<?php echo esc_url( \ThemeAtelier\EventfulCore\Events::archive_url() ); ?>"><?php esc_html_e( 'View the calendar', 'eventful' ); ?></a>
			</p>
			<p class="description"><?php esc_html_e( 'Calendar settings (URL slugs, views, date formats, currency, maps) are under Eventful → Settings → Events.', 'eventful' ); ?></p>
		<?php endif; ?>
		<?php Migration::render_verify_summary(); ?>
		<?php
		if ( \ThemeAtelier\EventfulCore\Standalone\Migration\Map::total() && ! \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::in_progress() && empty( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::state()['verify'] ) ) {
			Migration::render_rollback();
		}
		?>
		<?php Migration::render_return(); ?>
		<?php
	}
}
