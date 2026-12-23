<?php
/**
 * Remove data on uninstall, only if the site owner asked for it in the settings.
 * On multisite, each site keeps or removes its own data based on its own setting.
 *
 * @package AriLinks
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- AriLinks keeps its own tables; every query goes through $wpdb->prepare(), with %i for table and column names, and caching is handled by the rules transient.

/**
 * Remove AriLinks data from the current site when its settings say so.
 */
function arilinks_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'arilinks_settings', array() );
	if ( empty( $settings['delete_data'] ) ) {
		return;
	}
	foreach ( array( 'arilinks_rules', 'arilinks_stats', 'arilinks_index', 'arilinks_edges', 'arilinks_placements', 'arilinks_broken' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- removes AriLinks' own tables on uninstall.
	}
	wp_clear_scheduled_hook( 'arilinks_rescan' );
	foreach ( array( 'arilinks_settings', 'arilinks_db_version', 'arilinks_rules_version', 'arilinks_index_version', 'arilinks_rescan_state' ) as $option ) {
		delete_option( $option );
	}
	foreach ( array( 'salb', 'ilj', 'daext', 'ail' ) as $slug ) {
		delete_option( 'arilinks_imported_' . $slug );
	}
	delete_transient( 'arilinks_active_rules' );
	// Short-lived click rate-limit entries (they expire after 20 seconds anyway).
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_arilinks_c_' ) . '%', $wpdb->esc_like( '_transient_timeout_arilinks_c_' ) . '%' ) );
	delete_post_meta_by_key( '_arilinks_off' );
	delete_metadata( 'user', 0, 'arilinks_switch_dismissed', '', true );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $arilinks_site ) {
		switch_to_blog( $arilinks_site );
		arilinks_uninstall_site();
		restore_current_blog();
	}
} else {
	arilinks_uninstall_site();
}
