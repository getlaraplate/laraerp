<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Quotations\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class QuotationsTable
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
                    TextColumn::make('party.counterparty.name')
                        ->label(__('erp.fields.party'))
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('opportunity.name')
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('currency')
                        ->sortable(),
                    TextColumn::make('status')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('version')
                        ->sortable(),
                ]);
            },
        );
    }
}
