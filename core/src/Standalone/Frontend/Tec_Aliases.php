<?php
/**
 * Aliases for The Events Calendar's free shortcode and widget, so that pages
 * and sidebars made with them keep working after the switch to Standalone
 * (owner decision, round F; tec-aliases-proposal.md).
 *
 * - `[tribe:event-details id="…" align="…"]` prints Eventful's event details.
 * - The "Events List" widget (`tribe-widget-events-list`) prints Eventful's list.
 *
 * Only attributes read in the free TEC source are supported (Content_Scan::ALIASED).
 * Anything else is ignored; editors see a short note, visitors see nothing.
 *
 * Registered only when Eventful owns the data (Standalone) AND The Events
 * Calendar is not loaded. While TEC is active it registers its own, and these
 * never run. `eventful_tec_aliases_enabled` (filter) turns them off.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Compat\Content_Scan;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * TEC shortcode and widget aliases.
 */
final class Tec_Aliases {

	const SHORTCODE = 'tribe:event-details';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ), 20 );
		add_action( 'init', array( __CLASS__, 'register_shortcode' ), 30 );
	}

	/**
	 * Whether the aliases may run: Standalone owns the data and TEC is not loaded.
	 *
	 * @return bool
	 */
	public static function active() {
		if ( class_exists( 'Tribe__Events__Main', false ) || ! Mode::standalone_owns_data() ) {
			return false;
		}
		/**
		 * Turn the aliases of The Events Calendar's shortcode and widget off.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'eventful_tec_aliases_enabled', true );
	}

	/**
	 * Register the shortcode alias (never over an existing handler).
	 *
	 * @return void
	 */
	public static function register_shortcode() {
		if ( self::active() && ! shortcode_exists( self::SHORTCODE ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'event_details' ) );
		}
	}

	/**
	 * Register the widget alias (never over an existing widget with that id base).
	 *
	 * @return void
	 */
	public static function register_widget() {
		global $wp_widget_factory;
		if ( ! self::active() ) {
			return;
		}
		foreach ( (array) $wp_widget_factory->widgets as $w ) {
			if ( isset( $w->id_base ) && Tec_Events_List_Widget::ID_BASE === $w->id_base ) {
				return;
			}
		}
		register_widget( Tec_Events_List_Widget::class );
	}

	/**
	 * `[tribe:event-details]`: Eventful's details section for one event.
	 *
	 * Same rules as TEC's handler (Tribe__Events__Shortcode__Event_Details):
	 * needs a numeric `id`; password-protected → the password form; no read
	 * access → nothing. `id` may be the old TEC event ID (resolved to its
	 * marked copy) or an Eventful event ID.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function event_details( $atts ) {
		$atts    = is_array( $atts ) ? $atts : array();
		$allowed = Content_Scan::ALIASED['shortcode'][ self::SHORTCODE ];
		$ignored = self::unsupported( $atts, $allowed );
		$a       = shortcode_atts( array( 'align' => 'left', 'id' => null ), $atts, self::SHORTCODE );
		$note    = $ignored ? self::note( $ignored, 'edit_posts' ) : '';

		$event = self::event( $a['id'] );
		if ( ! $event ) {
			return self::note_text( __( 'The event in [tribe:event-details] was not found: give the event ID, for example [tribe:event-details id="123"].', 'eventful' ), 'edit_posts' );
		}
		if ( post_password_required( $event ) ) {
			return get_the_password_form( $event );
		}
		if ( ! current_user_can( 'read_post', $event->ID ) ) {
			return '';
		}
		$align = in_array( $a['align'], array( 'center', 'left', 'right' ), true ) ? $a['align'] : 'left';
		return '<div class="eventful-tec-alias eventful-tec-event-details eventful-align-' . esc_attr( $align ) . '">'
			. Template::render( 'details', array( 'event' => $event ) )
			. '</div>' . $note;
	}

	/**
	 * The Eventful event for an `id` attribute: an Eventful event, or the marked copy of a TEC event.
	 *
	 * @param mixed $id Attribute value.
	 * @return \WP_Post|null
	 */
	public static function event( $id ) {
		if ( null === $id || ! is_numeric( $id ) || (int) $id <= 0 ) {
			return null;
		}
		$type = Ids::eventful( 'EVENT' );
		$post = get_post( (int) $id );
		if ( $post && $type === $post->post_type ) {
			return $post;
		}
		$copy = Map::new_id( 'event', (int) $id );
		$post = $copy ? get_post( $copy ) : null;
		return $post && $type === $post->post_type ? $post : null;
	}

	/**
	 * Attribute or setting names that are not supported.
	 *
	 * @param array $given   Given attributes or settings.
	 * @param array $allowed Supported names.
	 * @param array $quiet   Known internal names, ignored without a note.
	 * @return string[]
	 */
	public static function unsupported( array $given, array $allowed, array $quiet = array() ) {
		return Content_Scan::unsupported( $given, $allowed, $quiet );
	}

	/**
	 * Editor-only note listing ignored settings.
	 *
	 * @param string[] $names Ignored names.
	 * @param string   $cap   Capability that sees the note.
	 * @return string
	 */
	public static function note( array $names, $cap ) {
		/* translators: %s: comma-separated setting names */
		return self::note_text( sprintf( __( 'Eventful ignored these settings of The Events Calendar: %s.', 'eventful' ), implode( ', ', $names ) ), $cap );
	}

	/**
	 * Editor-only note.
	 *
	 * @param string $text Message.
	 * @param string $cap  Capability that sees the note.
	 * @return string
	 */
	public static function note_text( $text, $cap ) {
		if ( ! is_user_logged_in() || ! current_user_can( $cap ) ) {
			return '';
		}
		return '<p class="eventful-tec-alias-note">' . esc_html( $text ) . ' <em>' . esc_html__( 'Only editors see this note.', 'eventful' ) . '</em></p>';
	}
}
