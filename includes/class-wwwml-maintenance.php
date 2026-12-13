<?php
/**
 * Maintenance mode.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Maintenance {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_show' ), 1 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_notice' ), 100 );
	}

	/**
	 * Is maintenance mode on (and not overridden in wp-config.php)?
	 */
	public static function is_active() {
		if ( defined( 'WWWML_DISABLE_MAINTENANCE' ) && WWWML_DISABLE_MAINTENANCE ) {
			return false;
		}
		/**
		 * Lets add-ons switch maintenance on/off on a schedule.
		 */
		return (bool) apply_filters( 'wwwml_maintenance_active', (bool) WWWML_Settings::get( 'maintenance_mode' ) );
	}

	/**
	 * Can the current user see the site during maintenance?
	 */
	public static function can_bypass() {
		$levels = WWWML_Settings::bypass_levels();
		$level  = WWWML_Settings::get( 'allowed_roles', 'administrator' );
		$cap    = isset( $levels[ $level ] ) ? $levels[ $level ] : 'manage_options';
		$bypass = is_user_logged_in() && current_user_can( $cap );

		/**
		 * Lets add-ons allow a secret preview link.
		 */
		return (bool) apply_filters( 'wwwml_maintenance_bypass', $bypass );
	}

	/**
	 * Show the maintenance page to visitors.
	 */
	public static function maybe_show() {
		if ( ! self::is_active() || self::can_bypass() ) {
			return;
		}
		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_robots() || is_feed() ) {
			return;
		}

		status_header( 503 );
		nocache_headers();
		header( 'Retry-After: 3600' );
		include WWWML_DIR . 'templates/maintenance.php';
		exit;
	}

	/**
	 * Remind logged-in staff that maintenance mode is on.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar_notice( $bar ) {
		if ( ! self::is_active() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'wwwml-maintenance',
				'title' => '<span style="color:#ffb900;">&#9888; ' . esc_html__( 'Maintenance mode is ON', 'wayneswebworld-master-login' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=wwwml-master-login#wwwml-maintenance' ),
			)
		);
	}
}
