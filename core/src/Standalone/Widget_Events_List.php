<?php
/**
 * "Events List" classic widget for Standalone: upcoming events with date,
 * time and venue, a "View Calendar" link, optional featured-only and
 * category filter, and "hide when empty". Registered only while Standalone
 * owns the data.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Widget_Events_List extends \WP_Widget {

	/**
	 * Register on widgets_init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'widgets_init', static function () {
			if ( Mode::standalone_owns_data() ) {
				register_widget( __CLASS__ );
			}
		} );
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'eventful_events_list',
			__( 'Events List', 'eventful' ),
			array(
				'description'                 => __( 'A list of upcoming events.', 'eventful' ),
				'classname'                   => 'eventful-events-list-widget',
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	private function defaults() {
		return array( 'title' => __( 'Upcoming Events', 'eventful' ), 'limit' => 5, 'featured' => false, 'category' => 0, 'no_upcoming' => false );
	}

	/**
	 * The widget's events.
	 *
	 * @param array $i Instance.
	 * @return \WP_Post[]
	 */
	public static function events( array $i ) {
		$args = array( 'ends_after' => 'now', 'posts_per_page' => max( 1, min( 20, (int) $i['limit'] ) ), 'no_found_rows' => true, 'post_status' => 'publish' );
		if ( ! empty( $i['featured'] ) ) {
			$args['featured'] = true;
		}
		if ( ! empty( $i['category'] ) ) {
			$args['tax_query'] = array( array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'term_id', 'terms' => (int) $i['category'] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- widget filter.
		}
		/**
		 * The Events List widget's query (Eventful Pro: condensed series).
		 *
		 * @param array $args     Query args (TEC-style date args allowed).
		 * @param array $instance Widget settings.
		 */
		$args = (array) apply_filters( 'eventful_standalone_events_list_widget_args', $args, $i );
		return ( new \WP_Query( ( new Standalone_Event_Source() )->translate_query_args( $args ) ) )->posts;
	}

	/**
	 * Output.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		self::render( (array) $args, wp_parse_args( (array) $instance, $this->defaults() ), $this->id_base );
	}

	/**
	 * Print the list (also used by the alias of The Events Calendar's widget).
	 *
	 * @param array    $args    Sidebar markup (before_widget, after_widget, before_title, after_title).
	 * @param array    $i       Settings: title, limit, featured, category, no_upcoming.
	 * @param string   $id_base Widget id base, for the widget_title filter.
	 * @param callable $extra   Optional: called with the events, prints extra markup inside the widget.
	 * @return void
	 */
	public static function render( array $args, array $i, $id_base, $extra = null ) {
		$args   = wp_parse_args( $args, array( 'before_widget' => '', 'after_widget' => '', 'before_title' => '', 'after_title' => '' ) );
		$events = self::events( $i );
		if ( ! $events && ! empty( $i['no_upcoming'] ) ) {
			return;
		}
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput -- theme markup.
		if ( '' !== trim( (string) $i['title'] ) ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $i['title'], $i, $id_base ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput -- theme markup.
		}
		if ( ! $events ) {
			echo '<p class="eventful-events-list__empty">' . esc_html__( 'There are no upcoming events.', 'eventful' ) . '</p>';
		} else {
			echo '<ul class="eventful-events-list">';
			foreach ( $events as $e ) {
				$venue = (int) get_post_meta( $e->ID, Ids::eventful( 'META_VENUE_ID' ), true );
				printf(
					'<li class="eventful-events-list__event"><a class="eventful-events-list__title" href="%1$s">%2$s</a><br><time class="eventful-events-list__when" datetime="%3$s">%4$s</time>%5$s</li>',
					esc_url( get_permalink( $e ) ),
					esc_html( get_the_title( $e ) ),
					esc_attr( Events::start_date( $e->ID, false, 'Y-m-d' ) ),
					esc_html( Format::schedule( $e->ID, 'list' ) ),
					$venue ? '<br><span class="eventful-events-list__venue">' . esc_html( get_the_title( $venue ) ) . '</span>' : ''
				);
			}
			echo '</ul>';
		}
		echo '<p class="eventful-events-list__all"><a href="' . esc_url( Events::archive_url() ) . '">' . esc_html__( 'View Calendar', 'eventful' ) . '</a></p>';
		if ( is_callable( $extra ) ) {
			call_user_func( $extra, $events );
		}
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput -- theme markup.
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$i    = wp_parse_args( (array) $instance, $this->defaults() );
		$cats = get_terms( array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'hide_empty' => false ) );
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'eventful' ); ?></label>
		<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $i['title'] ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Show:', 'eventful' ); ?></label>
		<input id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" type="number" min="1" max="20" value="<?php echo esc_attr( (int) $i['limit'] ); ?>" class="tiny-text"></p>
		<?php if ( $cats && ! is_wp_error( $cats ) ) : ?>
			<p><label for="<?php echo esc_attr( $this->get_field_id( 'category' ) ); ?>"><?php esc_html_e( 'Category:', 'eventful' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'category' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'category' ) ); ?>">
				<option value="0"><?php esc_html_e( 'All categories', 'eventful' ); ?></option>
				<?php foreach ( $cats as $c ) : ?>
					<option value="<?php echo esc_attr( $c->term_id ); ?>" <?php selected( (int) $i['category'], (int) $c->term_id ); ?>><?php echo esc_html( $c->name ); ?></option>
				<?php endforeach; ?>
			</select></p>
		<?php endif; ?>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'featured' ) ); ?>" value="1" <?php checked( ! empty( $i['featured'] ) ); ?>> <?php esc_html_e( 'Featured events only', 'eventful' ); ?></label></p>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'no_upcoming' ) ); ?>" value="1" <?php checked( ! empty( $i['no_upcoming'] ) ); ?>> <?php esc_html_e( 'Hide this widget if there are no upcoming events', 'eventful' ); ?></label></p>
		<?php
		return '';
	}

	/**
	 * Save settings.
	 *
	 * @param array $new New.
	 * @param array $old Old.
	 * @return array
	 */
	public function update( $new, $old ) {
		return array(
			'title'       => sanitize_text_field( isset( $new['title'] ) ? $new['title'] : '' ),
			'limit'       => max( 1, min( 20, absint( isset( $new['limit'] ) ? $new['limit'] : 5 ) ) ),
			'category'    => absint( isset( $new['category'] ) ? $new['category'] : 0 ),
			'featured'    => ! empty( $new['featured'] ),
			'no_upcoming' => ! empty( $new['no_upcoming'] ),
		);
	}
}
