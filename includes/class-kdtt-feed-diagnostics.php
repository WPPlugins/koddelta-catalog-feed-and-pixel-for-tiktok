<?php
/**
 * Skip-reason labels.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Human labels for skip reasons.
 */
class KDTT_Feed_Diagnostics {

	/**
	 * Label for a skip code.
	 *
	 * @param string $code Skip code.
	 * @return string
	 */
	public static function label( $code ) {
		$map = array(
			'unpublished'      => __( 'Not published', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'hidden'           => __( 'Hidden from the catalog', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'excluded'         => __( 'Excluded by a rule', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'no_variations'    => __( 'Variable product without variations', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'out_of_stock'     => __( 'Out of stock (excluded)', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'no_price'         => __( 'No price', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'no_image'         => __( 'No image', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'bad_image_format' => __( 'Image is not .jpg or .png (TikTok needs one of them)', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'no_link'          => __( 'No product link', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
			'no_brand'         => __( 'No brand', 'koddelta-catalog-feed-and-pixel-for-tiktok' ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : $code;
	}
}
