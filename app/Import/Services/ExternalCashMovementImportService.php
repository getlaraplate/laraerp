<?php

declare(strict_types=1);

namespace Laraplate\ERP\Import\Services;

use Laraplate\Core\Import\Enums\ExternalRecordState;
use Laraplate\Core\Import\Support\RecordOriginRegistry;
use Laraplate\ERP\Import\Data\ExternalCashMovementInput;
use Laraplate\ERP\Import\Enums\ImportMutation;
use Laraplate\ERP\Import\Exceptions\PostedImportConflict;
use Laraplate\ERP\Import\ValueObjects\CashMovementImportResult;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Movement;
use Laraplate\ERP\Services\Cash\MovementPostingService;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;
use Laraplate\ERP\Support\ErpConnectionContext;
use LogicException;

final readonly class ExternalCashMovementImportService
{
    public function __construct(
        private RecordOriginRegistry $origin_registry,
        private ErpConnectionContext $connection_context,
        private MovementPostingService $movement_posting_service,
    ) {}

    public function ingest(ExternalCashMovementInput $input): CashMovementImportResult
    {
        $prototype = $this->connection_context->model(Movement::class);

        return ConnectionScopedTransaction::run($prototype, function (ConnectionScopedModels $models) use ($input, $prototype): CashMovementImportResult {
            $state = $this->origin_registry->inspect($prototype, $input->identity());

            if ($state === ExternalRecordState::Unchanged) {
                $movement_id = $this->origin_registry->referableId(
                    $prototype,
                    $input->identity()->sourceKey,
                    (string) $input->identity()->externalId,
                );

                if ($movement_id === null) {
                    throw new LogicException('Unchanged external movement identity has no local referable.');
                }

                return new CashMovementImportResult(ImportMutation::Skipped, $movement_id);
            }

            $attributes = [
                'company_id' => $input->companyId,
                'type' => $input->type,
                'occurred_on' => $input->occurredOn->toDateString(),
                'amount_doc' => $input->amount,
                'currency_doc' => $input->currency,
                'counterparty_account_id' => $input->counterpartyAccountId,
                'description' => $input->description,
            ];
            $mutation = ImportMutation::Created;

            if ($state === ExternalRecordState::Changed) {
                $movement_id = $this->origin_registry->referableId(
                    $prototype,
                    $input->identity()->sourceKey,
                    (string) $input->identity()->externalId,
                );

                if ($movement_id === null) {
                    throw new LogicException('Changed external movement identity has no local referable.');
                }

                $movement = $models->query(Movement::class)
                    ->withoutGlobalScopes()
                    ->lockForUpdate()
                    ->whereKey($movement_id)->firstOrFail();

                if ($movement->posted_journal_entry_id !== null) {
                    $identity = $input->identity();

                    throw new PostedImportConflict(
                        $identity->sourceKey,
                        (string) $identity->externalId,
                        (int) $movement->getKey(),
                    );
                }

                $movement->fill($attributes);
                $movement->save();
                $mutation = ImportMutation::Updated;
            } else {
                $movement = $models->query(Movement::class)->withoutGlobalScopes()->create($attributes);
            }

            $counterparty = $models->query(Account::class)
                ->withoutGlobalScopes()
                ->whereKey($movement->counterparty_account_id)->firstOrFail();
            $this->movement_posting_service->validateCounterparty($movement, $counterparty);

            $journal_entry_id = null;

            if ($input->post) {
                $journal_entry_id = (int) $this->movement_posting_service->post($movement)->getKey();
            }

            $this->origin_registry->register($movement, $input->identity());

            return new CashMovementImportResult(
                $mutation,
                (int) $movement->getKey(),
                $journal_entry_id,
            );
        });
    }
}
