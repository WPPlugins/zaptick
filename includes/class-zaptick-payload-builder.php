<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns ( connection settings + one submission's field values ) into the
 * final JSON body sent to the third-party platform.
 */
class Zaptick_Payload_Builder {

	/**
	 * @param array $connection Saved connection (see Zaptick_Connections).
	 * @param array $fields     Normalized [ field_key => value ] from the submission.
	 * @param array|null $attribution Optional override for auto-captured values
	 *                                (used by "Send Test Payload"); null = read from the live request.
	 * @return array The payload, ready for wp_json_encode().
	 */
	public static function build( array $connection, array $fields, $attribution = null ) {
		// Read the visitor's UTMs / click IDs once per submission, not once per row.
		if ( ! is_array( $attribution ) ) {
			$attribution = Zaptick_Attribution::collect( $fields );
		}

		if ( Zaptick_Field_Rows::is_current( $connection ) ) {
			return self::build_from_rows( $connection, $fields, $attribution );
		}

		// Connection saved before 1.5.0: send exactly as that version did.
		$mappings = isset( $connection['mappings'] ) ? $connection['mappings'] : array();

		$resolve = function ( $target_key ) use ( $mappings, $fields, $attribution ) {
			$auto_capable = in_array( $target_key, Zaptick_Attribution::$keys, true );

			// Connections saved before a key existed have no entry for it:
			// auto-capture by default so older setups pick up UTMs without a re-save.
			if ( ! isset( $mappings[ $target_key ] ) ) {
				$map = $auto_capable ? array( 'mode' => 'auto', 'value' => '' ) : null;
			} else {
				$map = $mappings[ $target_key ];
			}

			if ( empty( $map ) || empty( $map['mode'] ) ) {
				return '';
			}

			if ( 'auto' === $map['mode'] ) {
				if ( ! $auto_capable ) {
					return '';
				}
				return isset( $attribution[ $target_key ] ) ? (string) $attribution[ $target_key ] : '';
			}

			if ( 'static' === $map['mode'] ) {
				return isset( $map['value'] ) ? $map['value'] : '';
			}

			if ( 'field' === $map['mode'] && isset( $fields[ $map['value'] ] ) ) {
				$value = $fields[ $map['value'] ];
				// Some sources (e.g. checkboxes) can return arrays; flatten for JSON text fields.
				return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
			}

			return '';
		};

		$payload = array(
			'name'  => $resolve( 'name' ),
			'phone' => Zaptick_Helpers::format_e164( $resolve( 'phone' ), isset( $connection['default_country_code'] ) ? $connection['default_country_code'] : '' ),
			'email' => $resolve( 'email' ),
		);

		// Tags: static list from settings + an optional "Persona: X" derived tag.
		$tags = array();
		if ( ! empty( $connection['static_tags'] ) ) {
			foreach ( explode( ',', $connection['static_tags'] ) as $tag ) {
				$tag = trim( $tag );
				if ( '' !== $tag ) {
					$tags[] = $tag;
				}
			}
		}
		$persona = $resolve( 'persona' );
		if ( '' !== $persona ) {
			$tags[] = 'Persona: ' . $persona;
		}

		// Per-field "Custom Fields & Tags" rows: any form field -> customFields[key] and/or a tag.
		$field_custom = array();
		foreach ( self::custom_field_rows( $connection ) as $row ) {
			$value = self::field_value( $fields, $row['field'] );
			if ( '' === $value ) {
				continue;
			}
			if ( '' !== $row['key'] ) {
				$field_custom[ $row['key'] ] = $value;
			}
			if ( $row['tag'] ) {
				$tags[] = '' !== $row['tag_label'] ? $row['tag_label'] . ': ' . $value : $value;
			}
		}
		if ( ! empty( $tags ) ) {
			$payload['tags'] = array_values( array_unique( $tags ) );
		}

		$webinar_name = $resolve( 'webinarName' );
		if ( '' !== $webinar_name ) {
			$payload['webinarName'] = $webinar_name;
		}

		$custom_fields = array_filter(
			array(
				'profession' => $resolve( 'profession' ),
				'challenge'  => $resolve( 'challenge' ),
				'readiness'  => $resolve( 'readiness' ),
				'utm_source'   => $resolve( 'utm_source' ),
				'utm_medium'   => $resolve( 'utm_medium' ),
				'utm_campaign' => $resolve( 'utm_campaign' ),
				'utm_term'     => $resolve( 'utm_term' ),
				'utm_content'  => $resolve( 'utm_content' ),
				'fbclid'       => $resolve( 'fbclid' ),
				'gclid'        => $resolve( 'gclid' ),
				'ttclid'       => $resolve( 'ttclid' ),
				'page'         => $resolve( 'page' ),
			),
			function ( $v ) {
				return '' !== $v;
			}
		);
		// Per-field keys win if they reuse a built-in key.
		$custom_fields = array_merge( $custom_fields, $field_custom );
		if ( ! empty( $custom_fields ) ) {
			$payload['customFields'] = $custom_fields;
		}

		$payload['upsert'] = true;

		return $payload;
	}

	/**
	 * 1.5.0+ connections: one row per form field (see Zaptick_Field_Rows).
	 *
	 * @param array $connection  Saved connection (schema 2).
	 * @param array $fields      Normalized submission.
	 * @param array $attribution UTMs / click IDs for this submission.
	 * @return array
	 */
	private static function build_from_rows( array $connection, array $fields, array $attribution ) {
		$standard = array(
			'name'    => '',
			'email'   => '',
			'phone'   => '',
			'webinar' => '',
		);
		$custom   = array();
		$tags     = array();

		if ( ! empty( $connection['static_tags'] ) ) {
			foreach ( explode( ',', $connection['static_tags'] ) as $tag ) {
				$tag = trim( $tag );
				if ( '' !== $tag ) {
					$tags[] = $tag;
				}
			}
		}

		foreach ( Zaptick_Field_Rows::clean_rows( isset( $connection['fields'] ) ? $connection['fields'] : array() ) as $row ) {
			$value = self::field_value( $fields, $row['field'] );
			if ( '' === $value ) {
				continue;
			}

			if ( isset( $standard[ $row['send_as'] ] ) ) {
				// First non-empty answer wins if two fields feed the same item.
				if ( '' === $standard[ $row['send_as'] ] ) {
					$standard[ $row['send_as'] ] = $value;
				}
			} elseif ( 'custom' === $row['send_as'] && '' !== $row['key'] ) {
				$custom[ $row['key'] ] = $value;
			}

			if ( $row['tag'] ) {
				$tags[] = '' !== $row['tag_label'] ? $row['tag_label'] . ': ' . $value : $value;
			}
		}

		// "+ Add custom field" rows: a Zaptick key typed by hand, filled from a form field.
		foreach ( Zaptick_Field_Rows::clean_extra( isset( $connection['extra_fields'] ) ? $connection['extra_fields'] : array() ) as $extra ) {
			$value = self::field_value( $fields, $extra['field'] );
			if ( '' !== $value ) {
				$custom[ $extra['key'] ] = $value;
			}
		}

		$payload = array(
			'name'  => $standard['name'],
			'phone' => Zaptick_Helpers::format_e164( $standard['phone'], isset( $connection['default_country_code'] ) ? $connection['default_country_code'] : '' ),
			'email' => $standard['email'],
		);

		if ( ! empty( $tags ) ) {
			$payload['tags'] = array_values( array_unique( $tags ) );
		}

		$webinar = '' !== $standard['webinar'] ? $standard['webinar'] : ( isset( $connection['webinar_name'] ) ? trim( (string) $connection['webinar_name'] ) : '' );
		if ( '' !== $webinar ) {
			$payload['webinarName'] = $webinar;
		}

		$custom_fields = array();
		if ( ! empty( $connection['send_utm'] ) ) {
			foreach ( Zaptick_Attribution::$keys as $utm_key ) {
				if ( isset( $attribution[ $utm_key ] ) && '' !== (string) $attribution[ $utm_key ] ) {
					$custom_fields[ $utm_key ] = (string) $attribution[ $utm_key ];
				}
			}
			// Other utm_… fields on the form (utm_id, utm_adset_id, utm_ad_id, ...).
			foreach ( $fields as $key => $value ) {
				if ( is_string( $key ) && ! isset( $custom_fields[ $key ] ) && ! in_array( strtolower( $key ), Zaptick_Attribution::$keys, true )
					&& Zaptick_Field_Rows::is_tracking_key( $key ) && is_scalar( $value ) && '' !== trim( (string) $value ) ) {
					$custom_fields[ $key ] = trim( (string) $value );
				}
			}
		}
		if ( ! empty( $connection['page_name'] ) ) {
			$custom_fields['page'] = trim( (string) $connection['page_name'] );
		}
		$custom_fields = array_merge( $custom_fields, $custom );
		if ( ! empty( $custom_fields ) ) {
			$payload['customFields'] = $custom_fields;
		}

		$payload['upsert'] = true;

		return $payload;
	}

	/**
	 * Saved "Custom Fields & Tags" rows (1.4.0 format) that send something.
	 *
	 * @param array $connection Saved connection.
	 * @return array[] Each: field, key, tag (bool), tag_label.
	 */
	private static function custom_field_rows( array $connection ) {
		if ( empty( $connection['custom_fields'] ) || ! is_array( $connection['custom_fields'] ) ) {
			return array();
		}
		$rows = array();
		foreach ( $connection['custom_fields'] as $row ) {
			if ( ! is_array( $row ) || empty( $row['field'] ) ) {
				continue;
			}
			$key = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';
			$tag = ! empty( $row['tag'] );
			if ( '' === $key && ! $tag ) {
				continue;
			}
			$rows[] = array(
				'field'     => (string) $row['field'],
				'key'       => $key,
				'tag'       => $tag,
				'tag_label' => isset( $row['tag_label'] ) ? trim( (string) $row['tag_label'] ) : '',
			);
		}
		return $rows;
	}

	/**
	 * One submitted value as text (arrays such as checkboxes are joined).
	 *
	 * @param array  $fields Normalized submission.
	 * @param string $key    Field key.
	 * @return string
	 */
	private static function field_value( array $fields, $key ) {
		if ( ! isset( $fields[ $key ] ) ) {
			return '';
		}
		$value = $fields[ $key ];
		if ( is_array( $value ) ) {
			$flat = array();
			array_walk_recursive(
				$value,
				function ( $v ) use ( &$flat ) {
					if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
						$flat[] = trim( (string) $v );
					}
				}
			);
			return implode( ', ', $flat );
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
