<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "one row per form field" mapping used since 1.5.0.
 *
 * A connection saved by 1.5.0+ has 'schema' => 2 and:
 *   'fields'       => [ [ field, send_as, key, tag, tag_label ], ... ]
 *   'send_utm'     => 0|1   UTMs / click IDs as customFields
 *   'webinar_name' => ''    fixed webinarName (optional)
 *   'page_name'    => ''    fixed customFields.page (optional)
 *   'extra_fields' => [ [ key, field ], ... ]  Zaptick custom field key typed
 *                     by hand, filled from a form field (2.1.0+, optional)
 *
 * send_as is one of: '' (don't send), name, email, phone, webinar, custom.
 * On the screen a custom field of the user's Zaptick account is offered as
 * the dropdown value "cf:<key>", saved as send_as 'custom' + that key.
 * Older connections ('mappings' per Zaptick target, plus the 1.4.0
 * 'custom_fields' rows) are converted for the screen here, and keep sending
 * exactly as before until they are saved again.
 */
class Zaptick_Field_Rows {

	const SCHEMA = 2;

	/**
	 * Choices in the "Send to Zaptick as" dropdown, in display order.
	 *
	 * @return array value => label
	 */
	public static function choices() {
		return array(
			''        => __( "Don't send", 'zaptick' ),
			'name'    => __( 'Name', 'zaptick' ),
			'email'   => __( 'Email', 'zaptick' ),
			'phone'   => __( 'Phone', 'zaptick' ),
			'custom'  => __( 'Custom field', 'zaptick' ),
			'webinar' => __( 'Webinar / batch name', 'zaptick' ),
		);
	}

	/**
	 * Options of the "Send to Zaptick as" dropdown, grouped. When the account's
	 * custom fields are known they are listed by name ("cf:<key>").
	 *
	 * @param array[] $account_fields From Zaptick_Account_Fields::get().
	 * @return array group label ('' = no group) => [ value => label ]
	 */
	public static function menu( array $account_fields ) {
		$choices = self::choices();
		$basic   = array_intersect_key( $choices, array_flip( array( '', 'name', 'email', 'phone' ) ) );

		if ( empty( $account_fields ) ) {
			return array( '' => $choices );
		}

		$mine = array();
		foreach ( $account_fields as $f ) {
			$mine[ 'cf:' . $f['key'] ] = $f['name'];
		}
		return array(
			''                                          => $basic,
			__( 'Your Zaptick custom fields', 'zaptick' ) => $mine,
			__( 'Other', 'zaptick' )                      => array(
				'custom'  => __( 'Another custom field (type its key)', 'zaptick' ),
				'webinar' => $choices['webinar'],
			),
		);
	}

	/**
	 * Field types never pre-set to "Custom field".
	 *
	 * @var string[]
	 */
	private static $no_suggest_types = array( 'name_part', 'address_part', 'input_hidden', 'hidden', 'submit' );

	/**
	 * @param array $connection Saved connection.
	 * @return bool
	 */
	public static function is_current( array $connection ) {
		return isset( $connection['schema'] ) && self::SCHEMA === (int) $connection['schema'];
	}

	/**
	 * Whether a key is ad tracking (utm_source, utm_id, utm_adset_id, fbclid, ...),
	 * sent by the "ad tracking" switch rather than mapped by hand.
	 *
	 * @param string $key Field key.
	 * @return bool
	 */
	public static function is_tracking_key( $key ) {
		$key = strtolower( trim( (string) $key ) );
		return in_array( $key, Zaptick_Attribution::$keys, true ) || 1 === preg_match( '/^utm[_-][a-z0-9_-]+$/', $key );
	}

	/**
	 * Lower case, letters and digits only ("Created At" -> "createdat").
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function squash( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	}

	/**
	 * Form fields shown on the screen: everything except UTM / click-ID fields,
	 * which are sent by the "ad tracking" switch instead.
	 *
	 * @param array $fields Detected fields.
	 * @return array
	 */
	public static function visible_fields( array $fields ) {
		return array_values(
			array_filter(
				$fields,
				function ( $f ) {
					return ! self::is_tracking_key( $f['key'] );
				}
			)
		);
	}

	/**
	 * Rows for the Configure screen.
	 *
	 * When the account's custom fields are known, each custom-field row is
	 * matched to one of them: suggested keys by key or label, keys the user
	 * chose by key only. A suggestion with no match becomes "Don't send"; a
	 * chosen key with no match is kept and flagged.
	 *
	 * @param array   $fields         Detected form fields.
	 * @param array   $connection     Saved connection (may be empty).
	 * @param array[] $account_fields Custom fields of the Zaptick account (may be empty).
	 * @return array[] Each: field, label, type, send_as, key, tag, tag_label, suggest,
	 *                 pick (selected dropdown value), missing (key not in the account).
	 */
	public static function for_screen( array $fields, array $connection, array $account_fields = array() ) {
		$fields = self::visible_fields( $fields );
		$rows   = self::is_current( $connection ) ? self::saved_rows( $fields, $connection ) : self::default_rows( $fields, $connection );

		foreach ( $fields as $i => $f ) {
			$row            = $rows[ $i ];
			$row['label']   = (string) $f['label'];
			$row['type']    = isset( $f['type'] ) ? (string) $f['type'] : '';
			$row['suggest'] = self::suggest_key( $f['label'] );
			$row['pick']    = $row['send_as'];
			$row['missing'] = 0;

			if ( ! empty( $account_fields ) && 'custom' === $row['send_as'] ) {
				$suggested = ! empty( $row['suggested'] );
				$match     = self::match_key( $row['key'], $suggested ? $row['label'] : '', $account_fields );
				if ( '' !== $match ) {
					$row['key']  = $match;
					$row['pick'] = 'cf:' . $match;
				} elseif ( $suggested ) {
					$row['send_as'] = '';
					$row['pick']    = '';
					$row['key']     = '';
				} else {
					$row['missing'] = 1;
				}
			}
			unset( $row['suggested'] );
			$rows[ $i ] = $row;
		}
		return $rows;
	}

	/**
	 * The account field a key (or label) refers to. Compares letters and digits
	 * only, and lets a long key match a shortened one.
	 *
	 * @param string  $key            Key typed or suggested.
	 * @param string  $label          Form field label ('' to match by key only).
	 * @param array[] $account_fields Account fields.
	 * @return string Matching account key, or ''.
	 */
	public static function match_key( $key, $label, array $account_fields ) {
		$key = trim( (string) $key );
		foreach ( $account_fields as $f ) {
			if ( '' !== $key && $f['key'] === $key ) {
				return $f['key'];
			}
		}

		$squash = array( __CLASS__, 'squash' );
		$want   = array_filter( array_map( $squash, array( $key, wp_strip_all_tags( (string) $label ) ) ) );
		if ( empty( $want ) ) {
			return '';
		}

		// Exact (ignoring case, spaces and punctuation) first, then shortened keys.
		foreach ( array( false, true ) as $loose ) {
			foreach ( $account_fields as $f ) {
				foreach ( array_filter( array_map( $squash, array( $f['key'], $f['name'] ) ) ) as $have ) {
					foreach ( $want as $w ) {
						if ( $w === $have || ( $loose && self::is_prefix( $w, $have ) ) ) {
							return $f['key'];
						}
					}
				}
			}
		}
		return '';
	}

	/**
	 * Whether one long key starts with the other (a shortened key).
	 *
	 * @param string $a Squashed text.
	 * @param string $b Squashed text.
	 * @return bool
	 */
	private static function is_prefix( $a, $b ) {
		return strlen( $a ) >= 20 && strlen( $b ) >= 20 && ( 0 === strpos( $a, $b ) || 0 === strpos( $b, $a ) );
	}

	/**
	 * Rows of a connection saved by this version. Form fields added since the
	 * last save start as "Don't send" (nothing is sent until saved anyway).
	 *
	 * @param array $fields     Visible fields.
	 * @param array $connection Saved connection.
	 * @return array[]
	 */
	private static function saved_rows( array $fields, array $connection ) {
		$by_field = array();
		foreach ( self::clean_rows( isset( $connection['fields'] ) ? $connection['fields'] : array() ) as $row ) {
			$by_field[ $row['field'] ] = $row;
		}

		$rows = array();
		foreach ( $fields as $f ) {
			$rows[] = isset( $by_field[ $f['key'] ] ) ? $by_field[ $f['key'] ] : self::blank_row( $f['key'] );
		}
		return $rows;
	}

	/**
	 * Sensible starting rows for a new connection, or one saved by an older
	 * version (its choices are carried over).
	 *
	 * @param array $fields     Visible fields.
	 * @param array $connection Saved connection in the old format, or empty.
	 * @return array[]
	 */
	private static function default_rows( array $fields, array $connection ) {
		$mappings = isset( $connection['mappings'] ) && is_array( $connection['mappings'] ) ? $connection['mappings'] : array();
		$field_of = function ( $target ) use ( $mappings ) {
			return isset( $mappings[ $target ]['mode'], $mappings[ $target ]['value'] ) && 'field' === $mappings[ $target ]['mode']
				? (string) $mappings[ $target ]['value']
				: '';
		};

		// Which form field fills name / email / phone / webinar.
		$role_field = array();
		foreach ( array( 'name' => 'name', 'email' => 'email', 'phone' => 'phone', 'webinar' => 'webinarName' ) as $role => $old_key ) {
			$from_old = $field_of( $old_key );
			if ( '' !== $from_old ) {
				$role_field[ $role ] = $from_old;
			} elseif ( 'webinar' !== $role ) {
				$guess = self::guess_field( $role, $fields );
				if ( '' !== $guess && ! in_array( $guess, $role_field, true ) ) {
					$role_field[ $role ] = $guess;
				}
			}
		}

		// Old fixed custom-field targets that pointed at a form field.
		$old_custom = array();
		foreach ( array( 'profession', 'challenge', 'readiness', 'page' ) as $old_key ) {
			$from_old = $field_of( $old_key );
			if ( '' !== $from_old && ! isset( $old_custom[ $from_old ] ) ) {
				$old_custom[ $from_old ] = $old_key;
			}
		}
		$persona_field = $field_of( 'persona' );

		// 1.4.0 "Custom Fields & Tags" rows.
		$v14 = array();
		if ( ! empty( $connection['custom_fields'] ) && is_array( $connection['custom_fields'] ) ) {
			foreach ( $connection['custom_fields'] as $r ) {
				if ( is_array( $r ) && ! empty( $r['field'] ) ) {
					$v14[ (string) $r['field'] ] = $r;
				}
			}
		}

		$rows = array();
		foreach ( $fields as $f ) {
			$key  = (string) $f['key'];
			$type = isset( $f['type'] ) ? (string) $f['type'] : '';
			$row  = self::blank_row( $key );
			$old  = isset( $v14[ $key ] ) ? $v14[ $key ] : array();

			$role = array_search( $key, $role_field, true );
			if ( false !== $role ) {
				$row['send_as'] = $role;
			} elseif ( isset( $old_custom[ $key ] ) ) {
				$row['send_as'] = 'custom';
				$row['key']     = $old_custom[ $key ];
			} elseif ( ! empty( $old['key'] ) ) {
				$row['send_as'] = 'custom';
				$row['key']     = trim( (string) $old['key'] );
			} elseif ( ! in_array( $type, self::$no_suggest_types, true ) ) {
				$row['send_as']   = 'custom';
				$row['key']       = self::suggest_key( $f['label'] );
				$row['suggested'] = 1;
			}

			if ( ! empty( $old['tag'] ) ) {
				// 1.4.0 tag labels defaulted to the field label; tags are now just the answer.
				$row['tag'] = 1;
			}
			if ( '' !== $persona_field && $persona_field === $key ) {
				$row['tag']       = 1;
				$row['tag_label'] = 'Persona';
			}

			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Connection-wide extras (webinar name, page name, ad tracking), with
	 * old-format connections converted.
	 *
	 * @param array $connection Saved connection (may be empty).
	 * @return array{webinar_name:string,page_name:string,send_utm:int}
	 */
	public static function settings( array $connection ) {
		if ( self::is_current( $connection ) ) {
			return array(
				'webinar_name' => isset( $connection['webinar_name'] ) ? (string) $connection['webinar_name'] : '',
				'page_name'    => isset( $connection['page_name'] ) ? (string) $connection['page_name'] : '',
				'send_utm'     => empty( $connection['send_utm'] ) ? 0 : 1,
			);
		}

		$mappings  = isset( $connection['mappings'] ) && is_array( $connection['mappings'] ) ? $connection['mappings'] : array();
		$static_of = function ( $target ) use ( $mappings ) {
			return isset( $mappings[ $target ]['mode'] ) && 'static' === $mappings[ $target ]['mode'] ? (string) $mappings[ $target ]['value'] : '';
		};

		// Old default for an unsaved UTM row was "auto-capture": only off if every row was cleared.
		$send_utm = 0;
		foreach ( Zaptick_Attribution::$keys as $utm_key ) {
			if ( ! isset( $mappings[ $utm_key ] ) || ! empty( $mappings[ $utm_key ]['mode'] ) ) {
				$send_utm = 1;
				break;
			}
		}

		return array(
			'webinar_name' => $static_of( 'webinarName' ),
			'page_name'    => $static_of( 'page' ),
			'send_utm'     => $send_utm,
		);
	}

	/**
	 * Read the rows posted by the Configure screen.
	 *
	 * @param mixed $raw $_POST['zt_fields'] after wp_unslash().
	 * @return array[]
	 */
	public static function from_post( $raw ) {
		$raw = is_array( $raw ) ? map_deep( $raw, 'sanitize_text_field' ) : array();
		return self::clean_rows( $raw );
	}

	/**
	 * Normalise stored or posted rows.
	 *
	 * @param mixed $rows Rows.
	 * @return array[]
	 */
	/**
	 * "+ Add custom field" rows as posted from the screen.
	 *
	 * @param mixed $raw Raw zt_extra input.
	 * @return array[]
	 */
	public static function extra_from_post( $raw ) {
		$raw = is_array( $raw ) ? map_deep( $raw, 'sanitize_text_field' ) : array();
		return self::clean_extra( $raw );
	}

	/**
	 * Clean "+ Add custom field" rows: each needs a key and a form field.
	 *
	 * @param mixed $rows Rows.
	 * @return array[] Each: key, field.
	 */
	public static function clean_extra( $rows ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key   = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';
			$field = isset( $row['field'] ) ? trim( (string) $row['field'] ) : '';
			if ( '' === $key || '' === $field ) {
				continue;
			}
			$out[] = array(
				'key'   => $key,
				'field' => $field,
			);
		}
		return $out;
	}

	public static function clean_rows( $rows ) {
		$choices = array_keys( self::choices() );
		$out     = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['field'] ) || '' === (string) $row['field'] ) {
				continue;
			}
			$send_as = isset( $row['send_as'] ) ? (string) $row['send_as'] : '';
			$key     = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';
			if ( 0 === strpos( $send_as, 'cf:' ) ) {
				// A custom field picked from the account's list.
				$key     = trim( substr( $send_as, 3 ) );
				$send_as = '' !== $key ? 'custom' : '';
			}
			$out[] = array(
				'field'     => (string) $row['field'],
				'send_as'   => in_array( $send_as, $choices, true ) ? $send_as : '',
				'key'       => $key,
				'tag'       => empty( $row['tag'] ) ? 0 : 1,
				'tag_label' => isset( $row['tag_label'] ) ? trim( (string) $row['tag_label'] ) : '',
			);
		}
		return $out;
	}

	/**
	 * @param string $field Form field key.
	 * @return array
	 */
	private static function blank_row( $field ) {
		return array(
			'field'     => (string) $field,
			'send_as'   => '',
			'key'       => '',
			'tag'       => 0,
			'tag_label' => '',
		);
	}

	/**
	 * Zaptick-style key from a label: lower case, spaces to underscores
	 * ("Your City" -> "your_city", "Which class?" -> "which_class?").
	 *
	 * @param string $label Field label.
	 * @return string
	 */
	public static function suggest_key( $label ) {
		$label = trim( wp_strip_all_tags( (string) $label ) );
		$label = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label, 'UTF-8' ) : strtolower( $label );
		return (string) preg_replace( '/\s+/u', '_', $label );
	}

	/**
	 * Guess which form field holds the name / email / phone.
	 *
	 * @param string $target name, email or phone.
	 * @param array  $fields Detected fields.
	 * @return string Field key, or ''.
	 */
	public static function guess_field( $target, array $fields ) {
		$rules = array(
			'email' => array(
				'types'   => array( 'input_email', 'email' ),
				'pattern' => '/e-?mail/i',
			),
			'phone' => array(
				'types'   => array( 'phone', 'tel' ),
				'pattern' => '/phone|mobile|whats\s*app|contact\s*n(o|umber)|\btel\b/i',
			),
			'name'  => array(
				'types'   => array( 'input_name', 'name' ),
				'pattern' => '/\bname\b|your-name/i',
			),
		);
		if ( ! isset( $rules[ $target ] ) ) {
			return '';
		}
		$rule = $rules[ $target ];

		foreach ( $fields as $f ) {
			if ( isset( $f['type'] ) && in_array( $f['type'], $rule['types'], true ) ) {
				return (string) $f['key'];
			}
		}
		foreach ( $fields as $f ) {
			$text = $f['key'] . ' ' . $f['label'];
			if ( 'name' === $target && preg_match( '/e-?mail|user\s*name/i', $text ) ) {
				continue;
			}
			if ( preg_match( $rule['pattern'], $text ) ) {
				return (string) $f['key'];
			}
		}
		return '';
	}
}
