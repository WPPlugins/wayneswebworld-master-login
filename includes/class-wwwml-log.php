<?php
/**
 * Activity log – stored in the database (not a public file), size-limited.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Log {

	const OPTION = 'wwwml_log';

	/**
	 * Event labels.
	 */
	public static function types() {
		return array(
			'success'        => __( 'Login', 'wayneswebworld-master-login' ),
			'failed'         => __( 'Failed login', 'wayneswebworld-master-login' ),
			'locked'         => __( 'Locked out', 'wayneswebworld-master-login' ),
			'banned'         => __( 'Banned', 'wayneswebworld-master-login' ),
			'blocked'        => __( 'Blocked attempt', 'wayneswebworld-master-login' ),
			'unlock_request' => __( 'Unlock link requested', 'wayneswebworld-master-login' ),
			'unlocked'       => __( 'Unlocked', 'wayneswebworld-master-login' ),
			'whitelisted'    => __( 'Added to whitelist', 'wayneswebworld-master-login' ),
		);
	}

	/**
	 * Maximum entries kept.
	 */
	public static function max_entries() {
		return max( 10, (int) apply_filters( 'wwwml_log_max_entries', 100 ) );
	}

	/**
	 * Record an event.
	 *
	 * @param string $type Event type key.
	 * @param string $user Username involved (may be attacker-supplied).
	 * @param string $ip   IP address.
	 * @param string $note Extra detail.
	 */
	public static function add( $type, $user = '', $ip = null, $note = '' ) {
		$log   = self::all();
		$entry = array(
			'time' => time(),
			'type' => sanitize_key( $type ),
			'user' => self::clean_user( $user ),
			'ip'   => null === $ip ? WWWML_IP::current() : $ip,
			'note' => sanitize_text_field( $note ),
		);
		$log[] = $entry;

		$max = self::max_entries();
		if ( count( $log ) > $max ) {
			$log = array_slice( $log, -$max );
		}

		// Not autoloaded: the log is only needed on our admin screen.
		update_option( self::OPTION, $log, false );

		/**
		 * Fires after an event is logged.
		 */
		do_action( 'wwwml_logged', $entry['type'], $entry['user'], $entry['ip'], $entry['note'], $entry['time'] );
	}

	/**
	 * Attempted usernames come from attackers – keep them short and plain.
	 *
	 * @param string $user Raw username.
	 */
	public static function clean_user( $user ) {
		$user = sanitize_user( (string) $user, false );
		return function_exists( 'mb_substr' ) ? mb_substr( $user, 0, 60 ) : substr( $user, 0, 60 );
	}

	/**
	 * All entries, oldest first.
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Empty the log.
	 */
	public static function clear() {
		update_option( self::OPTION, array(), false );
	}
}
