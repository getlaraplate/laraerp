<?php

declare(strict_types=1);

namespace Laraplate\ERP\Authorization;

use Laraplate\Core\Authorization\Contracts\DeclaresPermissions;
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
use Override;

/**
 * ERP domain permissions.
 *
 * Most of these back a domain action in {@see \Laraplate\ERP\Services\DomainActions\ErpDomainActionRegistrar};
 * the rest gate a Filament action only ({@see \Laraplate\ERP\Policies\ERPModelPolicy}
 * checks them either way), which is why the declaration is a list of its own
 * rather than something derived from the action registry.
 *
 * `post` and `unpost` belong to `Invoice` and `DeliveryNote` alone. Posting is
 * not a generic document state here: a fiscal period opens and closes, a
 * quotation and a sales order move through their own status enum, and a journal
 * entry is posted as a consequence of posting the invoice that produced it,
 * never on its own. Declaring the pair on those models seeded a permission no
 * code could ever consult — {@see \Laraplate\Core\Services\Crud\DomainActionDispatcher}
 * resolves the handler before authorizing, so an unregistered action is a 404
 * and the permission is never reached.
 */
final class ERPPermissions implements DeclaresPermissions
{
    #[Override]
    public static function operations(): array
    {
        return [
            BankStatement::class => ['import_file'],
            Company::class => ['switch_context'],
            DeliveryNote::class => ['post', 'unpost'],
            DocumentSequence::class => ['reset', 'reserve'],
            FiscalPeriod::class => ['close', 'reopen'],
            FiscalYear::class => ['close'],
            Invoice::class => ['post', 'unpost', 'submitEInvoice', 'refreshEInvoice', 'force_post'],
            JournalEntry::class => ['reverse'],
            PaymentRequest::class => ['send'],
            PaymentRun::class => ['export_sepa', 'export_cbi_bonifici'],
            Quotation::class => ['unlock', 'create_revision'],
            ReturnOrder::class => ['approve', 'complete', 'cancel', 'reverse_processed', 'create_credit_note'],
            SalesOrder::class => ['amend'],
            SupplierReturn::class => ['approve', 'complete', 'cancel', 'reverse_processed', 'create_debit_note'],
            Task::class => ['export_ics'],
            TaxCode::class => ['supersede'],
        ];
    }

    #[Override]
    public static function excludedModels(): array
    {
        return [];
    }
}
