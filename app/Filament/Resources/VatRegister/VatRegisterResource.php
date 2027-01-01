<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\VatRegister;

use BackedEnum;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\VatRegister\Pages\ListVatRegisterEntries;
use Laraplate\ERP\Filament\Resources\VatRegister\Tables\VatRegisterTable;
use Laraplate\ERP\Models\VatRegisterEntry;
use Override;
use UnitEnum;

final class VatRegisterResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = VatRegisterEntry::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.accounting';

    #[Override]
    protected static ?int $navigationSort = 90;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/vat-register';
    }

    public static function table(Table $table): Table
    {
        return VatRegisterTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['invoice', 'tax_code', 'fiscal_year']))
            ->defaultSort('protocol_number', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVatRegisterEntries::route('/'),
        ];
    }
}
