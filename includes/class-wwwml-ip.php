<?php
/**
 * IP address helpers: visitor IP, whitelist matching (single IPs and ranges).
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_IP {

	/**
	 * The visitor's IP address, or '0.0.0.0' if it can't be determined.
	 */
	public static function current() {
		static $ip = null;
		if ( null !== $ip ) {
			return $ip;
		}

		$ip     = '';
		$header = WWWML_Settings::get( 'proxy_header', '' );

		if ( $header && ! empty( $_SERVER[ $header ] ) ) {
			// X-Forwarded-For can hold a list – the first entry is the original client.
			$parts     = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
			$candidate = trim( $parts[0] );
			if ( self::is_valid( $candidate ) ) {
				$ip = $candidate;
			}
		}

		if ( '' === $ip && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidate = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
			if ( self::is_valid( $candidate ) ) {
				$ip = $candidate;
			}
		}

		if ( '' === $ip ) {
			$ip = '0.0.0.0';
		}

		/**
		 * Filter the detected visitor IP.
		 */
		$ip = apply_filters( 'wwwml_client_ip', $ip );
		return $ip;
	}

	/**
	 * Is this a valid IPv4/IPv6 address?
	 *
	 * @param string $ip Address.
	 */
	public static function is_valid( $ip ) {
		return (bool) filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * Is this a valid single IP or CIDR range (e.g. 115.186.0.0/16)?
	 *
	 * @param string $entry Entry.
	 */
	public static function is_valid_entry( $entry ) {
		if ( self::is_valid( $entry ) ) {
			return true;
		}
		if ( strpos( $entry, '/' ) === false ) {
			return false;
		}
		list( $subnet, $bits ) = explode( '/', $entry, 2 );
		if ( ! ctype_digit( $bits ) || ! self::is_valid( $subnet ) ) {
			return false;
		}
		$max = ( strpos( $subnet, ':' ) !== false ) ? 128 : 32;
		return (int) $bits >= 1 && (int) $bits <= $max;
	}

	/**
	 * Turn free text into a clean, de-duplicated, newline-separated list.
	 * Text after a # on a line is kept as a note, e.g. "115.186.229.30 # home".
	 *
	 * @param string $raw Raw textarea input.
	 */
	public static function clean_list( $raw ) {
		$lines = preg_split( '/[\r\n,]+/', (string) $raw );
		$clean = array();
		$seen  = array();
		foreach ( $lines as $line ) {
			$note = '';
			if ( strpos( $line, '#' ) !== false ) {
				list( $line, $note ) = explode( '#', $line, 2 );
				$note                = sanitize_text_field( $note );
			}
			$entry = trim( $line );
			if ( '' === $entry || ! self::is_valid_entry( $entry ) || isset( $seen[ $entry ] ) ) {
				continue;
			}
			$seen[ $entry ] = true;
			$clean[]        = $note ? $entry . ' # ' . $note : $entry;
		}
		return implode( "\n", $clean );
	}

	/**
	 * Parse a stored list into entries (notes removed).
	 *
	 * @param string $list Stored list.
	 */
	public static function entries( $list ) {
		$entries = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $list ) as $line ) {
			$line  = explode( '#', $line, 2 );
			$entry = trim( $line[0] );
			if ( '' !== $entry ) {
				$entries[] = $entry;
			}
		}
		return $entries;
	}

	/**
	 * Does an IP match a single IP or CIDR range?
	 *
	 * @param string $ip    Address to test.
	 * @param string $entry IP or CIDR.
	 */
	public static function matches( $ip, $entry ) {
		if ( $ip === $entry ) {
			return true;
		}
		if ( strpos( $entry, '/' ) === false ) {
			return false;
		}
		list( $subnet, $bits ) = explode( '/', $entry, 2 );
		$ip_bin                = @inet_pton( $ip );     // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$subnet_bin            = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		$remain = $bits % 8;
		if ( 0 === $remain ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $remain ) ) & 0xff );
		return ( $ip_bin[ $bytes ] & $mask ) === ( $subnet_bin[ $bytes ] & $mask );
	}

	/**
	 * Is the IP on the whitelist? The whitelist always wins over any block.
	 *
	 * @param string|null $ip Address (defaults to current visitor).
	 */
	public static function in_list( $ip = null ) {
		$ip = null === $ip ? self::current() : $ip;
		foreach ( self::entries( WWWML_Settings::get( 'ip_whitelist', '' ) ) as $entry ) {
			if ( self::matches( $ip, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is the IP whitelisted or the request otherwise exempt (e.g. a trusted device set by an add-on)?
	 * The whitelist always wins over any block.
	 *
	 * @param string|null $ip Address (defaults to current visitor).
	 */
	public static function is_whitelisted( $ip = null ) {
		$ip = null === $ip ? self::current() : $ip;
		if ( self::in_list( $ip ) ) {
			return true;
		}
		/**
		 * Lets add-ons exempt a request (e.g. trusted device cookie).
		 *
		 * @param bool   $exempt Whether this IP/request is exempt from blocking.
		 * @param string $ip     Visitor IP.
		 */
		return (bool) apply_filters( 'wwwml_is_exempt', false, $ip );
	}

	/**
	 * Add an IP to the whitelist (if not already covered).
	 *
	 * @param string $ip   Address.
	 * @param string $note Optional note.
	 */
	public static function add_to_whitelist( $ip, $note = '' ) {
		if ( ! self::is_valid( $ip ) ) {
			return;
		}
		$list = WWWML_Settings::get( 'ip_whitelist', '' );
		foreach ( self::entries( $list ) as $entry ) {
			if ( self::matches( $ip, $entry ) ) {
				return;
			}
		}
		$line = $note ? $ip . ' # ' . $note : $ip;
		WWWML_Settings::update( array( 'ip_whitelist' => self::clean_list( $list . "\n" . $line ) ) );
	}
}
