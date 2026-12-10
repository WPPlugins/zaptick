<?php
/**
 * Install / upgrade routines.
 *
 * @package Zaptick
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the delivery-log table and migrates settings from older builds.
 */
class Zaptick_Installer {

	const DB_VERSION_OPTION = 'zaptick_db_version';

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::create_table();
		self::migrate_legacy_options();
		// Form/field detection can change between versions: rebuild the cached form list.
		delete_transient( 'zaptick_all_forms_cache' );
		update_option( self::DB_VERSION_OPTION, ZAPTICK_VERSION, true );
	}

	/**
	 * Runs on every load; does work only when the stored version differs, so
	 * updates that don't trigger the activation hook still get the table and migration.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) === ZAPTICK_VERSION ) {
			return;
		}
		self::activate();
	}

	/**
	 * Create (or update) the delivery log table.
	 */
	private static function create_table() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'zaptick_logs';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unique_id VARCHAR(191) NOT NULL,
			request_body LONGTEXT NULL,
			response_code SMALLINT NOT NULL DEFAULT 0,
			response_body LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY unique_id (unique_id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Builds before 1.3.0 stored settings under "wpfc_" option names.
	 * Copy them across once so existing connections keep working. The old
	 * options are left in place (the older build may still be installed).
	 */
	private static function migrate_legacy_options() {
		$map = array(
			'wpfc_connections' => 'zaptick_connections',
			'wpfc_settings'    => 'zaptick_settings',
		);
		foreach ( $map as $old => $new ) {
			$old_value = get_option( $old, null );
			if ( null !== $old_value && false === get_option( $new, false ) ) {
				add_option( $new, $old_value, '', 'wpfc_settings' === $old ? 'yes' : 'no' );
			}
		}
	}
}
