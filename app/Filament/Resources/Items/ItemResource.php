<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Items;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Items\Pages\CreateItem;
use Laraplate\ERP\Filament\Resources\Items\Pages\EditItem;
use Laraplate\ERP\Filament\Resources\Items\Pages\ListItems;
use Laraplate\ERP\Filament\Resources\Items\Schemas\ItemForm;
use Laraplate\ERP\Filament\Resources\Items\Tables\ItemsTable;
use Laraplate\ERP\Models\Item;
use Override;
use UnitEnum;

final class ItemResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Item::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.inventory';

    #[Override]
    protected static ?int $navigationSort = 10;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/items';
    }

    public static function form(Schema $schema): Schema
    {
        return ItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ItemsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListItems::route('/'),
            'create' => CreateItem::route('/create'),
            'edit' => EditItem::route('/{record}/edit'),
        ];
    }
}
