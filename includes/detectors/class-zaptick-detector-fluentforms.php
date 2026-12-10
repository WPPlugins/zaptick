<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fluent Forms (free + Pro).
 *
 * Form definitions live as JSON in {prefix}fluentform_forms.form_fields. Each
 * field keeps its machine name in attributes.name (NOT a top-level "name"), its
 * label in settings.label / settings.admin_field_label, and layout containers
 * nest fields under columns[].fields. Name and Address fields are groups whose
 * parts live under "fields" and are submitted as nested arrays, e.g.
 * names[first_name], names[last_name].
 */
class Zaptick_Detector_FluentForms implements Zaptick_Detector_Interface {

	/**
	 * Elements that never carry a submitted value.
	 *
	 * @var string[]
	 */
	private static $skip_elements = array(
		'section_break',
		'custom_html',
		'html',
		'form_step',
		'shortcode',
		'action_hook',
		'recaptcha',
		'hcaptcha',
		'turnstile',
		'save_progress_button',
		'custom_submit_button',
	);

	/**
	 * Group elements whose parts are submitted as a nested array.
	 *
	 * @var string[]
	 */
	private static $group_elements = array( 'input_name', 'address' );

	/**
	 * Submissions already passed on in this request. Fluent Forms fires both the
	 * legacy and the current "submission inserted" hook for one submission.
	 *
	 * @var array
	 */
	private static $seen = array();

	public function get_key() {
		return 'fluentforms';
	}

	public function get_label() {
		return 'Fluent Forms';
	}

	public function is_active() {
		return defined( 'FLUENTFORM' ) || class_exists( '\FluentForm\App\Models\Form' );
	}

	/**
	 * @return string
	 */
	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'fluentform_forms';
	}

	public function get_forms() {
		if ( ! $this->is_active() ) {
			return array();
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- list is cached by Zaptick_Form_Detector.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, title FROM %i ORDER BY id DESC', $this->table() ),
			ARRAY_A
		);

		$forms = array();
		foreach ( (array) $rows as $row ) {
			$forms[] = array(
				'id'    => (int) $row['id'],
				'title' => '' !== (string) $row['title'] ? (string) $row['title'] : sprintf( 'Fluent Form #%d', (int) $row['id'] ),
			);
		}
		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! $this->is_active() ) {
			return array();
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin screen, always read the live form.
		$json = $wpdb->get_var(
			$wpdb->prepare( 'SELECT form_fields FROM %i WHERE id = %d', $this->table(), (int) $form_id )
		);

		return self::parse_fields( (string) $json );
	}

	/**
	 * Turn a form_fields JSON string into the mapping list.
	 * Public + static so it can be tested without a database.
	 *
	 * @param string $json form_fields column value.
	 * @return array
	 */
	public static function parse_fields( $json ) {
		$decoded = json_decode( (string) $json, true );
		if ( ! is_array( $decoded ) || empty( $decoded['fields'] ) || ! is_array( $decoded['fields'] ) ) {
			return array();
		}

		$fields = array();
		self::collect_fields( $decoded['fields'], $fields );
		return array_values( $fields );
	}

	/**
	 * Walk the field tree (containers can nest columns of fields).
	 *
	 * @param array $elements Field definitions.
	 * @param array $fields   Accumulator keyed by field key.
	 */
	private static function collect_fields( $elements, array &$fields ) {
		foreach ( (array) $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( ! empty( $element['columns'] ) && is_array( $element['columns'] ) ) {
				foreach ( $element['columns'] as $column ) {
					if ( is_array( $column ) && ! empty( $column['fields'] ) ) {
						self::collect_fields( $column['fields'], $fields );
					}
				}
				continue;
			}

			$type = isset( $element['element'] ) ? (string) $element['element'] : '';
			if ( in_array( $type, self::$skip_elements, true ) ) {
				continue;
			}

			$name = isset( $element['attributes']['name'] ) ? (string) $element['attributes']['name'] : '';
			if ( '' === $name ) {
				continue;
			}

			$label = self::label_of( $element, $name );

			if ( in_array( $type, self::$group_elements, true ) && ! empty( $element['fields'] ) && is_array( $element['fields'] ) ) {
				// The whole group (e.g. "First Last") is one field.
				$fields[ $name ] = array(
					'key'   => $name,
					'label' => $label,
					'type'  => $type,
				);

				// Its parts get their own rows only when the form shows more than
				// one of them; a single visible part is the same as the whole.
				$parts = array();
				foreach ( $element['fields'] as $sub_key => $sub ) {
					if ( ! is_array( $sub ) || self::is_hidden( $sub ) ) {
						continue;
					}
					$sub_name = ! empty( $sub['attributes']['name'] ) ? (string) $sub['attributes']['name'] : (string) $sub_key;
					$key      = $name . '[' . $sub_name . ']';

					$parts[ $key ] = array(
						'key'   => $key,
						'label' => $label . ' - ' . self::label_of( $sub, $sub_name ),
						'type'  => 'input_name' === $type ? 'name_part' : 'address_part',
					);
				}
				if ( count( $parts ) > 1 ) {
					$fields = array_merge( $fields, $parts );
				}
				continue;
			}

			$fields[ $name ] = array(
				'key'   => $name,
				'label' => $label,
				'type'  => $type,
			);
		}
	}

	/**
	 * Best human label: label, then admin label, then placeholder, then the name.
	 *
	 * @param array  $element  Field definition.
	 * @param string $fallback Used when nothing else is set.
	 * @return string
	 */
	private static function label_of( array $element, $fallback ) {
		$candidates = array(
			isset( $element['settings']['label'] ) ? $element['settings']['label'] : '',
			isset( $element['settings']['admin_field_label'] ) ? $element['settings']['admin_field_label'] : '',
			isset( $element['attributes']['placeholder'] ) ? $element['attributes']['placeholder'] : '',
			isset( $element['settings']['placeholder'] ) ? $element['settings']['placeholder'] : '',
		);
		foreach ( $candidates as $candidate ) {
			if ( ! is_scalar( $candidate ) ) {
				continue;
			}
			$candidate = trim( wp_strip_all_tags( (string) $candidate ) );
			if ( '' !== $candidate && '- Select -' !== $candidate ) {
				return $candidate;
			}
		}
		return (string) $fallback;
	}

	/**
	 * Name/address parts switched off in the form editor.
	 *
	 * @param array $element Sub-field definition.
	 * @return bool
	 */
	private static function is_hidden( array $element ) {
		if ( ! array_key_exists( 'visible', isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array() ) ) {
			return false;
		}
		$visible = $element['settings']['visible'];
		return false === $visible || 0 === $visible || 'false' === $visible || '0' === $visible || 'no' === $visible;
	}

	/**
	 * Flatten submitted data to [ key => string ] using the same keys as get_fields():
	 * names => "First Last", names[first_name] => "First", checkboxes => "a, b".
	 *
	 * @param array $data Submitted form data.
	 * @return array
	 */
	public static function normalize( array $data ) {
		$out = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;

			if ( is_array( $value ) ) {
				$is_assoc = array_keys( $value ) !== range( 0, count( $value ) - 1 );
				if ( $is_assoc ) {
					foreach ( $value as $sub_key => $sub_value ) {
						if ( is_scalar( $sub_value ) ) {
							$out[ $key . '[' . $sub_key . ']' ] = trim( (string) $sub_value );
						}
					}
				}
				$is_name   = $is_assoc && array() !== array_intersect( array_keys( $value ), array( 'first_name', 'middle_name', 'last_name' ) );
				$out[ $key ] = self::join( $value, $is_name ? ' ' : ', ' );
				continue;
			}

			$out[ $key ] = is_scalar( $value ) ? trim( (string) $value ) : '';
		}
		return $out;
	}

	/**
	 * Join a (possibly nested) array of values, skipping blanks.
	 *
	 * @param array  $value Values.
	 * @param string $glue  Separator.
	 * @return string
	 */
	private static function join( array $value, $glue ) {
		$flat = array();
		array_walk_recursive(
			$value,
			function ( $v ) use ( &$flat ) {
				if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
					$flat[] = trim( (string) $v );
				}
			}
		);
		return implode( $glue, $flat );
	}

	public function hook_submission( callable $callback ) {
		if ( ! $this->is_active() ) {
			return;
		}

		$handler = function ( $entry_id, $form_data, $form ) use ( $callback ) {
			if ( is_object( $form ) ) {
				$form_id = (int) $form->id;
			} elseif ( is_array( $form ) && isset( $form['id'] ) ) {
				$form_id = (int) $form['id'];
			} else {
				$form_id = 0;
			}
			if ( ! $form_id ) {
				return;
			}

			$seen_key = $form_id . ':' . (string) $entry_id;
			if ( isset( self::$seen[ $seen_key ] ) ) {
				return;
			}
			self::$seen[ $seen_key ] = true;

			$callback( $form_id, self::normalize( (array) $form_data ) );
		};

		// Current hook (Fluent Forms 5+) and the legacy one for older installs;
		// $seen makes sure a submission is only sent once when both fire.
		add_action( 'fluentform/submission_inserted', $handler, 20, 3 );
		add_action( 'fluentform_submission_inserted', $handler, 20, 3 );
	}
}
