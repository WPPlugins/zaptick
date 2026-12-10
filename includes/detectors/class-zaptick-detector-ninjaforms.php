<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Detector_NinjaForms implements Zaptick_Detector_Interface {

	public function get_key() {
		return 'ninjaforms';
	}

	public function get_label() {
		return 'Ninja Forms';
	}

	public function is_active() {
		return function_exists( 'Ninja_Forms' );
	}

	public function get_forms() {
		if ( ! $this->is_active() ) {
			return array();
		}

		$forms   = array();
		$nf_forms = Ninja_Forms()->form()->get_forms();

		if ( empty( $nf_forms ) ) {
			return array();
		}

		foreach ( $nf_forms as $nf_form ) {
			$title = $nf_form->get_setting( 'title' );
			$forms[] = array(
				'id'    => $nf_form->get_id(),
				'title' => $title ? $title : sprintf( 'Ninja Form #%d', $nf_form->get_id() ),
			);
		}

		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! $this->is_active() ) {
			return array();
		}

		$nf_fields = Ninja_Forms()->form( $form_id )->get_fields();
		if ( empty( $nf_fields ) ) {
			return array();
		}

		$fields = array();

		foreach ( $nf_fields as $field ) {
			$type = $field->get_setting( 'type' );
			if ( in_array( $type, array( 'html', 'hr', 'submit' ), true ) ) {
				continue;
			}

			$label = $field->get_setting( 'label' );

			$fields[] = array(
				'key'   => (string) $field->get_id(),
				'label' => $label ? $label : ( 'Field ' . $field->get_id() ),
				'type'  => $type,
			);
		}

		return $fields;
	}

	public function hook_submission( callable $callback ) {
		if ( ! $this->is_active() ) {
			return;
		}

		add_action(
			'ninja_forms_after_submission',
			function ( $form_data ) use ( $callback ) {
				$normalized = array();
				foreach ( (array) $form_data['fields'] as $field ) {
					$normalized[ (string) $field['id'] ] = isset( $field['value'] ) ? $field['value'] : '';
				}
				$callback( $form_data['form_id'], $normalized );
			}
		);
	}
}
