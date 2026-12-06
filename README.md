# Kintlora for WooCommerce

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/kintlora-for-woocommerce?label=WordPress.org)](https://wordpress.org/plugins/kintlora-for-woocommerce/)
[![WordPress Plugin Active Installs](https://img.shields.io/wordpress/plugin/installs/kintlora-for-woocommerce)](https://wordpress.org/plugins/kintlora-for-woocommerce/)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

**Open-Source Order Tracking (WISMO), Self-Service Returns Portal, EU 2023/2673 Withdrawal Compliance, Store-Credit Retention, Native Refund/Restock & WordPress Abilities API (WC 11.3 MCP) for WooCommerce.**
No $1/ticket "Success Tax". No auto-upgrade traps. Zero plugin bloat (no Action Scheduler cron spam). 100% own your customer data — and stop losing non-refundable Stripe/PayPal processing fees on avoidable cash refunds.

**[Install from WordPress.org →](https://wordpress.org/plugins/kintlora-for-woocommerce/)** · **[Live Interactive Demo (No Signup) →](https://wp.demo.kintlora.com/returns/)** · **[Watch 60s Walkthrough →](https://youtu.be/Ob0hb_lUpAg)**

<p>
  <a href="https://youtu.be/Ob0hb_lUpAg">
    <img src="https://img.youtube.com/vi/Ob0hb_lUpAg/maxresdefault.jpg" alt="Watch the 60-second Kintlora for WooCommerce walkthrough" width="680" />
  </a>
</p>

## Included in v0.2.8

- Buyers can attach up to five damage photos per return. Each file uses the store’s WordPress upload limit. With the buyer’s consent, the store keeps the original files privately for up to 30 days. Under **WooCommerce → Kintlora Returns**, select a numbered photo to open the original. Connected stores can sync return evidence to a Cloud dispute PDF. Paid connections can assess review copies together in one Cloud AI evaluation. Larger originals stay at full resolution in the store when the buyer agrees to share them.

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
- **WooCommerce HPOS, Free CSV Export & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, isolates storefront/email hooks against exceptions (WC 11.2.2+ safe), exports full CSV reports for free, exposes `GET /wp-json/kintlora/v1/returns`, and includes a one-click **Test Cloud Connection** button under **WooCommerce -> Kintlora**.

## Optional Kintlora Cloud & Roadmap
- **Live on [Kintlora Cloud](https://kintlora.com/products/woocommerce-returns)**: Hosted AI damage-photo triage, 30-day private Cloud photo inspection, and 1-click white-label Stripe / WooPayments / PayPal Chargeback Evidence PDFs with embedded buyer photos (Free tier includes 10 monthly evaluations + 1 watermark-free dispute PDF).
- **Upcoming**: Shopify multi-platform adapter & cross-store return abuse risk signals.

## Quick Start
1. **Install from WordPress.org (Recommended):** Go to **Plugins -> Add New** in your WordPress admin, search for **Kintlora for WooCommerce**, and click **Install Now** → **Activate** (or download from [wordpress.org/plugins/kintlora-for-woocommerce](https://wordpress.org/plugins/kintlora-for-woocommerce/)).
2. Configure the return window, Auto-Approve switch and amount limit, credit bonus, refund preferences, and notification email under **WooCommerce → Kintlora**.
3. Add `[kintlora_portal]` to your Order Tracking / Returns page and/or `[kintlora_eu_withdrawal]` to your EU withdrawal page.
4. Enter carrier tracking numbers in the **Kintlora Shipment Tracking (WISMO)** metabox on any WooCommerce order (or keep using WooCommerce Shipment Tracking / AST / AfterShip).
5. Manage requests, issue store credit, or execute **Refund & Restock** under **WooCommerce -> Kintlora Returns**.
