<?php

namespace App\Filament\Resources\BankAccounts\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BankAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->label(__('Libellé du Compte'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('bank_name')
                    ->label(__('Banque'))
                    ->icon('heroicon-m-building-library')
                    ->searchable(),

                TextColumn::make('account_holder')
                    ->label(__('Titulaire du Compte'))
                    ->searchable(),

                TextColumn::make('account_number')
                    ->label(__('IBAN / Numéro de Compte'))
                    ->fontFamily('mono')
                    ->searchable(),

                TextColumn::make('swift_bic')
                    ->label(__('SWIFT / BIC / Clé Pix'))
                    ->fontFamily('mono')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('currency')
                    ->label(__('Devise'))
                    ->badge()
                    ->color('info'),

                IconColumn::make('is_active')
                    ->label(__('Actif pour réceptions'))
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger'),
            ])
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label(__('Modifier'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(fn (\App\Models\BankAccount $record) => __('Modifier Compte — :label', ['label' => $record->label]))
                    ->modalSubmitActionLabel(__('Enregistrer les Modifications'))
                    ->modalCancelActionLabel(__('Annuler'))
                    ->modalWidth('2xl'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label(__('Supprimer la sélection')),
                ]),
            ]);
    }
}
