<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: code_editor
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'EventfulField_code_editor' ) ) {
  class EventfulField_code_editor extends EventfulFields {

    public $version = '6.65.7';
    // Bundled locally: wordpress.org does not allow loading assets from a CDN.
    public $cdn_url = '';

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $default_settings = array(
        'tabSize'       => 2,
        'lineNumbers'   => true,
        'theme'         => 'default',
        'mode'          => 'htmlmixed',
        'cdnURL'        => untrailingslashit( EVENTFUL_DIR_URL . 'src/Admin/Framework/assets/vendor/codemirror' ),
      );

      $settings = ( ! empty( $this->field['settings'] ) ) ? $this->field['settings'] : array();
      $settings = wp_parse_args( $settings, $default_settings );

      echo wp_kses_post( $this->field_before() );
      echo '<textarea name="'. esc_attr( $this->field_name() ) .'"'. wp_kses_post($this->field_attributes()) .' data-editor="'. esc_attr( wp_json_encode( $settings ) ) .'">'. wp_kses_post($this->value) .'</textarea>';
      echo wp_kses_post( $this->field_after() );

    }

    public function enqueue() {

      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value taken from the URL for display; no state is changed here.
      $page = ( ! empty( $_GET[ 'page' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'page' ] ) ) : '';

      // Do not loads CodeMirror in revslider page.
      if ( in_array( $page, array( 'revslider' ) ) ) { return; }

      if ( ! wp_script_is( 'eventful-codemirror' ) ) {
        wp_enqueue_script( 'eventful-codemirror', esc_url( EVENTFUL_DIR_URL . 'src/Admin/Framework/assets/vendor/codemirror/lib/codemirror.js' ), array( 'eventful' ), $this->version, true );
        wp_enqueue_script( 'eventful-codemirror-loadmode', esc_url( EVENTFUL_DIR_URL . 'src/Admin/Framework/assets/vendor/codemirror/addon/mode/loadmode.js' ), array( 'eventful-codemirror' ), $this->version, true );
      }

      if ( ! wp_style_is( 'eventful-codemirror' ) ) {
        wp_enqueue_style( 'eventful-codemirror', esc_url( EVENTFUL_DIR_URL . 'src/Admin/Framework/assets/vendor/codemirror/lib/codemirror.css' ), array(), $this->version );
      }

    }

  }
}
