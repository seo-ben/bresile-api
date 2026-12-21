<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Utilisateur'))
                    ->state(function (User $record): string {
                        $profile = $record->profile;
                        if ($profile && ($profile->first_name || $profile->last_name)) {
                            return trim("{$profile->first_name} {$profile->last_name}");
                        }
                        return $record->email;
                    })
                    ->description(fn (User $record): string => AdminPermissionRegistry::currentHasCapability('view_student_contacts') ? $record->email : '•••@•••')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where('email', 'like', "%{$search}%")
                            ->orWhereHas('profile', function ($qp) use ($search) {
                                $qp->where('first_name', 'like', "%{$search}%")
                                   ->orWhere('last_name', 'like', "%{$search}%");
                            });
                    })
                    ->weight('bold'),

                TextColumn::make('role')
                    ->label(__('Rôle'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => AdminPermissionRegistry::roleLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        'admin'           => 'danger',
                        'accountant'      => 'warning',
                        'communication'   => 'primary',
                        'project_manager' => 'info',
                        'teacher'         => 'gray',
                        'student'         => 'success',
                        default           => 'gray',
                    }),

                TextColumn::make('profile.phone')
                    ->label(__('Téléphone'))
                    ->icon('heroicon-m-phone')
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_student_contacts'))
                    ->default('—'),

                TextColumn::make('status')
                    ->label(__('Statut Compte'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'active' => __('Actif'),
                        'pending' => __('En attente'),
                        'suspended' => __('Suspendu'),
                        default => ucfirst($state ?? 'Actif'),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'pending' => 'warning',
                        'suspended' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('last_login_at')
                    ->label(__('Dernière Connexion'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder(__('Jamais connecté'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordAction(ViewAction::class)
            ->filters([
                SelectFilter::make('role')
                    ->label(__('Filtrer par Rôle'))
                    ->options([
                        'student'         => __('Étudiants'),
                        'teacher'         => __('Professeurs'),
                        'accountant'      => __('Comptables'),
                        'communication'   => __('Communication'),
                        'project_manager' => __('Gestionnaires de projets'),
                        'admin'           => __('Administrateurs'),
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(__('Détails'))
                    ->icon('heroicon-m-eye')
                    ->color('info')
                    ->modalHeading(fn (User $record) => __('Détail de l’Inscription — :name', ['name' => $record->profile ? trim("{$record->profile->first_name} {$record->profile->last_name}") : $record->email]))
                    ->modalDescription(__('Fiche récapitulative complète de l’étudiant et de son dossier de mobilité au Brésil.'))
                    ->modalWidth('4xl')
                    ->mutateRecordDataUsing(function (array $data, User $record): array {
                        $enrollment = $record->enrollments()->latest('id')->first();
                        $data['formation_level_id'] = $enrollment?->level_id;
                        $data['formation_study_mode'] = $enrollment?->offer?->study_mode ?? 'in_person_brazil';
                        $data['formation_target_university'] = $enrollment?->target_university;
                        $data['formation_brazil_city_id'] = $enrollment?->brazil_city_id;
                        $data['formation_status'] = $enrollment?->status ?? 'pending_payment';
                        $data['formation_rhythm'] = $enrollment?->rhythm ?? 'day';
                        return array_merge($data, AdminPermissionRegistry::hydrateFormData($record));
                    }),

                EditAction::make()
                    ->label(__('Modifier'))
                    ->icon('heroicon-m-pencil-square')
                    ->visible(fn (User $record): bool => AdminPermissionRegistry::canModifyRecord(AdminPermissionRegistry::currentUser(), 'users', $record))
                    ->modalHeading(fn (User $record) => __('Modifier le Profil — :name', ['name' => $record->profile ? trim("{$record->profile->first_name} {$record->profile->last_name}") : $record->email]))
                    ->modalDescription(__('Mettez à jour les informations personnelles, la formation visée et les accès.'))
                    ->modalSubmitActionLabel(__('Enregistrer les Modifications'))
                    ->modalCancelActionLabel(__('Annuler'))
                    ->modalWidth('4xl')
                    ->mutateRecordDataUsing(function (array $data, User $record): array {
                        $enrollment = $record->enrollments()->latest('id')->first();
                        $data['formation_level_id'] = $enrollment?->level_id;
                        $data['formation_study_mode'] = $enrollment?->offer?->study_mode ?? 'in_person_brazil';
                        $data['formation_target_university'] = $enrollment?->target_university;
                        $data['formation_brazil_city_id'] = $enrollment?->brazil_city_id;
                        $data['formation_status'] = $enrollment?->status ?? 'pending_payment';
                        $data['formation_rhythm'] = $enrollment?->rhythm ?? 'day';
                        return array_merge($data, AdminPermissionRegistry::hydrateFormData($record));
                    })
                    ->using(function (User $record, array $data): void {
                        $userData = \Illuminate\Support\Arr::only($data, ['email', 'password', 'role', 'status']);
                        if (empty($userData['password'])) {
                            unset($userData['password']);
                        }
                        if (! (AdminPermissionRegistry::currentUser()?->isSuperAdmin())) {
                            unset($userData['role']);
                        } else {
                            $userData['admin_permissions'] = AdminPermissionRegistry::extractFromFormData($data);
                        }
                        $record->update($userData);

                        if (isset($data['profile'])) {
                            $record->profile()->updateOrCreate(
                                ['user_id' => $record->id],
                                $data['profile']
                            );
                        }

                        $levelId = $data['formation_level_id'] ?? null;
                        $studyMode = $data['formation_study_mode'] ?? 'in_person_brazil';
                        $targetUni = $data['formation_target_university'] ?? null;
                        $cityId = $data['formation_brazil_city_id'] ?? null;
                        $status = $data['formation_status'] ?? 'pending_payment';
                        $rhythm = $data['formation_rhythm'] ?? 'day';

                        if ($levelId) {
                            $level = \App\Models\Level::find($levelId);
                            $offer = \App\Models\LevelOffer::where('level_id', $levelId)
                                ->where('study_mode', $studyMode)
                                ->first() ?? \App\Models\LevelOffer::where('level_id', $levelId)->first();
                            $plan = $offer ? \App\Models\OfferPaymentPlan::where('offer_id', $offer->id)->first() : null;

                            $enrollment = $record->enrollments()->latest('id')->first();
                            if ($enrollment) {
                                $enrollment->update([
                                    'level_id' => $levelId,
                                    'offer_id' => $offer?->id ?? $enrollment->offer_id,
                                    'payment_plan_id' => $plan?->id ?? $enrollment->payment_plan_id,
                                    'brazil_city_id' => $cityId,
                                    'target_university' => $targetUni,
                                    'status' => $status,
                                    'rhythm' => $rhythm,
                                ]);
                            } else {
                                $enrollment = \App\Models\Enrollment::create([
                                    'student_id' => $record->id,
                                    'level_id' => $levelId,
                                    'offer_id' => $offer?->id,
                                    'payment_plan_id' => $plan?->id,
                                    'brazil_city_id' => $cityId,
                                    'target_university' => $targetUni,
                                    'country_residence' => $record->profile?->country_code,
                                    'rhythm' => $rhythm,
                                    'status' => $status,
                                    'status_reason' => 'Dossier créé/attribué par l’administrateur',
                                    'enrolled_at' => now(),
                                ]);
                            }

                            if ($studyMode === 'in_person_brazil') {
                                \App\Models\VisaApplication::firstOrCreate(
                                    ['enrollment_id' => $enrollment->id],
                                    [
                                        'student_id' => $record->id,
                                        'status' => 'draft',
                                        'visa_outcome' => 'pending',
                                    ]
                                );
                            }
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label(__('Supprimer la sélection')),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
