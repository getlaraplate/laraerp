<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SupplierReturns\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class SupplierReturnsTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable(
            table: $table,
            columns: static function (Collection $default_columns): void {
                $default_columns->unshift(...[
                    TextColumn::make('reference')
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('party.counterparty.name')
                        ->label(__('erp.fields.party'))
                        ->label(__('erp.fields.supplier'))
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('status')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('processed_at')
                        ->dateTime()
                        ->sortable(),
                ]);
            },
        );
    }
}
