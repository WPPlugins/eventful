<?php
/**
 * Eventful Core — version registry.
 *
 * FROZEN API: whichever bundled copy of this file loads first defines the
 * class for every copy, so its public methods must never change.
 *
 * @package ThemeAtelier\EventfulCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'EventfulCore_Versions', false ) ) {

	/**
	 * Registry of bundled Eventful Core copies; loads the newest one.
	 */
	final class EventfulCore_Versions {

		/**
		 * Registered versions: version => loader file.
		 *
		 * @var array<string,string>
		 */
		private static $versions = array();

		/**
		 * Version that was loaded, or null before selection.
		 *
		 * @var string|null
		 */
		private static $loaded = null;

		/**
		 * Whether the selection hook was added.
		 *
		 * @var bool
		 */
		private static $hooked = false;

		/**
		 * Register a bundled copy.
		 *
		 * @param string $version Semver of the copy.
		 * @param string $loader  Absolute path to the copy's load.php.
		 * @return void
		 */
		public static function register( $version, $loader ) {
			if ( null !== self::$loaded ) {
				return; // Selection already happened; later copies stay unused.
			}
			if ( ! isset( self::$versions[ $version ] ) ) {
				self::$versions[ $version ] = $loader;
			}
			if ( did_action( 'plugins_loaded' ) ) {
				// Activation request: every other active plugin has already
				// registered, so select now.
				self::load_latest();
				return;
			}
			if ( ! self::$hooked ) {
				self::$hooked = true;
				add_action( 'plugins_loaded', array( __CLASS__, 'load_latest' ), -100 );
			}
		}

		/**
		 * Load the newest registered copy (once).
		 *
		 * @return void
		 */
		public static function load_latest() {
			if ( null !== self::$loaded || empty( self::$versions ) ) {
				return;
			}
			$versions = array_keys( self::$versions );
			usort( $versions, 'version_compare' );
			$latest       = end( $versions );
			self::$loaded = $latest;
			require_once self::$versions[ $latest ];
		}

		/**
		 * The loaded version, or null before selection.
		 *
		 * @return string|null
		 */
		public static function loaded_version() {
			return self::$loaded;
		}

		/**
		 * Every registered copy: version => loader file (for diagnostics).
		 *
		 * @return array<string,string>
		 */
		public static function registered() {
			return self::$versions;
		}
	}
}
