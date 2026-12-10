<?php

declare(strict_types=1);

namespace Modules\ERP\Filament\Resources\GoodsReceipts\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Modules\Core\Filament\Utils\HasForm;
use Modules\ERP\Filament\Support\ItemOptions;
use Modules\ERP\Filament\Support\OrderLineOptions;
use Modules\ERP\Filament\Support\WarehouseOptions;
use Modules\ERP\Models\PurchaseOrderLine;

final class GoodsReceiptForm
{
    use HasForm;

    public static function configure(Schema $schema): Schema
    {
        self::configureForm($schema);

        return $schema
            ->components([
                Select::make('company_id')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('purchase_order_id')
                    ->relationship('purchase_order', 'reference')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                TextInput::make('reference')
                    ->maxLength(64)
                    ->nullable(),
                DateTimePicker::make('received_at')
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
                        TextInput::make('unit_cost')
                            ->numeric()
                            ->required()
                            ->default(0)
                            ->minValue(0),
                        Select::make('purchase_order_line_id')
                            ->searchable()
                            ->getSearchResultsUsing(static fn (string $search, Get $get): array => OrderLineOptions::search($search, self::orderId($get), PurchaseOrderLine::class))
                            ->getOptionLabelUsing(static fn (mixed $value, Get $get): ?string => OrderLineOptions::label($value, self::orderId($get), PurchaseOrderLine::class))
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
        $order_id = $get('../../purchase_order_id');

        return filled($order_id) ? (int) $order_id : null;
    }
}
