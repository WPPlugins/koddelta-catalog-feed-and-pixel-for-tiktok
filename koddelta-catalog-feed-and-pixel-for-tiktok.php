<?php
/**
 * Plugin Name:       Koddelta Catalog Feed and Pixel for TikTok
 * Description:       Lightweight TikTok catalog feed (CSV), TikTok Pixel and server-side Events API for WooCommerce. No account connection: paste your Pixel ID.
 * Version:           0.1.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * Requires Plugins:  woocommerce
 * Author:            Artiwire
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       koddelta-catalog-feed-and-pixel-for-tiktok
 *
 * Not affiliated with or endorsed by TikTok.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

define( 'KDTT_VERSION', '0.1.1' );
define( 'KDTT_FILE', __FILE__ );
define( 'KDTT_DIR', plugin_dir_path( __FILE__ ) );
define( 'KDTT_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KDTT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KDTT_FILE, true );
		}
	}
);

/**
 * Loads the plugin once WooCommerce is available; otherwise shows a notice and loads nothing.
 *
 * @return void
 */
function kdtt_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Koddelta Catalog Feed and Pixel for TikTok needs WooCommerce to be active.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) . '</p></div>';
			}
		);
		return;
	}

	require_once KDTT_DIR . 'includes/functions.php';
	require_once KDTT_DIR . 'includes/class-kdtt-settings.php';
	require_once KDTT_DIR . 'includes/class-kdtt-feed-diagnostics.php';
	require_once KDTT_DIR . 'includes/class-kdtt-feed-row.php';
	require_once KDTT_DIR . 'includes/class-kdtt-feed.php';
	require_once KDTT_DIR . 'includes/class-kdtt-events-api.php';
	require_once KDTT_DIR . 'includes/class-kdtt-pixel.php';

	// Pro code ships only in the separate Pro package.
	if ( file_exists( KDTT_DIR . 'includes/class-kdtt-pro__premium_only.php' ) ) {
		require_once KDTT_DIR . 'includes/class-kdtt-pro__premium_only.php';
		KDTT_Pro::init();
	}

	require_once KDTT_DIR . 'includes/class-kdtt-promo.php';
	KDTT_Promo::init();
	KDTT_Settings::init();
	KDTT_Feed::init();
	KDTT_Events_API::init();
	KDTT_Pixel::init();
}
add_action( 'plugins_loaded', 'kdtt_boot', 20 );

/**
 * Plugins page: settings link.
 *
 * @param array $links Existing links.
 * @return array
 */
function kdtt_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=kdtt' ) ) . '">' . esc_html__( 'Settings', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'kdtt_action_links' );
