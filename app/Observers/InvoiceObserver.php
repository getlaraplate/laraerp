<?php

declare(strict_types=1);

namespace Laraplate\ERP\Observers;

use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Services\Accounting\InvoicePostingService;

final readonly class InvoiceObserver
{
    public function __construct(
        private InvoicePostingService $invoice_posting_service,
    ) {}

    public function saving(Invoice $invoice): void
    {
        if (! $invoice->exists || ! $invoice->isDirty('posted_at')) {
            return;
        }

        if ($invoice->posted_at === null && $invoice->getOriginal('posted_at') !== null) {
            $this->invoice_posting_service->unpost($invoice);

            return;
        }

        if ($invoice->posted_at !== null && $invoice->getOriginal('posted_at') === null) {
            $this->invoice_posting_service->post($invoice);
        }
    }
}
