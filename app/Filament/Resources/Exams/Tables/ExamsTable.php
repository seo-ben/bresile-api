<?php

namespace App\Filament\Resources\Exams\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ExamsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('Épreuve / Examen'))
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('level.name')
                    ->label(__('Niveau CECRL'))
                    ->badge()
                    ->color('primary')
                    ->sortable(),

                TextColumn::make('classGroup.name')
                    ->label(__('Promotion / Groupe'))
                    ->badge()
                    ->color('gray')
                    ->placeholder(__('Toutes promotions'))
                    ->sortable(),

                TextColumn::make('exam_date')
                    ->label(__('Date d’Examen'))
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('max_score')
                    ->label(__('Barème'))
                    ->formatStateUsing(fn ($state) => "/ {$state}")
                    ->alignEnd(),

                TextColumn::make('weight')
                    ->label(__('Coeff.'))
                    ->alignEnd(),
            ])
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label(__('Modifier'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(__('Modifier l’Épreuve'))
                    ->modalWidth('2xl'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
