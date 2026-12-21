<?php

namespace App\Filament\Resources\RefundRequests\Tables;

use App\Models\RefundRequest;
use App\Services\CurrencyService;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RefundRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student')
                    ->label(__('Étudiant / Bénéficiaire'))
                    ->state(function (RefundRequest $record): string {
                        $profile = $record->student?->profile;
                        if ($profile && ($profile->first_name || $profile->last_name)) {
                            return trim("{$profile->first_name} {$profile->last_name}");
                        }
                        return $record->student?->email ?? 'Candidat';
                    })
                    ->description(fn (RefundRequest $record): string => AdminPermissionRegistry::currentHasCapability('view_student_contacts') ? ($record->student?->email ?? '') : '')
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

                TextColumn::make('reason')
                    ->label(__('Motif Légal'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'visa_refusal' => __('Garantie Refus Consulaire (85%)'),
                        'student_withdrawal' => __('Désistement Volontaire'),
                        'school_cancellation' => __('Annulation École (100%)'),
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'visa_refusal' => 'warning',
                        'school_cancellation' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('total_paid_amount')
                    ->label(__('Frais Versés'))
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_financial_amounts'))
                    ->state(function (RefundRequest $record): string {
                        $baseCurrency = $record->currency ?? 'EUR';
                        $baseAmount = (float) $record->total_paid_amount;
                        return CurrencyService::formatInActiveCurrency($baseAmount, $baseCurrency);
                    })
                    ->sortable(),

                TextColumn::make('refund_percent')
                    ->label(__('Taux Garanti'))
                    ->suffix('%')
                    ->badge()
                    ->color('info'),

                TextColumn::make('refund_amount')
                    ->label(__('Montant Restitué'))
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_financial_amounts'))
                    ->state(function (RefundRequest $record): string {
                        $baseCurrency = $record->currency ?? 'EUR';
                        $baseAmount = (float) $record->refund_amount;
                        return CurrencyService::formatInActiveCurrency($baseAmount, $baseCurrency);
                    })
                    ->description(function (RefundRequest $record): string {
                        $baseCurrency = $record->currency ?? 'EUR';
                        $baseAmount = (float) $record->refund_amount;
                        return CurrencyService::formatSubEquivalents($baseAmount, $baseCurrency);
                    })
                    ->sortable()
                    ->weight('bold')
                    ->color('danger'),

                TextColumn::make('status')
                    ->label(__('Statut Trésorerie'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'paid' => __('Remboursement Effectué'),
                        'submitted' => __('Demande Soumise (À Payer)'),
                        'in_review' => __('En Vérification'),
                        'rejected' => __('Rejeté'),
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'submitted' => 'danger',
                        'in_review' => 'warning',
                        'rejected' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('payout_reference')
                    ->label(__('Réf. Virement Bancaire'))
                    ->fontFamily('mono')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('paid_at')
                    ->label(__('Date Restitution'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordAction(EditAction::class)
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Filtrer par Statut'))
                    ->options([
                        'submitted' => __('À Payer (En attente)'),
                        'paid' => __('Remboursé'),
                        'in_review' => __('En Examen'),
                    ]),
            ])
            ->recordActions([
                Action::make('mark_as_paid')
                    ->label(__('Confirmer Virement Restitution'))
                    ->icon('heroicon-m-banknotes')
                    ->color('success')
                    ->visible(fn (RefundRequest $record): bool => in_array($record->status, ['submitted', 'in_review', 'draft']) && AdminPermissionRegistry::currentHasCapability('validate_payments'))
                    ->form([
                        TextInput::make('payout_reference')
                            ->label(__('Référence bancaire du virement émis'))
                            ->placeholder(__('Ex: VIR-REFUND-2026-9812'))
                            ->required(),
                    ])
                    ->action(function (RefundRequest $record, array $data) {
                        $record->update([
                            'status'           => 'paid',
                            'payout_reference' => $data['payout_reference'],
                            'paid_at'          => now(),
                            'reviewed_by'      => auth()->id(),
                            'reviewed_at'      => now(),
                        ]);

                        Notification::make()
                            ->title(__('Remboursement validé avec succès'))
                            ->body(__('Le virement des 85% garantis a été enregistré et le dossier clôturé.'))
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->label(__('Gérer Dossier'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(fn (RefundRequest $record) => __('Dossier de Remboursement — :name', ['name' => $record->student?->profile ? trim("{$record->student->profile->first_name} {$record->student->profile->last_name}") : ($record->student?->email ?? __('Bénéficiaire'))]))
                    ->modalDescription(__('Vérification et validation de la restitution consulaire 85%.'))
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
