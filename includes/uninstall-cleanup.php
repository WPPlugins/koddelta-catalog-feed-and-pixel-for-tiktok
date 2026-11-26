<?php
/**
 * Uninstall helpers.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deletes the files of one flat directory, then the directory itself.
 *
 * @param string $dir Directory path.
 * @return void
 */
function kdtt_uninstall_dir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( (array) scandir( $dir ) as $name ) {
		$file = rtrim( $dir, '/\\' ) . '/' . $name;
		if ( '.' !== $name && '..' !== $name && is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	global $wp_filesystem;
	if ( WP_Filesystem() && $wp_filesystem ) {
		$wp_filesystem->rmdir( $dir );
	}
}

/**
 * Removes options, transients, scheduled hooks, order meta and the feed directory.
 *
 * @return void
 */
function kdtt_uninstall_run() {
	foreach ( array( 'kdtt_settings', 'kdtt_feed_status', 'kdtt_events_log', 'kdtt_feed_progress', 'kdtt_db_version' ) as $option ) {
		delete_option( $option );
	}
	delete_metadata( 'user', 0, 'kdtt_promo_dismissed', '', true );
	delete_transient( 'kdtt_feed_lock' );

	foreach ( array( 'kdtt_feed_start', 'kdtt_feed_chunk', 'kdtt_send_event', 'kdtt_send_payload' ) as $hook ) {
		wp_unschedule_hook( $hook );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook );
		}
	}

	$upload = wp_upload_dir();
	kdtt_uninstall_dir( rtrim( $upload['basedir'], '/\\' ) . '/kdtt' );
}
