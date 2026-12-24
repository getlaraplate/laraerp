<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\GoodsReceipts\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class GoodsReceiptsTable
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
                    TextColumn::make('purchase_order.reference')
                        ->searchable()
                        ->toggleable(),
                    TextColumn::make('received_at')
                        ->dateTime()
                        ->sortable(),
                ]);
            },
        );
    }
}
