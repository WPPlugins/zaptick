<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Logger {

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'zaptick_logs';
	}

	/**
	 * @param string             $unique_id
	 * @param array              $payload   What we sent.
	 * @param array|WP_Error     $response  Result of wp_remote_post().
	 */
	public static function log( $unique_id, array $payload, $response ) {
		global $wpdb;

		if ( is_wp_error( $response ) ) {
			$status = 0;
			$body   = $response->get_error_message();
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = wp_remote_retrieve_body( $response );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin's own log table.
		$wpdb->insert(
			self::table_name(),
			array(
				'unique_id'      => $unique_id,
				'request_body'   => wp_json_encode( $payload ),
				'response_code'  => $status,
				'response_body'  => is_string( $body ) ? substr( $body, 0, 2000 ) : wp_json_encode( $body ),
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s' )
		);

		// Keep the table tidy — only the most recent 200 rows per connection are needed for debugging.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own log table, write path.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE unique_id = %s AND id NOT IN (
					SELECT id FROM ( SELECT id FROM %i WHERE unique_id = %s ORDER BY id DESC LIMIT 200 ) t
				)',
				self::table_name(),
				$unique_id,
				self::table_name(),
				$unique_id
			)
		);
	}

	/**
	 * The latest delivery of every form, in one query (for the forms list).
	 *
	 * @return array unique_id => [ response_code, created_at ]
	 */
	public static function last_per_form() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own log table, admin-only view.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.unique_id, l.response_code, l.created_at FROM %i l
				INNER JOIN ( SELECT MAX(id) AS id FROM %i GROUP BY unique_id ) m ON l.id = m.id',
				self::table_name(),
				self::table_name()
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['unique_id'] ] = $row;
		}
		return $out;
	}

	/**
	 * @param string $unique_id
	 * @param int    $limit
	 * @return array
	 */
	public static function get_recent( $unique_id, $limit = 10 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own log table, admin-only view.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE unique_id = %s ORDER BY id DESC LIMIT %d',
				self::table_name(),
				$unique_id,
				$limit
			),
			ARRAY_A
		);
	}
}
