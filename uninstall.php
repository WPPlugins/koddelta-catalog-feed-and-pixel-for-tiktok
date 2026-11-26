<?php
/**
 * Removes only this plugin's own options, scheduled jobs and uploads/kdtt directory.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/uninstall-cleanup.php';
kdtt_uninstall_run();
