<?php
/**
 * Delivers payloads to the destination platform.
 *
 * @package Zaptick
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends lead payloads. Live form submissions are sent in the background so the
 * visitor never waits on the remote API:
 *
 *  1. Preferred: the payload is held until PHP's shutdown, the response is
 *     flushed to the visitor (fastcgi_finish_request / litespeed_finish_request),
 *     and only then is the HTTP request made.
 *  2. Fallback (servers without either function): the send is scheduled as a
 *     one-off WP-Cron event and cron is spawned immediately.
 */
class Zaptick_Sender {

	const CRON_HOOK = 'zaptick_async_send';

	/**
	 * Seconds to wait for Zaptick to accept a lead.
	 */
	const WAIT = 45;

	/**
	 * Payloads waiting to be sent at shutdown.
	 *
	 * @var array[]
	 */
	private static $queue = array();

	/**
	 * Register the cron handler. Must run on every request (including cron requests).
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled' ), 10, 2 );
	}

	/**
	 * Queue a payload for background delivery. Returns immediately.
	 *
	 * @param array $connection Saved connection.
	 * @param array $payload    Built payload.
	 */
	public static function queue( array $connection, array $payload ) {
		if ( self::can_finish_request() ) {
			if ( empty( self::$queue ) ) {
				// Run last, after WordPress has flushed its output buffers (priority 1).
				add_action( 'shutdown', array( __CLASS__, 'flush_queue' ), PHP_INT_MAX );
			}
			self::$queue[] = array( $connection, $payload );
			return;
		}

		// Unique marker so two identical submissions within 10 minutes aren't de-duplicated by WP-Cron.
		wp_schedule_single_event(
			time(),
			self::CRON_HOOK,
			array(
				$connection['unique_id'],
				array(
					'job'     => wp_generate_uuid4(),
					'payload' => $payload,
				),
			)
		);
		spawn_cron();
	}

	/**
	 * Shutdown handler: close the connection to the visitor, then send.
	 */
	public static function flush_queue() {
		if ( empty( self::$queue ) ) {
			return;
		}

		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- background delivery after the response is sent.
		}

		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		$jobs        = self::$queue;
		self::$queue = array();

		foreach ( $jobs as $job ) {
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( self::WAIT + 15 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- one slow lead must not stop the next.
			}
			self::send( $job[0], $job[1] );
		}
	}

	/**
	 * WP-Cron fallback handler.
	 *
	 * @param string $unique_id Connection key, e.g. "cf7:742".
	 * @param array  $job       array( 'job' => uuid, 'payload' => array ).
	 */
	public static function run_scheduled( $unique_id, $job ) {
		$connection = Zaptick_Connections::get( $unique_id );
		if ( ! $connection || empty( $job['payload'] ) || ! is_array( $job['payload'] ) ) {
			return;
		}
		$connection = Zaptick_Account::resolve( $connection );
		self::send( $connection, $job['payload'] );
	}

	/**
	 * Whether this server can end the visitor's request before we send.
	 *
	 * @return bool
	 */
	private static function can_finish_request() {
		return function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );
	}

	/**
	 * Send now and log the result. Used by the background paths and by "Send Test Payload".
	 *
	 * @param array $connection Saved connection.
	 * @param array $payload    Built payload.
	 * @return array|WP_Error The raw wp_remote_post() result.
	 */
	public static function send( array $connection, array $payload ) {
		// The site-wide API key / URL fill in whatever the form doesn't set itself.
		$connection = Zaptick_Account::resolve( $connection );
		$headers    = array(
			'Content-Type' => 'application/json',
		);

		if ( ! empty( $connection['auth_header_name'] ) && ! empty( $connection['auth_header_value'] ) ) {
			$headers[ $connection['auth_header_name'] ] = $connection['auth_header_value'];
		}

		$response = wp_remote_post(
			$connection['target_url'],
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
				// Zaptick can take ~16 s to answer; the visitor never waits on this.
				'timeout' => self::WAIT,
			)
		);

		Zaptick_Logger::log( $connection['unique_id'], $payload, $response );

		return $response;
	}
}
