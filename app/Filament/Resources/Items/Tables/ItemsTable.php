<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Items\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class ItemsTable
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
                    TextColumn::make('name')
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('sku')
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('uom')
                        ->sortable(),
                    TextColumn::make('costing_method')
                        ->badge(),
                ]);
            },
        );
    }
}
