<?php

namespace App\Filament\Resources\PartnerUniversities\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PartnerUniversitiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sigle')
                    ->label(__('Sigle'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('name')
                    ->label(__('Nom officiel'))
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),

                TextColumn::make('city')
                    ->label(__('Ville'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('rank_badge')
                    ->label(__('Distinction'))
                    ->badge()
                    ->color('warning')
                    ->searchable(),

                IconColumn::make('is_active')
                    ->label(__('Visible'))
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->sortable(),

                TextColumn::make('position')
                    ->label(__('Ordre'))
                    ->numeric()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label(__('Créé le'))
                    ->dateTime('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('position', 'asc')
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()->label(__('Modifier')),
                DeleteAction::make()->label(__('Supprimer')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}

