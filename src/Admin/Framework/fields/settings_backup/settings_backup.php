<?php
/**
 * Framework Settings_backup field file.
 *
 * @link https://themeatelier.net
 * @since 2.2.1
 *
 * @package eventful
 * @subpackage eventful/framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
} // Cannot access directly.

if ( ! class_exists( 'EventfulField_settings_backup' ) ) {
	/**
	 *
	 * Field: Settings_backup
	 *
	 * Renders the export / import controls for the Eventful settings page.
	 *
	 * @since 2.2.1
	 * @version 1.0.0
	 */
	class EventfulField_settings_backup extends EventfulFields {

		/**
		 * Field constructor.
		 *
		 * @param array  $field The field type.
		 * @param string $value The values of the field.
		 * @param string $unique The unique ID for the field.
		 * @param string $where To where show the output CSS.
		 * @param string $parent The parent args.
		 */
		public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
			parent::__construct( $field, $value, $unique, $where, $parent );
		}

		/**
		 * Render field
		 *
		 * @return void
		 */
		public function render() {
			echo wp_kses_post( $this->field_before() );
			?>
			<div class="eventful-settings-backup">
				<p>
					<button type="button" class="button button-primary eventful-settings-export"><?php esc_html_e( 'Export Settings', 'eventful' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Download a JSON backup of the Eventful settings page.', 'eventful' ); ?></p>
				<hr />
				<p><input type="file" class="eventful-settings-import-file" accept=".json" /></p>
				<p>
					<button type="button" class="button eventful-settings-import"><?php esc_html_e( 'Import Settings', 'eventful' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Choose a previously exported JSON file. Importing overwrites the current settings.', 'eventful' ); ?></p>
				<div class="eventful-settings-backup-result" style="display:none;"></div>
			</div>
			<?php
			echo wp_kses_post( $this->field_after() );
		}
	}
}
