# Kintlora for WooCommerce

**Open-Source Self-Service Returns Portal, EU 2023/2673 Withdrawal Compliance & Store-Credit Retention for WooCommerce.**
No $1/ticket "Success Tax". No auto-upgrade traps. 100% own your customer data.

## Included in v0.2.0
- **Item-Level Self-Service Returns Portal (`[kintlora_portal]`)**: Guest order/email lookup, per-item & quantity partial return selection with server-side pro-rated value calculation, configurable return window (from completion date), and duplicate-request protection.
- **Instant Self-Service Store Credit Acceptance**: Eligible buyers (within your Max Auto-Approve Amount) can accept an instant bonus store credit coupon (`WC_Coupon` single-use, email-locked) directly inside `[kintlora_portal]` without waiting for manual review.
- **EU Directive 2023/2673 Withdrawal (`[kintlora_eu_withdrawal]`)**: No-login two-step electronic withdrawal flow enforcing the statutory 14-day period, logging an order note with UTC timestamp, and sending a durable-medium confirmation email.
- **Merchant & Customer Notifications**: Automatic merchant email alerts for new returns/withdrawals, plus customer emails on instant store credit, Approve, and Reject.
- **Store-Credit Retention Dashboard (`WooCommerce -> Kintlora Returns`)**: Displays returned items & value, one-click configurable bonus store credit coupon issuance, Approve/Reject actions, retained cash flow tracking, and free CSV export.
- **WooCommerce HPOS, Open REST API & Cloud Connection Check**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility, exposes `GET /wp-json/kintlora/v1/returns`, and includes a one-click **Test Cloud Connection** button under **WooCommerce -> Kintlora**.

## Roadmap / Not Yet Implemented in v0.2.0
- Customer-facing order status & shipment tracking lookup
- Customer photo/file uploads for damaged item verification
- Automatic WooCommerce payment-gateway refund execution on Approve (Approve updates the local return status only)

## Quick Start
1. Copy `kintlora-for-woocommerce` into `wp-content/plugins/` and activate it.
2. Configure return window, max auto-approve amount, credit bonus %, and notification email under **WooCommerce -> Kintlora**.
3. Add `[kintlora_portal]` to your returns page and/or `[kintlora_eu_withdrawal]` to your EU withdrawal page.
4. Manage requests and track retained cash flow under **WooCommerce -> Kintlora Returns**.
