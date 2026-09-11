<?php

namespace ThemeAtelier\Eventful\Admin\Views\Generator;

use ThemeAtelier\Eventful\Admin\Schema\SchemaRegistry;

if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The Shortcode display class.
 */
class EventfulShortcode
{

	/**
	 * Shortcode display metabox section.
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function section($prefix)
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value taken from the URL for display; no state is changed here.
		if (isset($_GET['post'])) {
			SchemaRegistry::createSection(
				$prefix,
				array(
					'fields' => array(
						array(
							'type'  => 'shortcode',
							'shortcode' => 'manage_view',
							'class' => 'eventful-admin-sidebar',
						),
					),
				)
			);
		}
	}
}
