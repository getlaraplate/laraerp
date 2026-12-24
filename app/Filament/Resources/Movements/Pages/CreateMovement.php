<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Movements\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Movements\MovementResource;
use Laraplate\ERP\Models\Movement;
use Laraplate\ERP\Services\Cash\MovementPostingService;
use Laraplate\ERP\Support\ConnectionScopedTransaction;
use Override;

final class CreateMovement extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = MovementResource::class;

    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        $movement = new Movement;
        $movement->fill($data);

        return ConnectionScopedTransaction::run($movement, function () use ($movement): Movement {
            $movement->save();
            app(MovementPostingService::class)->post($movement);

            return $movement->fresh() ?? $movement;
        });
    }

    #[Override]
    protected function getRedirectUrl(): string
    {
        return MovementResource::getUrl('view', ['record' => $this->record]);
    }
}
