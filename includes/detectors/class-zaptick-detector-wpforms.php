<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Detector_WPForms implements Zaptick_Detector_Interface {

	public function get_key() {
		return 'wpforms';
	}

	public function get_label() {
		return 'WPForms';
	}

	public function is_active() {
		return function_exists( 'wpforms' );
	}

	public function get_forms() {
		if ( ! function_exists( 'wpforms' ) ) {
			return array();
		}

		$forms = array();

		// wpforms()->form is the object handler for the wpforms post type.
		$wpforms_posts = wpforms()->form->get(
			'',
			array(
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);

		if ( empty( $wpforms_posts ) ) {
			return array();
		}

		foreach ( $wpforms_posts as $post ) {
			$forms[] = array(
				'id'      => $post->ID,
				'title'   => $post->post_title,
				'post_id' => $post->ID,
			);
		}

		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! function_exists( 'wpforms' ) ) {
			return array();
		}

		$form_obj = wpforms()->form->get( $form_id );
		if ( ! $form_obj || empty( $form_obj->post_content ) ) {
			return array();
		}

		$form_data = wpforms_decode( $form_obj->post_content );
		if ( empty( $form_data['fields'] ) ) {
			return array();
		}

		$fields = array();

		foreach ( $form_data['fields'] as $field ) {
			if ( 'html' === $field['type'] || 'divider' === $field['type'] ) {
				continue;
			}

			$fields[] = array(
				'key'   => (string) $field['id'],
				'label' => ! empty( $field['label'] ) ? $field['label'] : ( 'Field ' . $field['id'] ),
				'type'  => $field['type'],
			);
		}

		return $fields;
	}

	public function hook_submission( callable $callback ) {
		if ( ! function_exists( 'wpforms' ) ) {
			return;
		}

		add_action(
			'wpforms_process_complete',
			function ( $fields, $entry, $form_data, $entry_id ) use ( $callback ) {
				$normalized = array();
				foreach ( (array) $fields as $field ) {
					$normalized[ (string) $field['id'] ] = isset( $field['value'] ) ? $field['value'] : '';
				}
				$callback( $form_data['id'], $normalized );
			},
			10,
			4
		);
	}
}
