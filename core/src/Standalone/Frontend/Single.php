<?php
/**
 * Standalone single event pages: the theme's single template is used and
 * the event details are added around the content (D-17).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Single {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		add_filter( 'comments_open', array( __CLASS__, 'comments_open' ), 20, 2 );
		add_filter( 'comments_template', array( __CLASS__, 'comments_template' ), 20 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Whether we are on a Standalone single event page.
	 *
	 * @return bool
	 */
	private static function on_single() {
		return Router::active() && ! is_admin() && is_singular( Ids::eventful( 'EVENT' ) );
	}

	/**
	 * Wrap the main event's content with the event details.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content( $content ) {
		if ( ! self::on_single() || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		return self::render( get_post(), $content );
	}

	/**
	 * The single event HTML for an event (also used by tests/snapshots).
	 *
	 * @param \WP_Post $event   Event.
	 * @param string   $content Its (filtered) content.
	 * @return string
	 */
	public static function render( $event, $content ) {
		return Template::render( 'single', array( 'event' => $event, 'content' => $content, 'adjacent' => self::adjacent( $event ) ) );
	}

	/**
	 * Previous / next events by start date (visible events only).
	 *
	 * @param \WP_Post $event Event.
	 * @return array{prev:?\WP_Post,next:?\WP_Post}
	 */
	public static function adjacent( $event ) {
		$start = (string) get_post_meta( $event->ID, Ids::eventful( 'META_START' ), true );
		$out   = array( 'prev' => null, 'next' => null );
		if ( '' === $start ) {
			return $out;
		}
		$source = new \ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source();
		foreach ( array( 'prev' => array( '<', 'DESC' ), 'next' => array( '>', 'ASC' ) ) as $k => $rule ) {
			$args               = $source->translate_query_args( array( 'posts_per_page' => 1, 'order' => $rule[1], 'post__not_in' => array( $event->ID ), 'no_found_rows' => true, 'post_status' => 'publish' ) );
			$args['meta_query'][] = array( 'key' => Ids::eventful( 'META_START' ), 'value' => $start, 'compare' => $rule[0] . '=', 'type' => 'DATETIME' );
			$args['orderby']    = array( 'meta_value' => $rule[1], 'ID' => $rule[1] );
			$q                  = new \WP_Query( $args );
			$out[ $k ]          = $q->posts ? $q->posts[0] : null;
		}
		return $out;
	}

	/**
	 * Comments per the "Show comments" setting.
	 *
	 * @param bool $open Open.
	 * @param int  $id   Post ID.
	 * @return bool
	 */
	public static function comments_open( $open, $id ) {
		if ( Router::active() && Ids::eventful( 'EVENT' ) === get_post_type( $id ) && ! Settings::get( 'show_comments' ) ) {
			return false;
		}
		return $open;
	}

	/**
	 * No comment list either when comments are off for events.
	 *
	 * @param string $file Template.
	 * @return string
	 */
	public static function comments_template( $file ) {
		if ( self::on_single() && ! Settings::get( 'show_comments' ) ) {
			return EVENTFUL_CORE_DIR . '/templates/standalone/no-comments.php';
		}
		return $file;
	}

	/**
	 * Body classes.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::on_single() ) {
			$classes[] = 'eventful-single-event';
		}
		return $classes;
	}
}
