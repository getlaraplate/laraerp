<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PurchaseOrders;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\Schemas\PurchaseOrderForm;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\Tables\PurchaseOrdersTable;
use Laraplate\ERP\Models\PurchaseOrder;
use Override;
use UnitEnum;

final class PurchaseOrderResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = PurchaseOrder::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.purchasing';

    #[Override]
    protected static ?int $navigationSort = 20;

    #[Override]
    protected static ?string $recordTitleAttribute = 'reference';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/purchase-orders';
    }

    /**
     * @return Builder<PurchaseOrder>
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount('lines')
            ->withSum('lines', 'qty_ordered')
            ->withSum('lines', 'qty_received');
    }

    public static function form(Schema $schema): Schema
    {
        return PurchaseOrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PurchaseOrdersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
