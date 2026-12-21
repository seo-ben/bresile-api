<?php

namespace App\Filament\Resources\ClassGroups\Tables;

use App\Models\ClassGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ClassGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Promotion / Classe'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('level.name')
                    ->label(__('Niveau CECRL'))
                    ->badge()
                    ->color('emerald')
                    ->sortable(),

                TextColumn::make('study_mode')
                    ->label(__('Modalité'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'in_person_brazil' => __('Présentiel Brésil'),
                        'remote_home_country' => __('En Ligne'),
                        default => ucfirst($state ?? ''),
                    })
                    ->color('sky'),

                TextColumn::make('city.name')
                    ->label(__('Ville Brésil'))
                    ->default(__('En ligne'))
                    ->icon('heroicon-m-map-pin'),

                TextColumn::make('teacher')
                    ->label(__('Professeur'))
                    ->state(function (ClassGroup $record): string {
                        $profile = $record->teacher?->profile;
                        if ($profile && ($profile->first_name || $profile->last_name)) {
                            return trim("{$profile->first_name} {$profile->last_name}");
                        }
                        return $record->teacher?->email ?? 'Non assigné';
                    })
                    ->default(__('Non assigné')),

                TextColumn::make('rhythm')
                    ->label(__('Rythme'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'day' => __('Jour (Intensif)'),
                        'evening' => __('Soir (Régulier)'),
                        default => $state ?? '',
                    })
                    ->color('gray'),

                TextColumn::make('starts_on')
                    ->label(__('Début'))
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('ends_on')
                    ->label(__('Fin'))
                    ->date('d/m/Y')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label(__('Actif'))
                    ->boolean(),
            ])
            ->defaultSort('starts_on', 'desc')
            ->recordAction(EditAction::class)
            ->filters([
                SelectFilter::make('level_id')
                    ->label(__('Filtrer par Niveau'))
                    ->relationship('level', 'name'),
            ])
            ->recordActions([
                EditAction::make()
                    ->label(__('Gérer Promotion'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(fn (\App\Models\ClassGroup $record) => __('Modifier Promotion — :name', ['name' => $record->name]))
                    ->modalDescription(__('Mettez à jour les paramètres de la classe et son calendrier.'))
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
