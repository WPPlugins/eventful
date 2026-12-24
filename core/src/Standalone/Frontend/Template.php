<?php
/**
 * Standalone template loader. Templates live in core/templates/standalone/;
 * a theme overrides one by copying it to {theme}/eventful/standalone/.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Template {

	/**
	 * Path of a template (theme override first).
	 *
	 * @param string $name Template name without .php (letters, digits, - and /).
	 * @return string
	 */
	public static function locate( $name ) {
		$name     = preg_replace( '#[^a-z0-9/_-]#', '', strtolower( (string) $name ) );
		$override = locate_template( 'eventful/standalone/' . $name . '.php' );
		$path     = $override ? $override : EVENTFUL_CORE_DIR . '/templates/standalone/' . $name . '.php';
		/**
		 * Filter the file used for a Standalone template.
		 *
		 * @param string $path File.
		 * @param string $name Template name.
		 */
		return (string) apply_filters( 'eventful_standalone_template', $path, $name );
	}

	/**
	 * Render a template to a string.
	 *
	 * @param string $name Template name.
	 * @param array  $vars Variables made available to the template.
	 * @return string
	 */
	public static function render( $name, array $vars = array() ) {
		$file = self::locate( $name );
		if ( ! is_readable( $file ) ) {
			return '';
		}
		ob_start();
		( static function ( $__file, $__vars ) {
			extract( $__vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- template variables.
			include $__file;
		} )( $file, $vars );
		return (string) ob_get_clean();
	}
}
