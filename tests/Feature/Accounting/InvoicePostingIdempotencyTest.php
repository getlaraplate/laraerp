<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\ERP\Casts\InvoiceDirection;
use Modules\ERP\Casts\InvoiceType;
use Modules\ERP\Models\Company;
use Modules\ERP\Models\DeliveryNote;
use Modules\ERP\Models\DeliveryNoteLine;
use Modules\ERP\Models\FiscalYear;
use Modules\ERP\Models\Invoice;
use Modules\ERP\Models\Item;
use Modules\ERP\Models\JournalEntry;
use Modules\ERP\Models\StockMovement;
use Modules\ERP\Models\Warehouse;
use Modules\ERP\Services\Accounting\InvoicePostingService;
use Modules\ERP\Services\Inventory\DeliveryNoteInventoryService;
use Modules\ERP\Services\Inventory\StockMovementService;

uses(RefreshDatabase::class);

function postingIdempotencyCompany(string $slug): Company
{
    $company = Company::query()->create([
        'slug' => $slug,
        'name' => 'Posting Idempotency Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    FiscalYear::query()->create([
        'company_id' => $company->id,
        'year' => (int) now()->format('Y'),
        'start_date' => now()->startOfYear()->toDateString(),
        'end_date' => now()->endOfYear()->toDateString(),
    ]);

    return $company;
}

it('posts an invoice once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-invoice');

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Consulting',
        'quantity' => 1,
        'unit_price' => 100,
    ]);

    $invoice->posted_at = now()->toImmutable();
    app(InvoicePostingService::class)->post($invoice);

    $concurrent_caller = Invoice::query()->findOrFail($invoice->id);
    $concurrent_caller->posted_at = now()->toImmutable();
    app(InvoicePostingService::class)->post($concurrent_caller);

    $persisted = Invoice::query()->findOrFail($invoice->id);

    expect(JournalEntry::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($persisted->journal_entry_id)->not->toBeNull()
        ->and($persisted->journal_entry_id)->toBe($invoice->journal_entry_id);
});

it('posts delivery note inventory once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-ddt');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Main WH',
        'code' => 'MAIN',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Widget',
        'sku' => 'WID-1',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 10, '2.0000');

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'DDT-IDEM-1',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 3,
    ]);

    $note->posted_at = now()->toImmutable();
    app(DeliveryNoteInventoryService::class)->postInventory($note);

    $concurrent_caller = DeliveryNote::query()->findOrFail($note->id);
    $concurrent_caller->posted_at = now()->toImmutable();
    app(DeliveryNoteInventoryService::class)->postInventory($concurrent_caller);

    $note_movements = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
        ->count();

    expect($note_movements)->toBe(1)
        ->and(DeliveryNote::query()->findOrFail($note->id)->inventory_posted_at)->not->toBeNull();
});
