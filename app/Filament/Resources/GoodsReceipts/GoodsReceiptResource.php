<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\GoodsReceipts;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\Pages\CreateGoodsReceipt;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\Pages\EditGoodsReceipt;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\Pages\ListGoodsReceipts;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\Schemas\GoodsReceiptForm;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\Tables\GoodsReceiptsTable;
use Laraplate\ERP\Models\GoodsReceipt;
use Override;
use UnitEnum;

final class GoodsReceiptResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = GoodsReceipt::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.purchasing';

    #[Override]
    protected static ?int $navigationSort = 10;

    #[Override]
    protected static ?string $recordTitleAttribute = 'reference';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/goods-receipts';
    }

    public static function form(Schema $schema): Schema
    {
        return GoodsReceiptForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GoodsReceiptsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGoodsReceipts::route('/'),
            'create' => CreateGoodsReceipt::route('/create'),
            'edit' => EditGoodsReceipt::route('/{record}/edit'),
        ];
    }
}
