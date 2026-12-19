<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Casts\ProjectStatus;
use Laraplate\ERP\Casts\QuoteStatus;
use Laraplate\ERP\Casts\SalesOrderLineStatus;
use Laraplate\ERP\Casts\SalesOrderStatus;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DocumentSequence;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\Project;
use Laraplate\ERP\Models\Quotation;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Services\Accounting\DocumentNumberAllocator;
use Laraplate\ERP\Services\SalesOrders\SalesOrderAmendmentService;
use Laraplate\ERP\Services\SalesOrders\SalesOrderEvasionService;

uses(RefreshDatabase::class);

it('creates sales order tables', function (): void {
    $schema = DB::connection((string) config('database.default'))->getSchemaBuilder();

    expect($schema->hasTable(ERPTables::SalesOrders->value))->toBeTrue()
        ->and($schema->hasTable(ERPTables::SalesOrderLines->value))->toBeTrue();
});

it('persists a sales order with lines', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-co',
        'name' => 'SO Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Draft,
    ]);

    $order->lines()->create([
        'name' => 'Widget',
        'qty_ordered' => 2,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    expect($order->lines)->toHaveCount(1)
        ->and($order->status)->toBe(SalesOrderStatus::Draft);
});

it('allocates sales order document numbers with gap_allowed like quotations', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-seq',
        'name' => 'SO Seq',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $allocator = new DocumentNumberAllocator;

    expect($allocator->next($company, DocumentType::SalesOrder, 0))->toBe('00001')
        ->and($allocator->next($company, DocumentType::SalesOrder, 0))->toBe('00002');

    $row = DocumentSequence::query()->withoutGlobalScopes()
        ->where('company_id', $company->id)
        ->where('document_type', DocumentType::SalesOrder)
        ->firstOrFail();

    expect((bool) $row->gap_allowed)->toBeTrue();
});

it('rejects a sales order linked to a quotation for another party', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-val',
        'name' => 'SO Val',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party_one = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'One',
    ]);

    $party_two = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Two',
    ]);

    $quotation = Quotation::query()->create([
        'company_id' => $company->id,
        'party_id' => $party_one->id,
        'currency' => 'EUR',
        'status' => QuoteStatus::Draft,
        'version' => 0,
    ]);

    expect(fn (): SalesOrder => SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party_two->id,
        'quotation_id' => $quotation->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Draft,
    ]))->toThrow(ValidationException::class);
});

it('locks quotation when sales order is confirmed', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-lock-q',
        'name' => 'SO Lock Q',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $quotation = Quotation::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => QuoteStatus::Draft,
        'version' => 0,
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'quotation_id' => $quotation->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Draft,
    ]);

    $order->update(['status' => SalesOrderStatus::Confirmed]);

    expect($quotation->fresh()?->isLocked())->toBeTrue();
});

it('locks a bound project when the sales order becomes operational', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-lock-project',
        'name' => 'SO Lock Project',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Project buyer',
        'is_customer' => true,
    ]);
    $project = Project::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'name' => 'Bound project',
        'status' => ProjectStatus::Active,
        'valid_from' => now(),
    ]);
    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'project_id' => $project->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Draft,
    ]);

    $order->update(['status' => SalesOrderStatus::Confirmed]);
    $locked_project = $project->fresh();

    expect($locked_project->isLocked())->toBeTrue()
        ->and(fn () => $locked_project->update(['name' => 'Changed']))
        ->toThrow(ValidationException::class)
        ->and(fn () => $locked_project->delete())
        ->toThrow(ValidationException::class);
});

it('rejects header field changes on confirmed sales orders', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-lock-h',
        'name' => 'SO Lock H',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    expect(fn (): bool => $order->update(['currency' => 'USD']))->toThrow(ValidationException::class);
});

it('updates evasion quantities and locks qty_ordered after progress', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-evasion',
        'name' => 'SO Evasion',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    $line = $order->lines()->create([
        'name' => 'Widget',
        'qty_ordered' => 3,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $service = app(SalesOrderEvasionService::class);
    $service->registerDelivery($order, [$line->id => 1]);
    $service->registerInvoice($order, [$line->id => 1]);

    $line->refresh();
    $order->refresh();

    expect((string) $line->qty_delivered)->toBe('1.0000')
        ->and((string) $line->qty_invoiced)->toBe('1.0000')
        ->and($line->status)->toBe(SalesOrderLineStatus::PartiallyEvased)
        ->and($order->status)->toBe(SalesOrderStatus::PartiallyEvased);

    expect(fn (): bool => $line->update(['qty_ordered' => 5]))->toThrow(ValidationException::class);
});

it('creates a draft amendment from a confirmed order with remaining quantities only', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-amend',
        'name' => 'SO Amend',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    $line_full = $order->lines()->create([
        'name' => 'Fully delivered',
        'qty_ordered' => 2,
        'qty_delivered' => 2,
        'qty_invoiced' => 2,
        'status' => SalesOrderLineStatus::FullyEvased,
    ]);

    $line_partial = $order->lines()->create([
        'name' => 'Partially delivered',
        'qty_ordered' => 5,
        'qty_delivered' => 2,
        'qty_invoiced' => 1,
        'status' => SalesOrderLineStatus::PartiallyEvased,
    ]);

    $service = app(SalesOrderAmendmentService::class);
    $amendment = $service->amend($order);

    expect($amendment->amends_sales_order_id)->toBe($order->id)
        ->and($amendment->status)->toBe(SalesOrderStatus::Draft)
        ->and($amendment->reference)->not->toBeNull()
        ->and($amendment->lines)->toHaveCount(1)
        ->and($amendment->lines->first()?->name)->toBe($line_partial->name)
        ->and((string) $amendment->lines->first()?->qty_ordered)->toBe('3.0000')
        ->and((string) $amendment->lines->first()?->qty_delivered)->toBe('0.0000')
        ->and((string) $amendment->lines->first()?->qty_invoiced)->toBe('0.0000');

    expect((string) $line_full->fresh()?->qty_ordered)->toBe('2.0000');
});

it('rejects amendment when order is not confirmed or partially evased', function (): void {
    $company = Company::query()->create([
        'slug' => 'so-amend-draft',
        'name' => 'SO Amend Draft',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Draft,
    ]);

    $order->lines()->create([
        'name' => 'Widget',
        'qty_ordered' => 1,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $service = app(SalesOrderAmendmentService::class);

    expect(fn () => $service->amend($order))->toThrow(ValidationException::class);
});
