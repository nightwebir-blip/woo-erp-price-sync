# Woo ERP Price & Stock Sync

A lightweight, strict-typed WordPress/WooCommerce plugin for synchronizing product prices and inventory levels from an external ERP REST API by SKU.

## Key Features
- **SKU-Based Matching:** Updates WooCommerce `regular_price`, `stock_quantity`, and `stock_status` safely via official CRUD methods (`WC_Product`).
- **Scheduled & On-Demand Runs:** Runs hourly via WP-Cron and exposes an authenticated REST endpoint (`POST /wp-json/woo-erp-sync/v1/run`) supporting `?dry_run=1`.
- **Structured Audit Logging:** Writes sync summaries and errors directly to WooCommerce Logs (`WooCommerce -> Status -> Logs -> woo-erp-price-sync`).
- **Security First:** Enforces `manage_woocommerce` capability checks, strict input sanitization, and optional `wp-config.php` constants for credentials.

## Configuration
Define credentials in `wp-config.php` (recommended):

```php
define('WOO_ERP_SYNC_ENDPOINT', '<ERP_API_ENDPOINT>');
define('WOO_ERP_SYNC_API_KEY', '<BEARER_TOKEN>');
```

## Expected API Payload
```json
[
  {
    "sku": "PRD-1042",
    "regular_price": "149.00",
    "stock_quantity": 24
  }
]
```

## Manual Dry Run
Send an authenticated `POST` request to `/wp-json/woo-erp-sync/v1/run?dry_run=1` using a WordPress Application Password with `manage_woocommerce` privileges.

## License
MIT
