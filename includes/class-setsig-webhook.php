<?php
/**
 * WordPress REST API webhook receiver for setsig verification events.
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers `/wp-json/setsig/v1/webhook` with 1MB body guard,
 * constant-time HMAC-SHA256 signature verification, and HPOS order updates.
 */
final class Setsig_WC_Webhook {

	/**
	 * Maximum allowed webhook body size in bytes (1 MB).
	 */
	private const MAX_BODY_BYTES = 1048576;

	/**
	 * API client.
	 */
	private Setsig_WC_API $api;

	/**
	 * Constructor.
	 */
	public function __construct( Setsig_WC_API $api ) {
		$this->api = $api;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the setsig webhook REST route.
	 */
	public function register_routes(): void {
		register_rest_route(
			'setsig/v1',
			'/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle incoming signed webhook payloads from setsig.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_webhook( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw_body = $request->get_body();

		if ( strlen( $raw_body ) > self::MAX_BODY_BYTES ) {
			return new WP_Error(
				'setsig_payload_too_large',
				__( 'Webhook payload exceeds the 1 MB maximum size limit.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 413 )
			);
		}

		$signature_header = (string) $request->get_header( 'x-setsig-signature' );
		$verification     = $this->api->verify_webhook_signature(
			$raw_body,
			$signature_header,
			$this->api->get_webhook_secret(),
			Setsig_WC_API::WEBHOOK_TOLERANCE_SECONDS
		);

		if ( is_wp_error( $verification ) ) {
			return $verification;
		}

		$payload = json_decode( $raw_body, true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error(
				'setsig_invalid_json',
				__( 'Webhook body is not valid JSON.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$event_type = isset( $payload['event'] ) && is_string( $payload['event'] )
			? sanitize_text_field( $payload['event'] )
			: ( isset( $payload['event_type'] ) && is_string( $payload['event_type'] )
				? sanitize_text_field( $payload['event_type'] )
				: '' );

		if ( in_array( $event_type, array( 'ping', 'webhook.test', 'webhook.ping' ), true ) ) {
			return new WP_REST_Response(
				array(
					'status'  => 'success',
					'message' => 'pong',
				),
				200
			);
		}

		$data = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : $payload;

		$client_token = isset( $data['client_token'] ) && is_string( $data['client_token'] )
			? sanitize_text_field( $data['client_token'] )
			: '';

		if ( '' === $client_token ) {
			return new WP_Error(
				'setsig_missing_client_token',
				__( 'Webhook payload is missing client_token.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$order = $this->find_order_by_client_token( $client_token );
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error(
				'setsig_order_not_found',
				__( 'No matching WooCommerce order found for client_token.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		$session_id = isset( $data['session_id'] ) && is_string( $data['session_id'] )
			? sanitize_text_field( $data['session_id'] )
			: '';

		$existing_status     = (string) $order->get_meta( Setsig_WC_Order_Handler::META_STATUS, true );
		$existing_session_id = (string) $order->get_meta( Setsig_WC_Order_Handler::META_SESSION_ID, true );

		if (
			Setsig_WC_Order_Handler::STATUS_CHECKED_IN === $existing_status &&
			'' !== $session_id &&
			hash_equals( $existing_session_id, $session_id )
		) {
			return new WP_REST_Response(
				array(
					'status'     => 'success',
					'idempotent' => true,
					'order_id'   => $order->get_id(),
				),
				200
			);
		}

		$proof_signature = isset( $data['proof_signature'] ) && is_string( $data['proof_signature'] )
			? sanitize_text_field( $data['proof_signature'] )
			: '';

		$distance_meters = isset( $data['distance_meters'] ) && is_numeric( $data['distance_meters'] )
			? (string) round( (float) $data['distance_meters'], 2 )
			: '';

		$verified_at = isset( $data['verified_at'] ) && is_string( $data['verified_at'] )
			? sanitize_text_field( $data['verified_at'] )
			: gmdate( 'c' );

		$visual_proof_sha256 = '';
		if ( isset( $data['visual_proof_sha256'] ) && is_string( $data['visual_proof_sha256'] ) ) {
			$visual_proof_sha256 = sanitize_text_field( $data['visual_proof_sha256'] );
		} elseif ( isset( $data['visual_proof_hash'] ) && is_string( $data['visual_proof_hash'] ) ) {
			$visual_proof_sha256 = sanitize_text_field( $data['visual_proof_hash'] );
		}

		$visual_proof_url = isset( $data['visual_proof_url'] ) && is_string( $data['visual_proof_url'] )
			? esc_url_raw( $data['visual_proof_url'] )
			: '';

		$attestation_status = isset( $data['attestation_status'] ) && is_string( $data['attestation_status'] )
			? sanitize_text_field( $data['attestation_status'] )
			: '';

		$venue_id = isset( $data['venue_id'] ) && is_string( $data['venue_id'] )
			? sanitize_text_field( $data['venue_id'] )
			: '';

		$order->update_meta_data( Setsig_WC_Order_Handler::META_STATUS, Setsig_WC_Order_Handler::STATUS_CHECKED_IN );
		$order->update_meta_data( Setsig_WC_Order_Handler::META_SESSION_ID, $session_id );
		$order->update_meta_data( Setsig_WC_Order_Handler::META_PROOF_SIGNATURE, $proof_signature );
		$order->update_meta_data( Setsig_WC_Order_Handler::META_DISTANCE_METERS, $distance_meters );
		$order->update_meta_data( Setsig_WC_Order_Handler::META_VERIFIED_AT, $verified_at );

		if ( '' !== $visual_proof_sha256 ) {
			$order->update_meta_data( Setsig_WC_Order_Handler::META_VISUAL_PROOF_SHA256, $visual_proof_sha256 );
		}
		if ( '' !== $visual_proof_url ) {
			$order->update_meta_data( Setsig_WC_Order_Handler::META_VISUAL_PROOF_URL, $visual_proof_url );
		}
		if ( '' !== $attestation_status ) {
			$order->update_meta_data( Setsig_WC_Order_Handler::META_ATTESTATION_STATUS, $attestation_status );
		}
		if ( '' !== $venue_id ) {
			$order->update_meta_data( Setsig_WC_Order_Handler::META_VENUE_ID, $venue_id );
		}

		$order->save();

		$note_parts = array(
			__( 'setsig Physical Presence Verified (CHECKED_IN).', 'setsig-physical-presence-for-woocommerce' ),
		);
		if ( '' !== $session_id ) {
			/* translators: %s: verification session ID */
			$note_parts[] = sprintf( __( 'Session: %s', 'setsig-physical-presence-for-woocommerce' ), $session_id );
		}
		if ( '' !== $distance_meters ) {
			/* translators: %s: distance in meters */
			$note_parts[] = sprintf( __( 'Distance: %sm', 'setsig-physical-presence-for-woocommerce' ), $distance_meters );
		}
		if ( '' !== $verified_at ) {
			/* translators: %s: ISO-8601 timestamp */
			$note_parts[] = sprintf( __( 'Verified At: %s', 'setsig-physical-presence-for-woocommerce' ), $verified_at );
		}
		if ( '' !== $visual_proof_sha256 ) {
			/* translators: %s: SHA-256 visual evidence digest */
			$note_parts[] = sprintf( __( 'Visual Evidence SHA-256: %s', 'setsig-physical-presence-for-woocommerce' ), $visual_proof_sha256 );
		}

		$order->add_order_note( implode( ' | ', $note_parts ) );

		return new WP_REST_Response(
			array(
				'status'     => 'success',
				'order_id'   => $order->get_id(),
				'session_id' => $session_id,
			),
			200
		);
	}

	/**
	 * Locate a WooCommerce order by deterministic client_token in an HPOS-compatible way.
	 */
	private function find_order_by_client_token( string $client_token ): ?WC_Order {
		if ( preg_match( '/^ecom:woocommerce:([a-f0-9]{12}):(\d+):\d+$/', $client_token, $matches ) ) {
			$order_id = (int) $matches[2];
			$order    = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				$stored = (string) $order->get_meta( Setsig_WC_Order_Handler::META_CLIENT_TOKEN, true );
				if ( '' !== $stored && hash_equals( $stored, $client_token ) ) {
					return $order;
				}
			}
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => Setsig_WC_Order_Handler::META_CLIENT_TOKEN,
				'meta_value' => $client_token,
			)
		);

		if ( is_array( $orders ) && ! empty( $orders ) && $orders[0] instanceof WC_Order ) {
			return $orders[0];
		}

		return null;
	}
}
