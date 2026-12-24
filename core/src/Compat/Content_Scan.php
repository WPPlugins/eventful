<?php
/**
 * Content that uses The Events Calendar's shortcodes or blocks (plan v2 G6).
 *
 * Read-only. Finds posts, pages and other content (any status a visitor or
 * editor can reach: published, private, draft, pending, scheduled) and
 * widgets that contain The Events Calendar's shortcodes (`[tribe_…]`,
 * `[tribe:…]`, `[tec_…]`) or blocks (`<!-- wp:tribe/… -->`, `<!-- wp:tec/… -->`).
 *
 * Each page and widget gets a result:
 * - rendered: Eventful has an alias for everything it uses (ALIASED,
 *   Standalone\Frontend\Tec_Aliases), with only supported attributes;
 * - partly: aliased, but some attributes or settings are ignored (listed);
 * - breaks: anything else. After the switch it shows nothing, or the raw
 *   shortcode. The user must confirm these before the migration starts.
 *
 * The event posts themselves are checked for shortcodes only:
 * TEC's event blocks inside an event's content render nothing in Eventful,
 * which shows the same details itself.
 *
 * Kept out of Scanner::run(), whose output is part of the TEC-mode snapshot.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Compat;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Content_Scan {

	/** Statuses that are content someone can see or publish. */
	const STATUSES = array( 'publish', 'private', 'draft', 'pending', 'future' );

	/**
	 * The Events Calendar's own block-theme templates (saved when edited in
	 * the Site Editor). They belong to TEC and are unused without it, so
	 * they are not content to fix.
	 */
	const TEC_TEMPLATES = array( 'archive-events', 'single-event' );

	/**
	 * What Eventful renders after the switch, with the attributes/settings
	 * it supports. Read from the free TEC source (6.17.5.1 to 6.18.6):
	 * Tribe__Events__Shortcode__Event_Details (`id`, `align`) and
	 * Tribe\Events\Views\V2\Widgets\Widget_List (id base tribe-widget-events-list).
	 * `[tribe_events]` is Events Calendar Pro, not aliased (owner, round F).
	 */
	const ALIASED = array(
		'shortcode' => array(
			'tribe:event-details' => array( 'id', 'align' ),
		),
		'widget'    => array(
			'tribe-widget-events-list' => array( 'title', 'limit', 'no_upcoming_events', 'featured_events_only', 'jsonld_enable' ),
		),
	);

	/** Saved with every TEC Events List widget; internal, not settings. */
	const WIDGET_QUIET = array( 'tribe_is_list_widget', 'alias-slugs' );

	/** Post types that are not content. */
	const SKIP_TYPES = array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles', 'wp_font_family', 'wp_font_face' );

	/**
	 * Scan.
	 *
	 * @param int $limit Most items listed (all are counted).
	 * @return array{total:int,items:array,shortcodes:array,blocks:array,widgets:array}
	 */
	public static function run( $limit = 100 ) {
		global $wpdb;
		$out = array(
			'total'      => 0,
			'items'      => array(),
			'shortcodes' => array(),
			'blocks'     => array(),
			'widgets'    => array(),
			'results'    => array(),
			'counts'     => array( 'rendered' => 0, 'partly' => 0, 'breaks' => 0 ),
		);

		$event = Ids::tec( 'EVENT' );
		$skip  = array_merge(
			self::SKIP_TYPES,
			array( Ids::tec( 'VENUE' ), Ids::tec( 'ORGANIZER' ), Ids::tec( 'SERIES' ), Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) )
		);
		$s_in  = implode( ',', array_fill( 0, count( self::STATUSES ), '%s' ) );
		$t_in  = implode( ',', array_fill( 0, count( $skip ), '%s' ) );
		$last  = 0;
		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only scan; placeholders built above.
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title, post_name, post_type, post_status, post_content FROM {$wpdb->posts}
					WHERE ID > %d AND post_status IN ({$s_in}) AND post_type NOT IN ({$t_in})
					AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )
					ORDER BY ID LIMIT 200",
					array_merge( array( $last ), self::STATUSES, $skip, array( '%[tribe%', '%[tec\\_%', '%<!-- wp:tribe/%', '%<!-- wp:tec/%' ) )
				),
				ARRAY_A
			);
			// phpcs:enable
			foreach ( $rows as $row ) {
				$last  = (int) $row['ID'];
				if ( 'wp_template' === $row['post_type'] && in_array( $row['post_name'], self::TEC_TEMPLATES, true ) ) {
					continue;
				}
				$found = self::find( (string) $row['post_content'], $event !== $row['post_type'] );
				if ( ! $found['shortcodes'] && ! $found['blocks'] ) {
					continue;
				}
				$out['total']++;
				$out['counts'][ $found['result'] ]++;
				foreach ( array( 'shortcodes', 'blocks' ) as $k ) {
					foreach ( $found[ $k ] as $name ) {
						$out[ $k ][ $name ] = isset( $out[ $k ][ $name ] ) ? $out[ $k ][ $name ] + 1 : 1;
					}
				}
				if ( count( $out['items'] ) < $limit ) {
					$out['items'][] = array(
						'id'         => $last,
						'title'      => (string) $row['post_title'],
						'type'       => (string) $row['post_type'],
						'status'     => (string) $row['post_status'],
						'shortcodes' => $found['shortcodes'],
						'blocks'     => $found['blocks'],
						'result'     => $found['result'],
						'ignored'    => $found['ignored'],
					);
				}
			}
		} while ( count( $rows ) === 200 );

		// Classic widgets of The Events Calendar, and block widgets using its blocks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only scan.
		$options = (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'widget\\_tribe%' OR option_name LIKE 'widget\\_tec%' OR option_name = 'widget_block'", ARRAY_A );
		$sidebars = (array) get_option( 'sidebars_widgets', array() );
		foreach ( $options as $o ) {
			$base = substr( (string) $o['option_name'], 7 );
			foreach ( (array) maybe_unserialize( $o['option_value'] ) as $n => $instance ) {
				if ( ! is_int( $n ) || ! self::placed( $sidebars, $base . '-' . $n ) ) {
					continue;
				}
				$result = array( 'result' => 'breaks', 'ignored' => array() );
				if ( 'block' === $base ) {
					$found = self::find( isset( $instance['content'] ) ? (string) $instance['content'] : '', true );
					if ( ! $found['shortcodes'] && ! $found['blocks'] ) {
						continue;
					}
					$result = array( 'result' => $found['result'], 'ignored' => $found['ignored'] );
				} elseif ( isset( self::ALIASED['widget'][ $base ] ) ) {
					$ignored = self::unsupported( is_array( $instance ) ? $instance : array(), self::ALIASED['widget'][ $base ], self::WIDGET_QUIET );
					$result  = array( 'result' => $ignored ? 'partly' : 'rendered', 'ignored' => $ignored );
				}
				$out['widgets'][]                    = $base . '-' . $n;
				$out['results'][ $base . '-' . $n ] = $result;
				$out['counts'][ $result['result'] ]++;
			}
		}
		return $out;
	}

	/**
	 * Names of TEC shortcodes and blocks in a text.
	 *
	 * @param string $content Content.
	 * @param bool   $blocks  Look for blocks too.
	 * @return array{shortcodes:string[],blocks:string[]}
	 */
	public static function find( $content, $blocks = true ) {
		$sc = array();
		$bl = array();
		// [[tag]] is an escaped shortcode: WordPress prints it as text.
		$content = (string) preg_replace( '/\[\[[^\[\]]*\]\]/', '', (string) $content );
		if ( preg_match_all( '/\[((?:tribe[_:-]|tec_)[a-z0-9_:-]*)[\s\]\/]/i', $content, $m ) ) {
			$sc = array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
		}
		if ( $blocks && preg_match_all( '#<!--\s+wp:((?:tribe|tec)/[a-z0-9_-]+)#i', $content, $m ) ) {
			$bl = array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
		}
		$breaks  = (bool) $bl;
		$ignored = array();
		foreach ( $sc as $tag ) {
			if ( ! isset( self::ALIASED['shortcode'][ $tag ] ) ) {
				$breaks = true;
				continue;
			}
			foreach ( self::shortcode_atts_used( $content, $tag ) as $atts ) {
				$ignored = array_merge( $ignored, self::unsupported( $atts, self::ALIASED['shortcode'][ $tag ] ) );
			}
		}
		$ignored = array_values( array_unique( $ignored ) );
		$result  = $breaks ? 'breaks' : ( $ignored ? 'partly' : 'rendered' );
		return array( 'shortcodes' => $sc, 'blocks' => $bl, 'result' => $result, 'ignored' => $ignored );
	}

	/**
	 * The attributes of each use of a shortcode in some content.
	 *
	 * @param string $content Content.
	 * @param string $tag     Shortcode tag.
	 * @return array[]
	 */
	public static function shortcode_atts_used( $content, $tag ) {
		$out = array();
		if ( preg_match_all( '/' . get_shortcode_regex( array( $tag ) ) . '/', (string) $content, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				if ( '[' === $one[1] && ']' === $one[6] ) {
					continue; // [[escaped]].
				}
				$atts  = shortcode_parse_atts( $one[3] );
				$out[] = is_array( $atts ) ? $atts : array();
			}
		}
		return $out;
	}

	/**
	 * Attribute or setting names that Eventful doesn't support.
	 *
	 * @param array $given   Attributes or settings.
	 * @param array $allowed Supported names.
	 * @param array $quiet   Known internal names, not reported.
	 * @return string[]
	 */
	public static function unsupported( array $given, array $allowed, array $quiet = array() ) {
		$out = array();
		foreach ( $given as $k => $v ) {
			$name = is_int( $k ) ? strtolower( (string) $v ) : strtolower( (string) $k );
			if ( '' !== $name && ! in_array( $name, $allowed, true ) && ! in_array( $name, $quiet, true ) ) {
				$out[] = $name;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether the migration must ask the user to confirm (anything partly or breaking).
	 *
	 * @param array $scan run().
	 * @return bool
	 */
	public static function needs_ack( array $scan ) {
		return isset( $scan['counts'] ) ? ( $scan['counts']['breaks'] + $scan['counts']['partly'] ) > 0 : ( $scan['total'] || $scan['widgets'] );
	}

	/**
	 * A widget is in an active sidebar (not in the inactive widgets).
	 *
	 * @param array  $sidebars sidebars_widgets option.
	 * @param string $id       Widget ID.
	 * @return bool
	 */
	private static function placed( array $sidebars, $id ) {
		foreach ( $sidebars as $sidebar => $widgets ) {
			if ( 'wp_inactive_widgets' !== $sidebar && is_array( $widgets ) && in_array( $id, $widgets, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One-line summary for preflight warnings ('' when nothing was found).
	 *
	 * @param array $scan run().
	 * @return string
	 */
	public static function summary( array $scan ) {
		if ( ! $scan['total'] && ! $scan['widgets'] ) {
			return '';
		}
		$c     = isset( $scan['counts'] ) ? $scan['counts'] : array( 'rendered' => 0, 'partly' => 0, 'breaks' => $scan['total'] + count( $scan['widgets'] ) );
		$names = array_merge(
			array_map(
				static function ( $n ) {
					return '[' . $n . ']';
				},
				array_keys( $scan['shortcodes'] )
			),
			array_keys( $scan['blocks'] )
		);
		$parts = array();
		if ( $scan['total'] ) {
			/* translators: 1: number of posts/pages, 2: shortcode and block names */
			$parts[] = sprintf( _n( '%1$d page or post uses The Events Calendar\'s shortcodes or blocks (%2$s).', '%1$d pages or posts use The Events Calendar\'s shortcodes or blocks (%2$s).', $scan['total'], 'eventful' ), $scan['total'], implode( ', ', $names ) );
		}
		if ( $scan['widgets'] ) {
			/* translators: %d: number of widgets */
			$parts[] = sprintf( _n( '%d widget comes from The Events Calendar.', '%d widgets come from The Events Calendar.', count( $scan['widgets'] ), 'eventful' ), count( $scan['widgets'] ) );
		}
		if ( $c['rendered'] ) {
			/* translators: %d: number of pages and widgets */
			$parts[] = sprintf( _n( '%d of them will be shown by Eventful after the switch ([tribe:event-details] and The Events Calendar\'s Events List widget).', '%d of them will be shown by Eventful after the switch ([tribe:event-details] and The Events Calendar\'s Events List widget).', $c['rendered'], 'eventful' ), $c['rendered'] );
		}
		if ( $c['partly'] ) {
			/* translators: %d: number of pages and widgets */
			$parts[] = sprintf( _n( '%d will be shown by Eventful, but some of its settings are ignored (listed in the preview).', '%d will be shown by Eventful, but some of their settings are ignored (listed in the preview).', $c['partly'], 'eventful' ), $c['partly'] );
		}
		if ( $c['breaks'] ) {
			/* translators: %d: number of pages and widgets */
			$parts[] = sprintf( _n( '%d will break after the switch: Eventful can\'t show the other shortcodes and blocks of The Events Calendar, so it will show nothing, or the shortcode as plain text. Replace each one with an Eventful layout (shortcode or block) or Eventful\'s Events List widget.', '%d will break after the switch: Eventful can\'t show the other shortcodes and blocks of The Events Calendar, so they will show nothing, or the shortcode as plain text. Replace each one with an Eventful layout (shortcode or block) or Eventful\'s Events List widget.', $c['breaks'], 'eventful' ), $c['breaks'] );
		}
		if ( self::needs_ack( $scan ) ) {
			$parts[] = __( 'The list, with edit links, is in the preview step. You will be asked to confirm this before the migration starts.', 'eventful' );
		}
		return implode( ' ', $parts );
	}
}
