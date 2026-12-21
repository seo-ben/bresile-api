<?php

namespace App\Filament\Resources\Forms\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class FormForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('purpose')
                    ->options([
            'registration' => __('Registration'),
            'payment_confirmation' => __('Payment confirmation'),
            'a1_brazil_request' => __('A1 brazil request'),
            'visa_application' => __('Visa application'),
            'refund_request' => __('Refund request'),
            'absence_justification' => __('Absence justification'),
            'other' => __('Other'),
        ])
                    ->required(),
                TextInput::make('title')
                    ->required(),
                Textarea::make('description')
                    ->default(null)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->required(),
                TextInput::make('active_purpose')
                    ->default(null),
            ]);
    }
}
