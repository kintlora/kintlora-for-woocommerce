# Kintlora for WooCommerce

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/kintlora-for-woocommerce?label=WordPress.org)](https://wordpress.org/plugins/kintlora-for-woocommerce/)
[![WordPress Plugin Active Installs](https://img.shields.io/wordpress/plugin/installs/kintlora-for-woocommerce)](https://wordpress.org/plugins/kintlora-for-woocommerce/)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

Let shoppers track a shipment, return one item or request an EU withdrawal without creating an account. Review requests, restock items, refund orders and offer store credit in WooCommerce. The core plugin runs on your WordPress site without a Kintlora account.

[Install from WordPress.org](https://wordpress.org/plugins/kintlora-for-woocommerce/) · [Try the demo store](https://wp-demo.kintlora.com/returns/) · [Product guide](https://kintlora.com/products/woocommerce-returns)

## Quick start

1. With WooCommerce active, install **Kintlora for WooCommerce** from **Plugins → Add New**.
2. Under **WooCommerce → Kintlora**, set the return window, refund options and notification email. Automatic approval starts off. Enable it and instant credit to let eligible shoppers accept a coupon. A 10% bonus gives them 110% of the return value.
3. Add `[kintlora_portal]` to your tracking and returns page. Check the EU withdrawal page created on activation or use `[kintlora_eu_withdrawal]`.
4. Enter tracking details on an order or use a supported shipment tracking extension. Manage requests under **WooCommerce → Kintlora Returns**.

## Optional integrations

- **[Postlora for WooCommerce](https://wordpress.org/plugins/postlora-for-woocommerce/)** answers verified order questions independently. With both plugins active, shoppers can select items and confirm a return in chat. Your store’s rules control eligibility and credit.
- **[Kintlora Returns Cloud](https://kintlora.com/products/woocommerce-returns#pricing)** checks policies, drafts replies and prepares evidence PDFs for manual submission to Stripe or PayPal. Free includes 10 monthly evaluations and one watermark-free PDF preview. Paid plans add unlimited PDFs and early access to AI photo review. Agency adds white-label exports.

### Connect once per store

1. In [WooCommerce stores](https://kintlora.com/console/stores), add or select your site. Enable Returns Cloud, Postlora Managed AI or both. Each has its own plan.
2. For a new connection, select **Connect WordPress** and paste the key once under **WooCommerce → Kintlora connection**. If already connected, refresh the connection.
3. Run **Test Cloud Connection** under **WooCommerce → Kintlora**. If Postlora setup is pending, use **Retry setup** in the store directory.

Disconnecting WordPress revokes the shared connection. Cloud data and subscriptions are managed separately. To remove Returns evaluation logs and trigger cleanup of private review photos, choose **Disable Returns** in the console.

## Local features and compatibility

- Buyers can attach up to five damage photos per return. Each file uses the store’s WordPress upload limit. With the buyer’s consent, the store keeps the original files privately for up to 30 days. Under **WooCommerce → Kintlora Returns**, select a numbered photo to open the original. Connected stores can sync return evidence to a Cloud dispute PDF. Eligible paid stores can assess review copies together in one Cloud AI evaluation during early access. Larger originals stay at full resolution in the store when the buyer agrees to share them.

- **EU 2023/2673 14-Day Reference Clock & Technical Readiness Check**: Live UTC-based 14-day reference refund clock badges on unresolved EU withdrawals (Art. 13(3) / § 357 Abs. 4 BGB retention-right aware), plus an embedded compliance readiness checklist in **WooCommerce -> Kintlora** with one-click page creation/repair (and a neutral disabled state for non-EU stores).
- **Enriched Printable Audit Receipts & German (`de_DE`) Localization**: Audit PDFs now include structured Store Credit coupon codes & bonus values as well as itemized WooCommerce Refund settlement breakdowns (items subtotal, EU outbound shipping refunded, restocking fee, net refund) with an explicit non-VAT-invoice disclaimer, alongside full `.pot` / `de_DE` translation bundles.
- **Cryptographic REST API Order Ownership Verification**: All order lookup, return submission, instant store-credit, and EU withdrawal REST endpoints enforce ownership proof inside `permission_callback` (logged-in order owner / `manage_woocommerce`, WooCommerce secret `order_key` email link, or a single-use 6-digit email OTP exchanged for a short-lived scope-bound `access_token`), with zero account login required for guests.
- **Full EU Directive 2023/2673 (Article 11a / § 356a BGB) Withdrawal Button (`[kintlora_eu_withdrawal]`)**: Auto-creates a dedicated "Withdraw from Contract" page on activation, displays prominent entry points in the storefront footer bar, customer order emails (with verified order-key link), and My Account / Thank-You order pages (no login required for guests), supports full or partial-item withdrawal, optional full-order outbound shipping refund, customizable statutory button labels (EN / DE / FR / IT / ES / NL), Article 16 exemptions, SHA-256 audit hashes, durable-medium confirmation emails, and **one-click printable / Save-as-PDF Audit Receipts**.
- **Live Order Status & Shipment Tracking Lookup (WISMO) inside `[kintlora_portal]`**: Buyers verify ownership via their logged-in account, verified order link, or a one-time 6-digit email code to see order status, destination, carrier tracking numbers with clickable links (auto-reads WooCommerce Shipment Tracking, Advanced Shipment Tracking / AST, AfterShip, generic meta, and Kintlora's built-in HPOS-compatible Order Tracking metabox), plus existing return/refund status.
- **Item-Level Self-Service Returns Portal (`[kintlora_portal]`)**: Per-item & quantity partial return selection with server-side pro-rated value calculation, already-refunded quantity awareness, configurable return window (from completion date), optional standard-return restocking fee (always 0-fee on Store Credit and statutory EU withdrawals), automatic WooCommerce 11.3 Returns Policy page linking, and duplicate-request protection.
- **Anti-Bot & Public Form Protection**: Always-on local IP rate limiting and invisible honeypot traps on all public REST endpoints, plus optional Cloudflare Turnstile support (zero external requests unless enabled).
- **Auto-Approve** is off by default. Enable it under **WooCommerce → Kintlora** to approve eligible paid returns within your amount limit. Photo claims go to the merchant for review. Enable **Instant Self-Service Credit** as well to let eligible buyers choose a single-use, email-locked store credit coupon. The merchant issues cash refunds separately.
- **Native WooCommerce Refund & Restock (`wc_create_refund()`) — WooCommerce 11.3 Hardened**: Process partial or full native WooCommerce refunds directly from **WooCommerce -> Kintlora Returns**, with strict per-line remaining-amount clamping & proportional scaling for WooCommerce 11.3 validation, automatic SKU restocking, optional payment-gateway refunds (Stripe, PayPal, etc.), and refund confirmation emails.
- **Return Insights Analytics**: Zero-bloat dashboard breakdown of top return reasons and most-returned items/SKUs directly under **WooCommerce -> Kintlora Returns**.
- **WordPress Abilities API (WooCommerce 11.3+ MCP Standard)**: Registers read-only, least-privilege (`manage_woocommerce`) schema-validated abilities (`kintlora/lookup-order-tracking`, `kintlora/list-returns`, `kintlora/check-return-eligibility`) for the official WordPress MCP Adapter.
- **WooCommerce HPOS, Free CSV Export & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, isolates storefront/email hooks against exceptions (WC 11.2.2+ safe), exports full CSV reports for free, exposes `GET /wp-json/kintlora/v1/returns`, and connects via **WooCommerce → Kintlora connection** with one-click **Test Cloud Connection** under **WooCommerce → Kintlora**.

## Roadmap

Stripe Connect dispute automation and payment risk alerts are in development. Shopify support is planned for a later phase. See the [public roadmap](https://kintlora.com/products/woocommerce-returns#roadmap) for current availability.
