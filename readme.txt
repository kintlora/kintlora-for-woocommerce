=== Kintlora for WooCommerce ===
Contributors: kintlora
Tags: woocommerce, returns, rma, store credit, shipment tracking
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source returns portal, order & shipment tracking (WISMO), EU 2023/2673 withdrawal, 110% store credit, and native WooCommerce refund & restock.

== Description ==

Kintlora for WooCommerce gives independent stores a lightweight, local-first post-purchase and returns workflow with zero per-ticket fees.

Included in v0.2.2:

* **Order Status & Shipment Tracking Lookup (WISMO) inside `[kintlora_portal]`**: Buyers enter their order number and billing email to see live order status, destination, carrier tracking numbers with clickable tracking links (auto-reads WooCommerce Shipment Tracking, Advanced Shipment Tracking / AST, AfterShip, custom meta, or Kintlora's built-in HPOS order tracking metabox), and any existing return/refund status.
* **Item-Level Partial Returns Portal (`[kintlora_portal]`)**: Per-item and quantity selection with server-side pro-rated valuation, configurable return window counted from completion date, already-refunded quantity awareness, and duplicate-request protection.
* **Instant Self-Service & Admin Store Credit (`WC_Coupon`)**: Eligible buyers (within your Max Auto-Approve Amount) can claim an instant single-use, email-locked bonus store credit coupon immediately, or merchants can issue it in one click from **WooCommerce -> Kintlora Returns**.
* **Optional Native WooCommerce Refund & Restock (`wc_create_refund()`)**: Merchants can process full or partial native WooCommerce refunds directly from **WooCommerce -> Kintlora Returns**, automatically restocking exact returned item quantities and optionally triggering supported payment-gateway refunds (Stripe, PayPal, etc.), with confirmation emails and WooCommerce Refund ID tracking.
* **Full EU Directive 2023/2673 (Article 11a) Withdrawal Button (`[kintlora_eu_withdrawal]`)**: Auto-creates a dedicated withdrawal page on activation, adds prominent entry points in the storefront footer bar, customer order emails, and My Account / Thank-You pages, supports guest no-login partial-item withdrawals, customizable statutory button labels (EN / DE / FR / IT / ES / NL), Article 16 exemptions, SHA-256 audit hashes, and durable-medium confirmation emails.
* **WooCommerce HPOS, Free CSV Export & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, exports full CSV reports for free, and exposes `GET /wp-json/kintlora/v1/returns`.
* **Optional Kintlora Cloud Connector**: Works 100% locally by default. Optionally connect to Kintlora Cloud with HMAC-SHA256 signing, one-click **Test Cloud Connection**, and local auto-approve amount guardrails.

On the upcoming roadmap at https://kintlora.com/products/woocommerce-returns#roadmap:

* Customer photo / evidence uploads and multimodal AI damage verification (Cloud Pro)
* Chargeback Evidence PDF packs and multi-platform Shopify support

== Installation ==

1. Upload the `kintlora-for-woocommerce` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin (requires WooCommerce 8.0+).
3. Configure your return window, limits, and native refund/restock options under **WooCommerce -> Kintlora**.
4. Add `[kintlora_portal]` to your Returns / Order Tracking page and/or `[kintlora_eu_withdrawal]` to your EU Withdrawal page.
5. Manage requests, issue store credit, or run native **Refund & Restock** under **WooCommerce -> Kintlora Returns**.

== Frequently Asked Questions ==

= Does this plugin require a Kintlora Cloud account? =

No. By default, Kintlora runs 100% locally on your WordPress database with zero external network calls. Connecting Kintlora Cloud is completely optional.

= Which shipment tracking plugins are supported for WISMO lookup? =

Kintlora automatically reads tracking numbers from official WooCommerce Shipment Tracking, Advanced Shipment Tracking (AST), AfterShip, generic `_tracking_number` meta, and Kintlora's own built-in HPOS-compatible **Kintlora Shipment Tracking (WISMO)** metabox on WooCommerce order pages. Developers can also hook into the `kintlora_order_tracking_items` filter.

= Is it compatible with WooCommerce HPOS? =

Yes. Kintlora declares compatibility with WooCommerce High-Performance Order Storage (`custom_order_tables`) and uses `wc_get_order()` and `WC_Order` CRUD throughout.

== External services ==

This plugin works locally by default and makes no external requests unless you enter both a Store ID and Secret under **WooCommerce -> Kintlora**. When connected, sanitized return metadata (order ID, order total, currency, days since order, return window, reason, and customer note) is sent via HTTPS with HMAC-SHA256 signing to `https://api.kintlora.com/v1/agent/evaluate-return` to evaluate return policy recommendations.

* Service: Kintlora Cloud (https://kintlora.com)
* Terms of Service: https://kintlora.com/terms
* Privacy Policy: https://kintlora.com/privacy

== Screenshots ==

1. WooCommerce Admin Returns & Retention dashboard with retained cash flow summary, one-click 110% Store Credit coupon issuance, native Refund & Restock, Approve/Reject actions, and free CSV export.
2. Guest self-service Order Tracking (WISMO) and Returns Portal rendered with the [kintlora_portal] shortcode.
3. EU Directive 2023/2673 no-login two-step electronic withdrawal form rendered with the [kintlora_eu_withdrawal] shortcode.
4. WooCommerce Admin Kintlora settings page for return window, max auto-approve amount, native refund/restock options, and optional Kintlora Cloud credentials.

== Changelog ==

= 0.2.2 =
* Upgraded EU Directive 2023/2673 (Article 11a) compliance: auto-creates a dedicated "Withdraw from Contract" page on activation and adds configurable prominent entry points in the storefront footer bar, customer order emails, and My Account / Thank-You order pages (with zero login required for guests).
* Added full & partial-item selection to `[kintlora_eu_withdrawal]`, customizable localized statutory button labels (EN / DE / FR / IT / ES / NL), Article 16 exemptions (virtual/downloadable products and excluded category slugs), and tamper-evident SHA-256 audit hashes in order notes and durable-medium confirmation emails.

= 0.2.1 =
* Added live Order Status & Shipment Tracking lookup (WISMO) inside `[kintlora_portal]`, automatically reading WooCommerce Shipment Tracking, Advanced Shipment Tracking (AST), AfterShip, custom tracking meta, and a new built-in HPOS-compatible Order Tracking metabox, plus existing return/refund status display.
* Added optional native WooCommerce **Refund & Restock** action (`wc_create_refund()`) in **WooCommerce -> Kintlora Returns** with exact partial line-item tax/total calculation, automatic inventory restocking, optional payment-gateway refund opt-in, refund confirmation emails, and WC Refund ID tracking in the dashboard and CSV export.

= 0.2.0 =
* Added item-level partial return selection inside `[kintlora_portal]` with server-side pro-rated return value calculation.
* Added optional buyer self-service instant Store Credit acceptance (issues single-use email-locked `WC_Coupon` immediately within the merchant's auto-approve cap).
* Added Merchant Notification Email alerts for new returns/withdrawals, customer Approve/Reject status emails, customizable Store Credit Bonus %, Cloud Endpoint setting, and a one-click Test Cloud Connection button.

= 0.1.0 =
* Initial release: `[kintlora_portal]`, `[kintlora_eu_withdrawal]`, 110% store-credit retention dashboard, free CSV export, HPOS compatibility, duplicate-request protection, and optional Kintlora Cloud HMAC bridge.
