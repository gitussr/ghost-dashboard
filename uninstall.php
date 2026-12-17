<?php
/**
 * Runs only when the plugin is deleted from the Plugins screen:
 * removes Ghost Dashboard's tables, options, user settings and jobs.
 *
 * @package GhostDashboard
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Free the licence's activation slot so the customer can use it on another site.
$gd_license = get_option( 'ghost_dashboard_license' );
if ( is_array( $gd_license ) && ! empty( $gd_license['key'] ) && ! empty( $gd_license['instance_id'] ) ) {
	wp_remote_post(
		'https://api.lemonsqueezy.com/v1/licenses/deactivate',
		array(
			'timeout' => 8,
			'headers' => array( 'Accept' => 'application/json' ),
			'body'    => array(
				'license_key' => $gd_license['key'],
				'instance_id' => $gd_license['instance_id'],
			),
		)
	);
}

foreach ( array( 'ghost_activity', 'ghost_404', 'ghost_redirects' ) as $table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ghost_dashboard_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_gd_' ) . '%', $wpdb->esc_like( '_transient_timeout_gd_' ) . '%' ) );

delete_metadata( 'user', 0, 'ghost_dashboard_classic', '', true );
wp_clear_scheduled_hook( 'ghost_dashboard_daily' );
