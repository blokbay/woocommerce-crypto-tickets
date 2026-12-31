<?php
/**
 * Plugin Name:          Blokbay Crypto Tickets – Decentralized USDT & USDC Payments
 * Plugin URI:           https://blokbay.com
 * Description:          Decentralized Crypto Payment Gateway. Sell event tickets with crypto (USDT, USDC) and split the revenue between the organizer, the venue and other partners at the moment of payment, straight to their wallets. Works with ticket products of Event Tickets Plus, FooEvents, Tickera, Event Tickets Manager for WooCommerce and any WooCommerce product. 1% per payment, no monthly fee.
 * Version:              1.2.0
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Blokbay
 * Author URI:           https://blokbay.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          blokbay-crypto-tickets
 * Domain Path:          /languages
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 *
 * @package Blokbay_Tickets
 */

defined( 'ABSPATH' ) || exit;

define( 'BLOKBAY_TICKETS_VERSION', '1.2.0' );
define( 'BLOKBAY_TICKETS_FILE', __FILE__ );

/**
 * Declares compatibility with High-Performance Order Storage and with the Cart and Checkout blocks.
 */
function blokbay_tickets_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'blokbay_tickets_declare_compatibility' );

/**
 * Loads the classes once WooCommerce is available.
 */
function blokbay_tickets_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-blokbay-tickets-api.php';
	require_once __DIR__ . '/includes/class-blokbay-tickets-wallet.php';
	require_once __DIR__ . '/includes/class-blokbay-tickets-shares.php';
	require_once __DIR__ . '/includes/class-blokbay-tickets-events.php';
	require_once __DIR__ . '/includes/class-blokbay-tickets-connect.php';
	require_once __DIR__ . '/includes/class-blokbay-tickets-gateway.php';
	Blokbay_Tickets_Connect::init(
		array(
			'capability'   => 'manage_woocommerce',
			'settings_url' => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=blokbay_tickets' ),
			'webhook_url'  => Blokbay_Tickets_Gateway::webhook_url(),
			'get'          => static function () {
				return Blokbay_Tickets_Connect::wc_get( 'woocommerce_blokbay_tickets_settings' );
			},
			'save'         => static function ( array $keys ) {
				Blokbay_Tickets_Connect::wc_save( 'woocommerce_blokbay_tickets_settings', $keys );
			},
		)
	);
	add_filter( 'woocommerce_payment_gateways', 'blokbay_tickets_add_gateway' );
	require_once __DIR__ . '/includes/class-blokbay-tickets-chat.php';
	Blokbay_Tickets_Chat::init( __FILE__, BLOKBAY_TICKETS_VERSION );
	if ( is_admin() ) {
		add_action( 'woocommerce_settings_checkout', 'blokbay_tickets_chat_row', 20 );
		require_once __DIR__ . '/includes/class-blokbay-tickets-report.php';
		Blokbay_Tickets_Events::init();
		Blokbay_Tickets_Report::init();
		add_action( 'add_meta_boxes', 'blokbay_tickets_order_box', 10, 2 );
	}
}
add_action( 'plugins_loaded', 'blokbay_tickets_init' );

/**
 * One line under the settings of the plugin, with the link to the settings of the optional chat button.
 */
function blokbay_tickets_chat_row() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the current screen.
	$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
	if ( 'blokbay_tickets' !== $section || ! current_user_can( Blokbay_Tickets_Chat::CAPABILITY ) ) {
		return;
	}
	echo '<p id="blokbay-chat-row"><strong>' . esc_html__( 'Chat button', 'blokbay-crypto-tickets' ) . ':</strong> ' . esc_html__( 'Give your customers a private way to write to you. It is optional and off until you turn it on.', 'blokbay-crypto-tickets' ) . ' <a href="' . esc_url( Blokbay_Tickets_Chat::settings_url() ) . '">' . esc_html__( 'Set up the chat button', 'blokbay-crypto-tickets' ) . '</a></p>';
}

/**
 * Adds the gateway to the WooCommerce list.
 *
 * @param array $methods Gateway class names.
 * @return array
 */
function blokbay_tickets_add_gateway( $methods ) {
	$methods[] = 'Blokbay_Tickets_Gateway';
	return $methods;
}

/**
 * Registers the payment method for the checkout block.
 */
function blokbay_tickets_blocks_init() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-blokbay-tickets-blocks.php';
	add_action( 'woocommerce_blocks_payment_method_type_registration', 'blokbay_tickets_register_block_method' );
}
add_action( 'woocommerce_blocks_loaded', 'blokbay_tickets_blocks_init' );

/**
 * Registers the block integration.
 *
 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry Payment method registry.
 */
function blokbay_tickets_register_block_method( $registry ) {
	$registry->register( new Blokbay_Tickets_Blocks() );
}

/**
 * Order screen (classic and HPOS): box with the shares of the order.
 *
 * @param string           $screen Screen id.
 * @param WP_Post|WC_Order $object Post or order.
 */
function blokbay_tickets_order_box( $screen, $object = null ) {
	$order = $object instanceof WC_Order ? $object : ( $object instanceof WP_Post ? wc_get_order( $object->ID ) : null );
	if ( ! $order || $order->get_payment_method() !== 'blokbay_tickets' || '' === (string) $order->get_meta( Blokbay_Tickets_Gateway::META_PLAN ) ) {
		return;
	}
	$hpos_screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	add_meta_box( 'blokbay-tickets-parts', __( 'Crypto ticket split', 'blokbay-crypto-tickets' ), 'blokbay_tickets_order_box_html', $hpos_screen, 'side', 'default' );
}

/**
 * Content of the order box.
 *
 * @param WP_Post|WC_Order $object Post or order.
 */
function blokbay_tickets_order_box_html( $object ) {
	$order  = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
	$stored = $order ? json_decode( (string) $order->get_meta( Blokbay_Tickets_Gateway::META_PLAN ), true ) : null;
	if ( ! is_array( $stored ) ) {
		return;
	}
	echo '<p><code>' . esc_html( (string) $order->get_meta( Blokbay_Tickets_Gateway::META_ID ) ) . '</code></p>';
	if ( 'split' === $stored['mode'] ) {
		echo '<p>' . esc_html__( 'Split at the moment of payment:', 'blokbay-crypto-tickets' ) . '</p>';
	} elseif ( ! empty( $stored['recipients'] ) ) {
		/* translators: %s: reason. */
		echo '<p style="color:#996800">' . esc_html( sprintf( __( 'Not split automatically (%s): the payment went in full to the wallet of your Blokbay account. Pay these parts yourself:', 'blokbay-crypto-tickets' ), Blokbay_Tickets_Gateway::reason_text( (string) $stored['reason'] ) ) ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'Paid in full to the wallet of your Blokbay account (no partners for these tickets).', 'blokbay-crypto-tickets' ) . '</p>';
		return;
	}
	echo '<ul>';
	foreach ( $stored['recipients'] as $r ) {
		$amount = ! empty( $r['rest'] ) ? __( 'the rest, minus the 1% fee', 'blokbay-crypto-tickets' ) : $r['amount'] . ' ' . $order->get_currency();
		echo '<li><strong>' . esc_html( '' !== (string) $r['name'] ? $r['name'] : __( 'Recipient', 'blokbay-crypto-tickets' ) ) . '</strong><br /><code style="font-size:11px">' . esc_html( $r['wallet'] ) . '</code><br />' . esc_html( $amount ) . '</li>';
	}
	echo '</ul>';
}

/**
 * Adds "Settings" and "Summary" links on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function blokbay_tickets_action_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=blokbay_tickets' ) ) . '">' . esc_html__( 'Settings', 'blokbay-crypto-tickets' ) . '</a>',
		'<a href="' . esc_url( admin_url( 'admin.php?page=blokbay-crypto-tickets' ) ) . '">' . esc_html__( 'Summary', 'blokbay-crypto-tickets' ) . '</a>'
	);
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'blokbay_tickets_action_links' );
