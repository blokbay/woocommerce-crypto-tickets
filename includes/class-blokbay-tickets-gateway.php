<?php
/**
 * WooCommerce payment method "Crypto tickets (Blokbay)": works out the parts of the organizer, the venue and the other partners of
 * each event in the order, creates a Blokbay payment that pays every part to its wallet in the same transaction, sends the buyer to
 * the hosted payment page and marks the order paid when the signed webhook payment.paid arrives (or when the buyer returns and the
 * API says paid). Orders without partners, or when the split is not active on the account, are normal payments to the wallet of the
 * Blokbay account.
 *
 * @package Blokbay_Tickets
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment gateway "blokbay_tickets".
 */
class Blokbay_Tickets_Gateway extends WC_Payment_Gateway {
	const META_ID      = '_blokbay_tickets_payment_id';
	const META_PLAN    = '_blokbay_tickets_plan';
	const META_PAID    = '_blokbay_tickets_paid_at';
	const STATE_OPTION = 'blokbay_tickets_split_state';
	const OFF_TRANS    = 'blokbay_tickets_split_off';

	/**
	 * Sets up the gateway, its settings and its hooks.
	 */
	public function __construct() {
		$this->id                 = 'blokbay_tickets';
		$this->method_title       = __( 'Crypto tickets (Blokbay)', 'blokbay-crypto-tickets' );
		$this->method_description = __( 'Sell event tickets for crypto (USDT, USDC). At the moment of payment a public contract pays each share straight to the wallets of the organizer, the venue and the other partners. 1% per payment, no fixed costs, Blokbay never holds the money.', 'blokbay-crypto-tickets' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->icon               = plugins_url( 'assets/images/crypto.svg', BLOKBAY_TICKETS_FILE );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title', __( 'Pay with crypto (USDT, USDC)', 'blokbay-crypto-tickets' ) );
		$this->description = $this->get_option( 'description', __( 'Pay from your wallet or an exchange.', 'blokbay-crypto-tickets' ) );
		$this->enabled     = $this->get_option( 'enabled', 'no' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_blokbay_tickets', array( $this, 'webhook' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_check' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'refund_note' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'        => array(
				'title'   => __( 'Enable', 'blokbay-crypto-tickets' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable crypto ticket payments with Blokbay', 'blokbay-crypto-tickets' ),
				'default' => 'no',
			),
			'title'          => array(
				'title'   => __( 'Title', 'blokbay-crypto-tickets' ),
				'type'    => 'text',
				'default' => __( 'Pay with crypto (USDT, USDC)', 'blokbay-crypto-tickets' ),
			),
			'description'    => array(
				'title'   => __( 'Description', 'blokbay-crypto-tickets' ),
				'type'    => 'textarea',
				'default' => __( 'Pay from your wallet or an exchange.', 'blokbay-crypto-tickets' ),
			),
			'secret_key'     => array(
				'title'       => __( 'Secret key', 'blokbay-crypto-tickets' ),
				'type'        => 'password',
				'description' => __( 'sk_live_... from your Blokbay account, Payments on your site.', 'blokbay-crypto-tickets' ),
			),
			'public_key'     => array(
				'title'       => __( 'Public key', 'blokbay-crypto-tickets' ),
				'type'        => 'text',
				'description' => __( 'pk_live_... (checked on every webhook).', 'blokbay-crypto-tickets' ),
			),
			'webhook_secret' => array(
				'title'       => __( 'Webhook signing secret', 'blokbay-crypto-tickets' ),
				'type'        => 'password',
				/* translators: %s: webhook address of this site, to paste in the Blokbay dashboard. */
				'description' => sprintf( __( 'whsec_... In Blokbay set the webhook URL to: %s', 'blokbay-crypto-tickets' ), '<code>' . esc_html( self::webhook_url() ) . '</code>' ),
			),
			'base_url'       => array(
				'title'       => __( 'API address', 'blokbay-crypto-tickets' ),
				'type'        => 'text',
				'default'     => Blokbay_Tickets_API::DEFAULT_BASE,
				'description' => __( 'Leave as it is.', 'blokbay-crypto-tickets' ),
			),
			'split_title'    => array(
				'title'       => __( 'Revenue split', 'blokbay-crypto-tickets' ),
				'type'        => 'title',
				'description' => __( 'Set the shares of each event in the "Crypto ticket split" tab of the ticket product, or in the box of the event (The Events Calendar, Tickera).', 'blokbay-crypto-tickets' ),
			),
			'main_wallet'    => array(
				'title'       => __( 'Main wallet', 'blokbay-crypto-tickets' ),
				'type'        => 'text',
				'placeholder' => '0x...',
				'css'         => 'width:28em;font-family:monospace',
				'description' => __( 'Your EVM wallet (0x...), best the same one set in your Blokbay account. It receives the organizer share when an event has no organizer wallet, plus shipping, fees and products without shares.', 'blokbay-crypto-tickets' ),
			),
			'main_name'      => array(
				'title'   => __( 'Name of the main wallet', 'blokbay-crypto-tickets' ),
				'type'    => 'text',
				'default' => '',
			),
			'fallback'       => array(
				'title'       => __( 'When an order cannot be split automatically', 'blokbay-crypto-tickets' ),
				'type'        => 'select',
				'default'     => 'single',
				'options'     => array(
					'single' => __( 'Take the payment in full to the wallet of my Blokbay account and list the parts to pay in the order', 'blokbay-crypto-tickets' ),
					'refuse' => __( 'Do not offer this payment method for that order', 'blokbay-crypto-tickets' ),
				),
				'description' => __( 'For example: split not active on the account yet, an order below 10 USD, a share below 1 USD, or more than 7 wallets in one cart.', 'blokbay-crypto-tickets' ),
			),
		);
	}

	/**
	 * Adds an error to the settings page.
	 *
	 * @param string $message Message.
	 */
	private function settings_error( $message ) {
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			WC_Admin_Settings::add_error( $message );
		} else {
			$this->add_error( $message );
		}
	}

	/**
	 * Main wallet: kept only when valid (stored in EIP-55 form); a wrong address keeps the previous value and shows an error.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_main_wallet_field( $key, $value ) {
		$value = is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '';
		if ( '' === trim( $value ) ) {
			return '';
		}
		$w = Blokbay_Tickets_Wallet::normalize( $value );
		if ( '' === $w ) {
			$this->settings_error( __( 'Main wallet', 'blokbay-crypto-tickets' ) . ': ' . Blokbay_Tickets_Events::error_text( 'wallet_' . Blokbay_Tickets_Wallet::problem( $value ) ) );
			return (string) $this->get_option( $key );
		}
		return $w;
	}

	/**
	 * Name of the main wallet.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_main_name_field( $key, $value ) {
		return Blokbay_Tickets_Shares::clean_name( is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '' );
	}

	/**
	 * Secret key: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_secret_key_field( $key, $value ) {
		return Blokbay_Tickets_API::clean_key( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * Public key.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_public_key_field( $key, $value ) {
		return Blokbay_Tickets_API::clean_key( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * Webhook signing secret.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_webhook_secret_field( $key, $value ) {
		return Blokbay_Tickets_API::clean_key( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * API address on https (http only for a local test server).
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_base_url_field( $key, $value ) {
		return Blokbay_Tickets_API::clean_base_url( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * Fallback choice.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_fallback_field( $key, $value ) {
		return 'refuse' === $value ? 'refuse' : 'single';
	}

	/**
	 * Saves the settings and checks the split again at the next order.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();
		delete_transient( self::OFF_TRANS );
		delete_option( self::STATE_OPTION ); // Checked again at the next split order.
		return $saved;
	}

	/**
	 * Webhook address of this site.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return add_query_arg( 'wc-api', 'blokbay_tickets', home_url( '/' ) );
	}

	/**
	 * API client with the saved secret key.
	 *
	 * @return Blokbay_Tickets_API
	 */
	public function api() {
		return new Blokbay_Tickets_API( $this->get_option( 'secret_key' ), (string) $this->get_option( 'base_url', Blokbay_Tickets_API::DEFAULT_BASE ) );
	}

	/**
	 * Main wallet in EIP-55 form, or ''.
	 *
	 * @return string
	 */
	private function main_wallet() {
		return Blokbay_Tickets_Wallet::normalize( $this->get_option( 'main_wallet' ) );
	}

	/**
	 * Lines of the cart for the planner.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return array
	 */
	public static function cart_lines( $cart ) {
		$lines = array();
		$dec   = self::decimals( get_woocommerce_currency() );
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['data'] ) || ! is_object( $item['data'] ) ) {
				continue;
			}
			$gross   = (float) ( isset( $item['line_total'] ) ? $item['line_total'] : 0 ) + (float) ( isset( $item['line_tax'] ) ? $item['line_tax'] : 0 );
			$lines[] = self::line( $item['data'], isset( $item['quantity'] ) ? (int) $item['quantity'] : 1, Blokbay_Tickets_Shares::to_minor( $gross, $dec ) );
		}
		return $lines;
	}

	/**
	 * Lines of an order for the planner.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_lines( $order ) {
		$lines = array();
		$dec   = self::decimals( $order->get_currency() );
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}
			$lines[] = self::line( $product, (int) $item->get_quantity(), Blokbay_Tickets_Shares::to_minor( (float) $item->get_total() + (float) $item->get_total_tax(), $dec ) );
		}
		return $lines;
	}

	/**
	 * One line: event, quantity, amount with tax and shares.
	 *
	 * @param WC_Product $product Product.
	 * @param int        $qty     Quantity.
	 * @param int        $gross   Amount in minor units.
	 * @return array
	 */
	private static function line( $product, $qty, $gross ) {
		$eid = Blokbay_Tickets_Events::event_id( $product );
		return array(
			'event'      => (string) $eid,
			'event_name' => wp_strip_all_tags( get_the_title( $eid ) ),
			'ticket'     => Blokbay_Tickets_Events::is_ticket( $product ),
			'qty'        => $qty,
			'gross'      => $gross,
			'config'     => Blokbay_Tickets_Events::config_for( $product ),
		);
	}

	/**
	 * Decimals of a currency accepted by Blokbay.
	 *
	 * @param string $currency ISO code.
	 * @return int
	 */
	public static function decimals( $currency ) {
		$c = strtoupper( (string) $currency );
		return isset( Blokbay_Tickets_API::CURRENCIES[ $c ] ) ? Blokbay_Tickets_API::CURRENCIES[ $c ] : 2;
	}

	/**
	 * Plan of the cart or of an order.
	 *
	 * @param int    $total    Total in minor units.
	 * @param string $currency Currency.
	 * @param array  $lines    Lines.
	 * @return array
	 */
	public function plan( $total, $currency, array $lines ) {
		return Blokbay_Tickets_Shares::plan(
			array(
				'total'       => $total,
				'currency'    => $currency,
				'main_wallet' => $this->main_wallet(),
				'main_name'   => (string) $this->get_option( 'main_name' ),
				'lines'       => $lines,
			)
		);
	}

	/**
	 * True when the split was refused by the account in the last hour (orders are then not sent as split payments).
	 *
	 * @return bool
	 */
	private static function split_off() {
		return (bool) get_transient( self::OFF_TRANS );
	}

	/**
	 * Available when enabled and connected, the currency is accepted and, with the "refuse" choice, the cart can be split.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( 'yes' !== $this->enabled || ! $this->get_option( 'secret_key' ) || ! Blokbay_Tickets_API::supported( get_woocommerce_currency() ) ) {
			return false;
		}
		if ( ! parent::is_available() ) {
			return false;
		}
		if ( 'refuse' === $this->get_option( 'fallback', 'single' ) && ! is_admin() && function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() && ! is_wc_endpoint_url( 'order-pay' ) ) {
			$currency = get_woocommerce_currency();
			$plan     = $this->plan( Blokbay_Tickets_Shares::to_minor( WC()->cart->get_total( 'edit' ), self::decimals( $currency ) ), $currency, self::cart_lines( WC()->cart ) );
			return 'single' === $plan['mode'] || ( 'split' === $plan['mode'] && ! self::split_off() );
		}
		return true;
	}

	/**
	 * Settings page with notices: currency, connection, split not active on the account.
	 */
	public function admin_options() {
		$currency = get_woocommerce_currency();
		if ( ! Blokbay_Tickets_API::supported( $currency ) ) {
			/* translators: 1: store currency, 2: list of accepted currencies. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Blokbay accepts prices in %2$s. This store works in %1$s, so the payment method stays hidden at checkout.', 'blokbay-crypto-tickets' ), $currency, implode( ', ', array_keys( Blokbay_Tickets_API::CURRENCIES ) ) ) ) . '</p></div>';
		}
		Blokbay_Tickets_Events::state_notice();
		$top = Blokbay_Tickets_Connect::settings_top( $this->api() );
		echo $top; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped piece by piece in Blokbay_Tickets_Connect (it contains form fields, which wp_kses_post would remove).
		if ( '' === (string) $this->get_option( 'secret_key' ) && false === strpos( $top, 'blokbay-connect-box' ) ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Connect your Blokbay account: until then the payment method stays hidden at checkout.', 'blokbay-crypto-tickets' ) . '</strong></p><p>' . esc_html__( 'Open your account with your email (no documents), add your wallet, create the keys in "Payments on your site", then paste the secret key, the public key and the webhook signing secret below.', 'blokbay-crypto-tickets' ) . '</p><p><a class="button button-primary" href="' . esc_url( 'https://blokbay.com/dashboard/gateway' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Connect your Blokbay account', 'blokbay-crypto-tickets' ) . '</a></p></div>';
		}
		echo '<p>' . esc_html__( 'Pricing: 1% per payment, no fixed costs. Every wallet receives its share minus the same 1%. Split payments are made in USDC or USDT on EVM networks; orders without partners can also be paid in the other coins enabled on your Blokbay account.', 'blokbay-crypto-tickets' ) . '</p>';
		parent::admin_options();
	}

	/**
	 * Recipients of a split plan in the format of the API "split" field.
	 *
	 * @param array $plan Plan (split).
	 * @param int   $dec  Decimals.
	 * @return array
	 */
	private static function api_split( array $plan, $dec ) {
		$out = array();
		foreach ( $plan['recipients'] as $r ) {
			$row = array( 'wallet' => $r['wallet'] );
			if ( '' !== $r['name'] ) {
				$row['name'] = $r['name'];
			}
			if ( $r['rest'] ) {
				$row['rest'] = true;
			} else {
				$row['role']   = 'other';
				$row['amount'] = Blokbay_Tickets_Shares::minor_str( $r['net'], $dec );
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Writes a warning in the WooCommerce log (source "blokbay-tickets"), without personal data.
	 *
	 * @param string $message Message.
	 */
	private static function log( $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'Blokbay Crypto Tickets: ' . $message, array( 'source' => 'blokbay-tickets' ) );
		}
	}

	/**
	 * Why an order could not be split, for the order note.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function reason_text( $code ) {
		switch ( $code ) {
			case 'split_unavailable':
				return __( 'automatic split is not active on your Blokbay account yet', 'blokbay-crypto-tickets' );
			case 'main_wallet':
				return __( 'the main wallet is not set in the payment settings', 'blokbay-crypto-tickets' );
			case 'too_many':
				return __( 'more than 7 wallets in one order', 'blokbay-crypto-tickets' );
			case 'amount':
				return __( 'the order is below 10 USD (or the equivalent)', 'blokbay-crypto-tickets' );
			case 'min':
			case 'rest':
				return __( 'a share is below 1 USD (or the equivalent)', 'blokbay-crypto-tickets' );
			case 'one_wallet':
				return __( 'the whole order goes to one wallet that is not the main wallet', 'blokbay-crypto-tickets' );
			case 'blocked':
				return __( 'a wallet is blocked by the issuer of the coin', 'blokbay-crypto-tickets' );
		}
		return __( 'the split was refused by Blokbay', 'blokbay-crypto-tickets' );
	}

	/**
	 * Creates the Blokbay payment (split or normal) and sends the buyer to the payment page.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Blokbay_Tickets_API::supported( $order->get_currency() ) ) {
			wc_add_notice( __( 'Crypto payments are not available for orders in this currency.', 'blokbay-crypto-tickets' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$currency = strtoupper( $order->get_currency() );
		$dec      = self::decimals( $currency );
		$total    = Blokbay_Tickets_Shares::to_minor( $order->get_total(), $dec );
		$plan     = $this->plan( $total, $currency, self::order_lines( $order ) );
		$refuse   = 'refuse' === $this->get_option( 'fallback', 'single' );
		$reason   = 'manual' === $plan['mode'] ? $plan['error'] : '';
		if ( 'split' === $plan['mode'] && self::split_off() ) {
			$reason = 'split_unavailable';
		}
		$fields = array(
			'amount'         => Blokbay_Tickets_API::amount( $order->get_total(), $currency ),
			'currency'       => $currency,
			'reference'      => (string) $order->get_order_number(),
			/* translators: %s: order number. */
			'description'    => sprintf( __( 'Tickets, order %s', 'blokbay-crypto-tickets' ), $order->get_order_number() ),
			'customer_email' => sanitize_email( (string) $order->get_billing_email() ),
			'url_success'    => $this->get_return_url( $order ),
			'url_cancel'     => $order->get_cancel_order_url_raw(),
		);
		$base = 'wct-' . $order->get_id() . '-' . $order->get_order_key() . '-' . $fields['amount'] . ( 'USD' === $currency ? '' : '-' . $currency );
		if ( 'split' === $plan['mode'] && '' === $reason ) {
			$fields['split'] = self::api_split( $plan, $dec );
			$res             = $this->create( $fields, $base . '-' . substr( md5( wp_json_encode( $fields['split'] ) ), 0, 10 ), $plan );
			if ( ! empty( $res['ok'] ) ) {
				update_option( self::STATE_OPTION, 'on', false );
				return $this->started( $order, $res, $plan, '' );
			}
			$reason = $res['error'];
			if ( 'split_unavailable' === $reason ) {
				set_transient( self::OFF_TRANS, 1, HOUR_IN_SECONDS );
				update_option( self::STATE_OPTION, 'off', false );
			}
			self::log( 'order ' . $order->get_id() . ' not split: ' . $reason );
			unset( $fields['split'] );
			if ( ! in_array( $reason, array( 'split_unavailable', 'amount', 'min', 'rest', 'too_many', 'blocked', 'others', 'wallet_reserved', 'wallet_token' ), true ) ) {
				wc_add_notice( __( 'The crypto payment could not be created for this order. Please try again or choose another method.', 'blokbay-crypto-tickets' ), 'error' );
				return array( 'result' => 'failure' );
			}
		}
		if ( '' !== $reason && $refuse ) {
			self::log( 'order ' . $order->get_id() . ' refused: ' . $reason );
			wc_add_notice( __( 'This order cannot be paid in crypto. Please choose another payment method.', 'blokbay-crypto-tickets' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$res = $this->create( $fields, $base, null );
		if ( empty( $res['ok'] ) ) {
			self::log( 'order ' . $order->get_id() . ': ' . $res['error'] );
			wc_add_notice( __( 'The crypto payment could not be created for this order. Please try again or choose another method.', 'blokbay-crypto-tickets' ), 'error' );
			return array( 'result' => 'failure' );
		}
		return $this->started( $order, $res, $plan, $reason );
	}

	/**
	 * Calls the API; on a reused payment that does not match (or expired), creates a new one.
	 *
	 * @param array      $fields Fields.
	 * @param string     $key    Idempotency key.
	 * @param array|null $plan   Split plan, or null for a normal payment.
	 * @return array array( 'ok' => true, 'id', 'url' ) or array( 'ok' => false, 'error' ).
	 */
	private function create( array $fields, $key, $plan ) {
		$res = $this->api()->create_payment( $fields, $key );
		$p   = Blokbay_Tickets_API::clean_payment( $res );
		if ( ! empty( $p['id'] ) && ( ! $this->matches( $p, $res, $fields, $plan ) || ( isset( $p['status'] ) && 'expired' === $p['status'] ) ) ) {
			$res = $this->api()->create_payment( $fields, $key . '-' . time() );
			$p   = Blokbay_Tickets_API::clean_payment( $res );
		}
		$url = Blokbay_Tickets_API::payment_page_url( isset( $p['url'] ) ? $p['url'] : '', (string) $this->get_option( 'base_url', Blokbay_Tickets_API::DEFAULT_BASE ) );
		if ( empty( $p['id'] ) || '' === $url || ! $this->matches( $p, $res, $fields, $plan ) ) {
			return array(
				'ok'    => false,
				'error' => isset( $res['error'] ) && is_scalar( $res['error'] ) ? sanitize_key( (string) $res['error'] ) : 'error',
			);
		}
		return array(
			'ok'  => true,
			'id'  => $p['id'],
			'url' => $url,
		);
	}

	/**
	 * Stores the payment on the order and redirects the buyer.
	 *
	 * @param WC_Order $order  Order.
	 * @param array    $res    Created payment.
	 * @param array    $plan   Plan.
	 * @param string   $reason Why the order was not split ('' when split or when there was nothing to split).
	 * @return array
	 */
	private function started( $order, array $res, array $plan, $reason ) {
		$dec    = self::decimals( $order->get_currency() );
		$split  = 'split' === $plan['mode'] && '' === $reason;
		$stored = self::stored_plan( $plan, $dec, $split, $reason, $this->main_wallet() );
		$order->update_meta_data( self::META_ID, $res['id'] );
		$order->update_meta_data( self::META_PLAN, wp_json_encode( $stored ) );
		$order->update_status( 'pending', __( 'Waiting for the crypto payment (Blokbay).', 'blokbay-crypto-tickets' ) );
		if ( '' !== $reason && $stored['recipients'] ) {
			/* translators: 1: reason, 2: list of wallets and amounts. */
			$order->add_order_note( sprintf( __( 'Blokbay Crypto Tickets: this order is not split automatically (%1$s). The payment goes in full to the wallet of your Blokbay account; pay these parts yourself: %2$s', 'blokbay-crypto-tickets' ), self::reason_text( $reason ), self::parts_text( $stored, $order->get_currency() ) ) );
		}
		$order->save();
		return array(
			'result'   => 'success',
			'redirect' => $res['url'],
		);
	}

	/**
	 * Plan as stored on the order: wallets are public addresses, names are those typed by the organizer; no buyer data.
	 *
	 * @param array  $plan   Plan.
	 * @param int    $dec    Decimals.
	 * @param bool   $split  True when sent as a split payment.
	 * @param string $reason Reason when not split.
	 * @param string $main   Main wallet.
	 * @return array
	 */
	public static function stored_plan( array $plan, $dec, $split, $reason, $main ) {
		$recipients = array();
		foreach ( $plan['recipients'] as $r ) {
			if ( ! $split && ( Blokbay_Tickets_Shares::same( $r['wallet'], $main ) || Blokbay_Tickets_Shares::MAIN === $r['wallet'] ) ) {
				continue; // Not split: the main wallet part is the payment itself.
			}
			$recipients[] = array(
				'wallet' => $r['wallet'],
				'name'   => $r['name'],
				'rest'   => $split && $r['rest'],
				'amount' => $split && $r['rest'] ? null : Blokbay_Tickets_Shares::minor_str( $r['net'], $dec ),
			);
		}
		$events = array();
		foreach ( $plan['events'] as $key => $e ) {
			$parts = array();
			foreach ( $e['parts'] as $p ) {
				$parts[] = array(
					'wallet' => Blokbay_Tickets_Shares::MAIN === $p['wallet'] ? '' : $p['wallet'],
					'name'   => $p['name'],
					'net'    => (int) $p['net'],
				);
			}
			$events[ (string) $key ] = array(
				'name'   => $e['name'],
				'qty'    => (int) $e['qty'],
				'gross'  => (int) $e['gross'],
				'ticket' => ! empty( $e['ticket'] ),
				'parts'  => $parts,
			);
		}
		return array(
			'mode'       => $split ? 'split' : 'single',
			'reason'     => (string) $reason,
			'recipients' => $recipients,
			'events'     => $events,
			'decimals'   => (int) $dec,
		);
	}

	/**
	 * Recipients of a Blokbay payment (field "split" of the API and of webhooks): lowercase wallet => amount ('' for the rest).
	 *
	 * @param mixed $raw Payment as decoded JSON.
	 * @return array|null Null when the payment is not a split payment.
	 */
	public static function payment_recipients( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['kind'], $raw['split'] ) || 'split' !== $raw['kind'] || ! is_array( $raw['split'] ) ) {
			return null;
		}
		$out = array();
		foreach ( $raw['split'] as $r ) {
			$w = is_array( $r ) ? Blokbay_Tickets_Wallet::normalize( isset( $r['wallet'] ) ? $r['wallet'] : '' ) : '';
			if ( '' === $w ) {
				return null;
			}
			$out[ strtolower( $w ) ] = ! empty( $r['rest'] ) ? '' : ( isset( $r['amount'] ) && is_scalar( $r['amount'] ) ? sanitize_text_field( (string) $r['amount'] ) : 'x' );
		}
		return $out;
	}

	/**
	 * Recipients sent in the "split" field, in the same form as payment_recipients().
	 *
	 * @param array $split Field "split" sent.
	 * @return array
	 */
	private static function sent_recipients( array $split ) {
		$out = array();
		foreach ( $split as $r ) {
			$out[ strtolower( $r['wallet'] ) ] = ! empty( $r['rest'] ) ? '' : (string) $r['amount'];
		}
		return $out;
	}

	/**
	 * Recipients of a stored split plan, in the same form as payment_recipients().
	 *
	 * @param array $stored Stored plan.
	 * @return array
	 */
	private static function stored_recipients( array $stored ) {
		$out = array();
		foreach ( isset( $stored['recipients'] ) && is_array( $stored['recipients'] ) ? $stored['recipients'] : array() as $r ) {
			$out[ strtolower( (string) $r['wallet'] ) ] = ! empty( $r['rest'] ) ? '' : (string) $r['amount'];
		}
		return $out;
	}

	/**
	 * True when a payment returned by the API belongs to the order: same reference, amount and currency; for a split payment the
	 * same recipients with the same amounts, for a normal payment no split at all.
	 *
	 * @param array      $p      Clean payment.
	 * @param mixed      $raw    Raw decoded payment.
	 * @param array      $fields Fields sent (with "split" for a split payment).
	 * @param array|null $plan   Unused for the creation check (the fields carry the split); kept for clarity.
	 * @return bool
	 */
	private function matches( array $p, $raw, array $fields, $plan = null ) {
		unset( $plan );
		if ( ! Blokbay_Tickets_API::matches( $p, $fields ) ) {
			return false;
		}
		$got = self::payment_recipients( $raw );
		if ( empty( $fields['split'] ) ) {
			return null === $got;
		}
		if ( null === $got ) {
			return false;
		}
		$want = self::sent_recipients( $fields['split'] );
		ksort( $got );
		ksort( $want );
		return $got === $want;
	}

	/**
	 * Webhook endpoint: https://your-site/?wc-api=blokbay_tickets (authenticated by the HMAC signature, not by a nonce: the request
	 * comes from the Blokbay server, not from a logged-in user).
	 */
	public function webhook() {
		list( $code, $msg ) = $this->handle_webhook( Blokbay_Tickets_API::raw_body(), Blokbay_Tickets_API::signature_header() );
		status_header( $code );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $msg );
		exit;
	}

	/**
	 * Checks and applies a webhook event.
	 *
	 * @param string   $raw    Raw body.
	 * @param string   $header Blokbay-Signature header.
	 * @param int|null $now    Current time (tests).
	 * @return array{0: int, 1: string} HTTP code and message.
	 */
	public function handle_webhook( $raw, $header, $now = null ) {
		if ( ! Blokbay_Tickets_API::verify_signature( $raw, $header, $this->get_option( 'webhook_secret' ), $now ) ) {
			return array( 400, 'bad signature' );
		}
		$ev = Blokbay_Tickets_API::decode_event( $raw );
		if ( ! $ev ) {
			return array( 400, 'bad payload' );
		}
		$pk = trim( (string) $this->get_option( 'public_key' ) );
		if ( $pk && ! hash_equals( $pk, $ev['account'] ) ) {
			return array( 400, 'other account' );
		}
		Blokbay_Tickets_Connect::webhook_seen();
		if ( 'ping' === $ev['type'] ) {
			return array( 200, 'pong' );
		}
		$p = $ev['payment'];
		if ( empty( $p['id'] ) ) {
			return array( 400, 'no payment' );
		}
		$decoded = json_decode( (string) $raw, true );
		$order   = $this->find_order( $p['id'] );
		if ( ! $order ) {
			return array( 200, 'unknown payment' );
		}
		return $this->apply_payment( $order, $p, isset( $decoded['data'] ) ? $decoded['data'] : array() );
	}

	/**
	 * Same rules for the webhook and for the check on the order received page.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $p     Clean Blokbay payment.
	 * @param mixed    $raw   Raw decoded payment.
	 * @return array{0: int, 1: string}
	 */
	public function apply_payment( $order, array $p, $raw ) {
		$status = isset( $p['status'] ) ? $p['status'] : '';
		if ( 'paid' === $status ) {
			$currency = strtoupper( $order->get_currency() );
			$stored   = json_decode( (string) $order->get_meta( self::META_PLAN ), true );
			$fields   = array(
				'reference' => (string) $order->get_order_number(),
				'amount'    => Blokbay_Tickets_API::amount( $order->get_total(), $currency ),
				'currency'  => $currency,
			);
			$ok = is_array( $stored ) && Blokbay_Tickets_API::matches( $p, $fields );
			if ( $ok ) {
				$got = self::payment_recipients( $raw );
				if ( 'split' === $stored['mode'] ) {
					$want = self::stored_recipients( $stored );
					if ( is_array( $got ) ) {
						ksort( $got );
					}
					ksort( $want );
					$ok = $got === $want;
				} else {
					$ok = null === $got;
				}
			}
			if ( ! $ok ) {
				$order->add_order_note( __( 'Blokbay Crypto Tickets: the payment does not match this order (amount or wallets). Check it in your Blokbay account; the order was not changed.', 'blokbay-crypto-tickets' ) );
				return array( 200, 'mismatch' );
			}
			if ( $order->is_paid() || $order->get_meta( self::META_PAID ) || $order->has_status( 'refunded' ) ) {
				return array( 200, 'already paid' );
			}
			$tx = isset( $p['tx'] ) ? (string) $p['tx'] : '';
			$order->update_meta_data( self::META_PAID, time() );
			if ( 'split' === $stored['mode'] ) {
				/* translators: 1: coin, 2: network, 3: transaction hash, 4: list of wallets and amounts. */
				$order->add_order_note( sprintf( __( 'Blokbay Crypto Tickets: paid in %1$s on %2$s, transaction %3$s. Shares paid to: %4$s', 'blokbay-crypto-tickets' ), isset( $p['coin'] ) ? $p['coin'] : '', isset( $p['network'] ) ? $p['network'] : '', $tx, self::parts_text( $stored, $currency ) ) );
			} else {
				/* translators: 1: coin, 2: network, 3: transaction hash. */
				$order->add_order_note( sprintf( __( 'Blokbay Crypto Tickets: paid in %1$s on %2$s, transaction %3$s.', 'blokbay-crypto-tickets' ), isset( $p['coin'] ) ? $p['coin'] : '', isset( $p['network'] ) ? $p['network'] : '', $tx ) );
			}
			$order->payment_complete( $tx );
			return array( 200, 'paid' );
		}
		if ( 'expired' === $status && $order->has_status( 'pending' ) ) {
			$order->update_status( 'cancelled', __( 'Blokbay Crypto Tickets: the crypto payment was not made in time.', 'blokbay-crypto-tickets' ) );
			return array( 200, 'expired' );
		}
		return array( 200, 'ok' );
	}

	/**
	 * Wallets and amounts as one line of text.
	 *
	 * @param array  $stored   Stored plan.
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function parts_text( array $stored, $currency ) {
		$out = array();
		foreach ( $stored['recipients'] as $r ) {
			$who   = '' !== (string) $r['name'] ? $r['name'] . ' ' : '';
			$short = substr( $r['wallet'], 0, 6 ) . '...' . substr( $r['wallet'], -4 );
			$out[] = $who . '(' . $short . '): ' . ( ! empty( $r['rest'] ) ? __( 'the rest, minus the 1% fee', 'blokbay-crypto-tickets' ) : $r['amount'] . ' ' . $currency );
		}
		return implode( '; ', $out );
	}

	/**
	 * Order that holds this Blokbay payment id.
	 *
	 * @param string $payment_id Blokbay payment id.
	 * @return WC_Order|null
	 */
	public function find_order( $payment_id ) {
		$payment_id = (string) $payment_id;
		if ( ! Blokbay_Tickets_API::valid_payment_id( $payment_id ) ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'          => 5,
				'payment_method' => $this->id,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only on a signed webhook.
					array(
						'key'   => self::META_ID,
						'value' => $payment_id,
					),
				),
			)
		);
		foreach ( $orders as $o ) {
			if ( $o && $o->get_payment_method() === $this->id && (string) $o->get_meta( self::META_ID ) === $payment_id ) {
				return $o;
			}
		}
		return null;
	}

	/**
	 * If the webhook is late, the order received page asks the API (only with the secret key, from the server).
	 *
	 * @param int $order_id Order id.
	 */
	public function thankyou_check( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->is_paid() ) {
			return;
		}
		$id = (string) $order->get_meta( self::META_ID );
		if ( ! Blokbay_Tickets_API::valid_payment_id( $id ) ) {
			return;
		}
		$raw = $this->api()->get_payment( $id );
		$p   = Blokbay_Tickets_API::clean_payment( $raw );
		if ( isset( $p['id'] ) && $p['id'] === $id ) {
			$this->apply_payment( $order, $p, $raw );
		}
	}

	/**
	 * Refunded order: a note (the payment was split on the blockchain and cannot be reversed by the plugin).
	 *
	 * @param int $order_id Order id.
	 */
	public function refund_note( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && $order->get_payment_method() === $this->id && $order->get_meta( self::META_PAID ) ) {
			$order->add_order_note( __( 'Blokbay Crypto Tickets: blockchain payments cannot be reversed by the plugin. Each wallet that received a share refunds its own part, as agreed with the buyer.', 'blokbay-crypto-tickets' ) );
		}
	}
}
