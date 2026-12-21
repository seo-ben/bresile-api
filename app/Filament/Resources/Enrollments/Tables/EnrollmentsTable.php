<?php

namespace App\Filament\Resources\Enrollments\Tables;

use App\Filament\Resources\Enrollments\Schemas\EnrollmentForm;
use App\Models\Enrollment;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Wizard;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student')
                    ->label(__('Étudiant / Candidat'))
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
                            $q->where('email', 'like', "%{$search}%")
                              ->orWhereHas('profile', function ($qp) use ($search) {
                                  $qp->where('first_name', 'like', "%{$search}%")
                                     ->orWhere('last_name', 'like', "%{$search}%");
                              });
                        });
                    })
                    ->weight('bold')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderBy('student_id', $direction);
                    }),

                TextColumn::make('level.name')
                    ->label(__('Formation & Modalité'))
                    ->state(fn (Enrollment $record): string => $record->level?->name ?? __('Niveau non défini'))
                    ->description(function (Enrollment $record): string {
                        if ($record->visa_type === 'visitor_visa') {
                            return __('Présentiel Brésil (Visa Visiteur)');
                        }
                        return match ($record->offer?->study_mode) {
                            'in_person_brazil'    => __('Présentiel Brésil (Visa VITEM IV)'),
                            'visitor_visa_brazil' => __('Présentiel Brésil (Visa Visiteur)'),
                            'remote_home_country' => __('En Ligne (Pays d’origine)'),
                            default => __('Formation standard'),
                        };
                    })
                    ->weight('medium'),

                TextColumn::make('city.name')
                    ->label(__('Affectation'))
                    ->state(fn (Enrollment $record): string => $record->city?->name ? "{$record->city->name} ({$record->city->state_code})" : ($record->offer?->study_mode === 'remote_home_country' ? __('En ligne') : __('Non assignée')))
                    ->description(fn (Enrollment $record): string => $record->classGroup?->name ? "Classe : {$record->classGroup->name}" : ($record->country_residence ? "Résidence : {$record->country_residence}" : 'Sans classe assignée'))
                    ->icon('heroicon-m-map-pin')
                    ->iconColor(fn (Enrollment $record): string => $record->city ? 'primary' : 'gray'),

                TextColumn::make('universityCourse.title')
                    ->label(__('Cours sélectionné'))
                    ->wrap()
                    ->weight('bold')
                    ->color('success')
                    ->description(fn (Enrollment $record): ?string => $record->universityCourse
                        ? trim(($record->universityCourse->university?->sigle ?? '') . ' · ' . ($record->universityCourse->region ?? ''))
                        : null)
                    ->placeholder(__('Non sélectionné'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('study_purpose')
                    ->label(__('Objet d’Étude'))
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'social'        => __('Social'),
                        'professionnel' => __('Professionnel'),
                        default         => '—',
                    })
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('previous_level_certificate_path')
                    ->label(__('Justificatif Préc.'))
                    ->formatStateUsing(fn (?string $state): string => $state ? __('Voir fichier') : '—')
                    ->url(fn (Enrollment $record): ?string => $record->previous_level_certificate_path ? asset('storage/' . $record->previous_level_certificate_path) : null, shouldOpenInNewTab: true)
                    ->color(fn (?string $state): string => $state ? 'primary' : 'gray')
                    ->icon(fn (?string $state): ?string => $state ? 'heroicon-m-document-arrow-down' : null)
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_visa_documents'))
                    ->toggleable(),

                TextColumn::make('previous_level_approval_status')
                    ->label(__('Validation Niveau'))
                    ->badge()
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_visa_documents'))
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'pending'  => __('En attente'),
                        'approved' => __('Validé ✓'),
                        'rejected' => __('Refusé'),
                        default    => '—',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'pending'  => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default    => 'gray',
                    }),

                TextColumn::make('target_university')
                    ->label(__('Univ. Cible'))
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('status')
                    ->label(__('Statut'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'active' => __('Inscrit / Actif'),
                        'pending_payment' => __('Attente Paiement'),
                        'completed' => __('Terminé'),
                        'validated' => __('Dossier Validé'),
                        'not_validated' => __('Non Validé'),
                        'excluded_unpaid' => __('Exclu (Impayé)'),
                        'failed_absence' => __('Échec Assiduité'),
                        'withdrawn' => __('Désistement'),
                        default => ucfirst($state ?? 'Inconnu'),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'active', 'validated' => 'success',
                        'pending_payment' => 'warning',
                        'completed' => 'info',
                        'excluded_unpaid', 'failed_absence', 'withdrawn' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('visaApplication.visa_outcome')
                    ->label(__('Visa Brésil'))
                    ->badge()
                    ->formatStateUsing(function (?string $state, Enrollment $record): string {
                        if ($record->offer?->study_mode === 'remote_home_country' && $record->visa_type !== 'visitor_visa') {
                            return __('Non requis');
                        }
                        $prefix = $record->visa_type === 'visitor_visa' ? __('Visiteur : ') : __('VITEM IV : ');
                        return $prefix . match ($state) {
                            'granted' => __('Accordé'),
                            'pending' => __('En Instruction'),
                            'refused' => __('Refusé (85%)'),
                            default => __('À constituer'),
                        };
                    })
                    ->color(function (?string $state, Enrollment $record): string {
                        if ($record->offer?->study_mode === 'remote_home_country' && $record->visa_type !== 'visitor_visa') {
                            return 'gray';
                        }
                        return match ($state) {
                            'granted' => 'success',
                            'pending' => 'warning',
                            'refused' => 'danger',
                            default => 'slate',
                        };
                    }),

                TextColumn::make('enrolled_at')
                    ->label(__('Date'))
                    ->dateTime('d/m/Y')
                    ->color('gray')
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordAction(EditAction::class)
            ->recordActions([
                Action::make('approve_previous_level')
                    ->label(__('Valider niveau'))
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->visible(fn (Enrollment $record): bool => $record->previous_level_approval_status === 'pending'
                        && AdminPermissionRegistry::currentHasCapability('view_visa_documents')
                        && AdminPermissionRegistry::canWriteModule(AdminPermissionRegistry::currentUser(), 'enrollments'))
                    ->requiresConfirmation()
                    ->modalHeading(__('Valider le justificatif de niveau précédent ?'))
                    ->modalDescription(__('L’étudiant sera notifié par email et dans son portail, et son accès au paiement pour ce cours sera immédiatement débloqué.'))
                    ->action(function (Enrollment $record) {
                        $hasPaid = \App\Models\Payment::where('enrollment_id', $record->id)
                            ->where('status', 'confirmed')
                            ->exists();

                        $record->update([
                            'previous_level_approval_status'  => 'approved',
                            'previous_level_reviewed_at'      => now(),
                            'previous_level_rejection_reason' => null,
                            'course_reservation_expires_at'   => $hasPaid
                                ? null
                                : now()->addHours(\App\Services\CourseReservationService::RESERVATION_HOURS),
                        ]);

                        if ($record->student) {
                            $courseTitle = $record->universityCourse?->title ?? 'votre cours';
                            \App\Services\StudentNotificationService::notify(
                                user: $record->student->load('profile'),
                                type: 'level_proof_approved',
                                title: 'Justificatif validé — Vous pouvez poursuivre !',
                                body: "Votre justificatif de niveau précédent pour « {$courseTitle} » a été validé par l’école. Vous pouvez maintenant procéder au paiement pour confirmer votre place.",
                                actionTab: 'payments',
                                tone: 'success',
                                icon: 'fa-circle-check'
                            );
                        }

                        Notification::make()->title(__('Justificatif validé et étudiant notifié'))->success()->send();
                    }),

                Action::make('reject_previous_level')
                    ->label(__('Refuser'))
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->visible(fn (Enrollment $record): bool => $record->previous_level_approval_status === 'pending'
                        && AdminPermissionRegistry::currentHasCapability('view_visa_documents')
                        && AdminPermissionRegistry::canWriteModule(AdminPermissionRegistry::currentUser(), 'enrollments'))
                    ->form([
                        Textarea::make('reason')
                            ->label(__('Motif du refus'))
                            ->required()
                            ->rows(3)
                            ->placeholder(__('Ex : Document illisible ou ne correspondant pas au niveau A1 validé.')),
                    ])
                    ->action(function (Enrollment $record, array $data) {
                        $record->update([
                            'previous_level_approval_status'  => 'rejected',
                            'previous_level_reviewed_at'      => now(),
                            'previous_level_rejection_reason' => $data['reason'],
                            'course_reservation_expires_at'   => null,
                        ]);

                        if ($record->student) {
                            $courseTitle = $record->universityCourse?->title ?? 'votre cours';
                            \App\Services\StudentNotificationService::notify(
                                user: $record->student->load('profile'),
                                type: 'level_proof_rejected',
                                title: 'Justificatif de niveau non validé',
                                body: "Votre justificatif pour « {$courseTitle} » n’a pas pu être validé. Motif : {$data['reason']}. Veuillez soumettre un nouveau document dans Mes Cours.",
                                actionTab: 'courses',
                                tone: 'danger',
                                icon: 'fa-circle-xmark'
                            );
                        }

                        Notification::make()->title(__('Justificatif refusé et étudiant notifié'))->warning()->send();
                    }),

                EditAction::make()
                    ->label(__('Modifier'))
                    ->icon('heroicon-m-pencil-square')
                    ->modalHeading(__('Dossier d’Inscription Étudiant'))
                    ->modalDescription(__('Consultez et modifiez les informations de l’inscription.'))
                    ->modalWidth('4xl')
                    ->modalSubmitActionLabel(__('Enregistrer les Modifications'))
                    ->steps(EnrollmentForm::getSteps())
                    ->skippableSteps()
                    ->modifyWizardUsing(fn (Wizard $wizard) => $wizard
                        ->nextAction(fn ($action) => $action->label(__('Suivant'))->icon('heroicon-m-arrow-right'))
                        ->previousAction(fn ($action) => $action->label(__('Précédent'))->icon('heroicon-m-arrow-left'))
                    ),
            ])
            ->filters([
                SelectFilter::make('level_id')
                    ->label(__('Filtrer par Niveau'))
                    ->relationship('level', 'name'),

                SelectFilter::make('brazil_city_id')
                    ->label(__('Filtrer par Ville'))
                    ->relationship('city', 'name'),

                SelectFilter::make('status')
                    ->label(__('Filtrer par Statut'))
                    ->options([
                        'active' => __('Actif'),
                        'pending_payment' => __('Attente Paiement'),
                        'validated' => __('Validé'),
                        'completed' => __('Terminé'),
                        'withdrawn' => __('Désistement'),
                    ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label(__('Supprimer la sélection')),
                ]),
            ]);
    }
}
