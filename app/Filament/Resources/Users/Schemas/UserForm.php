<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use App\Support\AdminPermissionRegistry;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Identité & Profil Personnel'))
                    ->description(__('Nom, prénom et coordonnées de contact de la personne.'))
                    ->relationship('profile')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('first_name')
                                ->label(__('Prénom'))
                                ->placeholder(__('Ex: Moussa'))
                                ->required(),

                            TextInput::make('last_name')
                                ->label(__('Nom de Famille'))
                                ->placeholder(__('Ex: Diallo'))
                                ->required(),
                        ]),

                        Grid::make(3)->schema([
                            DatePicker::make('birth_date')
                                ->label(__('Date de Naissance'))
                                ->displayFormat('d/m/Y'),

                            TextInput::make('phone')
                                ->label(__('Téléphone / WhatsApp'))
                                ->tel()
                                ->placeholder(__('+229 97 00 00 00')),

                            TextInput::make('country_code')
                                ->label(__('Code Pays d’Origine (ISO 2)'))
                                ->default('BJ')
                                ->placeholder(__('Ex: BJ, TG, CI, SN, BR'))
                                ->maxLength(2),
                        ]),
                    ]),

                Section::make(__('Dossier d’Inscription & Mobilité au Brésil'))
                    ->description(__('Détails académiques, choix de formation, campus et démarches consulaires.'))
                    ->schema([
                        Grid::make(3)->schema([
                            Select::make('formation_level_id')
                                ->label(__('Formation / Niveau visé'))
                                ->options(fn () => \App\Models\Level::pluck('name', 'id')->toArray())
                                ->placeholder(__('-- Choisir la formation --'))
                                ->searchable(),

                            Select::make('formation_study_mode')
                                ->label(__('Modalité d’études'))
                                ->options([
                                    'in_person_brazil'    => __('🇧🇷 Présentiel au Brésil (Visa VITEM IV)'),
                                    'visitor_visa_brazil' => __('🇧🇷 Présentiel au Brésil (Visa Visiteur)'),
                                    'online'              => __('💻 En Ligne Direct'),
                                ])
                                ->default('in_person_brazil'),

                            TextInput::make('formation_target_university')
                                ->label(__('Université cible'))
                                ->placeholder(__('Ex: USP São Paulo, UnB Brasília')),
                        ]),

                        Grid::make(3)->schema([
                            Select::make('formation_brazil_city_id')
                                ->label(__('Ville d’accueil au Brésil'))
                                ->options(fn () => \App\Models\BrazilCity::pluck('name', 'id')->toArray())
                                ->placeholder(__('-- Choisir la ville --'))
                                ->searchable(),

                            Select::make('formation_status')
                                ->label(__('Statut du dossier'))
                                ->options([
                                    'pending_payment' => __('⏳ En attente de règlement'),
                                    'validated' => __('✅ Dossier validé'),
                                    'active' => __('🟢 Inscrit / Actif'),
                                    'completed' => __('🎓 Formation achevée'),
                                    'withdrawn' => __('❌ Désistement'),
                                ])
                                ->default('pending_payment'),

                            Select::make('formation_rhythm')
                                ->label(__('Rythme des cours'))
                                ->options([
                                    'day' => __('☀️ Cours de jour (Matin / Après-midi)'),
                                    'evening' => __('🌙 Cours du soir'),
                                ])
                                ->default('day'),
                        ]),

                        Grid::make(2)->schema([
                            Placeholder::make('visa_status')
                                ->label(__('Statut Visa VITEM IV'))
                                ->content(function (?User $record): string {
                                    $visa = $record?->visaApplications()->latest('id')->first();
                                    if (! $visa) {
                                        return 'Non requis (en ligne) ou non initié';
                                    }
                                    return match ($visa->status) {
                                        'draft' => __('📝 Dossier en préparation (Brouillon)'),
                                        'submitted' => __('📤 Déposé au Consulat'),
                                        'in_review' => __('🔍 En cours d’instruction consulaire'),
                                        'documents_issued' => __('📋 Attestations officielles délivrées'),
                                        'closed' => __('🔒 Clôturé'),
                                        default => ucfirst($visa->status),
                                    };
                                }),

                            Placeholder::make('enrolled_at')
                                ->label(__('Date d’inscription'))
                                ->content(fn (?User $record): string => $record?->created_at ? $record->created_at->format('d/m/Y à H:i') : '—'),
                        ]),
                    ])
                    ->visible(fn ($get, ?User $record) => ($record && ($record->role === 'student' || $record->enrollments()->exists())) || (! $record && ($get('role') ?? 'student') === 'student')),

                Section::make(__('Compte d’Accès & Sécurité'))
                    ->description(__('Identifiants de connexion et permissions sur la plateforme.'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('email')
                                ->label(__('Adresse Email'))
                                ->email()
                                ->required()
                                ->unique(ignoreRecord: true),

                            TextInput::make('password')
                                ->label(__('Mot de passe'))
                                ->password()
                                ->revealable()
                                ->dehydrated(fn ($state) => filled($state))
                                ->required(fn (string $operation): bool => $operation === 'create')
                                ->helperText(__('Saisissez un mot de passe manuellement ou cliquez sur « Générer un mot de passe fort ». Laissez vide en modification pour conserver l’actuel.'))
                                ->hintAction(
                                    Action::make('generate_password')
                                        ->label(__('Générer un mot de passe fort'))
                                        ->icon('heroicon-m-key')
                                        ->color('primary')
                                        ->action(function (Set $set): void {
                                            $password = self::generateStrongPassword(14);
                                            $set('password', $password);

                                            Notification::make()
                                                ->title(__('Mot de passe fort généré'))
                                                ->body($password)
                                                ->success()
                                                ->persistent()
                                                ->send();
                                        })
                                ),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('role')
                                ->label(__('Rôle sur la plateforme'))
                                ->options(function (): array {
                                    $options = [
                                        'student'         => __('Étudiant (Candidat à la mobilité)'),
                                        'teacher'         => __('Professeur (Enseignant certifié)'),
                                        'accountant'      => __('Comptable (Finances & Trésorerie)'),
                                        'communication'   => __('Communication (Événements, CMS & Messages)'),
                                        'project_manager' => __('Gestionnaire de projets (Inscriptions, Visas & Pédagogie)'),
                                    ];

                                    if (AdminPermissionRegistry::currentUser()?->isSuperAdmin()) {
                                        $options['admin'] = __('Administrateur (Accès complet)');
                                    }

                                    return $options;
                                })
                                ->default('student')
                                ->live()
                                ->afterStateUpdated(function (?string $state, callable $set): void {
                                    if (! $state) {
                                        return;
                                    }
                                    $preset = AdminPermissionRegistry::presetForRole($state);
                                    foreach (array_keys(AdminPermissionRegistry::groupedModuleOptions()) as $groupKey) {
                                        $set('perm_' . $groupKey, $preset[$groupKey] ?? []);
                                    }
                                    $set('perm_capabilities', $preset['capabilities'] ?? []);
                                })
                                ->required()
                                ->disabled(fn (?User $record): bool => ! (AdminPermissionRegistry::currentUser()?->isSuperAdmin()) || ($record?->isSuperAdmin() && $record?->id === AdminPermissionRegistry::currentUser()?->id())),

                            Select::make('status')
                                ->label(__('Statut du compte'))
                                ->options([
                                    'active'               => __('Actif (Peut se connecter)'),
                                    'pending_verification' => __('En attente de confirmation email'),
                                    'suspended'            => __('Suspendu'),
                                ])
                                ->default('active')
                                ->required(),
                        ]),
                    ]),

                Section::make(__('Accès aux Pages & Données Autorisées (Back-Office)'))
                    ->description(__('Décidez exactement quelles pages du panneau /admin et quelles données cet utilisateur peut consulter ou traiter. Les cases sont pré-remplies selon le rôle choisi et restent entièrement personnalisables.'))
                    ->visible(fn ($get): bool => (bool) AdminPermissionRegistry::currentUser()?->isSuperAdmin() && in_array($get('role'), ['accountant', 'communication', 'project_manager'], true))
                    ->schema([
                        Grid::make(2)->schema([
                            CheckboxList::make('perm_modules_inscriptions')
                                ->label(__('Pages — Inscriptions & Visas'))
                                ->options(fn () => AdminPermissionRegistry::groupedModuleOptions()['modules_inscriptions'])
                                ->columns(1)
                                ->bulkToggleable(),

                            CheckboxList::make('perm_modules_finances')
                                ->label(__('Pages — Finances & Trésorerie'))
                                ->options(fn () => AdminPermissionRegistry::groupedModuleOptions()['modules_finances'])
                                ->columns(1)
                                ->bulkToggleable(),

                            CheckboxList::make('perm_modules_pedagogie')
                                ->label(__('Pages — Pédagogie & Académique'))
                                ->options(fn () => AdminPermissionRegistry::groupedModuleOptions()['modules_pedagogie'])
                                ->columns(1)
                                ->bulkToggleable(),

                            CheckboxList::make('perm_modules_communication')
                                ->label(__('Pages — Événements, Communication & CMS'))
                                ->options(fn () => AdminPermissionRegistry::groupedModuleOptions()['modules_communication'])
                                ->columns(1)
                                ->bulkToggleable(),
                        ]),

                        CheckboxList::make('perm_modules_system')
                            ->label(__('Pages — Configuration & Audit Système'))
                            ->options(fn () => AdminPermissionRegistry::groupedModuleOptions()['modules_system'])
                            ->columns(2)
                            ->bulkToggleable(),

                        CheckboxList::make('perm_capabilities')
                            ->label(__('Données Visibles & Actions Autorisées sur ces Pages'))
                            ->helperText(__('Contrôle quelles colonnes sensibles (montants, contacts, documents visa) et quelles actions (validation, écriture, graphiques) sont affichées à cet utilisateur.'))
                            ->options(fn () => AdminPermissionRegistry::capabilityOptions())
                            ->columns(1)
                            ->bulkToggleable(),
                    ]),
            ]);
    }

    /**
     * Generate a cryptographically random strong password containing upper, lower, digit, and symbol.
     */
    protected static function generateStrongPassword(int $length = 14): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '@#$%&*!?';
        $all = $upper . $lower . $digits . $symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        for ($i = count($chars); $i < $length; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        // Fisher-Yates shuffle with random_int
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
