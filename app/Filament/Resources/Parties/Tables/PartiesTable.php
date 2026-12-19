<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Parties\Tables;

use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;
use Laraplate\ERP\Models\Party;

final class PartiesTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable(
            table: $table,
            columns: static function (Collection $default_columns): void {
                $default_columns->unshift(...[
                    TextColumn::make('company.name')
                        ->searchable()
                        ->sortable()
                        ->toggleable(),
                    TextColumn::make('counterparty.name')
                        ->label(__('erp.fields.name'))
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('counterparty.vat_number')
                        ->searchable()
                        ->toggleable(),
                    IconColumn::make('is_customer')
                        ->boolean(),
                    IconColumn::make('is_supplier')
                        ->boolean(),
                ]);
            },
            filters: static function (Collection $default_filters): void {
                $default_filters->push(
                    Filter::make('intercompany')
                        ->label(__('erp.fields.intercompany'))
                        ->toggle()
                        ->query(self::onlyIntercompany(...)),
                );
            },
        );
    }

    /**
     * @param  Builder<Party>  $query
     * @return Builder<Party>
     */
    private static function onlyIntercompany(Builder $query): Builder
    {
        return $query->intercompany();
    }
}
