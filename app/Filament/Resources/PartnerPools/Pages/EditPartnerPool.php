<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PartnerPools\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Casts\ActionEnum;
use Laraplate\Core\Filament\Support\PanelAbilities;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\MovementType;
use Laraplate\ERP\Filament\Resources\PartnerPools\PartnerPoolResource;
use Laraplate\ERP\Models\Movement;
use Laraplate\ERP\Models\MovementAllocation;
use Laraplate\ERP\Models\PartnerPool;
use Laraplate\ERP\Models\PoolTransaction;
use Laraplate\ERP\Services\Cash\PartnerPoolSettlementService;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;
use UnexpectedValueException;

final class EditPartnerPool extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PartnerPoolResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('allocate_expense')
                ->label(__('erp.actions.splitExpense'))
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->authorize(static fn (PartnerPool $record): bool => PanelAbilities::may(ActionEnum::Update, $record)
                    && PanelAbilities::may(ActionEnum::Insert, MovementAllocation::class))
                ->schema([
                    Select::make('movement_id')
                        ->options(fn (): array => ConnectionScopedModels::for($this->pool())
                            ->query(Movement::class)
                            ->where('company_id', $this->pool()->company_id)
                            ->where('currency_doc', $this->pool()->currency)
                            ->where('type', MovementType::Expense->value)
                            ->orderByDesc('occurred_on')
                            ->get()->mapWithKeys(fn (Movement $movement): array => [
                                (int) $movement->id => $movement->occurred_on->format('Y-m-d') . ' · ' . $movement->amount_doc . ' ' . $movement->currency_doc . ' · ' . ($movement->description ?: '#' . $movement->id),
                            ])->all())
                        ->searchable()->required(),
                    Repeater::make('shares')->schema([
                        Select::make('user_id')
                            ->options(fn (): array => $this->pool()->members()->pluck('name', 'users.id')->all())
                            ->distinct()->required(),
                        TextInput::make('owed')->numeric()->minValue(0)->required(),
                        TextInput::make('paid')->numeric()->minValue(0)->required(),
                    ])->minItems(1)->columns(3)->required(),
                ])
                ->action(function (array $data): void {
                    $shares = collect($data['shares'])->mapWithKeys(static fn (array $share): array => [
                        (int) $share['user_id'] => ['owed' => $share['owed'], 'paid' => $share['paid']],
                    ])->all();
                    resolve(PartnerPoolSettlementService::class)->allocate(
                        ConnectionScopedModels::for($this->pool())
                            ->query(Movement::class)
                            ->whereKey($data['movement_id'])->firstOrFail(),
                        $this->pool(),
                        $shares,
                    );
                    Notification::make()->title(__('erp.messages.expenseSplitSaved'))->success()->send();
                }),
            Action::make('settle_up')
                ->label(__('erp.actions.settleUp'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->authorize(static fn (PartnerPool $record): bool => PanelAbilities::may(ActionEnum::Update, $record)
                    && PanelAbilities::may(ActionEnum::Insert, PoolTransaction::class))
                ->schema([
                    Select::make('from_user_id')->options(fn (): array => $this->pool()->members()->pluck('name', 'users.id')->all())->required(),
                    Select::make('to_user_id')->options(fn (): array => $this->pool()->members()->pluck('name', 'users.id')->all())->different('from_user_id')->required(),
                    TextInput::make('amount')->numeric()->minValue(0.0001)->required(),
                    DatePicker::make('occurred_on')->default(now())->disabled(),
                    TextInput::make('description')->maxLength(255),
                ])
                ->action(function (array $data): void {
                    resolve(PartnerPoolSettlementService::class)->settle(
                        $this->pool(),
                        (int) $data['from_user_id'],
                        (int) $data['to_user_id'],
                        (string) $data['amount'],
                        $data['description'] ?? null,
                    );
                    Notification::make()->title(__('erp.messages.settlementRecorded'))->success()->send();
                }),
            DeleteAction::make(),
        ];
    }

    /**
     * Filament declares $record as Model|int|string|null, which is honest about the
     * page lifecycle and useless to every caller that needs the pool itself. Narrowed
     * once here rather than assumed nine times below.
     */
    private function pool(): PartnerPool
    {
        $record = $this->getRecord();

        throw_unless($record instanceof PartnerPool, UnexpectedValueException::class, sprintf(
            'Expected a PartnerPool record, got %s.',
            get_debug_type($record),
        ));

        return $record;
    }
}
