<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Detector_GravityForms implements Zaptick_Detector_Interface {

	public function get_key() {
		return 'gravityforms';
	}

	public function get_label() {
		return 'Gravity Forms';
	}

	public function is_active() {
		return class_exists( 'GFAPI' );
	}

	public function get_forms() {
		if ( ! $this->is_active() ) {
			return array();
		}

		$forms     = array();
		$gf_forms  = GFAPI::get_forms(); // active forms only by default.

		foreach ( $gf_forms as $gf_form ) {
			$forms[] = array(
				'id'    => $gf_form['id'],
				'title' => $gf_form['title'],
			);
		}

		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! $this->is_active() ) {
			return array();
		}

		$form = GFAPI::get_form( $form_id );
		if ( ! $form || empty( $form['fields'] ) ) {
			return array();
		}

		$fields = array();

		foreach ( $form['fields'] as $field ) {
			// Skip layout-only fields that never carry a submitted value.
			if ( in_array( $field->type, array( 'page', 'section', 'html' ), true ) ) {
				continue;
			}

			$label = $field->label ? $field->label : ( $field->adminLabel ? $field->adminLabel : ( 'Field ' . $field->id ) );

			$fields[] = array(
				'key'   => (string) $field->id,
				'label' => $label,
				'type'  => $field->type,
			);
		}

		return $fields;
	}

	public function hook_submission( callable $callback ) {
		if ( ! $this->is_active() ) {
			return;
		}

		add_action(
			'gform_after_submission',
			function ( $entry, $form ) use ( $callback ) {
				$normalized = array();

				foreach ( $form['fields'] as $field ) {
					// get_value_export() merges multi-input fields (name, address,
					// checkboxes) into one readable value, keyed the same way
					// get_fields() keys them — this keeps mapping consistent.
					$normalized[ (string) $field->id ] = $field->get_value_export( $entry, '', true );
				}

				$callback( $form['id'], $normalized );
			},
			10,
			2
		);
	}
}
