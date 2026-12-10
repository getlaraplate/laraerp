<?php

declare(strict_types=1);

namespace Modules\ERP\Filament\Resources\DeliveryNotes\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Modules\Core\Filament\Utils\HasForm;
use Modules\ERP\Casts\DeliveryNoteDirection;
use Modules\ERP\Filament\Support\ItemOptions;
use Modules\ERP\Filament\Support\OrderLineOptions;
use Modules\ERP\Filament\Support\WarehouseOptions;
use Modules\ERP\Models\SalesOrderLine;

final class DeliveryNoteForm
{
    use HasForm;

    public static function configure(Schema $schema): Schema
    {
        self::configureForm($schema);

        $direction_options = collect(DeliveryNoteDirection::cases())
            ->mapWithKeys(static fn (DeliveryNoteDirection $direction): array => [$direction->value => $direction->value])
            ->all();

        return $schema
            ->components([
                Select::make('company_id')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('sales_order_id')
                    ->relationship('sales_order', 'reference')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                Select::make('direction')
                    ->options($direction_options)
                    ->default(DeliveryNoteDirection::Outbound->value)
                    ->required()
                    ->live(),
                TextInput::make('reference')
                    ->maxLength(64)
                    ->nullable(),
                DateTimePicker::make('delivered_at')
                    ->nullable(),
                DateTimePicker::make('posted_at')
                    ->nullable(),
                Repeater::make('line_items')
                    ->schema([
                        Select::make('item_id')
                            ->searchable()
                            ->getSearchResultsUsing(static fn (string $search): array => ItemOptions::search($search))
                            ->getOptionLabelUsing(static fn (mixed $value): ?string => ItemOptions::label($value))
                            ->required(),
                        Select::make('warehouse_id')
                            ->searchable()
                            ->getSearchResultsUsing(static fn (string $search): array => WarehouseOptions::search($search))
                            ->getOptionLabelUsing(static fn (mixed $value): ?string => WarehouseOptions::label($value))
                            ->required(),
                        TextInput::make('quantity')
                            ->numeric()
                            ->required()
                            ->default(1)
                            ->minValue(0.0001),
                        Select::make('sales_order_line_id')
                            ->searchable()
                            ->getSearchResultsUsing(static fn (string $search, Get $get): array => OrderLineOptions::search($search, self::orderId($get), SalesOrderLine::class))
                            ->getOptionLabelUsing(static fn (mixed $value, Get $get): ?string => OrderLineOptions::label($value, self::orderId($get), SalesOrderLine::class))
                            ->nullable(),
                    ])
                    ->defaultItems(1)
                    ->minItems(1)
                    ->addActionLabel('Add line')
                    ->columnSpanFull(),
                Textarea::make('notes')
                    ->nullable()
                    ->columnSpanFull(),
            ]);
    }

    /**
     * The order selected on the parent form, read from inside the line repeater.
     */
    private static function orderId(Get $get): ?int
    {
        $order_id = $get('../../sales_order_id');

        return filled($order_id) ? (int) $order_id : null;
    }
}
