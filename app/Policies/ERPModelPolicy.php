<?php

declare(strict_types=1);

namespace Laraplate\ERP\Policies;

use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Console\PermissionsRefreshCommand;
use Laraplate\Core\Models\User;
use Laraplate\Core\Services\Authorization\AuthorizationService;
use Laraplate\Core\Support\PermissionName;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\PaymentRequestStatus;
use Laraplate\ERP\Casts\PaymentRunStatus;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Casts\SalesOrderStatus;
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

final class ERPModelPolicy
{
    public function view(User $user, Model $record): bool
    {
        return $this->allows($user, $record, 'select');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->allows($user, $record, 'update');
    }

    /**
     * Without a bin a delete is for good, and that is the only permission the table has.
     */
    public function delete(User $user, Model $record): bool
    {
        return $this->allows($user, $record, PermissionsRefreshCommand::canBeSoftDeleted($record::class) ? 'delete' : 'forceDelete');
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->allows($user, $record, 'restore');
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return $this->allows($user, $record, 'forceDelete');
    }

    /**
     * Only an invoice and a delivery note are posted. Every other ERP document
     * has a state of its own — a fiscal period closes, a quotation and a sales
     * order move through their status enum — so a third model reaching here is a
     * mistake, and answering yes would authorize an operation that does not
     * exist.
     */
    public function post(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'post', static function (Model $record): bool {
            if ($record instanceof Invoice) {
                return $record->journal_entry_id === null;
            }

            if ($record instanceof DeliveryNote) {
                return $record->posted_at === null;
            }

            return false;
        });
    }

    /**
     * The counterpart of {@see self::post()}, and closed the same way.
     */
    public function unpost(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'unpost', static function (Model $record): bool {
            if ($record instanceof Invoice) {
                return $record->journal_entry_id !== null;
            }

            if ($record instanceof DeliveryNote) {
                return $record->posted_at !== null;
            }

            return false;
        });
    }

    public function close(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'close', static function (Model $record): bool {
            if ($record instanceof FiscalPeriod || $record instanceof FiscalYear) {
                return ! $record->is_closed;
            }

            return true;
        });
    }

    public function reopen(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'reopen', static function (Model $record): bool {
            if ($record instanceof FiscalPeriod) {
                return $record->is_closed;
            }

            return false;
        });
    }

    public function reverse(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'reverse', static function (Model $record): bool {
            if (! $record instanceof JournalEntry) {
                return false;
            }

            if ($record->posted_at === null) {
                return false;
            }

            return ! $record->reversal_voucher()->exists();
        });
    }

    public function amend(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'amend', static function (Model $record): bool {
            if (! $record instanceof SalesOrder) {
                return false;
            }

            return in_array($record->status, [SalesOrderStatus::Confirmed, SalesOrderStatus::PartiallyEvased], true);
        });
    }

    public function unlock(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'unlock', static function (Model $record): bool {
            if (! $record instanceof Quotation) {
                return false;
            }

            return $record->isLocked();
        });
    }

    /**
     * Redefines Core's generic `approve`, which votes on a pending Modification.
     * Here it advances a return from Draft to Approved; the two never coexist on
     * one entity, and {@see \Laraplate\Core\Services\Crud\DomainActionRegistry}
     * enforces that at boot.
     */
    public function approve(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'approve', static function (Model $record): bool {
            if (! $record instanceof ReturnOrder && ! $record instanceof SupplierReturn) {
                return false;
            }

            return $record->status === ReturnStatus::Draft;
        });
    }

    public function complete(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'complete', static function (Model $record): bool {
            if (! $record instanceof ReturnOrder && ! $record instanceof SupplierReturn) {
                return false;
            }

            return $record->status === ReturnStatus::Approved;
        });
    }

    public function cancel(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'cancel', static function (Model $record): bool {
            if (! $record instanceof ReturnOrder && ! $record instanceof SupplierReturn) {
                return false;
            }

            return in_array($record->status, [ReturnStatus::Draft, ReturnStatus::Approved], true);
        });
    }

    /**
     * A processed return can be reversed only while no fiscal note references it:
     * the note is the auditable document, and unlinking it silently is not an
     * option.
     */
    public function reverseProcessed(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'reverse_processed', static function (Model $record): bool {
            if ($record instanceof ReturnOrder) {
                return $record->status === ReturnStatus::Processed
                    && $record->credit_note_invoice_id === null;
            }

            if ($record instanceof SupplierReturn) {
                return $record->status === ReturnStatus::Processed
                    && $record->debit_note_invoice_id === null;
            }

            return false;
        });
    }

    public function createCreditNote(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'create_credit_note', static function (Model $record): bool {
            if (! $record instanceof ReturnOrder) {
                return false;
            }

            return $record->status === ReturnStatus::Processed
                && $record->invoice_id !== null
                && $record->credit_note_invoice_id === null;
        });
    }

    public function createDebitNote(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'create_debit_note', static function (Model $record): bool {
            if (! $record instanceof SupplierReturn) {
                return false;
            }

            return $record->status === ReturnStatus::Processed
                && $record->purchase_order_id !== null
                && $record->debit_note_invoice_id === null;
        });
    }

    public function createRevision(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'create_revision', static function (Model $record): bool {
            if (! $record instanceof Quotation) {
                return false;
            }

            return ($record->isLocked() || $record->status->value !== 'draft')
                && ! $record->revision()->exists();
        });
    }

    public function send(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'send', static function (Model $record): bool {
            if (! $record instanceof PaymentRequest) {
                return false;
            }

            return $record->status === PaymentRequestStatus::Draft;
        });
    }

    public function exportSepa(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'export_sepa', static fn (Model $record): bool => $record instanceof PaymentRun
            && $record->status === PaymentRunStatus::Approved);
    }

    public function exportCbiBonifici(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'export_cbi_bonifici', static fn (Model $record): bool => $record instanceof PaymentRun
            && $record->status === PaymentRunStatus::Approved);
    }

    public function exportIcs(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'export_ics', static fn (Model $record): bool => $record instanceof Task);
    }

    public function importFile(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'import_file', static fn (Model $record): bool => $record instanceof BankStatement);
    }

    public function reset(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'reset', static fn (Model $record): bool => $record instanceof DocumentSequence);
    }

    public function reserve(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'reserve', static fn (Model $record): bool => $record instanceof DocumentSequence);
    }

    public function forcePost(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'force_post', static function (Model $record): bool {
            if (! $record instanceof Invoice) {
                return false;
            }

            return $record->direction === InvoiceDirection::Purchase
                && $record->journal_entry_id === null;
        });
    }

    public function submitEInvoice(User $user, Model $record): bool
    {
        return $this->allows($user, $record, 'submitEInvoice');
    }

    public function refreshEInvoice(User $user, Model $record): bool
    {
        return $this->allows($user, $record, 'refreshEInvoice');
    }

    public function supersede(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'supersede', static fn (Model $record): bool => $record instanceof TaxCode);
    }

    public function switchContext(User $user, Model $record): bool
    {
        return $this->allowsDomainAction($user, $record, 'switch_context', static fn (Model $record): bool => $record instanceof Company);
    }

    private function allows(User $user, Model $record, string $operation): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->hasPermission($user, $record, $operation);
    }

    /**
     * @param  callable(Model): bool  $state_allows
     */
    private function allowsDomainAction(User $user, Model $record, string $operation, callable $state_allows): bool
    {
        if (! $state_allows($record)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->hasPermission($user, $record, $operation);
    }

    /**
     * Asked where the permissions of the records are: `web` in the backoffice, the guard of the request elsewhere.
     */
    private function hasPermission(User $user, Model $record, string $operation): bool
    {
        return resolve(AuthorizationService::class)->userHolds($user, PermissionName::forModel($record, $operation));
    }
}
