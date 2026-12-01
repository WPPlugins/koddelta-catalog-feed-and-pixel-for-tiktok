<?php
/**
 * TikTok Pixel: base code, consent gate, ViewContent / AddToCart / InitiateCheckout / Purchase.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pixel output. All event JS goes through kdttRun(), a queue flushed after the pixel booted,
 * so an event can never run before "ttq" exists.
 */
class KDTT_Pixel {

	const HANDLE = 'kdtt-pixel';
	const QUEUE  = 'kdtt_atc_queue';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'on_add_to_cart' ), 10, 6 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'store_match_keys' ), 10, 1 );
		// Block checkout (Store API) never fires woocommerce_checkout_create_order.
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'store_block_match_keys' ), 10, 1 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'purchase' ), 10, 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'thankyou_fallback' ), 30 );
		add_action( 'wc_ajax_kdtt_atc', array( __CLASS__, 'ajax_queue' ) );
	}

	/**
	 * JSON for inline JS (safe inside a script element).
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function js( $v ) {
		return (string) wp_json_encode( $v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	/**
	 * Base code. With the WP Consent API the pixel boots only after "marketing" is allowed;
	 * otherwise it boots at once. Also keeps ttclid for 30 days.
	 *
	 * @param string $pixel_code Pixel ID.
	 * @param bool   $use_api    Whether the WP Consent API is present.
	 * @return string
	 */
	public static function base_js( $pixel_code, $use_api ) {
		$id   = self::js( $pixel_code );
		$gate = $use_api
			? "if(window.wp_has_consent&&window.wp_has_consent('marketing')){kdttBoot();}document.addEventListener('wp_listen_for_consent_change',function(e){var c=e.detail||{};if(c.marketing==='allow'){kdttBoot();}});"
			: 'kdttBoot();';
		return 'window.kdttQ=window.kdttQ||[];window.kdttReady=false;window.kdttBooted=false;'
			. 'function kdttRun(f){if(window.kdttReady){f();}else{window.kdttQ.push(f);}}'
			. 'function kdttBoot(){if(window.kdttBooted){return;}window.kdttBooted=true;'
			. 'var m=location.search.match(/[?&]ttclid=([^&]+)/);if(m){document.cookie="kdtt_ttclid="+m[1]+";path=/;max-age=2592000;SameSite=Lax";}'
			. '!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};'
			. 'ttq.load(' . $id . ');ttq.page();}(window,document,"ttq");'
			. 'window.kdttReady=true;var q=window.kdttQ;window.kdttQ=[];for(var j=0;j<q.length;j++){try{q[j]();}catch(e){}}}'
			. $gate;
	}

	/**
	 * JS for one event, wrapped in the queue. event_id is the de-duplication key.
	 *
	 * @param string $name     Event name.
	 * @param array  $props    Properties.
	 * @param string $event_id Event id.
	 * @return string
	 */
	public static function event_js( $name, array $props, $event_id ) {
		return 'kdttRun(function(){ttq.track(' . self::js( $name ) . ',' . self::js( $props ) . ',{event_id:' . self::js( $event_id ) . '});});';
	}

	/**
	 * Adds an event to the page and tells Pro (server side) about it.
	 *
	 * @param string $name     Event name.
	 * @param array  $props    Properties.
	 * @param string $event_id Event id.
	 * @return void
	 */
	public static function emit( $name, array $props, $event_id ) {
		wp_add_inline_script( self::HANDLE, self::event_js( $name, $props, $event_id ) );
		do_action( 'kdtt_pixel_event', $name, $props, $event_id );
	}

	/**
	 * New unique event id.
	 *
	 * @return string
	 */
	public static function new_event_id() {
		return wp_generate_uuid4();
	}

	/**
	 * Pixel properties for a list of contents.
	 *
	 * @param array  $contents Each: content_id, content_name, price, quantity.
	 * @param string $type     product or product_group.
	 * @return array
	 */
	public static function props( array $contents, $type = 'product' ) {
		$value = 0;
		foreach ( $contents as $c ) {
			$value += (float) $c['price'] * (int) $c['quantity'];
		}
		return array(
			'contents'     => array_values( $contents ),
			'content_type' => $type,
			'currency'     => get_woocommerce_currency(),
			'value'        => round( $value, 2 ),
		);
	}

	/**
	 * One content line for a product object.
	 *
	 * @param object $product  WC_Product.
	 * @param int    $quantity Quantity.
	 * @return array
	 */
	public static function content( $product, $quantity = 1 ) {
		return array(
			'content_id'   => kdtt_content_id( $product->get_id() ),
			'content_name' => $product->get_name(),
			'price'        => (float) $product->get_price(),
			'quantity'     => max( 1, (int) $quantity ),
		);
	}

	/**
	 * Enqueues the handle and adds the base code and the events of the current page.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$pixel = (string) kdtt_get_setting( 'pixel_code' );
		if ( '' === $pixel ) {
			return;
		}
		$use_api = function_exists( 'wp_has_consent' );
		// Without the Consent API a site can still block the pixel through this filter (server side).
		if ( ! $use_api && ! kdtt_has_consent() ) {
			return;
		}
		wp_register_script( self::HANDLE, false, array(), KDTT_VERSION, true );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, self::base_js( $pixel, $use_api ) );

		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$type = $product->is_type( 'variable' ) ? 'product_group' : 'product';
				self::emit( 'ViewContent', self::props( array( self::content( $product ) ), $type ), self::new_event_id() );
			}
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() && function_exists( 'WC' ) && WC()->cart ) {
			$contents = array();
			foreach ( WC()->cart->get_cart() as $item ) {
				$id         = $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
				$p          = wc_get_product( $id );
				$contents[] = $p ? self::content( $p, $item['quantity'] ) : array(
					'content_id'   => kdtt_content_id( $id ),
					'content_name' => '',
					'price'        => 0,
					'quantity'     => (int) $item['quantity'],
				);
			}
			if ( $contents ) {
				self::emit( 'InitiateCheckout', self::props( $contents ), self::new_event_id() );
			}
		}
		foreach ( self::take_queue() as $q ) {
			self::emit( 'AddToCart', self::props( array( $q['content'] ) ), $q['event_id'] );
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			wp_add_inline_script( self::HANDLE, self::ajax_js(), 'after' );
		}
	}

	/**
	 * Fetches events queued by AJAX / block add-to-cart.
	 *
	 * @return string
	 */
	public static function ajax_js() {
		$url = class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'kdtt_atc' ) : '';
		return 'jQuery&&jQuery(function($){var u=' . self::js( $url ) . ';function f(){if(!u){return;}$.getJSON(u,function(r){if(!r||!r.length){return;}r.forEach(function(e){kdttRun(function(){ttq.track("AddToCart",e.props,{event_id:e.event_id});});});});}$(document.body).on("added_to_cart wc-blocks_added_to_cart",f);document.addEventListener("wc-blocks_added_to_cart",f);});';
	}

	/**
	 * Hook: stores an AddToCart in the session queue.
	 *
	 * @param string $cart_key     Cart key.
	 * @param int    $product_id   Product ID.
	 * @param int    $quantity     Quantity.
	 * @param int    $variation_id Variation ID.
	 * @return void
	 */
	public static function on_add_to_cart( $cart_key, $product_id, $quantity, $variation_id ) {
		if ( '' === (string) kdtt_get_setting( 'pixel_code' ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$p = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $p ) {
			return;
		}
		$q   = (array) WC()->session->get( self::QUEUE, array() );
		$q[] = array(
			'content'  => self::content( $p, $quantity ),
			'event_id' => self::new_event_id(),
		);
		WC()->session->set( self::QUEUE, array_slice( $q, -10 ) );
	}

	/**
	 * Returns and clears the session queue.
	 *
	 * @return array
	 */
	public static function take_queue() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$q = (array) WC()->session->get( self::QUEUE, array() );
		if ( $q ) {
			WC()->session->set( self::QUEUE, array() );
		}
		return $q;
	}

	/**
	 * WC-AJAX endpoint: queued AddToCart events as JSON.
	 *
	 * @return void
	 */
	public static function ajax_queue() {
		$out = array();
		foreach ( self::take_queue() as $q ) {
			$out[] = array(
				'props'    => self::props( array( $q['content'] ) ),
				'event_id' => $q['event_id'],
			);
			do_action( 'kdtt_pixel_event', 'AddToCart', self::props( array( $q['content'] ) ), $q['event_id'] );
		}
		wp_send_json( $out );
	}

	/**
	 * Saves match keys and the consent state on the order at checkout.
	 *
	 * @param object $order WC_Order.
	 * @return void
	 */
	public static function store_match_keys( $order ) {
		$order->update_meta_data( '_kdtt_consent', kdtt_has_consent() ? '1' : '0' );
		if ( ! kdtt_has_consent() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$clid = isset( $_COOKIE['kdtt_ttclid'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', wp_unslash( $_COOKIE['kdtt_ttclid'] ) ) : '';
		$ttp  = isset( $_COOKIE['_ttp'] ) ? preg_replace( '/[^A-Za-z0-9_\-.]/', '', wp_unslash( $_COOKIE['_ttp'] ) ) : '';
		$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		// phpcs:enable
		$order->update_meta_data( '_kdtt_ttclid', $clid );
		$order->update_meta_data( '_kdtt_ttp', $ttp );
		$order->update_meta_data( '_kdtt_ua', $ua );
		$order->update_meta_data( '_kdtt_ip', $ip );
	}

	/**
	 * Same as store_match_keys() for the block checkout; the order is already saved there, so save again.
	 *
	 * @param object $order WC_Order.
	 * @return void
	 */
	public static function store_block_match_keys( $order ) {
		self::store_match_keys( $order );
		$order->save();
	}

	/**
	 * Block-based order-confirmation pages never fire woocommerce_thankyou, so Purchase is also
	 * printed from the enqueue phase on the order-received endpoint (the sent flag prevents doubles).
	 *
	 * @return void
	 */
	public static function thankyou_fallback() {
		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return;
		}
		$order_id = absint( get_query_var( 'order-received' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public order-received URL, validated by the order key below.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		if ( ! $order || ! $order->key_is_valid( $key ) ) {
			return;
		}
		self::purchase( $order_id );
	}

	/**
	 * Thank-you page: Purchase once per order. event_id is order_<id>, identical to the server event.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function purchase( $order_id ) {
		if ( '' === (string) kdtt_get_setting( 'pixel_code' ) || ! wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_kdtt_pixel_sent' ) ) {
			return;
		}
		$contents = array();
		foreach ( $order->get_items() as $item ) {
			$id         = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			$qty        = max( 1, (int) $item->get_quantity() );
			$contents[] = array(
				'content_id'   => kdtt_content_id( $id ),
				'content_name' => $item->get_name(),
				'price'        => round( (float) $item->get_total() / $qty, 2 ),
				'quantity'     => $qty,
			);
		}
		$props             = self::props( $contents );
		$props['currency'] = $order->get_currency();
		$props['value']    = round( (float) $order->get_total(), 2 );
		wp_add_inline_script( self::HANDLE, self::event_js( 'Purchase', $props, 'order_' . $order->get_id() ) );
		$order->update_meta_data( '_kdtt_pixel_sent', '1' );
		$order->save();
	}
}
