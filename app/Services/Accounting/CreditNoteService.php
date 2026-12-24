<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Accounting;

use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\InvoiceLine;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;

final class CreditNoteService
{
    /**
     * Create a credit note from an existing posted invoice.
     * Copies lines from the original with quantities/amounts, does NOT post automatically.
     */
    /**
     * @param  array<int, array{quantity?: numeric-string|float, unit_price?: numeric-string|float}>|null  $line_overrides
     */
    public function createFromInvoice(Invoice $original, ?array $line_overrides = null): Invoice
    {
        return ConnectionScopedTransaction::run($original, function (ConnectionScopedModels $models) use ($original, $line_overrides): Invoice {
            if ($original->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'invoice' => ['Cannot create credit note from an unposted invoice.'],
                ]);
            }

            if ($original->invoice_type !== InvoiceType::Invoice) {
                throw ValidationException::withMessages([
                    'invoice' => ['Credit notes can only be created from regular invoices.'],
                ]);
            }

            $existing_cn_total = $this->getExistingCreditNoteTotal($models, $original);
            $original_total = $this->getInvoiceGrossTotal($models, $original);
            $remaining = round((float) $original_total - (float) $existing_cn_total, 4);

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => ['This invoice has already been fully credited.'],
                ]);
            }

            $credit_note = $models->query(Invoice::class)->create([
                'company_id' => $original->company_id,
                'party_id' => $original->party_id,
                'direction' => $original->direction,
                'invoice_type' => InvoiceType::CreditNote->value,
                'credited_invoice_id' => $original->id,
                'currency' => $original->currency,
                'notes' => 'Credit note for invoice ' . ($original->reference ?? '#' . $original->id),
            ]);

            $original_lines = $models->query(InvoiceLine::class)
                ->where('invoice_id', (int) $original->id)
                ->orderBy('line_no')
                ->get();

            $line_no = 1;

            foreach ($original_lines as $original_line) {
                $quantity = $line_overrides[$original_line->id]['quantity']
                    ?? (string) $original_line->quantity;
                $unit_price = $line_overrides[$original_line->id]['unit_price']
                    ?? (string) $original_line->unit_price;

                if ((float) $quantity <= 0) {
                    continue;
                }

                $models->query(InvoiceLine::class)->create([
                    'invoice_id' => $credit_note->id,
                    'line_no' => $line_no++,
                    'description' => $original_line->description,
                    'quantity' => $quantity,
                    'unit_price' => $unit_price,
                    'tax_code_id' => $original_line->tax_code_id,
                    'sales_order_line_id' => $original_line->sales_order_line_id,
                ]);
            }

            if ($line_no === 1) {
                throw ValidationException::withMessages([
                    'lines' => ['Credit note must have at least one line with quantity > 0.'],
                ]);
            }

            return $credit_note;
        });
    }

    /**
     * Validate that the credit note total does not exceed the remaining creditable amount.
     */
    public function validateCreditNoteTotal(Invoice $credit_note, ?ConnectionScopedModels $models = null): void
    {
        if ($credit_note->credited_invoice_id === null) {
            return;
        }

        $models ??= ConnectionScopedModels::for($credit_note);
        $original = $models->query(Invoice::class)->withoutGlobalScopes()->whereKey((int) $credit_note->credited_invoice_id)->firstOrFail();
        $original_total = (float) $this->getInvoiceGrossTotal($models, $original);
        $existing_cn_total = (float) $this->getExistingCreditNoteTotal($models, $original, (int) $credit_note->id);
        $cn_total = (float) $this->getInvoiceGrossTotal($models, $credit_note);

        if (round($existing_cn_total + $cn_total, 4) > round($original_total, 4)) {
            throw ValidationException::withMessages([
                'total' => ['Credit note total exceeds remaining creditable amount.'],
            ]);
        }
    }

    private function getInvoiceGrossTotal(ConnectionScopedModels $models, Invoice $invoice): string
    {
        $lines = $models->query(InvoiceLine::class)
            ->where('invoice_id', (int) $invoice->id)
            ->get();

        $total = 0.0;

        foreach ($lines as $line) {
            $line_net = (float) $line->quantity * (float) $line->unit_price;
            $line_tax = 0.0;

            if ($line->tax_rate !== null) {
                $line_tax = round($line_net * (float) $line->tax_rate / 100, 4);
            }
            $total += $line_net + $line_tax;
        }

        return number_format(round($total, 4), 4, '.', '');
    }

    private function getExistingCreditNoteTotal(ConnectionScopedModels $models, Invoice $original, ?int $exclude_id = null): string
    {
        $query = $models->query(Invoice::class)->withoutGlobalScopes()
            ->where('credited_invoice_id', (int) $original->id)
            ->where('invoice_type', InvoiceType::CreditNote->value)
            ->whereNotNull('journal_entry_id');

        if ($exclude_id !== null) {
            $query->where('id', '!=', $exclude_id);
        }

        $cn_ids = $query->pluck('id')->all();

        if (empty($cn_ids)) {
            return '0.0000';
        }

        $total = 0.0;

        foreach ($cn_ids as $cn_id) {
            $cn = $models->query(Invoice::class)->withoutGlobalScopes()->whereKey($cn_id)->first();

            if ($cn !== null) {
                $total += (float) $this->getInvoiceGrossTotal($models, $cn);
            }
        }

        return number_format(round($total, 4), 4, '.', '');
    }
}
