<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Parties;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Parties\Pages\CreateParty;
use Laraplate\ERP\Filament\Resources\Parties\Pages\EditParty;
use Laraplate\ERP\Filament\Resources\Parties\Pages\ListParties;
use Laraplate\ERP\Filament\Resources\Parties\RelationManagers\PriceRulesRelationManager;
use Laraplate\ERP\Filament\Resources\Parties\Schemas\PartyForm;
use Laraplate\ERP\Filament\Resources\Parties\Tables\PartiesTable;
use Laraplate\ERP\Models\Party;
use Override;
use UnitEnum;

final class PartyResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Party::class;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.master_data';

    #[Override]
    protected static ?int $navigationSort = 40;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/parties';
    }

    /**
     * @return array<int, string>
     */
    #[Override]
    public static function getGloballySearchableAttributes(): array
    {
        return ['counterparty.name', 'counterparty.vat_number', 'counterparty.tax_id'];
    }

    public static function form(Schema $schema): Schema
    {
        return PartyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PartiesTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company', 'counterparty']))
            ->defaultSort(self::sortByName(...));
    }

    public static function getRelations(): array
    {
        return [
            PriceRulesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParties::route('/'),
            'create' => CreateParty::route('/create'),
            'edit' => EditParty::route('/{record}/edit'),
        ];
    }

    /**
     * @param  Builder<Party>  $query
     * @return Builder<Party>
     */
    private static function sortByName(Builder $query): Builder
    {
        return $query->orderByName();
    }
}
