=== setsig Physical Presence for WooCommerce ===
Contributors: setsig
Tags: woocommerce, proof of delivery, qr code, chargeback prevention, geofence
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.1
WC requires at least: 8.0
WC tested up to: 9.6
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cryptographic Proof-of-Physical-Presence check-in, rotating QR verification, geofence enforcement, and live visual delivery evidence for WooCommerce.

== Description ==

setsig Physical Presence for WooCommerce lets merchants capture tamper-proof physical delivery and local pickup proof directly inside WooCommerce orders without writing any code.

Key capabilities:

* **Order-bound rotating QR verification** with RFC 6238 dynamic codes and atomic replay protection.
* **GPS geofence enforcement** to confirm the courier or customer was physically at the delivery or store perimeter.
* **Cryptographic Visual Evidence Chain** with a 10-second live capture window, SHA-256 image digest, and HMAC-SHA256 webhook sealing.
* **Built-in Kiosk shortcode** for turning any tablet browser into a live store pickup or event entrance display.
* **Signed webhook receiver** that writes verified delivery proofs directly into WooCommerce order notes and metadata.

== Installation ==

1. Upload the `setsig-woocommerce` folder to `/wp-content/plugins/` or install the ZIP file via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **WooCommerce > Settings > setsig** and enter your setsig API Key, Venue ID, and Webhook Secret from your setsig Console.
4. Optionally embed `[setsig_kiosk]` on any page to display a rotating QR check-in screen.

== Frequently Asked Questions ==

= Do I need a developer to set this up? =

No. Create a free setsig account (includes $5 in starter verification credits), paste your API Key and Venue ID into the WooCommerce settings page, and start verifying orders immediately.

= Does this plugin require a monthly subscription? =

No. setsig uses prepaid pay-as-you-go verification credits with zero monthly platform fees.

== Changelog ==

= 1.0.0 =
* Initial production release with WooCommerce order binding, HPOS compatibility, signed webhook receiver, and rotating QR kiosk shortcode.
