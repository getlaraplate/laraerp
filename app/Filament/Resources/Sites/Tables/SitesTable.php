<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Sites\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;

final class SitesTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable($table, static function (Collection $columns): void {
            $columns->unshift(...[
                TextColumn::make('company.name')->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('place.address')->searchable(),
                TextColumn::make('place.city')->searchable()->sortable(),
            ]);
        });
    }
}
