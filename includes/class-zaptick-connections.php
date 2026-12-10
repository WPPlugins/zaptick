<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connections are keyed by the form's unique_id (e.g. "gravityforms:7") and
 * stored as one option. Fine for the realistic scale here (tens of forms per
 * site); the logger below uses a real table since delivery volume is higher.
 */
class Zaptick_Connections {

	const OPTION_KEY = 'zaptick_connections';

	/**
	 * @return array All connections, keyed by unique_id.
	 */
	public static function get_all() {
		$all = get_option( self::OPTION_KEY, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * @param string $unique_id
	 * @return array|null
	 */
	public static function get( $unique_id ) {
		$all = self::get_all();
		return isset( $all[ $unique_id ] ) ? $all[ $unique_id ] : null;
	}

	/**
	 * @param string $unique_id
	 * @param array  $data
	 */
	public static function save( $unique_id, array $data ) {
		$all                 = self::get_all();
		$data['unique_id']   = $unique_id;
		$data['updated_at']  = current_time( 'mysql' );
		$all[ $unique_id ]   = $data;
		update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * @param string $unique_id
	 */
	public static function delete( $unique_id ) {
		$all = self::get_all();
		unset( $all[ $unique_id ] );
		update_option( self::OPTION_KEY, $all, false );
	}
}
