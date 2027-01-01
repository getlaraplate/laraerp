<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\DocumentSequences;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Pages\CreateDocumentSequence;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Pages\EditDocumentSequence;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Pages\ListDocumentSequences;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Schemas\DocumentSequenceForm;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Tables\DocumentSequencesTable;
use Laraplate\ERP\Models\DocumentSequence;
use Override;
use UnitEnum;

final class DocumentSequenceResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = DocumentSequence::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.master_data';

    #[Override]
    protected static ?int $navigationSort = 30;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/document-sequences';
    }

    public static function form(Schema $schema): Schema
    {
        return DocumentSequenceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DocumentSequencesTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('company'))
            ->defaultSort('document_type');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentSequences::route('/'),
            'create' => CreateDocumentSequence::route('/create'),
            'edit' => EditDocumentSequence::route('/{record}/edit'),
        ];
    }
}
