<?php
/**
 * Plugin Name:       Zaptick
 * Description:       Send leads from any WordPress form (Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable, Elementor) to Zaptick, with UTM and ad click ID attribution.
 * Version:           2.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Zaptick
 * Author URI:        https://zaptick.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zaptick
 */

// Block direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------
define( 'ZAPTICK_VERSION', '2.1.1' );
define( 'ZAPTICK_PLUGIN_FILE', __FILE__ );
define( 'ZAPTICK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZAPTICK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ZAPTICK_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// ---------------------------------------------------------------------
// Autoload / includes
// ---------------------------------------------------------------------
require_once ZAPTICK_PLUGIN_DIR . 'includes/interface-zaptick-detector.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-form-detector.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-helpers.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-connections.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-attribution.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-field-rows.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-account.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-payload-builder.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-logger.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-sender.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-submission-handler.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-installer.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/class-zaptick-admin.php';

require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-cf7.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-wpforms.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-gravityforms.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-ninjaforms.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-fluentforms.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-formidable.php';
require_once ZAPTICK_PLUGIN_DIR . 'includes/detectors/class-zaptick-detector-elementor.php';

/**
 * Main plugin bootstrap class.
 * Kept intentionally thin: it just wires the detector registry to the admin UI.
 */
final class Zaptick_Plugin {

	/** @var Zaptick_Plugin|null */
	private static $instance = null;

	/** @var Zaptick_Form_Detector */
	public $detector;

	/** @var Zaptick_Admin */
	public $admin;

	/** @var Zaptick_Submission_Handler */
	public $submission_handler;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->detector = new Zaptick_Form_Detector();

		// UTM / click-ID capture + optional Zaptick Pixel on the front end.
		Zaptick_Attribution::init();
		Zaptick_Sender::init();
		$this->register_detectors();

		// Runs on every request (front-end included) so real form submissions
		// on the public site are caught, not just admin page loads.
		$this->submission_handler = new Zaptick_Submission_Handler( $this->detector );

		if ( is_admin() ) {
			$this->admin = new Zaptick_Admin( $this->detector );
		}
	}

	/**
	 * Register one detector instance per supported form plugin.
	 * Adding support for a new form plugin later = add one line here.
	 */
	private function register_detectors() {
		$this->detector->register( new Zaptick_Detector_CF7() );
		$this->detector->register( new Zaptick_Detector_WPForms() );
		$this->detector->register( new Zaptick_Detector_GravityForms() );
		$this->detector->register( new Zaptick_Detector_NinjaForms() );
		$this->detector->register( new Zaptick_Detector_FluentForms() );
		$this->detector->register( new Zaptick_Detector_Formidable() );
		$this->detector->register( new Zaptick_Detector_Elementor() );
	}
}

/**
 * Boot the plugin once all plugins are loaded, so detectors can reliably
 * check class_exists()/function_exists() for other form plugins.
 */
function zaptick_run() {
	return Zaptick_Plugin::instance();
}
add_action( 'plugins_loaded', 'zaptick_run' );
add_action( 'plugins_loaded', array( 'Zaptick_Installer', 'maybe_upgrade' ), 5 );

register_activation_hook( __FILE__, array( 'Zaptick_Installer', 'activate' ) );
