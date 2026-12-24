<?php
/**
 * Standalone front end: URLs, request detection and the virtual page (D-17).
 *
 * URLs match The Events Calendar's (same slugs and shapes, so links and
 * bookmarks keep working after a switch): /events/, /events/list/,
 * /events/list/page/2/, /events/month/, /events/2026-11/, /events/today/,
 * /events/2026-11-18/, /events/featured/, /events/ical/, the same under
 * /events/category/{slug}/ and /events/tag/{slug}/, past events with
 * ?eventDisplay=past, search with ?tribe-bar-search=, date with
 * ?tribe-bar-date=, and /event/{slug}/ (+ /ical/) for single events.
 *
 * Archive views render inside the theme's page template: the main query's
 * results are replaced with one virtual page whose content is the view.
 *
 * Active when Standalone is selected, unless The Events Calendar is still
 * loaded and uses the same slugs (Registrar::slug_collision()).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Router {

	const VIRTUAL_ID  = -7100;
	const PLACEHOLDER = '<!-- eventful-standalone-view -->';

	/**
	 * The current view request (null when this is not one).
	 *
	 * @var View|null
	 */
	private static $view = null;

	/**
	 * Rendered view HTML (cached per request).
	 *
	 * @var string|null
	 */
	private static $html = null;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrites' ), 4 ); // Before the post type's own archive rules (init 5).
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'pre_get_posts' ), 20 );
		add_filter( 'the_posts', array( __CLASS__, 'the_posts' ), 20, 2 );
		add_filter( 'the_content', array( __CLASS__, 'fill_content' ), PHP_INT_MAX );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'page_link', array( __CLASS__, 'virtual_link' ), 10, 2 );
		add_filter( 'get_edit_post_link', array( __CLASS__, 'no_edit_link' ), 10, 2 );
		add_filter( 'comments_open', array( __CLASS__, 'virtual_closed' ), 10, 2 );
		add_filter( 'pings_open', array( __CLASS__, 'virtual_closed' ), 10, 2 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical_redirect' ) );
		add_filter( 'pre_get_shortlink', array( __CLASS__, 'no_shortlink' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'legacy_redirect' ), 1 );
	}

	/**
	 * The calendar page has no shortlink. WordPress builds one from
	 * get_post( queried object ID ), which is false for the virtual page's
	 * negative ID, and then reads ->post_type of null (BUG-012). The result was
	 * already '' (no shortlink), so the output is unchanged.
	 *
	 * @param false|string $short   Short-circuit value.
	 * @param int          $id      Post ID (0 with the 'query' context).
	 * @param string       $context post|query.
	 * @return false|string
	 */
	public static function no_shortlink( $short, $id, $context ) {
		if ( false === $short && 'query' === $context && self::$view && self::VIRTUAL_ID === (int) get_queried_object_id() ) {
			return '';
		}
		return $short;
	}

	/**
	 * Target of a TEC Pro-only URL (null when the request isn't one).
	 *
	 * @return string|null
	 */
	public static function legacy_target() {
		if ( ! self::active() || '' === (string) get_query_var( 'eventful_legacy' ) ) {
			return null;
		}
		return \ThemeAtelier\EventfulCore\Events::archive_url();
	}

	/**
	 * 301 TEC Pro-only URLs to the calendar.
	 *
	 * @return void
	 */
	public static function legacy_redirect() {
		$to = self::legacy_target();
		if ( null !== $to && wp_safe_redirect( $to, 301 ) ) {
			exit;
		}
	}

	/**
	 * Whether the Standalone front end runs: Standalone selected, and The
	 * Events Calendar does not answer the same URLs (slug collision).
	 *
	 * @return bool
	 */
	public static function active() {
		return Mode::standalone_owns_data() && ! \ThemeAtelier\EventfulCore\Standalone\Registrar::slug_collision();
	}

	/* ── Rewrites ───────────────────────────────────────────────────────── */

	/**
	 * The rewrite table: regex => query string. Generated from three bases
	 * (archive, category, tag) and the view suffixes. More specific first.
	 *
	 * @return array
	 */
	public static function rules() {
		$slug   = preg_quote( (string) Settings::get( 'events_slug', 'events' ), '#' );
		$single = preg_quote( (string) Settings::get( 'single_slug', 'event' ), '#' );
		$type   = Ids::eventful( 'EVENT' );
		$bases  = array(
			array( $slug, "post_type={$type}", 0 ),
			array( "{$slug}/category/(.+?)", Ids::eventful( 'CATEGORY' ) . '=$matches[1]', 1 ),
			array( "{$slug}/tag/([^/]+)", "post_type={$type}&tag=\$matches[1]", 1 ),
		);
		// suffix regex => [ query args, uses a capture ].
		$suffixes = array(
			'list/page/(\d+)'      => array( 'eventDisplay=list&paged=%s', true ),
			'page/(\d+)'           => array( 'eventDisplay=list&paged=%s', true ),
			'list'                 => array( 'eventDisplay=list', false ),
			'month/(\d{4}-\d{2})'  => array( 'eventDisplay=month&eventDate=%s', true ),
			'month'                => array( 'eventDisplay=month', false ),
			'(\d{4}-\d{2})'        => array( 'eventDisplay=month&eventDate=%s', true ),
			'day/(\d{4}-\d{2}-\d{2})' => array( 'eventDisplay=day&eventDate=%s', true ),
			'(\d{4}-\d{2}-\d{2})/ical' => array( 'eventDisplay=day&eventDate=%s&ical=1', true ),
			'(\d{4}-\d{2}-\d{2})'  => array( 'eventDisplay=day&eventDate=%s', true ),
			'today'                => array( 'eventDisplay=day', false ),
			'ical'                 => array( 'ical=1', false ),
			''                     => array( 'eventDisplay=default', false ),
		);
		// Views a plugin registered (View::kinds()), before the generic date patterns.
		$extra = array_diff( View::slugs(), View::VIEWS );
		if ( $extra ) {
			$more = array();
			foreach ( $extra as $view ) {
				if ( 'list' === View::kind_of( $view ) ) {
					$more[ "{$view}/page/(\\d+)" ] = array( "eventDisplay={$view}&paged=%s", true );
				} else {
					$more[ "{$view}/(\\d{4}-\\d{2}-\\d{2})" ] = array( "eventDisplay={$view}&eventDate=%s", true );
				}
				$more[ $view ] = array( "eventDisplay={$view}", false );
			}
			$suffixes = $more + $suffixes;
		}
		// Views and pages that only The Events Calendar Pro has: 301 to the
		// calendar (D-10) instead of a 404.
		$legacy = array_diff( array( 'week', 'photo', 'map', 'summary' ), View::slugs() );
		$rules  = array();
		if ( $legacy ) {
			$rules[ "^{$slug}/(" . implode( '|', $legacy ) . ')(?:/.*)?/?$' ] = 'index.php?eventful_legacy=$matches[1]';
		}
		// The Events Calendar Pro's virtual events calendar (/events/virtual/,
		// /events/month/virtual/, …): Eventful Pro answers these first (D-83).
		$rules[ "^{$slug}/(?!category/|tag/)(?:[^/]+/){0,2}virtual(?:/.*)?/?\$" ] = 'index.php?eventful_legacy=virtual';
		$rules['^(venue|organizer)/([^/]+)/?$'] = 'index.php?eventful_legacy=$matches[1]';
		foreach ( $bases as $base ) {
			list( $prefix, $query, $captures ) = $base;
			foreach ( $suffixes as $suffix => $def ) {
				list( $args, $has_capture ) = $def;
				$n    = $captures + 1;
				$args = $has_capture ? sprintf( $args, '$matches[' . $n . ']' ) : $args;
				$path = '' === $suffix ? $prefix : "{$prefix}/{$suffix}";
				// Featured before or after the view segment (both shapes are used).
				$rules[ "^{$prefix}/featured" . ( '' === $suffix ? '' : "/{$suffix}" ) . '/?$' ] = "index.php?{$query}&{$args}&featured=1";
				if ( '' !== $suffix && ! $has_capture ) {
					$rules[ "^{$path}/featured/?\$" ] = "index.php?{$query}&{$args}&featured=1";
				}
				$rules[ "^{$path}/?\$" ] = "index.php?{$query}&{$args}";
			}
		}
		$rules[ "^{$single}/([^/]+)/ical/?\$" ] = "index.php?post_type={$type}&name=\$matches[1]&ical=1";
		/**
		 * Standalone rewrite rules (regex => query), added at the top. Eventful
		 * Pro replaces the venue/organizer redirect with their pages.
		 *
		 * @param array $rules Rules.
		 */
		return (array) apply_filters( 'eventful_standalone_rewrite_rules', $rules );
	}

	/**
	 * Register the rewrite rules (top priority, before core's generic ones).
	 *
	 * @return void
	 */
	public static function rewrites() {
		if ( ! self::active() ) {
			return;
		}
		$rules = self::rules();
		foreach ( $rules as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
		// The rules changed (a view or Eventful Pro's pages came or went):
		// flush once (Bootstrap::maybe_flush_rewrites, init 99).
		$hash = md5( (string) wp_json_encode( $rules ) );
		if ( get_option( 'eventful_rewrite_rules_hash' ) !== $hash ) {
			update_option( 'eventful_rewrite_rules_hash', $hash, true );
			update_option( 'eventful_rewrite_flush', 1 );
		}
	}

	/**
	 * Public query vars (TEC's names, so existing links resolve).
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		if ( self::active() ) {
			$vars = array_merge( $vars, array( 'eventDisplay', 'eventDate', 'featured', 'ical', 'eventful_legacy' ) );
		}
		return $vars;
	}

	/* ── Main query ─────────────────────────────────────────────────────── */

	/**
	 * Whether a query is a calendar view request (archive, category, event
	 * tag, event search).
	 *
	 * @param \WP_Query $q Query.
	 * @return bool
	 */
	public static function is_view_query( $q ) {
		if ( $q->is_singular() || $q->is_404() && ! $q->get( 'eventDisplay' ) ) {
			return false;
		}
		$types = (array) $q->get( 'post_type' );
		return $q->is_tax( Ids::eventful( 'CATEGORY' ) ) || ( 1 === count( $types ) && Ids::eventful( 'EVENT' ) === reset( $types ) );
	}

	/**
	 * Main-query adjustments: calendar views are served by the virtual page
	 * (the real query is kept cheap); the blog loop optionally includes
	 * events; event feeds list upcoming events in date order.
	 *
	 * @param \WP_Query $q Query.
	 * @return void
	 */
	public static function pre_get_posts( $q ) {
		if ( ! self::active() || is_admin() || ! $q->is_main_query() ) {
			return;
		}
		// A new main query: forget the previous one's view.
		self::$view = null;
		self::$html = null;
		if ( $q->is_home() && Settings::get( 'show_in_main_loop' ) && ! $q->get( 'post_type' ) ) {
			$q->set( 'post_type', array( 'post', Ids::eventful( 'EVENT' ) ) );
			return;
		}
		if ( $q->is_feed() && self::is_view_query( $q ) ) {
			$args = ( new \ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source() )->translate_query_args( array( 'ends_after' => 'now', 'posts_per_page' => (int) get_option( 'posts_per_rss', 10 ) ) );
			foreach ( $args as $k => $v ) {
				$q->set( $k, $v );
			}
			return;
		}
		if ( $q->is_feed() || ! self::is_view_query( $q ) ) {
			return;
		}
		self::$view = View::from_query( $q );
		// The listing is built by View; keep the main query to one row.
		$q->set( 'posts_per_page', 1 );
		$q->set( 'paged', 1 );
		$q->set( 's', '' );
		$q->set( 'no_found_rows', true );
	}

	/**
	 * Replace the main query results with the virtual page.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @param \WP_Query  $q     Query.
	 * @return \WP_Post[]
	 */
	public static function the_posts( $posts, $q ) {
		if ( ! self::$view || ! $q->is_main_query() || is_admin() ) {
			return $posts;
		}
		$view = self::$view;
		if ( $view->ical ) {
			return $posts; // Served by Ical on template_redirect.
		}
		$post = new \WP_Post( (object) array(
			'ID'             => self::VIRTUAL_ID,
			'post_author'    => 0,
			'post_date'      => current_time( 'mysql' ),
			'post_date_gmt'  => current_time( 'mysql', true ),
			'post_title'     => $view->page_title(),
			'post_content'   => self::PLACEHOLDER,
			'post_excerpt'   => '',
			'post_status'    => 'publish',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'post_name'      => (string) Settings::get( 'events_slug', 'events' ),
			'post_type'      => 'page',
			'post_parent'    => 0,
			'menu_order'     => 0,
			'filter'         => 'raw',
			'comment_count'  => 0,
		) );
		wp_cache_set( self::VIRTUAL_ID, $post, 'posts' );

		// Present the request as a page so the theme's page template is used.
		$q->is_page              = true;
		$q->is_singular          = true;
		$q->is_archive           = false;
		$q->is_post_type_archive = false;
		$q->is_tax               = false;
		$q->is_tag               = false;
		$q->is_category          = false;
		$q->is_search            = false;
		$q->is_home              = false;
		$q->is_404               = false;
		$q->found_posts          = 1;
		$q->max_num_pages        = 1;
		$q->post_count           = 1;
		$q->queried_object       = $post;
		$q->queried_object_id    = self::VIRTUAL_ID;
		status_header( 200 );
		return array( $post );
	}

	/**
	 * Put the rendered view where the theme prints the page content.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function fill_content( $content ) {
		if ( ! self::$view || false === strpos( (string) $content, self::PLACEHOLDER ) ) {
			return $content;
		}
		$html = self::view_html();
		return (string) preg_replace( '#(?:<p>\s*)?' . preg_quote( self::PLACEHOLDER, '#' ) . '(?:\s*</p>)?#', str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $html ), (string) $content, 1 );
	}

	/**
	 * The current view, if any.
	 *
	 * @return View|null
	 */
	public static function view() {
		return self::$view;
	}

	/**
	 * Use a view built elsewhere (tests, shortcodes).
	 *
	 * @param View|null $view View.
	 * @return void
	 */
	public static function set_view( $view ) {
		self::$view = $view;
		self::$html = null;
	}

	/**
	 * The view's HTML: Replace Layout (via the pre filter) or the template.
	 *
	 * @return string
	 */
	public static function view_html() {
		if ( null !== self::$html ) {
			return self::$html;
		}
		$view = self::$view;
		if ( ! $view ) {
			return '';
		}
		/**
		 * Short-circuit a calendar view's HTML (Replace Layout uses this, as it
		 * uses The Events Calendar's pre_get_view_html filter in TEC mode).
		 *
		 * @param string|null  $html    Null to render normally.
		 * @param string       $slug    list|month|day.
		 * @param View_Context $context Request context (keyword, category, tag…).
		 */
		$pre = apply_filters( 'eventful_standalone_pre_view_html', null, $view->slug, new View_Context( $view ) );
		if ( null !== $pre ) {
			self::$html = (string) $pre;
			return self::$html;
		}
		self::$html = Template::render( 'view', array( 'view' => $view ) );
		return self::$html;
	}

	/* ── Virtual page details ───────────────────────────────────────────── */

	/**
	 * Body classes.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::$view ) {
			$classes[] = 'eventful-events-page';
			$classes[] = 'post-type-archive-' . Ids::eventful( 'EVENT' );
			$classes[] = 'eventful-view-' . self::$view->slug;
			$classes   = array_values( array_diff( $classes, array( 'page-id-' . self::VIRTUAL_ID ) ) );
		}
		return $classes;
	}

	/**
	 * The virtual page links to the current view.
	 *
	 * @param string $link URL.
	 * @param int    $id   Post ID.
	 * @return string
	 */
	public static function virtual_link( $link, $id ) {
		return self::VIRTUAL_ID === (int) $id && self::$view ? self::$view->url() : $link;
	}

	/**
	 * No edit link for the virtual page.
	 *
	 * @param string $link URL.
	 * @param int    $id   Post ID.
	 * @return string
	 */
	public static function no_edit_link( $link, $id ) {
		return self::VIRTUAL_ID === (int) $id ? '' : $link;
	}

	/**
	 * Comments/pings closed on the virtual page.
	 *
	 * @param bool $open Open.
	 * @param int  $id   Post ID.
	 * @return bool
	 */
	public static function virtual_closed( $open, $id ) {
		return self::VIRTUAL_ID === (int) $id ? false : $open;
	}

	/**
	 * Don't let canonical redirects rewrite view URLs (e.g. /events/2026-11/).
	 *
	 * @param string $url Redirect target.
	 * @return string|false
	 */
	public static function no_canonical_redirect( $url ) {
		return self::$view ? false : $url;
	}
}
