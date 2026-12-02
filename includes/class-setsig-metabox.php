<?php
/**
 * HPOS-compatible Admin Order Metabox and downloadable JSON Evidence Pack.
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays cryptographic presence verification proofs on the WooCommerce Admin Order screen
 * and serves signed JSON Evidence Pack downloads.
 */
final class Setsig_WC_Metabox {

	/**
	 * Admin-post action slug for JSON Evidence Pack download.
	 */
	private const DOWNLOAD_ACTION = 'setsig_download_evidence_pack';

	/**
	 * API client.
	 */
	private Setsig_WC_API $api;

	/**
	 * Constructor.
	 */
	public function __construct( Setsig_WC_API $api ) {
		$this->api = $api;

		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( $this, 'handle_download_evidence_pack' ) );
	}

	/**
	 * Register metabox on both HPOS (`wc-orders`) and legacy `shop_order` screens.
	 */
	public function register_metabox(): void {
		$screens = array( 'shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop-order' );
			if ( is_string( $hpos_screen ) && '' !== $hpos_screen ) {
				$screens[] = $hpos_screen;
			}
		}

		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'setsig_presence_proof_metabox',
				__( 'setsig Cryptographic Presence Proof', 'setsig-physical-presence-for-woocommerce' ),
				array( $this, 'render_metabox' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render True-Black cryptographic proof metabox.
	 *
	 * @param WP_Post|WC_Order $post_or_order Order object (HPOS) or post object (legacy).
	 */
	public function render_metabox( WP_Post|WC_Order $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order
			? $post_or_order
			: wc_get_order( $post_or_order->ID );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$status              = (string) $order->get_meta( Setsig_WC_Order_Handler::META_STATUS, true );
		$client_token        = (string) $order->get_meta( Setsig_WC_Order_Handler::META_CLIENT_TOKEN, true );
		$session_id          = (string) $order->get_meta( Setsig_WC_Order_Handler::META_SESSION_ID, true );
		$proof_signature     = (string) $order->get_meta( Setsig_WC_Order_Handler::META_PROOF_SIGNATURE, true );
		$distance_meters     = (string) $order->get_meta( Setsig_WC_Order_Handler::META_DISTANCE_METERS, true );
		$verified_at         = (string) $order->get_meta( Setsig_WC_Order_Handler::META_VERIFIED_AT, true );
		$visual_proof_sha256 = (string) $order->get_meta( Setsig_WC_Order_Handler::META_VISUAL_PROOF_SHA256, true );
		$visual_proof_url    = (string) $order->get_meta( Setsig_WC_Order_Handler::META_VISUAL_PROOF_URL, true );
		$attestation_status  = (string) $order->get_meta( Setsig_WC_Order_Handler::META_ATTESTATION_STATUS, true );

		if ( '' === $status ) {
			printf(
				'<p style="color:#71717a;font-size:12px;margin:0;">%s</p>',
				esc_html__( 'No physical presence check-in required for this order.', 'setsig-physical-presence-for-woocommerce' )
			);
			return;
		}

		$is_checked_in = Setsig_WC_Order_Handler::STATUS_CHECKED_IN === $status;
		$badge_bg      = $is_checked_in ? 'rgba(16,185,129,0.16)' : 'rgba(245,158,11,0.16)';
		$badge_color   = $is_checked_in ? '#34d399' : '#fbbf24';
		$badge_border  = $is_checked_in ? 'rgba(16,185,129,0.35)' : 'rgba(245,158,11,0.35)';

		$download_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::DOWNLOAD_ACTION,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			self::DOWNLOAD_ACTION . '_' . $order->get_id()
		);
		?>
		<div style="background:#000000;color:#f4f4f5;border:1px solid rgba(255,255,255,0.12);border-radius:8px;padding:14px;font-family:system-ui,-apple-system,sans-serif;">
			<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;">
				<span style="font-size:11px;text-transform:uppercase;letter-spacing:0.06em;color:#a1a1aa;">
					<?php esc_html_e( 'Status', 'setsig-physical-presence-for-woocommerce' ); ?>
				</span>
				<span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;font-weight:600;padding:3px 8px;border-radius:999px;background:<?php echo esc_attr( $badge_bg ); ?>;color:<?php echo esc_attr( $badge_color ); ?>;border:1px solid <?php echo esc_attr( $badge_border ); ?>;">
					<?php echo esc_html( $status ); ?>
				</span>
			</div>

			<div style="background:#09090b;border:1px solid rgba(255,255,255,0.08);border-radius:6px;padding:10px;font-size:12px;line-height:1.6;">
				<div style="margin-bottom:6px;">
					<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'Client Token', 'setsig-physical-presence-for-woocommerce' ); ?></span>
					<code style="background:transparent;color:#e4e4e7;padding:0;font-size:11px;word-break:break-all;"><?php echo esc_html( $client_token ); ?></code>
				</div>

				<?php if ( '' !== $verified_at ) : ?>
					<div style="margin-bottom:6px;">
						<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'Verified At (UTC)', 'setsig-physical-presence-for-woocommerce' ); ?></span>
						<span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#f4f4f5;"><?php echo esc_html( $verified_at ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $distance_meters ) : ?>
					<div style="margin-bottom:6px;">
						<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'Geofence Distance', 'setsig-physical-presence-for-woocommerce' ); ?></span>
						<span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#34d399;"><?php echo esc_html( $distance_meters . ' m' ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $session_id ) : ?>
					<div style="margin-bottom:6px;">
						<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'Session ID', 'setsig-physical-presence-for-woocommerce' ); ?></span>
						<code style="background:transparent;color:#d4d4d8;padding:0;font-size:11px;word-break:break-all;"><?php echo esc_html( $session_id ); ?></code>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $attestation_status ) : ?>
					<div style="margin-bottom:6px;">
						<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'Device Attestation', 'setsig-physical-presence-for-woocommerce' ); ?></span>
						<span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#e4e4e7;"><?php echo esc_html( $attestation_status ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $proof_signature ) : ?>
					<div style="margin-bottom:6px;">
						<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'HMAC Session Seal', 'setsig-physical-presence-for-woocommerce' ); ?></span>
						<code style="background:transparent;color:#a1a1aa;padding:0;font-size:10px;word-break:break-all;"><?php echo esc_html( substr( $proof_signature, 0, 32 ) . '...' ); ?></code>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $visual_proof_sha256 ) : ?>
					<div style="margin-top:8px;padding-top:8px;border-top:1px solid rgba(255,255,255,0.08);">
						<span style="color:#71717a;display:block;font-size:10px;text-transform:uppercase;"><?php esc_html_e( 'Cryptographic Visual Evidence Chain (SHA-256)', 'setsig-physical-presence-for-woocommerce' ); ?></span>
						<code style="background:transparent;color:#d4d4d8;padding:0;font-size:10px;word-break:break-all;display:block;margin-bottom:4px;"><?php echo esc_html( $visual_proof_sha256 ); ?></code>
						<?php if ( '' !== $visual_proof_url ) : ?>
							<a href="<?php echo esc_url( $visual_proof_url ); ?>" target="_blank" rel="noopener noreferrer" style="color:#ffffff;font-size:11px;text-decoration:underline;">
								<?php esc_html_e( 'Inspect Visual Evidence', 'setsig-physical-presence-for-woocommerce' ); ?>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<div style="margin-top:12px;">
				<a href="<?php echo esc_url( $download_url ); ?>" style="display:block;text-align:center;padding:8px 12px;background:#ffffff;color:#000000;font-weight:600;font-size:12px;border-radius:6px;text-decoration:none;">
					<?php esc_html_e( 'Download JSON Evidence Pack', 'setsig-physical-presence-for-woocommerce' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Serve a downloadable JSON Evidence Pack for a WooCommerce order.
	 */
	public function handle_download_evidence_pack(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to export setsig evidence packs.', 'setsig-physical-presence-for-woocommerce' ),
				esc_html__( 'Forbidden', 'setsig-physical-presence-for-woocommerce' ),
				array( 'response' => 403 )
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately below.
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately below.
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';

		if ( $order_id <= 0 || ! wp_verify_nonce( $nonce, self::DOWNLOAD_ACTION . '_' . $order_id ) ) {
			wp_die(
				esc_html__( 'Invalid or expired security token.', 'setsig-physical-presence-for-woocommerce' ),
				esc_html__( 'Invalid Request', 'setsig-physical-presence-for-woocommerce' ),
				array( 'response' => 403 )
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wp_die(
				esc_html__( 'Order not found.', 'setsig-physical-presence-for-woocommerce' ),
				esc_html__( 'Not Found', 'setsig-physical-presence-for-woocommerce' ),
				array( 'response' => 404 )
			);
		}

		$evidence = array(
			'schema_version' => '1.0.0',
			'exported_at'    => gmdate( 'c' ),
			'source'         => SETSIG_WC_CLIENT_HEADER,
			'order'          => array(
				'order_id'     => $order->get_id(),
				'order_number' => $order->get_order_number(),
				'order_status' => $order->get_status(),
				'currency'     => $order->get_currency(),
				'total'        => $order->get_total(),
			),
			'presence_proof' => array(
				'status'                 => (string) $order->get_meta( Setsig_WC_Order_Handler::META_STATUS, true ),
				'client_token'           => (string) $order->get_meta( Setsig_WC_Order_Handler::META_CLIENT_TOKEN, true ),
				'venue_id'               => (string) $order->get_meta( Setsig_WC_Order_Handler::META_VENUE_ID, true ),
				'session_id'             => (string) $order->get_meta( Setsig_WC_Order_Handler::META_SESSION_ID, true ),
				'verified_at'            => (string) $order->get_meta( Setsig_WC_Order_Handler::META_VERIFIED_AT, true ),
				'distance_meters'        => (string) $order->get_meta( Setsig_WC_Order_Handler::META_DISTANCE_METERS, true ),
				'attestation_status'     => (string) $order->get_meta( Setsig_WC_Order_Handler::META_ATTESTATION_STATUS, true ),
				'proof_signature'        => (string) $order->get_meta( Setsig_WC_Order_Handler::META_PROOF_SIGNATURE, true ),
				'visual_evidence_chain'  => array(
					'sha256' => (string) $order->get_meta( Setsig_WC_Order_Handler::META_VISUAL_PROOF_SHA256, true ),
					'url'    => (string) $order->get_meta( Setsig_WC_Order_Handler::META_VISUAL_PROOF_URL, true ),
				),
			),
		);

		$canonical_json = wp_json_encode( $evidence, JSON_UNESCAPED_SLASHES );
		$pack_digest    = is_string( $canonical_json ) ? hash( 'sha256', $canonical_json ) : '';

		$envelope = array(
			'evidence'             => $evidence,
			'pack_integrity_sha256' => $pack_digest,
		);

		if ( '' !== $this->api->get_webhook_secret() && '' !== $pack_digest ) {
			$envelope['pack_hmac_sha256'] = $this->api->compute_hmac_hex( $pack_digest, $this->api->get_webhook_secret() );
		}

		$filename = sprintf( 'setsig-evidence-order-%d.json', $order->get_id() );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo wp_json_encode( $envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
