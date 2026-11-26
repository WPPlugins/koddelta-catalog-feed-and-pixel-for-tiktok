<?php
/**
 * TikTok Events API (server side): payload builder, sender with retries, Purchase hooks, event log.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends server events to https://business-api.tiktok.com/open_api/v1.3/event/track/.
 */
class KDTT_Events_API {

	const ENDPOINT = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';
	const HOOK     = 'kdtt_send_event';
	const LOG      = 'kdtt_events_log';
	const MAX_TRY  = 3;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send_purchase' ), 10, 2 );
		add_action( 'kdtt_send_payload', array( __CLASS__, 'send_payload_job' ), 10, 2 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'queue_purchase' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'queue_purchase' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'queue_purchase' ) );
	}

	/**
	 * Whether the server side can send at all.
	 *
	 * @return bool
	 */
	public static function ready() {
		return (bool) kdtt_get_setting( 'events_enabled' ) && '' !== (string) kdtt_get_setting( 'access_token' ) && '' !== (string) kdtt_get_setting( 'pixel_code' );
	}

	/**
	 * Builds one event object.
	 *
	 * @param string $name     Event name (ViewContent, AddToCart, InitiateCheckout, Purchase).
	 * @param string $event_id De-duplication id, same as the pixel's.
	 * @param int    $time     Unix seconds.
	 * @param array  $user     user object (hashed email, ip, user_agent, ttclid, ttp, external_id).
	 * @param array  $props    properties (contents, content_type, currency, value).
	 * @param array  $page     page (url, referrer).
	 * @return array
	 */
	public static function build_event( $name, $event_id, $time, array $user, array $props, array $page ) {
		$event = array(
			'event'      => $name,
			'event_id'   => (string) $event_id,
			'event_time' => (int) $time,
			'user'       => array_filter( $user, 'strlen' ),
			'properties' => $props,
			'page'       => array_filter( $page, 'strlen' ),
		);
		return $event;
	}

	/**
	 * Request body for a batch of events.
	 *
	 * @param string $pixel_code Pixel ID.
	 * @param array  $events     Event objects.
	 * @param string $test_code  Optional test event code.
	 * @return array
	 */
	public static function build_body( $pixel_code, array $events, $test_code = '' ) {
		$body = array(
			'event_source'    => 'web',
			'event_source_id' => $pixel_code,
			'data'            => array_values( $events ),
		);
		if ( '' !== (string) $test_code ) {
			$body['test_event_code'] = $test_code;
		}
		return $body;
	}

	/**
	 * Posts a body. Success means HTTP 2xx and JSON code 0.
	 *
	 * @param array $body Request body.
	 * @return array ok(bool), retry(bool), message(string)
	 */
	public static function post( array $body ) {
		$res = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 8,
				'headers' => array(
					'Access-Token' => (string) kdtt_get_setting( 'access_token' ),
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'      => false,
				'retry'   => true,
				'message' => 'http_error: ' . $res->get_error_message(),
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$json   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code   = is_array( $json ) && isset( $json['code'] ) ? (int) $json['code'] : -1;
		if ( $status >= 200 && $status < 300 && 0 === $code ) {
			return array(
				'ok'      => true,
				'retry'   => false,
				'message' => 'ok',
			);
		}
		$msg = is_array( $json ) && isset( $json['message'] ) ? sanitize_text_field( (string) $json['message'] ) : '';
		return array(
			'ok'      => false,
			'retry'   => 429 === $status || $status >= 500,
			'message' => 'http ' . $status . ' code ' . $code . ( '' !== $msg ? ' ' . $msg : '' ),
		);
	}

	/**
	 * Keeps the last 20 results (never the token).
	 *
	 * @param string $event    Event name.
	 * @param string $event_id Event id.
	 * @param string $result   Result text.
	 * @return void
	 */
	public static function log( $event, $event_id, $result ) {
		$log   = (array) get_option( self::LOG, array() );
		$log[] = array(
			'time'     => time(),
			'event'    => (string) $event,
			'event_id' => (string) $event_id,
			'result'   => (string) $result,
		);
		update_option( self::LOG, array_slice( $log, -20 ), false );
	}

	/**
	 * Sends one prepared event now; on a retryable failure schedules another try (max 3).
	 *
	 * @param array $event   Event object.
	 * @param int   $attempt Attempt number, from 1.
	 * @return bool
	 */
	public static function dispatch( array $event, $attempt = 1 ) {
		$body = self::build_body( (string) kdtt_get_setting( 'pixel_code' ), array( $event ), (string) kdtt_get_setting( 'test_event_code' ) );
		$r    = self::post( $body );
		self::log( $event['event'], $event['event_id'], $r['ok'] ? 'ok' : $r['message'] . ' (try ' . (int) $attempt . ')' );
		if ( ! $r['ok'] && $r['retry'] && $attempt < self::MAX_TRY ) {
			wp_schedule_single_event( time() + 60 * $attempt, 'kdtt_send_payload', array( $event, $attempt + 1 ) );
		}
		return $r['ok'];
	}

	/**
	 * Cron entry for retries and Pro events.
	 *
	 * @param array $event   Event object.
	 * @param int   $attempt Attempt.
	 * @return void
	 */
	public static function send_payload_job( $event, $attempt = 1 ) {
		if ( is_array( $event ) && self::ready() ) {
			self::dispatch( $event, (int) $attempt );
		}
	}

	/**
	 * Queues the Purchase once per order.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function queue_purchase( $order_id ) {
		if ( ! self::ready() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_kdtt_capi_queued' ) ) {
			return;
		}
		// No consent captured at checkout, no server event.
		if ( '1' !== (string) $order->get_meta( '_kdtt_consent' ) ) {
			return;
		}
		$order->update_meta_data( '_kdtt_capi_queued', '1' );
		$order->save();
		wp_schedule_single_event( time(), self::HOOK, array( (int) $order_id, 1 ) );
	}

	/**
	 * Cron: sends the Purchase for an order.
	 *
	 * @param int $order_id Order ID.
	 * @param int $attempt  Attempt.
	 * @return bool
	 */
	public static function send_purchase( $order_id, $attempt = 1 ) {
		if ( ! self::ready() ) {
			return false;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_kdtt_capi_sent' ) || '1' !== (string) $order->get_meta( '_kdtt_consent' ) ) {
			return false;
		}
		$event = self::purchase_event( $order );
		$ok    = self::dispatch( $event, (int) $attempt );
		if ( $ok ) {
			$order->update_meta_data( '_kdtt_capi_sent', '1' );
			$order->save();
		}
		return $ok;
	}

	/**
	 * Purchase event for an order. event_id = order_<id>, the same id the pixel uses on the thank-you page.
	 *
	 * @param object $order WC_Order.
	 * @return array
	 */
	public static function purchase_event( $order ) {
		$contents = array();
		foreach ( $order->get_items() as $item ) {
			$product    = $item->get_product();
			$id         = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			$qty        = max( 1, (int) $item->get_quantity() );
			$contents[] = array(
				'content_id'   => kdtt_content_id( $id ),
				'content_name' => $item->get_name(),
				'price'        => round( (float) $item->get_total() / $qty, 2 ),
				'quantity'     => $qty,
			);
			unset( $product );
		}
		$user = array(
			'email'      => kdtt_hash( $order->get_billing_email() ),
			'ip'         => (string) $order->get_meta( '_kdtt_ip' ),
			'user_agent' => (string) $order->get_meta( '_kdtt_ua' ),
			'ttclid'     => (string) $order->get_meta( '_kdtt_ttclid' ),
			'ttp'        => (string) $order->get_meta( '_kdtt_ttp' ),
		);
		if ( $order->get_customer_id() ) {
			$user['external_id'] = kdtt_hash( (string) $order->get_customer_id() );
		}
		$user = apply_filters( 'kdtt_event_user', $user, $order );
		return self::build_event(
			'Purchase',
			'order_' . $order->get_id(),
			time(),
			$user,
			array(
				'contents'     => $contents,
				'content_type' => 'product',
				'currency'     => $order->get_currency(),
				'value'        => round( (float) $order->get_total(), 2 ),
			),
			array( 'url' => (string) $order->get_checkout_order_received_url() )
		);
	}

	/**
	 * "Send test event" button: a ViewContent with the test event code.
	 *
	 * @return array ok(bool), message(string)
	 */
	public static function send_test() {
		if ( '' === (string) kdtt_get_setting( 'access_token' ) || '' === (string) kdtt_get_setting( 'pixel_code' ) ) {
			return array(
				'ok'      => false,
				'message' => 'missing_settings',
			);
		}
		$event = self::build_event(
			'ViewContent',
			'test_' . wp_generate_password( 10, false, false ),
			time(),
			array(
				'ip'         => '',
				'user_agent' => 'kdtt-test',
			),
			array(
				'contents'     => array(
					array(
						'content_id'   => '0',
						'content_name' => 'Test',
						'price'        => 1,
						'quantity'     => 1,
					),
				),
				'content_type' => 'product',
				'currency'     => 'USD',
				'value'        => 1,
			),
			array( 'url' => home_url( '/' ) )
		);
		$r     = self::post( self::build_body( (string) kdtt_get_setting( 'pixel_code' ), array( $event ), (string) kdtt_get_setting( 'test_event_code' ) ) );
		self::log( 'ViewContent(test)', $event['event_id'], $r['ok'] ? 'ok' : $r['message'] );
		return array(
			'ok'      => $r['ok'],
			'message' => $r['message'],
		);
	}
}
