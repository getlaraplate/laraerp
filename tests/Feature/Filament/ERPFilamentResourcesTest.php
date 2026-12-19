<?php

declare(strict_types=1);

use Filament\Schemas\Schema;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\ERP\Filament\Resources\Accounts\AccountResource;
use Laraplate\ERP\Filament\Resources\BankAccounts\BankAccountResource;
use Laraplate\ERP\Filament\Resources\BankStatements\BankStatementResource;
use Laraplate\ERP\Filament\Resources\Companies\CompanyResource;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\Actions\DeliveryNotePostingActions;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\DeliveryNoteResource;
use Laraplate\ERP\Filament\Resources\DocumentSequences\DocumentSequenceResource;
use Laraplate\ERP\Filament\Resources\FiscalPeriods\Actions\FiscalPeriodActions;
use Laraplate\ERP\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use Laraplate\ERP\Filament\Resources\FiscalYears\Actions\FiscalYearActions;
use Laraplate\ERP\Filament\Resources\FiscalYears\FiscalYearResource;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use Laraplate\ERP\Filament\Resources\Items\ItemResource;
use Laraplate\ERP\Filament\Resources\JournalEntries\Actions\JournalEntryActions;
use Laraplate\ERP\Filament\Resources\JournalEntries\JournalEntryResource;
use Laraplate\ERP\Filament\Resources\Movements\MovementResource;
use Laraplate\ERP\Filament\Resources\Parties\PartyResource;
use Laraplate\ERP\Filament\Resources\PartnerPools\PartnerPoolResource;
use Laraplate\ERP\Filament\Resources\PaymentRequests\PaymentRequestResource;
use Laraplate\ERP\Filament\Resources\PaymentRuns\PaymentRunResource;
use Laraplate\ERP\Filament\Resources\Payments\PaymentResource;
use Laraplate\ERP\Filament\Resources\PaymentTerms\PaymentTermResource;
use Laraplate\ERP\Filament\Resources\PriceLists\PriceListResource;
use Laraplate\ERP\Filament\Resources\Projects\ProjectResource;
use Laraplate\ERP\Filament\Resources\Quotations\QuotationResource;
use Laraplate\ERP\Filament\Resources\ReturnOrders\ReturnOrderResource;
use Laraplate\ERP\Filament\Resources\SalesOrders\Actions\SalesOrderAmendmentActions;
use Laraplate\ERP\Filament\Resources\Sites\SiteResource;
use Laraplate\ERP\Filament\Resources\StockLevels\StockLevelResource;
use Laraplate\ERP\Filament\Resources\SupplierReturns\SupplierReturnResource;
use Laraplate\ERP\Filament\Resources\Tasks\TaskResource;
use Laraplate\ERP\Filament\Resources\TaxCodes\TaxCodeResource;
use Laraplate\ERP\Filament\Resources\VatRegister\VatRegisterResource;
use Laraplate\ERP\Filament\Resources\VatSettlements\VatSettlementResource;
use Laraplate\ERP\Filament\Resources\Warehouses\WarehouseResource;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DocumentSequence;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Movement;
use Laraplate\ERP\Models\PartnerPool;
use Laraplate\ERP\Models\PaymentRequest;
use Laraplate\ERP\Models\Site;
use Laraplate\ERP\Models\Task;
use Laraplate\ERP\Models\TaxCode;

uses(RefreshDatabase::class);

it('registers Filament pages for companies', function (): void {
    $pages = CompanyResource::getPages();

    expect($pages)
        ->toHaveKey('index')
        ->and($pages)->toHaveKey('create')
        ->and($pages)->toHaveKey('edit');
});

it('disallows editing and deleting locked projects via resource gates', function (): void {
    $project = new Laraplate\ERP\Models\Project;
    $project->setAttribute('locked_at', now());

    expect(ProjectResource::canEdit($project))->toBeFalse()
        ->and(ProjectResource::canDelete($project))->toBeFalse();
});

it('binds company resource to Company model', function (): void {
    expect(CompanyResource::getModel())->toBe(Company::class);
});

it('defines delivery note post and unpost actions', function (): void {
    expect(DeliveryNotePostingActions::post()->getName())->toBe('post')
        ->and(DeliveryNotePostingActions::unpost()->getName())->toBe('unpost');
});

it('defines sales order amendment action', function (): void {
    expect(SalesOrderAmendmentActions::amend()->getName())->toBe('amend');
});

it('registers Filament pages for tax codes', function (): void {
    $pages = TaxCodeResource::getPages();

    expect($pages)
        ->toHaveKey('index')
        ->and($pages)->toHaveKey('create')
        ->and($pages)->toHaveKey('edit');
});

it('binds tax code resource to TaxCode model', function (): void {
    expect(TaxCodeResource::getModel())->toBe(TaxCode::class);
});

it('registers Filament pages for accounts', function (): void {
    expect(AccountResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(AccountResource::getModel())->toBe(Account::class);
});

it('registers Filament pages for journal entries including view', function (): void {
    expect(JournalEntryResource::getPages())->toHaveKeys(['index', 'create', 'view', 'edit'])
        ->and(JournalEntryResource::getModel())->toBe(JournalEntry::class);
});

it('registers journal-only cash movement pages without an edit route', function (): void {
    expect(MovementResource::getPages())->toHaveKeys(['index', 'create', 'view'])
        ->and(MovementResource::getPages())->not->toHaveKey('edit')
        ->and(MovementResource::getModel())->toBe(Movement::class);
});

it('registers partner pool pages and model', function (): void {
    expect(PartnerPoolResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(PartnerPoolResource::getModel())->toBe(PartnerPool::class);
});

it('registers payment request pages and model', function (): void {
    expect(PaymentRequestResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(PaymentRequestResource::getModel())->toBe(PaymentRequest::class);
});

it('registers site pages and model', function (): void {
    expect(SiteResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(SiteResource::getModel())->toBe(Site::class);
});

it('registers task pages and model', function (): void {
    expect(TaskResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(TaskResource::getModel())->toBe(Task::class);
});

it('defines journal entry reverse action', function (): void {
    expect(JournalEntryActions::reverse()->getName())->toBe('reverse');
});

it('disallows editing posted journal entries via resource gate', function (): void {
    $draft = new JournalEntry(['posted_at' => null]);
    $posted = new JournalEntry(['posted_at' => now()]);

    expect(JournalEntryResource::canEdit($draft))->toBeTrue()
        ->and(JournalEntryResource::canEdit($posted))->toBeFalse();
});

it('registers Filament pages for fiscal years', function (): void {
    expect(FiscalYearResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(FiscalYearResource::getModel())->toBe(FiscalYear::class);
});

it('defines fiscal year close action', function (): void {
    expect(FiscalYearActions::close()->getName())->toBe('close_year');
});

it('registers Filament pages for fiscal periods', function (): void {
    expect(FiscalPeriodResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(FiscalPeriodResource::getModel())->toBe(FiscalPeriod::class);
});

it('defines fiscal period close and reopen actions', function (): void {
    expect(FiscalPeriodActions::close()->getName())->toBe('close_period')
        ->and(FiscalPeriodActions::reopen()->getName())->toBe('reopen_period');
});

it('registers Filament pages for document sequences', function (): void {
    expect(DocumentSequenceResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(DocumentSequenceResource::getModel())->toBe(DocumentSequence::class);
});

it('configures erp resource forms and tables without throwing', function (): void {
    $resources = [
        CompanyResource::class,
        WarehouseResource::class,
        StockLevelResource::class,
        ItemResource::class,
        GoodsReceiptResource::class,
        DeliveryNoteResource::class,
        SupplierReturnResource::class,
        ReturnOrderResource::class,
        BankAccountResource::class,
        AccountResource::class,
        BankStatementResource::class,
        DocumentSequenceResource::class,
        FiscalPeriodResource::class,
        FiscalYearResource::class,
        MovementResource::class,
        PartyResource::class,
        PartnerPoolResource::class,
        PaymentRunResource::class,
        PaymentRequestResource::class,
        PaymentResource::class,
        PaymentTermResource::class,
        PriceListResource::class,
        ProjectResource::class,
        SiteResource::class,
        QuotationResource::class,
        TaxCodeResource::class,
        TaskResource::class,
        VatRegisterResource::class,
        VatSettlementResource::class,
    ];

    $livewire = $this->createStub(HasTable::class);

    foreach ($resources as $resource_class) {
        expect($resource_class::form(Schema::make()))->toBeInstanceOf(Schema::class);

        $table = Table::make($livewire);
        $table->query(fn () => $resource_class::getModel()::query());
        $resource_class::table($table);

        expect($table->getQuery())->not->toBeNull();
    }
});
