<?php
/**
 * Alias of The Events Calendar's free "Events List" widget
 * (Tribe\Events\Views\V2\Widgets\Widget_List, id base `tribe-widget-events-list`).
 *
 * Same id base, so widgets saved while TEC was active (classic sidebars and
 * the Legacy Widget block) keep their settings and render with Eventful's
 * list. Settings read from the free TEC source: title, limit (1-10),
 * no_upcoming_events, featured_events_only, jsonld_enable. Registered only by
 * Tec_Aliases (Standalone, TEC not loaded).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Compat\Content_Scan;
use ThemeAtelier\EventfulCore\Standalone\Widget_Events_List;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The widget.
 */
final class Tec_Events_List_Widget extends \WP_Widget {

	const ID_BASE = 'tribe-widget-events-list';

	/** TEC's internal keys, saved with every instance; not user settings. */
	const QUIET = array( 'tribe_is_list_widget', 'alias-slugs' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			self::ID_BASE,
			__( 'Events List (The Events Calendar, kept)', 'eventful' ),
			array(
				'description'                 => __( 'Keeps existing widgets from The Events Calendar working. For new widgets, use Eventful\'s Events List.', 'eventful' ),
				'classname'                   => 'eventful-events-list-widget eventful-tec-alias',
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * TEC's defaults (Widget_List::$default_arguments).
	 *
	 * @return array
	 */
	private static function defaults() {
		return array(
			'title'                => __( 'Upcoming Events', 'eventful' ),
			'limit'                => 5,
			'no_upcoming_events'   => false,
			'featured_events_only' => false,
			'jsonld_enable'        => true,
		);
	}

	/**
	 * Eventful's settings for a saved TEC instance.
	 *
	 * @param array $instance Saved TEC settings.
	 * @return array
	 */
	public static function map( array $instance ) {
		$i     = wp_parse_args( $instance, self::defaults() );
		$limit = is_numeric( $i['limit'] ) ? (int) $i['limit'] : 5;
		return array(
			'title'       => (string) $i['title'],
			'limit'       => max( 1, min( 10, $limit ) ),
			'featured'    => ! empty( $i['featured_events_only'] ),
			'no_upcoming' => ! empty( $i['no_upcoming_events'] ),
			'category'    => 0,
			'jsonld'      => ! empty( $i['jsonld_enable'] ),
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Sidebar markup.
	 * @param array $instance Saved settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$instance = (array) $instance;
		$i        = self::map( $instance );
		$ignored  = Tec_Aliases::unsupported( $instance, Content_Scan::ALIASED['widget'][ self::ID_BASE ], self::QUIET );
		Widget_Events_List::render(
			(array) $args,
			$i,
			$this->id_base,
			static function ( array $events ) use ( $i, $ignored ) {
				if ( $i['jsonld'] && $events ) {
					$data = array_map( array( Schema::class, 'event' ), $events );
					echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON.
				}
				if ( $ignored ) {
					echo Tec_Aliases::note( $ignored, 'edit_theme_options' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in note_text().
				}
			}
		);
	}

	/**
	 * Settings form, with TEC's field names so saved settings stay editable.
	 *
	 * @param array $instance Saved settings.
	 * @return string
	 */
	public function form( $instance ) {
		$i = wp_parse_args( (array) $instance, self::defaults() );
		?>
		<p><?php esc_html_e( 'This widget was added with The Events Calendar. Eventful shows it with its own Events List.', 'eventful' ); ?></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'eventful' ); ?></label>
		<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $i['title'] ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Show:', 'eventful' ); ?></label>
		<input id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" type="number" min="1" max="10" value="<?php echo esc_attr( (int) $i['limit'] ); ?>" class="tiny-text"></p>
		<?php foreach ( array( 'no_upcoming_events' => __( 'Hide this widget if there are no upcoming events', 'eventful' ), 'featured_events_only' => __( 'Featured events only', 'eventful' ), 'jsonld_enable' => __( 'Generate JSON-LD data', 'eventful' ) ) as $key => $label ) : ?>
			<p><label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" value="1" <?php checked( ! empty( $i[ $key ] ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
		<?php endforeach; ?>
		<?php
		return '';
	}

	/**
	 * Save, keeping TEC's keys and its sanitising (Widget_List::update).
	 *
	 * @param array $new New settings.
	 * @param array $old Old settings.
	 * @return array
	 */
	public function update( $new, $old ) {
		$out                         = (array) $old;
		$out['title']                = wp_strip_all_tags( isset( $new['title'] ) ? (string) $new['title'] : '' );
		$out['limit']                = max( 1, min( 10, absint( isset( $new['limit'] ) ? $new['limit'] : 5 ) ) );
		$out['no_upcoming_events']   = ! empty( $new['no_upcoming_events'] );
		$out['featured_events_only'] = ! empty( $new['featured_events_only'] );
		$out['jsonld_enable']        = ! empty( $new['jsonld_enable'] );
		return $out;
	}
}
