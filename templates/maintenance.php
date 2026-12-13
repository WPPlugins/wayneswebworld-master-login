<?php
/**
 * Maintenance screen.
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wwwml_opt     = WWWML_Settings::all();
$wwwml_title   = '' !== $wwwml_opt['maintenance_title'] ? $wwwml_opt['maintenance_title'] : __( 'System Maintenance', 'wayneswebworld-master-login' );
$wwwml_message = '' !== $wwwml_opt['maintenance_msg'] ? $wwwml_opt['maintenance_msg'] : __( 'Our systems are currently undergoing scheduled maintenance.', 'wayneswebworld-master-login' );
$wwwml_bg      = sanitize_hex_color( $wwwml_opt['bg_color'] ) ? sanitize_hex_color( $wwwml_opt['bg_color'] ) : '#121212';
$wwwml_card    = sanitize_hex_color( $wwwml_opt['form_bg_color'] ) ? sanitize_hex_color( $wwwml_opt['form_bg_color'] ) : '#1e1e1e';
$wwwml_text    = sanitize_hex_color( $wwwml_opt['text_color'] ) ? sanitize_hex_color( $wwwml_opt['text_color'] ) : '#e0e0e0';
$wwwml_accent  = sanitize_hex_color( $wwwml_opt['accent_color'] ) ? sanitize_hex_color( $wwwml_opt['accent_color'] ) : '#00e5ff';
$wwwml_css     = 'body{background-color:' . $wwwml_bg . ';color:' . $wwwml_text . ';font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;box-sizing:border-box;}'
	. '.maintenance-box{background:' . $wwwml_card . ';border:1px solid #333;border-left:5px solid ' . $wwwml_accent . ';padding:40px;max-width:500px;width:100%;border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,.8);text-align:center;}'
	. 'h1{color:' . $wwwml_accent . ';margin-top:0;font-size:24px;text-transform:uppercase;letter-spacing:1px;}'
	. '.maintenance-msg{font-size:15px;line-height:1.6;margin-bottom:30px;opacity:.85;}'
	. '.admin-login-link{display:inline-block;background:' . $wwwml_accent . ';color:#121212;padding:10px 20px;border-radius:4px;text-decoration:none;font-weight:700;text-transform:uppercase;font-size:12px;letter-spacing:1px;}'
	. '.admin-login-link:hover{opacity:.9;}';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $wwwml_title ); ?> &ndash; <?php bloginfo( 'name' ); ?></title>
	<?php
	wp_register_style( 'wwwml-maintenance', false, array(), WWWML_VERSION );
	wp_add_inline_style( 'wwwml-maintenance', $wwwml_css );
	wp_print_styles( 'wwwml-maintenance' );
	?>
</head>
<body>
	<div class="maintenance-box">
		<h1><?php echo esc_html( $wwwml_title ); ?></h1>
		<div class="maintenance-msg"><?php echo wp_kses_post( wpautop( $wwwml_message ) ); ?></div>
		<?php
		/**
		 * Lets add-ons add a countdown etc.
		 */
		do_action( 'wwwml_maintenance_after_message' );
		?>
		<?php
		/**
		 * Lets add-ons hide this button when the login address is kept secret.
		 */
		if ( apply_filters( 'wwwml_maintenance_show_login_button', true ) ) :
			?>
			<a href="<?php echo esc_url( wp_login_url() ); ?>" class="admin-login-link"><?php esc_html_e( 'Administrator Login', 'wayneswebworld-master-login' ); ?></a>
		<?php endif; ?>
		<?php echo WWWML_Login_UI::branding_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in branding_html(). ?>
	</div>
</body>
</html>
