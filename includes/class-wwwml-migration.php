<?php
/**
 * One-time import from Master Login Pro 2.x and Login Notifier 4.x.
 * Old options are left untouched, so going back is always possible.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Migration {

	const VERSION_OPTION = 'wwwml_version';
	const NOTICE_OPTION  = 'wwwml_import_notice';

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::maybe_run();
	}

	/**
	 * Run the import once (first install), then record the version.
	 */
	public static function maybe_run() {
		$installed = get_option( self::VERSION_OPTION );
		if ( WWWML_VERSION === $installed ) {
			return;
		}

		if ( false === $installed && false === get_option( WWWML_OPTION ) ) {
			self::import_legacy();
		}

		update_option( self::VERSION_OPTION, WWWML_VERSION );
	}

	/**
	 * Copy settings from the two older plugins.
	 */
	private static function import_legacy() {
		$settings = WWWML_Settings::defaults();
		$sources  = array();
		$list     = array();

		// Master Login Pro 2.x.
		$mlp = get_option( 'mlp_settings' );
		if ( is_array( $mlp ) ) {
			$sources[] = 'Master Login Pro';
			$copy      = array( 'bg_color', 'form_bg_color', 'text_color', 'text_font', 'text_size', 'accent_color', 'button_bg', 'button_text', 'logo_id', 'header_text', 'header_color', 'header_font', 'header_size', 'banner_text', 'banner_color', 'banner_font', 'banner_size', 'remove_lostpassword', 'maintenance_mode', 'maintenance_title', 'maintenance_msg', 'allowed_roles' );
			foreach ( $copy as $key ) {
				if ( isset( $mlp[ $key ] ) ) {
					$settings[ $key ] = $mlp[ $key ];
				}
			}
			if ( isset( $mlp['enable_brute_force'] ) ) {
				$settings['enable_lockout'] = $mlp['enable_brute_force'] ? 1 : 0;
			}
			if ( ! empty( $mlp['ip_whitelist'] ) ) {
				$list[] = $mlp['ip_whitelist'];
			}
		}

		// Login Notifier 4.x.
		$ln_whitelist = get_option( 'ln_whitelist_ips' );
		$ln_email     = get_option( 'ln_notify_email' );
		if ( false !== $ln_whitelist || false !== $ln_email || false !== get_option( 'ln_login_log' ) ) {
			$sources[] = 'Login Notifier';
			if ( ! empty( $ln_whitelist ) ) {
				$list[] = $ln_whitelist;
			}
			if ( is_email( $ln_email ) ) {
				$settings['alert_email'] = $ln_email;
			}
			// Login Notifier emailed on every login (except from whitelisted IPs) – keep that behaviour.
			$settings['alert_on_success'] = 1;
			$settings['skip_whitelisted'] = 1;
		}

		if ( empty( $sources ) ) {
			return;
		}

		// Clean the imported values through the normal sanitiser.
		$settings['ip_whitelist'] = implode( "\n", $list );
		$clean                    = WWWML_Settings::sanitize( $settings );

		add_option( WWWML_OPTION, $clean );
		WWWML_Settings::flush();
		update_option( self::NOTICE_OPTION, $sources, false );
	}
}
