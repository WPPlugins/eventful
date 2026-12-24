<?php
/**
 * Eventful Core runtime bootstrap: runs once, right after the newest core
 * copy is loaded (plugins_loaded -100, or in the activation request).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Bootstrap {

	/**
	 * Whether init() ran.
	 *
	 * @var bool
	 */
	private static $done = false;

	/**
	 * Classify the install (first, before any Eventful write), then hook the
	 * Standalone modules. Each module checks Mode itself at run time, so in
	 * TEC mode nothing is registered or changed.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$done ) {
			return;
		}
		self::$done = true;

		Mode::classify_if_needed();
		Mode::auto_standalone();
		Mode::auto_return();
		I18n::init();

		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
			add_action( $hook . Mode::OPTION, array( Mode::class, 'provider_changed' ) );
		}

		Saved_Config::init();
		Standalone\Registrar::init();
		if ( is_admin() ) {
			Standalone\Admin\Editor::init();
			Standalone\Admin\Mode_Page::init();
			Standalone\Admin\Spa::init();
			Standalone\Admin\Menu_Groups::init();
		}
		Standalone\Admin\Rest\Records_Rest::init();
		Standalone\Admin\Rest\Mode_Rest::init();
		Standalone\Widget_Events_List::init();
		Standalone\Frontend\Tec_Aliases::init();
		Standalone\Frontend\View_Ids::init();
		Standalone\Frontend\Router::init();
		Standalone\Frontend\Query_Compat::init();
		Standalone\Frontend\Single::init();
		Standalone\Frontend\Schema::init();
		Standalone\Frontend\Assets::init();
		Standalone\Frontend\Ical::init();
		Standalone\Rest::init();
		Standalone\Migration\Redirects::init();
		Standalone\Migration\Cli::register();
		Cli::register();
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_action( 'update_option_' . Standalone\Settings::OPTION, array( __CLASS__, 'settings_changed' ), 10, 2 );
		add_action( 'add_option_' . Standalone\Settings::OPTION, array( __CLASS__, 'settings_added' ), 10, 2 );
	}

	/**
	 * The plugin settings changed: forget cached event settings; in
	 * Standalone, schedule a rewrite flush when an events slug changed.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 * @return void
	 */
	public static function settings_changed( $old, $new ) {
		Standalone\Settings::flush();
		if ( Mode::standalone_owns_data() ) {
			Standalone\Admin\Settings_Section::on_update( $old, $new );
		}
	}

	/**
	 * First save of the plugin settings.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	public static function settings_added( $option, $value ) {
		self::settings_changed( array(), $value );
	}

	/**
	 * Flush rewrite rules once after a provider change (flag set by
	 * Mode::set_provider() / first Standalone classification), never on
	 * every load.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrites() {
		if ( ! get_option( 'eventful_rewrite_flush' ) ) {
			return;
		}
		delete_option( 'eventful_rewrite_flush' );
		flush_rewrite_rules( false );
	}
}
