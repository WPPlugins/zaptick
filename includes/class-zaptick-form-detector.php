<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registry. Holds every registered detector and knows how to
 * merge their results into one normalized list the admin UI can render
 * without caring where each form actually came from.
 */
class Zaptick_Form_Detector {

	/** @var Zaptick_Detector_Interface[] */
	private $detectors = array();

	/**
	 * @param Zaptick_Detector_Interface $detector
	 */
	public function register( Zaptick_Detector_Interface $detector ) {
		$this->detectors[ $detector->get_key() ] = $detector;
	}

	/**
	 * @return Zaptick_Detector_Interface[]
	 */
	public function get_detectors() {
		return $this->detectors;
	}

	/**
	 * Only the detectors whose underlying plugin is actually active.
	 *
	 * @return Zaptick_Detector_Interface[]
	 */
	public function get_active_detectors() {
		return array_filter(
			$this->detectors,
			function ( Zaptick_Detector_Interface $detector ) {
				return $detector->is_active();
			}
		);
	}

	/**
	 * Pull every form from every active source into one flat, normalized array.
	 * Cached for the duration of the request (transient cache below adds a
	 * short-lived cross-request cache since scanning Elementor content can be
	 * relatively expensive on large sites).
	 *
	 * @param bool $force_refresh Bypass the transient cache.
	 * @return array
	 */
	public function get_all_forms( $force_refresh = false ) {
		$cache_key = 'zaptick_all_forms_cache';

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$all_forms = array();

		foreach ( $this->get_active_detectors() as $detector ) {
			try {
				$forms = (array) $detector->get_forms();
			} catch ( Throwable $e ) {
				// Never let one broken/incompatible source take down the whole list.
				$forms = array();
			}

			foreach ( $forms as $form ) {
				$form['source']       = $detector->get_key();
				$form['source_label'] = $detector->get_label();

				// A globally-unique key the admin UI / future field-loader can rely on.
				$form['unique_id'] = $detector->get_key() . ':' . $form['id'];

				$all_forms[] = $form;
			}
		}

		set_transient( $cache_key, $all_forms, HOUR_IN_SECONDS );

		return $all_forms;
	}

	/**
	 * Clear the cached form list (call after saving a form, switching a
	 * builder plugin on/off, etc.).
	 */
	public function clear_cache() {
		delete_transient( 'zaptick_all_forms_cache' );
	}
}
