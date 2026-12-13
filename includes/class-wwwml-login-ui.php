<?php
/**
 * Branded login page (carried over from Master Login Pro 2.9.1, with safe output).
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WWWML_Login_UI {

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( WWWML_Settings::get( 'remove_lostpassword' ) ) {
			add_filter( 'allow_password_reset', '__return_false' );
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'hide_lost_password' ) );
		}

		if ( ! WWWML_Settings::get( 'enable_login_design' ) ) {
			return;
		}

		add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'logo_url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'logo_text' ) ); // Replaces deprecated login_headertitle.
		add_filter( 'login_message', array( __CLASS__, 'banner' ), 10 );
		add_action( 'login_footer', array( __CLASS__, 'footer_branding' ) );
	}

	/**
	 * Escape text for use inside a CSS content: '...' string.
	 *
	 * @param string $text Text.
	 */
	public static function css_string( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = str_replace( array( '\\', "'", '"', '<', '>' ), array( '\\\\', "\\'", '\\"', '', '' ), $text );
		return preg_replace( '/[\r\n]+/', ' ', $text );
	}

	/**
	 * Safe colour (falls back to a default).
	 *
	 * @param string $value    Colour.
	 * @param string $fallback Default.
	 */
	private static function color( $value, $fallback ) {
		$clean = sanitize_hex_color( $value );
		return $clean ? $clean : $fallback;
	}

	/**
	 * Safe font (must be one of the allowed choices).
	 *
	 * @param string $value Font stack.
	 */
	private static function font( $value ) {
		$fonts = WWWML_Settings::fonts();
		return isset( $fonts[ $value ] ) ? $value : key( $fonts );
	}

	/**
	 * Safe size (must be one of the allowed choices).
	 *
	 * @param string $value Size.
	 */
	private static function size( $value ) {
		return in_array( $value, WWWML_Settings::sizes(), true ) ? $value : '13px';
	}

	/**
	 * Login page styles.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'wwwml-login', WWWML_URL . 'assets/css/login.css', array(), WWWML_VERSION );

		$o        = WWWML_Settings::all();
		$bg       = self::color( $o['bg_color'], '#121212' );
		$form_bg  = self::color( $o['form_bg_color'], '#1e1e1e' );
		$text     = self::color( $o['text_color'], '#e0e0e0' );
		$accent   = self::color( $o['accent_color'], '#00e5ff' );
		$btn_bg   = self::color( $o['button_bg'], '#00e5ff' );
		$btn_text = self::color( $o['button_text'], '#121212' );
		$h_color  = self::color( $o['header_color'], '#888888' );
		$b_color  = self::color( $o['banner_color'], '#b0e0e6' );
		$t_font   = self::font( $o['text_font'] );
		$h_font   = self::font( $o['header_font'] );
		$b_font   = self::font( $o['banner_font'] );
		$t_size   = self::size( $o['text_size'] );
		$h_size   = self::size( $o['header_size'] );
		$b_size   = self::size( $o['banner_size'] );
		$logo_url = ! empty( $o['logo_id'] ) ? wp_get_attachment_url( (int) $o['logo_id'] ) : '';
		$subtext  = self::css_string( $o['header_text'] );
		$focus    = self::rgba( $accent, 0.3 );

		if ( $logo_url ) {
			$logo_css = "background-image:url('" . esc_url_raw( $logo_url ) . "') !important;background-size:contain !important;background-repeat:no-repeat !important;background-position:center !important;text-indent:-9999px !important;width:100% !important;height:100px !important;min-height:100px !important;";
		} else {
			$logo_css = "color:{$accent} !important;text-indent:0 !important;background-image:none !important;";
		}

		$css = "
html, body.login { background-color:{$bg} !important; color:{$text} !important; font-family:{$t_font} !important; font-size:{$t_size} !important; }
body.login div#login form, body.login .message, body.login .success, body.login .notice, body.login #login_error {
	background:{$form_bg} !important; color:{$text} !important; border-color:rgba(255,255,255,0.1) !important; box-shadow:0 10px 30px rgba(0,0,0,0.8) !important;
}
body.login div#login h1 a { {$logo_css} }
body.login div#login h1 a::after { content:'{$subtext}'; color:{$h_color} !important; font-family:{$h_font} !important; font-size:{$h_size} !important; display:block; letter-spacing:3px; margin-top:12px; text-indent:0; }
body.login label, body.login p { color:{$text} !important; font-family:{$t_font} !important; font-size:{$t_size} !important; }
body.login input.input { background:{$bg} !important; color:{$text} !important; font-family:{$t_font} !important; }
body.login input.input:focus { border-color:{$accent} !important; box-shadow:0 0 8px {$focus} !important; }
body.login .button.button-primary, body.login p.submit .button { background:{$btn_bg} !important; color:{$btn_text} !important; border:none !important; text-shadow:none !important; }
body.login .wwwml-banner { border-left:4px solid {$accent} !important; color:{$b_color} !important; font-family:{$b_font} !important; font-size:{$b_size} !important; }
body.login #nav a, body.login #backtoblog a { color:{$text} !important; font-family:{$t_font} !important; opacity:0.7; }
body.login #nav a:hover, body.login #backtoblog a:hover { color:{$accent} !important; opacity:1; }
";
		wp_add_inline_style( 'wwwml-login', $css );
	}

	/**
	 * Hex to rgba().
	 *
	 * @param string $hex     Colour.
	 * @param float  $opacity Opacity.
	 */
	private static function rgba( $hex, $opacity ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return 'rgba(0,229,255,' . $opacity . ')';
		}
		return sprintf( 'rgba(%d,%d,%d,%s)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), $opacity );
	}

	/**
	 * Hide the "Lost your password?" link.
	 */
	public static function hide_lost_password() {
		wp_register_style( 'wwwml-hide-lost', false, array(), WWWML_VERSION );
		wp_enqueue_style( 'wwwml-hide-lost' );
		wp_add_inline_style( 'wwwml-hide-lost', 'body.login #nav{display:none !important;}' );
	}

	/**
	 * Logo links to the home page.
	 */
	public static function logo_url() {
		return home_url( '/' );
	}

	/**
	 * Logo text = site name.
	 */
	public static function logo_text() {
		return get_bloginfo( 'name' );
	}

	/**
	 * Banner above the form (only when no other message is showing).
	 *
	 * @param string $message Existing message.
	 */
	public static function banner( $message ) {
		$text = WWWML_Settings::get( 'banner_text', '' );
		if ( '' === trim( (string) $message ) && '' !== trim( (string) $text ) ) {
			return '<p class="message wwwml-banner">' . esc_html( $text ) . '</p>';
		}
		return $message;
	}

	/**
	 * Optional "Secured by" credit under the login form (only when the site owner turns it on).
	 */
	public static function footer_branding() {
		echo self::branding_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in branding_html().
	}

	/**
	 * Product name with live version numbers, e.g. "Master Login v3.1.0 + Pro v1.1.0".
	 * The numbers come from each plugin's own version constant, so they update with every release.
	 */
	public static function product_label() {
		$label = 'Master Login';
		if ( WWWML_Settings::get( 'show_version', 1 ) ) {
			$label .= ' v' . WWWML_VERSION;
		}
		/**
		 * Lets add-ons append " + Pro vX".
		 *
		 * @param string $label        Label so far.
		 * @param bool   $show_version Whether version numbers are shown.
		 */
		return (string) apply_filters( 'wwwml_product_label', $label, (bool) WWWML_Settings::get( 'show_version', 1 ) );
	}

	/**
	 * Is the public "Secured by" credit switched on?
	 * Off by default: WordPress.org plugins may only show credits on the public site
	 * when the site owner chooses to. Add-ons can also hide it (white label).
	 */
	public static function credit_enabled() {
		return WWWML_Settings::get( 'show_credit', 0 ) && apply_filters( 'wwwml_show_footer_branding', true );
	}

	/**
	 * "Secured by …" credit box used on the login, block and maintenance pages.
	 *
	 * @param bool $force Build it even when switched off (used by the admin Live Preview).
	 */
	public static function branding_html( $force = false ) {
		if ( ! $force && ! self::credit_enabled() ) {
			return '';
		}
		$accent = self::color( WWWML_Settings::get( 'accent_color' ), '#00e5ff' );
		return '<div class="wwwml-footer-box" style="max-width:340px;margin:20px auto 0;background:#2b2b2b;color:#ffffff;padding:12px;text-align:center;border-radius:4px;box-shadow:0 4px 10px rgba(0,0,0,0.3);font-size:12px;line-height:1.5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">'
			/* translators: %s: product name and version, e.g. "Master Login v3.1.0 + Pro v1.1.0" */
			. esc_html( sprintf( __( 'Secured by %s from', 'wayneswebworld-master-login' ), self::product_label() ) ) . '<br>'
			. '<a href="' . esc_url( wwwml_author_url() ) . '" target="_blank" rel="noopener noreferrer" style="color:' . esc_attr( $accent ) . ';text-decoration:underline;font-weight:600;">Wayne\'s Web World</a>'
			. '</div>';
	}
}
