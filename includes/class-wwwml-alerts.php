<?php
/**
 * HTML email alerts (layout carried over from Login Notifier, with all values escaped).
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Alerts {

	/**
	 * Site name used in emails.
	 */
	private static function site_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Alert: an IP was locked out.
	 *
	 * @param string $user     Last username tried.
	 * @param string $ip       Address.
	 * @param int    $attempts Failed attempts.
	 * @param int    $minutes  Lockout length.
	 */
	public static function lockout( $user, $ip, $attempts, $minutes ) {
		if ( ! WWWML_Settings::get( 'alert_on_lockout' ) ) {
			return;
		}
		self::send(
			/* translators: %s: site name */
			sprintf( __( '[%s] Login lockout', 'wayneswebworld-master-login' ), self::site_name() ),
			__( 'IP locked out', 'wayneswebworld-master-login' ),
			'#d63638',
			/* translators: 1: attempts, 2: length such as "15 minutes" or "30 days" */
			sprintf( __( 'After %1$d failed login attempts this IP address has been locked out of the login page for %2$s.', 'wayneswebworld-master-login' ), $attempts, WWWML_Lockout::describe_minutes( $minutes ) ),
			array(
				__( 'Last username tried', 'wayneswebworld-master-login' ) => WWWML_Log::clean_user( $user ),
				__( 'IP address', 'wayneswebworld-master-login' )          => $ip,
				__( 'Date', 'wayneswebworld-master-login' )                => wp_date( 'F j, Y, g:i a' ),
			)
		);
	}

	/**
	 * Alert: successful login.
	 *
	 * @param string $user Username.
	 * @param string $ip   Address.
	 */
	public static function success( $user, $ip ) {
		if ( ! WWWML_Settings::get( 'alert_on_success' ) ) {
			return;
		}
		if ( WWWML_Settings::get( 'skip_whitelisted' ) && WWWML_IP::is_whitelisted( $ip ) ) {
			return;
		}
		self::send(
			/* translators: %s: site name */
			sprintf( __( '[%s] Successful login', 'wayneswebworld-master-login' ), self::site_name() ),
			__( 'Successful login', 'wayneswebworld-master-login' ),
			'#3b82f6',
			__( 'Someone has just logged in to your website. If this wasn\'t you, change your password straight away.', 'wayneswebworld-master-login' ),
			array(
				__( 'User', 'wayneswebworld-master-login' )       => $user,
				__( 'IP address', 'wayneswebworld-master-login' ) => $ip,
				__( 'Date', 'wayneswebworld-master-login' )       => wp_date( 'F j, Y, g:i a' ),
			)
		);
	}

	/**
	 * Email the one-time unlock link to the site owner.
	 *
	 * @param string $ip      Locked IP that asked.
	 * @param string $url     Unlock URL.
	 * @param int    $minutes Link lifetime.
	 */
	public static function unlock_link( $ip, $url, $minutes ) {
		return self::send(
			/* translators: %s: site name */
			sprintf( __( '[%s] Your login unlock link', 'wayneswebworld-master-login' ), self::site_name() ),
			__( 'Unlock request', 'wayneswebworld-master-login' ),
			'#1a7f37',
			/* translators: %d: minutes */
			sprintf( __( 'Someone on the login page asked for an unlock link. If it was you, click the button below. The link works once and expires in %d minutes. If it wasn\'t you, ignore this email – nothing will change.', 'wayneswebworld-master-login' ), $minutes ),
			array(
				__( 'Requested from IP', 'wayneswebworld-master-login' ) => $ip,
				__( 'Date', 'wayneswebworld-master-login' )              => wp_date( 'F j, Y, g:i a' ),
			),
			array(
				'url'   => $url,
				'label' => __( 'Unlock my login', 'wayneswebworld-master-login' ),
			)
		);
	}

	/**
	 * Send a test alert to the configured address.
	 */
	public static function test() {
		return self::send(
			/* translators: %s: site name */
			sprintf( __( '[%s] Test alert', 'wayneswebworld-master-login' ), self::site_name() ),
			__( 'Test alert', 'wayneswebworld-master-login' ),
			'#3b82f6',
			__( 'This is a test from Master Login. If you can read this, your alerts are working.', 'wayneswebworld-master-login' ),
			array(
				__( 'Sent by', 'wayneswebworld-master-login' ) => wp_get_current_user()->user_login,
				__( 'Date', 'wayneswebworld-master-login' )    => wp_date( 'F j, Y, g:i a' ),
			)
		);
	}

	/**
	 * Build and send the HTML email.
	 *
	 * @param string $subject Subject line.
	 * @param string $status  Status label.
	 * @param string $color   Status colour.
	 * @param string $intro   Intro paragraph.
	 * @param array  $rows    Label => value.
	 * @param array  $button  Optional ['url' => , 'label' => ].
	 */
	private static function send( $subject, $status, $color, $intro, array $rows, array $button = array() ) {
		$navy = '#1a3154';
		$site = self::site_name();

		$rows_html = '';
		foreach ( $rows as $label => $value ) {
			$rows_html .= '<tr><td height="5"></td></tr><tr><td bgcolor="' . $navy . '" align="center" style="padding:8px;color:#ffffff;font-size:15px;"><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</td></tr>';
		}

		$button_html = '';
		if ( ! empty( $button['url'] ) ) {
			$button_html = '<p style="text-align:center;margin:30px 0 0;"><a href="' . esc_url( $button['url'] ) . '" style="background:#1a7f37;color:#ffffff;padding:14px 28px;border-radius:4px;text-decoration:none;font-weight:bold;display:inline-block;">' . esc_html( $button['label'] ) . '</a></p>';
		}

		$message = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
			. '<body style="margin:0;padding:0;background-color:#f4f4f4;font-family:Arial,sans-serif;">'
			. '<table width="100%" border="0" cellspacing="0" cellpadding="20" bgcolor="#f4f4f4"><tr><td align="center">'
			. '<table width="600" border="0" cellspacing="0" cellpadding="0" bgcolor="#ffffff" style="border-collapse:collapse;max-width:600px;">'
			. '<tr><td bgcolor="' . $navy . '" align="center" style="padding:40px 20px;">'
			. '<div style="font-size:45px;margin-bottom:10px;">&#128273;</div>'
			. '<h1 style="color:#ffffff;font-size:22px;margin:0;text-transform:uppercase;letter-spacing:2px;">' . esc_html__( 'Security Event', 'wayneswebworld-master-login' ) . '</h1>'
			. '<div style="color:rgba(255,255,255,0.7);font-size:12px;margin-top:8px;font-weight:bold;letter-spacing:1px;">' . esc_html( $site ) . '</div>'
			. '</td></tr>'
			. '<tr><td style="padding:40px;">'
			. '<span style="font-size:14px;font-weight:bold;color:' . esc_attr( $color ) . ';text-transform:uppercase;display:block;margin-bottom:15px;">' . esc_html( $status ) . '</span>'
			. '<p style="color:#333333;line-height:1.6;margin-bottom:30px;">' . esc_html( $intro ) . '</p>'
			. '<table width="100%" border="0" cellspacing="0" cellpadding="0">'
			. '<tr><td bgcolor="' . $navy . '" align="center" style="padding:12px;color:#ffffff;font-weight:bold;text-transform:uppercase;letter-spacing:1px;">' . esc_html__( 'Event details', 'wayneswebworld-master-login' ) . '</td></tr>'
			. $rows_html
			. '</table>'
			. $button_html
			. '</td></tr>'
			. ( apply_filters( 'wwwml_show_footer_branding', true )
				? '<tr><td align="center" style="padding:30px;color:#666666;font-size:13px;">'
					. esc_html__( 'Secured by', 'wayneswebworld-master-login' ) . ' <strong>' . esc_html( WWWML_Login_UI::product_label() ) . '</strong><br>'
					. '<a href="' . esc_url( wwwml_author_url() ) . '" style="color:#1a4180;text-decoration:none;font-weight:bold;">Wayne\'s Web World</a>'
					. '</td></tr>'
				: '' )
			. '</table></td></tr></table></body></html>';

		return wp_mail( WWWML_Settings::alert_email(), $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
