<?php
/**
 * Additional fields (Standalone): extra event fields the site defines, such as
 * "Dress code" or "Age limit". The data model only; Eventful Pro has the
 * screens and shows the values (D-64). It is in core so a move from The Events
 * Calendar Pro keeps the fields and their values in either edition (D-65).
 *
 * Definitions: option `eventful_additional_fields` =
 *   [ 'fields' => [ [ key, label, type, options[] ], … ] (in display order),
 *     'max'    => highest key ever given ]
 * A key is never reused, so a removed field's values never show under a new
 * field. Values: post meta `_eventful_field_{key}` on the event; a checkbox
 * field's choices are joined with "|" (as The Events Calendar Pro stores them,
 * so migrated values are copied byte for byte).
 *
 * @package Eventful
 */

namespace ThemeAtelier\EventfulCore\Standalone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Additional_Fields {

	/** Definitions option. */
	const OPTION = 'eventful_additional_fields';

	/** Value meta key prefix (+ the field's key). */
	const META_PREFIX = '_eventful_field_';

	/** The Events Calendar Pro's value meta prefix (read only). */
	const TEC_META_PREFIX = '_ecp_custom_';

	/** Field types (the same as The Events Calendar Pro's). */
	const TYPES = array( 'text', 'textarea', 'url', 'radio', 'checkbox', 'dropdown' );

	/** Types whose value is one of the field's options. */
	const CHOICE_TYPES = array( 'radio', 'checkbox', 'dropdown' );

	/**
	 * Type labels.
	 *
	 * @return array<string,string>
	 */
	public static function type_labels() {
		return array(
			'text'     => __( 'Text', 'eventful' ),
			'textarea' => __( 'Text Area', 'eventful' ),
			'url'      => __( 'URL', 'eventful' ),
			'radio'    => __( 'Radio', 'eventful' ),
			'checkbox' => __( 'Checkbox', 'eventful' ),
			'dropdown' => __( 'Dropdown', 'eventful' ),
		);
	}

	/**
	 * The stored option, normalized.
	 *
	 * @return array{fields: array[], max: int}
	 */
	private static function stored() {
		$raw    = get_option( self::OPTION, array() );
		$raw    = is_array( $raw ) ? $raw : array();
		$fields = array();
		$max    = isset( $raw['max'] ) ? absint( $raw['max'] ) : 0;
		foreach ( isset( $raw['fields'] ) && is_array( $raw['fields'] ) ? $raw['fields'] : array() as $f ) {
			$f = self::clean_field( is_array( $f ) ? $f : array() );
			if ( $f && $f['key'] > 0 ) {
				$fields[] = $f;
				$max      = max( $max, $f['key'] );
			}
		}
		return array( 'fields' => $fields, 'max' => $max );
	}

	/**
	 * Defined fields, in display order.
	 *
	 * @return array[] Each: key (int), label, type, options (string[]).
	 */
	public static function all() {
		return self::stored()['fields'];
	}

	/**
	 * One field by key.
	 *
	 * @param int $key Key.
	 * @return array|null
	 */
	public static function get( $key ) {
		foreach ( self::all() as $f ) {
			if ( (int) $key === $f['key'] ) {
				return $f;
			}
		}
		return null;
	}

	/**
	 * Clean one definition (no key assignment). Empty when it has no label.
	 *
	 * @param array $f Raw.
	 * @return array
	 */
	private static function clean_field( array $f ) {
		$label = isset( $f['label'] ) ? trim( sanitize_text_field( (string) $f['label'] ) ) : '';
		if ( '' === $label ) {
			return array();
		}
		$type = isset( $f['type'] ) ? sanitize_key( (string) $f['type'] ) : 'text';
		$type = in_array( $type, self::TYPES, true ) ? $type : 'text';
		$opts = isset( $f['options'] ) ? $f['options'] : array();
		$opts = is_array( $opts ) ? $opts : preg_split( '/\r\n|\r|\n/', (string) $opts );
		$out  = array();
		foreach ( $opts as $o ) {
			$o = trim( sanitize_text_field( (string) $o ) );
			// "|" joins a checkbox field's choices in the stored value.
			$o = 'checkbox' === $type ? trim( str_replace( '|', '', $o ) ) : $o;
			if ( '' !== $o && ! in_array( $o, $out, true ) ) {
				$out[] = $o;
			}
		}
		return array(
			'key'     => isset( $f['key'] ) ? absint( $f['key'] ) : 0,
			'label'   => $label,
			'type'    => $type,
			'options' => in_array( $type, self::CHOICE_TYPES, true ) ? $out : array(),
		);
	}

	/**
	 * Replace the definitions. A row without a known key (new, or a copy of
	 * another row) gets the next key. Rows without a label are dropped; their
	 * events keep the values (shown again if a field with that key returns
	 * through an import).
	 *
	 * @param array $rows Rows (key, label, type, options as list or lines).
	 * @return array[] The saved fields.
	 */
	public static function save( array $rows ) {
		$now  = self::stored();
		$max  = $now['max'];
		$have = wp_list_pluck( $now['fields'], 'key' );
		$seen = array();
		$out  = array();
		foreach ( $rows as $row ) {
			$f = self::clean_field( is_array( $row ) ? $row : array() );
			if ( ! $f ) {
				continue;
			}
			// Only a field that exists keeps its key: a removed key is never reused.
			if ( ! in_array( $f['key'], $have, true ) || isset( $seen[ $f['key'] ] ) ) {
				$f['key'] = ++$max;
			}
			$max               = max( $max, $f['key'] );
			$seen[ $f['key'] ] = true;
			$out[]             = $f;
		}
		update_option( self::OPTION, array( 'fields' => $out, 'max' => $max ), false );
		return $out;
	}

	/**
	 * Replace the definitions with a backup's, keeping its keys (a settings
	 * backup restored by Tools, so imported events' values match). Rows
	 * without a key or label, and repeated keys, are dropped.
	 *
	 * @param array $rows Rows.
	 * @param int   $max  The backup's highest key.
	 * @return array[] The saved fields.
	 */
	public static function restore( array $rows, $max = 0 ) {
		$max  = max( absint( $max ), self::stored()['max'] );
		$seen = array();
		$out  = array();
		foreach ( $rows as $row ) {
			$f = self::clean_field( is_array( $row ) ? $row : array() );
			if ( ! $f || $f['key'] < 1 || isset( $seen[ $f['key'] ] ) ) {
				continue;
			}
			$seen[ $f['key'] ] = true;
			$max               = max( $max, $f['key'] );
			$out[]             = $f;
		}
		update_option( self::OPTION, array( 'fields' => $out, 'max' => $max ), false );
		return $out;
	}

	/**
	 * Meta key of a field's value.
	 *
	 * @param int $key Field key.
	 * @return string
	 */
	public static function meta_key( $key ) {
		return self::META_PREFIX . absint( $key );
	}

	/**
	 * A field's value on an event: a string, or a list for a checkbox field.
	 *
	 * @param int   $event_id Event.
	 * @param array $field    Field.
	 * @return string|string[]
	 */
	public static function value( $event_id, array $field ) {
		$raw = (string) get_post_meta( $event_id, self::meta_key( $field['key'] ), true );
		if ( 'checkbox' === $field['type'] ) {
			return '' === $raw ? array() : array_values( array_filter( array_map( 'trim', explode( '|', $raw ) ), 'strlen' ) );
		}
		return $raw;
	}

	/**
	 * Every defined field's value on an event: key => value.
	 *
	 * @param int $event_id Event.
	 * @return array<int,string|string[]>
	 */
	public static function values( $event_id ) {
		$out = array();
		foreach ( self::all() as $f ) {
			$out[ $f['key'] ] = self::value( $event_id, $f );
		}
		return $out;
	}

	/**
	 * Save values from form input (key => value). Only defined fields that are
	 * present in the input are written; an empty value deletes the meta.
	 *
	 * @param int   $event_id Event.
	 * @param array $in       Input.
	 * @return void
	 */
	public static function save_values( $event_id, array $in ) {
		foreach ( self::all() as $f ) {
			if ( ! array_key_exists( $f['key'], $in ) && ! array_key_exists( (string) $f['key'], $in ) ) {
				continue;
			}
			$v   = $in[ $f['key'] ];
			$val = self::clean_value( $f, $v );
			$key = self::meta_key( $f['key'] );
			if ( '' === $val ) {
				delete_post_meta( $event_id, $key );
			} else {
				update_post_meta( $event_id, $key, wp_slash( $val ) );
			}
		}
	}

	/**
	 * A value as stored (string; a checkbox field's choices joined by "|").
	 *
	 * @param array $f Field.
	 * @param mixed $v Input.
	 * @return string
	 */
	public static function clean_value( array $f, $v ) {
		switch ( $f['type'] ) {
			case 'checkbox':
				$list = is_array( $v ) ? $v : explode( '|', (string) $v );
				$keep = array();
				foreach ( $list as $item ) {
					$item = trim( str_replace( '|', '', sanitize_text_field( (string) $item ) ) );
					if ( '' !== $item && ! in_array( $item, $keep, true ) ) {
						$keep[] = $item;
					}
				}
				return implode( '|', $keep );
			case 'textarea':
				return trim( sanitize_textarea_field( (string) $v ) );
			case 'url':
				$v = trim( (string) $v );
				return '' === $v ? '' : esc_url_raw( $v );
			default:
				return trim( sanitize_text_field( is_array( $v ) ? '' : (string) $v ) );
		}
	}

	/**
	 * A value as HTML for the front end (escaped), or '' when empty.
	 *
	 * @param array           $f     Field.
	 * @param string|string[] $value Value (as value() returns it).
	 * @return string
	 */
	public static function html( array $f, $value ) {
		if ( 'checkbox' === $f['type'] ) {
			return implode( ', ', array_map( 'esc_html', (array) $value ) );
		}
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		if ( 'url' === $f['type'] ) {
			return '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $value ) . '</a>';
		}
		if ( 'textarea' === $f['type'] ) {
			return nl2br( esc_html( $value ) );
		}
		return esc_html( $value );
	}

	/** Option: The Events Calendar Pro field key => Eventful field key. */
	const TEC_MAP_OPTION = 'eventful_additional_fields_tec';

	/**
	 * The Events Calendar Pro's field definitions (option `custom-fields`),
	 * defined here too, and the key each one has here: TEC key => Eventful
	 * key. Run before the migration copies events (Copier moves the values
	 * `_ecp_custom_N` → `_eventful_field_{map[N]}`); idempotent.
	 *
	 * A TEC field keeps its key unless that key is taken here by a field with
	 * another label, or was used by a field removed here (keys are never
	 * reused); then it gets the next key. A field already mapped, or defined
	 * here with the same key and label, is left as it is. Never writes TEC's
	 * option.
	 *
	 * @return array<int,int>
	 */
	public static function tec_map() {
		$tec  = get_option( Settings_Import::TEC_OPTION, array() );
		$list = is_array( $tec ) && isset( $tec['custom-fields'] ) && is_array( $tec['custom-fields'] ) ? $tec['custom-fields'] : array();
		$map  = get_option( self::TEC_MAP_OPTION, array() );
		$map  = is_array( $map ) ? array_map( 'absint', $map ) : array();
		if ( ! $list ) {
			return $map;
		}
		$now     = self::stored();
		$max     = $now['max'];
		$rows    = $now['fields'];
		$by_key  = array();
		foreach ( $rows as $r ) {
			$by_key[ $r['key'] ] = $r;
		}
		$changed = false;
		$todo    = array();
		foreach ( $list as $index => $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$tkey = preg_match( '/(\d+)$/', isset( $f['name'] ) ? (string) $f['name'] : (string) $index, $m ) ? (int) $m[1] : 0;
			$row  = self::clean_field(
				array(
					'key'     => $tkey,
					'label'   => isset( $f['label'] ) ? $f['label'] : '',
					'type'    => isset( $f['type'] ) ? $f['type'] : 'text',
					'options' => isset( $f['values'] ) ? (string) $f['values'] : '',
				)
			);
			if ( $tkey < 1 || ! $row || ( isset( $map[ $tkey ] ) && isset( $by_key[ $map[ $tkey ] ] ) ) ) {
				continue;
			}
			if ( isset( $by_key[ $tkey ] ) && 0 === strcasecmp( $by_key[ $tkey ]['label'], $row['label'] ) ) {
				$map[ $tkey ] = $tkey;
				$changed      = true;
				continue;
			}
			$todo[ $tkey ] = $row;
		}
		// First every TEC key that is free here (not taken, never used), then
		// the others above every key in use, so as many keys as possible stay.
		$top  = max( $max, $todo ? max( array_keys( $todo ) ) : 0 );
		$free = array();
		foreach ( $todo as $tkey => $row ) {
			$free[ $tkey ] = ! isset( $by_key[ $tkey ] ) && $tkey > $now['max'];
		}
		foreach ( array( true, false ) as $free_pass ) {
			foreach ( $todo as $tkey => $row ) {
				if ( $free[ $tkey ] !== $free_pass ) {
					continue;
				}
				$row['key']            = $free[ $tkey ] ? $tkey : ++$top;
				$max                   = max( $max, $row['key'] );
				$rows[]                = $row;
				$by_key[ $row['key'] ] = $row;
				$map[ $tkey ]          = $row['key'];
				$changed               = true;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, array( 'fields' => $rows, 'max' => $max ), false );
			update_option( self::TEC_MAP_OPTION, $map, false );
		}
		return $map;
	}
}
