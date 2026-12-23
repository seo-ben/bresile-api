<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResponse;
use App\Models\Event;
use App\Models\EventMessage;
use App\Models\EventParticipation;
use App\Services\AutoTranslationService;
use App\Services\CurrencyService;
use App\Services\MobileMoneyGatewayService;
use App\Services\SiteSettingsService;
use App\Services\StudentNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class EventController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AutoTranslationService $translator
    ) {}

    protected function formatEvent(Event $event, string $lang, string $activeCurrency, ?EventParticipation $participation = null): array
    {
        $srcCurr = $event->currency ?: 'EUR';
        $price = ($event->requires_invitation && $event->invitation_price !== null)
            ? round((float) CurrencyService::convert((float) $event->invitation_price, $srcCurr, $activeCurrency), 2)
            : null;

        $canChat = $participation
            && $event->requires_invitation
            && $event->allow_exchange
            && in_array($participation->status, ['accepted', 'payment_sent', 'paid', 'invitation_sent'], true);

        $canPayByCard = $participation
            && $event->requires_invitation
            && $price !== null
            && $price > 0
            && empty($participation->payment_link)
            && (
                in_array($participation->status, ['accepted', 'payment_sent'], true)
                || ($participation->status === 'pending' && ! $event->allow_exchange)
            );

        return [
            'id'                  => $event->id,
            'title'               => $lang !== 'fr' ? $this->translator->translate($event->title, $lang) : $event->title,
            'description'         => ($event->description && $lang !== 'fr') ? $this->translator->translate($event->description, $lang) : ($event->description ?? ''),
            'event_type'          => $event->event_type,
            'starts_at'           => $event->starts_at?->format('d/m/Y H:i'),
            'starts_at_iso'       => $event->starts_at?->toIso8601String(),
            'location'            => $event->location,
            'meeting_url'         => ($event->event_type === 'online' && (! $event->requires_invitation || ($participation && in_array($participation->status, ['paid', 'invitation_sent', 'confirmed'], true))))
                ? $event->meeting_url
                : null,
            'cover_image_url'     => $event->cover_image_path ? asset('storage/' . ltrim($event->cover_image_path, '/')) : null,
            'requires_invitation' => (bool) $event->requires_invitation,
            'invitation_price'    => $price,
            'currency'            => $activeCurrency,
            'allow_exchange'      => (bool) ($event->requires_invitation && $event->allow_exchange),
            'participation'       => $participation ? [
                'id'                      => $participation->id,
                'status'                  => $participation->status,
                'user_note'               => $participation->user_note,
                'payment_link'            => $participation->payment_link,
                'payment_reference'       => $participation->payment_reference,
                'can_pay_by_card'         => $canPayByCard,
                'paid_at'                 => $participation->paid_at?->format('d/m/Y H:i'),
                'invitation_document_url' => $participation->invitation_document_path
                    ? asset('storage/' . ltrim($participation->invitation_document_path, '/'))
                    : null,
                'invitation_sent_at'      => $participation->invitation_sent_at?->format('d/m/Y H:i'),
                'admin_note'              => $participation->admin_note,
                'can_chat'                => $canChat,
                'messages'                => $canChat
                    ? $participation->messages->map(fn (EventMessage $m) => [
                        'id'          => $m->id,
                        'sender_role' => $m->sender_role,
                        'message'     => $m->message,
                        'created_at'  => $m->created_at?->format('d/m/Y H:i'),
                    ])->values()
                    : [],
            ] : null,
        ];
    }

    /**
     * Liste publique des événements publiés.
     */
    public function index(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);
        $activeCurrency = CurrencyService::getActiveCurrency();

        if (Event::count() === 0) {
            (new \Database\Seeders\EventSeeder())->run();
        }

        $events = Event::where('is_published', true)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Event $e) => $this->formatEvent($e, $lang, $activeCurrency));

        return $this->successResponse(
            data: $events->values(),
            message: 'Événements récupérés avec succès.'
        );
    }

    /**
     * Liste des événements enrichie avec les participations & échanges de l'étudiant connecté.
     */
    public function myEvents(Request $request): JsonResponse
    {
        $user = $request->user();
        $lang = $this->translator->resolveLocale($request);
        $activeCurrency = CurrencyService::getActiveCurrency();

        if (Event::count() === 0) {
            (new \Database\Seeders\EventSeeder())->run();
        }

        $participations = EventParticipation::with('messages')
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('event_id');

        $events = Event::where('is_published', true)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Event $e) => $this->formatEvent($e, $lang, $activeCurrency, $participations->get($e->id)));

        return $this->successResponse(
            data: $events->values(),
            message: 'Vos événements ont été récupérés avec succès.'
        );
    }

    /**
     * Envoie une demande de participation à un événement.
     */
    public function participate(int $id, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user()->load('profile');
        $event = Event::where('is_published', true)->findOrFail($id);

        $existing = EventParticipation::where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            return $this->errorResponse('Vous avez déjà envoyé une demande pour cet événement.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $initialStatus = $event->requires_invitation ? 'pending' : 'confirmed';

        $participation = EventParticipation::create([
            'event_id'         => $event->id,
            'user_id'          => $user->id,
            'status'           => $initialStatus,
            'user_note'        => $validated['note'] ?? null,
            'payment_amount'   => $event->requires_invitation ? $event->invitation_price : null,
            'payment_currency' => $event->currency ?: 'EUR',
        ]);

        try {
            if (! $event->requires_invitation) {
                StudentNotificationService::notify(
                    user: $user,
                    type: 'event_confirmed',
                    title: "Participation confirmée — {$event->title}",
                    body: "Votre inscription à l’événement « {$event->title} » est confirmée (aucune invitation requise).",
                    actionTab: 'events',
                    tone: 'success',
                    icon: 'fa-calendar-check'
                );
            } else {
                $body = $event->allow_exchange
                    ? "Votre demande pour « {$event->title} » a été transmise. Dès acceptation par l’administration, vous pourrez échanger directement sur les modalités de l’invitation avant le règlement."
                    : "Votre demande pour « {$event->title} » a été transmise. L’administration va vous envoyer directement votre lien de paiement pour obtenir la fiche d’invitation.";

                StudentNotificationService::notify(
                    user: $user,
                    type: 'event_requested',
                    title: "Demande envoyée — {$event->title}",
                    body: $body,
                    actionTab: 'events',
                    tone: 'info',
                    icon: 'fa-ticket'
                );
            }
        } catch (\Throwable) {
        }

        $lang = $this->translator->resolveLocale($request);
        $activeCurrency = CurrencyService::getActiveCurrency();

        return $this->successResponse(
            data: $this->formatEvent($event, $lang, $activeCurrency, $participation->load('messages')),
            message: ! $event->requires_invitation
                ? 'Votre participation à l’événement est confirmée !'
                : 'Votre demande de participation a été envoyée à l’administration.',
            code: Response::HTTP_CREATED
        );
    }

    /**
     * Envoie un message dans le fil d'échange (strictement réservé aux événements avec option Échange activée et demande acceptée).
     */
    public function sendMessage(int $participationId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $participation = EventParticipation::with('event')
            ->where('id', $participationId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if (! $participation->event?->requires_invitation || ! $participation->event?->allow_exchange) {
            return $this->errorResponse(
                'La discussion n’est pas activée sur cet événement (paiement direct uniquement).',
                Response::HTTP_FORBIDDEN
            );
        }

        if (! in_array($participation->status, ['accepted', 'payment_sent', 'paid', 'invitation_sent'], true)) {
            return $this->errorResponse(
                'Votre demande doit d’abord être acceptée par l’administration avant de pouvoir échanger.',
                Response::HTTP_FORBIDDEN
            );
        }

        $msg = EventMessage::create([
            'event_participation_id' => $participation->id,
            'sender_id'              => $user->id,
            'sender_role'            => 'student',
            'message'                => trim($validated['message']),
        ]);

        return $this->successResponse(
            data: [
                'id'          => $msg->id,
                'sender_role' => $msg->sender_role,
                'message'     => $msg->message,
                'created_at'  => $msg->created_at?->format('d/m/Y H:i'),
            ],
            message: 'Message envoyé.',
            code: Response::HTTP_CREATED
        );
    }

    /**
     * Vérifie le statut d'un paiement d'invitation auprès de la passerelle Mobile Money.
     */
    public function verifyParticipationPayment(int $participationId, Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');
        $participation = EventParticipation::with('event')
            ->where('id', $participationId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if (in_array($participation->status, ['paid', 'invitation_sent'], true)) {
            return $this->successResponse(
                data: ['status' => $participation->status, 'gateway_status' => 'paid'],
                message: 'Paiement déjà confirmé.'
            );
        }

        if (empty($participation->payment_reference)) {
            return $this->successResponse(
                data: ['status' => $participation->status, 'gateway_status' => 'pending'],
                message: 'En attente de confirmation par l’administration.'
            );
        }

        $settings = SiteSettingsService::get();
        $baseUrl = rtrim((string) ($settings['alt_payment_gateway_url'] ?? MobileMoneyGatewayService::DEFAULT_BASE_URL), '/');
        $pubKey = trim((string) ($settings['alt_payment_public_key'] ?? MobileMoneyGatewayService::DEFAULT_PUBLIC_KEY));

        $res = Http::withHeaders([
            'X-Public-Key' => $pubKey,
            'Accept'       => 'application/json',
        ])->timeout(20)->get("{$baseUrl}/payments/" . urlencode($participation->payment_reference) . '/status');

        $json = $res->json();
        $gwStatus = strtolower((string) ($json['data']['status'] ?? 'pending'));

        if ($gwStatus === 'paid') {
            $participation->update([
                'status'  => 'paid',
                'paid_at' => now(),
            ]);

            try {
                StudentNotificationService::notify(
                    user: $user,
                    type: 'event_paid',
                    title: "Paiement confirmé — {$participation->event->title}",
                    body: "Votre paiement ({$participation->payment_reference}) est validé. L’administration va maintenant vous envoyer votre document d’invitation.",
                    actionTab: 'events',
                    tone: 'success',
                    icon: 'fa-circle-check'
                );
            } catch (\Throwable) {
            }
        }

        return $this->successResponse(
            data: [
                'status'           => $participation->status,
                'gateway_status'   => $gwStatus,
                'rejection_reason' => $json['data']['rejection_reason'] ?? null,
            ],
            message: $gwStatus === 'paid'
                ? 'Paiement confirmé ! Votre fiche d’invitation va être envoyée.'
                : 'Statut du paiement vérifié.'
        );
    }

    /**
     * Crée une session de paiement par carte bancaire (Stripe Checkout) pour l'invitation d'un événement
     * lorsque l'administrateur n'a pas fourni de lien de paiement externe.
     */
    public function createCardCheckout(int $participationId, Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');
        $participation = EventParticipation::with('event')
            ->where('id', $participationId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $event = $participation->event;
        if (! $event || ! $event->requires_invitation || ! $event->invitation_price || (float) $event->invitation_price <= 0) {
            return $this->errorResponse('Cet événement ne nécessite pas de paiement d’invitation.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (in_array($participation->status, ['paid', 'invitation_sent'], true)) {
            return $this->errorResponse('Cette invitation est déjà payée.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! empty($participation->payment_link)) {
            return $this->successResponse(
                data: ['checkout_url' => $participation->payment_link, 'mode' => 'admin_link'],
                message: 'Un lien de paiement a été envoyé par l’école.'
            );
        }

        $activeCurrency = CurrencyService::getActiveCurrency();
        $srcCurr = $event->currency ?: 'EUR';
        $amount = round((float) CurrencyService::convert((float) $event->invitation_price, $srcCurr, $activeCurrency), 2);

        $stripeCurrency = strtolower($activeCurrency);
        $isZeroDecimal = in_array($stripeCurrency, ['xof', 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xpf'], true);
        $unitAmount = $isZeroDecimal ? (int) round($amount) : (int) round($amount * 100);

        $origin = $request->headers->get('origin');
        $defaultFrontend = app()->environment('production') ? 'https://bresile.wasmer.app' : 'http://127.0.0.1:5173';
        $frontendUrl = rtrim($origin ?: env('FRONTEND_URL', $defaultFrontend), '/');

        $successUrl = "{$frontendUrl}/portail?tab=events&event_payment=success&participation_id={$participation->id}&session_id={CHECKOUT_SESSION_ID}";
        $cancelUrl = "{$frontendUrl}/portail?tab=events&event_payment=cancelled";

        $siteName = \App\Services\SiteSettingsService::get()['site_name'] ?: 'École';

        $stripeSecret = config('services.stripe.secret');
        if ($stripeSecret) {
            \Stripe\Stripe::setApiKey($stripeSecret);

            $session = \Stripe\Checkout\Session::create([
                'customer_email' => $user->email,
                'line_items'     => [[
                    'price_data' => [
                        'currency'     => $stripeCurrency,
                        'unit_amount'  => $unitAmount,
                        'product_data' => [
                            'name'        => "{$siteName} — Invitation : {$event->title}",
                            'description' => "Participant : {$user->email}",
                        ],
                    ],
                    'quantity'   => 1,
                ]],
                'mode'        => 'payment',
                'success_url' => $successUrl,
                'cancel_url'  => $cancelUrl,
                'metadata'    => [
                    'type'             => 'event_invitation',
                    'user_id'          => (string) $user->id,
                    'participation_id' => (string) $participation->id,
                    'event_id'         => (string) $event->id,
                ],
            ]);

            return $this->successResponse(
                data: [
                    'mode'         => 'live',
                    'checkout_url' => $session->url,
                    'session_id'   => $session->id,
                ],
                message: 'Session de paiement par carte prête.'
            );
        }

        // Mode simulation si les clés ne sont pas configurées en local
        $simId = 'sim_evt_' . bin2hex(random_bytes(6));
        return $this->successResponse(
            data: [
                'mode'         => 'simulation',
                'checkout_url' => "{$frontendUrl}/portail?tab=events&event_payment=success&participation_id={$participation->id}&session_id={$simId}",
                'session_id'   => $simId,
            ],
            message: 'Session de paiement prête.'
        );
    }

    /**
     * Vérifie le retour de paiement par carte bancaire pour une invitation d'événement.
     */
    public function verifyCardCheckout(int $participationId, Request $request): JsonResponse
    {
        $request->validate([
            'session_id' => ['required', 'string'],
        ]);

        $user = $request->user()->load('profile');
        $participation = EventParticipation::with('event')
            ->where('id', $participationId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $sessionId = (string) $request->input('session_id');
        $stripeSecret = config('services.stripe.secret');
        $isPaid = false;
        $ref = $sessionId;

        if ($stripeSecret && ! str_starts_with($sessionId, 'sim_')) {
            \Stripe\Stripe::setApiKey($stripeSecret);
            $session = \Stripe\Checkout\Session::retrieve($sessionId);
            if ($session->payment_status === 'paid') {
                $isPaid = true;
                $ref = (string) ($session->payment_intent ?: $session->id);
            }
        } else {
            $isPaid = true;
        }

        if ($isPaid && ! in_array($participation->status, ['paid', 'invitation_sent'], true)) {
            $participation->update([
                'status'            => 'paid',
                'paid_at'           => now(),
                'payment_reference' => $ref,
            ]);

            try {
                StudentNotificationService::notify(
                    user: $user,
                    type: 'event_paid',
                    title: "Paiement confirmé — {$participation->event?->title}",
                    body: "Votre paiement par carte bancaire pour l’invitation « {$participation->event?->title} » est confirmé. L’école va maintenant vous transmettre votre document d’invitation.",
                    actionTab: 'events',
                    tone: 'success',
                    icon: 'fa-circle-check'
                );
            } catch (\Throwable) {
            }
        }

        return $this->successResponse(
            data: [
                'paid'   => $isPaid,
                'status' => $participation->status,
            ],
            message: $isPaid
                ? 'Paiement confirmé ! Votre fiche d’invitation va être envoyée par l’école.'
                : 'Le paiement n’est pas encore confirmé.'
        );
    }
}
