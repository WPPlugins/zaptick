<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Detector_CF7 implements Zaptick_Detector_Interface {

	public function get_key() {
		return 'cf7';
	}

	public function get_label() {
		return 'Contact Form 7';
	}

	public function is_active() {
		return class_exists( 'WPCF7_ContactForm' );
	}

	public function get_forms() {
		if ( ! $this->is_active() ) {
			return array();
		}

		$forms = array();

		// find() with no args returns all published contact forms.
		$cf7_forms = WPCF7_ContactForm::find();

		foreach ( $cf7_forms as $cf7_form ) {
			$forms[] = array(
				'id'      => $cf7_form->id(),
				'title'   => $cf7_form->title(),
				'post_id' => $cf7_form->id(), // CF7 forms are stored as posts; id() is the post ID.
			);
		}

		return $forms;
	}

	public function get_fields( $form_id ) {
		if ( ! $this->is_active() ) {
			return array();
		}

		$contact_form = wpcf7_contact_form( $form_id );
		if ( ! $contact_form ) {
			return array();
		}

		$fields = array();

		// CF7 has no separate "labels" — tag names double as both the field
		// key and the display name, e.g. [text* your-name] -> "your-name".
		foreach ( $contact_form->scan_form_tags() as $tag ) {
			if ( empty( $tag->name ) ) {
				continue;
			}

			$fields[ $tag->name ] = array(
				'key'   => $tag->name,
				'label' => ucwords( str_replace( array( '-', '_' ), ' ', $tag->name ) ),
				'type'  => $tag->basetype,
			);
		}

		return array_values( $fields );
	}

	public function hook_submission( callable $callback ) {
		if ( ! $this->is_active() ) {
			return;
		}

		$handler = function ( $contact_form ) use ( $callback ) {
			$submission = WPCF7_Submission::get_instance();
			if ( ! $submission ) {
				return;
			}
			$callback( $contact_form->id(), (array) $submission->get_posted_data() );
		};

		// A valid, non-spam submission ends in exactly one of these. Hooking only
		// "mail_sent" would drop every lead whenever the site's email fails.
		add_action( 'wpcf7_mail_sent', $handler );
		add_action( 'wpcf7_mail_failed', $handler );
	}
}
