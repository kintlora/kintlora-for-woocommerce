=== Kintlora – Returns, Store Credit & EU Withdrawal for WooCommerce ===
Contributors: kintlora
Tags: returns, refund, store credit, eu withdrawal, order tracking
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 0.2.11
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce returns portal, refunds, store credit, order tracking, and EU 2023/2673 withdrawal button (Widerrufsbutton) with audit PDFs.

== Description ==

Shoppers can track a shipment, return individual items and request an EU withdrawal without creating an account. Handle refunds, restocking and store credit in WooCommerce. The plugin works locally without a Kintlora account.

What you can do in WooCommerce

* **Order Status & Shipment Tracking Lookup (WISMO) inside `[kintlora_portal]`**: Buyers verify ownership via their logged-in account, verified order link, or a one-time 6-digit email code to see live order status, destination, carrier tracking numbers with clickable tracking links (auto-reads WooCommerce Shipment Tracking, Advanced Shipment Tracking / AST, AfterShip, custom meta, or Kintlora's built-in HPOS order tracking metabox), and any existing return/refund status.
* **Item-Level Partial Returns Portal (`[kintlora_portal]`)**: Per-item and quantity selection with server-side pro-rated valuation, configurable return window counted from completion date, optional restocking/return fee on standard cash refunds (never applied to store credit or statutory EU withdrawals), automatic WooCommerce 11.3 Returns Policy page link, already-refunded quantity awareness, and duplicate-request protection.
* **Instant Self-Service & Admin Store Credit (`WC_Coupon`)**: Enable Auto-Approve and Instant Self-Service Credit to let eligible buyers claim a single-use, email-locked coupon within your amount limit. Merchants can also issue credit from **WooCommerce -> Kintlora Returns**.
* **Native WooCommerce Refund & Restock (`wc_create_refund()`) — WooCommerce 11.3 Hardened**: Process full or partial native WooCommerce refunds directly from **WooCommerce -> Kintlora Returns**, with strict per-line remaining refundable amount clamping for WooCommerce 11.3, automatic inventory restocking, optional full-order EU outbound shipping refund, optional payment-gateway refunds (Stripe, PayPal, etc.), confirmation emails, and WC Refund ID tracking.
* **Full EU Directive 2023/2673 (Article 11a / § 356a BGB) Withdrawal Button / Widerrufsbutton (`[kintlora_eu_withdrawal]`)**: Auto-creates a dedicated withdrawal page on activation, adds prominent entry points in the storefront footer bar, customer order emails, and My Account / Thank-You pages, includes a built-in Technical Readiness Check card (with one-click page creation/repair) and UTC 14-day reference refund clock badges (Art. 13(3) / § 357 Abs. 4 BGB retention-right aware), supports guest no-login partial-item withdrawals, customizable localized statutory button labels (EN / DE / FR / IT / ES / NL), Article 16 exemptions, SHA-256 audit hashes, durable-medium confirmation emails, and **one-click printable / Save-as-PDF Audit Receipts** (with coupon code and refund settlement breakdown).
* **Built-In Anti-Bot Protection & Return Insights**: Always-on local IP rate limiting and hidden honeypot fields on all public endpoints, optional Cloudflare Turnstile verification, and lightweight dashboard analytics showing top return reasons and most-returned items.
* **WordPress Abilities API (WooCommerce 11.3+ MCP Standard)**: Registers read-only, least-privilege (`manage_woocommerce`) schema-validated abilities (`kintlora/lookup-order-tracking`, `kintlora/list-returns`, `kintlora/check-return-eligibility`) compatible with the official WordPress MCP Adapter.
* **WooCommerce HPOS, Free CSV Export & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, isolates storefront/email hooks against runtime exceptions (WC 11.2.2+ safe), exports full CSV reports for free, and exposes `GET /wp-json/kintlora/v1/returns`.
* **Optional Kintlora Returns Cloud**: Check return policies, draft multilingual replies and prepare Stripe or PayPal evidence PDFs for manual submission. Free includes 10 evaluations per month and one watermark-free PDF preview. Paid plans include unlimited PDFs and early access to AI damage photo checks. Agency adds white-label PDFs.

Buyers can attach up to five JPEG, PNG or WebP photos per return. Each file uses your WordPress upload limit. With consent, your store keeps originals privately for up to 30 days. Open a numbered photo under WooCommerce → Kintlora Returns to review it. Deactivating the plugin removes local photos. Connected merchants can choose Stripe or PayPal and select Sync Cloud dispute PDF to review the evidence.

== Installation ==

1. Upload the `kintlora-for-woocommerce` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin (requires WooCommerce 8.0+).
3. Configure your return window, limits, and native refund/restock options under **WooCommerce -> Kintlora**.
4. Add `[kintlora_portal]` to your Returns / Order Tracking page and/or `[kintlora_eu_withdrawal]` to your EU Withdrawal page.
5. Manage requests, issue store credit, or run native **Refund & Restock** under **WooCommerce -> Kintlora Returns**.
6. Optional. In [WooCommerce stores](https://kintlora.com/console/stores), select your store and enable Returns Cloud. For a new connection, choose **Connect WordPress** and enter the key under **WooCommerce → Kintlora connection**. Reuse the same connection if Postlora Managed AI is already enabled.

== Frequently Asked Questions ==

= Does this plugin require a Kintlora Cloud account? =

No. By default, Kintlora runs 100% locally on your WordPress database with zero external network calls. Connecting Kintlora Cloud is completely optional.

= Can shoppers start a return in Postlora chat? =

Yes. With both plugins active, verified shoppers can select items and confirm a return in chat. Your store controls eligibility. To offer instant coupons, enable Auto-Approve and Instant Self-Service Credit. A 10% bonus gives eligible shoppers 110% of the return value.

= What happens when I disconnect WordPress? =

Disconnect WordPress revokes the shared connection for Returns Cloud and Postlora Managed AI. Cloud evidence and subscriptions remain separate. Disable Returns in the console to remove evaluation logs and trigger cleanup of Cloud review photos. Manage subscriptions on each product's billing page.

= Which shipment tracking plugins are supported for WISMO lookup? =

Kintlora automatically reads tracking numbers from official WooCommerce Shipment Tracking, Advanced Shipment Tracking (AST), AfterShip, generic `_tracking_number` meta, and Kintlora's own built-in HPOS-compatible **Kintlora Shipment Tracking (WISMO)** metabox on WooCommerce order pages. Developers can also hook into the `kintlora_order_tracking_items` filter.

= Is it compatible with WooCommerce HPOS? =

Yes. Kintlora declares compatibility with WooCommerce High-Performance Order Storage (`custom_order_tables`) and uses `wc_get_order()` and `WC_Order` CRUD throughout.

== External services ==

The following external services are optional. They are used only when you enable them.

1. **Kintlora Cloud (Optional)**: To connect this site, add it in https://kintlora.com/console/stores, enable Returns Cloud and enter its connection key in **WooCommerce -> Kintlora connection**. Kintlora for WooCommerce and Postlora use the same connection for enabled products. WordPress sends the site URL and connection key over HTTPS to https://kintlora.com/api/v1/woocommerce-stores/connection to retrieve credentials for enabled products. Existing manual Store ID and Secret configurations also work. Sanitized return metadata (order ID, order total, currency, days since order, return window, reason, and customer note) is sent via HTTPS with HMAC-SHA256 signing to `https://api.kintlora.com/v1/agent/evaluate-return` to evaluate return policy recommendations, and clicking **Test Cloud Connection** sends a signed ping request to `https://api.kintlora.com/v1/agent/ping` to verify credentials.
   When Cloud AI photo review is available, the buyer portal identifies it before upload and requires buyer consent to store review before submitting photos. The store prepares review copies for Cloud and clears unfinished selections during scheduled cleanup after one hour. Cloud uses private Cloudflare R2 storage and hosted Cloudflare Workers AI, Gemini or OpenAI inference, retaining private review copies for up to 30 days for merchant inspection in Cloud Console and embedding into Chargeback Evidence PDFs. Failed evaluations, disabling Returns or deleting the Cloud account trigger cleanup of review copies. Disconnecting WordPress alone leaves existing evidence in Cloud. The WooCommerce store also keeps the original files privately for up to 30 days. A merchant-initiated dispute sync sends the buyer, order, tracking, policy and return records to the connected Cloud account.
   * Service: Kintlora Cloud (https://kintlora.com)
   * Terms of Service: https://kintlora.com/terms
   * Privacy Policy: https://kintlora.com/privacy

2. **Cloudflare Turnstile (Optional)**: Only used when you enter both a Turnstile Site Key and Secret Key. Loads Cloudflare's Turnstile widget script (`https://challenges.cloudflare.com/turnstile/v0/api.js`) on public portal/withdrawal forms and sends the challenge response token and visitor IP to `https://challenges.cloudflare.com/turnstile/v0/siteverify` to verify human submissions.
   * Service: Cloudflare Turnstile (https://www.cloudflare.com/products/turnstile/)
   * Terms of Service: https://www.cloudflare.com/website-terms/
   * Privacy Policy: https://www.cloudflare.com/privacypolicy/

== Screenshots ==

1. WooCommerce returns dashboard with item-level requests, photo review, store credit, native refunds, restocking and audit receipts.
2. Guest self-service Order Tracking (WISMO), item-level partial return selection with pro-rated value, and up to 5 private buyer damage photo uploads rendered via `[kintlora_portal]`.
3. Example of a single-use store credit coupon tied to the buyer’s email address. The merchant chooses the bonus.
4. EU Directive 2023/2673 (Art. 11a / § 356a BGB) no-login two-step electronic withdrawal flow rendered via `[kintlora_eu_withdrawal]`.
5. Durable-medium EU withdrawal confirmation displaying the immutable SHA-256 audit hash and exact UTC timestamp.
6. Sample Returns Cloud evidence pack for manual submission, with policy, communication history and a buyer photo. White-label exports are available on Agency.

== Changelog ==

= 0.2.11 =
* Clarifies the WordPress.org plugin title, short description, and directory tags to highlight returns portal, refunds, store credit, order tracking, and EU 2023/2673 withdrawal button (Widerrufsbutton) support.

= 0.2.10 =
* Hardens the shared WooCommerce store connection: uses a plugin-specific `Kintlora_Returns_Store_Connection` class, supports pausing/resuming legacy manual credentials on disconnect, and preserves existing active connection status when an invalid replacement key is submitted.
* Organizes legacy manual Cloud credential fields cleanly under **WooCommerce -> Kintlora** with clearer connection status hints.
* Refreshes WordPress.org plugin icons, banners, screenshot previews, readme copy, and German (`de_DE`) translations.

= 0.2.9 =
* Adds shared WooCommerce store connection under **WooCommerce -> Kintlora connection** so one connection key configures both Kintlora Returns Cloud and Postlora Managed AI (with manual Store ID and Secret fallback preserved).
* Updates Cloud Console store links and dispute evidence redirect paths to `/console/stores` and `/console/returns/disputes/`.

= 0.2.8 =
* Fixes responsive layout of the WooCommerce -> Kintlora Returns admin dashboard on narrow desktop and split-screen viewports (783px–1180px) by removing fixed table-column crushing, wrapping the table in a horizontal scroll container with explicit column minimums, and making the retained-revenue banner, Return Insights grid, and Cloud dispute sync form wrap cleanly.

= 0.2.7 =
* Requires buyer consent to store photo review whenever photos are attached, so merchants always receive viewable photo evidence in WooCommerce -> Kintlora Returns (even on connected paid Cloud stores).
* Updates buyer Cloud photo disclosure to reflect private 30-day Cloud evidence retention for Cloud Console inspection and embedded Chargeback Evidence PDFs.
* Preserves buyer consent checkbox state when adding or removing multiple photos and polishes photo thumbnail cards in WooCommerce -> Kintlora Returns.

= 0.2.6 =
* Adds a merchant Auto-Approve switch under WooCommerce -> Kintlora. It defaults to off. When enabled, eligible paid returns can be approved within the configured amount limit. Photo claims go to the merchant for review.
* Supports up to five photos per return, with private 30-day previews in WooCommerce when the buyer agrees to share them with the store.
* Adds buyer-language Cloud replies and optional damage-photo assessments on paid connected stores.
* Adds merchant-initiated WooCommerce order and return evidence sync to Cloud dispute PDFs.
* Preserves manual returns when hosted text evaluation is unavailable and surfaces photo review errors.


= 0.2.5 =
* Added EU Directive 2023/2673 & Art. 13 14-day reference refund clock badges on unresolved EU withdrawal requests in **WooCommerce -> Kintlora Returns** (calculated from UTC `declared_at` with Art. 13(3) / § 357 Abs. 4 BGB physical-goods retention guidance).
* Added an embedded **EU 2023/2673 (§ 356a BGB) Technical Readiness Check** card inside the EU settings section (with a secure POST + nonce one-click **Create / Repair Page** action, neutral disabled state for non-EU stores, and open >14d EU withdrawal counter).
* Upgraded the printable **Audit PDF Receipt** and returns table: issuing Store Credit coupons or processing native WooCommerce refunds now persists structured resolution metadata (coupon code, bonus %, items subtotal, EU outbound shipping refunded, restocking fee deducted, net refund, restock & gateway flags) without overwriting existing EU SHA-256 audit hashes, displays the coupon code in the dashboard Status column, and includes an explicit non-VAT-invoice audit disclaimer.
* Added complete German (`de_DE`) translation files (`languages/kintlora-for-woocommerce.pot`, `.po`, and `.mo`) and declared `Domain Path: /languages`.

= 0.2.4 =
* Security hardening: replaced `__return_true` on all order-access, return-submission, instant-credit, and EU withdrawal REST API endpoints with cryptographic ownership verification in `permission_callback` (authenticated order owner / `manage_woocommerce`, WooCommerce secret `order_key`, single-use 6-digit email OTP exchanged for a short-lived scope-bound `access_token`, and single-use `accept_token`).
* Added `POST /kintlora/v1/verification/send` with uniform non-enumerating responses, per-IP rate limiting, per-order cooldowns, and hourly caps for guest email verification (keeping `[kintlora_portal]` and `[kintlora_eu_withdrawal]` 100% accessible without requiring account creation or login).
* Hardened rate-limit IP resolution in `Kintlora_Security::get_client_ip()` to default strictly to `REMOTE_ADDR`, switched outbound HTTP calls to `wp_safe_remote_post()` with URL validation, added CSV formula-injection escaping, moved audit receipt styles to an enqueued stylesheet, standardized all transients/parameters to the `kintlora_` prefix, eliminated dynamic SQL string interpolation in Abilities queries, and stripped `kintlora_key` from the browser URL bar after load.

= 0.2.3 =
* Added built-in anti-bot protection across all public REST endpoints: local per-IP transient rate limiting, invisible honeypot fields on `[kintlora_portal]` and `[kintlora_eu_withdrawal]`, and optional Cloudflare Turnstile verification (disabled by default with zero external requests).
* Hardened `wc_create_refund()` for WooCommerce 11.3 strict line-item refund validation (clamps per-line remaining net & tax amounts and proportionally scales line totals whenever prior refunds or fees reduce the remaining cap) and isolated all storefront/email/account hooks with `Throwable` guards (WooCommerce 11.2.2+ safe).
* Added optional full-order EU outbound shipping refund for statutory EU 2023/2673 withdrawals, optional restocking/return fee deduction for standard cash refunds (strictly exempting store credit and statutory EU withdrawals), and automatic WooCommerce 11.3 native Refund & Returns Policy page linking.
* Added lightweight Return Insights analytics (top return reasons and most-returned items) and one-click printable / Save-as-PDF durable-medium Audit Receipts (with SHA-256 verification hash and WISMO shipment evidence) in **WooCommerce -> Kintlora Returns**.
* Added WordPress Abilities API support (WooCommerce 11.3+ MCP Adapter standard), registering read-only least-privilege abilities (`kintlora/lookup-order-tracking`, `kintlora/list-returns`, `kintlora/check-return-eligibility`).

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
