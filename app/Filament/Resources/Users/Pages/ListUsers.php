<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Arr;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return __('Étudiants & Utilisateurs');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Créer un Utilisateur'))
                ->icon('heroicon-m-plus')
                ->modalHeading(__('Créer un Compte Utilisateur / Étudiant'))
                ->modalDescription(__('Enregistrez les coordonnées, le rôle et les permissions d’accès exactes.'))
                ->modalSubmitActionLabel(__('Créer le Compte'))
                ->modalCancelActionLabel(__('Annuler'))
                ->modalWidth('4xl')
                ->createAnother(false)
                ->using(function (array $data): User {
                    $userData = Arr::only($data, ['email', 'password', 'role', 'status']);
                    if (! (AdminPermissionRegistry::currentUser()?->isSuperAdmin()) && ($userData['role'] ?? 'student') === 'admin') {
                        $userData['role'] = 'student';
                    }
                    if (AdminPermissionRegistry::currentUser()?->isSuperAdmin()) {
                        $userData['admin_permissions'] = AdminPermissionRegistry::extractFromFormData($data);
                    }

                    $user = User::create($userData);

                    if (! empty($data['profile']) && is_array($data['profile'])) {
                        $user->profile()->updateOrCreate(
                            ['user_id' => $user->id],
                            $data['profile']
                        );
                    }

                    $levelId = $data['formation_level_id'] ?? null;
                    if (($user->role === 'student') && $levelId) {
                        $studyMode = $data['formation_study_mode'] ?? 'in_person_brazil';
                        $offer = \App\Models\LevelOffer::where('level_id', $levelId)
                            ->where('study_mode', $studyMode)
                            ->first() ?? \App\Models\LevelOffer::where('level_id', $levelId)->first();
                        $plan = $offer ? \App\Models\OfferPaymentPlan::where('offer_id', $offer->id)->first() : null;

                        $enrollment = \App\Models\Enrollment::create([
                            'student_id'        => $user->id,
                            'level_id'          => $levelId,
                            'offer_id'          => $offer?->id,
                            'payment_plan_id'   => $plan?->id,
                            'brazil_city_id'    => $data['formation_brazil_city_id'] ?? null,
                            'target_university' => $data['formation_target_university'] ?? null,
                            'country_residence' => $user->profile?->country_code,
                            'rhythm'            => $data['formation_rhythm'] ?? 'day',
                            'status'            => $data['formation_status'] ?? 'pending_payment',
                            'status_reason'     => 'Dossier créé/attribué par l’administrateur',
                            'enrolled_at'       => now(),
                        ]);

                        if ($studyMode === 'in_person_brazil') {
                            \App\Models\VisaApplication::firstOrCreate(
                                ['enrollment_id' => $enrollment->id],
                                [
                                    'student_id'   => $user->id,
                                    'status'       => 'draft',
                                    'visa_outcome' => 'pending',
                                ]
                            );
                        }
                    }

                    return $user;
                }),
        ];
    }
}
