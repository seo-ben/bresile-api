<?php

namespace App\Filament\Resources\EventParticipations;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\EventParticipations\Pages\ListEventParticipations;
use App\Models\EventMessage;
use App\Models\EventParticipation;
use App\Services\CurrencyService;
use App\Services\MobileMoneyGatewayService;
use App\Services\SiteSettingsService;
use App\Services\StudentNotificationService;
use App\Support\AdminPermissionRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;

class EventParticipationResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = 'Événements';
    protected static ?int $navigationSort = 2;

    protected static ?string $model = EventParticipation::class;
    protected static ?string $slug = 'event-participations';
    protected static ?string $navigationLabel = 'Demandes & Invitations';
    protected static ?string $pluralModelLabel = 'Demandes de Participation & Invitations';
    protected static ?string $modelLabel = 'Demande de Participation';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    public static function getNavigationBadge(): ?string
    {
        $count = EventParticipation::whereIn('status', ['pending', 'accepted', 'paid'])->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('event.title')
                    ->label(__('Événement'))
                    ->weight('bold')
                    ->wrap()
                    ->searchable(),

                TextColumn::make('user.email')
                    ->label(__('Utilisateur'))
                    ->formatStateUsing(fn (?string $state): string => AdminPermissionRegistry::currentHasCapability('view_student_contacts') ? ($state ?? '') : '•••@•••')
                    ->description(fn (EventParticipation $record): string => trim(
                        ($record->user?->profile?->first_name ?? '') . ' ' . ($record->user?->profile?->last_name ?? '')
                    ))
                    ->searchable(),

                TextColumn::make('mode_badge')
                    ->label(__('Mode'))
                    ->badge()
                    ->state(function (EventParticipation $record): string {
                        if (! $record->event?->requires_invitation) {
                            return __('Sans invitation');
                        }
                        return $record->event->allow_exchange ? __('💬 Échange') : __('⚡ Paiement direct');
                    })
                    ->color(fn (EventParticipation $record): string => ! $record->event?->requires_invitation ? 'gray' : ($record->event->allow_exchange ? 'primary' : 'warning')),

                TextColumn::make('status')
                    ->label(__('Statut'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending'         => __('En attente'),
                        'accepted'        => __('Acceptée (Échange ouvert)'),
                        'payment_sent'    => __('Lien de paiement envoyé'),
                        'paid'            => __('Payé (À envoyer)'),
                        'invitation_sent' => __('Invitation envoyée ✓'),
                        'confirmed'       => __('Participation confirmée ✓'),
                        'rejected'        => __('Refusée'),
                        default           => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending'         => 'warning',
                        'accepted'        => 'info',
                        'payment_sent'    => 'primary',
                        'paid'            => 'success',
                        'invitation_sent' => 'success',
                        'confirmed'       => 'success',
                        'rejected'        => 'danger',
                        default           => 'gray',
                    }),

                TextColumn::make('payment_amount')
                    ->label(__('Prix'))
                    ->visible(fn (): bool => AdminPermissionRegistry::currentHasCapability('view_financial_amounts'))
                    ->state(function (EventParticipation $record): string {
                        $amount = $record->payment_amount ?? $record->event?->invitation_price;
                        if (! $amount) {
                            return __('Gratuit');
                        }
                        return CurrencyService::formatInActiveCurrency((float) $amount, $record->payment_currency ?: ($record->event?->currency ?: 'EUR'));
                    }),

                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Statut'))
                    ->options([
                        'pending'         => __('En attente'),
                        'accepted'        => __('Acceptée (Échange)'),
                        'payment_sent'    => __('Lien de paiement envoyé'),
                        'paid'            => __('Payé'),
                        'invitation_sent' => __('Invitation envoyée'),
                        'confirmed'       => __('Confirmée (Sans invitation)'),
                        'rejected'        => __('Refusée'),
                    ]),
            ])
            ->recordActions([
                // 1. Accepter la demande (uniquement quand Option Échange activée)
                Action::make('accept_exchange')
                    ->label(__('Accepter (Échange)'))
                    ->icon('heroicon-m-check-circle')
                    ->color('info')
                    ->visible(fn (EventParticipation $record): bool => (bool) ($record->event?->requires_invitation && $record->event?->allow_exchange && $record->status === 'pending' && AdminPermissionRegistry::currentHasCapability('manage_events_chat')))
                    ->action(function (EventParticipation $record) {
                        $record->update(['status' => 'accepted']);
                        if ($record->user) {
                            StudentNotificationService::notify(
                                user: $record->user->load('profile'),
                                type: 'event_accepted',
                                title: 'Demande acceptée — Discussion ouverte',
                                body: "Votre demande pour « {$record->event->title} » a été acceptée. Vous pouvez maintenant échanger directement avec l’administration dans l’onglet Événements sur les modalités de votre invitation.",
                                actionTab: 'events',
                                tone: 'success',
                                icon: 'fa-comments'
                            );
                        }
                        Notification::make()->title(__('Demande acceptée et discussion ouverte'))->success()->send();
                    }),

                // 2. Discuter / Échanger avec l'utilisateur (uniquement si Option Échange activée)
                Action::make('chat')
                    ->label(__('Échanger'))
                    ->icon('heroicon-m-chat-bubble-left-right')
                    ->color('primary')
                    ->visible(fn (EventParticipation $record): bool => (bool) ($record->event?->requires_invitation && $record->event?->allow_exchange && in_array($record->status, ['accepted', 'payment_sent', 'paid', 'invitation_sent'], true) && AdminPermissionRegistry::currentHasCapability('manage_events_chat')))
                    ->modalHeading(fn (EventParticipation $record) => __('Discussion — :title', ['title' => $record->event->title]))
                    ->modalWidth('2xl')
                    ->form([
                        Placeholder::make('history')
                            ->label(__('Fil de discussion'))
                            ->content(function (EventParticipation $record): HtmlString {
                                $msgs = $record->messages()->with('sender.profile')->get();
                                if ($msgs->isEmpty()) {
                                    return new HtmlString('<p style="color:#64748b;font-size:0.85rem;">Aucun message pour le moment. Démarrez l’échange ci-dessous.</p>');
                                }
                                $html = '<div style="max-height:260px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;padding:8px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;">';
                                foreach ($msgs as $m) {
                                    $isAdmin = $m->sender_role === 'admin';
                                    $bg = $isAdmin ? '#dbeafe' : '#ffffff';
                                    $align = $isAdmin ? 'flex-end' : 'flex-start';
                                    $who = $isAdmin ? 'Administration' : ($m->sender?->email ?? 'Étudiant');
                                    $html .= '<div style="align-self:' . $align . ';max-width:85%;background:' . $bg . ';padding:8px 12px;border-radius:10px;border:1px solid #cbd5e1;">';
                                    $html .= '<div style="font-size:11px;font-weight:700;color:#334155;">' . e($who) . ' · ' . $m->created_at?->format('d/m H:i') . '</div>';
                                    $html .= '<div style="font-size:13px;color:#0f172a;margin-top:2px;">' . nl2br(e($m->message)) . '</div>';
                                    $html .= '</div>';
                                }
                                $html .= '</div>';
                                return new HtmlString($html);
                            }),
                        Textarea::make('reply')
                            ->label(__('Votre message à l’utilisateur'))
                            ->rows(3)
                            ->required(),
                    ])
                    ->action(function (EventParticipation $record, array $data) {
                        EventMessage::create([
                            'event_participation_id' => $record->id,
                            'sender_id'              => auth()->id() ?? $record->user_id,
                            'sender_role'            => 'admin',
                            'message'                => $data['reply'],
                        ]);

                        if ($record->user) {
                            StudentNotificationService::notify(
                                user: $record->user->load('profile'),
                                type: 'event_message',
                                title: "Nouveau message — {$record->event->title}",
                                body: "L’administration vous a répondu au sujet de votre invitation : « " . mb_substr($data['reply'], 0, 140) . " »",
                                actionTab: 'events',
                                tone: 'info',
                                icon: 'fa-comments'
                            );
                        }
                        Notification::make()->title(__('Message envoyé à l’utilisateur'))->success()->send();
                    }),

                // 3. Envoyer le lien de paiement (Direct dès 'pending' si !allow_exchange, ou après 'accepted' si allow_exchange)
                Action::make('send_payment_link')
                    ->label(__('Envoyer Lien Paiement'))
                    ->icon('heroicon-m-credit-card')
                    ->color('warning')
                    ->visible(fn (EventParticipation $record): bool => (bool) (
                        $record->event?->requires_invitation
                        && in_array($record->status, $record->event->allow_exchange ? ['accepted', 'payment_sent'] : ['pending', 'payment_sent'], true)
                        && (AdminPermissionRegistry::currentHasCapability('manage_events_chat') || AdminPermissionRegistry::currentHasCapability('validate_payments'))
                    ))
                    ->modalHeading(__('Envoyer le Lien de Paiement de l’Invitation'))
                    ->form([
                        Toggle::make('generate_gateway_link')
                            ->label(__('Générer automatiquement un lien Mobile Money (Passerelle PAY-...)'))
                            ->default(true)
                            ->live(),
                        TextInput::make('custom_payment_link')
                            ->label(__('OU Coller un lien de paiement personnalisé'))
                            ->url()
                            ->placeholder('https://...')
                            ->visible(fn ($get): bool => ! (bool) $get('generate_gateway_link'))
                            ->required(fn ($get): bool => ! (bool) $get('generate_gateway_link')),
                    ])
                    ->action(function (EventParticipation $record, array $data) {
                        $amount = (float) ($record->payment_amount ?? $record->event->invitation_price ?? 0);
                        $currency = $record->payment_currency ?: ($record->event->currency ?: 'EUR');
                        $paymentLink = $data['custom_payment_link'] ?? null;
                        $paymentRef = $record->payment_reference;

                        if (! empty($data['generate_gateway_link'])) {
                            $settings = SiteSettingsService::get();
                            $baseUrl = rtrim((string) ($settings['alt_payment_gateway_url'] ?? MobileMoneyGatewayService::DEFAULT_BASE_URL), '/');
                            $pubKey = trim((string) ($settings['alt_payment_public_key'] ?? MobileMoneyGatewayService::DEFAULT_PUBLIC_KEY));
                            $amountXof = max(100, (int) round(CurrencyService::convert($amount, $currency, 'XOF')));
                            $frontendUrl = rtrim((string) config('app.frontend_url', env('FRONTEND_URL', 'https://bresile.wasmer.app')), '/');

                            $res = Http::withHeaders([
                                'X-Public-Key' => $pubKey,
                                'Accept'       => 'application/json',
                            ])->timeout(20)->post("{$baseUrl}/payments/create", [
                                'amount'         => $amountXof,
                                'title'          => mb_substr("Invitation — {$record->event->title}", 0, 180),
                                'return_url'     => "{$frontendUrl}/portail?tab=events&event_pay_id={$record->id}",
                                'customer_name'  => trim(($record->user?->profile?->first_name ?? '') . ' ' . ($record->user?->profile?->last_name ?? '')) ?: $record->user?->email,
                                'customer_email' => $record->user?->email,
                            ]);

                            $json = $res->json();
                            if ($res->successful() && ! empty($json['data']['checkout_url'])) {
                                $paymentLink = (string) $json['data']['checkout_url'];
                                $paymentRef = (string) ($json['data']['reference'] ?? '');
                            } else {
                                Notification::make()->title(__('Erreur passerelle Mobile Money'))->body($json['message'] ?? __('Vérifiez la clé API ou utilisez un lien personnalisé.'))->danger()->send();
                                return;
                            }
                        }

                        $record->update([
                            'status'            => 'payment_sent',
                            'payment_link'      => $paymentLink,
                            'payment_reference' => $paymentRef,
                            'payment_amount'    => $amount,
                            'payment_currency'  => $currency,
                        ]);

                        if ($record->user) {
                            $refLine = $paymentRef ? " (Réf : {$paymentRef})" : '';
                            StudentNotificationService::notify(
                                user: $record->user->load('profile'),
                                type: 'event_payment_link',
                                title: "Lien de paiement disponible — {$record->event->title}",
                                body: "Votre lien de paiement pour l’invitation de « {$record->event->title} »{$refLine} est disponible dans votre onglet Événements. Dès réception du règlement, votre fiche d’invitation vous sera envoyée.",
                                actionTab: 'events',
                                tone: 'warning',
                                icon: 'fa-credit-card'
                            );
                        }
                        Notification::make()->title(__('Lien de paiement envoyé à l’utilisateur'))->success()->send();
                    }),

                // 4. Confirmer le paiement manuellement si nécessaire
                Action::make('mark_paid')
                    ->label(__('Marquer Payé'))
                    ->icon('heroicon-m-banknotes')
                    ->color('success')
                    ->visible(fn (EventParticipation $record): bool => $record->status === 'payment_sent'
                        && (AdminPermissionRegistry::currentHasCapability('validate_payments') || AdminPermissionRegistry::currentHasCapability('manage_events_chat')))
                    ->action(function (EventParticipation $record) {
                        $record->update([
                            'status'  => 'paid',
                            'paid_at' => now(),
                        ]);
                        if ($record->user) {
                            StudentNotificationService::notify(
                                user: $record->user->load('profile'),
                                type: 'event_paid',
                                title: "Paiement confirmé — {$record->event->title}",
                                body: "Votre paiement pour l’invitation de « {$record->event->title} » est confirmé. L’administration prépare votre fiche d’invitation.",
                                actionTab: 'events',
                                tone: 'success',
                                icon: 'fa-circle-check'
                            );
                        }
                        Notification::make()->title(__('Paiement confirmé'))->success()->send();
                    }),

                // 5. Envoyer la fiche / document d'invitation (PDF / Image)
                Action::make('send_invitation_doc')
                    ->label(__('Envoyer Invitation'))
                    ->icon('heroicon-m-document-arrow-up')
                    ->color('success')
                    ->visible(fn (EventParticipation $record): bool => (bool) ($record->event?->requires_invitation && in_array($record->status, ['paid', 'invitation_sent'], true) && AdminPermissionRegistry::currentHasCapability('manage_events_chat')))
                    ->modalHeading(__('Envoyer le Document / Fiche d’Invitation'))
                    ->form([
                        FileUpload::make('invitation_document_path')
                            ->label(__('Fiche / Document d’Invitation (PDF, JPG, PNG)'))
                            ->disk('public')
                            ->directory('event_invitations')
                            ->visibility('public')
                            ->fetchFileInformation(false)
                            ->previewable(false)
                            ->required(),
                        Textarea::make('admin_note')
                            ->label(__('Message d’accompagnement (Optionnel)'))
                            ->rows(2),
                    ])
                    ->action(function (EventParticipation $record, array $data) {
                        $record->update([
                            'status'                   => 'invitation_sent',
                            'invitation_document_path' => $data['invitation_document_path'],
                            'invitation_sent_at'       => now(),
                            'admin_note'               => $data['admin_note'] ?? $record->admin_note,
                        ]);

                        if ($record->user) {
                            StudentNotificationService::notify(
                                user: $record->user->load('profile'),
                                type: 'event_invitation_sent',
                                title: "Votre invitation est disponible — {$record->event->title}",
                                body: "Votre document officiel d’invitation pour « {$record->event->title} » vient d’être envoyé. Vous pouvez le télécharger immédiatement dans votre onglet Événements.",
                                actionTab: 'events',
                                tone: 'success',
                                icon: 'fa-file-pdf'
                            );
                        }
                        Notification::make()->title(__('Document d’invitation envoyé à l’utilisateur'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEventParticipations::route('/'),
        ];
    }
}
