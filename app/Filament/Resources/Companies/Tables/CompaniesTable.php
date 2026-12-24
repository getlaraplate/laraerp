<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Companies\Tables;

use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class CompaniesTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable(
            table: $table,
            columns: static function (Collection $default_columns): void {
                $default_columns->unshift(...[
                    TextColumn::make('name')
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('slug')
                        ->searchable()
                        ->sortable()
                        ->toggleable(),
                    TextColumn::make('legal_name')
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('tax_id')
                        ->label(__('erp.fields.company_tax_id'))
                        ->searchable()
                        ->toggleable(),
                    TextColumn::make('fiscal_country')
                        ->sortable()
                        ->alignCenter(),
                    TextColumn::make('default_currency')
                        ->sortable()
                        ->alignCenter(),
                    IconColumn::make('is_default')
                        ->boolean()
                        ->alignCenter(),
                ]);
            },
        );
    }
}
