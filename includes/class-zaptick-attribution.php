<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribution: captures UTM parameters and ad click IDs from the visitor's
 * landing URL and makes them available at submission time, so any form can
 * send them without needing hidden fields.
 *
 * How it works:
 *  1. A tiny front-end script (assets/js/attribution.js) reads utm_* and
 *     click IDs from the URL on every page and stores them in a first-party
 *     cookie (last-touch: a new set of UTMs replaces the old set).
 *  2. When a form is submitted, resolve() looks for each value in, in order:
 *       a) a submitted form field with that exact key (e.g. a hidden field named utm_source)
 *       b) the query string of the page the form was submitted from (HTTP referer)
 *       c) the stored cookie
 *
 * Also loads the optional site-wide Zaptick Pixel (Pixel ID differs per site).
 */
class Zaptick_Attribution {

	const COOKIE_NAME    = 'zaptick_attr';
	const SETTINGS_KEY   = 'zaptick_settings';

	/**
	 * Keys that can be auto-captured. Order = order shown in the UI.
	 *
	 * @var string[]
	 */
	public static $keys = array(
		'utm_source',
		'utm_medium',
		'utm_campaign',
		'utm_term',
		'utm_content',
		'fbclid',
		'gclid',
		'ttclid',
	);

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_capture_script' ) );
	}

	// -------------------------------------------------------------------
	// Settings
	// -------------------------------------------------------------------

	/**
	 * @return array{pixel_id:string,cookie_days:int}
	 */
	public static function get_settings() {
		$s = get_option( self::SETTINGS_KEY, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'pixel_id'    => isset( $s['pixel_id'] ) ? (string) $s['pixel_id'] : '',
			'cookie_days' => isset( $s['cookie_days'] ) ? max( 1, (int) $s['cookie_days'] ) : 90,
		);
	}

	/**
	 * Accepts either the bare pixel ID or the whole pasted <script> snippet
	 * and returns just the ID (hex/alnum), or '' if nothing usable was found.
	 *
	 * @param string $raw
	 * @return string
	 */
	public static function extract_pixel_id( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/[?&]id=([A-Za-z0-9_-]+)/', $raw, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^[A-Za-z0-9_-]+$/', $raw ) ) {
			return $raw;
		}
		return '';
	}

	// -------------------------------------------------------------------
	// Front end
	// -------------------------------------------------------------------

	public static function enqueue_capture_script() {
		$settings = self::get_settings();
		wp_enqueue_script(
			'zaptick-attribution',
			ZAPTICK_PLUGIN_URL . 'assets/js/attribution.js',
			array(),
			ZAPTICK_VERSION,
			false // in <head> so values are stored before any form can submit
		);
		wp_localize_script(
			'zaptick-attribution',
			'zaptickAttr',
			array(
				'cookie' => self::COOKIE_NAME,
				'days'   => $settings['cookie_days'],
				'keys'   => self::$keys,
			)
		);

		// Optional Zaptick Pixel — loaded only when the site owner has entered a Pixel ID.
		if ( '' !== $settings['pixel_id'] ) {
			wp_enqueue_script(
				'zaptick-pixel',
				'https://zaptick.io/api/track/zt.js?id=' . rawurlencode( $settings['pixel_id'] ),
				array(),
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- remote service script, versioned by Zaptick.
				array(
					'strategy'  => 'async',
					'in_footer' => false,
				)
			);
		}
	}

	// -------------------------------------------------------------------
	// Server-side resolution at submission time
	// -------------------------------------------------------------------

	/**
	 * Resolve one attribution value.
	 *
	 * @param string $key    One of self::$keys.
	 * @param array  $fields Normalized fields of the submission, as passed by the form plugin.
	 * @return string
	 */
	public static function resolve( $key, array $fields = array() ) {
		$all = self::collect( $fields );
		return isset( $all[ $key ] ) ? $all[ $key ] : '';
	}

	/**
	 * Collect every attribution value available for this submission.
	 *
	 * @param array $fields Normalized fields of the submission.
	 * @return array key => value for every key that has a value.
	 */
	public static function collect( array $fields = array() ) {
		$sources = array(
			self::pick( $fields ),
			self::from_referer(),
			self::from_cookie(),
		);

		$out = array();
		foreach ( self::$keys as $key ) {
			foreach ( $sources as $src ) {
				if ( isset( $src[ $key ] ) && '' !== $src[ $key ] ) {
					$out[ $key ] = $src[ $key ];
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * Sanitize one value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return substr( sanitize_text_field( (string) $value ), 0, 255 );
	}

	/**
	 * Keep only known attribution keys, sanitized and non-empty.
	 *
	 * @param array $arr Source array.
	 * @return array
	 */
	private static function pick( array $arr ) {
		$out = array();
		foreach ( self::$keys as $key ) {
			if ( isset( $arr[ $key ] ) ) {
				$v = self::clean( $arr[ $key ] );
				if ( '' !== $v ) {
					$out[ $key ] = $v;
				}
			}
		}
		return $out;
	}

	/**
	 * UTMs on the URL of the page the form was submitted from.
	 *
	 * @return array
	 */
	private static function from_referer() {
		$referer = wp_get_raw_referer();
		if ( ! $referer ) {
			return array();
		}
		$query = wp_parse_url( esc_url_raw( $referer ), PHP_URL_QUERY );
		if ( empty( $query ) ) {
			return array();
		}
		parse_str( html_entity_decode( $query ), $params );
		return self::pick( is_array( $params ) ? $params : array() );
	}

	/**
	 * UTMs remembered from an earlier visit (set by assets/js/attribution.js).
	 *
	 * @return array
	 */
	private static function from_cookie() {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return array();
		}
		// PHP already URL-decodes cookie values; each decoded value is sanitized again in pick().
		$raw     = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) );
		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? self::pick( $decoded ) : array();
	}
}
