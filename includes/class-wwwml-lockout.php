<?php
/**
 * Brute-force lockouts that can never lock the owner out for good:
 *  - the whitelist (single IPs or ranges) always wins,
 *  - lockouts are temporary and only cover the login page,
 *  - a one-time unlock link can be emailed to the site owner from the block page,
 *  - define( 'WWWML_DISABLE_LOCKOUT', true ) in wp-config.php switches blocking off.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Lockout {

	const LOCKOUTS_OPTION   = 'wwwml_lockouts';
	const UNLOCK_LIFETIME   = 30; // Minutes an emailed unlock link stays valid.
	const UNLOCK_COOLDOWN   = 10; // Minutes between unlock emails per IP.
	const UNLOCK_HOURLY_CAP = 5;  // Unlock emails per hour, site-wide.

	/** @var string Message shown on the block page. */
	private static $notice = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'login_init', array( __CLASS__, 'login_init' ), 1 );
		add_filter( 'authenticate', array( __CLASS__, 'check_locked' ), 99, 3 );
		add_filter( 'authenticate', array( __CLASS__, 'generic_errors' ), 100, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'login_failed' ), 10, 2 );
		add_action( 'wp_login', array( __CLASS__, 'login_success' ), 10, 2 );
		add_filter( 'login_message', array( __CLASS__, 'login_message' ), 20 );

		// REST API logins with an application password skip the normal login hooks – cover them too.
		add_action( 'application_password_failed_authentication', array( __CLASS__, 'app_password_failed' ), 20 );
		add_filter( 'wp_is_application_passwords_available', array( __CLASS__, 'app_passwords_when_locked' ), 99 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'generic_rest_errors' ), 99 );
	}

	/**
	 * Which "door" this request came through, for the log: login page, XML-RPC, REST API …
	 */
	public static function request_source() {
		global $pagenow;
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return 'XML-RPC';
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised below.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check.
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || isset( $_GET['rest_route'] ) || false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) ) {
			return 'REST API';
		}
		if ( 'wp-login.php' === $pagenow ) {
			return __( 'login page', 'wayneswebworld-master-login' );
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return 'AJAX';
		}
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = sanitize_text_field( rawurldecode( $path ) );
		if ( strlen( $path ) > 60 ) {
			$path = substr( $path, 0, 57 ) . '...';
		}
		return '' === $path ? __( 'other', 'wayneswebworld-master-login' ) : $path;
	}

	/**
	 * "attempt 2 of 5" → "attempt 2 of 5 (via XML-RPC)".
	 *
	 * @param string $note Note.
	 */
	private static function with_source( $note ) {
		/* translators: 1: log note, 2: where the attempt came from, e.g. "XML-RPC" */
		return sprintf( __( '%1$s (via %2$s)', 'wayneswebworld-master-login' ), $note, self::request_source() );
	}

	/**
	 * A REST API login with a wrong username or application password.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function app_password_failed( $error ) {
		if ( ! $error instanceof WP_Error || self::is_locked() ) {
			return;
		}
		// Normal logins and XML-RPC also pass through here, but are counted (with the username)
		// by wp_login_failed. Only REST requests with a Basic-auth username are handled here.
		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ! isset( $_SERVER['PHP_AUTH_USER'] ) ) {
			return;
		}
		// Only real guesses count (not "application passwords are turned off" etc).
		if ( ! array_intersect( array( 'invalid_username', 'invalid_email', 'incorrect_password' ), $error->get_error_codes() ) ) {
			return;
		}
		$username = isset( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ) : '';
		self::login_failed( $username, $error );
	}

	/**
	 * A locked-out IP can't use application passwords either (the request just isn't logged in).
	 *
	 * @param bool $available Available.
	 */
	public static function app_passwords_when_locked( $available ) {
		// Only API requests carrying a username/password are checked (keeps normal page loads fast).
		if ( $available && isset( $_SERVER['PHP_AUTH_USER'] ) && self::is_locked() ) {
			return false;
		}
		return $available;
	}

	/**
	 * Don't let the REST API reveal whether a username exists.
	 *
	 * @param WP_Error|null|true $result Authentication result.
	 */
	public static function generic_rest_errors( $result ) {
		if ( ! is_wp_error( $result ) || ! WWWML_Settings::get( 'generic_errors' ) ) {
			return $result;
		}
		if ( array_intersect( array( 'invalid_username', 'incorrect_password', 'invalid_email' ), $result->get_error_codes() ) ) {
			return new WP_Error( 'wwwml_invalid_login', __( 'The username, email address or password is incorrect.', 'wayneswebworld-master-login' ), array( 'status' => 401 ) );
		}
		return $result;
	}

	/**
	 * Is blocking switched off (setting or wp-config emergency switch)?
	 */
	public static function is_disabled() {
		if ( defined( 'WWWML_DISABLE_LOCKOUT' ) && WWWML_DISABLE_LOCKOUT ) {
			return true;
		}
		return ! WWWML_Settings::get( 'enable_lockout' );
	}

	/* ------------------------------------------------------------------
	 * Lockout storage
	 * ---------------------------------------------------------------- */

	/**
	 * Active lockouts (expired ones are removed).
	 *
	 * @return array ip => [ 'until' => int, 'user' => string, 'attempts' => int ]
	 */
	public static function get_lockouts() {
		$all = get_option( self::LOCKOUTS_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$now = time();
		$active = array();
		foreach ( $all as $ip => $data ) {
			if ( isset( $data['until'] ) && (int) $data['until'] > $now ) {
				$active[ $ip ] = $data;
			}
		}
		if ( count( $active ) !== count( $all ) ) {
			update_option( self::LOCKOUTS_OPTION, $active, false );
		}
		return $active;
	}

	/**
	 * Is this IP currently locked out? Whitelisted IPs never are.
	 *
	 * @param string|null $ip Address.
	 */
	public static function is_locked( $ip = null ) {
		if ( self::is_disabled() ) {
			return false;
		}
		$ip = null === $ip ? WWWML_IP::current() : $ip;
		if ( WWWML_IP::is_whitelisted( $ip ) ) {
			return false;
		}
		$lockouts = self::get_lockouts();
		return isset( $lockouts[ $ip ] );
	}

	/**
	 * Minutes left on a lockout.
	 *
	 * @param string $ip Address.
	 */
	public static function minutes_left( $ip ) {
		$lockouts = self::get_lockouts();
		if ( ! isset( $lockouts[ $ip ] ) ) {
			return 0;
		}
		return max( 1, (int) ceil( ( $lockouts[ $ip ]['until'] - time() ) / MINUTE_IN_SECONDS ) );
	}

	/**
	 * Lock an IP out.
	 *
	 * @param string $ip       Address.
	 * @param string $user     Last username tried.
	 * @param int    $attempts Failed attempts.
	 */
	public static function lock( $ip, $user, $attempts, $minutes = null ) {
		if ( null === $minutes ) {
			$minutes = (int) WWWML_Settings::get( 'lockout_minutes', 15 );

			/**
			 * Lets add-ons lengthen lockouts for repeat offenders.
			 */
			$minutes = (int) apply_filters( 'wwwml_lockout_minutes', $minutes, $ip );
		}
		$minutes = max( 1, (int) $minutes );

		$lockouts        = self::get_lockouts();
		$lockouts[ $ip ] = array(
			'until'    => time() + $minutes * MINUTE_IN_SECONDS,
			'user'     => WWWML_Log::clean_user( $user ),
			'attempts' => (int) $attempts,
		);
		update_option( self::LOCKOUTS_OPTION, $lockouts, false );
		delete_transient( self::fail_key( $ip ) );

		WWWML_Log::add( 'locked', $user, $ip, self::describe_minutes( $minutes ) );
		WWWML_Alerts::lockout( $user, $ip, $attempts, $minutes );

		do_action( 'wwwml_ip_locked', $ip, $user, $attempts, $minutes );
	}

	/**
	 * "15 minutes", "6 hours", "30 days".
	 *
	 * @param int $minutes Minutes.
	 */
	public static function describe_minutes( $minutes ) {
		$minutes = (int) $minutes;
		if ( $minutes >= 2 * DAY_IN_SECONDS / MINUTE_IN_SECONDS ) {
			/* translators: %d: days */
			return sprintf( __( '%d days', 'wayneswebworld-master-login' ), (int) round( $minutes / 1440 ) );
		}
		if ( $minutes >= 120 ) {
			/* translators: %d: hours */
			return sprintf( __( '%d hours', 'wayneswebworld-master-login' ), (int) round( $minutes / 60 ) );
		}
		/* translators: %d: minutes */
		return sprintf( __( '%d minutes', 'wayneswebworld-master-login' ), $minutes );
	}

	/**
	 * Remove a lockout and reset the failure count.
	 *
	 * @param string $ip Address.
	 */
	public static function unlock_ip( $ip ) {
		$lockouts = self::get_lockouts();
		unset( $lockouts[ $ip ] );
		update_option( self::LOCKOUTS_OPTION, $lockouts, false );
		delete_transient( self::fail_key( $ip ) );
		do_action( 'wwwml_ip_unlocked', $ip );
	}

	/**
	 * Remove every lockout.
	 */
	public static function unlock_all() {
		foreach ( array_keys( self::get_lockouts() ) as $ip ) {
			delete_transient( self::fail_key( $ip ) );
		}
		update_option( self::LOCKOUTS_OPTION, array(), false );
	}

	/**
	 * Transient key for the failure counter.
	 *
	 * @param string $ip Address.
	 */
	private static function fail_key( $ip ) {
		return 'wwwml_fail_' . md5( $ip );
	}

	/* ------------------------------------------------------------------
	 * Login hooks
	 * ---------------------------------------------------------------- */

	/**
	 * Count a failed login and lock the IP once the limit is reached.
	 *
	 * @param string        $username Username tried.
	 * @param WP_Error|null $error    Error (WP 5.4+).
	 */
	public static function login_failed( $username, $error = null ) {
		$ip = WWWML_IP::current();

		// Already locked – the attempt was refused before the password was checked.
		if ( $error instanceof WP_Error && in_array( 'wwwml_locked', $error->get_error_codes(), true ) ) {
			return;
		}

		// One request = one attempt (some requests pass through two login checks).
		static $counted = false;
		if ( $counted ) {
			return;
		}
		$counted = true;

		if ( WWWML_IP::is_whitelisted( $ip ) ) {
			$why = WWWML_IP::in_list( $ip ) ? __( 'whitelisted – not counted', 'wayneswebworld-master-login' ) : __( 'trusted device – not counted', 'wayneswebworld-master-login' );
			WWWML_Log::add( 'failed', $username, $ip, self::with_source( $why ) );
			return;
		}

		if ( self::is_disabled() ) {
			WWWML_Log::add( 'failed', $username, $ip, self::with_source( __( 'lockouts are switched off – not counted', 'wayneswebworld-master-login' ) ) );
			return;
		}

		$key      = self::fail_key( $ip );
		$attempts = (int) get_transient( $key ) + 1;
		$max      = (int) WWWML_Settings::get( 'max_attempts', 5 );
		$window   = (int) WWWML_Settings::get( 'lockout_minutes', 15 ) * MINUTE_IN_SECONDS;

		/* translators: 1: attempt number, 2: limit */
		WWWML_Log::add( 'failed', $username, $ip, self::with_source( sprintf( __( 'attempt %1$d of %2$d', 'wayneswebworld-master-login' ), $attempts, $max ) ) );

		if ( $attempts >= $max ) {
			self::lock( $ip, $username, $attempts );
		} else {
			set_transient( $key, $attempts, $window );
		}
	}

	/**
	 * Successful login: reset the counter, log and alert.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User object.
	 */
	public static function login_success( $user_login, $user = null ) {
		$ip = WWWML_IP::current();
		delete_transient( self::fail_key( $ip ) );
		WWWML_Log::add( 'success', $user_login, $ip );
		WWWML_Alerts::success( $user_login, $ip );
	}

	/**
	 * Refuse authentication from a locked IP (also covers XML-RPC).
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 */
	public static function check_locked( $user, $username, $password ) {
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}
		$ip = WWWML_IP::current();
		if ( ! self::is_locked( $ip ) ) {
			return $user;
		}
		return new WP_Error(
			'wwwml_locked',
			sprintf(
				/* translators: %d: minutes */
				__( '<strong>Error:</strong> Too many failed login attempts. Please try again in %d minutes.', 'wayneswebworld-master-login' ),
				self::minutes_left( $ip )
			)
		);
	}

	/**
	 * Replace "unknown username" / "wrong password" with one message so
	 * attackers can't discover which usernames exist.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 */
	public static function generic_errors( $user, $username, $password ) {
		if ( ! WWWML_Settings::get( 'generic_errors' ) || ! is_wp_error( $user ) ) {
			return $user;
		}
		$revealing = array( 'invalid_username', 'incorrect_password', 'invalid_email' );
		if ( array_intersect( $revealing, $user->get_error_codes() ) ) {
			return new WP_Error( 'wwwml_invalid_login', __( '<strong>Error:</strong> The username, email address or password is incorrect.', 'wayneswebworld-master-login' ) );
		}
		return $user;
	}

	/**
	 * Messages on the normal login screen.
	 *
	 * @param string $message Existing message HTML.
	 */
	public static function login_message( $message ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['wwwml_unlocked'] ) ) {
			$message .= '<p class="message">' . esc_html__( 'You have been unlocked. You can log in now.', 'wayneswebworld-master-login' ) . '</p>';
		}
		return $message;
	}

	/* ------------------------------------------------------------------
	 * Block page + emailed unlock link
	 * ---------------------------------------------------------------- */

	/**
	 * Runs on every wp-login.php request.
	 */
	public static function login_init() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; each handler verifies.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		if ( 'wwwml_unlock' === $action ) {
			self::handle_unlock_link();
			return;
		}

		$ip = WWWML_IP::current();
		if ( ! self::is_locked( $ip ) ) {
			return;
		}

		if ( 'wwwml_unlock_request' === $action && 'POST' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			self::handle_unlock_request( $ip );
		}

		/**
		 * Lets add-ons process its own unlock methods (e.g. authenticator code)
		 * before the block page is shown.
		 */
		do_action( 'wwwml_block_page_request', $ip );

		if ( self::is_locked( $ip ) ) {
			self::render_block_page( $ip );
		}
	}

	/**
	 * A locked visitor asked for an unlock link – email it to the site owner only.
	 *
	 * @param string $ip Address.
	 */
	private static function handle_unlock_request( $ip ) {
		if ( ! isset( $_POST['wwwml_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wwwml_nonce'] ) ), 'wwwml_unlock_request' ) ) {
			self::$notice = __( 'That form expired. Please try again.', 'wayneswebworld-master-login' );
			return;
		}

		$ip_key = 'wwwml_unlock_sent_' . md5( $ip );
		if ( get_transient( $ip_key ) ) {
			self::$notice = __( 'An unlock email was sent recently. Please check the site owner\'s inbox (and spam folder).', 'wayneswebworld-master-login' );
			return;
		}

		$hourly = (int) get_transient( 'wwwml_unlock_hourly' );
		if ( $hourly >= self::UNLOCK_HOURLY_CAP ) {
			self::$notice = __( 'Too many unlock requests right now. Please wait for the lockout to expire.', 'wayneswebworld-master-login' );
			return;
		}

		$token = wp_generate_password( 40, false, false );
		set_transient(
			'wwwml_unlock_' . hash( 'sha256', $token ),
			array(
				'ip'      => $ip,
				'created' => time(),
			),
			self::UNLOCK_LIFETIME * MINUTE_IN_SECONDS
		);

		$url = add_query_arg(
			array(
				'action' => 'wwwml_unlock',
				'token'  => $token,
			),
			wp_login_url()
		);

		WWWML_Alerts::unlock_link( $ip, $url, self::UNLOCK_LIFETIME );

		set_transient( $ip_key, 1, self::UNLOCK_COOLDOWN * MINUTE_IN_SECONDS );
		set_transient( 'wwwml_unlock_hourly', $hourly + 1, HOUR_IN_SECONDS );
		WWWML_Log::add( 'unlock_request', '', $ip );

		self::$notice = __( 'If you are the site owner, an unlock link has been emailed to the site\'s alert address. It works once and expires in 30 minutes.', 'wayneswebworld-master-login' );
	}

	/**
	 * The owner opened the emailed unlock link.
	 *
	 * Opening the link (GET) only shows a "Confirm unlock" button. The unlock happens
	 * when that button is pressed (POST). Email virus scanners that pre-open links
	 * therefore can't use up the link or get their own IP whitelisted.
	 */
	private static function handle_unlock_link() {
		// phpcs:disable WordPress.Security.NonceVerification -- the one-time token is the credential; POST also carries a nonce.
		$raw   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ( isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '' );
		// phpcs:enable
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $raw );
		$key   = 'wwwml_unlock_' . hash( 'sha256', $token );
		$data  = '' !== $token ? get_transient( $key ) : false;
		$ip    = WWWML_IP::current();

		if ( ! is_array( $data ) ) {
			if ( self::is_locked( $ip ) ) {
				self::$notice = __( 'That unlock link is invalid, already used or has expired. You can request a new one below.', 'wayneswebworld-master-login' );
				self::render_block_page( $ip );
			}
			self::render_message_page(
				__( 'Link expired', 'wayneswebworld-master-login' ),
				__( 'That unlock link is invalid, already used or has expired. If you are still locked out, request a new link from the login page.', 'wayneswebworld-master-login' )
			);
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' !== $method ) {
			self::render_confirm_page( $token, $data, $ip );
		}

		if ( ! isset( $_POST['wwwml_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wwwml_nonce'] ) ), 'wwwml_unlock_confirm' ) ) {
			self::$notice = __( 'That form expired. Please press the button again.', 'wayneswebworld-master-login' );
			self::render_confirm_page( $token, $data, $ip );
		}

		delete_transient( $key ); // One use only.

		self::unlock_ip( $ip );
		if ( ! empty( $data['ip'] ) && $data['ip'] !== $ip ) {
			self::unlock_ip( $data['ip'] );
		}
		/* translators: %s: IP address that asked for the link */
		WWWML_Log::add( 'unlocked', '', $ip, sprintf( __( 'via emailed unlock link (requested from %s)', 'wayneswebworld-master-login' ), isset( $data['ip'] ) ? $data['ip'] : '?' ) );

		if ( WWWML_Settings::get( 'whitelist_on_unlock' ) && ! WWWML_IP::is_whitelisted( $ip ) ) {
			/* translators: %s: date */
			WWWML_IP::add_to_whitelist( $ip, sprintf( __( 'added by unlock link %s', 'wayneswebworld-master-login' ), wp_date( 'Y-m-d' ) ) );
			WWWML_Log::add( 'whitelisted', '', $ip );
		}

		wp_safe_redirect( add_query_arg( 'wwwml_unlocked', '1', wp_login_url() ) );
		exit;
	}

	/**
	 * "Confirm unlock" page shown when the emailed link is opened.
	 *
	 * @param string $token Unlock token.
	 * @param array  $data  Token data.
	 * @param string $ip    Current IP.
	 */
	private static function render_confirm_page( $token, array $data, $ip ) {
		$action = add_query_arg( 'action', 'wwwml_unlock', wp_login_url() );
		$asked  = isset( $data['ip'] ) ? $data['ip'] : '';
		ob_start();
		?>
		<p>
			<?php
			if ( $asked && $asked !== $ip ) {
				printf(
					/* translators: 1: IP that asked, 2: current IP */
					esc_html__( 'This will unlock %1$s (where the request came from) and %2$s (the device you are using now).', 'wayneswebworld-master-login' ),
					'<strong>' . esc_html( $asked ) . '</strong>',
					'<strong>' . esc_html( $ip ) . '</strong>'
				);
			} else {
				printf(
					/* translators: %s: IP address */
					esc_html__( 'This will unlock %s.', 'wayneswebworld-master-login' ),
					'<strong>' . esc_html( $ip ) . '</strong>'
				);
			}
			?>
		</p>
		<?php if ( WWWML_Settings::get( 'whitelist_on_unlock' ) && ! WWWML_IP::is_whitelisted( $ip ) ) : ?>
			<p><?php esc_html_e( 'The device you are using now will also be added to the whitelist.', 'wayneswebworld-master-login' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $action ); ?>">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<?php wp_nonce_field( 'wwwml_unlock_confirm', 'wwwml_nonce' ); ?>
			<button type="submit"><?php esc_html_e( 'Confirm unlock', 'wayneswebworld-master-login' ); ?></button>
		</form>
		<?php
		self::render_message_page( __( 'Unlock your login', 'wayneswebworld-master-login' ), ob_get_clean(), true, 200 );
	}

	/**
	 * Simple branded page (used for the confirm and "expired" screens).
	 *
	 * @param string $title   Heading.
	 * @param string $content Text, or HTML when $is_html is true (must already be escaped).
	 * @param bool   $is_html Whether $content is pre-escaped HTML.
	 * @param int    $status  HTTP status.
	 */
	private static function render_message_page( $title, $content, $is_html = false, $status = 200 ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $title ); ?></title>
	<?php self::print_page_styles(); ?>
</head>
<body>
	<div class="wwwml-box">
		<h1><?php echo esc_html( $title ); ?></h1>
		<?php if ( self::$notice ) : ?>
			<p class="wwwml-notice"><?php echo esc_html( self::$notice ); ?></p>
		<?php endif; ?>
		<?php
		if ( $is_html ) {
			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped when built.
		} else {
			echo '<p>' . esc_html( $content ) . '</p>';
		}
		?>
		<p style="margin-top:20px;"><a href="<?php echo esc_url( wp_login_url() ); ?>">&larr; <?php esc_html_e( 'Back to the login page', 'wayneswebworld-master-login' ); ?></a></p>
		<?php echo WWWML_Login_UI::branding_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in branding_html(). ?>
	</div>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Print the shared CSS for our standalone pages through the WordPress styles API.
	 */
	public static function print_page_styles() {
		wp_register_style( 'wwwml-page', false, array(), WWWML_VERSION );
		wp_add_inline_style( 'wwwml-page', self::page_css() );
		wp_print_styles( 'wwwml-page' );
	}

	/**
	 * Shared CSS for our standalone pages, built from the login design colours.
	 */
	private static function page_css() {
		$opt    = WWWML_Settings::all();
		$c      = function ( $key, $fallback ) use ( $opt ) {
			$v = isset( $opt[ $key ] ) ? sanitize_hex_color( $opt[ $key ] ) : '';
			return $v ? $v : $fallback;
		};
		$bg     = $c( 'bg_color', '#121212' );
		$card   = $c( 'form_bg_color', '#1e1e1e' );
		$text   = $c( 'text_color', '#e0e0e0' );
		$accent = $c( 'accent_color', '#00e5ff' );
		$btn_bg = $c( 'button_bg', '#00e5ff' );
		$btn_tx = $c( 'button_text', '#121212' );
		return "body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;background:{$bg};color:{$text};font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;}"
			. ".wwwml-box{background:{$card};border:1px solid rgba(255,255,255,.1);border-left:5px solid {$accent};border-radius:8px;max-width:440px;width:100%;padding:36px;box-shadow:0 10px 30px rgba(0,0,0,.6);}"
			. "h1{margin:0 0 12px;font-size:22px;color:{$accent};}"
			. "p{line-height:1.6;font-size:14px;margin:0 0 16px;}"
			. ".wwwml-notice{background:rgba(255,255,255,.06);border-radius:4px;padding:12px;}"
			. "button{background:{$btn_bg};color:{$btn_tx};border:0;border-radius:4px;padding:12px 18px;font-weight:700;cursor:pointer;width:100%;font-size:14px;}"
			. "small{display:block;opacity:.7;margin-top:10px;font-size:12px;line-height:1.5;}"
			. "a{color:{$accent};}";
	}

	/**
	 * Show the "locked out" page (login page only – the rest of the site still works).
	 *
	 * @param string $ip Address.
	 */
	public static function render_block_page( $ip ) {
		$minutes = self::minutes_left( $ip );
		$action  = add_query_arg( 'action', 'wwwml_unlock_request', wp_login_url() );

		status_header( 403 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php esc_html_e( 'Login temporarily locked', 'wayneswebworld-master-login' ); ?></title>
	<?php self::print_page_styles(); ?>
</head>
<body>
	<div class="wwwml-box">
		<h1><?php esc_html_e( 'Login temporarily locked', 'wayneswebworld-master-login' ); ?></h1>
		<p>
			<?php
			printf(
				/* translators: 1: IP address, 2: minutes */
				esc_html__( 'Too many failed login attempts came from your IP address (%1$s). You can try again in about %2$s.', 'wayneswebworld-master-login' ),
				esc_html( $ip ),
				esc_html( self::describe_minutes( $minutes ) )
			);
			?>
		</p>

		<?php if ( self::$notice ) : ?>
			<p class="wwwml-notice"><?php echo esc_html( self::$notice ); ?></p>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( $action ); ?>">
			<?php wp_nonce_field( 'wwwml_unlock_request', 'wwwml_nonce' ); ?>
			<button type="submit"><?php esc_html_e( 'Email me an unlock link', 'wayneswebworld-master-login' ); ?></button>
			<small><?php esc_html_e( 'Site owner? A one-time unlock link will be emailed to this website\'s alert address – not to anyone else.', 'wayneswebworld-master-login' ); ?></small>
		</form>

		<?php
		/**
		 * Lets add-ons add more unlock options (e.g. authenticator code).
		 */
		do_action( 'wwwml_block_page_after_form', $ip );
		?>

		<p style="margin-top:20px;"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; <?php esc_html_e( 'Back to the website', 'wayneswebworld-master-login' ); ?></a></p>
		<?php echo WWWML_Login_UI::branding_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in branding_html(). ?>
	</div>
</body>
</html>
		<?php
		exit;
	}
}
