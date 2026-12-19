<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalPeriods\Tables;

use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class FiscalPeriodsTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable(
            table: $table,
            columns: static function (Collection $default_columns): void {
                $default_columns->unshift(...[
                    TextColumn::make('fiscal_year.year')
                        ->label(__('erp.fields.year'))
                        ->sortable(),
                    TextColumn::make('fiscal_year.company.name')
                        ->toggleable(),
                    TextColumn::make('period_no')
                        ->sortable(),
                    TextColumn::make('start_date')
                        ->date()
                        ->sortable(),
                    TextColumn::make('end_date')
                        ->date()
                        ->sortable(),
                    IconColumn::make('is_closed')
                        ->boolean(),
                ]);
            },
        );
    }
}
