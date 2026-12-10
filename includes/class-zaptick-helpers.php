<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zaptick_Helpers {

	/**
	 * Best-effort E.164 formatting: strips everything but digits and a
	 * leading '+', and if there's no '+' at all, prepends the connection's
	 * default country code. This is intentionally simple — it does not
	 * validate real phone numbers, it just shapes them the way Zaptick's
	 * API expects ("+919876543210").
	 *
	 * @param string $raw
	 * @param string $default_country_code e.g. '+91'
	 * @return string
	 */
	public static function format_e164( $raw, $default_country_code = '' ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		$has_plus = ( 0 === strpos( $raw, '+' ) );
		$digits   = preg_replace( '/\D/', '', $raw );

		if ( '' === $digits ) {
			return '';
		}

		if ( $has_plus ) {
			return '+' . $digits;
		}

		// "00" is the international dialling prefix: 00919876543210 -> +919876543210.
		if ( 0 === strpos( $digits, '00' ) && strlen( $digits ) > 10 ) {
			return '+' . substr( $digits, 2 );
		}

		// A single leading 0 is a national trunk prefix: 09876543210 -> 9876543210.
		$digits = ltrim( $digits, '0' );
		if ( '' === $digits ) {
			return '';
		}

		$cc = preg_replace( '/\D/', '', (string) $default_country_code );

		// Avoid double-prefixing when the country code was typed without "+"
		// (919876543210). Only for numbers longer than a 10-digit national number,
		// so a national number that happens to start with the same digits is kept.
		if ( $cc && 0 === strpos( $digits, $cc ) && strlen( $digits ) > 10 ) {
			return '+' . $digits;
		}

		return $cc ? '+' . $cc . $digits : '+' . $digits;
	}
}
