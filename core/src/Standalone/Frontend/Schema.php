<?php
/**
 * JSON-LD (schema.org Event) on single events and calendar views.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_head' ), 30 );
	}

	/**
	 * Print the JSON-LD for this request.
	 *
	 * @return void
	 */
	public static function print_head() {
		if ( ! Router::active() ) {
			return;
		}
		$events = array();
		if ( is_singular( Ids::eventful( 'EVENT' ) ) ) {
			$events = array( get_queried_object() );
		} elseif ( Router::view() && 'month' !== Router::view()->slug ) {
			$events = array_merge( Router::view()->events(), Router::view()->latest_past() );
		}
		$data = array();
		$ids  = array();
		foreach ( $events as $e ) {
			if ( $e instanceof \WP_Post ) {
				$data[] = self::event( $e );
				$ids[]  = (int) $e->ID;
			}
		}
		/**
		 * Filter the Standalone JSON-LD data.
		 *
		 * @param array[] $data Event objects.
		 * @param int[]   $ids  Their event IDs, in the same order (Eventful Pro's virtual events, D-74).
		 */
		$data = apply_filters( 'eventful_standalone_json_ld', $data, $ids );
		if ( $data ) {
			echo '<script type="application/ld+json">' . wp_json_encode( 1 === count( $data ) ? $data[0] : $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON.
		}
	}

	/**
	 * A venue as a schema.org Place.
	 *
	 * @param int $venue Venue ID.
	 * @return array
	 */
	public static function place( $venue ) {
		return array(
			'@type'   => 'Place',
			'name'    => wp_strip_all_tags( get_the_title( $venue ) ),
			'address' => array_filter( array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => (string) get_post_meta( $venue, Ids::eventful( 'VENUE_ADDRESS' ), true ),
				'addressLocality' => (string) get_post_meta( $venue, Ids::eventful( 'VENUE_CITY' ), true ),
				'addressRegion'   => (string) get_post_meta( $venue, Ids::eventful( 'VENUE_STATE_PROVINCE' ), true ),
				'postalCode'      => (string) get_post_meta( $venue, Ids::eventful( 'VENUE_ZIP' ), true ),
				'addressCountry'  => (string) get_post_meta( $venue, Ids::eventful( 'VENUE_COUNTRY' ), true ),
			) ),
		);
	}

	/**
	 * One schema.org Event.
	 *
	 * @param \WP_Post $e Event.
	 * @return array
	 */
	public static function event( $e ) {
		$all_day = Event_Writer::truthy( get_post_meta( $e->ID, Ids::eventful( 'META_ALL_DAY' ), true ) );
		$tz      = Event_Writer::timezone( (string) get_post_meta( $e->ID, Ids::eventful( 'META_TIMEZONE' ), true ) );
		$iso     = static function ( $local ) use ( $tz, $all_day ) {
			if ( '' === $local ) {
				return null;
			}
			$d = new \DateTimeImmutable( $local, $tz );
			return $all_day ? $d->format( 'Y-m-d' ) : $d->format( 'c' );
		};
		$out = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Event',
			'name'        => wp_strip_all_tags( get_the_title( $e ) ),
			'description' => wp_strip_all_tags( get_the_excerpt( $e ) ),
			'url'         => get_permalink( $e ),
			'startDate'   => $iso( (string) get_post_meta( $e->ID, Ids::eventful( 'META_START' ), true ) ),
			'endDate'     => $iso( (string) get_post_meta( $e->ID, Ids::eventful( 'META_END' ), true ) ),
		);
		$status = (string) get_post_meta( $e->ID, Ids::eventful( 'META_STATUS' ), true );
		$map    = array( 'canceled' => 'EventCancelled', 'postponed' => 'EventPostponed' );
		$out['eventStatus'] = 'https://schema.org/' . ( isset( $map[ $status ] ) ? $map[ $status ] : 'EventScheduled' );
		$img = get_the_post_thumbnail_url( $e, 'full' );
		if ( $img ) {
			$out['image'] = $img;
		}
		$venue = (int) get_post_meta( $e->ID, Ids::eventful( 'META_VENUE_ID' ), true );
		if ( $venue ) {
			$out['location'] = self::place( $venue );
		}
		$orgs = array();
		foreach ( Events::organizer_ids( $e->ID ) as $org ) {
			$orgs[] = array_filter( array(
				'@type' => 'Person',
				'name'  => wp_strip_all_tags( get_the_title( $org ) ),
				'url'   => (string) get_post_meta( $org, Ids::eventful( 'ORGANIZER_WEBSITE' ), true ),
			) );
		}
		if ( $orgs ) {
			$out['organizer'] = 1 === count( $orgs ) ? $orgs[0] : $orgs;
		}
		$cost = trim( (string) get_post_meta( $e->ID, Ids::eventful( 'META_COST' ), true ) );
		if ( '' !== $cost ) {
			$nums = Event_Writer::cost_numbers( $cost );
			if ( $nums ) {
				$code          = (string) get_post_meta( $e->ID, Ids::eventful( 'META_CURRENCY_CODE' ), true );
				$out['offers'] = array(
					'@type'         => 'Offer',
					'price'         => (string) min( $nums ),
					'priceCurrency' => '' !== $code ? $code : (string) Settings::get( 'currency_code', 'USD' ),
					'url'           => get_permalink( $e ),
				);
			}
		}
		return array_filter( $out, static function ( $v ) {
			return null !== $v && '' !== $v;
		} );
	}
}
