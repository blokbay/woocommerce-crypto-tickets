=== Blokbay Crypto Tickets – Decentralized USDT & USDC Payments ===
Contributors: blokbay
Tags: crypto event tickets, sell tickets with crypto, usdt, usdc, split payments
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Decentralized Crypto Payment Gateway for event tickets: USDT and USDC, each sale split between organizer, venue and partners. 1% fee.

== Description ==

Decentralized Crypto Payment Gateway. Blokbay Crypto Tickets lets you sell event tickets with crypto on WordPress and WooCommerce, and splits the revenue of every ticket between the organizer, the venue and up to 6 partners at the moment of payment. Each share goes straight to its own wallet in the same blockchain transaction: nobody waits for a payout, and nobody has to transfer money to the others after the event.

It works with the ticket products of the most used ticketing plugins built on WooCommerce, and with any WooCommerce product used as a ticket:

* Event Tickets Plus (The Events Calendar) with WooCommerce tickets: set the shares once on the event.
* FooEvents for WooCommerce.
* Tickera with its bridge for WooCommerce: set the shares on the event.
* Event Tickets Manager for WooCommerce.
* Event Tickets with Ticket Scanner.
* Any simple or variable WooCommerce product.

= Instant revenue split for events =

* For each event or ticket: the organizer and up to 6 partners (venue, co-organizer, promoter, artist, charity), each with a wallet and a percentage. Up to 7 wallets per payment, the organizer included.
* The organizer receives what the partners leave, so the shares always add up to 100%.
* Every wallet receives its share minus the same 1%: the fee is shared in proportion, nobody pays it for the others.
* Parts are calculated in cents and always add up exactly to the order total. Shipping, fees and products without shares go to your main wallet.
* Carts with tickets of different events are split correctly: the same wallet in two events receives one part.
* A summary page per event (WooCommerce > Crypto tickets): tickets sold, revenue and the share of each wallet, paid on payment or still to pay.

= Funds go directly to the wallets =

Blokbay never holds the money. A public smart contract with no owner pays every share in the same transaction in which the buyer pays. There is no balance on our side, so there are no funds to be held, frozen or released later.

= Simple pricing =

* 1% of each payment, withheld automatically.
* No monthly fee, no setup fee, no fixed cost per ticket.

= Start right away =

Open your Blokbay account with your email, add your wallet, create your keys and paste them in WooCommerce. No paperwork and no documents to send. Partners only need a wallet address: they do not need an account.

= Without partners, or before the split is active =

The plugin also works as a normal crypto checkout for tickets: events without partners are paid in full to the wallet of your Blokbay account, with all the coins enabled there (USDT, USDC, ETH, BTC, SOL). Automatic split is enabled per Blokbay account: until it is active on yours, the settings page and the share boxes say so clearly, orders are paid in full to the wallet of your Blokbay account and each order lists the parts you have to pay yourself. You can also choose to hide the method for orders that cannot be split.

= Optional: a private chat button =

Give your customers a private way to write to you: turn on the chat button in Settings > Blokbay Chat, write your @nickname and a button on your store opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your customers sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. The button is off by default, it is a plain link and it never appears on the cart and checkout pages. Your customers can also send you USDC or USDT in the chat; the fee is 1% and is paid by the person who receives.

= Features =

* Classic checkout and the Cart and Checkout blocks.
* Compatible with High-Performance Order Storage (HPOS).
* Every wallet is checked when you save it (format and EIP-55 checksum), so a typing error cannot send a share to the wrong address.
* Signed webhooks (HMAC SHA-256 with a 5 minute tolerance), checked in constant time. Before an order is marked as paid the plugin checks the amount, the currency and every wallet with its amount.
* If the webhook is late, the order received page asks the Blokbay API for the payment status.
* Idempotent payment creation: a repeated checkout for the same order reuses the same payment.

= Requirements =

* Store currency: USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED. The buyer pays in crypto at the current exchange rate.
* A Blokbay account (free) with an EVM wallet. Partners need an EVM wallet that can receive USDC and USDT.
* Split payments start from the equivalent of 10 USD per order, with at least 1 USD per share.

You remain the seller: the organizer and the partners are responsible for their events, their tickets and their obligations towards the buyers, including taxes and invoices.

== External services ==

This plugin connects to the Blokbay payments service (https://blokbay.com), which is needed to create and confirm crypto payments. Nothing is sent until a buyer chooses this payment method at checkout, or until an administrator presses one of the buttons of the settings page described below.

What is sent and when:

* Opening the plugin settings page sends nothing. In the admin area the plugin contacts Blokbay only when an administrator presses one of the buttons below.
* "Connect with Blokbay" (button in the settings): the plugin first asks `https://blokbay.com/api/v1/connect/status` whether the one-click connection is available (no site or user data is sent; the answer is cached for up to 6 hours). The browser is then sent to `https://blokbay.com/connect` with the address of the site, the address to come back to, the webhook address of the site, the platform name ("wp-tickets"), the language of the administrator, a random state and a code challenge. After the administrator confirms on blokbay.com, the plugin sends the one-time code and its code verifier to `https://blokbay.com/api/v1/connect/token` and receives the API keys of the account, which it saves in the plugin settings.
* "Start with just a wallet" (Activate button): the plugin sends to `https://blokbay.com/api/v1/connect/express` the address of the site, its webhook address, the platform name, the language, and the email and wallet address typed in the form. Blokbay creates an account for that email and answers with the API keys.
* "Check connection" (button in the Status panel of the settings; it also runs once right after a successful "Connect with Blokbay" or "Activate"): the plugin asks `https://blokbay.com/api/v1/connect/status` (no data is sent) and `https://blokbay.com/api/v1/account` with your secret key. Blokbay answers with yes/no flags (wallet set, webhook set and its host name), the coins the account can receive and the amount and date of the last payment received. No customer data is sent. The answer is kept for one day to show the panel.
* When the buyer places an order with this method, the plugin sends to `https://blokbay.com/api/v1/payments`, with your secret key: the order total in the store currency, the currency, the order number, a description ("Tickets, order 123"), the billing email of the buyer, the address of the order received page and the address of the cancel page (both contain the order key), and an `Idempotency-Key` header built from the order id, the order key and the amount. When the order is split, it also sends the wallet address, the name you typed and the amount of each share. The buyer is then redirected to the Blokbay payment page.
* When the buyer returns to the order received page and the order is not yet paid, the plugin asks `https://blokbay.com/api/v1/payments/<payment id>` for the payment status (no buyer data is sent).
* Blokbay sends signed webhook requests to your site (`https://your-site/?wc-api=blokbay_tickets`) when a payment is paid or expires. The plugin only reads them.

Blokbay Chat (https://chat.blokbay.com), only if you turn on the optional chat button:

* The chat button is off by default. When you turn it on in Settings > Blokbay Chat, the plugin puts on your site a link to `https://chat.blokbay.com/@your-nickname`. Blokbay Chat is a messaging service operated by Blokbay, the author of this plugin.
* The plugin itself sends no data to Blokbay Chat, neither from your site nor from your dashboard: no remote request, no script, font, image or iframe from outside, no cookie. It cannot check whether a nickname exists.
* When someone clicks the button, or a link to the chat in the settings page, their browser opens chat.blokbay.com in a new tab, as with any other link. The address contains your nickname and nothing about the visitor, the page or the product, and the button asks the browser not to tell the chat which page the visitor came from. From then on the visitor is using Blokbay Chat, under its own terms.
* Terms of use of Blokbay Chat: https://chat.blokbay.com/terms
* What Blokbay Chat stores and for how long: https://chat.blokbay.com/what-we-store

No data is sent to any other service, and the plugin does not collect usage statistics.

Terms and privacy of the Blokbay payments service:

* Terms of service: https://blokbay.com/terms
* Privacy policy: https://blokbay.com/privacy
* API documentation: https://blokbay.com/docs/api

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the zip in Plugins > Add New > Upload plugin, then activate it. WooCommerce must be active.
2. Open your Blokbay dashboard at https://blokbay.com/dashboard/gateway ("Payments on your site"): add your wallet, create the secret key (shown only once) and copy the public key and the webhook signing secret.
3. In WooCommerce > Settings > Payments > Crypto tickets (Blokbay): paste the keys, set the main wallet (best the same EVM wallet as in your Blokbay account) and enable the method.
4. In the Blokbay dashboard set the webhook URL shown under the "Webhook signing secret" field and press "Send a test event".
5. Open a ticket product (tab "Crypto ticket split") or an event of The Events Calendar or Tickera (box "Crypto ticket split") and add the partners with their wallets and shares.
6. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, order a ticket without partners and press "Simulate payment" on the payment page: no money moves. While test mode is on, real orders can also be marked as paid without any payment, so turn it off before real sales. Test mode does not cover orders split between several wallets: those are always real payments. To try the split itself, make a small real order.

== Frequently Asked Questions ==

= How do I split ticket revenue between the organizer and the venue? =

Open the ticket product, or the event, and add the venue as a partner with its wallet and its percentage (for example 30%). The organizer receives the rest (70%). At the moment of payment the venue receives 30% of the ticket price and the organizer 70%, both minus 1%.

= Does Blokbay hold the money? =

No. The buyer pays a public smart contract that has no owner and no withdrawal function, and in the same transaction it pays every share to its wallet. Blokbay only receives its 1% fee.

= How much does it cost? =

1% of each payment, withheld automatically and shared in proportion between all the wallets. There is no monthly fee and no fixed cost.

= Which coins can buyers use? =

Split payments are made in stablecoins (USDC and, where available, USDT) on the EVM networks offered on the payment page. Orders without partners can be paid with every coin enabled on your Blokbay account: USDT, USDC, ETH, BTC and SOL.

= Do partners need a Blokbay account? =

No. They only need an EVM wallet address (the same address receives on Ethereum, Polygon, BNB Chain, Base and Arbitrum). Only the organizer that runs the WordPress site has a Blokbay account.

= How many partners can an event have? =

Up to 6 besides the organizer, so up to 7 wallets per payment, which is the limit of the public contract. A cart with tickets of several events can reach at most 7 different wallets in total; above that the order follows the choice you made in the settings.

= What if an order cannot be split? =

For example: an order below 10 USD, a share below 1 USD, more than 7 wallets, or the split not yet active on your account. By default the order is paid in full to the wallet of your Blokbay account and the order lists the parts you have to pay yourself; the summary page shows them as "to pay yourself". In the settings you can instead hide the method for those orders.

= Which ticketing plugin should I use? =

Any plugin that sells tickets as WooCommerce products works: Event Tickets Plus, FooEvents, Tickera with its WooCommerce bridge, Event Tickets Manager for WooCommerce, Event Tickets with Ticket Scanner, or plain WooCommerce products. Tickets, QR codes and check-in stay with your ticketing plugin; this plugin handles the crypto payment and the split.

= Can a buyer reverse a payment? =

No. A confirmed blockchain transfer cannot be charged back. If a ticket is refunded, each wallet that received a share refunds its own part, as agreed with the buyer.

= Does it work with the checkout block and HPOS? =

Yes. The plugin supports the classic checkout, the Cart and Checkout blocks and High-Performance Order Storage.

= Can I use it together with the Blokbay crypto payment gateway? =

Yes. The two plugins are independent and can be active together with the same Blokbay keys.

= Can customers write to me in private from my store? =

Yes, if you turn on the chat button. Open [chat.blokbay.com](https://chat.blokbay.com/), sign in with your crypto wallet and choose your @nickname, then go to Settings > Blokbay Chat in WordPress, write the nickname, turn the button on and save. Your customers need a crypto wallet such as MetaMask to sign in. Messages are end-to-end encrypted: only you and your customer can read them. If you also use the plugin Blokbay Chat Button, the button appears once.

= Where do I get support? =

Use the support forum of this plugin or write to mail@blokbay.com.

= Is there a test mode? =

Yes. In the Blokbay dashboard (https://blokbay.com/dashboard/gateway, "Payments on your site") turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

Test mode does not cover orders split between several wallets: those are always real payments. To try the split itself, make a small real order.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

== Screenshots ==

1. The "Crypto ticket split" tab of a ticket product: organizer, venue and partners with wallets and shares.
2. The summary per event in WooCommerce > Crypto tickets.
3. The shares of an order on the order screen.
4. Plugin settings in WooCommerce > Settings > Payments.

== Changelog ==

= 1.2.0 =
* New, optional and off by default: a chat button that opens an end-to-end encrypted chat with you on Blokbay Chat. Turn it on in Settings > Blokbay Chat with your @nickname. It is a plain link: no script, no request from your site, never on the cart and checkout pages.
* No change to how payments work. If you do not turn the button on, nothing changes on your store.
* Tested with WordPress 7.2 and WooCommerce 11.4.

= 1.1.1 =
* Privacy: opening the settings page no longer contacts Blokbay. The connection check runs only when you press "Check connection" (new button in the Status panel), "Connect with Blokbay" or "Activate".
* Translations are no longer bundled in the plugin: WordPress loads them from translate.wordpress.org. The .pot file stays in /languages.
* The "External services" section of this readme lists every request to blokbay.com, with what is sent and when.

= 1.1.0 =
* Connect with Blokbay in one click: a button in the settings signs you in to Blokbay, lets you confirm your wallet address and brings you back with the API keys and the webhook set up. Nothing to copy.
* Start with just a wallet: enter a wallet address and an email in the settings and press Activate; payments go straight to that wallet.
* New "Status" panel in the settings: connection, wallet, signed test event from Blokbay and last payment, with a link to fix what is missing.
* Help box for store owners who do not have a wallet yet.
* Saved keys keep working: sites already set up need no action.

= 1.0.0 =
* First release: revenue split per event or ticket (organizer and up to 6 partners), summary per event, classic checkout and checkout block, HPOS, signed webhooks, status check on the order received page, translations in 15 languages.

== Upgrade Notice ==

= 1.2.0 =
New optional chat button, off by default. Payments and your saved settings do not change.

= 1.1.1 =
The settings page makes no request to Blokbay until you press a button. Translations now come from translate.wordpress.org.

= 1.1.0 =
One-click setup with "Connect with Blokbay", a wallet-only start and a status panel. Saved keys keep working.

= 1.0.0 =
First release.
