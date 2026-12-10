<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every "form source" (CF7, WPForms, Elementor, etc.) implements this.
 * This is the contract that keeps the plugin pluggable: adding support
 * for a new form-builder later never requires touching the admin UI code.
 */
interface Zaptick_Detector_Interface {

	/**
	 * Unique machine-readable key for this source, e.g. 'cf7', 'gravityforms'.
	 *
	 * @return string
	 */
	public function get_key();

	/**
	 * Human-readable label shown in the admin table, e.g. 'Contact Form 7'.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Whether the underlying plugin/feature is active on this site.
	 *
	 * @return bool
	 */
	public function is_active();

	/**
	 * Return a flat list of forms found for this source.
	 * Each item MUST be an array with at least:
	 *   'id'     => (string|int) unique id of the form within its source
	 *   'title'  => (string) form name/title
	 *   'source' => (string) the get_key() value (added automatically by the registry)
	 *
	 * Implementations may add extra keys (e.g. 'post_id', 'element_id') that
	 * will be needed later when pulling fields for a specific form.
	 *
	 * @return array
	 */
	public function get_forms();

	/**
	 * Return the fields belonging to one specific form from this source.
	 * The 'key' of each field MUST be the exact same key that hook_submission()
	 * uses for that field's value in its normalized $fields array — the whole
	 * mapping UI depends on those two lining up.
	 *
	 * Each item: array( 'key' => string, 'label' => string, 'type' => string )
	 *
	 * @param string|int $form_id
	 * @return array
	 */
	public function get_fields( $form_id );

	/**
	 * Hook into this source's native "form submitted" action and, whenever it
	 * fires, call $callback( $form_id, $normalized_fields ) where
	 * $normalized_fields is a flat [ field_key => value ] array using the same
	 * keys as get_fields().
	 *
	 * Implementations should fail silently (never fatal) if the source's
	 * expected classes/functions are missing.
	 *
	 * @param callable $callback function( $form_id, array $fields )
	 * @return void
	 */
	public function hook_submission( callable $callback );
}
