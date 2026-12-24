<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRequests\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Laraplate\Core\Filament\Utils\HasForm;
use Laraplate\ERP\Filament\Support\PartySelect;

final class PaymentRequestForm
{
    use HasForm;

    public static function configure(Schema $schema): Schema
    {
        self::configureForm($schema);

        return $schema->components([
            Select::make('company_id')->relationship('company', 'name')->searchable()->preload()->required()->disabledOn('edit'),
            PartySelect::make('party_id')
                ->rules(['nullable', 'required_without:user_id', 'prohibits:user_id']),
            Select::make('user_id')->relationship('user', 'name')->searchable()->preload()
                ->rules(['nullable', 'required_without:party_id', 'prohibits:party_id']),
            TextInput::make('amount')->numeric()->minValue(0.0001)->required(),
            TextInput::make('currency')->length(3)->default('EUR')->required(),
            DatePicker::make('due_on'),
            TextInput::make('provider_code')->default('stub')->required()->disabled(),
            Textarea::make('description')->columnSpanFull(),
        ]);
    }
}
