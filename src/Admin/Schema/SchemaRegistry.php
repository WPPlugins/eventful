<?php

/**
 * Standalone field-schema registry.
 *
 * Replaces the Codestar-derived options framework's section store. The plugin's
 * config classes (src/Admin/Views/**) register their field sections here, and
 * the REST layer (AbstractRestController and its subclasses) reads them to
 * build the schema served to the React admin.
 *
 * This class used to be an adapter that forwarded to and read from the
 * framework's own store, because the framework still rendered the classic
 * metaboxes and option pages while the admin was being migrated screen by
 * screen. Every screen is React now, and nothing outside the framework depended
 * on it except the section store itself, so the adapter is gone and this holds
 * the sections directly — the same arrangement Eventful Pro uses.
 *
 * The point of the class is backward compatibility. Every field config the
 * framework used to render is kept verbatim — same section ids, same field ids,
 * same defaults — so the values already stored under `eventful_settings`,
 * `eventful_layouts`, `eventful_view_options` and friends keep the exact shape
 * they had before. Nothing is renamed and nothing needs migrating; only the
 * renderer changed.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Schema
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Schema;

if (! defined('ABSPATH')) {
    die;
}

class SchemaRegistry
{
    /**
     * Registered sections keyed by unique id (e.g. 'eventful_settings',
     * 'eventful_layouts', 'eventful_view_options').
     *
     * @var array<string,array<int,array>>
     */
    public static $sections = array();

    /**
     * Screen-level args registered alongside a key (menu title, post type, …).
     *
     * The framework used these to build its own admin screens. React builds the
     * screens now, but a few of the values are still meaningful metadata (which
     * post type a metabox belongs to, what a page is called), so they are kept
     * rather than thrown away.
     *
     * @var array<string,array>
     */
    public static $args = array();

    /**
     * Every section registered under a key.
     *
     * @param string $id The unique key.
     * @return array<int,array>
     */
    public static function sections_for($id): array
    {
        $sections = self::$sections[$id] ?? array();

        return \is_array($sections) ? $sections : array();
    }

    /**
     * Register one section config under a unique key.
     *
     * @param string $id      The unique key the section belongs to.
     * @param array  $section The section config (title, icon, fields, …).
     * @return void
     */
    public static function createSection($id, $section)
    {
        self::$sections[$id][] = $section;
    }

    /**
     * Record an options-page registration.
     *
     * Compatibility shim: the framework built a settings screen from this. The
     * React admin builds its own, so only the args are retained.
     *
     * @param string $id   The unique option key.
     * @param array  $args Screen args.
     * @return void
     */
    public static function createOptions($id, $args = array())
    {
        self::$args[$id] = $args;
    }

    /**
     * Record a metabox registration. See {@see self::createOptions()}.
     *
     * @param string $id   The unique meta key.
     * @param array  $args Metabox args.
     * @return void
     */
    public static function createMetabox($id, $args = array())
    {
        self::$args[$id] = $args;
    }

    /**
     * The args registered for a key, or an empty array when it has none.
     *
     * @param string $id The unique key.
     * @return array
     */
    public static function args($id)
    {
        return isset(self::$args[$id]) && \is_array(self::$args[$id]) ? self::$args[$id] : array();
    }
}
