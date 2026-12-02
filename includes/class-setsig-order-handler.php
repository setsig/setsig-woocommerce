<?php
/**
 * WooCommerce Order lifecycle hooks and customer-facing Check-In cards.
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provision deterministic client tokens for eligible WooCommerce orders
 * and render Check-In cards on Thank You and My Account Order View.
 */
final class Setsig_WC_Order_Handler {

	/**
	 * Order meta keys (HPOS-compatible via WC_Order CRUD).
	 */
	public const META_STATUS              = '_setsig_status';
	public const META_CLIENT_TOKEN        = '_setsig_client_token';
	public const META_VENUE_ID            = '_setsig_venue_id';
	public const META_CHECKIN_URL         = '_setsig_checkin_url';
	public const META_SESSION_ID          = '_setsig_session_id';
	public const META_PROOF_SIGNATURE     = '_setsig_proof_signature';
	public const META_DISTANCE_METERS     = '_setsig_distance_meters';
	public const META_VERIFIED_AT         = '_setsig_verified_at';
	public const META_VISUAL_PROOF_SHA256 = '_setsig_visual_proof_sha256';
	public const META_VISUAL_PROOF_URL    = '_setsig_visual_proof_url';
	public const META_ATTESTATION_STATUS  = '_setsig_attestation_status';
	public const META_CREATED_AT          = '_setsig_created_at';

	/**
	 * Status constants.
	 */
	public const STATUS_PENDING    = 'PENDING_CHECKIN';
	public const STATUS_CHECKED_IN = 'CHECKED_IN';

	/**
	 * API client.
	 */
	private Setsig_WC_API $api;

	/**
	 * Constructor.
	 */
	public function __construct( Setsig_WC_API $api ) {
		$this->api = $api;

		add_action( 'woocommerce_payment_complete', array( $this, 'handle_order_ready' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'handle_order_ready' ), 10, 1 );

		add_action( 'woocommerce_thankyou', array( $this, 'render_thankyou_checkin_card' ), 20, 1 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_account_checkin_card' ), 20, 1 );
	}

	/**
	 * Provision check-in metadata when payment completes or order is marked completed.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public function handle_order_ready( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$existing_status = (string) $order->get_meta( self::META_STATUS, true );
		if ( self::STATUS_CHECKED_IN === $existing_status || self::STATUS_PENDING === $existing_status ) {
			return;
		}

		if ( ! $this->order_matches_product_filter( $order ) ) {
			return;
		}

		$venue_id     = $this->resolve_venue_id_for_order( $order );
		$client_token = $this->api->build_client_token( $order->get_id(), 1 );
		$checkin_url  = $this->api->build_signed_checkin_url( $order->get_id(), $client_token, $venue_id );

		$order->update_meta_data( self::META_STATUS, self::STATUS_PENDING );
		$order->update_meta_data( self::META_CLIENT_TOKEN, $client_token );
		$order->update_meta_data( self::META_VENUE_ID, $venue_id );
		$order->update_meta_data( self::META_CHECKIN_URL, $checkin_url );
		$order->update_meta_data( self::META_CREATED_AT, gmdate( 'c' ) );
		$order->save();

		$order->add_order_note(
			sprintf(
				/* translators: %s: deterministic client token */
				__( 'setsig physical presence check-in provisioned (status: PENDING_CHECKIN, token: %s).', 'setsig-physical-presence-for-woocommerce' ),
				$client_token
			)
		);
	}

	/**
	 * Check whether any product in the order matches the configured tag/category filter.
	 */
	public function order_matches_product_filter( WC_Order $order ): bool {
		$raw_filter = trim( (string) get_option( 'setsig_wc_product_filter', 'bilet,workshop,etkinlik' ) );
		if ( '' === $raw_filter ) {
			return true;
		}

		$allowed_slugs = array_values(
			array_filter(
				array_map(
					static fn ( string $slug ): string => sanitize_title( trim( $slug ) ),
					explode( ',', $raw_filter )
				),
				static fn ( string $slug ): bool => '' !== $slug
			)
		);

		if ( empty( $allowed_slugs ) ) {
			return true;
		}

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$product_id = $item->get_product_id();
			if ( $product_id <= 0 ) {
				continue;
			}

			$tag_slugs = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'slugs' ) );
			if ( is_array( $tag_slugs ) && ! empty( array_intersect( $allowed_slugs, $tag_slugs ) ) ) {
				return true;
			}

			$cat_slugs = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'slugs' ) );
			if ( is_array( $cat_slugs ) && ! empty( array_intersect( $allowed_slugs, $cat_slugs ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve venue ID from product override meta or plugin default setting.
	 */
	private function resolve_venue_id_for_order( WC_Order $order ): string {
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( $product instanceof WC_Product ) {
				$override = trim( (string) $product->get_meta( '_setsig_venue_id', true ) );
				if ( '' !== $override ) {
					return $override;
				}
			}
		}

		return $this->api->get_default_venue_id();
	}

	/**
	 * Render Check-In card on the WooCommerce Thank You page.
	 *
	 * @param int $order_id Order ID.
	 */
	public function render_thankyou_checkin_card( int $order_id ): void {
		$mode = (string) get_option( 'setsig_wc_checkin_mode', 'thank_you_and_account' );
		if ( 'thank_you_and_account' !== $mode ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$this->render_checkin_card( $order );
	}

	/**
	 * Render Check-In card on the My Account Order View page.
	 *
	 * @param WC_Order $order Order instance.
	 */
	public function render_account_checkin_card( WC_Order $order ): void {
		$mode = (string) get_option( 'setsig_wc_checkin_mode', 'thank_you_and_account' );
		if ( 'kiosk_only' === $mode ) {
			return;
		}

		if ( is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}

		$this->render_checkin_card( $order );
	}

	/**
	 * Output True-Black styled cryptographic Check-In card.
	 */
	private function render_checkin_card( WC_Order $order ): void {
		$status = (string) $order->get_meta( self::META_STATUS, true );
		if ( '' === $status ) {
			return;
		}

		$client_token  = (string) $order->get_meta( self::META_CLIENT_TOKEN, true );
		$checkin_url   = (string) $order->get_meta( self::META_CHECKIN_URL, true );
		$verified_at   = (string) $order->get_meta( self::META_VERIFIED_AT, true );
		$distance      = (string) $order->get_meta( self::META_DISTANCE_METERS, true );
		$is_checked_in = self::STATUS_CHECKED_IN === $status;

		$badge_label = $is_checked_in
			? __( 'CHECKED IN — VERIFIED', 'setsig-physical-presence-for-woocommerce' )
			: __( 'PENDING CHECK-IN', 'setsig-physical-presence-for-woocommerce' );
		$badge_bg    = $is_checked_in ? 'rgba(16,185,129,0.14)' : 'rgba(245,158,11,0.14)';
		$badge_color = $is_checked_in ? '#34d399' : '#fbbf24';
		$badge_bdr   = $is_checked_in ? 'rgba(16,185,129,0.35)' : 'rgba(245,158,11,0.35)';
		?>
		<section class="setsig-wc-checkin-card" style="margin:24px 0;padding:22px;background:#09090b;color:#f4f4f5;border:1px solid rgba(255,255,255,0.12);border-radius:12px;font-family:system-ui,-apple-system,sans-serif;">
			<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;">
				<h2 style="margin:0;font-size:17px;font-weight:600;color:#ffffff;letter-spacing:-0.01em;">
					<?php esc_html_e( 'Physical Presence Check-In Pass', 'setsig-physical-presence-for-woocommerce' ); ?>
				</h2>
				<span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;font-weight:600;padding:4px 10px;border-radius:999px;background:<?php echo esc_attr( $badge_bg ); ?>;color:<?php echo esc_attr( $badge_color ); ?>;border:1px solid <?php echo esc_attr( $badge_bdr ); ?>;">
					<?php echo esc_html( $badge_label ); ?>
				</span>
			</div>

			<?php if ( $is_checked_in ) : ?>
				<p style="margin:0 0 12px 0;color:#a1a1aa;font-size:14px;line-height:1.5;">
					<?php esc_html_e( 'Your physical presence at the venue has been cryptographically verified and recorded on this order.', 'setsig-physical-presence-for-woocommerce' ); ?>
				</p>
				<div style="display:flex;flex-wrap:wrap;gap:16px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:#d4d4d8;">
					<?php if ( '' !== $verified_at ) : ?>
						<span>
							<?php
							printf(
								/* translators: %s: ISO-8601 timestamp */
								esc_html__( 'Verified At: %s', 'setsig-physical-presence-for-woocommerce' ),
								esc_html( $verified_at )
							);
							?>
						</span>
					<?php endif; ?>
					<?php if ( '' !== $distance ) : ?>
						<span>
							<?php
							printf(
								/* translators: %s: distance in meters */
								esc_html__( 'Geofence Distance: %sm', 'setsig-physical-presence-for-woocommerce' ),
								esc_html( $distance )
							);
							?>
						</span>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<p style="margin:0 0 16px 0;color:#a1a1aa;font-size:14px;line-height:1.5;">
					<?php esc_html_e( 'When you arrive at the venue, open your signed check-in link and scan the dynamic QR code displayed on the on-site terminal to complete verification.', 'setsig-physical-presence-for-woocommerce' ); ?>
				</p>
				<div style="display:flex;flex-wrap:wrap;align-items:center;gap:14px;">
					<?php if ( '' !== $checkin_url ) : ?>
						<a href="<?php echo esc_url( $checkin_url ); ?>" style="display:inline-flex;align-items:center;justify-content:center;padding:10px 18px;background:#ffffff;color:#000000;font-weight:600;font-size:13px;border-radius:8px;text-decoration:none;">
							<?php esc_html_e( 'Open Check-In Verification', 'setsig-physical-presence-for-woocommerce' ); ?>
						</a>
					<?php endif; ?>
					<code style="padding:6px 10px;background:#111113;color:#a1a1aa;border:1px solid rgba(255,255,255,0.08);border-radius:6px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;">
						<?php echo esc_html( $client_token ); ?>
					</code>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}
}
