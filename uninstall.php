<?php
/**
 * Removes the plugin settings and the shares saved on products and events when the plugin is deleted. Orders and their notes stay
 * untouched.
 *
 * @package Blokbay_Tickets
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans one site.
 */
function blokbay_tickets_uninstall_site() {
	delete_option( 'woocommerce_blokbay_tickets_settings' );
	delete_option( 'blokbay_tickets_split_state' );
	delete_transient( 'blokbay_tickets_split_off' );
	delete_option( 'blokbay_tickets_connected' );
	delete_option( 'blokbay_tickets_webhook_ok' );
	delete_option( 'blokbay_tickets_coins' );
	delete_transient( 'blokbay_tickets_connect_status' );
	delete_transient( 'blokbay_tickets_account' );
	delete_post_meta_by_key( '_blokbay_tickets_split' );
}

if ( is_multisite() ) {
	$blokbay_tickets_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $blokbay_tickets_site_ids as $blokbay_tickets_site_id ) {
		switch_to_blog( (int) $blokbay_tickets_site_id );
		blokbay_tickets_uninstall_site();
		restore_current_blog();
	}
} else {
	blokbay_tickets_uninstall_site();
}

require_once __DIR__ . '/includes/class-blokbay-tickets-chat.php';
Blokbay_Tickets_Chat::uninstall( WP_UNINSTALL_PLUGIN );
