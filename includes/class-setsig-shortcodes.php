<?php
/**
 * Storefront shortcodes for setsig Kiosk display and Order Check-In verification.
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers `[setsig_kiosk]` (using pk_live_ ONLY) and `[setsig_order_verify]`.
 */
final class Setsig_WC_Shortcodes {

	/**
	 * API client.
	 */
	private Setsig_WC_API $api;

	/**
	 * Constructor.
	 */
	public function __construct( Setsig_WC_API $api ) {
		$this->api = $api;

		add_shortcode( 'setsig_kiosk', array( $this, 'render_kiosk_shortcode' ) );
		add_shortcode( 'setsig_order_verify', array( $this, 'render_order_verify_shortcode' ) );
	}

	/**
	 * Render `[setsig_kiosk venue_id="..."]` using ONLY the publishable key (`pk_live_`).
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function render_kiosk_shortcode( array|string $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'venue_id'         => $this->api->get_default_venue_id(),
				'refresh_interval' => '30',
				'title'            => __( 'Physical Presence Check-In Terminal', 'setsig-physical-presence-for-woocommerce' ),
			),
			is_array( $atts ) ? $atts : array(),
			'setsig_kiosk'
		);

		$venue_id         = sanitize_text_field( (string) $parsed['venue_id'] );
		$refresh_interval = max( 15, min( 60, absint( $parsed['refresh_interval'] ) ) );
		$title            = sanitize_text_field( (string) $parsed['title'] );
		$publishable_key  = $this->api->get_publishable_key();
		$api_base_url     = $this->api->get_api_base_url();

		if ( '' === $venue_id || '' === $publishable_key || '' === $api_base_url ) {
			return sprintf(
				'<div class="setsig-kiosk-notice" style="padding:16px;background:#09090b;color:#fbbf24;border:1px solid rgba(245,158,11,0.35);border-radius:10px;font-family:system-ui,-apple-system,sans-serif;font-size:13px;">%s</div>',
				esc_html__( 'setsig Kiosk requires an API Base URL, Publishable Key (pk_live_), and Venue ID.', 'setsig-physical-presence-for-woocommerce' )
			);
		}

		$instance_id = 'setsig-kiosk-' . wp_generate_password( 8, false, false );
		$config_json = wp_json_encode(
			array(
				'apiBaseUrl'      => $api_base_url,
				'publishableKey'  => $publishable_key,
				'venueId'         => $venue_id,
				'refreshInterval' => $refresh_interval,
				'clientHeader'    => SETSIG_WC_CLIENT_HEADER,
			)
		);

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $instance_id ); ?>"
			class="setsig-wc-kiosk"
			data-setsig-kiosk="<?php echo esc_attr( (string) $config_json ); ?>"
			style="max-width:440px;margin:24px auto;padding:28px;background:#000000;color:#f4f4f5;border:1px solid rgba(255,255,255,0.12);border-radius:16px;text-align:center;font-family:system-ui,-apple-system,sans-serif;"
		>
			<div style="font-size:11px;text-transform:uppercase;letter-spacing:0.08em;color:#a1a1aa;margin-bottom:8px;">
				<?php esc_html_e( 'setsig Dynamic TOTP Terminal', 'setsig-physical-presence-for-woocommerce' ); ?>
			</div>
			<h3 style="margin:0 0 18px 0;font-size:18px;font-weight:600;color:#ffffff;">
				<?php echo esc_html( $title ); ?>
			</h3>
			<div class="setsig-kiosk-stage" style="background:#09090b;border:1px solid rgba(255,255,255,0.08);border-radius:12px;padding:22px;margin-bottom:16px;">
				<div class="setsig-kiosk-code" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:28px;font-weight:700;letter-spacing:0.18em;color:#ffffff;">
					------
				</div>
				<div class="setsig-kiosk-payload" style="margin-top:10px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#71717a;word-break:break-all;">
					<?php esc_html_e( 'Connecting to verification engine...', 'setsig-physical-presence-for-woocommerce' ); ?>
				</div>
			</div>
			<div style="display:flex;justify-content:space-between;align-items:center;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#a1a1aa;">
				<span><?php echo esc_html( sprintf( 'VENUE: %s', substr( $venue_id, 0, 8 ) ) ); ?></span>
				<span class="setsig-kiosk-timer"><?php echo esc_html( sprintf( '%ds', $refresh_interval ) ); ?></span>
			</div>
		</div>
		<script>
		(function () {
			var root = document.getElementById(<?php echo wp_json_encode( $instance_id ); ?>);
			if (!root) { return; }
			var cfg = JSON.parse(root.getAttribute('data-setsig-kiosk') || '{}');
			var codeEl = root.querySelector('.setsig-kiosk-code');
			var payloadEl = root.querySelector('.setsig-kiosk-payload');
			var timerEl = root.querySelector('.setsig-kiosk-timer');
			var remaining = cfg.refreshInterval || 30;

			function fetchToken() {
				fetch(cfg.apiBaseUrl + '/v1/tokens/generate', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'Authorization': 'Bearer ' + cfg.publishableKey,
						'X-Setsig-Client': cfg.clientHeader
					},
					body: JSON.stringify({ venue_id: cfg.venueId })
				})
				.then(function (res) { return res.json(); })
				.then(function (json) {
					var data = (json && json.data) ? json.data : json;
					var qrPayload = data && (data.qr_payload || data.token || '');
					var displayCode = data && (data.totp_code || data.token_id || qrPayload);
					if (data && displayCode) {
						codeEl.textContent = String(displayCode);
						payloadEl.textContent = String(qrPayload);
						remaining = Number(data.ttl_remaining || data.ttl_seconds || cfg.refreshInterval || 30);
					} else {
						payloadEl.textContent = <?php echo wp_json_encode( __( 'Awaiting active venue token...', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
					}
				})
				.catch(function () {
					payloadEl.textContent = <?php echo wp_json_encode( __( 'Connection interrupted. Retrying...', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
				});
			}

			fetchToken();
			window.setInterval(function () {
				remaining -= 1;
				if (remaining <= 0) {
					remaining = cfg.refreshInterval || 30;
					fetchToken();
				}
				if (timerEl) {
					timerEl.textContent = remaining + 's';
				}
			}, 1000);
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render `[setsig_order_verify]` embedded check-in verification widget.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function render_order_verify_shortcode( array|string $atts = array() ): string {
		unset( $atts );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Signed HMAC query parameters verified in constant time below.
		$order_id     = isset( $_GET['setsig_order'] ) ? absint( $_GET['setsig_order'] ) : 0;
		$client_token = isset( $_GET['setsig_token'] ) ? sanitize_text_field( rawurldecode( wp_unslash( (string) $_GET['setsig_token'] ) ) ) : '';
		$venue_id     = isset( $_GET['setsig_venue'] ) ? sanitize_text_field( rawurldecode( wp_unslash( (string) $_GET['setsig_venue'] ) ) ) : '';
		$issued_at    = isset( $_GET['setsig_ts'] ) ? absint( $_GET['setsig_ts'] ) : 0;
		$signature    = isset( $_GET['setsig_sig'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['setsig_sig'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $order_id <= 0 || ! $this->api->verify_signed_checkin_params( $order_id, $client_token, $venue_id, $issued_at, $signature ) ) {
			return sprintf(
				'<div class="setsig-verify-notice" style="max-width:520px;margin:24px auto;padding:20px;background:#09090b;color:#f4f4f5;border:1px solid rgba(255,255,255,0.12);border-radius:12px;font-family:system-ui,-apple-system,sans-serif;font-size:14px;">%s</div>',
				esc_html__( 'Open your signed check-in link from your WooCommerce order confirmation or My Account page to verify your physical presence.', 'setsig-physical-presence-for-woocommerce' )
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return sprintf(
				'<div class="setsig-verify-notice" style="max-width:520px;margin:24px auto;padding:20px;background:#09090b;color:#fb7185;border:1px solid rgba(244,63,94,0.35);border-radius:12px;font-family:system-ui,-apple-system,sans-serif;font-size:14px;">%s</div>',
				esc_html__( 'Order could not be found.', 'setsig-physical-presence-for-woocommerce' )
			);
		}

		$stored_token = (string) $order->get_meta( Setsig_WC_Order_Handler::META_CLIENT_TOKEN, true );
		if ( '' === $stored_token || ! hash_equals( $stored_token, $client_token ) ) {
			return sprintf(
				'<div class="setsig-verify-notice" style="max-width:520px;margin:24px auto;padding:20px;background:#09090b;color:#fb7185;border:1px solid rgba(244,63,94,0.35);border-radius:12px;font-family:system-ui,-apple-system,sans-serif;font-size:14px;">%s</div>',
				esc_html__( 'Check-in token mismatch.', 'setsig-physical-presence-for-woocommerce' )
			);
		}

		$status          = (string) $order->get_meta( Setsig_WC_Order_Handler::META_STATUS, true );
		$publishable_key = $this->api->get_publishable_key();
		$api_base_url    = $this->api->get_api_base_url();

		if ( Setsig_WC_Order_Handler::STATUS_CHECKED_IN === $status ) {
			$verified_at = (string) $order->get_meta( Setsig_WC_Order_Handler::META_VERIFIED_AT, true );
			return sprintf(
				'<div class="setsig-verify-complete" style="max-width:520px;margin:24px auto;padding:24px;background:#09090b;color:#f4f4f5;border:1px solid rgba(16,185,129,0.35);border-radius:12px;font-family:system-ui,-apple-system,sans-serif;"><div style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#34d399;margin-bottom:8px;">%s</div><h3 style="margin:0 0 8px 0;color:#ffffff;font-size:18px;">%s</h3><p style="margin:0;color:#a1a1aa;font-size:13px;">%s</p></div>',
				esc_html__( 'CHECKED IN — VERIFIED', 'setsig-physical-presence-for-woocommerce' ),
				/* translators: %s: WooCommerce order number */
				esc_html( sprintf( __( 'Order #%s Verified', 'setsig-physical-presence-for-woocommerce' ), $order->get_order_number() ) ),
				esc_html( $verified_at )
			);
		}

		$widget_id = 'setsig-verify-' . wp_generate_password( 8, false, false );
		$cfg       = wp_json_encode(
			array(
				'apiBaseUrl'     => $api_base_url,
				'publishableKey' => $publishable_key,
				'venueId'        => $venue_id,
				'clientToken'    => $client_token,
				'clientHeader'   => SETSIG_WC_CLIENT_HEADER,
			)
		);

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $widget_id ); ?>"
			class="setsig-wc-order-verify"
			data-setsig-verify="<?php echo esc_attr( (string) $cfg ); ?>"
			style="max-width:520px;margin:24px auto;padding:24px;background:#09090b;color:#f4f4f5;border:1px solid rgba(255,255,255,0.12);border-radius:14px;font-family:system-ui,-apple-system,sans-serif;"
		>
			<div style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#fbbf24;margin-bottom:8px;">
				<?php esc_html_e( 'PENDING CHECK-IN', 'setsig-physical-presence-for-woocommerce' ); ?>
			</div>
			<h3 style="margin:0 0 8px 0;font-size:18px;font-weight:600;color:#ffffff;">
				<?php
				printf(
					/* translators: %s: WooCommerce order number */
					esc_html__( 'Verify Physical Presence for Order #%s', 'setsig-physical-presence-for-woocommerce' ),
					esc_html( $order->get_order_number() )
				);
				?>
			</h3>
			<p style="margin:0 0 18px 0;font-size:13px;color:#a1a1aa;line-height:1.5;">
				<?php esc_html_e( 'Enter the 6-digit dynamic code displayed on the venue terminal and allow location access to seal your presence proof.', 'setsig-physical-presence-for-woocommerce' ); ?>
			</p>

			<form class="setsig-verify-form" style="display:flex;flex-direction:column;gap:12px;">
				<label style="font-size:12px;color:#d4d4d8;">
					<?php esc_html_e( 'Dynamic Venue Code (TOTP)', 'setsig-physical-presence-for-woocommerce' ); ?>
					<input
						type="text"
						name="totp_code"
						inputmode="numeric"
						autocomplete="one-time-code"
						required
						maxlength="8"
						placeholder="000000"
						style="margin-top:6px;width:100%;box-sizing:border-box;padding:10px 12px;background:#111113;color:#ffffff;border:1px solid rgba(255,255,255,0.14);border-radius:8px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:16px;letter-spacing:0.16em;"
					/>
				</label>
				<button
					type="submit"
					style="padding:11px 16px;background:#ffffff;color:#000000;border:none;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;"
				>
					<?php esc_html_e( 'Verify Presence Now', 'setsig-physical-presence-for-woocommerce' ); ?>
				</button>
				<div class="setsig-verify-feedback" style="font-size:12px;color:#a1a1aa;min-height:18px;"></div>
			</form>
		</div>
		<script>
		(function () {
			var root = document.getElementById(<?php echo wp_json_encode( $widget_id ); ?>);
			if (!root) { return; }
			var cfg = JSON.parse(root.getAttribute('data-setsig-verify') || '{}');
			var form = root.querySelector('.setsig-verify-form');
			var feedback = root.querySelector('.setsig-verify-feedback');

			form.addEventListener('submit', function (evt) {
				evt.preventDefault();
				var codeInput = form.querySelector('input[name="totp_code"]');
				var totpCode = codeInput ? codeInput.value.trim() : '';
				if (!totpCode) { return; }

				if (!navigator.geolocation) {
					feedback.textContent = <?php echo wp_json_encode( __( 'Browser geolocation is required for physical presence verification.', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
					return;
				}

				feedback.textContent = <?php echo wp_json_encode( __( 'Acquiring location and verifying cryptographic proof...', 'setsig-physical-presence-for-woocommerce' ) ); ?>;

				navigator.geolocation.getCurrentPosition(
					function (pos) {
						fetch(cfg.apiBaseUrl + '/v1/sessions/verify', {
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'Authorization': 'Bearer ' + cfg.publishableKey,
								'X-Setsig-Client': cfg.clientHeader
							},
							body: JSON.stringify({
								qr_payload: totpCode,
								client_binding: {
									client_token: cfg.clientToken,
									user_ref: 'wc_order_' + String(cfg.orderId || '')
								},
								telemetry: {
									latitude: pos.coords.latitude,
									longitude: pos.coords.longitude,
									accuracy_meters: pos.coords.accuracy
								},
								attestation: {
									platform: 'web_none',
									token: ''
								}
							})
						})
						.then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
						.then(function (result) {
							if (result.ok) {
								feedback.style.color = '#34d399';
								feedback.textContent = <?php echo wp_json_encode( __( 'Presence verified! Reloading order status...', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
								window.setTimeout(function () { window.location.reload(); }, 1200);
							} else {
								feedback.style.color = '#fb7185';
								var msg = (result.body && result.body.error && result.body.error.message)
									? result.body.error.message
									: <?php echo wp_json_encode( __( 'Verification failed. Please check the code and ensure you are inside the venue.', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
								feedback.textContent = msg;
							}
						})
						.catch(function () {
							feedback.style.color = '#fb7185';
							feedback.textContent = <?php echo wp_json_encode( __( 'Network error contacting setsig verification engine.', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
						});
					},
					function () {
						feedback.style.color = '#fb7185';
						feedback.textContent = <?php echo wp_json_encode( __( 'Location permission denied. Enable location services to complete check-in.', 'setsig-physical-presence-for-woocommerce' ) ); ?>;
					},
					{ enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
				);
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}
}
