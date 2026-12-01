<?php
/**
 * Summary per event: tickets sold, revenue and the share of each wallet, from the paid orders of the "Crypto tickets" method.
 *
 * @package Blokbay_Tickets
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce > Crypto tickets.
 */
final class Blokbay_Tickets_Report {
	const PAGE  = 'blokbay-crypto-tickets';
	const LIMIT = 2000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
	}

	/**
	 * Adds the page under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Crypto tickets', 'blokbay-crypto-tickets' ), __( 'Crypto tickets', 'blokbay-crypto-tickets' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Adds the parts of one stored plan to the summary.
	 *
	 * @param array  $sum      Summary (by reference): currency => event key => row.
	 * @param array  $stored   Stored plan of a paid order.
	 * @param string $currency Currency of the order.
	 * @param string $main     Main wallet.
	 */
	public static function add( array &$sum, array $stored, $currency, $main ) {
		$split = isset( $stored['mode'] ) && 'split' === $stored['mode'];
		foreach ( isset( $stored['events'] ) && is_array( $stored['events'] ) ? $stored['events'] : array() as $key => $e ) {
			if ( empty( $e['ticket'] ) ) {
				continue;
			}
			if ( ! isset( $sum[ $currency ][ $key ] ) ) {
				$sum[ $currency ][ $key ] = array(
					'name'   => (string) $e['name'],
					'qty'    => 0,
					'gross'  => 0,
					'orders' => 0,
					'parts'  => array(),
				);
			}
			$row           = &$sum[ $currency ][ $key ];
			$row['qty']   += (int) $e['qty'];
			$row['gross'] += (int) $e['gross'];
			++$row['orders'];
			foreach ( isset( $e['parts'] ) && is_array( $e['parts'] ) ? $e['parts'] : array() as $p ) {
				$is_main = '' === (string) $p['wallet'] || Blokbay_Tickets_Shares::same( $p['wallet'], $main );
				$wk      = $is_main ? '' : strtolower( (string) $p['wallet'] );
				if ( ! isset( $row['parts'][ $wk ] ) ) {
					$row['parts'][ $wk ] = array(
						'wallet' => $is_main ? '' : (string) $p['wallet'],
						'name'   => (string) $p['name'],
						'auto'   => 0,
						'manual' => 0,
					);
				}
				if ( $split || $is_main ) {
					$row['parts'][ $wk ]['auto'] += (int) $p['net'];
				} else {
					$row['parts'][ $wk ]['manual'] += (int) $p['net'];
				}
			}
			unset( $row );
		}
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter of a report, no data is changed.
		$days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 90;
		$days = in_array( $days, array( 30, 90, 365, 0 ), true ) ? $days : 90;
		$args = array(
			'limit'          => self::LIMIT,
			'payment_method' => 'blokbay_tickets',
			'status'         => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin report, at most 2000 orders.
				array(
					'key'     => Blokbay_Tickets_Gateway::META_PAID,
					'compare' => 'EXISTS',
				),
			),
		);
		if ( $days ) {
			$args['date_created'] = '>=' . gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		}
		$orders   = wc_get_orders( $args );
		$settings = get_option( 'woocommerce_blokbay_tickets_settings', array() );
		$main     = Blokbay_Tickets_Wallet::normalize( isset( $settings['main_wallet'] ) ? $settings['main_wallet'] : '' );
		$mname    = isset( $settings['main_name'] ) && '' !== $settings['main_name'] ? (string) $settings['main_name'] : __( 'Main wallet', 'blokbay-crypto-tickets' );
		$sum      = array();
		foreach ( $orders as $order ) {
			$stored = json_decode( (string) $order->get_meta( Blokbay_Tickets_Gateway::META_PLAN ), true );
			if ( is_array( $stored ) ) {
				self::add( $sum, $stored, strtoupper( $order->get_currency() ), $main );
			}
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Crypto tickets: revenue and shares per event', 'blokbay-crypto-tickets' ) . '</h1>';
		Blokbay_Tickets_Events::state_notice();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" /><label>' . esc_html__( 'Period', 'blokbay-crypto-tickets' ) . ' <select name="days">';
		foreach ( array(
			30  => __( 'Last 30 days', 'blokbay-crypto-tickets' ),
			90  => __( 'Last 90 days', 'blokbay-crypto-tickets' ),
			365 => __( 'Last 12 months', 'blokbay-crypto-tickets' ),
			0   => __( 'All', 'blokbay-crypto-tickets' ),
		) as $v => $label ) {
			echo '<option value="' . (int) $v . '"' . selected( $days, $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <button class="button">' . esc_html__( 'Show', 'blokbay-crypto-tickets' ) . '</button></form>';
		echo '<p>' . esc_html__( 'Paid orders of the "Crypto tickets" payment method. Shares are net of the 1% fee. "Paid on payment" went straight to the wallet when the buyer paid; "To pay yourself" was received in full by the wallet of your Blokbay account because the order could not be split.', 'blokbay-crypto-tickets' ) . '</p>';
		if ( count( $orders ) >= self::LIMIT ) {
			/* translators: %d: number of orders. */
			echo '<p><em>' . esc_html( sprintf( __( 'Only the latest %d orders are counted: choose a shorter period.', 'blokbay-crypto-tickets' ), self::LIMIT ) ) . '</em></p>';
		}
		if ( ! $sum ) {
			echo '<p>' . esc_html__( 'No paid ticket orders in this period yet.', 'blokbay-crypto-tickets' ) . '</p></div>';
			return;
		}
		foreach ( $sum as $currency => $events ) {
			$dec = Blokbay_Tickets_Gateway::decimals( $currency );
			echo '<h2>' . esc_html( $currency ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Event', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Tickets', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Orders', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Revenue', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Shares', 'blokbay-crypto-tickets' ) . '</th></tr></thead><tbody>';
			foreach ( $events as $e ) {
				echo '<tr><td><strong>' . esc_html( $e['name'] ) . '</strong></td><td>' . esc_html( number_format_i18n( $e['qty'] ) ) . '</td><td>' . esc_html( number_format_i18n( $e['orders'] ) ) . '</td><td>' . esc_html( Blokbay_Tickets_Shares::minor_str( $e['gross'], $dec ) . ' ' . $currency ) . '</td><td><ul style="margin:0">';
				foreach ( $e['parts'] as $p ) {
					$who = '' !== $p['wallet'] ? ( '' !== $p['name'] ? $p['name'] . ' ' : '' ) . '(' . substr( $p['wallet'], 0, 6 ) . '...' . substr( $p['wallet'], -4 ) . ')' : ( '' !== $p['name'] ? $p['name'] . ' (' . $mname . ')' : $mname );
					$txt = array();
					if ( $p['auto'] ) {
						/* translators: %s: amount with currency. */
						$txt[] = sprintf( __( '%s paid on payment', 'blokbay-crypto-tickets' ), Blokbay_Tickets_Shares::minor_str( $p['auto'], $dec ) . ' ' . $currency );
					}
					if ( $p['manual'] ) {
						/* translators: %s: amount with currency. */
						$txt[] = sprintf( __( '%s to pay yourself', 'blokbay-crypto-tickets' ), Blokbay_Tickets_Shares::minor_str( $p['manual'], $dec ) . ' ' . $currency );
					}
					echo '<li><strong>' . esc_html( $who ) . '</strong>: ' . esc_html( implode( ', ', $txt ) ) . '</li>';
				}
				echo '</ul></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
