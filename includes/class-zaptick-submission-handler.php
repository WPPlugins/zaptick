<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The live wire: for every active form source, listens for a real
 * submission, checks whether that specific form has a saved (and active)
 * connection, and if so builds + sends the payload.
 */
class Zaptick_Submission_Handler {

	/** @var Zaptick_Form_Detector */
	private $detector;

	public function __construct( Zaptick_Form_Detector $detector ) {
		$this->detector = $detector;
		add_action( 'init', array( $this, 'hook_all_sources' ), 20 );
	}

	public function hook_all_sources() {
		foreach ( $this->detector->get_active_detectors() as $source_detector ) {
			$source_key = $source_detector->get_key();

			$source_detector->hook_submission(
				function ( $form_id, array $fields ) use ( $source_key ) {
					$this->handle( $source_key, $form_id, $fields );
				}
			);
		}
	}

	/**
	 * @param string     $source
	 * @param string|int $form_id
	 * @param array      $fields
	 */
	private function handle( $source, $form_id, array $fields ) {
		$unique_id = $source . ':' . $form_id;

		$connection = Zaptick_Connections::get( $unique_id );
		if ( ! $connection || empty( $connection['active'] ) ) {
			return;
		}
		$connection = Zaptick_Account::resolve( $connection );

		$payload = Zaptick_Payload_Builder::build( $connection, $fields );

		// Payload is built now (attribution reads this request's cookie/referer),
		// but delivered in the background so the visitor's form submits instantly.
		Zaptick_Sender::queue( $connection, $payload );
	}
}
