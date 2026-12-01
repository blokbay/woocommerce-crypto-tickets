<?php
/**
 * Events and their revenue shares: finds the event of a ticket sold as a WooCommerce product (Event Tickets Plus, FooEvents, Tickera
 * bridge, Event Tickets Manager for WooCommerce, Event Tickets with Ticket Scanner, or any product) and lets the organizer set the
 * shares on the ticket product or on the event.
 *
 * @package Blokbay_Tickets
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Events, share settings and their admin screens.
 */
final class Blokbay_Tickets_Events {
	const META        = '_blokbay_tickets_split';
	const NONCE       = 'blokbay_tickets_split_nonce';
	const NONCE_ACT   = 'blokbay_tickets_save_split';
	const ERR_TRANS   = 'blokbay_tickets_split_errors_';
	const EVENT_TYPES = array( 'tribe_events', 'tc_events' );

	/**
	 * Hooks of the admin screens.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'product_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'product_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'event_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_event' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'errors_notice' ) );
	}

	/**
	 * Event of a product: the event post linked by a ticketing plugin, otherwise the product itself (the parent for a variation).
	 *
	 * @param WC_Product $product Product.
	 * @return int Post id of the event.
	 */
	public static function event_id( $product ) {
		$pid = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
		$eid = 0;
		foreach ( array( '_tribe_wooticket_for_event', '_event_name' ) as $key ) { // Event Tickets Plus, Tickera bridge for WooCommerce.
			$v = (int) get_post_meta( $pid, $key, true );
			if ( $v > 0 && get_post( $v ) ) {
				$eid = $v;
				break;
			}
		}
		/**
		 * Filters the event post of a ticket product (0 = the product itself is the event).
		 *
		 * @param int        $eid     Event post id.
		 * @param WC_Product $product Product.
		 */
		$eid = (int) apply_filters( 'blokbay_tickets_event_for_product', $eid, $product );
		return $eid > 0 ? $eid : $pid;
	}

	/**
	 * True when the product is a ticket of one of the supported ticketing plugins or has its own shares.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function is_ticket( $product ) {
		$pid    = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
		$parent = $product->get_parent_id() ? wc_get_product( $pid ) : $product;
		$ticket = get_post_meta( $pid, '_tribe_wooticket_for_event', true )
			|| 'Event' === get_post_meta( $pid, 'WooCommerceEventsEvent', true )
			|| 'yes' === get_post_meta( $pid, '_tc_is_ticket', true )
			|| 'yes' === get_post_meta( $pid, 'saso_eventtickets_is_ticket', true )
			|| ( $parent && 'event_ticket_manager' === $parent->get_type() )
			|| is_array( get_post_meta( $pid, self::META, true ) )
			|| is_array( get_post_meta( self::event_id( $product ), self::META, true ) );
		/**
		 * Filters whether a product is counted as an event ticket in the summary.
		 *
		 * @param bool       $ticket  True for a ticket.
		 * @param WC_Product $product Product.
		 */
		return (bool) apply_filters( 'blokbay_tickets_is_ticket', $ticket, $product );
	}

	/**
	 * Shares of a product: its own, otherwise those of its event.
	 *
	 * @param WC_Product $product Product.
	 * @return array|null
	 */
	public static function config_for( $product ) {
		$pid = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
		$cfg = get_post_meta( $pid, self::META, true );
		if ( ! is_array( $cfg ) ) {
			$eid = self::event_id( $product );
			$cfg = $eid !== $pid ? get_post_meta( $eid, self::META, true ) : null;
		}
		$cfg = is_array( $cfg ) ? $cfg : null;
		/**
		 * Filters the shares used for a ticket product.
		 *
		 * @param array|null $cfg     Shares (organizer_name, organizer_wallet, partners) or null.
		 * @param WC_Product $product Product.
		 */
		return apply_filters( 'blokbay_tickets_config', $cfg, $product );
	}

	/**
	 * Adds the "Crypto ticket split" tab to the product data box.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function product_tab( $tabs ) {
		$tabs['blokbay_tickets'] = array(
			'label'    => __( 'Crypto ticket split', 'blokbay-crypto-tickets' ),
			'target'   => 'blokbay_tickets_data',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Content of the product tab.
	 */
	public static function product_panel() {
		global $post;
		$pid = $post ? (int) $post->ID : 0;
		echo '<div id="blokbay_tickets_data" class="panel woocommerce_options_panel hidden"><div class="options_group" style="padding:0 12px 12px">';
		$product = $pid ? wc_get_product( $pid ) : null;
		$eid     = $product ? self::event_id( $product ) : 0;
		if ( $product && $eid !== $pid && is_array( get_post_meta( $eid, self::META, true ) ) && ! is_array( get_post_meta( $pid, self::META, true ) ) ) {
			/* translators: %s: event title. */
			echo '<p>' . esc_html( sprintf( __( 'This ticket uses the shares of the event "%s". Fill in the fields below only to give this ticket different shares.', 'blokbay-crypto-tickets' ), get_the_title( $eid ) ) ) . '</p>';
		}
		self::fields( get_post_meta( $pid, self::META, true ) );
		echo '</div></div>';
	}

	/**
	 * Adds the share box to the event screens of The Events Calendar and Tickera.
	 *
	 * @param string $post_type Post type.
	 */
	public static function event_box( $post_type ) {
		if ( in_array( $post_type, self::event_types(), true ) ) {
			add_meta_box( 'blokbay-tickets-split', __( 'Crypto ticket split', 'blokbay-crypto-tickets' ), array( __CLASS__, 'event_box_html' ), $post_type, 'normal', 'default' );
		}
	}

	/**
	 * Post types of events that get the share box.
	 *
	 * @return string[]
	 */
	public static function event_types() {
		/**
		 * Filters the post types of events that get the share box.
		 *
		 * @param string[] $types Post types.
		 */
		return (array) apply_filters( 'blokbay_tickets_event_post_types', self::EVENT_TYPES );
	}

	/**
	 * Content of the event box.
	 *
	 * @param WP_Post $post Event.
	 */
	public static function event_box_html( $post ) {
		echo '<p>' . esc_html__( 'These shares apply to every ticket of this event sold with WooCommerce, unless a ticket has its own shares.', 'blokbay-crypto-tickets' ) . '</p>';
		self::fields( get_post_meta( $post->ID, self::META, true ) );
	}

	/**
	 * Share fields (organizer and up to 6 partners) with the nonce.
	 *
	 * @param mixed $cfg Saved shares.
	 */
	private static function fields( $cfg ) {
		$cfg      = is_array( $cfg ) ? $cfg : array();
		$partners = isset( $cfg['partners'] ) && is_array( $cfg['partners'] ) ? array_values( $cfg['partners'] ) : array();
		$sum      = 0;
		foreach ( $partners as $p ) {
			$sum += (int) $p['bps'];
		}
		wp_nonce_field( self::NONCE_ACT, self::NONCE );
		self::state_notice();
		echo '<p>' . esc_html__( 'Each ticket sold is split at the moment of payment: every wallet receives its share straight away, minus the same 1% Blokbay fee. The organizer receives what the partners leave. Leave everything empty to receive the whole price in the main wallet.', 'blokbay-crypto-tickets' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>' . esc_html__( 'Recipient', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Name', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Wallet (EVM, 0x...)', 'blokbay-crypto-tickets' ) . '</th><th>' . esc_html__( 'Share (%)', 'blokbay-crypto-tickets' ) . '</th></tr></thead><tbody>';
		echo '<tr><td><strong>' . esc_html__( 'Organizer', 'blokbay-crypto-tickets' ) . '</strong></td>';
		echo '<td><input type="text" name="blokbay_tickets[organizer_name]" maxlength="80" style="width:100%" value="' . esc_attr( isset( $cfg['organizer_name'] ) ? $cfg['organizer_name'] : '' ) . '" /></td>';
		echo '<td><input type="text" name="blokbay_tickets[organizer_wallet]" style="width:100%;font-family:monospace" placeholder="' . esc_attr__( 'Empty = main wallet of the store', 'blokbay-crypto-tickets' ) . '" value="' . esc_attr( isset( $cfg['organizer_wallet'] ) ? $cfg['organizer_wallet'] : '' ) . '" /></td>';
		/* translators: %s: percentage left to the organizer. */
		echo '<td>' . esc_html( sprintf( __( '%s%% (the rest)', 'blokbay-crypto-tickets' ), Blokbay_Tickets_Shares::pct( max( 0, 10000 - $sum ) ) ) ) . '</td></tr>';
		for ( $i = 0; $i < Blokbay_Tickets_Shares::MAX_PARTNERS; $i++ ) {
			$p = isset( $partners[ $i ] ) ? $partners[ $i ] : array();
			/* translators: %d: partner number (1 to 6). */
			echo '<tr><td>' . esc_html( sprintf( __( 'Partner %d (venue, co-organizer, artist...)', 'blokbay-crypto-tickets' ), $i + 1 ) ) . '</td>';
			echo '<td><input type="text" name="blokbay_tickets[partners][' . (int) $i . '][name]" maxlength="80" style="width:100%" value="' . esc_attr( isset( $p['name'] ) ? $p['name'] : '' ) . '" /></td>';
			echo '<td><input type="text" name="blokbay_tickets[partners][' . (int) $i . '][wallet]" style="width:100%;font-family:monospace" placeholder="0x..." value="' . esc_attr( isset( $p['wallet'] ) ? $p['wallet'] : '' ) . '" /></td>';
			echo '<td><input type="text" name="blokbay_tickets[partners][' . (int) $i . '][share]" style="width:6em" inputmode="decimal" placeholder="%" value="' . esc_attr( isset( $p['bps'] ) ? Blokbay_Tickets_Shares::pct( $p['bps'] ) : '' ) . '" /></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Up to 7 wallets per payment, the organizer included. Use USDC/USDT wallets on EVM networks (Ethereum, Polygon, BNB Chain, Base, Arbitrum): the same address receives on every network. Shares are percentages of the ticket price with at most 2 decimals; together they cannot exceed 100%.', 'blokbay-crypto-tickets' ) . '</p>';
	}

	/**
	 * Clear message when the split is not active on the Blokbay account.
	 */
	public static function state_notice() {
		if ( get_option( Blokbay_Tickets_Gateway::STATE_OPTION ) === 'off' ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Automatic split is not active on your Blokbay account yet: orders are paid in full to the wallet of your Blokbay account and each order lists the parts you have to pay yourself. You can set the shares now; they are used as soon as the split is active.', 'blokbay-crypto-tickets' ) . '</p></div>';
		}
	}

	/**
	 * Posted share fields, unslashed and sanitized as text (the nonce is checked by the caller).
	 *
	 * @return array|null Null when the fields were not in the form.
	 */
	private static function posted() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked by save_product() and save_event() before this call.
		if ( ! isset( $_POST['blokbay_tickets'] ) || ! is_array( $_POST['blokbay_tickets'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized just below, field by field.
		$in  = wp_unslash( $_POST['blokbay_tickets'] );
		$out = array(
			'organizer_name'   => isset( $in['organizer_name'] ) ? sanitize_text_field( (string) $in['organizer_name'] ) : '',
			'organizer_wallet' => isset( $in['organizer_wallet'] ) ? sanitize_text_field( (string) $in['organizer_wallet'] ) : '',
			'partners'         => array(),
		);
		if ( isset( $in['partners'] ) && is_array( $in['partners'] ) ) {
			foreach ( array_slice( array_values( $in['partners'] ), 0, Blokbay_Tickets_Shares::MAX_PARTNERS + 1 ) as $p ) {
				if ( ! is_array( $p ) ) {
					continue;
				}
				$out['partners'][] = array(
					'name'   => isset( $p['name'] ) ? sanitize_text_field( (string) $p['name'] ) : '',
					'wallet' => isset( $p['wallet'] ) ? sanitize_text_field( (string) $p['wallet'] ) : '',
					'share'  => isset( $p['share'] ) ? sanitize_text_field( (string) $p['share'] ) : '',
				);
			}
		}
		return $out;
	}

	/**
	 * True when the posted nonce of the share fields is valid.
	 *
	 * @return bool
	 */
	private static function nonce_ok() {
		return isset( $_POST[ self::NONCE ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE_ACT );
	}

	/**
	 * Saves the shares of a product.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product( $product ) {
		if ( ! self::nonce_ok() || ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		self::store( (int) $product->get_id(), self::posted() );
	}

	/**
	 * Saves the shares of an event.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 */
	public static function save_event( $post_id, $post ) {
		if ( ! $post || ! in_array( $post->post_type, self::event_types(), true ) || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! self::nonce_ok() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		self::store( (int) $post_id, self::posted() );
	}

	/**
	 * Validates and stores shares; invalid shares keep the previous ones and show the errors.
	 *
	 * @param int        $post_id Post id.
	 * @param array|null $raw     Posted fields.
	 */
	private static function store( $post_id, $raw ) {
		if ( null === $raw ) {
			return;
		}
		$res = Blokbay_Tickets_Shares::normalize( $raw );
		if ( $res['errors'] ) {
			set_transient( self::ERR_TRANS . get_current_user_id(), $res['errors'], 120 );
			return;
		}
		$cfg = $res['config'];
		if ( '' === $cfg['organizer_name'] && '' === $cfg['organizer_wallet'] && empty( $cfg['partners'] ) ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, $cfg );
	}

	/**
	 * Text of a share error.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function error_text( $code ) {
		switch ( $code ) {
			case 'wallet_empty':
				return __( 'the wallet is missing.', 'blokbay-crypto-tickets' );
			case 'wallet_checksum':
				return __( 'the wallet has a typing error (wrong checksum): copy it again from the wallet app.', 'blokbay-crypto-tickets' );
			case 'wallet_zero':
			case 'wallet_format':
				return __( 'this is not an EVM wallet address (0x followed by 40 characters).', 'blokbay-crypto-tickets' );
			case 'duplicate':
				return __( 'the same wallet appears twice.', 'blokbay-crypto-tickets' );
			case 'share':
				return __( 'the share must be a percentage above 0 and below 100, with at most 2 decimals.', 'blokbay-crypto-tickets' );
			case 'sum':
				return __( 'the shares of the partners add up to more than 100%.', 'blokbay-crypto-tickets' );
			case 'too_many':
				return __( 'at most 6 partners besides the organizer.', 'blokbay-crypto-tickets' );
		}
		return __( 'value not valid.', 'blokbay-crypto-tickets' );
	}

	/**
	 * Errors of the last save, shown once.
	 */
	public static function errors_notice() {
		$key    = self::ERR_TRANS . get_current_user_id();
		$errors = get_transient( $key );
		if ( ! is_array( $errors ) || ! $errors ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Crypto ticket split: the shares were not saved.', 'blokbay-crypto-tickets' ) . '</strong></p><ul>';
		foreach ( $errors as $e ) {
			/* translators: %d: partner number. */
			$who = 0 === (int) $e['row'] ? __( 'Organizer', 'blokbay-crypto-tickets' ) : sprintf( __( 'Partner %d', 'blokbay-crypto-tickets' ), (int) $e['row'] );
			if ( 'sum' === $e['code'] ) {
				$who = __( 'Shares', 'blokbay-crypto-tickets' );
			}
			echo '<li>' . esc_html( $who . ': ' . self::error_text( (string) $e['code'] ) ) . '</li>';
		}
		echo '</ul></div>';
	}
}
