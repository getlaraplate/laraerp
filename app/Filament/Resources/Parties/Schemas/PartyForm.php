<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Parties\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Laraplate\Core\Filament\Utils\HasForm;

final class PartyForm
{
    use HasForm;

    public static function configure(Schema $schema): Schema
    {
        self::configureForm($schema);

        return $schema
            ->components([
                Select::make('company_id')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->disabledOn('edit'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('tax_id')
                    ->maxLength(32),
                TextInput::make('vat_number')
                    ->maxLength(32),
                TextInput::make('fiscal_country')
                    ->length(2)
                    ->default('IT'),
                TextInput::make('address_line')
                    ->maxLength(255),
                TextInput::make('postal_code')
                    ->maxLength(16),
                TextInput::make('city')
                    ->maxLength(128),
                TextInput::make('province')
                    ->maxLength(8),
                TextInput::make('country')
                    ->length(2)
                    ->default('IT'),
                TextInput::make('einvoice_recipient_code')
                    ->maxLength(7),
                TextInput::make('einvoice_pec_email')
                    ->email()
                    ->maxLength(255),
                Toggle::make('is_customer')
                    ->default(true),
                Toggle::make('is_supplier')
                    ->default(false),
                Toggle::make('is_active')
                    ->default(true),
            ]);
    }
}
