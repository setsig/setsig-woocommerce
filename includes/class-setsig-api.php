<?php
/**
 * setsig REST API client and cryptographic signature utilities.
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles outbound HTTP requests to the configured setsig API base URL
 * and constant-time HMAC-SHA256 verification.
 */
final class Setsig_WC_API {

	/**
	 * Maximum allowed replay window in seconds for signed webhooks.
	 */
	public const WEBHOOK_TOLERANCE_SECONDS = 300;

	/**
	 * Default HTTP request timeout in seconds.
	 */
	private const REQUEST_TIMEOUT_SECONDS = 15;

	/**
	 * Return the configured API base URL without trailing slash.
	 */
	public function get_api_base_url(): string {
		$raw = (string) get_option( 'setsig_wc_api_base_url', '' );
		return untrailingslashit( trim( $raw ) );
	}

	/**
	 * Return the configured secret key (sk_live_ / sk_test_).
	 */
	public function get_secret_key(): string {
		return trim( (string) get_option( 'setsig_wc_secret_key', '' ) );
	}

	/**
	 * Return the configured publishable key (pk_live_ / pk_test_).
	 */
	public function get_publishable_key(): string {
		return trim( (string) get_option( 'setsig_wc_publishable_key', '' ) );
	}

	/**
	 * Return the configured webhook signing secret.
	 */
	public function get_webhook_secret(): string {
		return trim( (string) get_option( 'setsig_wc_webhook_secret', '' ) );
	}

	/**
	 * Return the configured default venue ID.
	 */
	public function get_default_venue_id(): string {
		return trim( (string) get_option( 'setsig_wc_default_venue_id', '' ) );
	}

	/**
	 * Check whether the minimum server-to-server configuration is present.
	 */
	public function is_configured(): bool {
		return '' !== $this->get_api_base_url() && '' !== $this->get_secret_key();
	}

	/**
	 * Compute deterministic site hash for client_token namespace isolation.
	 */
	public function get_site_hash(): string {
		$site_url = strtolower( untrailingslashit( home_url() ) );
		return substr( hash( 'sha256', $site_url ), 0, 12 );
	}

	/**
	 * Build deterministic WooCommerce client token.
	 */
	public function build_client_token( int $order_id, int $sequence = 1 ): string {
		return sprintf(
			'ecom:woocommerce:%s:%d:%d',
			$this->get_site_hash(),
			$order_id,
			$sequence
		);
	}

	/**
	 * Compute HMAC-SHA256 hex digest using a secret.
	 */
	public function compute_hmac_hex( string $payload, string $secret ): string {
		return hash_hmac( 'sha256', $payload, $secret );
	}

	/**
	 * Constant-time HMAC verification helper.
	 */
	public function verify_hmac_hex( string $payload, string $expected_hex, string $secret ): bool {
		if ( '' === $secret || '' === $expected_hex ) {
			return false;
		}
		$computed = $this->compute_hmac_hex( $payload, $secret );
		return hash_equals( strtolower( $computed ), strtolower( trim( $expected_hex ) ) );
	}

	/**
	 * Verify X-Setsig-Signature header (`t={ts},v1={hex}`) with replay tolerance.
	 *
	 * @param string $raw_body         Raw HTTP request body bytes.
	 * @param string $signature_header Value of X-Setsig-Signature header.
	 * @param string $secret           Webhook signing secret.
	 * @param int    $tolerance        Max allowed clock skew / replay window in seconds.
	 * @return true|WP_Error
	 */
	public function verify_webhook_signature(
		string $raw_body,
		string $signature_header,
		string $secret,
		int $tolerance = self::WEBHOOK_TOLERANCE_SECONDS
	): bool|WP_Error {
		if ( '' === $secret ) {
			return new WP_Error(
				'setsig_missing_webhook_secret',
				__( 'Webhook signing secret is not configured.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 500 )
			);
		}

		if ( '' === trim( $signature_header ) ) {
			return new WP_Error(
				'setsig_missing_signature',
				__( 'Missing X-Setsig-Signature header.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 401 )
			);
		}

		$timestamp  = null;
		$signatures = array();

		foreach ( explode( ',', $signature_header ) as $segment ) {
			$parts = explode( '=', trim( $segment ), 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$key = trim( $parts[0] );
			$val = trim( $parts[1] );

			if ( 't' === $key && ctype_digit( $val ) ) {
				$timestamp = (int) $val;
			} elseif ( 'v1' === $key && '' !== $val ) {
				$signatures[] = $val;
			}
		}

		if ( null === $timestamp || empty( $signatures ) ) {
			return new WP_Error(
				'setsig_malformed_signature',
				__( 'Malformed X-Setsig-Signature header.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 401 )
			);
		}

		if ( abs( time() - $timestamp ) > $tolerance ) {
			return new WP_Error(
				'setsig_signature_expired',
				__( 'Webhook signature timestamp is outside the allowed replay tolerance window.', 'setsig-physical-presence-for-woocommerce' ),
				array( 'status' => 401 )
			);
		}

		$signed_payload = 't=' . $timestamp . '.' . $raw_body;
		$expected       = $this->compute_hmac_hex( $signed_payload, $secret );

		foreach ( $signatures as $candidate ) {
			if ( hash_equals( $expected, strtolower( $candidate ) ) ) {
				return true;
			}
		}

		return new WP_Error(
			'setsig_invalid_signature',
			__( 'Webhook signature verification failed.', 'setsig-physical-presence-for-woocommerce' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Build a signed check-in URL for a WooCommerce order.
	 */
	public function build_signed_checkin_url( int $order_id, string $client_token, string $venue_id ): string {
		$verify_page_id = absint( get_option( 'setsig_wc_verify_page_id', 0 ) );
		$base_url       = $verify_page_id > 0 ? get_permalink( $verify_page_id ) : wc_get_endpoint_url( 'view-order', (string) $order_id, wc_get_page_permalink( 'myaccount' ) );

		if ( ! is_string( $base_url ) || '' === $base_url ) {
			$base_url = home_url( '/' );
		}

		$issued_at = time();
		$signing_key = '' !== $this->get_webhook_secret() ? $this->get_webhook_secret() : wp_salt( 'auth' );
		$canonical   = sprintf( '%d|%s|%s|%d', $order_id, $client_token, $venue_id, $issued_at );
		$sig         = $this->compute_hmac_hex( $canonical, $signing_key );

		return add_query_arg(
			array(
				'setsig_order' => $order_id,
				'setsig_token' => rawurlencode( $client_token ),
				'setsig_venue' => rawurlencode( $venue_id ),
				'setsig_ts'    => $issued_at,
				'setsig_sig'   => $sig,
			),
			$base_url
		);
	}

	/**
	 * Verify a signed check-in URL's HMAC parameters in constant time.
	 */
	public function verify_signed_checkin_params( int $order_id, string $client_token, string $venue_id, int $issued_at, string $signature ): bool {
		if ( $order_id <= 0 || '' === $client_token || '' === $signature ) {
			return false;
		}
		$signing_key = '' !== $this->get_webhook_secret() ? $this->get_webhook_secret() : wp_salt( 'auth' );
		$canonical   = sprintf( '%d|%s|%s|%d', $order_id, $client_token, $venue_id, $issued_at );
		return $this->verify_hmac_hex( $canonical, $signature, $signing_key );
	}

	/**
	 * Execute a GET request against the setsig API.
	 *
	 * @param string               $path  Endpoint path starting with `/v1/...`.
	 * @param array<string, mixed> $query Optional query parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get( string $path, array $query = array() ): array|WP_Error {
		$url = $this->build_endpoint_url( $path, $query );
		if ( is_wp_error( $url ) ) {
			return $url;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => self::REQUEST_TIMEOUT_SECONDS,
				'headers' => $this->build_headers(),
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Execute a POST request against the setsig API.
	 *
	 * @param string               $path Endpoint path starting with `/v1/...`.
	 * @param array<string, mixed> $body Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function post( string $path, array $body = array() ): array|WP_Error {
		$url = $this->build_endpoint_url( $path );
		if ( is_wp_error( $url ) ) {
			return $url;
		}

		$encoded = wp_json_encode( $body );
		if ( false === $encoded ) {
			return new WP_Error(
				'setsig_json_encode_error',
				__( 'Failed to encode API request payload.', 'setsig-physical-presence-for-woocommerce' )
			);
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => self::REQUEST_TIMEOUT_SECONDS,
				'headers' => $this->build_headers(),
				'body'    => $encoded,
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Check engine health endpoint.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function health_check(): array|WP_Error {
		return $this->get( '/v1/health' );
	}

	/**
	 * List configured venues for the current API key.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function list_venues(): array|WP_Error {
		return $this->get( '/v1/venues' );
	}

	/**
	 * Generate a dynamic TOTP QR token for a venue.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function generate_venue_token( string $venue_id ): array|WP_Error {
		return $this->post(
			'/v1/tokens/generate',
			array(
				'venue_id' => $venue_id,
			)
		);
	}

	/**
	 * Verify a customer's physical presence session against the setsig engine.
	 *
	 * @param array<string, mixed> $payload Verification parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	public function verify_session( array $payload ): array|WP_Error {
		return $this->post( '/v1/sessions/verify', $payload );
	}

	/**
	 * Build full endpoint URL from configured base URL.
	 *
	 * @param string               $path  API path.
	 * @param array<string, mixed> $query Optional query args.
	 * @return string|WP_Error
	 */
	private function build_endpoint_url( string $path, array $query = array() ): string|WP_Error {
		$base = $this->get_api_base_url();
		if ( '' === $base ) {
			return new WP_Error(
				'setsig_missing_api_url',
				__( 'setsig API Base URL is not configured.', 'setsig-physical-presence-for-woocommerce' )
			);
		}

		$url = $base . '/' . ltrim( $path, '/' );
		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		return $url;
	}

	/**
	 * Build standard outbound headers.
	 *
	 * @return array<string, string>
	 */
	private function build_headers(): array {
		$headers = array(
			'Accept'          => 'application/json',
			'Content-Type'    => 'application/json',
			'X-Setsig-Client' => SETSIG_WC_CLIENT_HEADER,
		);

		$secret_key = $this->get_secret_key();
		if ( '' !== $secret_key ) {
			$headers['Authorization'] = 'Bearer ' . $secret_key;
		}

		return $headers;
	}

	/**
	 * Decode and normalize WordPress HTTP API responses.
	 *
	 * @param array<string, mixed>|WP_Error $response Raw wp_remote_* result.
	 * @return array<string, mixed>|WP_Error
	 */
	private function parse_response( array|WP_Error $response ): array|WP_Error {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$decoded     = json_decode( $raw_body, true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			$message = __( 'setsig API request failed.', 'setsig-physical-presence-for-woocommerce' );
			if ( is_array( $decoded ) && isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
				$message = $decoded['error']['message'];
			}

			return new WP_Error(
				'setsig_api_http_error',
				$message,
				array(
					'status' => $status_code,
					'body'   => is_array( $decoded ) ? $decoded : $raw_body,
				)
			);
		}

		if ( ! is_array( $decoded ) ) {
			return array(
				'status' => 'success',
				'data'   => array(),
			);
		}

		return $decoded;
	}
}
