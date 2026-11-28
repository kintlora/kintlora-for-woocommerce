=== Kintlora for WooCommerce ===
Contributors: kintlora
Tags: woocommerce, returns, rma, store credit, eu withdrawal
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.0
WC requires at least: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source self-service returns portal, EU 2023/2673 withdrawal compliance, 110% store-credit retention, and optional AI support connector for WooCommerce.

== Description ==

Kintlora for WooCommerce gives stores a lightweight, local-first returns workflow with zero per-ticket fees.

Included in v0.1.0:
* Self-service `[kintlora_portal]` returns request form with order/email verification and configurable return window.
* EU Directive 2023/2673 compliant no-login two-step withdrawal form (`[kintlora_eu_withdrawal]`) with 14-day window check, order note logging, and confirmation email.
* Admin Returns & Retention dashboard (**WooCommerce -> Kintlora Returns**) with one-click 110% store credit `WC_Coupon` issuance, Approve/Reject actions, retained revenue tracking, and free CSV export.
* Local database storage (`wp_kintlora_returns`), WooCommerce HPOS compatibility, authenticated REST API (`GET /wp-json/kintlora/v1/returns`), and optional HMAC-signed Kintlora Cloud evaluation bridge.

Not yet implemented in v0.1.0 (planned for upcoming releases):
* Live order status and shipment tracking lookup
* Customer photo / evidence uploads for damaged items
* Automatic payment-gateway refunds on Approve (Approve currently updates the local request status only)
* Duplicate return / withdrawal request prevention per order

== External services ==

This plugin works locally by default. If you optionally connect Kintlora Cloud in WooCommerce -> Kintlora, sanitized return metadata is sent to `https://api.kintlora.com`.
* Terms: https://kintlora.com/terms
* Privacy: https://kintlora.com/privacy
