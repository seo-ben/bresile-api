<?php

namespace App\Filament\Pages;

use App\Services\SiteSettingsService;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SiteIdentitySettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static \UnitEnum|string|null $navigationGroup = 'Configuration & CMS';
    protected static ?int $navigationSort = 5;
    protected static ?string $navigationLabel = 'Identité & Contact du Site';
    protected static ?string $title = 'Identité du Site, Logo & Coordonnées';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('Configuration & CMS');
    }

    public static function getNavigationLabel(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return __('Identité & Contact du Site');
    }

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return __('Identité du Site, Logo & Coordonnées');
    }
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-swatch';
    protected string $view = 'filament.pages.site-identity-settings';

    public static function canAccess(): bool
    {
        return \App\Support\AdminPermissionRegistry::canCurrentAccessModule('site_identity');
    }

    public ?array $data = [];

    public function mount(): void
    {
        $settings = SiteSettingsService::get();
        $this->form->fill([
            'site_name'       => $settings['site_name'],
            'logo_path'       => $settings['logo_path'],
            'tagline_fr'      => $settings['tagline_fr'],
            'tagline_en'      => $settings['tagline_en'],
            'tagline_pt'      => $settings['tagline_pt'],
            'contact_email'        => $settings['contact_email'],
            'contact_phone'        => $settings['contact_phone'],
            'show_email_in_footer' => (bool) ($settings['show_email_in_footer'] ?? true),
            'show_phone_in_footer' => (bool) ($settings['show_phone_in_footer'] ?? true),
            'contact_address'     => $settings['contact_address'],
            'website_url'         => $settings['website_url'],
            'cert_director_name'  => $settings['cert_director_name'],
            'cert_director_title' => $settings['cert_director_title'],
            'cert_weekly_hours'       => $settings['cert_weekly_hours'],
            'cert_legal_footer'       => $settings['cert_legal_footer'],
            'alt_payment_gateway_url' => $settings['alt_payment_gateway_url'] ?? 'https://passerellepaiement.wasmer.app/api/v1',
            'alt_payment_public_key'  => $settings['alt_payment_public_key'] ?? 'PAY_PK_A3D8BA20D5EC4423A9DE8C8D03D1983D',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Logo & Nom du Site'))
                    ->description(__('Ces éléments s’affichent dans la barre de navigation, l’espace étudiant, le panneau admin et sur tous les reçus de paiement officiels.'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('site_name')
                                ->label(__('Nom du Site / École'))
                                ->placeholder(__('Ex: EDUCULT'))
                                ->required()
                                ->maxLength(80),

                            FileUpload::make('logo_path')
                                ->label(__('Logo du Site (PNG / JPG / SVG / WEBP)'))
                                ->disk('public')
                                ->directory('site_branding')
                                ->visibility('public')
                                ->image()
                                ->fetchFileInformation(false)
                                ->previewable(false)
                                ->openable()
                                ->downloadable()
                                ->helperText(__('Téléversez votre logo officiel. Il remplacera automatiquement le logo partout sur le site et sur les reçus.')),
                        ]),
                    ]),

                Section::make(__('Texte sous le Nom du Site (Slogan Multilingue)'))
                    ->description(__('S’adapte automatiquement selon la langue choisie par l’utilisateur (FR / EN / PT-BR).'))
                    ->schema([
                        TextInput::make('tagline_fr')
                            ->label(__('Sous-titre en Français (FR)'))
                            ->placeholder(__('ÉCOLE DE PORTUGAIS & MOBILITÉ AU BRÉSIL'))
                            ->required()
                            ->maxLength(160),

                        Grid::make(2)->schema([
                            TextInput::make('tagline_en')
                                ->label(__('Sous-titre en Anglais (EN)'))
                                ->placeholder(__('PORTUGUESE SCHOOL & STUDENT MOBILITY IN BRAZIL'))
                                ->maxLength(160),

                            TextInput::make('tagline_pt')
                                ->label(__('Sous-titre en Portugais (PT-BR)'))
                                ->placeholder(__('ESCOLA DE PORTUGUÊS & MOBILIDADE NO BRASIL'))
                                ->maxLength(160),
                        ]),
                    ]),

                Section::make(__('Coordonnées Officielles (Footer & Reçus de Paiement)'))
                    ->description(__('Affichées dans le pied de page à la place des réseaux sociaux et en en-tête des reçus téléchargeables.'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('contact_email')
                                ->label(__('Adresse E-mail de l’Application'))
                                ->email()
                                ->placeholder('contact@educult.com.br'),

                            TextInput::make('contact_phone')
                                ->label(__('Numéro de Téléphone / WhatsApp de l’Application'))
                                ->placeholder('+55 61 99999-0000'),
                        ]),

                        Grid::make(2)->schema([
                            Toggle::make('show_email_in_footer')
                                ->label(__('Afficher l’e-mail dans le pied de page (Footer)'))
                                ->default(true),

                            Toggle::make('show_phone_in_footer')
                                ->label(__('Afficher le numéro dans le pied de page (Footer)'))
                                ->default(true),
                        ]),

                        Grid::make(2)->schema([
                            TextInput::make('contact_address')
                                ->label(__('Adresse Officielle (affichée sur les reçus)'))
                                ->placeholder(__('Brasília, Distrito Federal — Brésil')),

                            TextInput::make('website_url')
                                ->label(__('Site Web (affiché sur les reçus)'))
                                ->placeholder('https://educult.com.br'),
                        ]),
                    ]),

                Section::make(__('Personnalisation de l’Attestation Officielle d’Inscription (QR Code)'))
                    ->description(__('Ces informations apparaissent automatiquement sur les attestations sécurisées générées après validation du paiement.'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('cert_director_name')
                                ->label(__('Nom du Signataire / Directeur'))
                                ->placeholder(__('Direction Pédagogique EDUCULT')),

                            TextInput::make('cert_director_title')
                                ->label(__('Fonction du Signataire'))
                                ->placeholder(__('Direction des Admissions & Mobilité Internationale')),
                        ]),

                        TextInput::make('cert_weekly_hours')
                            ->label(__('Charge horaire officielle mentionnée sur l’attestation'))
                            ->placeholder(__('20 heures / semaine (Minimum consulaire VITEM IV respecté)')),

                        TextInput::make('cert_legal_footer')
                            ->label(__('Mention légale de pied d’attestation'))
                            ->placeholder(__('Document officiel sécurisé et vérifiable par QR Code.')),
                    ]),

                Section::make(__('Paiement par Autre Moyen (Passerelle Mobile Money — Moov / Mixx)'))
                    ->description(__('Configuration de la passerelle Mobile Money (XOF / FCFA) utilisée pour le bouton « Payer par autre moyen ».'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('alt_payment_gateway_url')
                                ->label(__('Base URL de l’API Passerelle'))
                                ->url()
                                ->placeholder('https://passerellepaiement.wasmer.app/api/v1'),

                            TextInput::make('alt_payment_public_key')
                                ->label(__('Clé Publique API (X-Public-Key)'))
                                ->placeholder('PAY_PK_A3D8BA20D5EC4423A9DE8C8D03D1983D'),
                        ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        SiteSettingsService::save([
            'site_name'       => $state['site_name'] ?? 'EDUCULT',
            'logo_path'       => $state['logo_path'] ?: null,
            'tagline_fr'      => $state['tagline_fr'] ?? '',
            'tagline_en'      => $state['tagline_en'] ?? '',
            'tagline_pt'      => $state['tagline_pt'] ?? '',
            'contact_email'        => $state['contact_email'] ?? '',
            'contact_phone'        => $state['contact_phone'] ?? '',
            'show_email_in_footer' => (bool) ($state['show_email_in_footer'] ?? false),
            'show_phone_in_footer' => (bool) ($state['show_phone_in_footer'] ?? false),
            'contact_address'     => $state['contact_address'] ?? '',
            'website_url'         => $state['website_url'] ?? '',
            'cert_director_name'  => $state['cert_director_name'] ?? '',
            'cert_director_title' => $state['cert_director_title'] ?? '',
            'cert_weekly_hours'       => $state['cert_weekly_hours'] ?? '',
            'cert_legal_footer'       => $state['cert_legal_footer'] ?? '',
            'alt_payment_gateway_url' => $state['alt_payment_gateway_url'] ?: 'https://passerellepaiement.wasmer.app/api/v1',
            'alt_payment_public_key'  => $state['alt_payment_public_key'] ?: 'PAY_PK_A3D8BA20D5EC4423A9DE8C8D03D1983D',
        ]);

        Notification::make()
            ->title(__('Paramètres d’identité enregistrés'))
            ->body(__('Le logo, le nom du site, le slogan multilingue et les coordonnées ont été mis à jour sur tout le système.'))
            ->success()
            ->send();
    }
}
