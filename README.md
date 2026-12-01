# Blokbay Crypto Tickets for WooCommerce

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
5. Place a small real order to test (there is no test mode with fake money).

Non-custodial: Blokbay never holds the money, so it cannot freeze it. No documents required to start.

Docs: https://blokbay.com/docs/api · All plugins: https://blokbay.com/crypto-payment-gateway#plugins · Terms: https://blokbay.com/terms · Privacy: https://blokbay.com/privacy · Support: mail@blokbay.com
