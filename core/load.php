<?php
/**
 * Eventful Core — loader for the selected copy. Called once by
 * EventfulCore_Versions::load_latest().
 *
 * The core namespace is deliberately NOT in any plugin's Composer autoload
 * map: only the selected copy registers this autoloader, so classes always
 * come from the newest copy (ADR-3).
 *
 * @package ThemeAtelier\EventfulCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'EVENTFUL_CORE_DIR' ) ) {
	define( 'EVENTFUL_CORE_DIR', __DIR__ );
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'ThemeAtelier\\EventfulCore\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = EVENTFUL_CORE_DIR . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

\ThemeAtelier\EventfulCore\Bootstrap::init();
