<?php
/**
 * Standalone editing screens (D-16): meta boxes on the normal WordPress
 * editor for events, venues and organizers, list-table columns, and the
 * "Duplicate" row action. Works in the block editor and the classic editor;
 * no JavaScript required.
 *
 * Active only when Standalone owns the event data.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Capabilities;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Editor {

	const NONCE = 'eventful_event_editor';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . Ids::eventful( 'EVENT' ), array( __CLASS__, 'save_event' ), 10, 2 );
		add_action( 'save_post_' . Ids::eventful( 'VENUE' ), array( __CLASS__, 'save_venue' ), 10, 2 );
		add_action( 'save_post_' . Ids::eventful( 'ORGANIZER' ), array( __CLASS__, 'save_organizer' ), 10, 2 );
		add_filter( 'manage_' . Ids::eventful( 'EVENT' ) . '_posts_columns', array( __CLASS__, 'event_columns' ) );
		add_action( 'manage_' . Ids::eventful( 'EVENT' ) . '_posts_custom_column', array( __CLASS__, 'event_column' ), 10, 2 );
		add_filter( 'manage_edit-' . Ids::eventful( 'EVENT' ) . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_filter( 'manage_' . Ids::eventful( 'VENUE' ) . '_posts_columns', array( __CLASS__, 'linked_columns' ) );
		add_action( 'manage_' . Ids::eventful( 'VENUE' ) . '_posts_custom_column', array( __CLASS__, 'linked_column' ), 10, 2 );
		add_filter( 'manage_' . Ids::eventful( 'ORGANIZER' ) . '_posts_columns', array( __CLASS__, 'linked_columns' ) );
		add_action( 'manage_' . Ids::eventful( 'ORGANIZER' ) . '_posts_custom_column', array( __CLASS__, 'linked_column' ), 10, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'admin_order' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_eventful_duplicate_event', array( __CLASS__, 'duplicate' ) );
	}

	/**
	 * Whether these screens apply in this request.
	 *
	 * @return bool
	 */
	private static function active() {
		return Mode::standalone_owns_data();
	}

	/* ── Meta boxes ─────────────────────────────────────────────────────── */

	/**
	 * Register the meta boxes.
	 *
	 * @return void
	 */
	public static function meta_boxes() {
		if ( ! self::active() ) {
			return;
		}
		if ( Spa::panel_replaces_meta_boxes() ) {
			// The block editor's "Event details" panel (React) edits the same
			// fields; venues and organizers keep their boxes.
			if ( ! Settings::get( 'custom_fields_box' ) ) {
				remove_meta_box( 'postcustom', Ids::eventful( 'EVENT' ), 'normal' );
			}
			self::linked_boxes();
			return;
		}
		add_meta_box( 'eventful-event-details', __( 'Event Details', 'eventful' ), array( __CLASS__, 'box_event' ), Ids::eventful( 'EVENT' ), 'normal', 'high' );
		add_meta_box( 'eventful-event-venue', __( 'Venue', 'eventful' ), array( __CLASS__, 'box_event_venue' ), Ids::eventful( 'EVENT' ), 'normal', 'default' );
		add_meta_box( 'eventful-event-organizers', __( 'Organizers', 'eventful' ), array( __CLASS__, 'box_event_organizers' ), Ids::eventful( 'EVENT' ), 'normal', 'default' );
		add_meta_box( 'eventful-event-options', __( 'Event Options', 'eventful' ), array( __CLASS__, 'box_event_options' ), Ids::eventful( 'EVENT' ), 'side', 'default' );
		if ( ! Settings::get( 'custom_fields_box' ) ) {
			remove_meta_box( 'postcustom', Ids::eventful( 'EVENT' ), 'normal' );
		}
		self::linked_boxes();
	}

	/**
	 * Venue and organizer meta boxes.
	 *
	 * @return void
	 */
	private static function linked_boxes() {
		add_meta_box( 'eventful-venue-details', __( 'Venue Details', 'eventful' ), array( __CLASS__, 'box_venue' ), Ids::eventful( 'VENUE' ), 'normal', 'high' );
		add_meta_box( 'eventful-organizer-details', __( 'Organizer Details', 'eventful' ), array( __CLASS__, 'box_organizer' ), Ids::eventful( 'ORGANIZER' ), 'normal', 'high' );
	}

	/**
	 * Event Details: dates, times, all-day, time zone, cost, website, status.
	 *
	 * @param \WP_Post $post Event.
	 * @return void
	 */
	public static function box_event( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$m       = static function ( $key ) use ( $post ) {
			return (string) get_post_meta( $post->ID, $key, true );
		};
		$start   = $m( Ids::eventful( 'META_START' ) );
		$end     = $m( Ids::eventful( 'META_END' ) );
		$tz      = $m( Ids::eventful( 'META_TIMEZONE' ) );
		$all_day = Event_Writer::truthy( $m( Ids::eventful( 'META_ALL_DAY' ) ) );
		if ( '' === $start ) {
			$today = current_time( 'Y-m-d' );
			$start = $today . ' 08:00:00';
			$end   = $today . ' 17:00:00';
		}
		if ( '' === $tz ) {
			$tz = wp_timezone_string();
		}
		$status = $m( Ids::eventful( 'META_STATUS' ) );
		?>
		<table class="form-table eventful-event-fields" role="presentation">
			<tr>
				<th scope="row"><label for="eventful-start-date"><?php esc_html_e( 'Start', 'eventful' ); ?></label></th>
				<td>
					<input type="date" id="eventful-start-date" name="eventful_event[start_date]" value="<?php echo esc_attr( substr( $start, 0, 10 ) ); ?>" required>
					<input type="time" name="eventful_event[start_time]" value="<?php echo esc_attr( substr( $start, 11, 5 ) ); ?>" aria-label="<?php esc_attr_e( 'Start time', 'eventful' ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="eventful-end-date"><?php esc_html_e( 'End', 'eventful' ); ?></label></th>
				<td>
					<input type="date" id="eventful-end-date" name="eventful_event[end_date]" value="<?php echo esc_attr( substr( $end, 0, 10 ) ); ?>" required>
					<input type="time" name="eventful_event[end_time]" value="<?php echo esc_attr( substr( $end, 11, 5 ) ); ?>" aria-label="<?php esc_attr_e( 'End time', 'eventful' ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'All day', 'eventful' ); ?></th>
				<td><label><input type="checkbox" name="eventful_event[all_day]" value="1" <?php checked( $all_day ); ?>> <?php esc_html_e( 'All-day event (times are ignored)', 'eventful' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="eventful-timezone"><?php esc_html_e( 'Time zone', 'eventful' ); ?></label></th>
				<td><select id="eventful-timezone" name="eventful_event[timezone]"><?php echo wp_timezone_choice( $tz, get_user_locale() ); // phpcs:ignore WordPress.Security.EscapeOutput -- core-escaped options. ?></select></td>
			</tr>
			<tr>
				<th scope="row"><label for="eventful-cost"><?php esc_html_e( 'Cost', 'eventful' ); ?></label></th>
				<td>
					<input type="text" id="eventful-cost" name="eventful_event[cost]" value="<?php echo esc_attr( $m( Ids::eventful( 'META_COST' ) ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. 25, 10-20, Free', 'eventful' ); ?>">
					<p class="description"><?php esc_html_e( 'Enter 0 for a free event. Leave blank to hide the cost.', 'eventful' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Currency', 'eventful' ); ?></th>
				<td>
					<input type="text" name="eventful_event[currency_symbol]" value="<?php echo esc_attr( $m( Ids::eventful( 'META_CURRENCY_SYMBOL' ) ) ); ?>" size="4" placeholder="<?php echo esc_attr( (string) Settings::get( 'currency_symbol' ) ); ?>" aria-label="<?php esc_attr_e( 'Currency symbol', 'eventful' ); ?>">
					<select name="eventful_event[currency_position]" aria-label="<?php esc_attr_e( 'Symbol position', 'eventful' ); ?>">
						<option value=""><?php esc_html_e( 'Default position', 'eventful' ); ?></option>
						<option value="prefix" <?php selected( $m( Ids::eventful( 'META_CURRENCY_POSITION' ) ), 'prefix' ); ?>><?php esc_html_e( 'Before cost', 'eventful' ); ?></option>
						<option value="postfix" <?php selected( $m( Ids::eventful( 'META_CURRENCY_POSITION' ) ), 'postfix' ); ?>><?php esc_html_e( 'After cost', 'eventful' ); ?></option>
					</select>
					<input type="text" name="eventful_event[currency_code]" value="<?php echo esc_attr( $m( Ids::eventful( 'META_CURRENCY_CODE' ) ) ); ?>" size="5" placeholder="<?php echo esc_attr( (string) Settings::get( 'currency_code' ) ); ?>" aria-label="<?php esc_attr_e( 'ISO currency code', 'eventful' ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="eventful-url"><?php esc_html_e( 'Event website', 'eventful' ); ?></label></th>
				<td><input type="url" id="eventful-url" name="eventful_event[url]" value="<?php echo esc_attr( $m( Ids::eventful( 'META_URL' ) ) ); ?>" class="regular-text" placeholder="https://"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eventful-status"><?php esc_html_e( 'Event status', 'eventful' ); ?></label></th>
				<td>
					<select id="eventful-status" name="eventful_event[status]">
						<option value="" <?php selected( $status, '' ); ?>><?php esc_html_e( 'Scheduled', 'eventful' ); ?></option>
						<option value="canceled" <?php selected( $status, 'canceled' ); ?>><?php esc_html_e( 'Canceled', 'eventful' ); ?></option>
						<option value="postponed" <?php selected( $status, 'postponed' ); ?>><?php esc_html_e( 'Postponed', 'eventful' ); ?></option>
					</select>
					<p><textarea name="eventful_event[status_reason]" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'Reason (optional, shown with the status)', 'eventful' ); ?>"><?php echo esc_textarea( $m( Ids::eventful( 'META_STATUS_REASON' ) ) ); ?></textarea></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Event Venue: choose one, or create one inline.
	 *
	 * @param \WP_Post $post Event.
	 * @return void
	 */
	public static function box_event_venue( $post ) {
		$current = absint( get_post_meta( $post->ID, Ids::eventful( 'META_VENUE_ID' ), true ) );
		$venues  = get_posts( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<p>
			<label for="eventful-venue"><?php esc_html_e( 'Venue', 'eventful' ); ?></label><br>
			<select id="eventful-venue" name="eventful_event[venue_id]" class="widefat">
				<option value="0"><?php esc_html_e( '— No venue —', 'eventful' ); ?></option>
				<?php foreach ( $venues as $v ) : ?>
					<option value="<?php echo esc_attr( $v->ID ); ?>" <?php selected( $current, $v->ID ); ?>><?php echo esc_html( $v->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label><input type="checkbox" name="eventful_event[show_map]" value="1" <?php checked( 'false' !== get_post_meta( $post->ID, Ids::eventful( 'META_SHOW_MAP' ), true ) ); ?>> <?php esc_html_e( 'Show map', 'eventful' ); ?></label>
			&nbsp; <label><input type="checkbox" name="eventful_event[show_map_link]" value="1" <?php checked( 'false' !== get_post_meta( $post->ID, Ids::eventful( 'META_SHOW_MAP_LINK' ), true ) ); ?>> <?php esc_html_e( 'Show map link', 'eventful' ); ?></label>
		</p>
		<details>
			<summary><?php esc_html_e( 'Add a new venue', 'eventful' ); ?></summary>
			<?php self::venue_fields( 'eventful_new_venue', array() ); ?>
			<p class="description"><?php esc_html_e( 'If you enter a name here, the new venue is created and used for this event.', 'eventful' ); ?></p>
		</details>
		<?php
	}

	/**
	 * Event Organizers: choose any number, or create one inline.
	 *
	 * @param \WP_Post $post Event.
	 * @return void
	 */
	public static function box_event_organizers( $post ) {
		$current = array_map( 'absint', (array) get_post_meta( $post->ID, Ids::eventful( 'META_ORGANIZER_ID' ) ) );
		$orgs    = get_posts( array( 'post_type' => Ids::eventful( 'ORGANIZER' ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<p>
			<label for="eventful-organizers"><?php esc_html_e( 'Organizers', 'eventful' ); ?></label><br>
			<select id="eventful-organizers" name="eventful_event[organizer_ids][]" class="widefat" multiple size="<?php echo esc_attr( min( 8, max( 3, count( $orgs ) ) ) ); ?>">
				<?php foreach ( $orgs as $o ) : ?>
					<option value="<?php echo esc_attr( $o->ID ); ?>" <?php selected( in_array( (int) $o->ID, $current, true ) ); ?>><?php echo esc_html( $o->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="description"><?php esc_html_e( 'Hold Ctrl (Windows) or Cmd (Mac) to choose several.', 'eventful' ); ?></span>
		</p>
		<details>
			<summary><?php esc_html_e( 'Add a new organizer', 'eventful' ); ?></summary>
			<?php self::organizer_fields( 'eventful_new_organizer', array() ); ?>
		</details>
		<?php
	}

	/**
	 * Event Options: featured, hide from listings, sticky in month view.
	 *
	 * @param \WP_Post $post Event.
	 * @return void
	 */
	public static function box_event_options( $post ) {
		?>
		<p><label><input type="checkbox" name="eventful_event[featured]" value="1" <?php checked( '1' === get_post_meta( $post->ID, Ids::eventful( 'META_FEATURED' ), true ) ); ?>> <?php esc_html_e( 'Feature this event', 'eventful' ); ?></label></p>
		<p><label><input type="checkbox" name="eventful_event[hide_from_listings]" value="1" <?php checked( Event_Writer::truthy( get_post_meta( $post->ID, Ids::eventful( 'META_HIDE_FROM_LISTS' ), true ) ) ); ?>> <?php esc_html_e( 'Hide from event listings', 'eventful' ); ?></label></p>
		<p><label><input type="checkbox" name="eventful_event[sticky]" value="1" <?php checked( -1 === (int) $post->menu_order ); ?>> <?php esc_html_e( 'Sticky in month view', 'eventful' ); ?></label></p>
		<?php
	}

	/**
	 * Venue Details meta box.
	 *
	 * @param \WP_Post $post Venue.
	 * @return void
	 */
	public static function box_venue( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$values = array();
		foreach ( Ids::venue_meta_keys( Ids::SET_EVENTFUL ) as $key ) {
			$values[ $key ] = (string) get_post_meta( $post->ID, $key, true );
		}
		self::venue_fields( 'eventful_venue_fields', $values, false );
	}

	/**
	 * Organizer Details meta box.
	 *
	 * @param \WP_Post $post Organizer.
	 * @return void
	 */
	public static function box_organizer( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$values = array();
		foreach ( Ids::organizer_meta_keys( Ids::SET_EVENTFUL ) as $key ) {
			$values[ $key ] = (string) get_post_meta( $post->ID, $key, true );
		}
		self::organizer_fields( 'eventful_organizer_fields', $values, false );
	}

	/**
	 * Venue input fields (shared by the venue screen and the inline form).
	 *
	 * @param string $name     Input name prefix.
	 * @param array  $values   Meta key => value.
	 * @param bool   $with_name Include a "Venue name" input.
	 * @return void
	 */
	private static function venue_fields( $name, array $values, $with_name = true ) {
		$fields = array(
			Ids::eventful( 'VENUE_ADDRESS' )        => __( 'Address', 'eventful' ),
			Ids::eventful( 'VENUE_CITY' )           => __( 'City', 'eventful' ),
			Ids::eventful( 'VENUE_STATE_PROVINCE' ) => __( 'State or province', 'eventful' ),
			Ids::eventful( 'VENUE_ZIP' )            => __( 'Postal code', 'eventful' ),
			Ids::eventful( 'VENUE_COUNTRY' )        => __( 'Country', 'eventful' ),
			Ids::eventful( 'VENUE_PHONE' )          => __( 'Phone', 'eventful' ),
			Ids::eventful( 'VENUE_URL' )            => __( 'Website', 'eventful' ),
		);
		echo '<table class="form-table" role="presentation">';
		if ( $with_name ) {
			echo '<tr><th scope="row"><label>' . esc_html__( 'Venue name', 'eventful' ) . '</label></th><td><input type="text" class="regular-text" name="' . esc_attr( $name ) . '[name]"></td></tr>';
		}
		foreach ( $fields as $key => $label ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" class="regular-text" id="%1$s" name="%4$s[%5$s]" value="%6$s"></td></tr>',
				esc_attr( $name . $key ),
				esc_html( $label ),
				Ids::eventful( 'VENUE_URL' ) === $key ? 'url' : 'text',
				esc_attr( $name ),
				esc_attr( $key ),
				esc_attr( isset( $values[ $key ] ) ? $values[ $key ] : '' )
			);
		}
		if ( ! $with_name ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s[%3$s]" value="1" %4$s> %5$s</label> &nbsp; <label><input type="checkbox" name="%2$s[%6$s]" value="1" %7$s> %8$s</label></td></tr>',
				esc_html__( 'Map defaults', 'eventful' ),
				esc_attr( $name ),
				esc_attr( Ids::eventful( 'VENUE_SHOW_MAP' ) ),
				checked( 'false' !== ( isset( $values[ Ids::eventful( 'VENUE_SHOW_MAP' ) ] ) ? $values[ Ids::eventful( 'VENUE_SHOW_MAP' ) ] : '' ), true, false ),
				esc_html__( 'Show map', 'eventful' ),
				esc_attr( Ids::eventful( 'VENUE_SHOW_MAP_LINK' ) ),
				checked( 'false' !== ( isset( $values[ Ids::eventful( 'VENUE_SHOW_MAP_LINK' ) ] ) ? $values[ Ids::eventful( 'VENUE_SHOW_MAP_LINK' ) ] : '' ), true, false ),
				esc_html__( 'Show map link', 'eventful' )
			);
		}
		echo '</table>';
	}

	/**
	 * Organizer input fields.
	 *
	 * @param string $name      Input name prefix.
	 * @param array  $values    Meta key => value.
	 * @param bool   $with_name Include an "Organizer name" input.
	 * @return void
	 */
	private static function organizer_fields( $name, array $values, $with_name = true ) {
		$fields = array(
			Ids::eventful( 'ORGANIZER_PHONE' )   => array( __( 'Phone', 'eventful' ), 'text' ),
			Ids::eventful( 'ORGANIZER_WEBSITE' ) => array( __( 'Website', 'eventful' ), 'url' ),
			Ids::eventful( 'ORGANIZER_EMAIL' )   => array( __( 'Email', 'eventful' ), 'email' ),
		);
		echo '<table class="form-table" role="presentation">';
		if ( $with_name ) {
			echo '<tr><th scope="row"><label>' . esc_html__( 'Organizer name', 'eventful' ) . '</label></th><td><input type="text" class="regular-text" name="' . esc_attr( $name ) . '[name]"></td></tr>';
		}
		foreach ( $fields as $key => $f ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" class="regular-text" id="%1$s" name="%4$s[%5$s]" value="%6$s"></td></tr>',
				esc_attr( $name . $key ),
				esc_html( $f[0] ),
				esc_attr( $f[1] ),
				esc_attr( $name ),
				esc_attr( $key ),
				esc_attr( isset( $values[ $key ] ) ? $values[ $key ] : '' )
			);
		}
		echo '</table>';
	}

	/* ── Saving ─────────────────────────────────────────────────────────── */

	/**
	 * Whether a meta box save is allowed for this post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function can_save( $post_id ) {
		if ( ! self::active() || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return false;
		}
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		return $nonce && wp_verify_nonce( $nonce, self::NONCE ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Save the event meta boxes.
	 *
	 * @param int      $post_id Event ID.
	 * @param \WP_Post $post    Event.
	 * @return void
	 */
	public static function save_event( $post_id, $post ) {
		if ( ! self::can_save( $post_id ) || ! isset( $_POST['eventful_event'] ) ) {
			return;
		}
		$in = wp_unslash( (array) $_POST['eventful_event'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field below / in Event_Writer.
		$tx = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) ? sanitize_text_field( (string) $in[ $k ] ) : '';
		};

		$date = static function ( $d, $t, $fallback_time ) {
			$d = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : current_time( 'Y-m-d' );
			$t = preg_match( '/^\d{2}:\d{2}$/', $t ) ? $t : $fallback_time;
			return $d . ' ' . $t . ':00';
		};

		$venue_id = absint( $tx( 'venue_id' ) );
		if ( isset( $_POST['eventful_new_venue'] ) ) {
			$new = self::create_linked( Ids::eventful( 'VENUE' ), wp_unslash( (array) $_POST['eventful_new_venue'] ), Ids::venue_meta_keys( Ids::SET_EVENTFUL ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in create_linked().
			$venue_id = $new ? $new : $venue_id;
		}
		$org_ids = isset( $in['organizer_ids'] ) ? array_map( 'absint', (array) $in['organizer_ids'] ) : array();
		if ( isset( $_POST['eventful_new_organizer'] ) ) {
			$new = self::create_linked( Ids::eventful( 'ORGANIZER' ), wp_unslash( (array) $_POST['eventful_new_organizer'] ), Ids::organizer_meta_keys( Ids::SET_EVENTFUL ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in create_linked().
			if ( $new ) {
				$org_ids[] = $new;
			}
		}

		Event_Writer::save(
			$post_id,
			array(
				'start'              => $date( $tx( 'start_date' ), $tx( 'start_time' ), '08:00' ),
				'end'                => $date( $tx( 'end_date' ) ? $tx( 'end_date' ) : $tx( 'start_date' ), $tx( 'end_time' ), '17:00' ),
				'all_day'            => ! empty( $in['all_day'] ),
				'timezone'           => $tx( 'timezone' ),
				'cost'               => $tx( 'cost' ),
				'currency_symbol'    => $tx( 'currency_symbol' ),
				'currency_position'  => $tx( 'currency_position' ),
				'currency_code'      => strtoupper( $tx( 'currency_code' ) ),
				'url'                => isset( $in['url'] ) ? (string) $in['url'] : '',
				'venue_id'           => $venue_id,
				'organizer_ids'      => $org_ids,
				'featured'           => ! empty( $in['featured'] ),
				'hide_from_listings' => ! empty( $in['hide_from_listings'] ),
				'sticky'             => ! empty( $in['sticky'] ),
				'show_map'           => ! empty( $in['show_map'] ),
				'show_map_link'      => ! empty( $in['show_map_link'] ),
				'status'             => $tx( 'status' ),
				'status_reason'      => isset( $in['status_reason'] ) ? (string) $in['status_reason'] : '',
			)
		);
	}

	/**
	 * Create a venue/organizer from inline fields (needs a name).
	 *
	 * @param string   $type   Post type.
	 * @param array    $in     Raw fields.
	 * @param string[] $keys   Allowed meta keys.
	 * @return int New post ID or 0.
	 */
	private static function create_linked( $type, array $in, array $keys ) {
		$kind = Ids::eventful( 'VENUE' ) === $type ? 'venue' : 'organizer';
		$args = self::api_keys( $kind, $in );
		$args['name'] = isset( $in['name'] ) ? $in['name'] : '';
		return Records::create_linked( $kind, $args );
	}

	/**
	 * Meta-key form input → Records' field names.
	 *
	 * @param string $kind venue|organizer.
	 * @param array  $in   Input keyed by meta key.
	 * @return array
	 */
	private static function api_keys( $kind, array $in ) {
		$out = array();
		foreach ( Records::fields( $kind ) as $key => $f ) {
			if ( array_key_exists( Ids::eventful( $f[0] ), $in ) ) {
				$out[ $key ] = $in[ Ids::eventful( $f[0] ) ];
			}
		}
		if ( 'venue' === $kind ) {
			foreach ( array( 'show_map' => 'VENUE_SHOW_MAP', 'show_map_link' => 'VENUE_SHOW_MAP_LINK' ) as $key => $name ) {
				if ( array_key_exists( Ids::eventful( $name ), $in ) ) {
					$out[ $key ] = 'false' !== (string) $in[ Ids::eventful( $name ) ];
				}
			}
		}
		return $out;
	}

	/**
	 * Save the venue screen.
	 *
	 * @param int      $post_id Venue ID.
	 * @param \WP_Post $post    Venue.
	 * @return void
	 */
	public static function save_venue( $post_id, $post ) {
		if ( ! self::can_save( $post_id ) || ! isset( $_POST['eventful_venue_fields'] ) ) {
			return;
		}
		$in = wp_unslash( (array) $_POST['eventful_venue_fields'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in write_meta().
		foreach ( array( Ids::eventful( 'VENUE_SHOW_MAP' ), Ids::eventful( 'VENUE_SHOW_MAP_LINK' ) ) as $flag ) {
			$in[ $flag ] = empty( $in[ $flag ] ) ? 'false' : '1';
		}
		self::write_meta( $post_id, $in, Ids::venue_meta_keys( Ids::SET_EVENTFUL ) );
	}

	/**
	 * Save the organizer screen.
	 *
	 * @param int      $post_id Organizer ID.
	 * @param \WP_Post $post    Organizer.
	 * @return void
	 */
	public static function save_organizer( $post_id, $post ) {
		if ( ! self::can_save( $post_id ) || ! isset( $_POST['eventful_organizer_fields'] ) ) {
			return;
		}
		self::write_meta( $post_id, wp_unslash( (array) $_POST['eventful_organizer_fields'] ), Ids::organizer_meta_keys( Ids::SET_EVENTFUL ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in write_meta().
	}

	/**
	 * Write allowed, sanitized meta (empty → deleted).
	 *
	 * @param int      $id   Post ID.
	 * @param array    $in   Raw values keyed by meta key.
	 * @param string[] $keys Allowed keys.
	 * @return void
	 */
	private static function write_meta( $id, array $in, array $keys ) {
		$kind = Ids::eventful( 'VENUE' ) === get_post_type( $id ) ? 'venue' : 'organizer';
		Records::save_linked( $kind, $id, self::api_keys( $kind, $in ) );
	}

	/* ── List tables ────────────────────────────────────────────────────── */

	/**
	 * Event list columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function event_columns( $cols ) {
		if ( ! self::active() ) {
			return $cols;
		}
		$date = isset( $cols['date'] ) ? $cols['date'] : null;
		unset( $cols['date'] );
		$cols['eventful_start'] = __( 'Start', 'eventful' );
		$cols['eventful_end']   = __( 'End', 'eventful' );
		$cols['eventful_venue_col'] = __( 'Venue', 'eventful' );
		if ( $date ) {
			$cols['date'] = $date;
		}
		return $cols;
	}

	/**
	 * Event list cells.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Event.
	 * @return void
	 */
	public static function event_column( $col, $post_id ) {
		$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		switch ( $col ) {
			case 'eventful_start':
			case 'eventful_end':
				$v = (string) get_post_meta( $post_id, 'eventful_start' === $col ? Ids::eventful( 'META_START' ) : Ids::eventful( 'META_END' ), true );
				echo esc_html( '' === $v ? '—' : date_i18n( Event_Writer::truthy( get_post_meta( $post_id, Ids::eventful( 'META_ALL_DAY' ), true ) ) ? get_option( 'date_format' ) : $fmt, strtotime( $v . ' UTC' ) ) );
				break;
			case 'eventful_venue_col':
				$v = absint( get_post_meta( $post_id, Ids::eventful( 'META_VENUE_ID' ), true ) );
				echo esc_html( $v ? get_the_title( $v ) : '—' );
				break;
		}
	}

	/**
	 * Sortable start/end columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function sortable( $cols ) {
		$cols['eventful_start'] = 'eventful_start';
		$cols['eventful_end']   = 'eventful_end';
		return $cols;
	}

	/**
	 * Admin event list: order by start date (newest first) by default.
	 *
	 * @param \WP_Query $q Query.
	 * @return void
	 */
	public static function admin_order( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || ! self::active() || Ids::eventful( 'EVENT' ) !== $q->get( 'post_type' ) ) {
			return;
		}
		$by = $q->get( 'orderby' );
		if ( '' === $by || 'eventful_start' === $by || 'eventful_end' === $by ) {
			$q->set( 'meta_key', 'eventful_end' === $by ? Ids::eventful( 'META_END' ) : Ids::eventful( 'META_START' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list sort.
			$q->set( 'meta_type', 'DATETIME' );
			$q->set( 'orderby', 'meta_value' );
			if ( '' === $by ) {
				$q->set( 'order', 'DESC' );
			}
		}
	}

	/**
	 * Venue/organizer list columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function linked_columns( $cols ) {
		if ( ! self::active() ) {
			return $cols;
		}
		$cols['eventful_event_count'] = __( 'Events', 'eventful' );
		return $cols;
	}

	/**
	 * Venue/organizer list cells: number of events using it.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Venue/organizer.
	 * @return void
	 */
	public static function linked_column( $col, $post_id ) {
		if ( 'eventful_event_count' !== $col ) {
			return;
		}
		global $wpdb;
		$key = Ids::eventful( 'VENUE' ) === get_post_type( $post_id ) ? Ids::eventful( 'META_VENUE_ID' ) : Ids::eventful( 'META_ORGANIZER_ID' );
		echo esc_html( (string) (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", $key, (string) $post_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin count.
	}

	/* ── Duplicate ──────────────────────────────────────────────────────── */

	/**
	 * "Duplicate" row action on events.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( self::active() && Ids::eventful( 'EVENT' ) === $post->post_type && current_user_can( 'edit_posts' ) ) {
			$url                         = wp_nonce_url( admin_url( 'admin.php?action=eventful_duplicate_event&post=' . $post->ID ), 'eventful_duplicate_' . $post->ID );
			$actions['eventful_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'eventful' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Duplicate an event as a draft (content, meta, terms).
	 *
	 * @return void
	 */
	public static function duplicate() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'eventful_duplicate_' . $id );
		$new = self::duplicate_event( $id );
		if ( is_wp_error( $new ) ) {
			wp_die( esc_html( $new->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new ) );
		exit;
	}

	/**
	 * Copy an event into a new draft.
	 *
	 * @param int $id Event ID.
	 * @return int|\WP_Error New ID.
	 */
	public static function duplicate_event( $id ) {
		$post = get_post( $id );
		if ( ! $post || Ids::eventful( 'EVENT' ) !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'eventful_cannot_duplicate', __( 'You cannot duplicate this event.', 'eventful' ) );
		}
		$new = wp_insert_post( array(
			'post_type'    => $post->post_type,
			/* translators: %s: event title */
			'post_title'   => sprintf( __( '%s (copy)', 'eventful' ), $post->post_title ),
			'post_content' => $post->post_content,
			'post_excerpt' => $post->post_excerpt,
			'post_status'  => 'draft',
			'menu_order'   => $post->menu_order,
		), true );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		foreach ( Ids::event_meta_keys( Ids::SET_EVENTFUL ) as $key ) {
			if ( in_array( $key, array( Ids::eventful( 'META_ORGANIZER_ID' ), Ids::eventful( 'META_VENUE_ID' ) ), true ) ) {
				foreach ( (array) get_post_meta( $id, $key ) as $linked ) {
					add_post_meta( $new, $key, $linked );
				}
				continue;
			}
			$v = get_post_meta( $id, $key, true );
			if ( '' !== $v ) {
				update_post_meta( $new, $key, $v );
			}
		}
		update_post_meta( $new, Ids::eventful( 'META_ORIGIN' ), 'eventful' );
		$thumb = get_post_thumbnail_id( $id );
		if ( $thumb ) {
			set_post_thumbnail( $new, $thumb );
		}
		foreach ( array( Ids::eventful( 'CATEGORY' ), Ids::eventful( 'TAG' ) ) as $tax ) {
			wp_set_object_terms( $new, wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) ), $tax );
		}
		/**
		 * After an event is duplicated (Eventful Pro copies its virtual-event
		 * settings).
		 *
		 * @param int $new The copy (a draft).
		 * @param int $id  The event.
		 */
		do_action( 'eventful_standalone_event_duplicated', (int) $new, (int) $id );
		return (int) $new;
	}
}
