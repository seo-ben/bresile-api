<?php

namespace App\Filament\Resources\Payments\Schemas;

use App\Models\BankAccount;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Services\CurrencyService;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PaymentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Bénéficiaire & Inscription Associée'))
                    ->description(__('Rattachement du règlement financier à un étudiant et son inscription.'))
                    ->schema([
                        Select::make('student_id')
                            ->label(__('Étudiant / Payeur'))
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

                        Select::make('enrollment_id')
                            ->label(__('Dossier d’Inscription Associé'))
                            ->options(function () {
                                return Enrollment::with(['student.profile', 'level', 'city'])
                                    ->get()
                                    ->mapWithKeys(function ($e) {
                                        $name = $e->student?->profile ? trim("{$e->student->profile->first_name} {$e->student->profile->last_name}") : ($e->student?->email ?? "Candidat");
                                        $level = $e->level?->name ?? 'Niveau non défini';
                                        $city = $e->city?->name ?? 'Brésil';
                                        return [$e->id => "{$name} — {$level} ({$city})"];
                                    });
                            })
                            ->searchable()
                            ->preload()
                            ->placeholder(__('Sélectionner le dossier rattaché')),
                    ]),

                Section::make(__('Montant & Méthode de Règlement'))
                    ->description(__('Détails financiers de la transaction avec conversion directe en temps réel.'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('amount')
                                ->label(__('Montant Réglé'))
                                ->numeric()
                                ->live(onBlur: true)
                                ->helperText(fn ($get) => CurrencyService::getConversionHelper((float) $get('amount'), $get('currency')))
                                ->required(),

                            Select::make('currency')
                                ->label(__('Devise de Paiement'))
                                ->options([
                                    'EUR' => __('EUR (€) — Euro'),
                                    'XOF' => __('XOF (FCFA) — Franc CFA'),
                                    'BRL' => __('BRL (R$) — Real Brésilien'),
                                ])
                                ->default(fn () => CurrencyService::getActiveCurrency())
                                ->live()
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('status')
                                ->label(__('Statut Comptable'))
                                ->options([
                                    'confirmed' => __('Confirmé / Encaissé (Validation automatique)'),
                                    'awaiting_confirmation' => __('Attente Confirmation Virement'),
                                    'initiated' => __('Initié par l’étudiant'),
                                    'refunded' => __('Remboursé (85%)'),
                                    'failed' => __('Échec / Rejeté'),
                                    'cancelled' => __('Annulé'),
                                ])
                                ->default('awaiting_confirmation')
                                ->required(),

                            Select::make('purpose')
                                ->label(__('Type de Frais (Motif)'))
                                ->options([
                                    'service_fee'      => __('Frais de Service (Plateforme & Démarches)'),
                                    'level_fee'        => __('Frais de Scolarité (Formation / Tranche)'),
                                    'final_settlement' => __('Frais de Scolarité (Solde Définitif)'),
                                ])
                                ->default('level_fee')
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('method')
                                ->label(__('Mode de Règlement'))
                                ->options([
                                    'bank_transfer' => __('Virement Bancaire International'),
                                    'card_visa' => __('Carte Bancaire (Visa / Mastercard)'),
                                ])
                                ->default('bank_transfer')
                                ->required(),

                            Select::make('bank_account_id')
                                ->label(__('Compte Bancaire Récepteur (École)'))
                                ->options(function () {
                                    return BankAccount::all()->mapWithKeys(function ($b) {
                                        return [$b->id => "{$b->bank_name} — {$b->account_holder} ({$b->currency})"];
                                    });
                                })
                                ->searchable()
                                ->preload()
                                ->placeholder(__('Sélectionner le compte de réception')),
                        ]),

                        TextInput::make('student_payment_reference')
                            ->label(__('Référence Virement (Ordre / Motif)'))
                            ->placeholder(__('Ex: VIR-2026-AMADOU')),
                    ]),

                Section::make(__('Validation & Traçabilité Automatique'))
                    ->description(__('L’agent validateur et l’horodatage sont enregistrés automatiquement en arrière-plan.'))
                    ->schema([
                        Placeholder::make('trace_info')
                            ->label(__('Statut de Validation Comptable'))
                            ->content(function (?Payment $record): string {
                                if (! $record || $record->status !== 'confirmed') {
                                    return 'Dès le passage au statut "Confirmé / Encaissé", votre identité et l’heure exacte seront enregistrées automatiquement en arrière-plan.';
                                }
                                $validatorName = $record->confirmedBy?->profile
                                    ? trim("{$record->confirmedBy->profile->first_name} {$record->confirmedBy->profile->last_name}")
                                    : ($record->confirmedBy?->email ?? 'Système');
                                $date = $record->confirmed_at?->format('d/m/Y à H:i') ?? now()->format('d/m/Y à H:i');
                                return __('Encaissé et validé par :validator le :date.', ['validator' => $validatorName, 'date' => $date]);
                            }),

                        TextInput::make('failure_reason')
                            ->label(__('Motif d’échec ou anomalie comptable (si rejeté)'))
                            ->placeholder(__('Ex: Justificatif bancaire illisible, montant incomplet...'))
                            ->visible(fn ($get) => in_array($get('status'), ['failed', 'cancelled'])),
                    ]),
            ]);
    }
}
