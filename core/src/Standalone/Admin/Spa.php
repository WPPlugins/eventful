<?php
/**
 * The calendar screens inside the Eventful React admin (D-53).
 *
 * Free and Pro each ship their own React app; both mount the same calendar
 * screens (source in core/admin-src/). This class gives them what they need
 * from WordPress:
 *  - the submenu items (Events, Event Categories, Event Tags, Venues,
 *    Organizers, Calendar Mode) under the plugin's menu, pointing at hash routes;
 *  - `window.eventfulCalendar` (mode, capabilities, URLs) on the app's page;
 *  - redirects from WordPress's own list/add/taxonomy screens for Eventful's
 *    events, venues and organizers to the React screens, and the separate
 *    "Events" top-level menu removed. The block editor (post.php) stays: the
 *    event's description is edited there, with the details panel in its
 *    sidebar (assets/admin/event-panel.js);
 *  - the classic Calendar Mode page stays reachable with `&legacy=1`.
 *
 * @package Eventful
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Spa {

	/**
	 * The React app's page slug (set by add_submenus()).
	 *
	 * @var string
	 */
	private static $parent = '';

	/**
	 * Hooks registered.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Hook in (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;
		add_action( 'admin_menu', array( __CLASS__, 'remove_cpt_menu' ), 999 );
		add_action( 'admin_init', array( __CLASS__, 'redirects' ), 1 );
		add_action( 'admin_print_scripts', array( __CLASS__, 'print_config' ), 5 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_panel' ) );
	}

	/**
	 * The app's page slug ('' before the menu is built).
	 *
	 * @return string
	 */
	public static function parent() {
		return self::$parent;
	}

	/**
	 * Whether the React calendar screens can be used. The admin app that is
	 * shown declares them (filter `eventful_admin_calendar_screens`, added by
	 * Free and Pro 3.x); with an older app (mixed versions: Core comes from the
	 * newest plugin, the app from the one whose menu is shown) the classic
	 * screens stay: list tables, the "Events" menu, the Calendar Mode page.
	 *
	 * @return bool
	 */
	public static function ready() {
		return is_readable( EVENTFUL_CORE_DIR . '/assets/admin/event-panel.js' ) && (bool) apply_filters( 'eventful_admin_calendar_screens', false );
	}

	/**
	 * URL of a React route.
	 *
	 * @param string $route Route without the leading slash, e.g. "events/new".
	 * @return string
	 */
	public static function url( $route ) {
		$parent = '' !== self::$parent ? self::$parent : self::guess_parent();
		return admin_url( 'admin.php?page=' . $parent ) . '#/' . ltrim( $route, '/' );
	}

	/**
	 * The page slug before admin_menu ran (redirects run on admin_init).
	 *
	 * @return string
	 */
	private static function guess_parent() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'eventful-pro/eventful-pro.php' ) || is_plugin_active_for_network( 'eventful-pro/eventful-pro.php' ) ? 'eventful-pro' : 'eventful';
	}

	/**
	 * Whether the current user may manage a kind.
	 *
	 * @param string $kind event|venue|organizer.
	 * @return bool
	 */
	private static function can( $kind ) {
		$type = Ids::eventful( strtoupper( $kind ) );
		$obj  = get_post_type_object( $type );
		return $obj && current_user_can( $obj->cap->edit_posts );
	}

	/**
	 * Whether the Migration menu item shows (owner, 2026-12-19; D-85): only
	 * while The Events Calendar's plugin is installed (active or not). There
	 * is nothing to move from without it. The page itself still opens by its
	 * address (`#/calendar-mode`), and the notices that need it link to it.
	 *
	 * @return bool
	 */
	public static function show_mode() {
		return Mode::tec_installed();
	}

	/**
	 * Put the Migration item right before Get Help (owner, 2026-12-19; D-85),
	 * or last when the plugin has no Get Help item. Runs after each plugin
	 * has built its menu.
	 *
	 * @return void
	 */
	public static function move_mode_item() {
		global $submenu;
		$parent = self::$parent;
		if ( '' === $parent || empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}
		$items = array_values( $submenu[ $parent ] );
		$slugs = array_column( $items, 2 );
		$from  = array_search( $parent . '#/calendar-mode', $slugs, true );
		if ( false === $from ) {
			return;
		}
		$mode  = array_splice( $items, $from, 1 );
		$slugs = array_column( $items, 2 );
		$help  = array_search( $parent . '#/help', $slugs, true );
		array_splice( $items, false === $help ? count( $items ) : $help, 0, $mode );
		$submenu[ $parent ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering the plugin's own submenu.
	}

	/**
	 * Add the submenu items (called by Mode_Page::add_submenu()).
	 *
	 * @param string $parent Plugin page slug.
	 * @return void
	 */
	public static function add_submenus( $parent ) {
		if ( ! self::ready() ) {
			add_submenu_page( self::show_mode() ? $parent : '', __( 'Migration', 'eventful' ), __( 'Migration', 'eventful' ), Mode_Page::CAP, Mode_Page::SLUG, array( Mode_Page::class, 'render' ) );
			return;
		}
		self::$parent = $parent;
		$render       = static function () use ( $parent ) {
			// The plugin's own callback prints the app's mount point.
			do_action( 'toplevel_page_' . $parent );
		};
		if ( Mode::standalone_owns_data() ) {
			$items = array(
				// No "Add New Event" item: the Events screen has its own Add New button.
				'events'     => array( __( 'Events', 'eventful' ), 'event' ),
				'categories' => array( __( 'Categories', 'eventful' ), 'event' ),
				'tags'       => array( __( 'Tags', 'eventful' ), 'event' ),
				'venues'     => array( __( 'Venues', 'eventful' ), 'venue' ),
				'organizers' => array( __( 'Organizers', 'eventful' ), 'organizer' ),
			);
			/**
			 * The Calendar submenu items (Standalone): route => [ label, kind ]
			 * where kind is event|venue|organizer (the item needs that post
			 * type's edit_posts capability), or [ label, '', capability ].
			 * Eventful Pro adds its own screens' items.
			 *
			 * @param array $items Items, in menu order.
			 */
			$items = (array) apply_filters( 'eventful_calendar_admin_menu', $items );
			foreach ( $items as $route => $item ) {
				$cap = isset( $item[2] ) ? (string) $item[2] : '';
				if ( '' === $cap ) {
					$obj = get_post_type_object( Ids::eventful( strtoupper( (string) $item[1] ) ) );
					if ( ! $obj ) {
						continue;
					}
					$cap = $obj->cap->edit_posts;
				}
				add_submenu_page( $parent, $item[0], $item[0], $cap, $parent . '#/' . $route, $render );
			}
		}
		if ( self::show_mode() ) {
			add_submenu_page( $parent, __( 'Migration', 'eventful' ), __( 'Migration', 'eventful' ), Mode_Page::CAP, $parent . '#/calendar-mode', $render );
			add_action( 'admin_menu', array( __CLASS__, 'move_mode_item' ), 999 );
		}
		// The classic page: reachable by URL only (redirects to the React
		// screen unless `legacy=1`).
		add_submenu_page( '', __( 'Migration', 'eventful' ), __( 'Migration', 'eventful' ), Mode_Page::CAP, Mode_Page::SLUG, array( Mode_Page::class, 'render' ) );
	}

	/**
	 * Remove the separate "Events" top-level menu: Eventful → Events replaces it.
	 *
	 * @return void
	 */
	public static function remove_cpt_menu() {
		if ( '' !== self::$parent && Mode::standalone_owns_data() ) {
			remove_menu_page( 'edit.php?post_type=' . Ids::eventful( 'EVENT' ) );
		}
	}

	/**
	 * Send WordPress's own screens for Eventful's records to the React app.
	 *
	 * @return void
	 */
	public static function redirects() {
		if ( wp_doing_ajax() || ! is_admin() || ! self::ready() ) {
			return;
		}
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$get = static function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_key( wp_unslash( $_GET[ $k ] ) ) : '';
		};
		$target = '';
		if ( 'admin.php' === $pagenow && Mode_Page::SLUG === $get( 'page' ) && '' === $get( 'legacy' ) && '' === $get( 'step' ) ) {
			$target = 'calendar-mode';
		} elseif ( Mode::standalone_owns_data() ) {
			$type   = $get( 'post_type' );
			$routes = array(
				Ids::eventful( 'EVENT' )     => 'events',
				Ids::eventful( 'VENUE' )     => 'venues',
				Ids::eventful( 'ORGANIZER' ) => 'organizers',
			);
			if ( 'edit.php' === $pagenow && isset( $routes[ $type ] ) && '' === $get( 'eventful_classic' ) ) {
				$target = $routes[ $type ];
			} elseif ( 'post-new.php' === $pagenow && isset( $routes[ $type ] ) ) {
				$target = $routes[ $type ] . '/new';
			} elseif ( 'edit-tags.php' === $pagenow && Ids::eventful( 'CATEGORY' ) === $get( 'taxonomy' ) ) {
				$target = 'categories';
			} elseif ( 'edit-tags.php' === $pagenow && Ids::eventful( 'TAG' ) === $get( 'taxonomy' ) && Ids::eventful( 'EVENT' ) === $type ) {
				$target = 'tags';
			}
		}
		// phpcs:enable
		if ( '' !== $target ) {
			wp_safe_redirect( self::url( $target ) );
			exit;
		}
	}

	/**
	 * `window.eventfulCalendar` on the React app's page.
	 *
	 * @return void
	 */
	public static function print_config() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || '' === self::$parent || false === strpos( (string) $screen->id, self::$parent ) ) {
			return;
		}
		wp_print_inline_script_tag( 'window.eventfulCalendar = ' . wp_json_encode( self::config() ) . ';' );
	}

	/**
	 * What the calendar screens need to know.
	 *
	 * @return array
	 */
	public static function config() {
		$standalone = Mode::standalone_owns_data();
		$config     = array(
			// Core's own namespace: Pro's app talks to `eventful-pro/v1`.
			'restUrl'     => esc_url_raw( rest_url( 'eventful/v1' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'provider'    => Mode::provider(),
			'standalone'  => $standalone,
			'canMode'     => current_user_can( Mode_Page::CAP ),
			'showMode'    => self::show_mode(),
			// D-55: events The Events Calendar left behind, not copied yet.
			'tecLeftover' => $standalone && current_user_can( Mode_Page::CAP ) && Mode::can_import() && Mode::tec_data_present()
				&& 0 === \ThemeAtelier\EventfulCore\Standalone\Migration\Map::total(),
			'canEvents'   => $standalone && self::can( 'event' ),
			'canVenues'   => $standalone && self::can( 'venue' ),
			'canOrgs'     => $standalone && self::can( 'organizer' ),
			'calendarUrl' => $standalone ? Events::archive_url() : '',
			'adminUrl'    => admin_url(),
			'postNewUrl'  => admin_url( 'post-new.php?post_type=' . Ids::eventful( 'EVENT' ) ),
			'dateFormat'  => (string) get_option( 'date_format' ),
			'timeFormat'  => (string) get_option( 'time_format' ),
			'weekStart'   => (int) get_option( 'start_of_week', 1 ),
			// The event form's statuses (Eventful Pro adds "Moved online"; Free shows it locked, D-83).
			'eventStatuses' => array(
				array( 'value' => 'scheduled', 'label' => __( 'Scheduled', 'eventful' ) ),
				array( 'value' => 'postponed', 'label' => __( 'Postponed', 'eventful' ) ),
				array( 'value' => 'canceled', 'label' => __( 'Canceled', 'eventful' ) ),
			),
		);
		/**
		 * `window.eventfulCalendar`: what the calendar screens need to know.
		 * Eventful Pro adds what its own screens and panels need.
		 *
		 * @param array $config Values.
		 */
		return (array) apply_filters( 'eventful_calendar_admin_config', $config );
	}

	/**
	 * The details panel in the block editor, for events.
	 *
	 * @return void
	 */
	public static function editor_panel() {
		if ( ! Mode::standalone_owns_data() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Ids::eventful( 'EVENT' ) !== $screen->post_type ) {
			return;
		}
		$file = EVENTFUL_CORE_DIR . '/assets/admin/event-panel.js';
		wp_enqueue_script(
			'eventful-event-panel',
			plugins_url( 'assets/admin/event-panel.js', EVENTFUL_CORE_DIR . '/load.php' ),
			array( 'wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch' ),
			(string) filemtime( $file ),
			true
		);
		wp_set_script_translations( 'eventful-event-panel', 'eventful' );
		if ( defined( 'EVENTFUL_PRO_DIR_PATH' ) ) {
			\ThemeAtelier\EventfulCore\I18n::script_fallback( 'eventful-event-panel', EVENTFUL_PRO_DIR_PATH . 'languages' );
		}
		wp_add_inline_script(
			'eventful-event-panel',
			'window.eventfulEventPanel = ' . wp_json_encode(
				array(
					'listUrl'   => self::url( 'events' ),
					'formUrl'   => self::url( 'events/' ),
					'lookupUrl' => rest_url( 'eventful/v1/admin/lookups' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Whether the block editor panel replaces the classic meta boxes.
	 *
	 * @return bool
	 */
	public static function panel_replaces_meta_boxes() {
		return self::ready() && use_block_editor_for_post_type( Ids::eventful( 'EVENT' ) );
	}
}
