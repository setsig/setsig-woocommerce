<?php
/**
 * WooCommerce Settings Tab for setsig Physical Presence.
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Settings_Page' ) ) {
	return;
}

/**
 * Registers WooCommerce -> Settings -> setsig.
 */
final class Setsig_WC_Settings extends WC_Settings_Page {

	/**
	 * API client reference.
	 */
	private Setsig_WC_API $api;

	/**
	 * Constructor.
	 */
	public function __construct( Setsig_WC_API $api ) {
		$this->id    = 'setsig';
		$this->label = __( 'setsig', 'setsig-physical-presence-for-woocommerce' );
		$this->api   = $api;

		parent::__construct();

		add_action( 'woocommerce_admin_field_setsig_compliance_panel', array( $this, 'render_compliance_panel' ) );
		add_action( 'woocommerce_admin_field_setsig_webhook_info', array( $this, 'render_webhook_info_field' ) );
	}

	/**
	 * Define settings sections.
	 *
	 * @return array<string, string>
	 */
	protected function get_own_sections(): array {
		return array(
			''           => __( 'Connection & Check-In', 'setsig-physical-presence-for-woocommerce' ),
			'compliance' => __( 'Privacy & DPA Onboarding', 'setsig-physical-presence-for-woocommerce' ),
		);
	}

	/**
	 * Settings fields for the default section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_default_section(): array {
		$pages        = get_pages();
		$page_options = array(
			'0' => __( 'Use My Account Order View (default)', 'setsig-physical-presence-for-woocommerce' ),
		);
		if ( is_array( $pages ) ) {
			foreach ( $pages as $page ) {
				$page_options[ (string) $page->ID ] = $page->post_title;
			}
		}

		return array(
			array(
				'title' => __( 'setsig API Configuration', 'setsig-physical-presence-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Configure your setsig Physical Presence API credentials. Secret keys are used exclusively for server-to-server requests; publishable keys are safe for browser kiosk widgets.', 'setsig-physical-presence-for-woocommerce' ),
				'id'    => 'setsig_wc_api_section',
			),
			array(
				'title'       => __( 'API Base URL', 'setsig-physical-presence-for-woocommerce' ),
				'desc'        => __( 'Base URL of your setsig verification API endpoint without a trailing slash.', 'setsig-physical-presence-for-woocommerce' ),
				'id'          => 'setsig_wc_api_base_url',
				'type'        => 'url',
				'default'     => '',
				'placeholder' => 'https://api.example.com',
				'desc_tip'    => true,
			),
			array(
				'title'       => __( 'Secret Key (sk_live_)', 'setsig-physical-presence-for-woocommerce' ),
				'desc'        => __( 'Server-side secret key used to authenticate WooCommerce backend requests. Never exposed to storefront visitors.', 'setsig-physical-presence-for-woocommerce' ),
				'id'          => 'setsig_wc_secret_key',
				'type'        => 'password',
				'default'     => '',
				'placeholder' => 'sk_live_...',
				'desc_tip'    => true,
			),
			array(
				'title'       => __( 'Publishable Key (pk_live_)', 'setsig-physical-presence-for-woocommerce' ),
				'desc'        => __( 'Frontend publishable key used by the [setsig_kiosk] and [setsig_order_verify] shortcodes.', 'setsig-physical-presence-for-woocommerce' ),
				'id'          => 'setsig_wc_publishable_key',
				'type'        => 'text',
				'default'     => '',
				'placeholder' => 'pk_live_...',
				'desc_tip'    => true,
			),
			array(
				'title'       => __( 'Webhook Signing Secret', 'setsig-physical-presence-for-woocommerce' ),
				'desc'        => __( 'HMAC-SHA256 signing secret configured for your setsig webhook endpoint to verify X-Setsig-Signature headers.', 'setsig-physical-presence-for-woocommerce' ),
				'id'          => 'setsig_wc_webhook_secret',
				'type'        => 'password',
				'default'     => '',
				'placeholder' => 'whsec_...',
				'desc_tip'    => true,
			),
			array(
				'type' => 'setsig_webhook_info',
				'id'   => 'setsig_wc_webhook_endpoint_info',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'setsig_wc_api_section',
			),
			array(
				'title' => __( 'Venue & Order Check-In Rules', 'setsig-physical-presence-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Control which WooCommerce orders require physical presence check-in and how customers access their verification pass.', 'setsig-physical-presence-for-woocommerce' ),
				'id'    => 'setsig_wc_checkin_section',
			),
			array(
				'title'       => __( 'Default Venue ID', 'setsig-physical-presence-for-woocommerce' ),
				'desc'        => __( 'Default setsig Venue UUID assigned to eligible orders unless overridden at the product level.', 'setsig-physical-presence-for-woocommerce' ),
				'id'          => 'setsig_wc_default_venue_id',
				'type'        => 'text',
				'default'     => '',
				'placeholder' => '00000000-0000-4000-8000-000000000000',
				'desc_tip'    => true,
			),
			array(
				'title'       => __( 'Product Tag / Category Filter', 'setsig-physical-presence-for-woocommerce' ),
				'desc'        => __( 'Comma-separated product tag or category slugs that trigger physical presence check-in (leave empty to apply to all orders).', 'setsig-physical-presence-for-woocommerce' ),
				'id'          => 'setsig_wc_product_filter',
				'type'        => 'text',
				'default'     => 'bilet,workshop,etkinlik',
				'placeholder' => 'bilet,workshop,etkinlik',
				'desc_tip'    => true,
			),
			array(
				'title'    => __( 'Check-In Mode', 'setsig-physical-presence-for-woocommerce' ),
				'desc'     => __( 'Choose where customers see their cryptographic check-in card and verification link.', 'setsig-physical-presence-for-woocommerce' ),
				'id'       => 'setsig_wc_checkin_mode',
				'type'     => 'select',
				'default'  => 'thank_you_and_account',
				'desc_tip' => true,
				'options'  => array(
					'thank_you_and_account' => __( 'Thank You Page & My Account Order View', 'setsig-physical-presence-for-woocommerce' ),
					'account_only'          => __( 'My Account Order View Only', 'setsig-physical-presence-for-woocommerce' ),
					'kiosk_only'            => __( 'On-Site Kiosk Only (Hide Storefront Card)', 'setsig-physical-presence-for-woocommerce' ),
				),
			),
			array(
				'title'    => __( 'Embedded Check-In Page', 'setsig-physical-presence-for-woocommerce' ),
				'desc'     => __( 'Optional page containing the [setsig_order_verify] shortcode where signed check-in links direct customers.', 'setsig-physical-presence-for-woocommerce' ),
				'id'       => 'setsig_wc_verify_page_id',
				'type'     => 'select',
				'default'  => '0',
				'desc_tip' => true,
				'options'  => $page_options,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'setsig_wc_checkin_section',
			),
		);
	}

	/**
	 * Settings fields for the Compliance & DPA Onboarding section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_compliance_section(): array {
		$store_name  = get_bloginfo( 'name' );
		$admin_email = get_option( 'admin_email', '' );
		$site_domain = wp_parse_url( home_url(), PHP_URL_HOST );

		return array(
			array(
				'title' => __( 'AVCI CMS — 1-Step KVKK / GDPR / DPA Onboarding', 'setsig-physical-presence-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Pre-filled Data Processing Addendum (DPA) and privacy disclosure summary for processing physical presence telemetry and Cryptographic Visual Evidence Chain records under KVKK and GDPR.', 'setsig-physical-presence-for-woocommerce' ),
				'id'    => 'setsig_wc_compliance_section',
			),
			array(
				'type' => 'setsig_compliance_panel',
				'id'   => 'setsig_wc_compliance_panel',
			),
			array(
				'title'   => __( 'Data Controller Legal Name', 'setsig-physical-presence-for-woocommerce' ),
				'id'      => 'setsig_wc_dpa_controller_name',
				'type'    => 'text',
				'default' => is_string( $store_name ) ? $store_name : '',
			),
			array(
				'title'   => __( 'Data Protection Contact Email', 'setsig-physical-presence-for-woocommerce' ),
				'id'      => 'setsig_wc_dpa_contact_email',
				'type'    => 'email',
				'default' => is_string( $admin_email ) ? $admin_email : '',
			),
			array(
				'title'   => __( 'Registered Storefront Domain', 'setsig-physical-presence-for-woocommerce' ),
				'id'      => 'setsig_wc_dpa_store_domain',
				'type'    => 'text',
				'default' => is_string( $site_domain ) ? $site_domain : '',
			),
			array(
				'title'   => __( 'KVKK / GDPR / DPA Consent', 'setsig-physical-presence-for-woocommerce' ),
				'desc'    => __( 'I confirm that this merchant acts as Data Controller, has reviewed the pre-filled AVCI CMS KVKK/GDPR/DPA schedule, and authorizes setsig to process cryptographic presence proofs and Cryptographic Visual Evidence Chain hashes for eligible orders.', 'setsig-physical-presence-for-woocommerce' ),
				'id'      => 'setsig_wc_dpa_accepted',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'setsig_wc_compliance_section',
			),
		);
	}

	/**
	 * Render the webhook endpoint information row inside WooCommerce settings.
	 */
	public function render_webhook_info_field(): void {
		$webhook_url   = rest_url( 'setsig/v1/webhook' );
		$is_configured = $this->api->is_configured();
		$status_label  = $is_configured
			? __( 'API CONFIGURED', 'setsig-physical-presence-for-woocommerce' )
			: __( 'CREDENTIALS INCOMPLETE', 'setsig-physical-presence-for-woocommerce' );
		$status_color  = $is_configured ? '#34d399' : '#fbbf24';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<?php esc_html_e( 'Webhook Endpoint URL', 'setsig-physical-presence-for-woocommerce' ); ?>
			</th>
			<td class="forminp">
				<code style="display:inline-block;padding:6px 10px;background:#09090b;color:#f4f4f5;border:1px solid #27272a;border-radius:6px;font-family:monospace;">
					<?php echo esc_html( $webhook_url ); ?>
				</code>
				<span style="display:inline-block;margin-inline-start:8px;font-family:monospace;font-size:11px;font-weight:600;color:<?php echo esc_attr( $status_color ); ?>;">
					<?php echo esc_html( $status_label ); ?>
				</span>
				<p class="description">
					<?php esc_html_e( 'Register this endpoint in your setsig Console under Webhooks to receive real-time signed check-in confirmations.', 'setsig-physical-presence-for-woocommerce' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the True-Black styled pre-filled AVCI CMS KVKK/GDPR/DPA onboarding panel.
	 */
	public function render_compliance_panel(): void {
		$accepted    = 'yes' === get_option( 'setsig_wc_dpa_accepted', 'no' );
		$accepted_at = (string) get_option( 'setsig_wc_dpa_accepted_at', '' );
		$store_name  = (string) get_option( 'setsig_wc_dpa_controller_name', get_bloginfo( 'name' ) );
		$site_domain = (string) get_option( 'setsig_wc_dpa_store_domain', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$status_text = $accepted
			? __( 'DPA ACTIVE', 'setsig-physical-presence-for-woocommerce' )
			: __( 'CONSENT REQUIRED', 'setsig-physical-presence-for-woocommerce' );
		$badge_bg    = $accepted ? 'rgba(16,185,129,0.14)' : 'rgba(245,158,11,0.14)';
		$badge_color = $accepted ? '#34d399' : '#fbbf24';
		$badge_bdr   = $accepted ? 'rgba(16,185,129,0.35)' : 'rgba(245,158,11,0.35)';
		?>
		<tr valign="top">
			<td colspan="2" style="padding:0 0 16px 0;">
				<div style="background:#09090b;color:#f4f4f5;border:1px solid rgba(255,255,255,0.12);border-radius:10px;padding:20px;max-width:780px;">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;">
						<strong style="font-size:15px;letter-spacing:-0.01em;color:#ffffff;">
							<?php esc_html_e( 'AVCI CMS Pre-Filled Privacy & DPA Summary', 'setsig-physical-presence-for-woocommerce' ); ?>
						</strong>
						<span style="font-family:monospace;font-size:11px;font-weight:600;padding:3px 9px;border-radius:999px;background:<?php echo esc_attr( $badge_bg ); ?>;color:<?php echo esc_attr( $badge_color ); ?>;border:1px solid <?php echo esc_attr( $badge_bdr ); ?>;">
							<?php echo esc_html( $status_text ); ?>
						</span>
					</div>
					<p style="margin:0 0 12px 0;color:#a1a1aa;font-size:13px;line-height:1.55;">
						<?php
						printf(
							/* translators: 1: Store name, 2: Store domain */
							esc_html__( 'Controller: %1$s (%2$s). Scope: Pseudonymous order client tokens, geofence distance measurements, device attestation verdicts, and SHA-256 Cryptographic Visual Evidence Chain digests.', 'setsig-physical-presence-for-woocommerce' ),
							esc_html( $store_name ),
							esc_html( $site_domain )
						);
						?>
					</p>
					<ul style="margin:0 0 12px 18px;color:#d4d4d8;font-size:12px;line-height:1.6;">
						<li><?php esc_html_e( 'Data Minimization: No customer PII (name, email, phone) is transmitted inside deterministic client_token identifiers.', 'setsig-physical-presence-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Legal Basis: Performance of contract (KVKK Art. 5/2-c, GDPR Art. 6/1-b) and explicit consent for optional live optical capture.', 'setsig-physical-presence-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Integrity & Auditability: Cryptographic proofs are immutable and downloadable as signed JSON Evidence Packs per order.', 'setsig-physical-presence-for-woocommerce' ); ?></li>
					</ul>
					<?php if ( $accepted && '' !== $accepted_at ) : ?>
						<p style="margin:0;font-family:monospace;font-size:11px;color:#71717a;">
							<?php
							printf(
								/* translators: %s: UTC timestamp */
								esc_html__( 'Recorded acceptance timestamp (UTC): %s', 'setsig-physical-presence-for-woocommerce' ),
								esc_html( $accepted_at )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Persist settings and stamp DPA acceptance timestamp when toggled on.
	 */
	public function save(): void {
		parent::save();

		if ( 'yes' === get_option( 'setsig_wc_dpa_accepted', 'no' ) && '' === (string) get_option( 'setsig_wc_dpa_accepted_at', '' ) ) {
			update_option( 'setsig_wc_dpa_accepted_at', gmdate( 'c' ), false );
		} elseif ( 'yes' !== get_option( 'setsig_wc_dpa_accepted', 'no' ) ) {
			delete_option( 'setsig_wc_dpa_accepted_at' );
		}
	}
}
