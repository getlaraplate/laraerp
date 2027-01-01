<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Tasks;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\ERP\Filament\Resources\Tasks\Pages\CreateTask;
use Laraplate\ERP\Filament\Resources\Tasks\Pages\EditTask;
use Laraplate\ERP\Filament\Resources\Tasks\Pages\ListTasks;
use Laraplate\ERP\Filament\Resources\Tasks\Schemas\TaskForm;
use Laraplate\ERP\Filament\Resources\Tasks\Tables\TasksTable;
use Laraplate\ERP\Models\Task;
use Override;
use UnitEnum;

final class TaskResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Task::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.sales';

    #[Override]
    protected static ?int $navigationSort = 110;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'business/tasks';
    }

    public static function form(Schema $schema): Schema
    {
        return TaskForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TasksTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => ListTasks::route('/'), 'create' => CreateTask::route('/create'), 'edit' => EditTask::route('/{record}/edit')];
    }
}
