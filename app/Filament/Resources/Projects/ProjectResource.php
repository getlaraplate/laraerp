<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Projects;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Projects\Pages\CreateProject;
use Laraplate\ERP\Filament\Resources\Projects\Pages\EditProject;
use Laraplate\ERP\Filament\Resources\Projects\Pages\ListProjects;
use Laraplate\ERP\Filament\Resources\Projects\Schemas\ProjectForm;
use Laraplate\ERP\Filament\Resources\Projects\Tables\ProjectsTable;
use Laraplate\ERP\Models\Project;
use Override;
use UnitEnum;

final class ProjectResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Project::class;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.sales';

    #[Override]
    protected static ?int $navigationSort = 60;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/projects';
    }

    #[Override]
    public static function canEdit(Model $record): bool
    {
        if (auth()->check() && ! parent::canEdit($record)) {
            return false;
        }

        return $record instanceof Project && ! $record->isLocked();
    }

    #[Override]
    public static function canDelete(Model $record): bool
    {
        if (auth()->check() && ! parent::canDelete($record)) {
            return false;
        }

        return $record instanceof Project && ! $record->isLocked();
    }

    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company', 'party']))
            ->defaultSort('name');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }
}
