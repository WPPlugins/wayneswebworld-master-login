<?php
/**
 * Remove all Master Login data when the plugin is deleted from the Plugins screen.
 * (Old Master Login Pro / Login Notifier settings are not touched.)
 *
 * @package WaynesWebWorld\MasterLogin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'wwwml_settings', 'wwwml_log', 'wwwml_lockouts', 'wwwml_version', 'wwwml_import_notice' ) as $wwwml_option ) {
	delete_option( $wwwml_option );
}

global $wpdb;
// Remove our transients (failure counters, unlock tokens, rate limits).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wwwml\\_%' OR option_name LIKE '\\_transient\\_timeout\\_wwwml\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
