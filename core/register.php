<?php
/**
 * Eventful Core — registrar for this bundled copy.
 *
 * Every plugin that bundles Eventful Core (Eventful, Eventful Pro, and later
 * the Elementor add-ons) includes this file from its bootstrap. Copies only
 * *register* themselves; the newest registered version is loaded once, on
 * `plugins_loaded` priority -100 (or immediately in a request where that hook
 * has already fired, such as plugin activation). No core class is declared
 * before that selection, so two bundled versions can never collide.
 *
 * The registrar function name embeds the version, so different versions
 * never redeclare each other. See docs/architecture-decisions.md, ADR-3.
 *
 * @package ThemeAtelier\EventfulCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'eventful_core_register_0_1_1' ) ) {
	if ( ! class_exists( 'EventfulCore_Versions', false ) ) {
		require_once __DIR__ . '/versions.php';
	}

	/**
	 * Register this copy (0.1.1) with the shared version registry.
	 *
	 * @return void
	 */
	function eventful_core_register_0_1_1() {
		EventfulCore_Versions::register( '0.1.1', __DIR__ . '/load.php' );
	}

	eventful_core_register_0_1_1();
}
