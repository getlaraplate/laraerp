<?php

declare(strict_types=1);

namespace Laraplate\ERP\Import\Services;

use Laraplate\Core\Import\Enums\ExternalRecordState;
use Laraplate\Core\Import\Support\RecordOriginRegistry;
use Laraplate\ERP\Import\Data\ExternalExpenseAllocationInput;
use Laraplate\ERP\Import\Enums\ImportMutation;
use Laraplate\ERP\Import\Exceptions\ExternalIdentityConflict;
use Laraplate\ERP\Import\Exceptions\PostedImportConflict;
use Laraplate\ERP\Models\Movement;
use Laraplate\ERP\Models\PartnerPool;
use Laraplate\ERP\Services\Cash\PartnerPoolSettlementService;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;
use Laraplate\ERP\Support\ErpConnectionContext;

final readonly class ExternalExpenseAllocationService
{
    public function __construct(
        private RecordOriginRegistry $originRegistry,
        private ErpConnectionContext $connectionContext,
        private PartnerPoolSettlementService $settlementService,
    ) {}

    public function ingest(ExternalExpenseAllocationInput $input): ImportMutation
    {
        $prototype = $this->connectionContext->model(Movement::class);

        return ConnectionScopedTransaction::run($prototype, function (ConnectionScopedModels $models) use ($input): ImportMutation {
            $movement = $models->query(Movement::class)
                ->withoutGlobalScopes()
                ->lockForUpdate()
                ->whereKey($input->movementId)->firstOrFail();
            $pool = $models->query(PartnerPool::class)
                ->withoutGlobalScopes()
                ->lockForUpdate()
                ->whereKey($input->partnerPoolId)->firstOrFail();
            $identity = $input->identity();
            $registered_movement_id = $this->originRegistry->referableId(
                $movement,
                $identity->sourceKey,
                (string) $identity->externalId,
            );

            if ($registered_movement_id !== null && $registered_movement_id !== (int) $movement->getKey()) {
                throw new ExternalIdentityConflict(
                    $identity->sourceKey,
                    (string) $identity->externalId,
                    $registered_movement_id,
                    (int) $movement->getKey(),
                );
            }

            $state = $this->originRegistry->inspect($movement, $identity);

            if ($state === ExternalRecordState::Unchanged) {
                return ImportMutation::Skipped;
            }

            if ($movement->posted_journal_entry_id !== null) {
                throw new PostedImportConflict(
                    $identity->sourceKey,
                    (string) $identity->externalId,
                    (int) $movement->getKey(),
                );
            }

            $this->settlementService->allocate($movement, $pool, $input->shares);
            $this->originRegistry->register($movement, $identity);

            return $state === ExternalRecordState::Missing
                ? ImportMutation::Created
                : ImportMutation::Updated;
        });
    }
}
