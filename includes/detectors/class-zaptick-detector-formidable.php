<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Detector_Formidable implements Zaptick_Detector_Interface {

	public function get_key() {
		return 'formidable';
	}

	public function get_label() {
		return 'Formidable Forms';
	}

	public function is_active() {
		return class_exists( 'FrmForm' );
	}

	public function get_forms() {
		if ( ! $this->is_active() ) {
			return array();
		}

		$forms    = array();
		$frm_forms = FrmForm::get_published_forms();

		if ( empty( $frm_forms ) ) {
			return array();
		}

		foreach ( $frm_forms as $frm_form ) {
			$forms[] = array(
				'id'    => $frm_form->id,
				'title' => $frm_form->name,
			);
		}

		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! $this->is_active() || ! class_exists( 'FrmField' ) ) {
			return array();
		}

		$frm_fields = FrmField::get_all_for_form( $form_id );
		if ( empty( $frm_fields ) ) {
			return array();
		}

		$fields = array();

		foreach ( $frm_fields as $field ) {
			if ( in_array( $field->type, array( 'html', 'divider', 'break', 'end_divider' ), true ) ) {
				continue;
			}

			$fields[] = array(
				'key'   => (string) $field->id,
				'label' => $field->name ? $field->name : ( 'Field ' . $field->id ),
				'type'  => $field->type,
			);
		}

		return $fields;
	}

	public function hook_submission( callable $callback ) {
		if ( ! $this->is_active() || ! class_exists( 'FrmEntryMeta' ) ) {
			return;
		}

		add_action(
			'frm_after_create_entry',
			function ( $entry_id, $form_id ) use ( $callback ) {
				$meta       = FrmEntryMeta::get_entry_meta( $entry_id );
				$normalized = array();
				foreach ( (array) $meta as $meta_row ) {
					$normalized[ (string) $meta_row->field_id ] = $meta_row->meta_value;
				}
				$callback( $form_id, $normalized );
			},
			30,
			2
		);
	}
}
