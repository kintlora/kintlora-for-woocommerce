=== Kintlora for WooCommerce ===
Contributors: kintlora
Tags: woocommerce, returns, rma, store credit, eu withdrawal
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source self-service returns portal, EU 2023/2673 withdrawal button, and 110% store-credit retention for WooCommerce.

== Description ==

Kintlora for WooCommerce gives independent stores a lightweight, local-first returns workflow with zero per-ticket fees.

Included in v0.1.0:

* **Self-Service Returns Portal (`[kintlora_portal]`)**: Guest order number and billing email lookup, configurable return window counted from order completion date, duplicate-request protection, and local database storage (`wp_kintlora_returns`).
* **EU Directive 2023/2673 Withdrawal (`[kintlora_eu_withdrawal]`)**: No-login two-step electronic withdrawal flow enforcing the 14-day statutory period, logging a WooCommerce order note with UTC timestamp, and emailing a durable-medium confirmation.
* **Store-Credit Retention Dashboard (`WooCommerce -> Kintlora Returns`)**: One-click **Issue 110% Credit** generates a single-use `WC_Coupon` locked to the customer's email, tracks retained cash flow, supports Approve/Reject actions, and provides free CSV export.
* **WooCommerce HPOS & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility and exposes `GET /wp-json/kintlora/v1/returns` for `manage_woocommerce` admins.
* **Optional Kintlora Cloud Connector**: Works 100% locally by default. Optionally connect to Kintlora Cloud with HMAC-SHA256 signing and local auto-approve amount guardrails.

Not yet implemented in v0.1.0 (on the public roadmap at https://kintlora.com/product):

* Live order status and shipment tracking lookup
* Customer photo / evidence uploads for damaged items
* Automatic payment-gateway refunds on Approve (Approve updates the local return status only)

== Installation ==

1. Upload the `kintlora-for-woocommerce` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin (requires WooCommerce 8.0+).
3. Configure your return window and limits under **WooCommerce -> Kintlora**.
4. Add `[kintlora_portal]` to your Returns page and/or `[kintlora_eu_withdrawal]` to your EU Withdrawal page.
5. Manage requests and issue 110% store credit under **WooCommerce -> Kintlora Returns**.

== Frequently Asked Questions ==

= Does this plugin require a Kintlora Cloud account? =

No. By default, Kintlora runs 100% locally on your WordPress database with zero external network calls. Connecting Kintlora Cloud is completely optional.

= Is it compatible with WooCommerce HPOS? =

Yes. Kintlora declares compatibility with WooCommerce High-Performance Order Storage (`custom_order_tables`) and uses `wc_get_order()` throughout.

== External services ==

This plugin works locally by default and makes no external requests unless you enter both a Store ID and Secret under **WooCommerce -> Kintlora**. When connected, sanitized return metadata (order ID, order total, currency, days since order, return window, reason, and customer note) is sent via HTTPS with HMAC-SHA256 signing to `https://api.kintlora.com/v1/agent/evaluate-return` to evaluate return policy recommendations.

* Service: Kintlora Cloud (https://kintlora.com)
* Terms of Service: https://kintlora.com/terms
* Privacy Policy: https://kintlora.com/privacy

== Screenshots ==

1. WooCommerce Admin Returns & Retention dashboard with retained cash flow summary, one-click 110% Store Credit coupon issuance, Approve/Reject actions, and free CSV export.
2. Guest self-service returns portal rendered with the [kintlora_portal] shortcode.
3. EU Directive 2023/2673 no-login two-step electronic withdrawal form rendered with the [kintlora_eu_withdrawal] shortcode.
4. WooCommerce Admin Kintlora settings page for return window, max auto-approve amount, and optional Kintlora Cloud credentials.

== Changelog ==

= 0.2.0 =
* Added item-level partial return selection inside `[kintlora_portal]` with server-side pro-rated return value calculation.
* Added optional buyer self-service instant Store Credit acceptance (issues single-use email-locked `WC_Coupon` immediately within the merchant's auto-approve cap).
* Added Merchant Notification Email alerts for new returns/withdrawals, customer Approve/Reject status emails, customizable Store Credit Bonus %, Cloud Endpoint setting, and a one-click Test Cloud Connection button.

= 0.1.0 =
* Initial release: `[kintlora_portal]`, `[kintlora_eu_withdrawal]`, 110% store-credit retention dashboard, free CSV export, HPOS compatibility, duplicate-request protection, and optional Kintlora Cloud HMAC bridge.
