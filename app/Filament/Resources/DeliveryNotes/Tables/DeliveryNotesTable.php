<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\DeliveryNotes\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;
use Laraplate\ERP\Casts\DeliveryNoteDirection;

final class DeliveryNotesTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable(
            table: $table,
            columns: static function (Collection $default_columns): void {
                $default_columns->unshift(...[
                    TextColumn::make('company.name')
                        ->toggleable(),
                    TextColumn::make('reference')
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('direction')
                        ->formatStateUsing(static fn (DeliveryNoteDirection|string|null $state): ?string => $state instanceof DeliveryNoteDirection ? $state->value : $state)
                        ->sortable(),
                    TextColumn::make('sales_order.reference')
                        ->searchable()
                        ->toggleable(),
                    TextColumn::make('delivered_at')
                        ->dateTime()
                        ->sortable(),
                ]);
            },
        );
    }
}
