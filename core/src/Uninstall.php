<?php
/**
 * "Delete all data on uninstall" (G8, D-38, D-56).
 *
 * delete_shared_data() runs when the last edition (Free or Pro) is deleted
 * with the option on. It deletes everything Free and Pro share: the
 * settings, the Replace Layout and Tools options, the layouts, per-user
 * screen settings and notice dismissals, Eventful's transients and widget,
 * and then delete_event_data(): Eventful's events, venues and organizers
 * (any status, with their meta, revisions, comments and term links), the
 * event categories, menu items that point to them, the migration mapping
 * table, Eventful's capabilities and Calendar Mode options. Each edition's
 * uninstall.php deletes its own version options, cron and caches.
 *
 * Never touches The Events Calendar's posts, meta, terms, tables, options or
 * widgets, other ThemeAtelier plugins' shared options, tags (core taxonomy,
 * shared with posts) or attachments (the media library may use them
 * elsewhere).
 *
 * Runs from uninstall.php without the rest of the plugin loaded: it only
 * needs Ids, Capabilities and Migration\Map.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Uninstall {

	/** Options shared by Free and Pro (settings, Replace Layout, Tools, notices). */
	const SHARED_OPTIONS = array(
		'eventful_settings',
		'ta_eventful_settings',
		'eventful_replace_layout',
		'eventful_tools',
		'eventful_review_notice_dismiss',
		'eventful_allow_tracking',
		'eventful_tracking_notice',
		'eventful_tracking_last_send',
		'eventful_tracking_skipped',
		'eventful_tracker_data',
		// Either edition's own options, in case that edition was deleted
		// earlier without "Delete all data": the last one out removes them.
		'eventful_version',
		'eventful_db_version',
		'eventful_first_version',
		'eventful_activation_date',
		'eventful_pro_version',
		'eventful_pro_db_version',
		'eventful_pro_first_version',
		'eventful_pro_activation_date',
		'eventful_pro_license_key_status',
	);

	/** Schedules either edition may have left. */
	const CRON_HOOKS = array( 'eventful_pro_weekly_scheduled_events', 'eventful_tracker_send_event', 'eventful-pro_tracker_send_event', 'eventful_pro_recurrence_extend', 'eventful_pro_recurrence_sync' );

	/** Transients (fixed names). eventful_preview_<layout>_<user> is matched by prefix. */
	const TRANSIENTS = array( 'eventful_activation_redirect', 'eventful_recommended_plugins_v1' );

	/** The layouts post type (Free and Pro). */
	const LAYOUT_TYPE = 'eventful';

	/** The Standalone "Events List" widget (its own id; the TEC-alias widget keeps TEC's). */
	const WIDGET = 'eventful_events_list';

	/** Options Eventful Core stores. */
	const OPTIONS = array(
		'eventful_install',
		'eventful_rewrite_flush',
		'eventful_rewrite_rules_hash',
		'eventful_migration_enabled',
		'eventful_migration_run',
		'eventful_migration_lock',
		'eventful_caps_version',
		'eventful_migration_map_db',
		'eventful_additional_fields',
		'eventful_additional_fields_tec',
	);

	/**
	 * Delete everything Free and Pro share, then Eventful's calendar data.
	 * Call only when no other edition is installed.
	 *
	 * @return array{posts:int,terms:int,layouts:int} What was deleted.
	 */
	public static function delete_shared_data() {
		global $wpdb;
		foreach ( self::SHARED_OPTIONS as $option ) {
			delete_option( $option );
			delete_site_option( $option );
		}

		// Layouts, any status (the post type is not registered during uninstall;
		// wp_delete_post() still removes their meta, revisions and comments).
		$layouts = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
			$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 200", self::LAYOUT_TYPE ) );
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
				$layouts++;
			}
		} while ( $ids );

		// Per-user data: Calendar Mode notice dismissals and the screen
		// settings WordPress keeps for Eventful's screens (hidden columns and
		// boxes, box order, items per page).
		delete_metadata( 'user', 0, 'eventful_notice_dismissals', '', true );
		foreach ( self::user_meta_keys() as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}

		foreach ( self::TRANSIENTS as $t ) {
			delete_transient( $t );
		}
		// Layout previews parked per user (eventful_preview_<layout>_<user>).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_eventful_preview_' ) . '%', $wpdb->esc_like( '_transient_timeout_eventful_preview_' ) . '%' ) );

		self::delete_widget();
		foreach ( self::CRON_HOOKS as $hook ) {
			// Every event of the hook, whatever its arguments (a series' run has its ID).
			wp_unschedule_hook( $hook );
		}

		$r            = self::delete_event_data();
		$r['layouts'] = $layouts;
		wp_cache_flush();
		return $r;
	}

	/**
	 * The user meta keys WordPress stores for Eventful's admin screens.
	 *
	 * @return string[]
	 */
	public static function user_meta_keys() {
		$keys    = array();
		$screens = array( self::LAYOUT_TYPE, Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) );
		foreach ( $screens as $type ) {
			foreach ( array( 'closedpostboxes_', 'metaboxhidden_', 'meta-box-order_', 'screen_layout_' ) as $prefix ) {
				$keys[] = $prefix . $type;
			}
			$keys[] = 'manageedit-' . $type . 'columnshidden';
			$keys[] = 'manageedit-' . $type . 'columnshidden_default';
			$keys[] = 'edit_' . $type . '_per_page';
		}
		$tax    = Ids::eventful( 'CATEGORY' );
		$keys[] = 'edit_' . $tax . '_per_page';
		$keys[] = 'manageedit-' . $tax . 'columnshidden';
		return $keys;
	}

	/**
	 * Remove the Events List widget's settings and its instances from the
	 * sidebars (an instance left there would point to a widget that no
	 * longer exists).
	 *
	 * @return void
	 */
	private static function delete_widget() {
		delete_option( 'widget_' . self::WIDGET );
		$sidebars = get_option( 'sidebars_widgets' );
		if ( ! is_array( $sidebars ) ) {
			return;
		}
		$changed = false;
		foreach ( $sidebars as $area => $widgets ) {
			if ( ! is_array( $widgets ) ) {
				continue;
			}
			$kept = array_values( array_filter( $widgets, static function ( $w ) {
				return ! preg_match( '/^' . preg_quote( self::WIDGET, '/' ) . '-\d+$/', (string) $w );
			} ) );
			if ( count( $kept ) !== count( $widgets ) ) {
				$sidebars[ $area ] = $kept;
				$changed           = true;
			}
		}
		if ( $changed ) {
			update_option( 'sidebars_widgets', $sidebars );
		}
	}

	/**
	 * Delete navigation menu items that point to Eventful's events, venues,
	 * organizers, event categories or the events archive. WordPress removes
	 * menu items of a deleted post itself; categories are deleted with SQL
	 * here and the archive item has no post, so those are removed here.
	 *
	 * @return int Items deleted.
	 */
	private static function delete_menu_items() {
		global $wpdb;
		$objects = array( Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ), Ids::eventful( 'SERIES' ), Ids::eventful( 'CATEGORY' ) );
		$in      = implode( ',', array_fill( 0, count( $objects ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall; placeholders built above.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_menu_item_object' WHERE p.post_type = 'nav_menu_item' AND m.meta_value IN ({$in})", $objects ) );
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
		return count( $ids );
	}

	/**
	 * Delete Eventful's own calendar data.
	 *
	 * @return array{posts:int,terms:int} What was deleted.
	 */
	public static function delete_event_data() {
		global $wpdb;
		$types = array( Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ), Ids::eventful( 'SERIES' ) );
		$posts   = 0;
		$touched = array(); // term_taxonomy_id => published posts unlinked.
		do {
			$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall; placeholders built above.
			$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$in}) LIMIT 200", $types ) );
			foreach ( $ids as $id ) {
				$id = (int) $id;
				// The post types are not registered during uninstall, so
				// wp_delete_post() leaves their term links (tags); remove them
				// here. Only Eventful's own taxonomies: object_id is not always
				// a post ID (links, user taxonomies of other plugins).
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
				$tt = (array) $wpdb->get_col( $wpdb->prepare( "SELECT tr.term_taxonomy_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy IN (%s, %s) WHERE tr.object_id = %d", Ids::eventful( 'TAG' ), Ids::eventful( 'CATEGORY' ), $id ) );
				$published = 'publish' === get_post_status( $id );
				wp_clear_scheduled_hook( 'publish_future_post', array( $id ) );
				wp_delete_post( $id, true );
				foreach ( $tt as $tt_id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
					$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $id, 'term_taxonomy_id' => (int) $tt_id ) );
					if ( $published ) {
						$touched[ (int) $tt_id ] = ( isset( $touched[ (int) $tt_id ] ) ? $touched[ (int) $tt_id ] : 0 ) + 1;
					}
				}
				$posts++;
			}
		} while ( $ids );
		// Take Eventful's published posts out of the shared terms' counts
		// (tags). A full recount here would only see the post types that are
		// registered now, and undercount tags The Events Calendar also uses.
		foreach ( $touched as $tt_id => $n ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->term_taxonomy} SET count = GREATEST( CAST( count AS SIGNED ) - %d, 0 ) WHERE term_taxonomy_id = %d", $n, $tt_id ) );
		}

		// Event, venue and organizer categories (the taxonomies are not
		// registered during uninstall).
		$terms = 0;
		foreach ( array( 'CATEGORY', 'VENUE_CATEGORY', 'ORGANIZER_CATEGORY' ) as $tax_name ) {
			$tax = Ids::eventful( $tax_name );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- uninstall.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term_id, term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $tax ), ARRAY_A );
			foreach ( $rows as $r ) {
				$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $r['term_taxonomy_id'] ) );
				$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $r['term_taxonomy_id'] ) );
				$shared = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $r['term_id'] ) );
				if ( ! $shared ) {
					$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $r['term_id'] ) );
					$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $r['term_id'] ) );
				}
				$terms++;
			}
			// phpcs:enable
			delete_option( $tax . '_children' ); // WordPress's hierarchy cache.
		}
		wp_cache_flush();

		self::delete_menu_items();
		// The stored rewrite rules still hold the calendar addresses;
		// WordPress builds new ones on the next request.
		delete_option( 'rewrite_rules' );

		Standalone\Migration\Map::drop();
		Standalone\Capabilities::remove();
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		return array( 'posts' => $posts, 'terms' => $terms );
	}

	/**
	 * Load the classes this needs when the plugin is not loaded.
	 *
	 * @param string $core_dir The plugin's core/ directory.
	 * @return void
	 */
	public static function load( $core_dir ) {
		foreach ( array(
			'ThemeAtelier\\EventfulCore\\Ids'                            => '/src/Ids.php',
			'ThemeAtelier\\EventfulCore\\Standalone\\Capabilities'       => '/src/Standalone/Capabilities.php',
			'ThemeAtelier\\EventfulCore\\Standalone\\Migration\\Map'     => '/src/Standalone/Migration/Map.php',
		) as $class => $file ) {
			if ( ! class_exists( $class, false ) ) {
				require_once $core_dir . $file;
			}
		}
	}
}
