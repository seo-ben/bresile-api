<?php

namespace App\Filament\Resources\Enrollments\Schemas;

use App\Models\BrazilCity;
use App\Models\LevelOffer;
use App\Models\OfferPaymentPlan;
use App\Services\CurrencyService;
use App\Support\AdminPermissionRegistry;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;

class EnrollmentForm
{
    /**
     * @return array<Step>
     */
    public static function getSteps(): array
    {
        return [
            Step::make(__('Identité & Statut'))
                ->description(__('Étudiant et date d’inscription'))
                ->icon('heroicon-m-user')
                ->schema([
                    Grid::make(2)->schema([
                        Select::make('student_id')
                            ->label(__('Étudiant / Candidat'))
                            ->relationship('student', 'email')
                            ->getOptionLabelFromRecordUsing(function ($record): string {
                                $profile = $record->profile;
                                if ($profile && ($profile->first_name || $profile->last_name)) {
                                    return trim("{$profile->first_name} {$profile->last_name}") . " ({$record->email})";
                                }
                                return $record->email;
                            })
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('status')
                            ->label(__('Statut de l’inscription'))
                            ->options([
                                'active' => __('Inscrit / Actif'),
                                'pending_payment' => __('Attente de Paiement'),
                                'validated' => __('Dossier Validé'),
                                'completed' => __('Formation Terminée'),
                                'not_validated' => __('Non Validé'),
                                'excluded_unpaid' => __('Exclu (Impayé)'),
                                'failed_absence' => __('Échec Assiduité'),
                                'withdrawn' => __('Désistement'),
                            ])
                            ->default('pending_payment')
                            ->required(),
                    ]),

                    Grid::make(2)->schema([
                        DateTimePicker::make('enrolled_at')
                            ->label(__('Date d’inscription officielle'))
                            ->required()
                            ->default(now()),

                        TextInput::make('status_reason')
                            ->label(__('Remarque / Motif du statut'))
                            ->placeholder(__('Ex: Dossier consulaire en cours, 1er acompte reçu...')),
                    ]),
                ]),

            Step::make(__('Programme & Mobilité'))
                ->description(__('Niveau, formule et ville d’accueil'))
                ->icon('heroicon-m-academic-cap')
                ->schema([
                    Grid::make(2)->schema([
                        Select::make('level_id')
                            ->label(__('Niveau de Langue (CECRL)'))
                            ->relationship('level', 'name')
                            ->required(),

                        Select::make('offer_id')
                            ->label(__('Formule d’Études & Tarification'))
                            ->options(function () {
                                return LevelOffer::with('level')->get()->mapWithKeys(function ($o) {
                                    $code = $o->level?->code ?? '';
                                    $mode = match ($o->study_mode) {
                                        'in_person_brazil'    => __('Présentiel Brésil (Visa VITEM IV)'),
                                        'visitor_visa_brazil' => __('Présentiel Brésil (Visa Visiteur)'),
                                        default               => __('En ligne (Pays d’origine)'),
                                    };
                                    $dualPrice = CurrencyService::formatDual((float) $o->base_price, $o->currency ?? 'EUR');
                                    return [$o->id => __('Niveau :code — :mode (:price)', ['code' => $code, 'mode' => $mode, 'price' => $dualPrice])];
                                });
                            })
                            ->required(),
                    ]),

                    Grid::make(3)->schema([
                        Select::make('brazil_city_id')
                            ->label(__('Ville d’Accueil au Brésil'))
                            ->options(BrazilCity::pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->placeholder(__('Sélectionner une ville (ex: Brasília)')),

                        Select::make('class_group_id')
                            ->label(__('Classe / Promotion'))
                            ->relationship('classGroup', 'name')
                            ->placeholder(__('Assigner plus tard')),

                        Select::make('rhythm')
                            ->label(__('Rythme d’apprentissage'))
                            ->options([
                                'day' => __('Cours de Jour (Intensif)'),
                                'evening' => __('Cours du Soir (Régulier)'),
                            ]),
                    ]),

                    Grid::make(2)->schema([
                        TextInput::make('target_university')
                            ->label(__('Université Partenaire Ciblée'))
                            ->placeholder(__('Ex: Universidade de Brasília (UnB)')),

                        TextInput::make('country_residence')
                            ->label(__('Pays de Résidence Actuel'))
                            ->placeholder(__('Ex: Sénégal, Côte d\'Ivoire...')),
                    ]),

                    Grid::make(3)->schema([
                        Select::make('visa_type')
                            ->label(__('Type de Visa'))
                            ->options([
                                'vitem_iv'     => __('Visa VITEM IV (Étudiant)'),
                                'visitor_visa' => __('Visa Visiteur (VIVIS)'),
                            ])
                            ->placeholder(__('Aucun (En ligne)')),

                        Select::make('university_course_id')
                            ->label(__('Cours Universitaire Sélectionné'))
                            ->options(fn () => \App\Models\UniversityCourse::with('university')
                                ->orderBy('position')
                                ->get()
                                ->mapWithKeys(fn ($c) => [
                                    $c->id => ($c->university?->sigle ? "[{$c->university->sigle}] " : '') . "{$c->title} ({$c->price} {$c->currency})",
                                ]))
                            ->searchable()
                            ->placeholder(__('Aucun cours sélectionné')),

                        Select::make('study_purpose')
                            ->label(__('Objet d’Étude'))
                            ->options([
                                'social'        => __('Social'),
                                'professionnel' => __('Professionnel'),
                            ])
                            ->placeholder(__('Sélectionner l’objet')),

                        FileUpload::make('previous_level_certificate_path')
                            ->label(__('Justificatif de Niveau Précédent (Prévisualiser / Télécharger)'))
                            ->disk('public')
                            ->directory('level_certificates')
                            ->visibility('public')
                            ->previewable(true)
                            ->openable()
                            ->downloadable()
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                            ->helperText(__('Cliquez sur les icônes ci-dessus pour ouvrir en plein écran ou télécharger le justificatif envoyé par l’étudiant.'))
                            ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_visa_documents'))
                            ->columnSpanFull(),

                        Select::make('previous_level_approval_status')
                            ->label(__('Statut de validation du justificatif'))
                            ->options([
                                'none'     => __('Non requis'),
                                'pending'  => __('En attente de vérification'),
                                'approved' => __('Validé ✓ (Paiement débloqué)'),
                                'rejected' => __('Refusé'),
                            ])
                            ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_visa_documents'))
                            ->default('none'),

                        Textarea::make('previous_level_rejection_reason')
                            ->label(__('Motif du refus (si refusé)'))
                            ->rows(2)
                            ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_visa_documents'))
                            ->placeholder(__('Expliquez pourquoi le document a été refusé...')),
                    ]),

                    Grid::make(2)->schema([
                        DateTimePicker::make('started_at')
                            ->label(__('Date de début des cours')),

                        DateTimePicker::make('ended_at')
                            ->label(__('Date de fin de session')),
                    ]),
                ]),

            Step::make(__('Paiement & Échéances'))
                ->description(__('Plan de règlement échelonné'))
                ->icon('heroicon-m-credit-card')
                ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_financial_amounts'))
                ->schema([
                    Select::make('payment_plan_id')
                        ->label(__('Plan de règlement échelonné'))
                        ->options(function () {
                            return OfferPaymentPlan::all()->mapWithKeys(function ($p) {
                                $dualAmount = CurrencyService::formatDual((float) $p->total_amount, 'EUR');
                                return [$p->id => __(':label — :amount (:count échéance(s))', ['label' => $p->label, 'amount' => $dualAmount, 'count' => $p->installments_count])];
                            });
                        })
                        ->placeholder(__('Sélectionner un échéancier')),
                ]),
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::getSteps());
    }
}
