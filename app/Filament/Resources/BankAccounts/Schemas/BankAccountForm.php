<?php

namespace App\Filament\Resources\BankAccounts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class BankAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('label')
                    ->label(__('Libellé du compte'))
                    ->placeholder(__('Ex: Compte Virement EUR / BCEAO FCFA'))
                    ->required(),
                TextInput::make('bank_name')
                    ->label(__('Nom de la banque'))
                    ->placeholder(__('Ex: Ecobank / Société Générale / Banco do Brasil'))
                    ->required(),
                TextInput::make('account_holder')
                    ->label(__('Titulaire du compte'))
                    ->default('Brasil·É Escola de Idiomas')
                    ->required(),
                TextInput::make('account_number')
                    ->label(__('IBAN / Numéro de compte'))
                    ->required(),
                TextInput::make('swift_bic')
                    ->label(__('Code SWIFT / BIC'))
                    ->default(null),
                TextInput::make('country_code')
                    ->label(__('Code Pays (ISO)'))
                    ->default('BJ'),
                Select::make('currency')
                    ->label(__('Devise du Compte'))
                    ->options([
                        'EUR' => __('EUR (€) — Euro'),
                        'XOF' => __('XOF (FCFA) — Franc CFA'),
                        'BRL' => __('BRL (R$) — Real Brésilien'),
                    ])
                    ->default('EUR')
                    ->required(),
                Textarea::make('instructions')
                    ->label(__('Instructions de virement à destination de l’étudiant'))
                    ->placeholder(__('Ex: Préciser impérativement le nom de l’étudiant en motif de virement.'))
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label(__('Compte actif pour les règlements'))
                    ->default(true)
                    ->required(),
            ]);
    }
}
