<?php

namespace App\Filament\Resources\LevelOffers\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LevelOffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('level.name')
                    ->label(__('Niveau de Langue'))
                    ->weight('bold')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('study_mode')
                    ->label(__('Modalité d’Études'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'in_person_brazil'    => __('🇧🇷 Présentiel Brésil (VITEM IV)'),
                        'visitor_visa_brazil' => __('🇧🇷 Présentiel Brésil (Visa Visiteur)'),
                        'remote_home_country' => __('💻 En Ligne Direct'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'in_person_brazil'    => 'success',
                        'visitor_visa_brazil' => 'warning',
                        'remote_home_country' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('service_fee')
                    ->label(__('Frais de Service'))
                    ->state(fn ($record): string => \App\Services\CurrencyService::formatInActiveCurrency((float) ($record->service_fee ?? 0), $record->currency ?? 'EUR'))
                    ->description(fn ($record): string => \App\Services\CurrencyService::formatSubEquivalents((float) ($record->service_fee ?? 0), $record->currency ?? 'EUR'))
                    ->weight('bold')
                    ->color('info')
                    ->sortable(),
                TextColumn::make('base_price')
                    ->label(__('Scolarité (Jour)'))
                    ->state(fn ($record): string => \App\Services\CurrencyService::formatInActiveCurrency((float) $record->base_price, $record->currency ?? 'EUR'))
                    ->description(fn ($record): string => $record->day_schedule_label ? ($record->day_schedule_label . ' · ' . \App\Services\CurrencyService::formatSubEquivalents((float) $record->base_price, $record->currency ?? 'EUR')) : \App\Services\CurrencyService::formatSubEquivalents((float) $record->base_price, $record->currency ?? 'EUR'))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('evening_base_price')
                    ->label(__('Scolarité (Soir)'))
                    ->state(function ($record): string {
                        if (! $record->evening_enabled || ! $record->evening_base_price) {
                            return '—';
                        }
                        return \App\Services\CurrencyService::formatInActiveCurrency((float) $record->evening_base_price, $record->currency ?? 'EUR');
                    })
                    ->description(function ($record): ?string {
                        if (! $record->evening_enabled || ! $record->evening_base_price) {
                            return null;
                        }
                        return ($record->evening_schedule_label ?: '18h30 – 21h30');
                    })
                    ->badge(fn ($record): bool => (bool) ($record->evening_enabled && $record->evening_base_price))
                    ->color('warning'),
                TextColumn::make('installments_summary')
                    ->label(__('3 Tranches (Admin)'))
                    ->state(function ($record): string {
                        if ($record->installment_1_amount || $record->installment_2_amount || $record->installment_3_amount) {
                            $curr = $record->currency ?? 'EUR';
                            $t1 = \App\Services\CurrencyService::formatInActiveCurrency((float) $record->installment_1_amount, $curr);
                            $t2 = \App\Services\CurrencyService::formatInActiveCurrency((float) $record->installment_2_amount, $curr);
                            $t3 = \App\Services\CurrencyService::formatInActiveCurrency((float) $record->installment_3_amount, $curr);
                            return "{$t1} / {$t2} / {$t3}";
                        }
                        return 'Non configurées';
                    })
                    ->color(fn ($record): string => ($record->installment_1_amount || $record->installment_2_amount || $record->installment_3_amount) ? 'primary' : 'gray')
                    ->badge(),
                TextColumn::make('currency')
                    ->label(__('Devise'))
                    ->badge(),
                IconColumn::make('is_available')
                    ->label(__('Disponible'))
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label(__('Actif'))
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label(__('Date de création'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label(__('Modifier Offre'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(__('Modifier l’Offre de Formation'))
                    ->modalSubmitActionLabel(__('Enregistrer les Modifications'))
                    ->modalCancelActionLabel(__('Annuler'))
                    ->modalWidth('2xl'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
