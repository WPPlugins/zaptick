<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's Zaptick account: one API key for every form, the result of the
 * last connection check, and the account's custom contact fields.
 *
 * The field list is stored, not fetched on every page view, so screens open
 * instantly. It is read from GET /api/custom-fields with the API key; if
 * Zaptick refuses API keys there, it can be pasted once from that same page.
 */
class Zaptick_Account {

	/**
	 * Seconds to wait for Zaptick to check an API key. Zaptick can take about
	 * 16 seconds to answer any request made with a key, so this is generous;
	 * it only runs when an admin clicks "Save & connect".
	 */
	const WAIT = 30;

	const OPTION         = 'zaptick_account';
	const DEFAULT_URL    = 'https://zaptick.io/api/contacts';
	const DEFAULT_HEADER = 'X-API-Key';

	/**
	 * Request-level copy of the option.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * @return array{api_key:string,target_url:string,header:string,status:string,account_name:string,checked_at:int,fields:array,fields_source:string,fields_at:int,fields_error:string}
	 *   status:        '' (not checked) | connected | bad_key | unverified
	 *   fields_source: '' | zaptick (loaded with the key) | pasted
	 *   fields_error:  '' | not_allowed (Zaptick refused the key for the list) | failed
	 */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			// First run after an update: adopt the key the forms were already using.
			$saved = self::from_connections();
			update_option( self::OPTION, $saved, false );
		}
		self::$cache = array_merge( self::defaults(), $saved );
		return self::$cache;
	}

	/**
	 * @param array $account Account data (merged over the stored one).
	 */
	public static function save( array $account ) {
		$account = array_merge( self::get(), $account );
		update_option( self::OPTION, $account, false );
		self::$cache = $account;
	}

	/**
	 * Forget the request-level copy (after the option was changed elsewhere).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * @return array
	 */
	private static function defaults() {
		return array(
			'api_key'       => '',
			'target_url'    => self::DEFAULT_URL,
			'header'        => self::DEFAULT_HEADER,
			'status'        => '',
			'account_name'  => '',
			'checked_at'    => 0,
			'fields'        => array(),
			'fields_source' => '',
			'fields_at'     => 0,
			'fields_error'  => '',
		);
	}

	/**
	 * The most used API key among saved forms (before 2.0 each form had its own).
	 *
	 * @return array
	 */
	private static function from_connections() {
		$count = array();
		$first = array();
		foreach ( Zaptick_Connections::get_all() as $c ) {
			if ( ! is_array( $c ) || empty( $c['auth_header_value'] ) ) {
				continue;
			}
			$key           = (string) $c['auth_header_value'];
			$count[ $key ] = isset( $count[ $key ] ) ? $count[ $key ] + 1 : 1;
			if ( ! isset( $first[ $key ] ) ) {
				$first[ $key ] = $c;
			}
		}
		if ( empty( $count ) ) {
			return array();
		}
		arsort( $count );
		$key = (string) key( $count );
		$c   = $first[ $key ];
		return array(
			'api_key'    => $key,
			'target_url' => ! empty( $c['target_url'] ) ? (string) $c['target_url'] : self::DEFAULT_URL,
			'header'     => ! empty( $c['auth_header_name'] ) ? (string) $c['auth_header_name'] : self::DEFAULT_HEADER,
		);
	}

	/**
	 * Whether an API key is saved.
	 *
	 * @return bool
	 */
	public static function has_key() {
		$a = self::get();
		return '' !== $a['api_key'];
	}

	/**
	 * Fill a form connection's URL / header / key from the site account where
	 * the form doesn't set its own. The site key is only ever sent to the
	 * site's Zaptick API URL.
	 *
	 * @param array $connection Saved form connection.
	 * @return array
	 */
	public static function resolve( array $connection ) {
		$a = self::get();
		if ( empty( $connection['target_url'] ) ) {
			$connection['target_url'] = $a['target_url'];
		}
		if ( empty( $connection['auth_header_value'] ) && $connection['target_url'] === $a['target_url'] && '' !== $a['api_key'] ) {
			$connection['auth_header_name']  = $a['header'];
			$connection['auth_header_value'] = $a['api_key'];
		}
		if ( empty( $connection['auth_header_name'] ) ) {
			$connection['auth_header_name'] = self::DEFAULT_HEADER;
		}
		return $connection;
	}

	/**
	 * Save the API key, check it with Zaptick and load the field list.
	 *
	 * @param string $api_key    API key ('' disconnects).
	 * @param string $target_url Contacts API URL.
	 * @param string $header     API key header name.
	 * @return array Account.
	 */
	public static function connect( $api_key, $target_url, $header ) {
		$api_key    = trim( (string) $api_key );
		$target_url = '' !== trim( (string) $target_url ) ? trim( (string) $target_url ) : self::DEFAULT_URL;
		$header     = '' !== trim( (string) $header ) ? trim( (string) $header ) : self::DEFAULT_HEADER;

		$previous    = self::get();
		$new_account = $previous['api_key'] !== $api_key || $previous['target_url'] !== $target_url;

		$account = array(
			'api_key'      => $api_key,
			'target_url'   => $target_url,
			'header'       => $header,
			'status'       => '',
			'account_name' => '',
			'checked_at'   => time(),
		);
		if ( $new_account ) {
			// Another account's fields must not be offered for this one.
			$account += array(
				'fields'        => array(),
				'fields_source' => '',
				'fields_at'     => 0,
				'fields_error'  => '',
			);
		}

		if ( '' === $api_key ) {
			self::save( $account );
			return self::get();
		}

		$base = self::api_base( $target_url );
		if ( '' === $base ) {
			$account['status'] = 'unverified';
			self::save( $account );
			return self::get();
		}

		$response = wp_remote_get( $base . '/account/status', self::request_args( $api_key, $header, self::WAIT ) );
		$code     = self::code_of( $response );
		if ( 200 === $code ) {
			$json                    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$waba                    = isset( $json['data']['waba'] ) && is_array( $json['data']['waba'] ) ? $json['data']['waba'] : array();
			$account['status']       = 'connected';
			$account['account_name'] = self::first_text( $waba, array( 'verifiedName', 'displayPhoneNumber' ) );
		} elseif ( 401 === $code || 403 === $code ) {
			$account['status'] = 'bad_key';
		} else {
			$account['status'] = 'unverified';
		}
		self::save( $account );

		if ( 'bad_key' !== $account['status'] ) {
			self::refresh_fields();
		}
		return self::get();
	}

	/**
	 * Load the custom field list from Zaptick with the API key.
	 *
	 * @return array Account.
	 */
	public static function refresh_fields() {
		$a    = self::get();
		$base = self::api_base( $a['target_url'] );
		if ( '' === $a['api_key'] || '' === $base ) {
			return $a;
		}

		$response = wp_remote_get( $base . '/custom-fields', self::request_args( $a['api_key'], $a['header'], 15 ) );
		$code     = self::code_of( $response );
		$json     = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $response ), true ) : null;

		if ( is_array( $json ) && ( isset( $json['fields'] ) || isset( $json['data'] ) ) ) {
			self::save(
				array(
					'fields'        => self::parse_list( $json ),
					'fields_source' => 'zaptick',
					'fields_at'     => time(),
					'fields_error'  => '',
				)
			);
		} else {
			// Keep any list pasted earlier.
			self::save( array( 'fields_error' => ( 401 === $code || 403 === $code ) ? 'not_allowed' : 'failed' ) );
		}
		return self::get();
	}

	/**
	 * Save a field list pasted from zaptick.io/api/custom-fields.
	 *
	 * @param string $text Pasted text (that page's JSON, or one key per line).
	 * @return int|false Number of fields, or false if none were found.
	 */
	public static function import_fields( $text ) {
		$fields = self::parse_pasted( $text );
		if ( empty( $fields ) ) {
			return false;
		}
		self::save(
			array(
				'fields'        => $fields,
				'fields_source' => 'pasted',
				'fields_at'     => time(),
			)
		);
		return count( $fields );
	}

	/**
	 * @param string $text Pasted text.
	 * @return array[]
	 */
	public static function parse_pasted( $text ) {
		$text = trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text ) );
		if ( '' === $text ) {
			return array();
		}
		$json = json_decode( $text, true );
		if ( is_array( $json ) ) {
			return self::parse_list( $json );
		}
		if ( in_array( $text[0], array( '{', '[' ), true ) ) {
			return array(); // Broken JSON (e.g. only part of the page was copied).
		}

		// One field per line: "key", or "Name | key".
		$out = array();
		foreach ( preg_split( '/\r\n|\n|\r/', $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( 2 === count( $parts ) ) {
				self::add( $out, $parts[1], $parts[0] );
			} else {
				self::add( $out, $parts[0], '' );
			}
		}
		return array_values( $out );
	}

	/**
	 * Fields from Zaptick's custom-fields JSON.
	 *
	 * @param array $json Decoded JSON.
	 * @return array[]
	 */
	private static function parse_list( array $json ) {
		$list = array();
		if ( isset( $json['fields'] ) && is_array( $json['fields'] ) ) {
			$list = $json['fields'];
		} elseif ( isset( $json['data']['fields'] ) && is_array( $json['data']['fields'] ) ) {
			$list = $json['data']['fields'];
		} elseif ( isset( $json['data'] ) && is_array( $json['data'] ) && isset( $json['data'][0] ) ) {
			$list = $json['data'];
		} elseif ( isset( $json[0] ) ) {
			$list = $json;
		}

		$out = array();
		foreach ( $list as $f ) {
			if ( ! is_array( $f ) || ! isset( $f['key'] ) || ! is_scalar( $f['key'] ) ) {
				continue;
			}
			if ( isset( $f['active'] ) && false === $f['active'] ) {
				continue;
			}
			self::add(
				$out,
				$f['key'],
				isset( $f['name'] ) && is_scalar( $f['name'] ) ? $f['name'] : '',
				isset( $f['type'] ) && is_scalar( $f['type'] ) ? $f['type'] : ''
			);
		}
		return array_values( $out );
	}

	/**
	 * Add a field once. Ad-tracking keys are left out: the plugin sends them by itself.
	 *
	 * @param array  $out  Fields by key (changed).
	 * @param string $key  Key.
	 * @param string $name Display name.
	 * @param string $type Zaptick type.
	 */
	private static function add( array &$out, $key, $name, $type = '' ) {
		$key = trim( sanitize_text_field( (string) $key ) );
		if ( '' === $key || isset( $out[ $key ] ) || Zaptick_Field_Rows::is_tracking_key( $key ) ) {
			return;
		}
		$name        = trim( sanitize_text_field( (string) $name ) );
		$out[ $key ] = array(
			'key'  => $key,
			'name' => '' !== $name ? $name : $key,
			'type' => (string) $type,
		);
	}

	/**
	 * "https://zaptick.io/api/contacts" -> "https://zaptick.io/api" ('' for other URLs).
	 *
	 * @param string $url Contacts API URL.
	 * @return string
	 */
	public static function api_base( $url ) {
		$path = rtrim( (string) preg_replace( '/[?#].*$/', '', (string) $url ), '/' );
		return preg_match( '#^https?://.+/contacts$#i', $path ) ? substr( $path, 0, -strlen( '/contacts' ) ) : '';
	}

	/**
	 * Address of the field list page on Zaptick (to open while logged in).
	 *
	 * @return string
	 */
	public static function fields_page_url() {
		$a    = self::get();
		$base = self::api_base( $a['target_url'] );
		return ( '' !== $base ? $base : 'https://zaptick.io/api' ) . '/custom-fields';
	}

	/**
	 * @param string $api_key Key.
	 * @param string $header  Header name.
	 * @param int    $timeout Seconds.
	 * @return array
	 */
	private static function request_args( $api_key, $header, $timeout ) {
		return array(
			'timeout' => $timeout,
			'headers' => array(
				$header  => $api_key,
				'Accept' => 'application/json',
			),
		);
	}

	/**
	 * @param array|WP_Error $response Response.
	 * @return int HTTP status, 0 if the request failed.
	 */
	private static function code_of( $response ) {
		return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * @param array    $data Data.
	 * @param string[] $keys Keys to try in order.
	 * @return string First non-empty text value.
	 */
	private static function first_text( array $data, array $keys ) {
		foreach ( $keys as $k ) {
			if ( isset( $data[ $k ] ) && is_scalar( $data[ $k ] ) && '' !== trim( (string) $data[ $k ] ) ) {
				return trim( (string) $data[ $k ] );
			}
		}
		return '';
	}
}
