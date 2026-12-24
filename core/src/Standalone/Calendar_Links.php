<?php
/**
 * "Add to calendar" links for one event: Google Calendar, Outlook 365,
 * Outlook Live and the iCal (.ics) download.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Calendar_Links {

	/**
	 * Google Calendar template URL. Times are the event's wall-clock times
	 * with its time zone passed as `ctz`.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function google( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		$start   = (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true );
		$end     = (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true );
		$fmt     = static function ( $local ) {
			return '' === $local ? '' : gmdate( 'Ymd\THis', strtotime( $local . ' UTC' ) );
		};
		$details = str_replace( array( "\r\n", "\n", "\r" ), '', (string) $post->post_content );
		$params  = array(
			'action'   => 'TEMPLATE',
			'dates'    => $fmt( $start ) . '/' . $fmt( '' === $end ? $start : $end ),
			'text'     => rawurlencode( wp_strip_all_tags( get_the_title( $id ) ) ),
			'details'  => urlencode( $details ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Google expects form encoding here.
			'location' => self::location( $id ),
			'trp'      => 'false',
			'ctz'      => Event_Writer::timezone( (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true ) )->getName(),
			'sprop'    => 'website:' . home_url(),
		);
		if ( '' === $params['location'] ) {
			unset( $params['location'] );
		}
		$pairs = array();
		foreach ( $params as $k => $v ) {
			$pairs[] = $k . '=' . $v;
		}
		return 'https://www.google.com/calendar/event?' . implode( '&', $pairs );
	}

	/**
	 * Outlook (365 or Live) deeplink.
	 *
	 * @param int    $id      Event ID.
	 * @param string $service 'office' (365) or 'live'.
	 * @return string
	 */
	public static function outlook( $id, $service = 'office' ) {
		$start = (string) get_post_meta( $id, Ids::eventful( 'META_START_UTC' ), true );
		$end   = (string) get_post_meta( $id, Ids::eventful( 'META_END_UTC' ), true );
		$base  = 'live' === $service ? 'https://outlook.live.com/calendar/0/deeplink/compose' : 'https://outlook.office.com/calendar/0/deeplink/compose';
		return add_query_arg(
			array(
				'path'     => rawurlencode( '/calendar/action/compose' ),
				'rru'      => 'addevent',
				'subject'  => rawurlencode( wp_strip_all_tags( get_the_title( $id ) ) ),
				'startdt'  => rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $start . ' UTC' ) ) ),
				'enddt'    => rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', strtotime( ( '' === $end ? $start : $end ) . ' UTC' ) ) ),
				'allday'   => Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) ) ? 'true' : 'false',
				'body'     => rawurlencode( wp_trim_words( wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ), 50 ) ),
				'location' => self::location( $id ),
			),
			$base
		);
	}

	/**
	 * iCal download URL for one event.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function ical( $id ) {
		return add_query_arg( 'ical', '1', get_permalink( $id ) );
	}

	/**
	 * Location string: venue name and address parts, URL-encoded and joined
	 * with ", ".
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	private static function location( $id ) {
		$vid = absint( get_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), true ) );
		if ( ! $vid || Ids::eventful( 'VENUE' ) !== get_post_type( $vid ) ) {
			return '';
		}
		$parts = array_filter(
			array(
				get_the_title( $vid ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_ADDRESS' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_CITY' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_STATE_PROVINCE' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_ZIP' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_COUNTRY' ), true ),
			),
			'strlen'
		);
		return implode( ',%20', array_map( 'rawurlencode', $parts ) );
	}

	/**
	 * "Subscribe to calendar" links for an iCal feed URL.
	 *
	 * @param string $feed Feed URL (http/https).
	 * @return array{google:string,webcal:string,outlook_365:string,outlook_live:string}
	 */
	public static function subscribe( $feed ) {
		$webcal = (string) preg_replace( '#^https?://#i', 'webcal://', $feed );
		$name   = rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$owa    = 'path=/calendar/action/compose&rru=addsubscription&url=' . rawurlencode( $webcal ) . '&name=' . $name;
		return array(
			'google'       => 'https://www.google.com/calendar/render?cid=' . rawurlencode( $webcal ),
			'webcal'       => $webcal,
			'outlook_365'  => 'https://outlook.office.com/owa?' . $owa,
			'outlook_live' => 'https://outlook.live.com/owa?' . $owa,
		);
	}
}
