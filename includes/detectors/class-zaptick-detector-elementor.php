<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor's own "Form" widget (Elementor Pro) doesn't store forms in a
 * dedicated table like CF7/GF/etc. Each form lives as a JSON blob inside
 * the _elementor_data post meta of whatever page/post it was built on.
 * So detecting these means scanning that meta for widgetType => 'form'.
 */
class Zaptick_Detector_Elementor implements Zaptick_Detector_Interface {

	public function get_key() {
		return 'elementor';
	}

	public function get_label() {
		return 'Elementor Forms';
	}

	public function is_active() {
		return did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' );
	}

	public function get_forms() {
		if ( ! $this->is_active() ) {
			return array();
		}

		global $wpdb;

		$forms = array();

		// Only posts whose Elementor data actually contains a Form widget, across all
		// post types (pages, posts, and Elementor templates used as popups/headers/etc).
		// Revisions and autosaves also carry _elementor_data; they are skipped so each
		// form is listed once, under the real page ID that live submissions report.
		// The result is cached by Zaptick_Form_Detector (transient).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = '_elementor_data'
				 AND pm.meta_value LIKE %s
				 AND p.post_type NOT IN ( 'revision', 'nav_menu_item' )
				 AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )",
				'%' . $wpdb->esc_like( '"widgetType":"form"' ) . '%'
			)
		);

		if ( empty( $post_ids ) ) {
			return array();
		}

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}

			$raw_data = get_post_meta( $post_id, '_elementor_data', true );
			$elements = json_decode( $raw_data, true );

			if ( empty( $elements ) || ! is_array( $elements ) ) {
				continue;
			}

			$form_widgets = array();
			$this->find_form_widgets( $elements, $form_widgets );

			foreach ( $form_widgets as $widget ) {
				$settings   = isset( $widget['settings'] ) ? $widget['settings'] : array();
				$form_name  = ! empty( $settings['form_name'] ) ? $settings['form_name'] : 'Untitled Elementor Form';

				$forms[] = array(
					// Composite id: without a widget id alone we could collide across pages,
					// so scope it to the page it lives on.
					'id'         => $post_id . '_' . $widget['id'],
					'title'      => $form_name . ' (on "' . $post->post_title . '")',
					'post_id'    => $post_id,
					'element_id' => $widget['id'],
				);
			}
		}

		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! $this->is_active() ) {
			return array();
		}

		// $form_id here is our composite "{post_id}_{widget_id}" from get_forms().
		$parts = explode( '_', $form_id, 2 );
		if ( count( $parts ) !== 2 ) {
			return array();
		}
		list( $post_id, $widget_id ) = $parts;

		$raw_data = get_post_meta( $post_id, '_elementor_data', true );
		$elements = json_decode( $raw_data, true );
		if ( empty( $elements ) ) {
			return array();
		}

		$found = array();
		$this->find_form_widgets( $elements, $found );

		foreach ( $found as $widget ) {
			if ( $widget['id'] !== $widget_id ) {
				continue;
			}

			$field_defs = isset( $widget['settings']['form_fields'] ) ? $widget['settings']['form_fields'] : array();
			$fields     = array();

			foreach ( $field_defs as $field_def ) {
				// Elementor keys submitted values by 'custom_id' when the site owner
				// set one, otherwise by an auto-generated id we can't reliably
				// predict from the JSON alone. We fall back to custom_id or the raw
				// field id Elementor stores, and flag it clearly in the label so the
				// mapping is easy to sanity-check against a real test submission.
				$key = ! empty( $field_def['custom_id'] ) ? $field_def['custom_id'] : $field_def['_id'];

				$fields[] = array(
					'key'   => $key,
					'label' => ! empty( $field_def['field_label'] ) ? $field_def['field_label'] : $key,
					'type'  => isset( $field_def['field_type'] ) ? $field_def['field_type'] : 'text',
				);
			}

			return $fields;
		}

		return array();
	}

	public function hook_submission( callable $callback ) {
		if ( ! $this->is_active() ) {
			return;
		}

		add_action(
			'elementor_pro/forms/new_record',
			function ( $record, $handler ) use ( $callback ) {
				$raw_fields = $record->get( 'fields' );
				$normalized = array();
				foreach ( (array) $raw_fields as $id => $field ) {
					$normalized[ (string) $id ] = isset( $field['value'] ) ? $field['value'] : '';
				}

				$widget_id = (string) $record->get_form_settings( 'id' );
				if ( '' === $widget_id ) {
					return;
				}

				$callback( self::resolve_form_id( $record, $handler, $widget_id ), $normalized );
			},
			10,
			2
		);
	}

	/**
	 * Work out the "{post_id}_{widget_id}" id that get_forms() listed this form under.
	 *
	 * Elementor Pro puts the post that holds the form (the page, or the template when
	 * the form sits in a popup/header/template) in the form setting "form_post_id".
	 * If no saved connection matches that id (e.g. a global widget), fall back to a
	 * saved Elementor connection for the same widget ID, which is unique per form.
	 *
	 * @param object $record    Elementor Pro form record.
	 * @param object $handler   Elementor Pro ajax handler.
	 * @param string $widget_id Form widget ID.
	 * @return string
	 */
	private static function resolve_form_id( $record, $handler, $widget_id ) {
		$post_id = (int) $record->get_form_settings( 'form_post_id' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only; Elementor Pro has already verified this submission.
		if ( ! $post_id && isset( $_POST['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_POST['post_id'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! $post_id && is_object( $handler ) && method_exists( $handler, 'get_current_page_id' ) ) {
			$post_id = (int) $handler->get_current_page_id();
		}

		$form_id = $post_id . '_' . $widget_id;
		if ( $post_id && Zaptick_Connections::get( 'elementor:' . $form_id ) ) {
			return $form_id;
		}

		$suffix = '_' . $widget_id;
		foreach ( array_keys( Zaptick_Connections::get_all() ) as $unique_id ) {
			$unique_id = (string) $unique_id;
			if ( 0 === strpos( $unique_id, 'elementor:' ) && substr( $unique_id, -strlen( $suffix ) ) === $suffix ) {
				return substr( $unique_id, strlen( 'elementor:' ) );
			}
		}

		return $form_id;
	}

	/**
	 * Recursively walk Elementor's nested element tree (sections > columns >
	 * widgets, at arbitrary depth) collecting any widget of type 'form'.
	 *
	 * @param array $elements Elementor element tree.
	 * @param array $found    Accumulator, passed by reference.
	 */
	private function find_form_widgets( $elements, array &$found ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['widgetType'] ) && 'form' === $element['widgetType'] ) {
				$found[] = $element;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->find_form_widgets( $element['elements'], $found );
			}
		}
	}
}
