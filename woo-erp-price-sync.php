<?php
/**
 * Plugin Name: Woo ERP Price & Stock Sync
 * Description: Automated SKU-based product price and inventory synchronization from an external ERP REST API into WooCommerce.
 * Version: 1.2.0
 * Author: Mohammad Kermani
 * Requires PHP: 8.0
 * Requires at least: 6.2
 * License: MIT
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-sync-logger.php';

final class Woo_ERP_Price_Sync {
    private const CRON_HOOK = 'woo_erp_price_sync_cron';
    private const OPTION_ENDPOINT = 'woo_erp_sync_endpoint';
    private const OPTION_API_KEY = 'woo_erp_sync_api_key';

    private Woo_ERP_Sync_Logger $logger;

    public function __construct() {
        $this->logger = new Woo_ERP_Sync_Logger();

        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);

        add_action(self::CRON_HOOK, [$this, 'run_sync']);
        add_action('rest_api_init', [$this, 'register_manual_trigger_route']);
    }

    public function activate(): void {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'hourly', self::CRON_HOOK);
        }
    }

    public function deactivate(): void {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    public function register_manual_trigger_route(): void {
        register_rest_route('woo-erp-sync/v1', '/run', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle_manual_trigger'],
            'permission_callback' => static fn(): bool => current_user_can('manage_woocommerce'),
        ]);
    }

    public function handle_manual_trigger(\WP_REST_Request $request): \WP_REST_Response {
        $dry_run = (bool) $request->get_param('dry_run');
        $summary = $this->run_sync($dry_run);

        return new \WP_REST_Response($summary, 200);
    }

    /**
     * Fetch latest ERP pricing payload and update matching WooCommerce products by SKU.
     *
     * @return array<string, mixed>
     */
    public function run_sync(bool $dry_run = false): array {
        $endpoint = defined('WOO_ERP_SYNC_ENDPOINT')
            ? (string) WOO_ERP_SYNC_ENDPOINT
            : (string) get_option(self::OPTION_ENDPOINT, '');

        $api_key = defined('WOO_ERP_SYNC_API_KEY')
            ? (string) WOO_ERP_SYNC_API_KEY
            : (string) get_option(self::OPTION_API_KEY, '');

        if ($endpoint === '' || !function_exists('wc_get_product_id_by_sku')) {
            return ['status' => 'skipped', 'reason' => 'Missing endpoint or WooCommerce inactive'];
        }

        $response = wp_remote_get(esc_url_raw($endpoint), [
            'timeout' => 20,
            'headers' => [
                'Accept'        => 'application/json',
                'Authorization' => $api_key !== '' ? 'Bearer ' . $api_key : '',
            ],
        ]);

        if (is_wp_error($response)) {
            $this->logger->error('ERP request failed: ' . $response->get_error_message());
            return ['status' => 'error', 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $items = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code !== 200 || !is_array($items)) {
            $this->logger->error(sprintf('Unexpected ERP response (HTTP %d).', $code));
            return ['status' => 'error', 'http_code' => $code];
        }

        $updated = 0;
        $skipped = 0;

        foreach ($items as $item) {
            $sku = isset($item['sku']) ? sanitize_text_field((string) $item['sku']) : '';
            $price = isset($item['regular_price']) ? wc_format_decimal($item['regular_price']) : '';
            $stock = isset($item['stock_quantity']) ? (int) $item['stock_quantity'] : null;

            if ($sku === '' || $price === '') {
                $skipped++;
                continue;
            }

            $product_id = wc_get_product_id_by_sku($sku);
            if (!$product_id) {
                $skipped++;
                continue;
            }

            $product = wc_get_product($product_id);
            if (!$product) {
                $skipped++;
                continue;
            }

            if (!$dry_run) {
                $product->set_regular_price($price);
                if ($stock !== null) {
                    $product->set_manage_stock(true);
                    $product->set_stock_quantity(max(0, $stock));
                    $product->set_stock_status($stock > 0 ? 'instock' : 'outofstock');
                }
                $product->save();
            }

            $updated++;
        }

        $summary = [
            'status'  => 'ok',
            'dry_run' => $dry_run,
            'updated' => $updated,
            'skipped' => $skipped,
        ];

        $this->logger->info('Sync completed', $summary);
        return $summary;
    }
}

new Woo_ERP_Price_Sync();
