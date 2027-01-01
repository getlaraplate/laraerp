<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\BankAccounts;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\BankAccounts\Pages\CreateBankAccount;
use Laraplate\ERP\Filament\Resources\BankAccounts\Pages\EditBankAccount;
use Laraplate\ERP\Filament\Resources\BankAccounts\Pages\ListBankAccounts;
use Laraplate\ERP\Filament\Resources\BankAccounts\Schemas\BankAccountForm;
use Laraplate\ERP\Filament\Resources\BankAccounts\Tables\BankAccountsTable;
use Laraplate\ERP\Models\BankAccount;
use Override;
use UnitEnum;

final class BankAccountResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = BankAccount::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.treasury';

    #[Override]
    protected static ?int $navigationSort = 10;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/bank-accounts';
    }

    public static function form(Schema $schema): Schema
    {
        return BankAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BankAccountsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankAccounts::route('/'),
            'create' => CreateBankAccount::route('/create'),
            'edit' => EditBankAccount::route('/{record}/edit'),
        ];
    }
}
