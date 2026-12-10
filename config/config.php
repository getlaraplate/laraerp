<?php

declare(strict_types=1);

return [
    'name' => 'ERP',
    // Trusted model/table => database connection mapping for entrypoints without route model binding.
    // Frozen: native modules share one schema on one connection. Add no entries.
    // See docs/database-connection-affinity-audit.md.
    'model_connections' => [],
    'einvoice' => [
        // Total timeout in seconds of one HTTP call to the e-invoice provider (connect timeout is fixed at 5 s).
        // The submission job runs the provider calls with a 85 s job timeout: keep this well below it.
        'http_timeout_seconds' => max(1, (int) env('ERP_EINVOICE_HTTP_TIMEOUT_SECONDS', 20)),
        'driver' => env('ERP_EINVOICE_DRIVER', 'stub'),
        // Minutes after which `erp:einvoice:refresh-statuses` re-dispatches `SubmitEInvoiceJob` for a submission
        // still `Queued` (lost job, queue outage). Safe: the job claims the row atomically and is unique per submission.
        'requeue_queued_after_minutes' => max(1, (int) env('ERP_EINVOICE_REQUEUE_QUEUED_AFTER_MINUTES', 30)),
        'aruba' => [
            'base_url' => env('ERP_EINVOICE_ARUBA_BASE_URL'),
            'auth_base_url' => env('ERP_EINVOICE_ARUBA_AUTH_BASE_URL'),
            'upload_path' => env('ERP_EINVOICE_ARUBA_UPLOAD_PATH', '/services/invoice/upload'),
            'notifications_path' => env('ERP_EINVOICE_ARUBA_NOTIFICATIONS_PATH', '/api/v2/invoices-out/notifications'),
            'submit_path' => env('ERP_EINVOICE_ARUBA_SUBMIT_PATH', '/services/invoice/upload'),
            'status_path' => env('ERP_EINVOICE_ARUBA_STATUS_PATH', '/api/v2/invoices-out/notifications'),
            'token' => env('ERP_EINVOICE_ARUBA_TOKEN'),
            'username' => env('ERP_EINVOICE_ARUBA_USERNAME'),
            'password' => env('ERP_EINVOICE_ARUBA_PASSWORD'),
            'signature_credential' => env('ERP_EINVOICE_ARUBA_SIGNATURE_CREDENTIAL'),
            'signature_domain' => env('ERP_EINVOICE_ARUBA_SIGNATURE_DOMAIN'),
            'sender_piva' => env('ERP_EINVOICE_ARUBA_SENDER_PIVA'),
            'skip_extra_schema' => env('ERP_EINVOICE_ARUBA_SKIP_EXTRA_SCHEMA', false),
            'dry_run' => env('ERP_EINVOICE_ARUBA_DRY_RUN', false),
            'callback_api_key' => env('ERP_EINVOICE_ARUBA_CALLBACK_API_KEY'),
        ],
    ],
    'banking' => [
        // Lines iterated per chunk when a bank statement is imported (the whole import is one transaction).
        'import_chunk_size' => max(1, (int) env('ERP_BANKING_IMPORT_CHUNK_SIZE', 500)),
    ],
    'reports' => [
        // Rows per page of the stock valuation screen. The totals cover the whole filtered set; the CSV export streams every row.
        'page_size' => max(1, (int) env('ERP_REPORTS_PAGE_SIZE', 100)),
    ],
    'stock_reservation' => [
        // Minutes a soft reservation holds stock back before it lapses (`expires_at = now + soft_ttl`).
        // Read by whoever creates the soft hold (e.g. a checkout), not by the expiry sweep, which only
        // closes rows whose `expires_at` has already passed (`erp:stock-reservations:expire`, hourly).
        // Keep it well above the payment window so a slow payment cannot lose its hold mid-flight.
        'soft_ttl' => max(1, (int) env('ERP_STOCK_RESERVATION_SOFT_TTL', 1440)),
    ],
    'payment_requests' => [
        'driver' => env('ERP_PAYMENT_REQUEST_DRIVER', 'stub'),
        'providers' => [
            'stub' => ['callback_api_key' => env('ERP_PAYMENT_REQUEST_STUB_CALLBACK_API_KEY')],
        ],
    ],
];
