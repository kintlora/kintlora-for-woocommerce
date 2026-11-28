# Kintlora for WooCommerce

**Open-Source Self-Service Returns Portal, EU 2023/2673 Withdrawal Compliance & Store-Credit Retention for WooCommerce.**
No $1/ticket "Success Tax". No auto-upgrade traps. 100% own your customer data.

## Included in v0.1.0
- **Self-Service Returns Portal (`[kintlora_portal]`)**: Guest order/email lookup, configurable return window (calculated from completion date when available), and local `wp_kintlora_returns` storage.
- **EU Directive 2023/2673 Withdrawal (`[kintlora_eu_withdrawal]`)**: No-login two-step electronic withdrawal flow enforcing the statutory 14-day period, logging an order note, and sending a durable-medium confirmation email.
- **Store-Credit Retention Dashboard (`WooCommerce -> Kintlora Returns`)**: One-click **Issue 110% Credit** (`WC_Coupon` locked to the customer's email, single-use, with retained revenue tracking and email notification), Approve/Reject actions, and free CSV export.
- **WooCommerce HPOS & Open REST API**: Officially declares High-Performance Order Storage (`custom_order_tables`) compatibility and exposes `GET /wp-json/kintlora/v1/returns` for `manage_woocommerce` admins.
- **Optional Kintlora Cloud Connector (`WooCommerce -> Kintlora`)**: Works 100% locally by default (`manual_review`). When Store ID and Secret are configured, sends HMAC-SHA256 signed requests to Kintlora Cloud with a local max auto-approve amount guardrail.

## Roadmap / Not Yet Implemented in v0.1.0
The following capabilities are **not yet implemented** in `0.1.0` and are planned for upcoming releases:
- Customer-facing order status & shipment tracking lookup
- Customer photo/file uploads for damaged item verification
- Automatic WooCommerce payment-gateway refund execution when clicking **Approve** (currently updates the local return record status only)
- Duplicate submission prevention per order ID
- Admin UI fields for custom Cloud endpoint URL and store-credit bonus percentage

## Quick Start
1. Copy `kintlora-for-woocommerce` into `wp-content/plugins/` and activate it.
2. Configure rules under **WooCommerce -> Kintlora**.
3. Add `[kintlora_portal]` to your returns page and/or `[kintlora_eu_withdrawal]` to your EU withdrawal page.
4. Manage requests and issue 110% store credit under **WooCommerce -> Kintlora Returns**.
