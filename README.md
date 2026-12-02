# Kintlora for WooCommerce

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/kintlora-for-woocommerce?label=WordPress.org)](https://wordpress.org/plugins/kintlora-for-woocommerce/)
[![WordPress Plugin Active Installs](https://img.shields.io/wordpress/plugin/installs/kintlora-for-woocommerce)](https://wordpress.org/plugins/kintlora-for-woocommerce/)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

**Open-Source Order Tracking (WISMO), Self-Service Returns Portal, EU 2023/2673 Withdrawal Compliance, Store-Credit Retention, Native Refund/Restock & WordPress Abilities API (WC 11.3 MCP) for WooCommerce.**
No $1/ticket "Success Tax". No auto-upgrade traps. Zero plugin bloat (no Action Scheduler cron spam). 100% own your customer data — and stop losing non-refundable Stripe/PayPal processing fees on avoidable cash refunds.

**[Install from WordPress.org →](https://wordpress.org/plugins/kintlora-for-woocommerce/)**

## Included in v0.2.5
- **EU 2023/2673 14-Day Reference Clock & Technical Readiness Check**: Live UTC-based 14-day reference refund clock badges on unresolved EU withdrawals (Art. 13(3) / § 357 Abs. 4 BGB retention-right aware), plus an embedded compliance readiness checklist in **WooCommerce -> Kintlora** with one-click page creation/repair (and a neutral disabled state for non-EU stores).
- **Enriched Printable Audit Receipts & German (`de_DE`) Localization**: Audit PDFs now include structured Store Credit coupon codes & bonus values as well as itemized WooCommerce Refund settlement breakdowns (items subtotal, EU outbound shipping refunded, restocking fee, net refund) with an explicit non-VAT-invoice disclaimer, alongside full `.pot` / `de_DE` translation bundles.
- **Cryptographic REST API Order Ownership Verification**: All order lookup, return submission, instant store-credit, and EU withdrawal REST endpoints enforce ownership proof inside `permission_callback` (logged-in order owner / `manage_woocommerce`, WooCommerce secret `order_key` email link, or a single-use 6-digit email OTP exchanged for a short-lived scope-bound `access_token`), with zero account login required for guests.
- **Full EU Directive 2023/2673 (Article 11a / § 356a BGB) Withdrawal Button (`[kintlora_eu_withdrawal]`)**: Auto-creates a dedicated "Withdraw from Contract" page on activation, displays prominent entry points in the storefront footer bar, customer order emails (with verified order-key link), and My Account / Thank-You order pages (no login required for guests), supports full or partial-item withdrawal, optional full-order outbound shipping refund, customizable statutory button labels (EN / DE / FR / IT / ES / NL), Article 16 exemptions, SHA-256 audit hashes, durable-medium confirmation emails, and **one-click printable / Save-as-PDF Audit Receipts**.
- **Live Order Status & Shipment Tracking Lookup (WISMO) inside `[kintlora_portal]`**: Buyers verify ownership via their logged-in account, verified order link, or a one-time 6-digit email code to see order status, destination, carrier tracking numbers with clickable links (auto-reads WooCommerce Shipment Tracking, Advanced Shipment Tracking / AST, AfterShip, generic meta, and Kintlora's built-in HPOS-compatible Order Tracking metabox), plus existing return/refund status.
- **Item-Level Self-Service Returns Portal (`[kintlora_portal]`)**: Per-item & quantity partial return selection with server-side pro-rated value calculation, already-refunded quantity awareness, configurable return window (from completion date), optional standard-return restocking fee (always 0-fee on Store Credit and statutory EU withdrawals), automatic WooCommerce 11.3 Returns Policy page linking, and duplicate-request protection.
- **Anti-Bot & Public Form Protection**: Always-on local IP rate limiting and invisible honeypot traps on all public REST endpoints, plus optional Cloudflare Turnstile support (zero external requests unless enabled).
- **Instant Self-Service Store Credit Acceptance**: Eligible buyers (within your Max Auto-Approve Amount) can accept an instant bonus store credit coupon (`WC_Coupon` single-use, email-locked) directly inside `[kintlora_portal]` without waiting for manual review — retaining both product revenue and non-refundable Stripe/PayPal processing fees.
- **Native WooCommerce Refund & Restock (`wc_create_refund()`) — WooCommerce 11.3 Hardened**: Process partial or full native WooCommerce refunds directly from **WooCommerce -> Kintlora Returns**, with strict per-line remaining-amount clamping & proportional scaling for WooCommerce 11.3 validation, automatic SKU restocking, optional payment-gateway refunds (Stripe, PayPal, etc.), and refund confirmation emails.
- **Return Insights Analytics**: Zero-bloat dashboard breakdown of top return reasons and most-returned items/SKUs directly under **WooCommerce -> Kintlora Returns**.
- **WordPress Abilities API (WooCommerce 11.3+ MCP Standard)**: Registers read-only, least-privilege (`manage_woocommerce`) schema-validated abilities (`kintlora/lookup-order-tracking`, `kintlora/list-returns`, `kintlora/check-return-eligibility`) for the official WordPress MCP Adapter.
- **WooCommerce HPOS, Free CSV Export & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, isolates storefront/email hooks against exceptions (WC 11.2.2+ safe), exports full CSV reports for free, exposes `GET /wp-json/kintlora/v1/returns`, and includes a one-click **Test Cloud Connection** button under **WooCommerce -> Kintlora**.

## Roadmap / Upcoming
- Customer photo/file uploads and multimodal AI damage verification (Kintlora Cloud Pro)
- One-click Chargeback Evidence PDF packs & Shopify multi-platform adapter

## Quick Start
1. **Install from WordPress.org (Recommended):** Go to **Plugins -> Add New** in your WordPress admin, search for **Kintlora for WooCommerce**, and click **Install Now** → **Activate** (or download from [wordpress.org/plugins/kintlora-for-woocommerce](https://wordpress.org/plugins/kintlora-for-woocommerce/)).
2. Configure return window, max auto-approve amount, credit bonus %, native refund/restock preferences, and notification email under **WooCommerce -> Kintlora**.
3. Add `[kintlora_portal]` to your Order Tracking / Returns page and/or `[kintlora_eu_withdrawal]` to your EU withdrawal page.
4. Enter carrier tracking numbers in the **Kintlora Shipment Tracking (WISMO)** metabox on any WooCommerce order (or keep using WooCommerce Shipment Tracking / AST / AfterShip).
5. Manage requests, issue store credit, or execute **Refund & Restock** under **WooCommerce -> Kintlora Returns**.
