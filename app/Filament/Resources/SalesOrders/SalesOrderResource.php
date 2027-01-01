<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SalesOrders;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\SalesOrders\Pages\CreateSalesOrder;
use Laraplate\ERP\Filament\Resources\SalesOrders\Pages\EditSalesOrder;
use Laraplate\ERP\Filament\Resources\SalesOrders\Pages\ListSalesOrders;
use Laraplate\ERP\Filament\Resources\SalesOrders\Schemas\SalesOrderForm;
use Laraplate\ERP\Filament\Resources\SalesOrders\Tables\SalesOrdersTable;
use Laraplate\ERP\Models\SalesOrder;
use Override;
use UnitEnum;

final class SalesOrderResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = SalesOrder::class;

    #[Override]
    protected static ?string $recordTitleAttribute = 'reference';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.sales';

    #[Override]
    protected static ?int $navigationSort = 90;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/sales-orders';
    }

    #[Override]
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof SalesOrder) {
            return parent::getRecordTitle($record);
        }

        $reference = $record->getAttribute('reference');

        if (filled($reference)) {
            return (string) $reference;
        }

        return '#' . $record->getKey();
    }

    public static function form(Schema $schema): Schema
    {
        return SalesOrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesOrdersTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company', 'party', 'quotation', 'project']))
            ->defaultSort('id', direction: 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesOrders::route('/'),
            'create' => CreateSalesOrder::route('/create'),
            'edit' => EditSalesOrder::route('/{record}/edit'),
        ];
    }
}
