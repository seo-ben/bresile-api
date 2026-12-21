<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class LatestEnrollmentsWidget extends TableWidget
{
    protected static ?int $sort = 5;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        return AdminPermissionRegistry::canCurrentAccessModule('enrollments')
            || AdminPermissionRegistry::currentHasCapability('view_dashboard_enrollments_stats');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Dernières Inscriptions & Dossiers Étudiants'))
            ->description(__('Suivi en temps réel des apprenants inscrits pour la mobilité au Brésil'))
            ->query(
                Enrollment::query()
                    ->with(['student.profile', 'level', 'city'])
                    ->latest()
            )
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('student')
                    ->label(__('Étudiant'))
                    ->state(function (Enrollment $record): string {
                        $profile = $record->student?->profile;
                        if ($profile && ($profile->first_name || $profile->last_name)) {
                            return trim("{$profile->first_name} {$profile->last_name}");
                        }
                        return $record->student?->email ?? 'Candidat';
                    })
                    ->description(fn (Enrollment $record): string => AdminPermissionRegistry::currentHasCapability('view_student_contacts') ? ($record->student?->email ?? '') : '')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('student', function ($q) use ($search) {
                            $q->where('email', 'like', "%{$search}%");
                        });
                    }),

                TextColumn::make('level.name')
                    ->label(__('Niveau Langue'))
                    ->badge()
                    ->color('emerald'),

                TextColumn::make('city.name')
                    ->label(__('Destination Brésil'))
                    ->icon('heroicon-m-map-pin')
                    ->default(__('Non assignée')),

                TextColumn::make('rhythm')
                    ->label(__('Rythme'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('status')
                    ->label(__('Statut'))
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'pending' => 'warning',
                        'completed' => 'info',
                        'canceled' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'active' => __('Actif'),
                        'pending' => __('En attente'),
                        'completed' => __('Terminé'),
                        'canceled' => __('Annulé'),
                        default => ucfirst($state ?? 'Inconnu'),
                    }),

                TextColumn::make('created_at')
                    ->label(__('Date Inscription'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('Voir Dossier'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->visible(fn (): bool => AdminPermissionRegistry::canCurrentAccessModule('enrollments'))
                    ->url(fn (Enrollment $record): string => url("/admin/enrollments/{$record->id}/edit")),
            ]);
    }
}
