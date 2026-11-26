# setsig Physical Presence for WooCommerce

Standalone, WooCommerce HPOS-compatible WordPress plugin for cryptographic **Proof-of-Physical-Presence** check-in, dynamic RFC 6238 TOTP verification, geofence enforcement, and **Cryptographic Visual Evidence Chain** auditing on WooCommerce orders.

## Requirements

- PHP 8.1 or newer
- WordPress 6.4 or newer
- WooCommerce 8.0 or newer (100% High-Performance Order Storage / HPOS compatible)

## Features

- **HPOS-Native Order Storage:** Declares `custom_order_tables` compatibility and exclusively uses `WC_Order` CRUD (`get_meta`, `update_meta_data`, `save`) with zero direct `wp_postmeta` queries.
- **Deterministic Check-In Provisioning:** Automatically provisions `ecom:woocommerce:{site_hash}:{order_id}:1` tokens on `woocommerce_payment_complete` and `woocommerce_order_status_completed` for orders matching your Product Tag / Category Filter (e.g. `bilet,workshop,etkinlik`).
- **Signed Webhook Receiver (`/wp-json/setsig/v1/webhook`):** Enforces a 1 MB payload cap, verifies `X-Setsig-Signature` (`t={ts},v1={hex}`) in constant time (`hash_equals`) with a 300-second replay window, marks orders `CHECKED_IN`, persists cryptographic proof metadata, and appends an immutable WooCommerce order note.
- **Admin Order Metabox & JSON Evidence Pack:** True-Black styled order metabox displaying verification status, UTC timestamp, geofence distance, device attestation verdict, SHA-256 Cryptographic Visual Evidence Chain digest/link, and a capability-protected downloadable JSON Evidence Pack.
- **Storefront Shortcodes:**
  - `[setsig_kiosk venue_id="..."]` — Renders an on-site dynamic TOTP check-in display using ONLY the publishable key (`pk_live_`).
  - `[setsig_order_verify]` — Embedded customer check-in widget verifying signed order links.
- **1-Step AVCI CMS Privacy & DPA Onboarding:** Pre-filled KVKK / GDPR / DPA summary and consent recorder under **WooCommerce → Settings → setsig → Privacy & DPA Onboarding**.
- **Internationalization Ready:** Ships with `languages/setsig-woocommerce.pot` prepared for `en_US`, `tr_TR`, `de_DE`, and `ar`.

## Installation & Configuration

1. Upload the `setsig-woocommerce` directory to `/wp-content/plugins/` and activate the plugin in WordPress.
2. Navigate to **WooCommerce → Settings → setsig**.
3. Enter your **API Base URL**, **Secret Key (`sk_live_`)**, **Publishable Key (`pk_live_`)**, **Webhook Signing Secret**, and **Default Venue ID**.
4. Configure your **Product Tag / Category Filter** (default: `bilet,workshop,etkinlik`) and **Check-In Mode**.
5. Register the displayed **Webhook Endpoint URL** (`/wp-json/setsig/v1/webhook`) in your setsig Console.
6. Complete the 1-step **Privacy & DPA Onboarding** confirmation.
