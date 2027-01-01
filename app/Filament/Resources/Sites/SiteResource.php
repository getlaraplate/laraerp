<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Sites;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Sites\Pages\CreateSite;
use Laraplate\ERP\Filament\Resources\Sites\Pages\EditSite;
use Laraplate\ERP\Filament\Resources\Sites\Pages\ListSites;
use Laraplate\ERP\Filament\Resources\Sites\Schemas\SiteForm;
use Laraplate\ERP\Filament\Resources\Sites\Tables\SitesTable;
use Laraplate\ERP\Models\Site;
use Override;
use UnitEnum;

final class SiteResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Site::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.master_data';

    #[Override]
    protected static ?int $navigationSort = 60;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/sites';
    }

    public static function form(Schema $schema): Schema
    {
        return SiteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SitesTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => ListSites::route('/'), 'create' => CreateSite::route('/create'), 'edit' => EditSite::route('/{record}/edit')];
    }
}
