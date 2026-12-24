<?php
/**
 * Standalone front-end stylesheet: layout always; colors and type unless
 * "Default stylesheet" is set to minimal. Loaded only on calendar views and
 * single events.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Assets {

	const VERSION = '0.2.0';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueue on calendar pages.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! Router::active() ) {
			return;
		}
		/**
		 * Whether this page shows calendar markup (views and single events by
		 * default; Eventful Pro adds its venue and organizer pages).
		 *
		 * @param bool $needed Needed.
		 */
		if ( ! apply_filters( 'eventful_standalone_assets_needed', (bool) ( Router::view() || is_singular( Ids::eventful( 'EVENT' ) ) ) ) ) {
			return;
		}
		$base = plugins_url( 'assets/standalone/', EVENTFUL_CORE_DIR . '/load.php' );
		wp_enqueue_style( 'eventful-standalone-layout', $base . 'events-layout.css', array(), self::VERSION );
		if ( 'minimal' !== Settings::get( 'stylesheet' ) ) {
			wp_enqueue_style( 'eventful-standalone-theme', $base . 'events-theme.css', array( 'eventful-standalone-layout' ), self::VERSION );
		}
	}
}
