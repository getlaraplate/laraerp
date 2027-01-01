<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Warehouses;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use Laraplate\ERP\Filament\Resources\Warehouses\Pages\EditWarehouse;
use Laraplate\ERP\Filament\Resources\Warehouses\Pages\ListWarehouses;
use Laraplate\ERP\Filament\Resources\Warehouses\Schemas\WarehouseForm;
use Laraplate\ERP\Filament\Resources\Warehouses\Tables\WarehousesTable;
use Laraplate\ERP\Models\Warehouse;
use Override;
use UnitEnum;

final class WarehouseResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Warehouse::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.inventory';

    #[Override]
    protected static ?int $navigationSort = 50;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/warehouses';
    }

    public static function form(Schema $schema): Schema
    {
        return WarehouseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WarehousesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarehouses::route('/'),
            'create' => CreateWarehouse::route('/create'),
            'edit' => EditWarehouse::route('/{record}/edit'),
        ];
    }
}
