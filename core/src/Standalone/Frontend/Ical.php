<?php
/**
 * iCalendar (RFC 5545) export for Standalone: single events
 * (/event/{slug}/ical/ or ?ical=1) and calendar views (?ical=1 or
 * /events/ical/ on list, month, day, category, tag, featured, search).
 *
 * Timed events are written in UTC (no VTIMEZONE blocks needed); all-day
 * events as DATE values with an exclusive DTEND, as the standard defines.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ical {

	/** Maximum events in a list feed (a month or day feed has its own range). */
	const LIST_LIMIT = 30;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 5 );
	}

	/**
	 * Whether this request asks for iCal.
	 *
	 * @return bool
	 */
	public static function requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only feed.
		return (bool) get_query_var( 'ical' ) || ! empty( $_GET['ical'] );
	}

	/**
	 * Serve the feed and stop.
	 *
	 * @return void
	 */
	public static function maybe_serve() {
		if ( ! Router::active() || ! self::requested() ) {
			return;
		}
		$events = self::events_for_request();
		if ( null === $events ) {
			return;
		}
		$name = is_singular( Ids::eventful( 'EVENT' ) ) ? get_post_field( 'post_name', get_queried_object_id() ) : 'events';
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=' . get_option( 'blog_charset' ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( sanitize_title( get_bloginfo( 'name' ) ) . '-' . $name ) . '.ics"' );
		echo self::build( $events ); // phpcs:ignore WordPress.Security.EscapeOutput -- text/calendar, escaped per RFC 5545.
		exit;
	}

	/**
	 * Events for the current request (null when it is not an event request).
	 *
	 * @return \WP_Post[]|null
	 */
	public static function events_for_request() {
		if ( is_singular( Ids::eventful( 'EVENT' ) ) ) {
			$post = get_queried_object();
			return $post instanceof \WP_Post && 'publish' === $post->post_status ? array( $post ) : array();
		}
		$view = Router::view();
		if ( ! $view ) {
			return null;
		}
		return self::events_for_view( $view );
	}

	/**
	 * Events a view exports: the month's or day's events, or the upcoming
	 * (or past) list up to LIST_LIMIT.
	 *
	 * @param View $view View.
	 * @return \WP_Post[]
	 */
	public static function events_for_view( View $view ) {
		if ( 'month' === $view->slug ) {
			// The whole month (the grid trims days to the "per day" limit; the feed does not).
			$month_start = $view->month() . '-01 00:00:00';
			$month_end   = gmdate( 'Y-m-t 23:59:59', strtotime( $view->month() . '-01 UTC' ) );
			$q           = new \WP_Query(
				( new \ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source() )->translate_query_args(
					self::view_filters( $view, array( 'ends_after' => $month_start, 'starts_before' => $month_end, 'posts_per_page' => -1, 'no_found_rows' => true, 'post_status' => 'publish' ) )
				)
			);
			return $q->posts;
		}
		if ( 'day' === $view->slug ) {
			return $view->events();
		}
		$q = new \WP_Query(
			( new \ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source() )->translate_query_args(
				self::view_filters(
					$view,
					$view->past
						? array( 'ends_before' => View::now(), 'order' => 'DESC', 'posts_per_page' => self::LIST_LIMIT, 'no_found_rows' => true, 'post_status' => 'publish' )
						: array( 'ends_after' => '' !== $view->bar_date ? $view->bar_date . ' 00:00:00' : 'now', 'posts_per_page' => self::LIST_LIMIT, 'no_found_rows' => true, 'post_status' => 'publish' )
				)
			)
		);
		return $q->posts;
	}

	/**
	 * The view's filters (terms, keyword, featured, and what plugins add)
	 * merged into query args.
	 *
	 * @param View  $view View.
	 * @param array $args Args.
	 * @return array
	 */
	private static function view_filters( View $view, array $args ) {
		$tax = array();
		if ( $view->category ) {
			$tax[] = array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'term_id', 'terms' => $view->category->term_id, 'include_children' => true );
		}
		if ( $view->tag ) {
			$tax[] = array( 'taxonomy' => Ids::eventful( 'TAG' ), 'field' => 'term_id', 'terms' => $view->tag->term_id );
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- feed filter.
		}
		if ( '' !== $view->keyword ) {
			$args['s'] = $view->keyword;
		}
		if ( $view->featured ) {
			$args['featured'] = true;
		}
		/** This filter is documented in core/src/Standalone/Frontend/View.php (the export lists what the view shows: Eventful Pro's location search, virtual events). */
		return (array) apply_filters( 'eventful_standalone_view_query_args', $args, $view );
	}

	/**
	 * Build a VCALENDAR document.
	 *
	 * @param \WP_Post[] $events Events.
	 * @return string CRLF-separated, folded lines.
	 */
	public static function build( array $events ) {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//' . self::text( $name ) . '//Eventful//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::text( $name ),
			'X-ORIGINAL-URL:' . home_url( '/' ),
			'X-WR-CALDESC:' . self::text( sprintf( /* translators: %s: site name */ __( 'Events for %s', 'eventful' ), $name ) ),
		);
		foreach ( $events as $e ) {
			$lines = array_merge( $lines, self::vevent( $e, $host ) );
		}
		$lines[] = 'END:VCALENDAR';
		/**
		 * Filter the iCal lines before folding.
		 *
		 * @param string[]   $lines  Unfolded content lines.
		 * @param \WP_Post[] $events Events.
		 */
		$lines = (array) apply_filters( 'eventful_standalone_ical_lines', $lines, $events );
		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * One VEVENT.
	 *
	 * @param \WP_Post $e    Event.
	 * @param string   $host Site host (UID domain).
	 * @return string[]
	 */
	private static function vevent( $e, $host ) {
		$id      = $e->ID;
		$all_day = Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) );
		$tz      = Event_Writer::timezone( (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true ) );
		$start   = new \DateTimeImmutable( (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ), $tz );
		$end     = new \DateTimeImmutable( (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true ), $tz );
		$utc     = new \DateTimeZone( 'UTC' );
		$out     = array(
			'BEGIN:VEVENT',
			'UID:' . $id . '-' . $start->getTimestamp() . '-' . $end->getTimestamp() . '@' . $host,
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'CREATED:' . gmdate( 'Ymd\THis\Z', (int) strtotime( $e->post_date_gmt . ' UTC' ) ),
			'LAST-MODIFIED:' . gmdate( 'Ymd\THis\Z', (int) strtotime( $e->post_modified_gmt . ' UTC' ) ),
		);
		if ( $all_day ) {
			$out[] = 'DTSTART;VALUE=DATE:' . $start->format( 'Ymd' );
			$out[] = 'DTEND;VALUE=DATE:' . $end->modify( '+1 day' )->format( 'Ymd' );
		} else {
			$out[] = 'DTSTART:' . $start->setTimezone( $utc )->format( 'Ymd\THis\Z' );
			$out[] = 'DTEND:' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		}
		$out[] = 'SUMMARY:' . self::text( self::plain( get_the_title( $e ) ) );
		// A password-protected event's content stays private: the feed has no
		// password cookie, so the description is left out (the title, dates and
		// place are public, as on the event page).
		$desc  = '' === (string) $e->post_password ? trim( wp_strip_all_tags( strip_shortcodes( (string) $e->post_content ) ) ) : '';
		if ( '' !== $desc ) {
			$out[] = 'DESCRIPTION:' . self::text( html_entity_decode( $desc, ENT_QUOTES, 'UTF-8' ) );
		}
		$out[] = 'URL:' . get_permalink( $e );
		$venue = (int) get_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), true );
		if ( $venue ) {
			$parts = array_filter( array(
				self::plain( get_the_title( $venue ) ),
				(string) get_post_meta( $venue, Ids::eventful( 'VENUE_ADDRESS' ), true ),
				(string) get_post_meta( $venue, Ids::eventful( 'VENUE_CITY' ), true ),
				(string) get_post_meta( $venue, Ids::eventful( 'VENUE_STATE_PROVINCE' ), true ),
				(string) get_post_meta( $venue, Ids::eventful( 'VENUE_ZIP' ), true ),
				(string) get_post_meta( $venue, Ids::eventful( 'VENUE_COUNTRY' ), true ),
			), 'strlen' );
			$out[] = 'LOCATION:' . self::text( implode( ', ', $parts ) );
		}
		$cats = wp_get_post_terms( $id, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'names' ) );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$out[] = 'CATEGORIES:' . implode( ',', array_map( array( __CLASS__, 'text' ), $cats ) );
		}
		foreach ( Events::organizer_ids( $id ) as $org ) {
			$email = (string) get_post_meta( $org, Ids::eventful( 'ORGANIZER_EMAIL' ), true );
			$cn    = str_replace( array( '"', "\u{201C}", "\u{201D}" ), '', self::plain( get_the_title( $org ) ) );
			$out[] = 'ORGANIZER;CN="' . $cn . '":' . ( '' !== $email ? 'mailto:' . $email : get_permalink( $e ) );
			break; // RFC 5545 allows one ORGANIZER per VEVENT.
		}
		$img = get_the_post_thumbnail_url( $e, 'full' );
		if ( $img ) {
			$type  = wp_check_filetype( $img );
			$out[] = 'ATTACH;FMTTYPE=' . ( $type['type'] ? $type['type'] : 'image/jpeg' ) . ':' . $img;
		}
		if ( 'canceled' === get_post_meta( $id, Ids::eventful( 'META_STATUS' ), true ) ) {
			$out[] = 'STATUS:CANCELLED';
		}
		$out[] = 'END:VEVENT';
		return $out;
	}

	/**
	 * Plain text from a display string (tags stripped, entities decoded).
	 *
	 * @param string $s Display text.
	 * @return string
	 */
	private static function plain( $s ) {
		return html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Escape a TEXT value (RFC 5545 §3.3.11).
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function text( $s ) {
		$s = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $s );
		return str_replace( array( "\r\n", "\r", "\n" ), '\\n', $s );
	}

	/**
	 * Fold a content line at 75 octets without splitting a UTF-8 character.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	public static function fold( $line ) {
		$out = '';
		$len = 0;
		$max = 75;
		foreach ( preg_split( '//u', (string) $line, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			$b = strlen( $ch );
			if ( $len + $b > $max ) {
				$out .= "\r\n ";
				$len  = 1;
				$max  = 75;
			}
			$out .= $ch;
			$len += $b;
		}
		return $out;
	}
}
