<?php

namespace App\Filament\Resources\StudentRequests\Tables;

use App\Models\StudentRequest;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student')
                    ->label(__('Étudiant / Demandeur'))
                    ->state(function (StudentRequest $record): string {
                        $profile = $record->student?->profile;
                        if ($profile && ($profile->first_name || $profile->last_name)) {
                            return trim("{$profile->first_name} {$profile->last_name}");
                        }
                        return $record->student?->email ?? 'Candidat';
                    })
                    ->description(fn (StudentRequest $record): string => $record->student?->email ?? '')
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

                TextColumn::make('type')
                    ->label(__('Nature de la Requête'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'a1_brazil' => __('Inscription A1 Brésil'),
                        'city_change' => __('Changement de Ville'),
                        'offer_access' => __('Offre Spéciale'),
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'a1_brazil' => 'primary',
                        'city_change' => 'sky',
                        'offer_access' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('subject')
                    ->label(__('Objet & Message'))
                    ->default('—')
                    ->limit(40)
                    ->description(fn (StudentRequest $record): string => $record->message ? \Illuminate\Support\Str::limit($record->message, 65) : '')
                    ->searchable(),

                TextColumn::make('attachment_path')
                    ->label(__('Document Joint'))
                    ->formatStateUsing(fn (?string $state, StudentRequest $record): string => $state ? ($record->attachment_name ?: 'Voir pièce jointe') : '—')
                    ->url(fn (StudentRequest $record): ?string => $record->attachment_path ? asset('storage/' . ltrim($record->attachment_path, '/')) : null, shouldOpenInNewTab: true)
                    ->icon(fn (?string $state): ?string => $state ? 'heroicon-m-paper-clip' : null)
                    ->color(fn (?string $state): string => $state ? 'primary' : 'gray'),

                TextColumn::make('status')
                    ->label(__('Statut'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'open' => __('En Cours d’Examen'),
                        'approved' => __('Accordée'),
                        'rejected' => __('Refusée'),
                        'awaiting_student' => __('Attente Étudiant'),
                        'cancelled' => __('Annulée'),
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('created_at')
                    ->label(__('Date de Dépôt'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label(__('Traiter Demande'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(__('Traitement de la Requête Étudiante'))
                    ->modalDescription(__('Consultez et répondez à la demande de l’étudiant.'))
                    ->modalSubmitActionLabel(__('Enregistrer la Décision'))
                    ->modalCancelActionLabel(__('Annuler'))
                    ->modalWidth('3xl'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Statut'))
                    ->options([
                        'open' => __('En Cours'),
                        'approved' => __('Accordée'),
                        'rejected' => __('Refusée'),
                    ]),
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options([
                        'a1_brazil' => __('A1 Brésil'),
                        'city_change' => __('Changement Ville'),
                    ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label(__('Supprimer la sélection')),
                ]),
            ]);
    }
}
