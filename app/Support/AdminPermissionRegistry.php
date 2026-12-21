<?php

namespace App\Support;

use App\Filament\Pages\SiteIdentitySettings;
use App\Filament\Resources\Absences\AbsenceResource;
use App\Filament\Resources\AppSettings\AppSettingResource;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\BankAccounts\BankAccountResource;
use App\Filament\Resources\BrazilCities\BrazilCityResource;
use App\Filament\Resources\ClassGroups\ClassGroupResource;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Filament\Resources\EnrollmentSteps\EnrollmentStepResource;
use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Filament\Resources\EventParticipations\EventParticipationResource;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\ExamResults\ExamResultResource;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\Forms\FormResource;
use App\Filament\Resources\LevelOffers\LevelOfferResource;
use App\Filament\Resources\Levels\LevelResource;
use App\Filament\Resources\OfficialDocuments\OfficialDocumentResource;
use App\Filament\Resources\PartnerUniversities\PartnerUniversityResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\RefundRequests\RefundRequestResource;
use App\Filament\Resources\StudentRequests\StudentRequestResource;
use App\Filament\Resources\UniversityCourses\UniversityCourseResource;
use App\Filament\Resources\UserNotifications\UserNotificationResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\VisaApplications\VisaApplicationResource;
use App\Filament\Resources\VisitorVisas\VisitorVisaResource;
use App\Filament\Resources\WhatsappLeads\WhatsappLeadResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Central registry for Filament panel role permissions & per-user data visibility.
 */
class AdminPermissionRegistry
{
    public const STAFF_ROLES = [
        'accountant',
        'communication',
        'project_manager',
        'admin',
    ];

    /**
     * Map Filament Resource / Page class names to module keys.
     */
    public const CLASS_TO_MODULE = [
        EnrollmentResource::class        => 'enrollments',
        VisaApplicationResource::class   => 'visa_applications',
        VisitorVisaResource::class       => 'visitor_visas',
        OfficialDocumentResource::class  => 'official_documents',
        RefundRequestResource::class     => 'refund_requests',
        StudentRequestResource::class    => 'student_requests',
        UserResource::class              => 'users',
        WhatsappLeadResource::class      => 'whatsapp_leads',

        PaymentResource::class           => 'payments',
        LevelOfferResource::class        => 'level_offers',
        BankAccountResource::class       => 'bank_accounts',

        PartnerUniversityResource::class => 'partner_universities',
        UniversityCourseResource::class  => 'university_courses',
        ClassGroupResource::class        => 'class_groups',
        LevelResource::class             => 'levels',
        AbsenceResource::class           => 'absences',
        ExamResource::class              => 'exams',
        ExamResultResource::class        => 'exam_results',
        BrazilCityResource::class        => 'brazil_cities',

        EventResource::class             => 'events',
        EventParticipationResource::class => 'event_participations',
        UserNotificationResource::class  => 'user_notifications',
        EmailTemplateResource::class     => 'email_templates',

        CmsContentResource::class        => 'cms_contents',
        SiteIdentitySettings::class      => 'site_identity',
        EnrollmentStepResource::class    => 'enrollment_steps',
        FormResource::class              => 'forms',
        AppSettingResource::class        => 'app_settings',
        AuditLogResource::class          => 'audit_logs',
    ];

    public static function moduleForClass(string $class): ?string
    {
        return self::CLASS_TO_MODULE[$class] ?? null;
    }

    /**
     * Grouped module options for the Admin User permission form.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedModuleOptions(): array
    {
        return [
            'modules_inscriptions' => [
                'enrollments'       => __('Dossiers d’Inscription'),
                'visa_applications' => __('Dossiers Visa VITEM IV'),
                'visitor_visas'     => __('Dossiers Visa Visiteur'),
                'official_documents' => __('Documents Officiels & Attestations'),
                'refund_requests'   => __('Remboursements (85%)'),
                'student_requests'  => __('Requêtes Étudiantes'),
                'users'             => __('Étudiants & Utilisateurs'),
                'whatsapp_leads'    => __('Contacts WhatsApp'),
            ],
            'modules_finances' => [
                'payments'          => __('Paiements & Virements'),
                'level_offers'      => __('Tarifs & Scolarités'),
                'bank_accounts'     => __('Comptes Bancaires Pix/IBAN'),
            ],
            'modules_pedagogie' => [
                'partner_universities' => __('Universités & Écoles'),
                'university_courses'   => __('Cours par Université'),
                'class_groups'         => __('Classes & Groupes'),
                'levels'               => __('Niveaux CECRL'),
                'absences'             => __('Suivi des Présences'),
                'exams'                => __('Examens & Épreuves'),
                'exam_results'         => __('Résultats d’Examens'),
                'brazil_cities'        => __('Villes au Brésil'),
            ],
            'modules_communication' => [
                'events'               => __('Catalogue Événements'),
                'event_participations' => __('Demandes & Invitations'),
                'user_notifications'   => __('Notifications Étudiants (App + E-mail)'),
                'email_templates'      => __('Modèles d’Emails'),
                'cms_contents'         => __('Contenus du Site Web'),
                'site_identity'        => __('Identité & Contact du Site'),
            ],
            'modules_system' => [
                'enrollment_steps'     => __('Schéma des Étapes d’Inscription'),
                'forms'                => __('Formulaires d’Inscription'),
                'app_settings'         => __('Paramètres Système'),
                'audit_logs'           => __('Journal d’Audit'),
            ],
        ];
    }

    /**
     * Granular data-level and action-level capability toggles.
     *
     * @return array<string, string>
     */
    public static function capabilityOptions(): array
    {
        return [
            'view_financial_amounts'          => __('Voir les montants financiers, tarifs & totaux'),
            'validate_payments'               => __('Valider / rejeter les paiements, virements & remboursements'),
            'manage_write'                    => __('Créer, modifier & supprimer sur les pages autorisées (sinon lecture seule)'),
            'view_student_contacts'           => __('Voir les coordonnées personnelles (e-mail, téléphone, WhatsApp)'),
            'view_visa_documents'             => __('Voir & valider justificatifs de niveau, pièces consulaires & documents officiels'),
            'manage_events_chat'              => __('Gérer les demandes d’événements, discussions Échange & envois d’invitations'),
            'view_dashboard_enrollments_stats' => __('Tableau de bord : statistiques & graphiques Inscriptions / Visas'),
            'view_dashboard_finance_stats'    => __('Tableau de bord : statistiques Frais Encaissés & Remboursements 85%'),
        ];
    }

    /**
     * Default role presets pre-selected when the Admin picks a role on user creation/edit.
     *
     * @return array<string, array<int, string>>
     */
    public static function presetForRole(string $role): array
    {
        return match ($role) {
            'accountant' => [
                'modules_inscriptions'  => ['enrollments', 'refund_requests'],
                'modules_finances'      => ['payments', 'level_offers', 'bank_accounts'],
                'modules_pedagogie'     => [],
                'modules_communication' => [],
                'modules_system'        => [],
                'capabilities'          => [
                    'view_financial_amounts',
                    'validate_payments',
                    'manage_write',
                    'view_dashboard_finance_stats',
                ],
            ],
            'communication' => [
                'modules_inscriptions'  => ['whatsapp_leads'],
                'modules_finances'      => [],
                'modules_pedagogie'     => [],
                'modules_communication' => ['events', 'event_participations', 'user_notifications', 'email_templates', 'cms_contents', 'site_identity'],
                'modules_system'        => [],
                'capabilities'          => [
                    'manage_write',
                    'view_student_contacts',
                    'manage_events_chat',
                    'view_financial_amounts',
                ],
            ],
            'project_manager' => [
                'modules_inscriptions'  => ['enrollments', 'visa_applications', 'visitor_visas', 'official_documents', 'student_requests', 'users'],
                'modules_finances'      => [],
                'modules_pedagogie'     => ['partner_universities', 'university_courses', 'class_groups', 'levels', 'absences', 'exams', 'exam_results', 'brazil_cities'],
                'modules_communication' => ['events'],
                'modules_system'        => [],
                'capabilities'          => [
                    'manage_write',
                    'view_student_contacts',
                    'view_visa_documents',
                    'view_dashboard_enrollments_stats',
                ],
            ],
            default => [
                'modules_inscriptions'  => [],
                'modules_finances'      => [],
                'modules_pedagogie'     => [],
                'modules_communication' => [],
                'modules_system'        => [],
                'capabilities'          => [],
            ],
        };
    }

    /**
     * Flatten grouped form payload into compact stored JSON.
     *
     * @param  array<string, mixed>  $data
     * @return array{modules: array<int, string>, capabilities: array<int, string>}|null
     */
    public static function extractFromFormData(array $data): ?array
    {
        $role = $data['role'] ?? 'student';
        if (! in_array($role, ['accountant', 'communication', 'project_manager'], true)) {
            return null;
        }

        $modules = [];
        foreach (array_keys(self::groupedModuleOptions()) as $groupKey) {
            $items = $data['perm_' . $groupKey] ?? [];
            if (is_array($items)) {
                $modules = array_merge($modules, $items);
            }
        }

        $capabilities = $data['perm_capabilities'] ?? [];
        if (! is_array($capabilities)) {
            $capabilities = [];
        }

        return [
            'modules'      => array_values(array_unique(array_map('strval', $modules))),
            'capabilities' => array_values(array_unique(array_map('strval', $capabilities))),
        ];
    }

    /**
     * Hydrate form fields from stored user permissions (or role preset if unset).
     *
     * @return array<string, array<int, string>>
     */
    public static function hydrateFormData(?User $user, ?string $roleOverride = null): array
    {
        $role = $roleOverride ?? $user?->role ?? 'student';
        $groups = self::groupedModuleOptions();

        if ($user && is_array($user->admin_permissions)) {
            $storedModules = $user->admin_permissions['modules'] ?? [];
            $storedCaps    = $user->admin_permissions['capabilities'] ?? [];

            $hydrated = ['perm_capabilities' => array_values(array_intersect($storedCaps, array_keys(self::capabilityOptions())))];
            foreach ($groups as $groupKey => $options) {
                $hydrated['perm_' . $groupKey] = array_values(array_intersect($storedModules, array_keys($options)));
            }
            return $hydrated;
        }

        $preset = self::presetForRole($role);
        $hydrated = ['perm_capabilities' => $preset['capabilities'] ?? []];
        foreach (array_keys($groups) as $groupKey) {
            $hydrated['perm_' . $groupKey] = $preset[$groupKey] ?? [];
        }

        return $hydrated;
    }

    /**
     * Effective permissions for a user.
     *
     * @return array{modules: array<int, string>, capabilities: array<int, string>}
     */
    public static function resolvedPermissions(?User $user): array
    {
        if (! $user) {
            return ['modules' => [], 'capabilities' => []];
        }

        if ($user->isSuperAdmin()) {
            $allModules = [];
            foreach (self::groupedModuleOptions() as $options) {
                $allModules = array_merge($allModules, array_keys($options));
            }
            return [
                'modules'      => $allModules,
                'capabilities' => array_keys(self::capabilityOptions()),
            ];
        }

        if (is_array($user->admin_permissions)) {
            return [
                'modules'      => array_values((array) ($user->admin_permissions['modules'] ?? [])),
                'capabilities' => array_values((array) ($user->admin_permissions['capabilities'] ?? [])),
            ];
        }

        $preset = self::presetForRole($user->role);
        $modules = [];
        foreach (array_keys(self::groupedModuleOptions()) as $groupKey) {
            $modules = array_merge($modules, $preset[$groupKey] ?? []);
        }

        return [
            'modules'      => $modules,
            'capabilities' => $preset['capabilities'] ?? [],
        ];
    }

    public static function currentUser(): ?User
    {
        $user = Auth::user();
        return $user instanceof User ? $user : null;
    }

    public static function canAccessModule(?User $user, string $module): bool
    {
        if (! $user || ! $user->isStaff() || $user->status !== 'active') {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }

        $resolved = self::resolvedPermissions($user);
        return in_array($module, $resolved['modules'], true);
    }

    public static function hasCapability(?User $user, string $capability): bool
    {
        if (! $user || ! $user->isStaff() || $user->status !== 'active') {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }

        $resolved = self::resolvedPermissions($user);
        return in_array($capability, $resolved['capabilities'], true);
    }

    public static function canCurrentAccessModule(string $module): bool
    {
        return self::canAccessModule(self::currentUser(), $module);
    }

    public static function currentHasCapability(string $capability): bool
    {
        return self::hasCapability(self::currentUser(), $capability);
    }

    public static function canWriteModule(?User $user, string $module): bool
    {
        if (! self::canAccessModule($user, $module)) {
            return false;
        }
        if ($user && $user->isSuperAdmin()) {
            return true;
        }

        return self::hasCapability($user, 'manage_write');
    }

    public static function canModifyRecord(?User $user, string $module, ?Model $record = null): bool
    {
        if (! self::canWriteModule($user, $module)) {
            return false;
        }

        // Prevent non-super-admins from altering or deleting Super Admin accounts
        if ($record instanceof User && $record->isSuperAdmin() && $user && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'admin'           => __('Administrateur'),
            'accountant'      => __('Comptable'),
            'communication'   => __('Communication'),
            'project_manager' => __('Gestionnaire de projets'),
            'teacher'         => __('Professeur'),
            'student'         => __('Étudiant'),
            default           => ucfirst($role),
        };
    }

    public static function roleBadgeShort(string $role): string
    {
        return match ($role) {
            'admin'           => 'Admin',
            'accountant'      => __('Comptable'),
            'communication'   => __('Communication'),
            'project_manager' => __('Projets'),
            default           => 'Staff',
        };
    }
}
