<?php
/**
 * Admin screen: settings with live preview, locked-out IPs, activity log.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Admin {

	const PAGE = 'wwwml-master-login';

	/**
	 * Where Master Login Pro is sold.
	 */
	public static function pro_url() {
		return wwwml_author_url( 'shop/master-login-pro/' );
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WWWML_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );

		add_action( 'admin_post_wwwml_unlock_ip', array( __CLASS__, 'handle_unlock_ip' ) );
		add_action( 'admin_post_wwwml_unlock_all', array( __CLASS__, 'handle_unlock_all' ) );
		add_action( 'admin_post_wwwml_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_wwwml_test_alert', array( __CLASS__, 'handle_test_alert' ) );
		add_action( 'admin_post_wwwml_dismiss_import', array( __CLASS__, 'handle_dismiss_import' ) );
	}

	/**
	 * Admin menu entry.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Master Login', 'wayneswebworld-master-login' ),
			__( 'Master Login', 'wayneswebworld-master-login' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-lock',
			80
		);
	}

	/**
	 * Register the setting.
	 */
	public static function register() {
		register_setting(
			'wwwml_settings_group',
			WWWML_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WWWML_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Settings link on the Plugins page.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'wayneswebworld-master-login' ) . '</a>' );
		return $links;
	}

	/**
	 * "Get Master Login Pro" link in the plugin's row on the Plugins page (only while Pro isn't active).
	 *
	 * @param array  $links Row meta links.
	 * @param string $file  Plugin file.
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( WWWML_FILE ) === $file && ! defined( 'WWWMLP_VERSION' ) ) {
			$links[] = '<a href="' . esc_url( self::pro_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Master Login Pro', 'wayneswebworld-master-login' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Admin assets (our screen only).
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'wwwml-admin', WWWML_URL . 'assets/css/admin.css', array(), WWWML_VERSION );
		wp_enqueue_script( 'wwwml-admin', WWWML_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), WWWML_VERSION, true );
		wp_localize_script(
			'wwwml-admin',
			'wwwmlAdmin',
			array(
				'siteTitle'  => get_bloginfo( 'name' ),
				'currentIp'  => WWWML_IP::current(),
				'chooseLogo' => __( 'Select Custom Login Logo', 'wayneswebworld-master-login' ),
				'useImage'   => __( 'Use this image', 'wayneswebworld-master-login' ),
			)
		);
	}

	/**
	 * Admin notices: import done, old plugins still active, emergency switch on.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$imported = get_option( WWWML_Migration::NOTICE_OPTION );
		if ( is_array( $imported ) && $imported ) {
			$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=wwwml_dismiss_import' ), 'wwwml_dismiss_import' );
			echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'Master Login:', 'wayneswebworld-master-login' ) . '</strong> ';
			/* translators: %s: plugin names */
			printf( esc_html__( 'Your settings and whitelist were imported from %s. Please check them, then deactivate and delete the old plugin(s).', 'wayneswebworld-master-login' ), esc_html( implode( ' & ', $imported ) ) );
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Review settings', 'wayneswebworld-master-login' ) . '</a> | <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'wayneswebworld-master-login' ) . '</a></p></div>';
		}

		$old = array();
		if ( class_exists( 'Master_Login_Pro' ) ) {
			$old[] = 'Master Login Pro 2.x';
		}
		if ( function_exists( 'ln_handle_failed_login' ) ) {
			$old[] = 'Login Notifier';
		}
		if ( $old ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Master Login:', 'wayneswebworld-master-login' ) . '</strong> ';
			/* translators: %s: plugin names */
			printf( esc_html__( '%s is still active. It has its own lockouts that can still block you, so please deactivate and delete it.', 'wayneswebworld-master-login' ), esc_html( implode( ' & ', $old ) ) );
			echo ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'wayneswebworld-master-login' ) . '</a></p></div>';
		}

		$screen      = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$our_screens = array( 'toplevel_page_' . self::PAGE, 'plugins' );
		if ( $screen && in_array( $screen->id, $our_screens, true ) && ! WWWML_Settings::get( 'enable_lockout' ) && ! ( defined( 'WWWML_DISABLE_LOCKOUT' ) && WWWML_DISABLE_LOCKOUT ) ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Master Login:', 'wayneswebworld-master-login' ) . '</strong> ';
			esc_html_e( 'Brute-force lockouts are switched OFF, so failed logins are only logged.', 'wayneswebworld-master-login' );
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Turn them on under Security', 'wayneswebworld-master-login' ) . '</a></p></div>';
		}

		if ( defined( 'WWWML_DISABLE_LOCKOUT' ) && WWWML_DISABLE_LOCKOUT ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Master Login:', 'wayneswebworld-master-login' ) . '</strong> ';
			esc_html_e( 'Login lockouts are switched OFF by WWWML_DISABLE_LOCKOUT in wp-config.php. Remove that line once you are back in.', 'wayneswebworld-master-login' );
			echo '</p></div>';
		}
	}

	/* ------------------------------------------------------------------
	 * Action handlers
	 * ---------------------------------------------------------------- */

	/**
	 * Capability + nonce guard.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wayneswebworld-master-login' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect back to our page with a message key.
	 *
	 * @param string $msg Message key.
	 */
	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'wwwml_msg', $msg, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Unblock one IP.
	 */
	public static function handle_unlock_ip() {
		self::guard( 'wwwml_unlock_ip' );
		check_admin_referer( 'wwwml_unlock_ip' ); // Already checked in guard(); repeated here so code checkers can see it.
		$ip = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		if ( WWWML_IP::is_valid( $ip ) ) {
			WWWML_Lockout::unlock_ip( $ip );
			WWWML_Log::add( 'unlocked', wp_get_current_user()->user_login, $ip, __( 'by admin', 'wayneswebworld-master-login' ) );
		}
		self::back( 'unlocked' );
	}

	/**
	 * Unblock everyone.
	 */
	public static function handle_unlock_all() {
		self::guard( 'wwwml_unlock_all' );
		WWWML_Lockout::unlock_all();
		self::back( 'unlocked_all' );
	}

	/**
	 * Clear the activity log.
	 */
	public static function handle_clear_log() {
		self::guard( 'wwwml_clear_log' );
		WWWML_Log::clear();
		self::back( 'log_cleared' );
	}

	/**
	 * Send a test alert.
	 */
	public static function handle_test_alert() {
		self::guard( 'wwwml_test_alert' );
		self::back( WWWML_Alerts::test() ? 'test_sent' : 'test_failed' );
	}

	/**
	 * Dismiss the import notice.
	 */
	public static function handle_dismiss_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wayneswebworld-master-login' ), 403 );
		}
		check_admin_referer( 'wwwml_dismiss_import' );
		delete_option( WWWML_Migration::NOTICE_OPTION );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/* ------------------------------------------------------------------
	 * Screen
	 * ---------------------------------------------------------------- */

	/**
	 * Select box helper.
	 *
	 * @param string $id      Field id/key.
	 * @param array  $choices value => label.
	 * @param string $current Current value.
	 */
	private static function select( $id, array $choices, $current ) {
		echo '<select id="wwwml_' . esc_attr( $id ) . '" name="' . esc_attr( WWWML_OPTION . '[' . $id . ']' ) . '" class="wwwml-select">';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Checkbox helper.
	 *
	 * @param string $id    Key.
	 * @param int    $value Current.
	 * @param string $label Label.
	 */
	private static function checkbox( $id, $value, $label ) {
		echo '<label><input type="checkbox" id="wwwml_' . esc_attr( $id ) . '" name="' . esc_attr( WWWML_OPTION . '[' . $id . ']' ) . '" value="1"' . checked( 1, (int) $value, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * Colour field helper.
	 *
	 * @param string $id    Key.
	 * @param string $value Current.
	 */
	private static function color( $id, $value ) {
		echo '<input type="text" id="wwwml_' . esc_attr( $id ) . '" name="' . esc_attr( WWWML_OPTION . '[' . $id . ']' ) . '" value="' . esc_attr( $value ) . '" class="wwwml-color-picker">';
	}

	/**
	 * Messages after actions.
	 */
	private static function action_message() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg      = isset( $_GET['wwwml_msg'] ) ? sanitize_key( wp_unslash( $_GET['wwwml_msg'] ) ) : '';
		$messages = array(
			'unlocked'     => array( 'success', __( 'IP address unblocked.', 'wayneswebworld-master-login' ) ),
			'unlocked_all' => array( 'success', __( 'All lockouts cleared.', 'wayneswebworld-master-login' ) ),
			'log_cleared'  => array( 'success', __( 'Activity log cleared.', 'wayneswebworld-master-login' ) ),
			'test_sent'    => array( 'success', __( 'Test alert sent. Check your inbox (and spam folder).', 'wayneswebworld-master-login' ) ),
			'test_failed'  => array( 'error', __( 'The test alert could not be sent. Check your site\'s email settings.', 'wayneswebworld-master-login' ) ),
		);
		if ( isset( $messages[ $msg ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $msg ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $msg ][1] ) . '</p></div>';
		}
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$o          = WWWML_Settings::all();
		$fonts      = WWWML_Settings::fonts();
		$sizes      = array_combine( WWWML_Settings::sizes(), WWWML_Settings::sizes() );
		$logo_url   = ! empty( $o['logo_id'] ) ? wp_get_attachment_url( (int) $o['logo_id'] ) : '';
		$current_ip = WWWML_IP::current();
		$saved      = isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lockouts   = WWWML_Lockout::get_lockouts();
		$log        = array_reverse( WWWML_Log::all() );
		$types      = WWWML_Log::types();
		$on_list    = WWWML_IP::is_whitelisted( $current_ip );
		?>
		<div class="wrap wwwml-admin-wrap">
			<h1 class="wwwml-admin-title"><?php esc_html_e( 'Master Login — Control Center', 'wayneswebworld-master-login' ); ?> <span class="wwwml-version">v<?php echo esc_html( WWWML_VERSION ); ?></span></h1>

			<?php self::action_message(); ?>

			<?php if ( $saved ) : ?>
				<div id="wwwml-success-modal" class="wwwml-modal-overlay">
					<div class="wwwml-modal-content">
						<div class="wwwml-success-icon">&#10004;</div>
						<h2><?php esc_html_e( 'Settings Saved Successfully!', 'wayneswebworld-master-login' ); ?></h2>
						<p><?php esc_html_e( 'Your configuration has been updated.', 'wayneswebworld-master-login' ); ?></p>
						<button type="button" class="button button-primary wwwml-modal-close-btn"><?php esc_html_e( 'Continue', 'wayneswebworld-master-login' ); ?></button>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! $on_list ) : ?>
				<div class="wwwml-callout">
					<?php
					printf(
						/* translators: %s: IP address */
						esc_html__( 'Your current IP address (%s) is not on the whitelist. You can add it under "Security" below. If your ISP changes your IP, the emailed unlock link will still get you back in.', 'wayneswebworld-master-login' ),
						'<strong>' . esc_html( $current_ip ) . '</strong>'
					);
					?>
				</div>
			<?php endif; ?>

			<div class="wwwml-dashboard-container">
				<div class="wwwml-settings-column">
					<form method="post" action="options.php">
						<?php settings_fields( 'wwwml_settings_group' ); ?>

						<h2 class="wwwml-section-heading"><?php esc_html_e( '1. Login Page Colours & Typography', 'wayneswebworld-master-login' ); ?></h2>
						<table class="form-table wwwml-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Custom login design', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Untick to use the standard WordPress login look.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::checkbox( 'enable_login_design', $o['enable_login_design'], __( 'Use my branded login page', 'wayneswebworld-master-login' ) ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Background colour', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Full-page background.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::color( 'bg_color', $o['bg_color'] ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Form box background', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'The login card.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::color( 'form_bg_color', $o['form_bg_color'] ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Text colour, font & size', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Labels and general text.', 'wayneswebworld-master-login' ); ?></span></th>
								<td class="wwwml-inline"><?php self::color( 'text_color', $o['text_color'] ); self::select( 'text_font', $fonts, $o['text_font'] ); self::select( 'text_size', $sizes, $o['text_size'] ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Accent colour', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Focus rings, borders and highlights.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::color( 'accent_color', $o['accent_color'] ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button background', 'wayneswebworld-master-login' ); ?></th>
								<td><?php self::color( 'button_bg', $o['button_bg'] ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button text colour', 'wayneswebworld-master-login' ); ?></th>
								<td><?php self::color( 'button_text', $o['button_text'] ); ?></td>
							</tr>
						</table>

						<h2 class="wwwml-section-heading"><?php esc_html_e( '2. Branding & Logo', 'wayneswebworld-master-login' ); ?></h2>
						<table class="form-table wwwml-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Custom login logo', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Replaces the WordPress logo.', 'wayneswebworld-master-login' ); ?></span></th>
								<td>
									<div id="wwwml-logo-preview-wrapper">
										<?php if ( $logo_url ) : ?>
											<img src="<?php echo esc_url( $logo_url ); ?>" alt="" class="wwwml-logo-thumb">
										<?php endif; ?>
									</div>
									<input type="hidden" id="wwwml_logo_id" name="<?php echo esc_attr( WWWML_OPTION ); ?>[logo_id]" value="<?php echo esc_attr( $o['logo_id'] ); ?>">
									<button type="button" class="button button-secondary" id="wwwml-upload-logo-btn"><?php esc_html_e( 'Select / Upload Logo', 'wayneswebworld-master-login' ); ?></button>
									<button type="button" class="button button-link-delete" id="wwwml-remove-logo-btn"><?php esc_html_e( 'Remove Logo', 'wayneswebworld-master-login' ); ?></button>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Version number', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Shown in the "Secured by" credit (when it is on) and in alert emails. Updates automatically with each plugin update.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::checkbox( 'show_version', $o['show_version'], __( 'Show the version number', 'wayneswebworld-master-login' ) ); ?>
									<p class="wwwml-desc"><?php echo esc_html( WWWML_Login_UI::product_label() ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Credit link', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Optional. Off by default.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::checkbox( 'show_credit', $o['show_credit'], __( 'Show a small "Secured by Master Login" credit, with a link to Wayne\'s Web World, under the login, lockout and maintenance pages', 'wayneswebworld-master-login' ) ); ?></td>
							</tr>
						</table>

						<h2 class="wwwml-section-heading"><?php esc_html_e( '3. Login Text', 'wayneswebworld-master-login' ); ?></h2>
						<table class="form-table wwwml-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Header subtext', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Shown under the logo.', 'wayneswebworld-master-login' ); ?></span></th>
								<td>
									<input type="text" id="wwwml_header_text" name="<?php echo esc_attr( WWWML_OPTION ); ?>[header_text]" value="<?php echo esc_attr( $o['header_text'] ); ?>" class="large-text wwwml-dark-input">
									<div class="wwwml-inline"><?php self::color( 'header_color', $o['header_color'] ); self::select( 'header_font', $fonts, $o['header_font'] ); self::select( 'header_size', $sizes, $o['header_size'] ); ?></div>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Notice banner', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Shown above the login form.', 'wayneswebworld-master-login' ); ?></span></th>
								<td>
									<textarea id="wwwml_banner_text" name="<?php echo esc_attr( WWWML_OPTION ); ?>[banner_text]" rows="3" class="large-text wwwml-dark-input"><?php echo esc_textarea( $o['banner_text'] ); ?></textarea>
									<div class="wwwml-inline"><?php self::color( 'banner_color', $o['banner_color'] ); self::select( 'banner_font', $fonts, $o['banner_font'] ); self::select( 'banner_size', $sizes, $o['banner_size'] ); ?></div>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Remove "Lost your password?"', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Turns off password reset from the login page.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::checkbox( 'remove_lostpassword', $o['remove_lostpassword'], __( 'Hide the password reset link', 'wayneswebworld-master-login' ) ); ?></td>
							</tr>
						</table>

						<h2 class="wwwml-section-heading"><?php esc_html_e( '4. Security', 'wayneswebworld-master-login' ); ?></h2>
						<table class="form-table wwwml-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Brute-force lockout', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Locks an IP out of the login page (not the website) after too many failed attempts.', 'wayneswebworld-master-login' ); ?></span></th>
								<td>
									<?php self::checkbox( 'enable_lockout', $o['enable_lockout'], __( 'Enable lockouts', 'wayneswebworld-master-login' ) ); ?>
									<p class="wwwml-inline">
										<?php esc_html_e( 'Lock out after', 'wayneswebworld-master-login' ); ?>
										<input type="number" min="1" max="50" name="<?php echo esc_attr( WWWML_OPTION ); ?>[max_attempts]" value="<?php echo esc_attr( $o['max_attempts'] ); ?>" class="small-text">
										<?php esc_html_e( 'failed attempts, for', 'wayneswebworld-master-login' ); ?>
										<input type="number" min="1" max="43200" name="<?php echo esc_attr( WWWML_OPTION ); ?>[lockout_minutes]" value="<?php echo esc_attr( $o['lockout_minutes'] ); ?>" class="small-text">
										<?php esc_html_e( 'minutes (up to 43200 = 30 days).', 'wayneswebworld-master-login' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'IP whitelist', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'One per line. Whitelisted IPs are never locked out. Ranges are allowed (e.g. 115.186.0.0/16) and notes after a # are kept.', 'wayneswebworld-master-login' ); ?></span></th>
								<td>
									<textarea id="wwwml_ip_whitelist" name="<?php echo esc_attr( WWWML_OPTION ); ?>[ip_whitelist]" rows="5" class="large-text code wwwml-dark-input" placeholder="115.186.229.30 # home"><?php echo esc_textarea( $o['ip_whitelist'] ); ?></textarea>
									<p class="wwwml-desc">
										<?php
										/* translators: %s: IP address */
										printf( esc_html__( 'Your current IP: %s', 'wayneswebworld-master-login' ), '<strong class="wwwml-accent">' . esc_html( $current_ip ) . '</strong>' );
										?>
										<button type="button" class="button button-small" id="wwwml-add-my-ip"><?php esc_html_e( 'Add my IP', 'wayneswebworld-master-login' ); ?></button>
									</p>
									<?php self::checkbox( 'whitelist_on_unlock', $o['whitelist_on_unlock'], __( 'When I use an emailed unlock link, add my new IP to the whitelist automatically', 'wayneswebworld-master-login' ) ); ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Hide which part was wrong', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Stops attackers learning which usernames exist.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::checkbox( 'generic_errors', $o['generic_errors'], __( 'Show one generic "incorrect login" message', 'wayneswebworld-master-login' ) ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Visitor IP source', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Only change this if your site sits behind Cloudflare or a proxy.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::select( 'proxy_header', WWWML_Settings::proxy_headers(), $o['proxy_header'] ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Emergency switch', 'wayneswebworld-master-login' ); ?></th>
								<td class="wwwml-desc">
									<?php esc_html_e( 'If you are ever completely locked out, add this line to wp-config.php (via cPanel File Manager) to switch all blocking off:', 'wayneswebworld-master-login' ); ?><br>
									<code>define( 'WWWML_DISABLE_LOCKOUT', true );</code>
								</td>
							</tr>
						</table>

						<h2 class="wwwml-section-heading"><?php esc_html_e( '5. Email Alerts', 'wayneswebworld-master-login' ); ?></h2>
						<table class="form-table wwwml-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Alert & unlock email address', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Unlock links are only ever sent here.', 'wayneswebworld-master-login' ); ?></span></th>
								<td><input type="email" name="<?php echo esc_attr( WWWML_OPTION ); ?>[alert_email]" value="<?php echo esc_attr( $o['alert_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="regular-text wwwml-dark-input"></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Send alerts for', 'wayneswebworld-master-login' ); ?></th>
								<td>
									<?php self::checkbox( 'alert_on_lockout', $o['alert_on_lockout'], __( 'Lockouts', 'wayneswebworld-master-login' ) ); ?><br>
									<?php self::checkbox( 'alert_on_success', $o['alert_on_success'], __( 'Every successful login', 'wayneswebworld-master-login' ) ); ?><br>
									<?php self::checkbox( 'skip_whitelisted', $o['skip_whitelisted'], __( '…except logins from whitelisted IPs', 'wayneswebworld-master-login' ) ); ?>
								</td>
							</tr>
						</table>

						<h2 class="wwwml-section-heading" id="wwwml-maintenance"><?php esc_html_e( '6. Maintenance Mode', 'wayneswebworld-master-login' ); ?></h2>
						<table class="form-table wwwml-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Maintenance mode', 'wayneswebworld-master-login' ); ?><span class="wwwml-desc"><?php esc_html_e( 'Visitors see a maintenance screen (HTTP 503, so Google waits rather than de-indexing).', 'wayneswebworld-master-login' ); ?></span></th>
								<td><?php self::checkbox( 'maintenance_mode', $o['maintenance_mode'], __( 'Turn maintenance mode ON', 'wayneswebworld-master-login' ) ); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Screen title', 'wayneswebworld-master-login' ); ?></th>
								<td><input type="text" name="<?php echo esc_attr( WWWML_OPTION ); ?>[maintenance_title]" value="<?php echo esc_attr( $o['maintenance_title'] ); ?>" class="regular-text wwwml-dark-input"></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Message', 'wayneswebworld-master-login' ); ?></th>
								<td><textarea name="<?php echo esc_attr( WWWML_OPTION ); ?>[maintenance_msg]" rows="4" class="large-text wwwml-dark-input"><?php echo esc_textarea( $o['maintenance_msg'] ); ?></textarea></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Who can still see the site', 'wayneswebworld-master-login' ); ?></th>
								<td>
									<?php
									self::select(
										'allowed_roles',
										array(
											'administrator' => __( 'Administrators only', 'wayneswebworld-master-login' ),
											'editor'        => __( 'Editors and above', 'wayneswebworld-master-login' ),
											'read'          => __( 'Any logged-in user', 'wayneswebworld-master-login' ),
										),
										$o['allowed_roles']
									);
									?>
								</td>
							</tr>
						</table>

						<?php
						/**
						 * Lets add-ons add its own settings sections inside the form.
						 *
						 * @param array $o Current settings.
						 */
						do_action( 'wwwml_admin_sections', $o );
						?>

						<?php submit_button( __( 'Save Settings', 'wayneswebworld-master-login' ), 'primary wwwml-save', 'submit', true ); ?>
					</form>

					<h2 class="wwwml-section-heading"><?php esc_html_e( 'Currently Locked-Out IPs', 'wayneswebworld-master-login' ); ?></h2>
					<?php if ( $lockouts ) : ?>
						<table class="widefat striped wwwml-list">
							<thead><tr><th><?php esc_html_e( 'IP address', 'wayneswebworld-master-login' ); ?></th><th><?php esc_html_e( 'Last username tried', 'wayneswebworld-master-login' ); ?></th><th><?php esc_html_e( 'Time left', 'wayneswebworld-master-login' ); ?></th><th></th></tr></thead>
							<tbody>
							<?php foreach ( $lockouts as $ip => $data ) : ?>
								<tr>
									<td><code><?php echo esc_html( $ip ); ?></code></td>
									<td><?php echo esc_html( isset( $data['user'] ) ? $data['user'] : '' ); ?></td>
									<td><?php echo esc_html( WWWML_Lockout::describe_minutes( WWWML_Lockout::minutes_left( $ip ) ) ); ?></td>
									<td class="wwwml-right">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="wwwml_unlock_ip">
											<input type="hidden" name="ip" value="<?php echo esc_attr( $ip ); ?>">
											<?php wp_nonce_field( 'wwwml_unlock_ip' ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Unblock', 'wayneswebworld-master-login' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wwwml-under-table">
							<input type="hidden" name="action" value="wwwml_unlock_all">
							<?php wp_nonce_field( 'wwwml_unlock_all' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Unblock all', 'wayneswebworld-master-login' ); ?></button>
						</form>
					<?php else : ?>
						<p><?php esc_html_e( 'No IP addresses are locked out right now.', 'wayneswebworld-master-login' ); ?></p>
					<?php endif; ?>

					<h2 class="wwwml-section-heading"><?php esc_html_e( 'Activity Log', 'wayneswebworld-master-login' ); ?></h2>
					<p class="wwwml-desc">
						<?php
						/* translators: %d: number of entries */
						printf( esc_html__( 'The latest %d events. Stored privately in the database.', 'wayneswebworld-master-login' ), (int) WWWML_Log::max_entries() );
						?>
					</p>
					<?php if ( $log ) : ?>
						<table class="widefat striped wwwml-list">
							<thead><tr><th><?php esc_html_e( 'When', 'wayneswebworld-master-login' ); ?></th><th><?php esc_html_e( 'Event', 'wayneswebworld-master-login' ); ?></th><th><?php esc_html_e( 'User', 'wayneswebworld-master-login' ); ?></th><th><?php esc_html_e( 'IP', 'wayneswebworld-master-login' ); ?></th><th><?php esc_html_e( 'Details', 'wayneswebworld-master-login' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $log as $entry ) : ?>
								<?php $type = isset( $entry['type'] ) ? $entry['type'] : ''; ?>
								<tr class="wwwml-log-<?php echo esc_attr( $type ); ?>">
									<td><?php echo esc_html( wp_date( 'M j, g:i a', (int) $entry['time'] ) ); ?></td>
									<td><?php echo esc_html( isset( $types[ $type ] ) ? $types[ $type ] : $type ); ?></td>
									<td><?php echo esc_html( $entry['user'] ); ?></td>
									<td><code><?php echo esc_html( $entry['ip'] ); ?></code></td>
									<td><?php echo esc_html( isset( $entry['note'] ) ? $entry['note'] : '' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<p><?php esc_html_e( 'No activity recorded yet.', 'wayneswebworld-master-login' ); ?></p>
					<?php endif; ?>

					<div class="wwwml-under-table">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wwwml-inline-form">
							<input type="hidden" name="action" value="wwwml_test_alert">
							<?php wp_nonce_field( 'wwwml_test_alert' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Send test alert', 'wayneswebworld-master-login' ); ?></button>
						</form>
						<?php if ( $log ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wwwml-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'Clear the whole activity log?', 'wayneswebworld-master-login' ) ); ?>');">
								<input type="hidden" name="action" value="wwwml_clear_log">
								<?php wp_nonce_field( 'wwwml_clear_log' ); ?>
								<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Clear log', 'wayneswebworld-master-login' ); ?></button>
							</form>
						<?php endif; ?>
					</div>

					<?php if ( ! defined( 'WWWMLP_VERSION' ) ) : ?>
						<div class="wwwml-pro-box">
							<h2 class="wwwml-section-heading"><?php esc_html_e( 'Want more? Master Login Pro', 'wayneswebworld-master-login' ); ?></h2>
							<p><?php esc_html_e( 'Everything above stays free. The optional Pro add-on adds:', 'wayneswebworld-master-login' ); ?></p>
							<ul>
								<li><?php esc_html_e( 'Authenticator-app unlock code and trusted devices', 'wayneswebworld-master-login' ); ?></li>
								<li><?php esc_html_e( 'Custom login address (hide wp-login.php)', 'wayneswebworld-master-login' ); ?></li>
								<li><?php esc_html_e( 'Escalating lockouts, bans and XML-RPC / username protection', 'wayneswebworld-master-login' ); ?></li>
								<li><?php esc_html_e( 'Full searchable security log, CSV export and daily/weekly reports', 'wayneswebworld-master-login' ); ?></li>
								<li><?php esc_html_e( 'Active sessions, scheduled maintenance with client preview link', 'wayneswebworld-master-login' ); ?></li>
							</ul>
							<p><a class="button" href="<?php echo esc_url( self::pro_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn about Master Login Pro', 'wayneswebworld-master-login' ); ?></a></p>
						</div>
					<?php endif; ?>
				</div>

				<div class="wwwml-preview-column">
					<div class="wwwml-preview-scrolling">
						<h3><?php esc_html_e( 'Live Preview', 'wayneswebworld-master-login' ); ?></h3>
						<p class="wwwml-preview-subtitle"><?php esc_html_e( 'Changes show here as you make them.', 'wayneswebworld-master-login' ); ?></p>

						<div id="wwwml-live-preview-frame" style="background-color:<?php echo esc_attr( $o['bg_color'] ); ?>;color:<?php echo esc_attr( $o['text_color'] ); ?>;font-family:<?php echo esc_attr( $o['text_font'] ); ?>;font-size:<?php echo esc_attr( $o['text_size'] ); ?>;">
							<div class="wwwml-preview-header">
								<div id="wwwml-prev-logo-container" style="<?php echo $logo_url ? 'background-image:url(' . esc_url( $logo_url ) . ');height:80px;' : 'color:' . esc_attr( $o['accent_color'] ) . ';'; ?>">
									<?php if ( ! $logo_url ) : ?>
										<span id="wwwml-prev-sitetitle"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
									<?php endif; ?>
								</div>
								<div id="wwwml-prev-subtext" style="color:<?php echo esc_attr( $o['header_color'] ); ?>;font-family:<?php echo esc_attr( $o['header_font'] ); ?>;font-size:<?php echo esc_attr( $o['header_size'] ); ?>;"><?php echo esc_html( $o['header_text'] ); ?></div>
							</div>

							<div id="wwwml-prev-banner" class="wwwml-preview-banner" style="border-left-color:<?php echo esc_attr( $o['accent_color'] ); ?>;color:<?php echo esc_attr( $o['banner_color'] ); ?>;font-family:<?php echo esc_attr( $o['banner_font'] ); ?>;font-size:<?php echo esc_attr( $o['banner_size'] ); ?>;"><?php echo esc_html( $o['banner_text'] ); ?></div>

							<div id="wwwml-prev-card" style="background-color:<?php echo esc_attr( $o['form_bg_color'] ); ?>;">
								<label><?php esc_html_e( 'Username or Email Address', 'wayneswebworld-master-login' ); ?></label>
								<input type="text" disabled style="background:<?php echo esc_attr( $o['bg_color'] ); ?>;">
								<label class="wwwml-prev-gap"><?php esc_html_e( 'Password', 'wayneswebworld-master-login' ); ?></label>
								<input type="password" disabled style="background:<?php echo esc_attr( $o['bg_color'] ); ?>;">
								<button type="button" id="wwwml-prev-btn" style="background:<?php echo esc_attr( $o['button_bg'] ); ?>;color:<?php echo esc_attr( $o['button_text'] ); ?>;"><?php esc_html_e( 'Log In', 'wayneswebworld-master-login' ); ?></button>
							</div>

							<div id="wwwml-prev-nav" style="<?php echo $o['remove_lostpassword'] ? 'display:none;' : ''; ?>"><?php esc_html_e( 'Lost your password?', 'wayneswebworld-master-login' ); ?></div>

							<div id="wwwml-prev-footer"<?php echo WWWML_Login_UI::credit_enabled() ? '' : ' style="display:none;"'; ?>><?php echo WWWML_Login_UI::branding_html( true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in branding_html(). ?></div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
