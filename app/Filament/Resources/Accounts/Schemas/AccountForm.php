<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Accounts\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Filament\Utils\HasForm;
use Laraplate\ERP\Casts\AccountKind;

final class AccountForm
{
    use HasForm;

    public static function configure(Schema $schema): Schema
    {
        self::configureForm($schema);

        $kind_options = collect(AccountKind::cases())
            ->mapWithKeys(static fn (AccountKind $kind): array => [$kind->value => $kind->value])
            ->all();

        return $schema
            ->components([
                Select::make('company_id')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->disabledOn('edit'),
                TextInput::make('code')
                    ->required()
                    ->maxLength(32),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                Select::make('kind')
                    ->options($kind_options)
                    ->required(),
                Select::make('parent_id')
                    ->relationship(
                        name: 'parent',
                        titleAttribute: 'code',
                        modifyQueryUsing: static fn (Builder $query, ?string $search): Builder => $query->orderBy('code'),
                    )
                    ->searchable()
                    ->preload()
                    ->nullable(),
                Toggle::make('is_active')
                    ->default(true),
                KeyValue::make('meta')
                    ->keyLabel('Key')
                    ->valueLabel('Value')
                    ->addActionLabel('Add meta entry')
                    ->nullable(),
            ]);
    }
}
