<?php
/**
 * Removes the settings, the list of what was replaced and the old values. What was replaced stays so.
 *
 * @package OpenPlug\Replace
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	global $wpdb;
	foreach ( is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
		$site && switch_to_blog( $site );
		delete_option( 'openplug_replace' );
		delete_option( 'openplug_replace_job' );
		delete_option( 'openplug_replace_runs' );
		delete_option( 'openplug_replace_form' );
		wp_clear_scheduled_hook( 'openplug_replace_go_on' );
		wp_clear_scheduled_hook( 'openplug_replace_tidy' );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_replace_rows" ); // phpcs:ignore WordPress.DB -- Our table.
		$site && restore_current_blog();
	}
} )();
