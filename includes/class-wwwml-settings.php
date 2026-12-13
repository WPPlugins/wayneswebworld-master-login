<?php
/**
 * Settings: defaults, access and sanitising.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Settings {

	/** @var array|null Cached merged settings for this request. */
	private static $cache = null;

	/**
	 * Font choices (value => label). Only these values are accepted.
	 */
	public static function fonts() {
		return array(
			"-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif" => __( 'System Default', 'wayneswebworld-master-login' ),
			'Arial, sans-serif'                                                => 'Arial',
			"'Courier New', monospace"                                         => 'Courier New',
			'Georgia, serif'                                                   => 'Georgia',
			"'Times New Roman', serif"                                         => 'Times New Roman',
			'Verdana, sans-serif'                                              => 'Verdana',
		);
	}

	/**
	 * Font size choices. Only these values are accepted.
	 */
	public static function sizes() {
		return array( '10px', '11px', '12px', '13px', '14px', '15px', '16px', '18px', '20px' );
	}

	/**
	 * Maintenance bypass choices (key => capability checked).
	 */
	public static function bypass_levels() {
		return array(
			'administrator' => 'manage_options',
			'editor'        => 'edit_others_posts',
			'read'          => 'read',
		);
	}

	/**
	 * Proxy header choices for finding the visitor's real IP.
	 */
	public static function proxy_headers() {
		return array(
			''                      => __( 'None – use the direct connection IP (recommended)', 'wayneswebworld-master-login' ),
			'HTTP_CF_CONNECTING_IP' => __( 'Cloudflare (CF-Connecting-IP)', 'wayneswebworld-master-login' ),
			'HTTP_X_FORWARDED_FOR'  => __( 'Proxy / load balancer (X-Forwarded-For)', 'wayneswebworld-master-login' ),
			'HTTP_X_REAL_IP'        => __( 'Proxy (X-Real-IP)', 'wayneswebworld-master-login' ),
		);
	}

	/**
	 * Default settings.
	 */
	public static function defaults() {
		$system_font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
		$defaults    = array(
			// Login page design.
			'enable_login_design'  => 1,
			'bg_color'             => '#121212',
			'form_bg_color'        => '#1e1e1e',
			'text_color'           => '#e0e0e0',
			'text_font'            => $system_font,
			'text_size'            => '13px',
			'accent_color'         => '#00e5ff',
			'button_bg'            => '#00e5ff',
			'button_text'          => '#121212',
			'logo_id'              => 0,
			'header_text'          => 'SYSTEM ACCESS',
			'header_color'         => '#888888',
			'header_font'          => $system_font,
			'header_size'          => '11px',
			'banner_text'          => 'Secure Access Portal. Authorized personnel only.',
			'banner_color'         => '#b0e0e6',
			'banner_font'          => $system_font,
			'banner_size'          => '13px',
			'remove_lostpassword'  => 0,
			'show_version'         => 1,
			'show_credit'          => 0, // Public "Secured by" credit link – off unless the site owner turns it on.

			// Security.
			'enable_lockout'       => 1,
			'max_attempts'         => 5,
			'lockout_minutes'      => 15,
			'ip_whitelist'         => '',
			'whitelist_on_unlock'  => 1,
			'generic_errors'       => 1,
			'proxy_header'         => '',

			// Alerts.
			'alert_email'          => '',
			'alert_on_lockout'     => 1,
			'alert_on_success'     => 0,
			'skip_whitelisted'     => 1,

			// Maintenance.
			'maintenance_mode'     => 0,
			'maintenance_title'    => 'System Maintenance',
			'maintenance_msg'      => 'Our systems are currently undergoing scheduled maintenance. Access is temporarily restricted.',
			'allowed_roles'        => 'administrator',
		);

		/**
		 * Lets add-ons register extra settings with defaults.
		 */
		return apply_filters( 'wwwml_settings_defaults', $defaults );
	}

	/**
	 * All settings merged over defaults.
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( WWWML_OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Save settings programmatically (merged over current values).
	 *
	 * @param array $values Values to change.
	 */
	public static function update( array $values ) {
		$current = self::all();
		update_option( WWWML_OPTION, array_merge( $current, $values ) );
		self::$cache = null;
	}

	/**
	 * Clear the request cache (after option changes).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Alert recipient address.
	 */
	public static function alert_email() {
		$email = self::get( 'alert_email' );
		return is_email( $email ) ? $email : get_option( 'admin_email' );
	}

	/**
	 * Sanitize callback for the settings form.
	 *
	 * @param mixed $input Raw form input.
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$defaults = self::defaults();
		$current  = self::all();
		$out      = array();

		$colors = array( 'bg_color', 'form_bg_color', 'text_color', 'accent_color', 'button_bg', 'button_text', 'header_color', 'banner_color' );
		foreach ( $colors as $key ) {
			$value       = isset( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
			$out[ $key ] = $value ? $value : $defaults[ $key ];
		}

		$fonts = self::fonts();
		foreach ( array( 'text_font', 'header_font', 'banner_font' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
			$out[ $key ] = isset( $fonts[ $value ] ) ? $value : $defaults[ $key ];
		}

		$sizes = self::sizes();
		foreach ( array( 'text_size', 'header_size', 'banner_size' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
			$out[ $key ] = in_array( $value, $sizes, true ) ? $value : $defaults[ $key ];
		}

		$checkboxes = array( 'enable_login_design', 'remove_lostpassword', 'show_version', 'show_credit', 'enable_lockout', 'whitelist_on_unlock', 'generic_errors', 'alert_on_lockout', 'alert_on_success', 'skip_whitelisted', 'maintenance_mode' );
		foreach ( $checkboxes as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$out['logo_id']         = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
		$out['header_text']     = isset( $input['header_text'] ) ? sanitize_text_field( $input['header_text'] ) : '';
		$out['banner_text']     = isset( $input['banner_text'] ) ? sanitize_textarea_field( $input['banner_text'] ) : '';
		$out['max_attempts']    = isset( $input['max_attempts'] ) ? max( 1, min( 50, absint( $input['max_attempts'] ) ) ) : $defaults['max_attempts'];
		$out['lockout_minutes'] = isset( $input['lockout_minutes'] ) ? max( 1, min( 43200, absint( $input['lockout_minutes'] ) ) ) : $defaults['lockout_minutes'];
		$out['ip_whitelist']    = isset( $input['ip_whitelist'] ) ? WWWML_IP::clean_list( $input['ip_whitelist'] ) : '';

		$proxy               = isset( $input['proxy_header'] ) ? (string) $input['proxy_header'] : '';
		$out['proxy_header'] = array_key_exists( $proxy, self::proxy_headers() ) ? $proxy : '';

		$email              = isset( $input['alert_email'] ) ? sanitize_email( $input['alert_email'] ) : '';
		$out['alert_email'] = is_email( $email ) ? $email : '';

		$out['maintenance_title'] = isset( $input['maintenance_title'] ) ? sanitize_text_field( $input['maintenance_title'] ) : $defaults['maintenance_title'];
		$out['maintenance_msg']   = isset( $input['maintenance_msg'] ) ? wp_kses_post( $input['maintenance_msg'] ) : $defaults['maintenance_msg'];

		$role                 = isset( $input['allowed_roles'] ) ? (string) $input['allowed_roles'] : '';
		$out['allowed_roles'] = array_key_exists( $role, self::bypass_levels() ) ? $role : 'administrator';

		// Keep any keys this form does not manage (e.g. Pro settings saved elsewhere).
		$out = array_merge( $current, $out );

		/**
		 * Lets add-ons sanitize its own fields.
		 *
		 * @param array $out   Sanitized values.
		 * @param array $input Raw input.
		 */
		$out = apply_filters( 'wwwml_sanitize_settings', $out, $input );

		self::$cache = null;
		return $out;
	}
}
