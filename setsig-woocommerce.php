<?php
/**
 * Plugin Name: setsig Physical Presence for WooCommerce
 * Description: Cryptographic Proof-of-Physical-Presence check-in, dynamic TOTP verification, geofence enforcement, and Cryptographic Visual Evidence Chain for WooCommerce orders.
 * Version: 1.0.0
 * Author: setsig
 * Text Domain: setsig-physical-presence-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * WC tested up to: 9.6
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Setsig\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SETSIG_WC_VERSION', '1.0.0' );
define( 'SETSIG_WC_PLUGIN_FILE', __FILE__ );
define( 'SETSIG_WC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SETSIG_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SETSIG_WC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SETSIG_WC_CLIENT_HEADER', 'woocommerce/' . SETSIG_WC_VERSION );

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

/**
 * Main plugin bootstrapper.
 */
final class Setsig_WooCommerce_Plugin {

	/**
	 * Singleton instance.
	 */
	private static ?self $instance = null;

	/**
	 * API client instance.
	 */
	private ?Setsig_WC_API $api = null;

	/**
	 * Retrieve singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'init_plugin' ), 20 );
		add_filter( 'plugin_action_links_' . SETSIG_WC_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Load plugin translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'setsig-physical-presence-for-woocommerce',
			false,
			dirname( SETSIG_WC_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Initialize plugin modules once WooCommerce is available.
	 */
	public function init_plugin(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'render_missing_woocommerce_notice' ) );
			return;
		}

		$this->load_includes();

		$this->api = new Setsig_WC_API();

		new Setsig_WC_Order_Handler( $this->api );
		new Setsig_WC_Webhook( $this->api );
		new Setsig_WC_Metabox( $this->api );
		new Setsig_WC_Shortcodes( $this->api );

		add_filter( 'woocommerce_get_settings_pages', array( $this, 'register_settings_page' ) );
	}

	/**
	 * Require plugin class files.
	 */
	private function load_includes(): void {
		require_once SETSIG_WC_PLUGIN_DIR . 'includes/class-setsig-api.php';
		require_once SETSIG_WC_PLUGIN_DIR . 'includes/class-setsig-order-handler.php';
		require_once SETSIG_WC_PLUGIN_DIR . 'includes/class-setsig-webhook.php';
		require_once SETSIG_WC_PLUGIN_DIR . 'includes/class-setsig-metabox.php';
		require_once SETSIG_WC_PLUGIN_DIR . 'includes/class-setsig-shortcodes.php';
	}

	/**
	 * Register WooCommerce Settings tab.
	 *
	 * @param array<int, WC_Settings_Page> $settings Existing settings pages.
	 * @return array<int, WC_Settings_Page>
	 */
	public function register_settings_page( array $settings ): array {
		require_once SETSIG_WC_PLUGIN_DIR . 'includes/class-setsig-settings.php';
		$settings[] = new Setsig_WC_Settings( $this->get_api() );
		return $settings;
	}

	/**
	 * Get shared API client.
	 */
	public function get_api(): Setsig_WC_API {
		if ( null === $this->api ) {
			$this->api = new Setsig_WC_API();
		}
		return $this->api;
	}

	/**
	 * Add quick link to WooCommerce -> Settings -> setsig on Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public function plugin_action_links( array $links ): array {
		$settings_url = admin_url( 'admin.php?page=wc-settings&tab=setsig' );
		$custom_link  = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'setsig-physical-presence-for-woocommerce' )
		);
		array_unshift( $links, $custom_link );
		return $links;
	}

	/**
	 * Admin notice when WooCommerce is inactive.
	 */
	public function render_missing_woocommerce_notice(): void {
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'setsig Physical Presence for WooCommerce requires WooCommerce 8.0 or newer to be installed and active.', 'setsig-physical-presence-for-woocommerce' )
		);
	}
}

Setsig_WooCommerce_Plugin::instance();
