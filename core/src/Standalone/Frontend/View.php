<?php
/**
 * One calendar view request (list, past list, month, day) and everything
 * its template needs: the events, the month grid, titles and URLs.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class View {

	/** The built-in views (Free). */
	const VIEWS = array( 'list', 'month', 'day' );

	/**
	 * How a view queries and navigates: list (upcoming, paged), month (a
	 * month grid), day (one day), week (seven days).
	 */
	const KINDS = array( 'list', 'month', 'day', 'week' );

	/** Words a view slug cannot be (they are URL segments already). */
	const RESERVED = array( 'past', 'default', 'today', 'page', 'featured', 'ical', 'category', 'tag', 'feed' );

	/** @var string View slug (list, month, day, or one a plugin registered). */
	public $slug = 'list';
	/**
	 * A venue or organizer whose events are listed (its page, Eventful Pro).
	 *
	 * @var \WP_Post|null
	 */
	public $linked = null;
	/** @var bool Past events (list only). */
	public $past = false;
	/** @var string Y-m-d (day), Y-m (month), or '' */
	public $date = '';
	/** @var bool */
	public $featured = false;
	/** @var \WP_Term|null */
	public $category = null;
	/** @var \WP_Term|null */
	public $tag = null;
	/** @var string */
	public $keyword = '';
	/** @var string "From" date (list) from the events bar. */
	public $bar_date = '';
	/** @var int */
	public $page = 1;
	/** @var bool */
	public $ical = false;

	/** @var \WP_Query|null */
	private $query = null;
	/** @var \WP_Post[]|null Latest past events shown when nothing is upcoming. */
	private $fallback = null;
	/** @var array|null */
	private $grid = null;

	/**
	 * Every view: slug => kind, built-ins first. Eventful Pro registers its
	 * views (photo, week, map, summary) with `eventful_standalone_views`.
	 *
	 * @return array<string,string>
	 */
	public static function kinds() {
		$views = array( 'list' => 'list', 'month' => 'month', 'day' => 'day' );
		/**
		 * More calendar views: slug => kind (list|month|day|week). The view's
		 * template is its slug (see `eventful_standalone_template`).
		 *
		 * @param array $more Views to add.
		 */
		foreach ( (array) apply_filters( 'eventful_standalone_views', array() ) as $slug => $kind ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && ! isset( $views[ $slug ] ) && ! in_array( $slug, self::RESERVED, true ) && in_array( $kind, self::KINDS, true ) ) {
				$views[ $slug ] = $kind;
			}
		}
		return $views;
	}

	/**
	 * Every view slug, in order.
	 *
	 * @return string[]
	 */
	public static function slugs() {
		return array_keys( self::kinds() );
	}

	/**
	 * A view's kind.
	 *
	 * @param string $slug View.
	 * @return string
	 */
	public static function kind_of( $slug ) {
		$k = self::kinds();
		return isset( $k[ $slug ] ) ? $k[ $slug ] : 'list';
	}

	/**
	 * This view's kind.
	 *
	 * @return string
	 */
	public function kind() {
		return self::kind_of( $this->slug );
	}

	/**
	 * A view's name for people ("List", "Month", …).
	 *
	 * @param string $slug View.
	 * @return string
	 */
	public static function label( $slug ) {
		$labels = array(
			'list'  => __( 'List', 'eventful' ),
			'month' => __( 'Month', 'eventful' ),
			'day'   => __( 'Day', 'eventful' ),
		);
		$label  = isset( $labels[ $slug ] ) ? $labels[ $slug ] : ucfirst( (string) $slug );
		/**
		 * A view's name.
		 *
		 * @param string $label Name.
		 * @param string $slug  View.
		 */
		return (string) apply_filters( 'eventful_standalone_view_label', $label, $slug );
	}

	/**
	 * Build from the main query (after parse_query).
	 *
	 * @param \WP_Query $q Main query.
	 * @return self
	 */
	public static function from_query( $q ) {
		$v       = new self();
		$display = (string) $q->get( 'eventDisplay' );
		$enabled = self::enabled_views();
		if ( 'past' === $display ) {
			$v->slug = 'list';
			$v->past = true;
		} elseif ( in_array( $display, self::slugs(), true ) && in_array( $display, $enabled, true ) ) {
			$v->slug = $display;
		} else {
			$v->slug = self::default_view();
		}
		$date = (string) $q->get( 'eventDate' );
		$kind = $v->kind();
		if ( 'month' === $kind && preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
			$v->date = $date;
		} elseif ( in_array( $kind, array( 'day', 'week' ), true ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$v->date = $date;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only view parameters.
		$bar_date = isset( $_GET['tribe-bar-date'] ) ? sanitize_text_field( wp_unslash( $_GET['tribe-bar-date'] ) ) : '';
		if ( '' !== $bar_date ) {
			if ( 'month' === $kind && preg_match( '/^(\d{4}-\d{2})/', $bar_date, $m ) ) {
				$v->date = $m[1];
			} elseif ( in_array( $kind, array( 'day', 'week' ), true ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $bar_date ) ) {
				$v->date = $bar_date;
			} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $bar_date ) ) {
				$v->bar_date = $bar_date;
			}
		}
		if ( 'past' === ( isset( $_GET['eventDisplay'] ) ? sanitize_key( wp_unslash( $_GET['eventDisplay'] ) ) : '' ) ) {
			$v->slug = 'list';
			$v->past = true;
		}
		$keyword = isset( $_GET['tribe-bar-search'] ) ? wp_unslash( $_GET['tribe-bar-search'] ) : (string) $q->get( 's' );
		// phpcs:enable
		$v->keyword  = trim( sanitize_text_field( (string) $keyword ) );
		$v->featured = (bool) $q->get( 'featured' );
		$v->page     = max( 1, (int) $q->get( 'paged' ) );
		$v->ical     = (bool) $q->get( 'ical' );
		$cat         = (string) $q->get( Ids::eventful( 'CATEGORY' ) );
		if ( '' !== $cat ) {
			$parts       = explode( '/', trim( $cat, '/' ) );
			$term        = get_term_by( 'slug', end( $parts ), Ids::eventful( 'CATEGORY' ) );
			$v->category = $term instanceof \WP_Term ? $term : null;
		}
		$tag = (string) $q->get( 'tag' );
		if ( '' !== $tag ) {
			$term   = get_term_by( 'slug', $tag, Ids::eventful( 'TAG' ) );
			$v->tag = $term instanceof \WP_Term ? $term : null;
		}
		return $v;
	}

	/**
	 * Enabled views (from settings, in canonical order).
	 *
	 * @return string[]
	 */
	public static function enabled_views() {
		$on = (array) Settings::get( 'enabled_views', self::VIEWS );
		$on = array_values( array_intersect( self::slugs(), $on ) );
		return $on ? $on : array( 'list' );
	}

	/**
	 * Default view (must be enabled).
	 *
	 * @return string
	 */
	public static function default_view() {
		$d  = (string) Settings::get( 'default_view', 'list' );
		$on = self::enabled_views();
		return in_array( $d, $on, true ) ? $d : $on[0];
	}

	/* ── Time helpers ───────────────────────────────────────────────────── */

	/**
	 * Site "now" (local, Y-m-d H:i:s).
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql' );
	}

	/**
	 * Today (Y-m-d).
	 *
	 * @return string
	 */
	public static function today() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * Day boundaries with the end-of-day cutoff applied.
	 *
	 * @param string $day Y-m-d.
	 * @return string[] [ start, end ] (Y-m-d H:i:s).
	 */
	public static function day_bounds( $day ) {
		$cut   = (string) Settings::get( 'multiday_cutoff', '00:00' );
		$start = $day . ' ' . $cut . ':00';
		$end   = gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC +1 day' ) - 1 );
		return array( $start, $end );
	}

	/**
	 * Local start/end of an event.
	 *
	 * @param int $id Event.
	 * @return string[] [ start, end ].
	 */
	public static function times( $id ) {
		return array( (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ), (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true ) );
	}

	/* ── Queries ────────────────────────────────────────────────────────── */

	/**
	 * Shared query args for this request (terms, keyword, featured).
	 *
	 * @param array $extra Extra args.
	 * @return array WP_Query args.
	 */
	private function args( array $extra ) {
		$args = array( 'post_status' => 'publish' );
		$tax  = array();
		if ( $this->category ) {
			$tax[] = array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'term_id', 'terms' => $this->category->term_id, 'include_children' => true );
		}
		if ( $this->tag ) {
			$tax[] = array( 'taxonomy' => Ids::eventful( 'TAG' ), 'field' => 'term_id', 'terms' => $this->tag->term_id );
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- calendar filter.
		}
		if ( '' !== $this->keyword ) {
			$args['s'] = $this->keyword;
		}
		if ( $this->featured ) {
			$args['featured'] = true;
		}
		if ( $this->linked ) {
			$key                = Ids::eventful( 'VENUE' ) === $this->linked->post_type ? 'META_VENUE_ID' : 'META_ORGANIZER_ID';
			$args['meta_query'] = array( array( 'key' => Ids::eventful( $key ), 'value' => (string) $this->linked->ID ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- events of a venue/organizer.
		}
		$args = array_merge( $args, $extra );
		/**
		 * Filter a Standalone calendar view's event query.
		 *
		 * @param array $args WP_Query args (TEC-style date args allowed).
		 * @param View  $view The view.
		 */
		$args = apply_filters( 'eventful_standalone_view_query_args', $args, $this );
		return ( new Standalone_Event_Source() )->translate_query_args( $args );
	}

	/**
	 * Events for the list or day view.
	 *
	 * @return \WP_Post[]
	 */
	public function events() {
		return $this->query()->posts;
	}

	/**
	 * The list/day query.
	 *
	 * @return \WP_Query
	 */
	public function query() {
		if ( $this->query ) {
			return $this->query;
		}
		$kind = $this->kind();
		if ( 'day' === $kind ) {
			list( $s, $e ) = self::day_bounds( $this->day() );
			$args          = $this->args( array( 'ends_after' => $s, 'starts_before' => $e, 'posts_per_page' => -1, 'no_found_rows' => true ) );
		} elseif ( 'week' === $kind ) {
			$days          = $this->week_days();
			list( $s )     = self::day_bounds( reset( $days ) );
			list( , $e )   = self::day_bounds( end( $days ) );
			$args          = $this->args( array( 'ends_after' => $s, 'starts_before' => $e, 'posts_per_page' => -1, 'no_found_rows' => true ) );
		} elseif ( $this->past ) {
			$args = $this->args( array( 'ends_before' => self::now(), 'order' => 'DESC', 'posts_per_page' => (int) Settings::get( 'events_per_page' ), 'paged' => $this->page ) );
		} else {
			$from = '' !== $this->bar_date ? $this->bar_date . ' 00:00:00' : 'now';
			$args = $this->args( array( 'ends_after' => $from, 'posts_per_page' => (int) Settings::get( 'events_per_page' ), 'paged' => $this->page ) );
		}
		if ( in_array( $kind, array( 'day', 'week' ), true ) ) {
			$args['orderby'] = array( 'menu_order' => 'ASC', 'meta_value' => 'ASC', 'ID' => 'ASC' );
		}
		$this->query = new \WP_Query( $args );
		return $this->query;
	}

	/**
	 * Number of list pages.
	 *
	 * @return int
	 */
	public function max_pages() {
		return 'list' === $this->kind() ? max( 1, (int) $this->query()->max_num_pages ) : 1;
	}

	/**
	 * Latest past events when an unfiltered upcoming list is empty (as The
	 * Events Calendar shows them).
	 *
	 * @return \WP_Post[]
	 */
	public function latest_past() {
		if ( null !== $this->fallback ) {
			return $this->fallback;
		}
		$this->fallback = array();
		if ( 'list' === $this->kind() && ! $this->linked && ! $this->past && 1 === $this->page && ! $this->events() && '' === $this->keyword && '' === $this->bar_date ) {
			$this->fallback = ( new \WP_Query( $this->args( array( 'ends_before' => self::now(), 'order' => 'DESC', 'posts_per_page' => 3, 'no_found_rows' => true ) ) ) )->posts;
		}
		return $this->fallback;
	}

	/**
	 * Whether past events exist for this filter (for the "Previous" link).
	 *
	 * @return bool
	 */
	public function has_past() {
		$q = new \WP_Query( $this->args( array( 'ends_before' => self::now(), 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ) ) );
		return (bool) $q->posts;
	}

	/**
	 * The day shown by the day view.
	 *
	 * @return string Y-m-d.
	 */
	public function day() {
		return in_array( $this->kind(), array( 'day', 'week' ), true ) && '' !== $this->date ? $this->date : self::today();
	}

	/**
	 * The seven days of the week view: the week (from the site's first day
	 * of the week) that holds day().
	 *
	 * @return string[] Y-m-d.
	 */
	public function week_days() {
		$day  = new \DateTimeImmutable( $this->day(), new \DateTimeZone( 'UTC' ) );
		$lead = ( (int) $day->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7;
		$from = $day->modify( "-{$lead} days" );
		$out  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$out[] = $from->modify( "+{$i} days" )->format( 'Y-m-d' );
		}
		return $out;
	}

	/**
	 * The month shown by the month view.
	 *
	 * @return string Y-m.
	 */
	public function month() {
		return 'month' === $this->kind() && '' !== $this->date ? $this->date : current_time( 'Y-m' );
	}

	/**
	 * Month grid: weeks of days, each with its events (sorted: sticky, then
	 * multi-day, all-day, timed; then by start time).
	 *
	 * @return array[] weeks → days → [ date, in_month, today, events[], more ].
	 */
	public function grid() {
		if ( null !== $this->grid ) {
			return $this->grid;
		}
		$first = new \DateTimeImmutable( $this->month() . '-01', new \DateTimeZone( 'UTC' ) );
		$sow   = (int) get_option( 'start_of_week', 1 );
		$lead  = ( (int) $first->format( 'w' ) - $sow + 7 ) % 7;
		$start = $first->modify( "-{$lead} days" );
		$last  = $first->modify( 'last day of this month' );
		$trail = ( $sow + 6 - (int) $last->format( 'w' ) + 7 ) % 7;
		$end   = $last->modify( "+{$trail} days" );

		list( $range_start ) = self::day_bounds( $start->format( 'Y-m-d' ) );
		list( , $range_end ) = self::day_bounds( $end->format( 'Y-m-d' ) );
		$posts = ( new \WP_Query( $this->args( array( 'ends_after' => $range_start, 'starts_before' => $range_end, 'posts_per_page' => -1, 'no_found_rows' => true ) ) ) )->posts;
		$rows  = array();
		foreach ( $posts as $p ) {
			list( $s, $e ) = self::times( $p->ID );
			// Rank: multi-day first, then all-day, then timed events.
			$rank   = Events::is_multiday( $p->ID ) ? 0 : ( Event_Writer::truthy( get_post_meta( $p->ID, Ids::eventful( 'META_ALL_DAY' ), true ) ) ? 1 : 2 );
			$rows[] = array( 'post' => $p, 'start' => $s, 'end' => $e, 'rank' => $rank );
		}
		usort( $rows, static function ( $a, $b ) {
			return array( (int) $a['post']->menu_order, $a['rank'], $a['start'], $a['post']->ID ) <=> array( (int) $b['post']->menu_order, $b['rank'], $b['start'], $b['post']->ID );
		} );

		$limit = max( 1, (int) Settings::get( 'month_events_per_day', 3 ) );
		$today = self::today();
		$weeks = array();
		$i     = 0;
		for ( $day = $start; $day <= $end; $day = $day->modify( '+1 day' ), $i++ ) {
			$ymd           = $day->format( 'Y-m-d' );
			list( $s, $e ) = self::day_bounds( $ymd );
			$events        = array();
			foreach ( $rows as $r ) {
				if ( $r['start'] <= $e && $r['end'] >= $s ) {
					$events[] = $r['post'];
				}
			}
			$weeks[ intdiv( $i, 7 ) ][] = array(
				'date'     => $ymd,
				'in_month' => $day->format( 'Y-m' ) === $this->month(),
				'today'    => $ymd === $today,
				'past'     => $ymd < $today,
				'events'   => array_slice( $events, 0, $limit ),
				'more'     => max( 0, count( $events ) - $limit ),
			);
		}
		$this->grid = array_values( $weeks );
		return $this->grid;
	}

	/* ── Titles ─────────────────────────────────────────────────────────── */

	/**
	 * The virtual page title (what the theme prints as the page heading).
	 *
	 * @return string
	 */
	public function page_title() {
		if ( $this->linked ) {
			$title = get_the_title( $this->linked );
		} elseif ( $this->category ) {
			$title = $this->category->name;
		} elseif ( $this->tag ) {
			/* translators: %s: tag name */
			$title = sprintf( __( 'Events tagged "%s"', 'eventful' ), $this->tag->name );
		} else {
			$title = __( 'Events', 'eventful' );
		}
		/**
		 * The calendar page's title (Eventful Pro: "Virtual Events").
		 *
		 * @param string $title Title.
		 * @param View   $view  The view.
		 */
		return (string) apply_filters( 'eventful_standalone_view_page_title', $title, $this );
	}

	/**
	 * The view header ("Upcoming Events", "November 2026", …).
	 *
	 * @return string
	 */
	public function heading() {
		switch ( $this->kind() ) {
			case 'month':
				return date_i18n( (string) Settings::get( 'month_year', 'F Y' ), strtotime( $this->month() . '-01 UTC' ) );
			case 'day':
				return date_i18n( (string) Settings::get( 'date_with_year', 'F j, Y' ), strtotime( $this->day() . ' UTC' ) );
			case 'week':
				$days  = $this->week_days();
				$first = strtotime( reset( $days ) . ' UTC' );
				$last  = strtotime( end( $days ) . ' UTC' );
				$fmt   = gmdate( 'Y', $first ) === gmdate( 'Y', $last ) ? (string) Settings::get( 'date_without_year', 'F j' ) : (string) Settings::get( 'date_with_year', 'F j, Y' );
				/* translators: 1: first day of the week, 2: last day. */
				return sprintf( __( '%1$s – %2$s', 'eventful' ), date_i18n( $fmt, $first ), date_i18n( (string) Settings::get( 'date_with_year', 'F j, Y' ), $last ) );
		}
		if ( '' !== $this->keyword ) {
			/* translators: %s: search keyword */
			return sprintf( __( 'Search results for "%s"', 'eventful' ), $this->keyword );
		}
		if ( $this->past ) {
			return __( 'Past Events', 'eventful' );
		}
		if ( '' !== $this->bar_date ) {
			/* translators: %s: date */
			return sprintf( __( 'Events from %s', 'eventful' ), date_i18n( (string) Settings::get( 'date_with_year', 'F j, Y' ), strtotime( $this->bar_date . ' UTC' ) ) );
		}
		return $this->featured ? __( 'Featured Events', 'eventful' ) : __( 'Upcoming Events', 'eventful' );
	}

	/* ── URLs ───────────────────────────────────────────────────────────── */

	/**
	 * Base URL of this request (archive, category or tag), no view segment.
	 *
	 * @return string
	 */
	public function base_url() {
		if ( $this->linked ) {
			return (string) get_permalink( $this->linked );
		}
		$slug = (string) Settings::get( 'events_slug', 'events' );
		if ( ! get_option( 'permalink_structure' ) ) {
			$args = array( 'post_type' => Ids::eventful( 'EVENT' ) );
			if ( $this->category ) {
				$args = array( Ids::eventful( 'CATEGORY' ) => $this->category->slug );
			} elseif ( $this->tag ) {
				$args['tag'] = $this->tag->slug;
			}
			return add_query_arg( $args, home_url( '/' ) );
		}
		$path = $slug . '/';
		if ( $this->category ) {
			$path .= 'category/' . self::term_path( $this->category ) . '/';
		} elseif ( $this->tag ) {
			$path .= 'tag/' . $this->tag->slug . '/';
		}
		return home_url( user_trailingslashit( $path ) );
	}

	/**
	 * Hierarchical category path (parent/child).
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	private static function term_path( $term ) {
		$slugs = array( $term->slug );
		foreach ( get_ancestors( $term->term_id, Ids::eventful( 'CATEGORY' ), 'taxonomy' ) as $id ) {
			$t = get_term( $id, Ids::eventful( 'CATEGORY' ) );
			if ( $t instanceof \WP_Term ) {
				array_unshift( $slugs, $t->slug );
			}
		}
		return implode( '/', $slugs );
	}

	/**
	 * URL for a view of this request.
	 *
	 * @param array $o Overrides: view, date, page, past, keep (keep keyword/bar date), featured.
	 * @return string
	 */
	public function url( array $o = array() ) {
		$o = array_merge(
			array(
				'view'     => $this->slug,
				'date'     => $this->date,
				'page'     => $this->page,
				'past'     => $this->past,
				'keep'     => true,
				'featured' => $this->featured,
			),
			$o
		);
		$base   = $this->base_url();
		$pretty = (bool) get_option( 'permalink_structure' );
		$seg    = array();
		$args   = array();
		$kind   = self::kind_of( $o['view'] );
		$list   = 'list' === $kind;
		if ( $this->linked ) {
			// A venue/organizer page: its own address, the page as a query arg.
			$query = array();
			if ( $o['page'] > 1 ) {
				$query['event-page'] = (int) $o['page'];
			}
			if ( $o['past'] ) {
				$query['eventDisplay'] = 'past';
			}
			return $query ? add_query_arg( $query, $base ) : $base;
		}
		if ( 'month' === $o['view'] ) {
			$seg[] = '' !== $o['date'] ? 'month/' . $o['date'] : 'month';
		} elseif ( 'day' === $o['view'] ) {
			$seg[] = '' !== $o['date'] ? $o['date'] : 'today';
		} elseif ( ! $list ) {
			$seg[] = $o['view'] . ( '' !== $o['date'] ? '/' . $o['date'] : '' );
		} else {
			$seg[] = $o['view'];
			if ( $o['page'] > 1 ) {
				$seg[] = 'page/' . (int) $o['page'];
			}
		}
		if ( $o['featured'] ) {
			$seg[] = 'featured';
		}
		if ( ! $pretty ) {
			$args['eventDisplay'] = $o['view'];
			if ( '' !== $o['date'] && ! $list ) {
				$args['eventDate'] = $o['date'];
			}
			if ( $list && $o['page'] > 1 ) {
				$args['paged'] = (int) $o['page'];
			}
			if ( $o['featured'] ) {
				$args['featured'] = 1;
			}
			$url = add_query_arg( $args, $base );
		} else {
			$url = trailingslashit( $base ) . user_trailingslashit( implode( '/', $seg ) );
		}
		$query = array();
		if ( $list && $o['past'] ) {
			$query['eventDisplay'] = 'past';
		}
		if ( $o['keep'] && '' !== $this->keyword ) {
			$query['tribe-bar-search'] = rawurlencode( $this->keyword );
		}
		if ( $o['keep'] && $list && '' !== $this->bar_date ) {
			$query['tribe-bar-date'] = $this->bar_date;
		}
		if ( $o['keep'] ) {
			/**
			 * Search parameters a view's links keep (Eventful Pro: the location
			 * search).
			 *
			 * @param array $query Query arguments.
			 * @param View  $view  The view.
			 */
			$query = (array) apply_filters( 'eventful_standalone_view_url_query', $query, $this );
		}
		return $query ? add_query_arg( $query, $url ) : $url;
	}

	/**
	 * Previous / next links for this view: [ 'prev' => [url,label]|null, 'next' => … ].
	 *
	 * @return array
	 */
	public function nav() {
		$nav = array( 'prev' => null, 'next' => null );
		switch ( $this->kind() ) {
			case 'month':
				$m           = strtotime( $this->month() . '-01 UTC' );
				$prev        = gmdate( 'Y-m', strtotime( '-1 month', $m ) );
				$next        = gmdate( 'Y-m', strtotime( '+1 month', $m ) );
				$nav['prev'] = array( $this->url( array( 'date' => $prev ) ), date_i18n( 'F', strtotime( $prev . '-01 UTC' ) ) );
				$nav['next'] = array( $this->url( array( 'date' => $next ) ), date_i18n( 'F', strtotime( $next . '-01 UTC' ) ) );
				break;
			case 'day':
				$d           = strtotime( $this->day() . ' UTC' );
				$nav['prev'] = array( $this->url( array( 'date' => gmdate( 'Y-m-d', $d - DAY_IN_SECONDS ) ) ), __( 'Previous Day', 'eventful' ) );
				$nav['next'] = array( $this->url( array( 'date' => gmdate( 'Y-m-d', $d + DAY_IN_SECONDS ) ) ), __( 'Next Day', 'eventful' ) );
				break;
			case 'week':
				$d           = strtotime( $this->day() . ' UTC' );
				$nav['prev'] = array( $this->url( array( 'date' => gmdate( 'Y-m-d', $d - 7 * DAY_IN_SECONDS ) ) ), __( 'Previous Week', 'eventful' ) );
				$nav['next'] = array( $this->url( array( 'date' => gmdate( 'Y-m-d', $d + 7 * DAY_IN_SECONDS ) ) ), __( 'Next Week', 'eventful' ) );
				break;
			default:
				$max = $this->max_pages();
				if ( $this->past ) {
					if ( $this->page < $max ) {
						$nav['prev'] = array( $this->url( array( 'page' => $this->page + 1 ) ), __( 'Previous Events', 'eventful' ) );
					}
					$nav['next'] = array( $this->page > 1 ? $this->url( array( 'page' => $this->page - 1 ) ) : $this->url( array( 'past' => false, 'page' => 1 ) ), __( 'Next Events', 'eventful' ) );
				} else {
					if ( $this->page > 1 ) {
						$nav['prev'] = array( $this->url( array( 'page' => $this->page - 1 ) ), __( 'Previous Events', 'eventful' ) );
					} elseif ( '' === $this->bar_date && $this->has_past() ) {
						$nav['prev'] = array( $this->url( array( 'past' => true, 'page' => 1 ) ), __( 'Previous Events', 'eventful' ) );
					}
					if ( $this->page < $max ) {
						$nav['next'] = array( $this->url( array( 'page' => $this->page + 1 ) ), __( 'Next Events', 'eventful' ) );
					}
				}
		}
		return $nav;
	}

	/**
	 * "Today" URL for this view.
	 *
	 * @return string
	 */
	public function today_url() {
		return $this->url( array( 'date' => '', 'page' => 1, 'past' => false, 'keep' => true ) );
	}

	/**
	 * iCal export URL for what this view shows.
	 *
	 * @return string
	 */
	public function ical_url() {
		/**
		 * The view's iCal export URL (without the search; Eventful Pro keeps the
		 * virtual events calendar's `virtual=1`).
		 *
		 * @param string $url  URL.
		 * @param View   $view The view.
		 */
		return (string) apply_filters( 'eventful_standalone_view_ical_url', add_query_arg( 'ical', 1, $this->url( array( 'keep' => false ) ) ), $this );
	}
}
