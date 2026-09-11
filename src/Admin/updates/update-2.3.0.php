<?php

/**
 * 2.3.0 — the React admin.
 *
 * There is deliberately no data migration here, and that is the point of the
 * release rather than an omission.
 *
 * 2.3.0 replaces the Codestar-derived admin framework with a React application.
 * What changed is the renderer, not the data model: the field configs under
 * src/Admin/Views are the same arrays they always were, they simply register
 * into SchemaRegistry instead of the framework, and the REST layer reads and
 * writes the same keys the framework did —
 *
 *   - `eventful_settings`          (option)
 *   - `eventful_replace_layout`    (option)
 *   - `eventful_layouts`           (post meta on `eventful`)
 *   - `eventful_view_options`      (post meta on `eventful`)
 *   - `eventful_display_shortcode` (post meta on `eventful`)
 *
 * — with every field id unchanged. So an existing view opens in the new editor
 * showing exactly the settings it had, and renders on the front end exactly as
 * before. Renaming any of those keys would have bought nothing and cost every
 * install its configuration, so nothing was renamed.
 *
 * The admin images that used to live under src/Admin/Framework/assets/ moved to
 * src/Admin/assets/images/ when the framework was removed. Those are files the
 * plugin ships, not anything a site stores, so there is nothing to migrate —
 * the configs point at the new path and Eventful Pro's Template Style resolver
 * checks both locations so a Pro install alongside an older free build keeps
 * working either way.
 *
 * This file therefore only advances the schema stamp, which is what tells the
 * runner the 2.3.0 step is complete.
 *
 * @package eventful
 * @subpackage eventful/Admin/updates
 */

if (! defined('ABSPATH')) {
	die;
} // Cannot access directly.

update_option('eventful_version', '2.3.0');
update_option('eventful_db_version', '2.3.0');
