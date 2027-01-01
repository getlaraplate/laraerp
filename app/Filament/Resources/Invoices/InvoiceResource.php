<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Invoices;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Invoices\Pages\CreateInvoice;
use Laraplate\ERP\Filament\Resources\Invoices\Pages\EditInvoice;
use Laraplate\ERP\Filament\Resources\Invoices\Pages\ListInvoices;
use Laraplate\ERP\Filament\Resources\Invoices\Schemas\InvoiceForm;
use Laraplate\ERP\Filament\Resources\Invoices\Tables\InvoicesTable;
use Laraplate\ERP\Models\Invoice;
use Override;
use UnitEnum;

final class InvoiceResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Invoice::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.accounting';

    #[Override]
    protected static ?int $navigationSort = 60;

    #[Override]
    protected static ?string $recordTitleAttribute = 'id';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/invoices';
    }

    public static function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InvoicesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'create' => CreateInvoice::route('/create'),
            'edit' => EditInvoice::route('/{record}/edit'),
        ];
    }

    #[Override]
    public static function canDelete(Model $record): bool
    {
        if (! parent::canDelete($record)) {
            return false;
        }

        return $record instanceof Invoice && $record->journal_entry_id === null;
    }
}
