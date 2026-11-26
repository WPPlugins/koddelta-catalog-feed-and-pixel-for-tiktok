<?php
/**
 * Pure product -> TikTok catalog row mapper (no WordPress calls; callbacks come through $ctx).
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds catalog rows. Field names follow TikTok's "Catalog Product Parameters" help page.
 */
class KDTT_Feed_Row {

	const TITLE_MAX = 200;
	const DESC_MAX  = 5000;

	/**
	 * Feed columns, in file order.
	 *
	 * @return array
	 */
	public static function columns() {
		return array(
			'sku_id',
			'title',
			'description',
			'availability',
			'condition',
			'price',
			'link',
			'image_link',
			'brand',
			'item_group_id',
			'sale_price',
			'additional_image_link',
			'gtin',
			'mpn',
			'color',
			'size',
			'product_type',
			'google_product_category',
			'shipping_weight',
			'custom_label_0',
			'custom_label_1',
			'custom_label_2',
			'custom_label_3',
			'custom_label_4',
		);
	}

	/**
	 * Required columns: a row missing one of them is rejected by TikTok.
	 *
	 * @return array
	 */
	public static function required() {
		return array( 'sku_id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand' );
	}

	/**
	 * Strips tags/shortcodes/whitespace and cuts to a length (multibyte safe).
	 *
	 * @param string $text Raw text.
	 * @param int    $max  Max characters.
	 * @return string
	 */
	public static function clean_text( $text, $max ) {
		$text = preg_replace( '/\[[^\]]*\]/', ' ', (string) $text );
		$text = html_entity_decode( strip_tags( $text ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $text ) > $max ) {
			$text = mb_substr( $text, 0, $max );
		}
		return $text;
	}

	/**
	 * TikTok money format: "9.99 USD".
	 *
	 * @param mixed  $amount   Number-like.
	 * @param string $currency ISO code.
	 * @return string Empty when the amount is not positive.
	 */
	public static function money( $amount, $currency ) {
		if ( '' === (string) $amount || ! is_numeric( $amount ) || (float) $amount <= 0 ) {
			return '';
		}
		return number_format( (float) $amount, 2, '.', '' ) . ' ' . strtoupper( $currency );
	}

	/**
	 * TikTok accepts .jpg and .png image links only.
	 *
	 * @param string $url Image URL.
	 * @return bool
	 */
	public static function image_ok( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		return (bool) preg_match( '/\.(jpe?g|png)$/i', $path );
	}

	/**
	 * Maps one stock status to TikTok availability.
	 *
	 * @param string $status Woo stock status.
	 * @return string
	 */
	public static function availability( $status ) {
		switch ( $status ) {
			case 'instock':
				return 'in stock';
			case 'onbackorder':
				return 'available for order';
			default:
				return 'out of stock';
		}
	}

	/**
	 * Rows for one product. A variable product yields one row per variation; every
	 * row is either a data row or array( 'id' => .., 'skip' => reason ).
	 *
	 * @param object $p   Product (WC_Product or compatible).
	 * @param array  $ctx Context: currency, include_out_of_stock, brand, image_url, category, get_product, custom_labels, exclude.
	 * @return array
	 */
	public static function from_product( $p, array $ctx ) {
		$id = kdtt_content_id( $p->get_id() );

		if ( 'publish' !== $p->get_status() ) {
			return array(
				array(
					'id'   => $id,
					'skip' => 'unpublished',
				),
			);
		}
		if ( 'hidden' === $p->get_catalog_visibility() ) {
			return array(
				array(
					'id'   => $id,
					'skip' => 'hidden',
				),
			);
		}
		if ( ! empty( $ctx['skip_if'] ) && call_user_func( $ctx['skip_if'], $p ) ) {
			return array(
				array(
					'id'   => $id,
					'skip' => 'excluded',
				),
			);
		}

		if ( $p->is_type( 'variable' ) ) {
			$rows = array();
			foreach ( (array) $p->get_children() as $child_id ) {
				$child = call_user_func( $ctx['get_product'], $child_id );
				if ( ! $child || 'publish' !== $child->get_status() ) {
					continue;
				}
				$rows[] = self::row( $child, $ctx, $p );
			}
			if ( ! $rows ) {
				return array(
					array(
						'id'   => $id,
						'skip' => 'no_variations',
					),
				);
			}
			return $rows;
		}

		return array( self::row( $p, $ctx, null ) );
	}

	/**
	 * One row (or a skip marker).
	 *
	 * @param object      $p      Product or variation.
	 * @param array       $ctx    Context.
	 * @param object|null $group Parent product for a variation.
	 * @return array
	 */
	protected static function row( $p, array $ctx, $group ) {
		$id   = kdtt_content_id( $p->get_id() );
		$main = $group ? $group : $p;

		$availability = self::availability( $p->get_stock_status() );
		if ( 'out of stock' === $availability && empty( $ctx['include_out_of_stock'] ) ) {
			return array(
				'id'   => $id,
				'skip' => 'out_of_stock',
			);
		}

		$regular = $p->get_regular_price();
		$sale    = $p->is_on_sale() ? $p->get_sale_price() : '';
		$price   = self::money( '' !== (string) $regular ? $regular : $p->get_price(), $ctx['currency'] );
		if ( '' === $price ) {
			return array(
				'id'   => $id,
				'skip' => 'no_price',
			);
		}

		$image_id = $p->get_image_id();
		if ( ! $image_id && $group ) {
			$image_id = $group->get_image_id();
		}
		$image = $image_id ? (string) call_user_func( $ctx['image_url'], $image_id ) : '';
		if ( '' === $image ) {
			return array(
				'id'   => $id,
				'skip' => 'no_image',
			);
		}
		if ( ! self::image_ok( $image ) ) {
			return array(
				'id'   => $id,
				'skip' => 'bad_image_format',
			);
		}

		$link = (string) $p->get_permalink();
		if ( '' === $link ) {
			return array(
				'id'   => $id,
				'skip' => 'no_link',
			);
		}

		$title = $main->get_name();
		if ( $group && method_exists( $p, 'get_attribute_summary' ) && '' !== $p->get_attribute_summary() ) {
			$title .= ' - ' . str_replace( array( "\n", ': ' ), array( ', ', ' ' ), $p->get_attribute_summary() );
		}
		$desc = $p->get_description();
		if ( '' === trim( (string) $desc ) ) {
			$desc = $main->get_description();
		}
		if ( '' === trim( (string) $desc ) ) {
			$desc = $main->get_short_description();
		}
		if ( '' === trim( wp_strip_all_tags( (string) $desc ) ) ) {
			$desc = $title;
		}

		$extra = array();
		foreach ( array_slice( (array) $main->get_gallery_image_ids(), 0, 10 ) as $gid ) {
			$u = (string) call_user_func( $ctx['image_url'], $gid );
			if ( '' !== $u && self::image_ok( $u ) ) {
				$extra[] = $u;
			}
		}

		$row = array(
			'sku_id'                  => $id,
			'title'                   => self::clean_text( $title, self::TITLE_MAX ),
			'description'             => self::clean_text( $desc, self::DESC_MAX ),
			'availability'            => $availability,
			'condition'               => 'new',
			'price'                   => $price,
			'link'                    => $link,
			'image_link'              => $image,
			'brand'                   => (string) call_user_func( $ctx['brand'], $main ),
			'item_group_id'           => $group ? kdtt_content_id( $group->get_id() ) : '',
			'sale_price'              => ( '' !== (string) $sale && (float) $sale > 0 && (float) $sale < (float) $regular ) ? self::money( $sale, $ctx['currency'] ) : '',
			'additional_image_link'   => implode( ',', $extra ),
			'gtin'                    => method_exists( $p, 'get_global_unique_id' ) ? (string) $p->get_global_unique_id() : '',
			'mpn'                     => (string) $p->get_sku(),
			'color'                   => '',
			'size'                    => '',
			'product_type'            => isset( $ctx['category'] ) ? (string) call_user_func( $ctx['category'], $main ) : '',
			'google_product_category' => '',
			'shipping_weight'         => '' !== (string) $p->get_weight() ? $p->get_weight() . ' ' . ( isset( $ctx['weight_unit'] ) ? $ctx['weight_unit'] : 'kg' ) : '',
		);
		if ( '' === $row['brand'] ) {
			return array(
				'id'   => $id,
				'skip' => 'no_brand',
			);
		}

		if ( ! empty( $ctx['custom_labels'] ) ) {
			foreach ( call_user_func( $ctx['custom_labels'], $main ) as $i => $label ) {
				$row[ 'custom_label_' . (int) $i ] = self::clean_text( $label, 100 );
			}
		}
		return $row;
	}
}
