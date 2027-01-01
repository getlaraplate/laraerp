<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PartnerPools;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\PartnerPools\Pages\CreatePartnerPool;
use Laraplate\ERP\Filament\Resources\PartnerPools\Pages\EditPartnerPool;
use Laraplate\ERP\Filament\Resources\PartnerPools\Pages\ListPartnerPools;
use Laraplate\ERP\Filament\Resources\PartnerPools\Schemas\PartnerPoolForm;
use Laraplate\ERP\Filament\Resources\PartnerPools\Tables\PartnerPoolsTable;
use Laraplate\ERP\Models\PartnerPool;
use Override;
use UnitEnum;

final class PartnerPoolResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = PartnerPool::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.sales';

    #[Override]
    protected static ?int $navigationSort = 40;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/partner-pools';
    }

    public static function form(Schema $schema): Schema
    {
        return PartnerPoolForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PartnerPoolsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartnerPools::route('/'),
            'create' => CreatePartnerPool::route('/create'),
            'edit' => EditPartnerPool::route('/{record}/edit'),
        ];
    }
}
