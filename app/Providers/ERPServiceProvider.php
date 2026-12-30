<?php

declare(strict_types=1);

namespace Laraplate\ERP\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Laraplate\Core\Import\Support\EntityImporterRegistry;
use Laraplate\Core\Overrides\ModuleServiceProvider;
use Laraplate\Core\Privacy\PersonalDataMap;
use Laraplate\Core\Privacy\PersonalDataRegistry;
use Laraplate\Core\Privacy\PersonalDataStrategy;
use Laraplate\Core\Services\Crud\DomainActionRegistry;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\ERP\Console\ExpireStockReservationsCommand;
use Laraplate\ERP\Contracts\ChartOfAccountsProvider;
use Laraplate\ERP\Contracts\CurrencyConverter;
use Laraplate\ERP\Contracts\EInvoiceProvider;
use Laraplate\ERP\Contracts\PaymentRequestProvider;
use Laraplate\ERP\Import\ItemImporter;
use Laraplate\ERP\Import\PartyImporter;
use Laraplate\ERP\Import\Services\ExternalCashMovementImportService;
use Laraplate\ERP\Import\Services\ExternalExpenseAllocationService;
use Laraplate\ERP\Listeners\GuardCounterpartyDeletion;
use Laraplate\ERP\Listeners\GuardOrganisationalCounterparty;
use Laraplate\ERP\Models\BankStatement;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DocumentSequence;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\PaymentRequest;
use Laraplate\ERP\Models\PaymentRun;
use Laraplate\ERP\Models\Quotation;
use Laraplate\ERP\Models\ReturnOrder;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SupplierReturn;
use Laraplate\ERP\Models\Task;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Policies\ERPModelPolicy;
use Laraplate\ERP\Services\Accounting\ChartOfAccountsInstaller;
use Laraplate\ERP\Services\Accounting\DocumentNumberAllocator;
use Laraplate\ERP\Services\Accounting\DocumentSequenceResetService;
use Laraplate\ERP\Services\Accounting\FiscalCalendarInstaller;
use Laraplate\ERP\Services\Accounting\FiscalPeriodCloser;
use Laraplate\ERP\Services\Accounting\InvoiceDeliveryNoteValidationService;
use Laraplate\ERP\Services\Accounting\InvoicePostingService;
use Laraplate\ERP\Services\Accounting\ItalianCoaProvider;
use Laraplate\ERP\Services\Accounting\JournalPostingService;
use Laraplate\ERP\Services\Banking\BankReconciliationService;
use Laraplate\ERP\Services\Banking\BankStatementCsvImporter;
use Laraplate\ERP\Services\Banking\BankStatementImportService;
use Laraplate\ERP\Services\Cash\CashBalanceService;
use Laraplate\ERP\Services\Cash\MovementPostingService;
use Laraplate\ERP\Services\Company\ErpCompanySettings;
use Laraplate\ERP\Services\Currency\DatabaseCurrencyConverter;
use Laraplate\ERP\Services\DomainActions\ErpDomainActionRegistrar;
use Laraplate\ERP\Services\EInvoice\ArubaEInvoiceProvider;
use Laraplate\ERP\Services\EInvoice\EInvoiceSubmissionService;
use Laraplate\ERP\Services\EInvoice\FatturaPaEInvoiceProvider;
use Laraplate\ERP\Services\EInvoice\StubEInvoiceProvider;
use Laraplate\ERP\Services\Inventory\DeliveryNoteCogsJournalService;
use Laraplate\ERP\Services\Inventory\DeliveryNoteInventoryService;
use Laraplate\ERP\Services\Inventory\GoodsReceiptInventoryService;
use Laraplate\ERP\Services\Inventory\StockMovementService;
use Laraplate\ERP\Services\Payments\PaymentRequestService;
use Laraplate\ERP\Services\Payments\StubPaymentRequestProvider;
use Laraplate\ERP\Services\Pricing\PriceResolverService;
use Laraplate\ERP\Services\Purchasing\ThreeWayMatchService;
use Laraplate\ERP\Services\Quotations\QuotationRevisionService;
use Laraplate\ERP\Services\Returns\CustomerReturnReceiptService;
use Laraplate\ERP\Services\Returns\ReturnOrderService;
use Laraplate\ERP\Services\Returns\SupplierReturnService;
use Laraplate\ERP\Services\Returns\SupplierReturnShipmentService;
use Laraplate\ERP\Services\SalesOrders\SalesOrderAmendmentService;
use Laraplate\ERP\Services\Taxation\TaxCodeSupersessionService;
use Laraplate\ERP\Services\Taxation\TaxLineCalculator;
use Laraplate\ERP\Support\ErpConnectionContext;
use Override;

class ERPServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the modulce.
     */
    #[Override]
    protected string $name = 'ERP';

    /**
     * The lowercase version of the module name.
     */
    #[Override]
    protected string $nameLower = 'erp';

    #[Override]
    public function boot(): void
    {
        parent::boot();

        $this->registerPersonalData();

        foreach ($this->policyModels() as $model) {
            Gate::policy($model, ERPModelPolicy::class);
        }

        Counterparty::saving(static function (Counterparty $counterparty): void {
            resolve(GuardOrganisationalCounterparty::class)->handle($counterparty);
        });

        Counterparty::deleting(static function (Counterparty $counterparty): void {
            resolve(GuardCounterpartyDeletion::class)->handle($counterparty);
        });

        resolve(ErpDomainActionRegistrar::class)->register(resolve(DomainActionRegistry::class));

        $importers = resolve(EntityImporterRegistry::class);
        $importers->register(resolve(ItemImporter::class));
        $importers->register(resolve(PartyImporter::class));
    }

    #[Override]
    public function register(): void
    {
        parent::register();

        $this->app->singleton(CurrencyConverter::class, DatabaseCurrencyConverter::class);
        $this->app->bind(PaymentRequestProvider::class, StubPaymentRequestProvider::class);
        $this->app->bind(EInvoiceProvider::class, function (\Illuminate\Contracts\Foundation\Application $app): EInvoiceProvider {
            return match (config('erp.einvoice.driver', 'stub')) {
                'aruba' => $app->make(ArubaEInvoiceProvider::class),
                'fatturapa' => $app->make(FatturaPaEInvoiceProvider::class),
                'stub' => $app->make(StubEInvoiceProvider::class),
                default => $app->make(StubEInvoiceProvider::class),
            };
        });
        $this->app->singleton(ChartOfAccountsProvider::class, ItalianCoaProvider::class);
        $this->app->singleton(ChartOfAccountsInstaller::class, fn (\Illuminate\Contracts\Foundation\Application $app): ChartOfAccountsInstaller => new ChartOfAccountsInstaller(
            $app->make(ChartOfAccountsProvider::class),
        ));
        $this->app->singleton(FiscalCalendarInstaller::class);
        $this->app->singleton(FiscalPeriodCloser::class);
        $this->app->singleton(DocumentNumberAllocator::class);
        $this->app->singleton(DocumentSequenceResetService::class);
        $this->app->singleton(JournalPostingService::class);
        $this->app->singleton(InvoiceDeliveryNoteValidationService::class);
        $this->app->singleton(ErpCompanySettings::class);
        $this->app->singleton(ThreeWayMatchService::class);
        $this->app->singleton(InvoicePostingService::class);
        $this->app->singleton(TaxLineCalculator::class);
        $this->app->singleton(TaxCodeSupersessionService::class);
        $this->app->singleton(StockMovementService::class);
        $this->app->singleton(DeliveryNoteCogsJournalService::class);
        $this->app->singleton(DeliveryNoteInventoryService::class);
        $this->app->singleton(GoodsReceiptInventoryService::class);
        $this->app->singleton(SalesOrderAmendmentService::class);
        $this->app->singleton(EInvoiceSubmissionService::class);
        $this->app->singleton(BankReconciliationService::class);
        $this->app->singleton(BankStatementImportService::class);
        $this->app->singleton(BankStatementCsvImporter::class);
        $this->app->singleton(CustomerReturnReceiptService::class);
        $this->app->singleton(ReturnOrderService::class);
        $this->app->singleton(SupplierReturnService::class);
        $this->app->singleton(SupplierReturnShipmentService::class);
        $this->app->singleton(PriceResolverService::class);
        $this->app->singleton(MovementPostingService::class);
        $this->app->singleton(ExternalCashMovementImportService::class);
        $this->app->singleton(ExternalExpenseAllocationService::class);
        $this->app->singleton(CashBalanceService::class);
        $this->app->singleton(QuotationRevisionService::class);
        $this->app->singleton(PaymentRequestService::class);
        $this->app->singleton(ErpConnectionContext::class);
    }

    /**
     * Housekeeping only: availability ignores an expired soft reservation on read, so a missed run
     * changes no figure.
     */
    #[Override]
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)
                ->command(ExpireStockReservationsCommand::class)
                ->hourly()
                ->onOneServer()
                ->withoutOverlapping();
        });
    }

    /**
     * @return list<class-string<\Illuminate\Database\Eloquent\Model>>
     */
    private function policyModels(): array
    {
        return [
            BankStatement::class,
            Company::class,
            DeliveryNote::class,
            DocumentSequence::class,
            FiscalPeriod::class,
            FiscalYear::class,
            Invoice::class,
            JournalEntry::class,
            PaymentRequest::class,
            PaymentRun::class,
            Quotation::class,
            ReturnOrder::class,
            SalesOrder::class,
            SupplierReturn::class,
            Task::class,
            TaxCode::class,
        ];
    }

    /**
     * What is personal data in the ERP, for the export of a subject: the e-invoice PEC address an invoice was issued with.
     * An invoice is kept whole for the period tax law requires, so the address is kept with it.
     */
    private function registerPersonalData(): void
    {
        $this->app->make(PersonalDataRegistry::class)->registerModel(Invoice::class, new PersonalDataMap(
            columns: ['einvoice_pec_email' => ['strategy' => PersonalDataStrategy::Keep, 'reason' => 'Tax law: an invoice is kept as it was issued, with the address it was sent to.']],
        ));
    }
}
