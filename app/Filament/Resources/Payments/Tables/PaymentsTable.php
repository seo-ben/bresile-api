<?php

namespace App\Filament\Resources\Payments\Tables;

use App\Models\Payment;
use App\Services\CurrencyService;
use App\Services\PaymentService;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student')
                    ->label(__('Étudiant / Payeur'))
                    ->state(function (Payment $record): string {
                        $profile = $record->student?->profile;
                        if ($profile && ($profile->first_name || $profile->last_name)) {
                            return trim("{$profile->first_name} {$profile->last_name}");
                        }
                        return $record->student?->email ?? 'Candidat';
                    })
                    ->description(fn (Payment $record): string => AdminPermissionRegistry::currentHasCapability('view_student_contacts') ? ($record->student?->email ?? '') : '')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('student', function ($q) use ($search) {
                            $q->where('email', 'like', "%{$search}%")
                              ->orWhereHas('profile', function ($qp) use ($search) {
                                  $qp->where('first_name', 'like', "%{$search}%")
                                     ->orWhere('last_name', 'like', "%{$search}%");
                              });
                        });
                    })
                    ->weight('bold'),

                TextColumn::make('enrollment.level.name')
                    ->label(__('Formation'))
                    ->badge()
                    ->color('emerald')
                    ->description(fn (Payment $record) => $record->enrollment?->city?->name ? __('Destination: ') . $record->enrollment->city->name : ''),

                TextColumn::make('purpose')
                    ->label(__('Type de Frais'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'service_fee'      => __('Frais de Service'),
                        'final_settlement' => __('Scolarité (Solde)'),
                        default            => __('Frais de Scolarité'),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'service_fee' => 'warning',
                        default       => 'success',
                    }),

                TextColumn::make('amount')
                    ->label(__('Montant Réglé'))
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_financial_amounts'))
                    ->state(function (Payment $record): string {
                        $baseCurrency = $record->currency ?? 'EUR';
                        $baseAmount = (float) $record->amount;
                        return CurrencyService::formatInActiveCurrency($baseAmount, $baseCurrency);
                    })
                    ->description(function (Payment $record): string {
                        $baseCurrency = $record->currency ?? 'EUR';
                        $baseAmount = (float) $record->amount;
                        return CurrencyService::formatSubEquivalents($baseAmount, $baseCurrency);
                    })
                    ->weight('bold')
                    ->sortable(),

                TextColumn::make('method')
                    ->label(__('Mode de Règlement'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'bank_transfer' => __('Virement Bancaire'),
                        'pix' => __('Pix (Brésil)'),
                        'card_visa', 'credit_card', 'card' => __('Carte Bancaire'),
                        'cash' => __('Espèces'),
                        default => ucfirst($state ?? 'Virement'),
                    })
                    ->color('info'),

                TextColumn::make('bankAccount.bank_name')
                    ->label(__('Compte Récepteur'))
                    ->default(__('Compte Général École'))
                    ->icon('heroicon-m-building-library'),

                TextColumn::make('status')
                    ->label(__('Statut Comptable'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'confirmed' => __('Confirmé & Reçu'),
                        'awaiting_confirmation' => __('À Valider (Virement)'),
                        'failed' => __('Rejeté / Échoué'),
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'confirmed' => 'success',
                        'awaiting_confirmation' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('gateway_reference')
                    ->label(__('Référence Transaction'))
                    ->fontFamily('mono')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('confirmed_at')
                    ->label(__('Date Confirmation'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label(__('Date Initiation'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordAction(EditAction::class)
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Filtrer par Statut'))
                    ->options([
                        'awaiting_confirmation' => __('À Valider (En attente)'),
                        'confirmed' => __('Confirmé'),
                        'failed' => __('Échoué'),
                    ]),
                SelectFilter::make('method')
                    ->label(__('Filtrer par Méthode'))
                    ->options([
                        'bank_transfer' => __('Virement Bancaire'),
                        'pix' => __('Pix'),
                        'credit_card' => __('Carte'),
                    ]),
            ])
            ->recordActions([
                Action::make('confirm_transfer')
                    ->label(__('Valider Virement'))
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->visible(fn (Payment $record): bool => $record->status === 'awaiting_confirmation' && AdminPermissionRegistry::currentHasCapability('validate_payments'))
                    ->requiresConfirmation()
                    ->modalHeading(__('Validation comptable du virement'))
                    ->modalDescription(__('Confirmez-vous la bonne réception des fonds ? Cela mettra à jour le solde étudiant et émettra le reçu officiel.'))
                    ->action(function (Payment $record) {
                        app(PaymentService::class)->confirmPayment($record, (int) auth()->id());
                        Notification::make()
                            ->title(__('Paiement validé avec succès'))
                            ->body(__('Le virement a été confirmé et le reçu est disponible.'))
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->label(__('Gérer Règlement'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(fn (Payment $record) => __('Détails du Paiement — :name', ['name' => $record->student?->profile ? trim("{$record->student->profile->first_name} {$record->student->profile->last_name}") : ($record->student?->email ?? __('Règlement'))]))
                    ->modalDescription(__('Consultez et validez le paiement de l’étudiant.'))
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
