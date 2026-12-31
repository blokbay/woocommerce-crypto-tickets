# Blokbay Crypto Tickets – Decentralized USDT & USDC Payments

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.


**Full guide, FAQ and setup in 16 languages: [Crypto event tickets for WooCommerce](https://blokbay.com/crypto-payment-gateway/crypto-event-tickets)**

Sell event tickets with crypto (USDT, USDC) on WordPress and WooCommerce, and split each sale between organizer, venue and partners, straight to their wallets. 1% per payment, no monthly fee. License GPL-2.0-or-later.

## What it does
- **Shares per event or ticket**: organizer plus up to 6 partners (venue, co-organizer, artist), each with a wallet and a percentage. The organizer receives the rest, so the total is always 100%.
- **Paid at the moment of payment**: every share goes to its own wallet in the same transaction. Nobody waits for a payout.
- **Summary per event**: tickets sold, orders, revenue and the share of every wallet.
- Works with tickets sold as WooCommerce products: Event Tickets Plus, FooEvents, Tickera with its WooCommerce bridge, Event Tickets Manager for WooCommerce, or plain products.
- Classic checkout and checkout block, HPOS, 16 languages.

## Without partners, or before the split is active
Events without partners are paid in full to the wallet of your Blokbay account, with all the coins enabled there (USDT, USDC, ETH, BTC, SOL). The automatic split is enabled per Blokbay account: until it is active on yours, the order is paid in full to your wallet and lists the parts to pay to the partners yourself (or the method can be hidden for those orders). Split payments start from the equivalent of 10 USD per order, with at least 1 USD per share.

## Install
1. Download the zip from [Releases](../../releases) and upload it in Plugins > Add New Plugin > Upload Plugin. WooCommerce must be active.
2. Blokbay dashboard > **Payments on your site** (https://blokbay.com/dashboard/gateway): add your wallet addresses, create the **secret key**, copy the **public key** and the **webhook signing secret**.
3. WooCommerce > Settings > Payments > **Crypto tickets (Blokbay)**: paste the keys and save.
4. Open a ticket product (tab **Crypto ticket split**) or an event and add the partners with wallets and shares.
5. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, order a ticket without partners and press "Simulate payment" on the payment page: no money moves. While test mode is on, real orders can also be marked as paid without any payment, so turn it off before real sales. Test mode does not cover orders split between several wallets: those are always real payments. To try the split itself, make a small real order.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

Test mode does not cover orders split between several wallets: those are always real payments. To try the split itself, make a small real order.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Facts
| | |
|---|---|
| What it is | WordPress plugin to sell event tickets with crypto on WooCommerce and split each sale between several wallets |
| Coins | Split payments: stablecoins (USDC and, where available, USDT). Orders without partners: USDT, USDC, ETH, BTC, SOL |
| Recipients | Organizer plus up to 6 partners (7 wallets in total) |
| Fee | 1% per payment, no monthly fee, no setup fee |
| Custody | Non-custodial: each share goes straight to its own wallet |
| Documents | None required to start |
| Split availability | Enabled per Blokbay account; otherwise the order is paid in full to the organizer |
| Requirements | WordPress 6.6+, WooCommerce, PHP 7.4+ |
| License | GPL-2.0-or-later |
| Version | 1.2.0 |

## Optional chat button (since 1.2.0)
Off by default. In **Settings > Blokbay Chat** write your @nickname and turn the button on: your store shows a plain link that opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your customers sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. No script and no request from your site; never on the cart and checkout pages.

## FAQ
**How do I sell event tickets with crypto on WordPress?**
Sell the tickets as WooCommerce products (with Event Tickets Plus, FooEvents, Tickera or plain products), install this plugin and connect it to a Blokbay account. Buyers pay in crypto at checkout.

**Can I split ticket sales between the organizer and the venue in crypto?**
Yes. Set a percentage and a wallet for each partner on the event or ticket. When the split is active on the account, every share is paid to its wallet in the same transaction as the purchase.

**Do the venue and the partners need an account?**
No. They only need an EVM wallet address. Only the organizer who runs the site has a Blokbay account.

**What happens if an order cannot be split?**
Orders below the equivalent of 10 USD, shares below 1 USD, or accounts without the split active are paid in full to the organizer, and the order lists the parts to pay to each partner.

**Who holds the money?**
Nobody in the middle. Payments go straight to the wallets; Blokbay never holds them.

Non-custodial: Blokbay never holds the money, so it cannot freeze it. No documents required to start.

Docs: https://blokbay.com/docs/api · All plugins: https://blokbay.com/crypto-payment-gateway#plugins · Terms: https://blokbay.com/terms · Privacy: https://blokbay.com/privacy · Support: mail@blokbay.com
