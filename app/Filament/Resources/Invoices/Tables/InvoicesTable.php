<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Invoices\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Filament\Utils\HasTable;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Filament\Resources\Invoices\Actions\InvoicePostingActions;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\InvoiceLine;

final class InvoicesTable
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
                        ->badge()
                        ->sortable(),
                    TextColumn::make('invoice_type')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('currency')
                        ->sortable(),
                    TextColumn::make('posted_at')
                        ->dateTime()
                        ->sortable()
                        ->placeholder(__('app.filters.draft')),
                    TextColumn::make('lines.match_status')
                        ->label(__('erp.fields.three_way_match'))
                        ->badge()
                        ->toggleable()
                        ->visible(static fn (): bool => true)
                        ->state(static function (Invoice $record): ?string {
                            if ($record->direction !== InvoiceDirection::Purchase) {
                                return null;
                            }

                            $statuses = $record->lines()
                                ->whereNotNull('match_status')
                                ->get()
                                ->map(static fn (InvoiceLine $line): string => $line->match_status?->value ?? '')
                                ->filter()
                                ->unique()
                                ->values()
                                ->all();

                            return $statuses === [] ? null : implode(', ', $statuses);
                        }),
                ]);
            },
            actions: static function (Collection $default_actions): void {
                $default_actions->prepend(
                    InvoicePostingActions::post(),
                    InvoicePostingActions::unpost(),
                );
            },
        );
    }
}
