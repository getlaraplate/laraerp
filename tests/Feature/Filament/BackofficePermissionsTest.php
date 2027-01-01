<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laraplate\Core\Filament\Support\UndeclaredComponents;
use Laraplate\Core\Models\Permission;
use Laraplate\Core\Models\Place;
use Laraplate\Core\Models\Role;
use Laraplate\Core\Support\PermissionName;
use Laraplate\Core\Tests\Support\BackofficeBrowser;
use Laraplate\Core\Tests\Support\Unattended;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Casts\PaymentRequestStatus;
use Laraplate\ERP\Casts\PaymentRunStatus;
use Laraplate\ERP\Casts\QuoteStatus;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Database\Seeders\ERPDatabaseSeeder;
use Laraplate\ERP\Filament\Pages\BalanceSheetPage;
use Laraplate\ERP\Filament\Pages\BankReconciliationPage;
use Laraplate\ERP\Filament\Pages\IncomeStatementPage;
use Laraplate\ERP\Filament\Pages\StockValuationPage;
use Laraplate\ERP\Filament\Pages\TrialBalancePage;
use Laraplate\ERP\Filament\Resources\BankStatements\Pages\EditBankStatement;
use Laraplate\ERP\Filament\Resources\Companies\Pages\EditCompany;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\Pages\EditDeliveryNote;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Pages\EditDocumentSequence;
use Laraplate\ERP\Filament\Resources\FiscalPeriods\Pages\EditFiscalPeriod;
use Laraplate\ERP\Filament\Resources\Invoices\Pages\EditInvoice;
use Laraplate\ERP\Filament\Resources\PartnerPools\Pages\EditPartnerPool;
use Laraplate\ERP\Filament\Resources\PaymentRequests\Pages\EditPaymentRequest;
use Laraplate\ERP\Filament\Resources\PaymentRuns\Pages\EditPaymentRun;
use Laraplate\ERP\Filament\Resources\PaymentRuns\PaymentRunResource;
use Laraplate\ERP\Filament\Resources\Quotations\Pages\EditQuotation;
use Laraplate\ERP\Filament\Resources\ReturnOrders\Pages\EditReturnOrder;
use Laraplate\ERP\Filament\Resources\ReturnOrders\ReturnOrderResource;
use Laraplate\ERP\Filament\Resources\SupplierReturns\Pages\EditSupplierReturn;
use Laraplate\ERP\Filament\Resources\Tasks\Pages\EditTask;
use Laraplate\ERP\Filament\Resources\VatSettlements\Pages\ListVatSettlements;
use Laraplate\ERP\Models\Activity;
use Laraplate\ERP\Models\BankAccount;
use Laraplate\ERP\Models\BankStatement;
use Laraplate\ERP\Models\BankStatementLine;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DocumentSequence;
use Laraplate\ERP\Models\Entity;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\MovementAllocation;
use Laraplate\ERP\Models\PartnerPool;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\Payment;
use Laraplate\ERP\Models\PaymentRequest;
use Laraplate\ERP\Models\PaymentRun;
use Laraplate\ERP\Models\Pivot\Presettable;
use Laraplate\ERP\Models\PoolTransaction;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Models\Quotation;
use Laraplate\ERP\Models\ReturnOrder;
use Laraplate\ERP\Models\Site;
use Laraplate\ERP\Models\StockLevel;
use Laraplate\ERP\Models\SupplierReturn;
use Laraplate\ERP\Models\Task;
use Laraplate\ERP\Models\VatSettlement;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Policies\ERPModelPolicy;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * What the backoffice asks before it opens a page of the module or offers a button, for a person whose permissions are
 * on `web`, as `permission:refresh` creates them.
 */
function erpBackofficeCompany(): Company
{
    return Company::factory()->create(['tax_id' => '01234567897']);
}

function erpBackofficeReturn(ReturnStatus $status): ReturnOrder
{
    $company = erpBackofficeCompany();

    return ReturnOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => Party::factory()->for($company)->create(['is_customer' => true])->id,
        'invoice_id' => $status === ReturnStatus::Processed ? Invoice::factory()->for($company)->create()->id : null,
        'status' => $status,
    ]);
}

function erpBackofficeSupplierReturn(ReturnStatus $status): SupplierReturn
{
    $company = erpBackofficeCompany();

    return SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => Party::factory()->for($company)->create(['is_supplier' => true])->id,
        'purchase_order_id' => $status === ReturnStatus::Processed ? PurchaseOrder::factory()->for($company)->create()->id : null,
        'status' => $status,
    ]);
}

function erpBackofficePaymentRun(PaymentRunStatus $status): PaymentRun
{
    $company = erpBackofficeCompany();

    return PaymentRun::query()->create([
        'company_id' => $company->id,
        'bank_account_id' => BankAccount::query()->create(['company_id' => $company->id, 'name' => 'Main bank', 'currency' => 'EUR'])->id,
        'execution_date' => '2026-05-10',
        'currency' => 'EUR',
        'status' => $status,
    ]);
}

function erpBackofficeStatement(): BankStatement
{
    $company = erpBackofficeCompany();

    return BankStatement::query()->create([
        'company_id' => $company->id,
        'bank_account_id' => BankAccount::query()->create(['company_id' => $company->id, 'name' => 'Main bank', 'currency' => 'EUR'])->id,
    ]);
}

function erpBackofficePaymentRequest(): PaymentRequest
{
    $company = erpBackofficeCompany();

    return PaymentRequest::query()->create([
        'company_id' => $company->id,
        'party_id' => Party::factory()->for($company)->create(['is_customer' => true])->id,
        'amount' => '42.5000',
        'currency' => 'EUR',
        'status' => PaymentRequestStatus::Draft,
        'provider_code' => 'stub',
    ]);
}

function erpBackofficeTask(): Task
{
    test()->seed(ERPDatabaseSeeder::class);
    $company = Company::query()->withoutGlobalScopes()->where('is_default', true)->firstOrFail();
    $entity = Entity::query()->withoutGlobalScopes()->where('name', 'activity')->firstOrFail();
    $activity = Activity::query()->forceCreate([
        'entity_id' => $entity->id,
        'presettable_id' => Presettable::query()->where('entity_id', $entity->id)->firstOrFail()->id,
    ]);
    $place = Place::query()->create(['address' => 'Via Roma 10', 'postcode' => '20100', 'city' => 'Milano', 'province' => 'MI', 'country' => 'IT']);
    $site = Site::query()->create(['company_id' => $company->id, 'name' => 'Customer site', 'place_id' => $place->id, 'valid_from' => '2026-01-01 00:00:00']);

    return Task::query()->create([
        'site_id' => $site->id,
        'taxonomy_id' => $activity->id,
        'valid_from' => '2026-08-01 09:00:00',
        'valid_to' => '2026-08-01 11:30:00',
    ]);
}

function erpBackofficeQuotation(): Quotation
{
    $company = erpBackofficeCompany();

    return Quotation::query()->create([
        'company_id' => $company->id,
        'party_id' => Party::factory()->for($company)->create(['is_customer' => true])->id,
        'currency' => 'EUR',
        'status' => QuoteStatus::Sent,
        'version' => 0,
    ]);
}

function erpBackofficeDeliveryNote(): DeliveryNote
{
    $company = erpBackofficeCompany();
    $delivery_note = DeliveryNote::factory()->for($company)->create();
    $delivery_note->lines()->create([
        'company_id' => $company->id,
        'item_id' => Item::factory()->for($company)->create()->id,
        'warehouse_id' => Warehouse::factory()->for($company)->create()->id,
        'quantity' => '2.0000',
    ]);

    return $delivery_note;
}

function erpBackofficeSequence(): DocumentSequence
{
    return DocumentSequence::query()->create([
        'company_id' => erpBackofficeCompany()->id,
        'document_type' => DocumentType::cases()[0]->value,
        'fiscal_year' => 2031,
        'last_number' => 7,
        'suffix' => 'A',
    ]);
}

function erpBackofficePool(): PartnerPool
{
    return PartnerPool::query()->create(['company_id' => erpBackofficeCompany()->id, 'name' => 'Partners', 'currency' => 'EUR']);
}

function erpBackofficePostedInvoice(): Invoice
{
    $invoice = Invoice::factory()->for(erpBackofficeCompany())->create(['invoice_type' => InvoiceType::Invoice]);
    $invoice->forceFill(['journal_entry_id' => JournalEntry::query()->create(['company_id' => $invoice->company_id])->id])->saveQuietly();

    return $invoice;
}

/**
 * @param  class-string<Model>  $model
 */
function erpBackofficePermission(string $model, string $operation): string
{
    return PermissionName::forClass($model, $operation);
}

it('has every resource, page and widget of the module say who may open it', function (): void {
    $panel = Filament::getPanel('admin');
    $components = array_filter(
        [...$panel->getResources(), ...$panel->getPages(), ...$panel->getWidgets()],
        static fn (string $class): bool => str_starts_with($class, 'Laraplate\\ERP\\'),
    );

    expect($components)->not->toBeEmpty()
        ->and(array_values(array_filter($components, UndeclaredComponents::contains(...))))->toBe([]);
});

it('opens a list of the module to who may read it', function (): void {
    $return_order = erpBackofficeReturn(ReturnStatus::Draft);
    $user = BackofficeBrowser::signIn($return_order);

    BackofficeBrowser::open(ReturnOrderResource::getUrl())->assertForbidden();

    BackofficeBrowser::grant($user, erpBackofficePermission(ReturnOrder::class, 'select'));

    BackofficeBrowser::open(ReturnOrderResource::getUrl())->assertOk();
});

it('opens the edit page of a record with a policy to who may update it', function (): void {
    $return_order = erpBackofficeReturn(ReturnStatus::Draft);
    $user = BackofficeBrowser::signIn($return_order, 'select');
    $url = ReturnOrderResource::getUrl('edit', ['record' => $return_order]);

    BackofficeBrowser::open($url)->assertForbidden();

    BackofficeBrowser::grant($user, erpBackofficePermission(ReturnOrder::class, 'update'));

    BackofficeBrowser::open($url)->assertOk();
});

it('answers the policy with the permissions of `web` in the backoffice, those of a role above included', function (): void {
    $return_order = erpBackofficeReturn(ReturnStatus::Draft);
    $user = BackofficeBrowser::signIn($return_order, 'select');
    $policy = resolve(ERPModelPolicy::class);
    Auth::shouldUse('admin');

    expect($policy->approve($user, $return_order))->toBeFalse();

    Unattended::run(static function () use ($user): void {
        $name = erpBackofficePermission(ReturnOrder::class, 'approve');
        Permission::findOrCreate($name, 'api');
        $above = Role::findOrCreate('head_of_returns', 'web')->givePermissionTo(Permission::findOrCreate($name, 'web'));
        $below = Role::findOrCreate('returns_desk', 'web');
        $below->forceFill(['parent_id' => $above->getKey()])->save();
        $user->assignRole($below);
    });
    $user = $user->fresh();
    Auth::shouldUse('admin');

    expect($policy->approve($user, $return_order))->toBeTrue()
        ->and($policy->complete($user, $return_order))->toBeFalse();

    Auth::shouldUse('api');

    expect($policy->approve($user, $return_order))->toBeFalse();
});

it('opens a page to who may read the records it shows', function (string $page, array $models): void {
    $user = BackofficeBrowser::signIn(new Company, 'select', 'update');

    foreach ($models as $model) {
        BackofficeBrowser::open($page::getUrl())->assertForbidden();
        BackofficeBrowser::grant($user, erpBackofficePermission($model, 'select'));
    }

    BackofficeBrowser::open($page::getUrl())->assertOk();
})->with([
    'balance sheet' => [BalanceSheetPage::class, [JournalEntry::class]],
    'income statement' => [IncomeStatementPage::class, [JournalEntry::class]],
    'trial balance' => [TrialBalancePage::class, [JournalEntry::class]],
    'stock valuation' => [StockValuationPage::class, [StockLevel::class]],
    'bank reconciliation' => [BankReconciliationPage::class, [BankStatement::class, Payment::class]],
]);

it('offers a button to who may do what it does', function (Closure $record, string $page, string $action, array $permissions): void {
    /** @var Model $record */
    $record = $record();
    $user = BackofficeBrowser::signIn($record, 'select', 'update');
    $parameters = ['record' => $record->getKey()];

    foreach ($permissions as [$model, $operation]) {
        Livewire::test($page, $parameters)->assertSuccessful()->assertActionHidden($action);
        BackofficeBrowser::grant($user, erpBackofficePermission($model, $operation));
    }

    Livewire::test($page, $parameters)->assertSuccessful()->assertActionVisible($action);
})->with([
    'approve a return' => [fn () => erpBackofficeReturn(ReturnStatus::Draft), EditReturnOrder::class, 'approve', [[ReturnOrder::class, 'approve']]],
    'complete a return' => [fn () => erpBackofficeReturn(ReturnStatus::Approved), EditReturnOrder::class, 'complete', [[ReturnOrder::class, 'complete']]],
    'cancel a return' => [fn () => erpBackofficeReturn(ReturnStatus::Approved), EditReturnOrder::class, 'cancel', [[ReturnOrder::class, 'cancel']]],
    'reverse a return' => [fn () => erpBackofficeReturn(ReturnStatus::Processed), EditReturnOrder::class, 'reverse_processed', [[ReturnOrder::class, 'reverse_processed']]],
    'credit a return' => [fn () => erpBackofficeReturn(ReturnStatus::Processed), EditReturnOrder::class, 'create_credit_note', [[ReturnOrder::class, 'create_credit_note']]],
    'approve a supplier return' => [fn () => erpBackofficeSupplierReturn(ReturnStatus::Draft), EditSupplierReturn::class, 'approve', [[SupplierReturn::class, 'approve']]],
    'complete a supplier return' => [fn () => erpBackofficeSupplierReturn(ReturnStatus::Approved), EditSupplierReturn::class, 'complete', [[SupplierReturn::class, 'complete']]],
    'cancel a supplier return' => [fn () => erpBackofficeSupplierReturn(ReturnStatus::Approved), EditSupplierReturn::class, 'cancel', [[SupplierReturn::class, 'cancel']]],
    'reverse a supplier return' => [fn () => erpBackofficeSupplierReturn(ReturnStatus::Processed), EditSupplierReturn::class, 'reverse_processed', [[SupplierReturn::class, 'reverse_processed']]],
    'debit a supplier return' => [fn () => erpBackofficeSupplierReturn(ReturnStatus::Processed), EditSupplierReturn::class, 'create_debit_note', [[SupplierReturn::class, 'create_debit_note']]],
    'export a payment run as SEPA' => [fn () => erpBackofficePaymentRun(PaymentRunStatus::Approved), EditPaymentRun::class, 'export_sepa', [[PaymentRun::class, 'export_sepa']]],
    'export a payment run as CBI' => [fn () => erpBackofficePaymentRun(PaymentRunStatus::Approved), EditPaymentRun::class, 'export_cbi_bonifici', [[PaymentRun::class, 'export_cbi_bonifici']]],
    'approve a payment run' => [fn () => erpBackofficePaymentRun(PaymentRunStatus::Draft), EditPaymentRun::class, 'approve', []],
    'cancel a payment run' => [fn () => erpBackofficePaymentRun(PaymentRunStatus::Draft), EditPaymentRun::class, 'cancel', []],
    'send a payment request' => [fn () => erpBackofficePaymentRequest(), EditPaymentRequest::class, 'send', [[PaymentRequest::class, 'send']]],
    'import a bank statement' => [fn () => erpBackofficeStatement(), EditBankStatement::class, 'import_file', [[BankStatement::class, 'import_file']]],
    'export a task' => [fn () => erpBackofficeTask(), EditTask::class, 'export_ics', [[Task::class, 'export_ics']]],
    'credit an invoice' => [fn () => erpBackofficePostedInvoice(), EditInvoice::class, 'create_credit_note', [[Invoice::class, 'insert']]],
    'split an expense' => [fn () => erpBackofficePool(), EditPartnerPool::class, 'allocate_expense', [[MovementAllocation::class, 'insert']]],
    'settle up a pool' => [fn () => erpBackofficePool(), EditPartnerPool::class, 'settle_up', [[PoolTransaction::class, 'insert']]],
    'revise a quotation' => [fn () => erpBackofficeQuotation(), EditQuotation::class, 'create_revision', [[Quotation::class, 'create_revision']]],
    'post a delivery note' => [fn () => erpBackofficeDeliveryNote(), EditDeliveryNote::class, 'post', [[DeliveryNote::class, 'post']]],
    'reset a sequence' => [fn () => erpBackofficeSequence(), EditDocumentSequence::class, 'reset', [[DocumentSequence::class, 'reset']]],
    'delete a fiscal period, which has no bin' => [fn () => FiscalPeriod::factory()->create(), EditFiscalPeriod::class, 'delete', [[FiscalPeriod::class, 'forceDelete']]],
    'link a company' => [fn () => erpBackofficeCompany(), EditCompany::class, 'linkCounterparty', []],
]);

it('shows when a delivery note was posted, and leaves the posting to its buttons', function (?string $posted_at, ?string $written): void {
    $delivery_note = erpBackofficeDeliveryNote();

    if ($posted_at !== null) {
        DeliveryNote::query()->withoutGlobalScopes()->whereKey($delivery_note->getKey())->toBase()->update(['posted_at' => $posted_at, 'inventory_posted_at' => $posted_at]);
    }

    $row = static fn (): array => (array) DeliveryNote::query()->withoutGlobalScopes()->toBase()->where('id', $delivery_note->getKey())->first(['posted_at', 'inventory_posted_at']);
    $before = $row();
    BackofficeBrowser::signIn($delivery_note, 'select', 'update');

    Livewire::test(EditDeliveryNote::class, ['record' => $delivery_note->getKey()])
        ->assertSuccessful()
        ->assertFormFieldDisabled('posted_at')
        ->set('data.posted_at', $written)
        ->set('data.notes', 'Left at the gate')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($row())->toBe($before)
        ->and(DeliveryNote::query()->withoutGlobalScopes()->whereKey($delivery_note->getKey())->value('notes'))->toBe('Left at the gate');
})->with([
    'not posted' => [null, '2026-05-10 10:00:00'],
    'posted' => ['2026-05-10 10:00:00', null],
]);

it('shows the last number of a sequence, and leaves the counter to its button', function (): void {
    $sequence = erpBackofficeSequence();
    BackofficeBrowser::signIn($sequence, 'select', 'update');

    Livewire::test(EditDocumentSequence::class, ['record' => $sequence->getKey()])
        ->assertSuccessful()
        ->assertFormFieldDisabled('last_number')
        ->set('data.last_number', 99)
        ->set('data.prefix', 'N')
        ->call('save')
        ->assertHasNoFormErrors();

    $sequence = DocumentSequence::query()->withoutGlobalScopes()->whereKey($sequence->getKey())->firstOrFail();

    expect($sequence->last_number)->toBe(7)->and($sequence->prefix)->toBe('N');
});

it('computes a VAT settlement for who may write one', function (): void {
    $user = BackofficeBrowser::signIn(new VatSettlement, 'select');

    Livewire::test(ListVatSettlements::class)->assertSuccessful()->assertActionHidden('compute_settlement');
    BackofficeBrowser::grant($user, erpBackofficePermission(VatSettlement::class, 'insert'));
    Livewire::test(ListVatSettlements::class)->assertActionHidden('compute_settlement');
    BackofficeBrowser::grant($user, erpBackofficePermission(VatSettlement::class, 'update'));
    Livewire::test(ListVatSettlements::class)->assertActionVisible('compute_settlement');
});

it('writes nothing when a button that is not offered is pressed all the same', function (): void {
    $return_order = erpBackofficeReturn(ReturnStatus::Draft);
    $user = BackofficeBrowser::signIn($return_order, 'select', 'update');
    $url = ReturnOrderResource::getUrl('edit', ['record' => $return_order]);

    BackofficeBrowser::press(BackofficeBrowser::snapshot(BackofficeBrowser::open($url)->assertOk()), 'approve');

    expect(ReturnOrder::query()->withoutGlobalScopes()->whereKey($return_order->getKey())->value('status'))->toBe(ReturnStatus::Draft);

    BackofficeBrowser::grant($user, erpBackofficePermission(ReturnOrder::class, 'cancel'));
    BackofficeBrowser::press(BackofficeBrowser::snapshot(BackofficeBrowser::open($url)->assertOk()), 'cancel')->assertOk();

    expect(ReturnOrder::query()->withoutGlobalScopes()->whereKey($return_order->getKey())->value('status'))->toBe(ReturnStatus::Cancelled);
});

it('leaves a payment run as it is once who opened it may not update it any more', function (): void {
    $payment_run = erpBackofficePaymentRun(PaymentRunStatus::Draft);
    $user = BackofficeBrowser::signIn($payment_run, 'select', 'update');
    $snapshot = BackofficeBrowser::snapshot(BackofficeBrowser::open(PaymentRunResource::getUrl('edit', ['record' => $payment_run]))->assertOk());
    Unattended::run(static fn () => $user->roles()->where('name', 'like', 'operator_%')->firstOrFail()->revokePermissionTo(erpBackofficePermission(PaymentRun::class, 'update')));

    BackofficeBrowser::press($snapshot, 'approve');

    expect(PaymentRun::query()->withoutGlobalScopes()->whereKey($payment_run->getKey())->value('status'))->toBe(PaymentRunStatus::Draft);
});

it('reconciles a line of a statement for who may update the line', function (string $method, array $permissions): void {
    $statement = erpBackofficeStatement();
    $line = BankStatementLine::query()->create([
        'company_id' => $statement->company_id,
        'bank_statement_id' => $statement->id,
        'booked_at' => '2026-05-10',
        'amount_doc' => '100.0000',
        'currency_doc' => 'EUR',
        'amount_local' => '100.0000',
        'currency_local' => 'EUR',
        'fx_rate' => '1.00000000',
    ]);
    $user = BackofficeBrowser::signIn($statement, 'select');
    BackofficeBrowser::grant($user, erpBackofficePermission(Payment::class, 'select'));
    $page = static fn () => Livewire::test(BankReconciliationPage::class)->assertSuccessful()->set('data.bank_statement_line_id', (int) $line->id);

    foreach ($permissions as [$model, $operation]) {
        $page()->call($method)->assertForbidden();
        BackofficeBrowser::grant($user, erpBackofficePermission($model, $operation));
    }

    // The form is not complete: who may gets as far as its rules.
    $page()->call($method)->assertHasErrors();
})->with([
    'match' => ['matchSelected', [[BankStatementLine::class, 'update']]],
    'match with a difference' => ['matchWithDifference', [[BankStatementLine::class, 'update'], [JournalEntry::class, 'insert']]],
    'ignore' => ['ignoreSelected', [[BankStatementLine::class, 'update']]],
]);
