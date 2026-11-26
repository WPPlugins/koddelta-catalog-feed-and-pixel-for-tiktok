<?php
/**
 * Shared helpers.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether Pro features are available. Freemius (or the Pro package) flips this filter.
 *
 * @return bool
 */
function kdtt_is_pro() {
	return (bool) apply_filters( 'kdtt_is_pro', false );
}

/**
 * Default settings.
 *
 * @return array
 */
function kdtt_default_settings() {
	return array(
		'pixel_code'           => '',
		'feed_enabled'         => 0,
		'feed_key'             => '',
		'feed_schedule'        => 'daily',
		'include_out_of_stock' => 0,
		'brand_source'         => 'auto',
		'default_brand'        => '',
		'events_enabled'       => 0,
		'access_token'         => '',
		'test_event_code'      => '',
		'exclude_categories'   => array(),
	);
}

/**
 * Reads one setting (merged with defaults).
 *
 * @param string $key Setting key.
 * @return mixed
 */
function kdtt_get_setting( $key ) {
	$all = wp_parse_args( (array) get_option( 'kdtt_settings', array() ), kdtt_default_settings() );
	return isset( $all[ $key ] ) ? $all[ $key ] : null;
}

/**
 * Lowercase SHA-256 of a trimmed, lowercased value (TikTok match keys).
 *
 * @param string $value Raw value.
 * @return string Empty string when the value is empty.
 */
function kdtt_hash( $value ) {
	$value = strtolower( trim( (string) $value ) );
	return '' === $value ? '' : hash( 'sha256', $value );
}

/**
 * Whether the visitor allowed marketing tracking. Without a consent plugin this is true;
 * with the WP Consent API the marketing category decides. Sites can override with the filter.
 *
 * @return bool
 */
function kdtt_has_consent() {
	$ok = true;
	if ( function_exists( 'wp_has_consent' ) ) {
		$ok = (bool) wp_has_consent( 'marketing' );
	}
	return (bool) apply_filters( 'kdtt_has_consent', $ok );
}

/**
 * Catalog identifier for a product or variation (feed sku_id and pixel content_id use the same value).
 *
 * @param int $product_id Product or variation ID.
 * @return string
 */
function kdtt_content_id( $product_id ) {
	return (string) (int) $product_id;
}
