# Kintlora for WooCommerce

**Open-Source Order Tracking (WISMO), Self-Service Returns Portal, EU 2023/2673 Withdrawal Compliance, Store-Credit Retention & Native Refund/Restock for WooCommerce.**
No $1/ticket "Success Tax". No auto-upgrade traps. 100% own your customer data.

## Included in v0.2.2
- **Full EU Directive 2023/2673 (Article 11a) Withdrawal Button (`[kintlora_eu_withdrawal]`)**: Auto-creates a dedicated "Withdraw from Contract" page on activation, displays prominent entry points in the storefront footer bar, customer order emails, and My Account / Thank-You order pages (no login required for guests), supports full or partial-item withdrawal, customizable statutory button labels (EN / DE / FR / IT / ES / NL), Article 16 exemptions (virtual/downloadable + excluded categories), SHA-256 audit hashes, and durable-medium confirmation emails.
- **Live Order Status & Shipment Tracking Lookup (WISMO) inside `[kintlora_portal]`**: Buyers look up their order by number + billing email to see order status, destination, carrier tracking numbers with clickable links (auto-reads WooCommerce Shipment Tracking, Advanced Shipment Tracking / AST, AfterShip, generic meta, and Kintlora's built-in HPOS-compatible Order Tracking metabox), plus existing return/refund status.
- **Item-Level Self-Service Returns Portal (`[kintlora_portal]`)**: Per-item & quantity partial return selection with server-side pro-rated value calculation, already-refunded quantity awareness, configurable return window (from completion date), and duplicate-request protection.
- **Instant Self-Service Store Credit Acceptance**: Eligible buyers (within your Max Auto-Approve Amount) can accept an instant bonus store credit coupon (`WC_Coupon` single-use, email-locked) directly inside `[kintlora_portal]` without waiting for manual review.
- **Optional Native WooCommerce Refund & Restock (`wc_create_refund()`)**: Process partial or full native WooCommerce refunds directly from **WooCommerce -> Kintlora Returns**, automatically restocking exact returned SKU quantities, optionally triggering supported payment-gateway refunds (Stripe, PayPal, etc.), emailing refund confirmation, and recording the WooCommerce Refund ID in both the dashboard and CSV export.
- **Merchant & Customer Notifications**: Automatic merchant email alerts for new returns/withdrawals, plus customer emails on instant store credit, Approve, Refund, and Reject.
- **WooCommerce HPOS, Free CSV Export & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, exposes `GET /wp-json/kintlora/v1/returns`, and includes a one-click **Test Cloud Connection** button under **WooCommerce -> Kintlora**.

## Roadmap / Upcoming
- Customer photo/file uploads and multimodal AI damage verification (Kintlora Cloud Pro)
- One-click Chargeback Evidence PDF packs & Shopify multi-platform adapter

## Quick Start
1. Copy `kintlora-for-woocommerce` into `wp-content/plugins/` and activate it.
2. Configure return window, max auto-approve amount, credit bonus %, native refund/restock preferences, and notification email under **WooCommerce -> Kintlora**.
3. Add `[kintlora_portal]` to your Order Tracking / Returns page and/or `[kintlora_eu_withdrawal]` to your EU withdrawal page.
4. Enter carrier tracking numbers in the **Kintlora Shipment Tracking (WISMO)** metabox on any WooCommerce order (or keep using WooCommerce Shipment Tracking / AST / AfterShip).
5. Manage requests, issue store credit, or execute **Refund & Restock** under **WooCommerce -> Kintlora Returns**.
