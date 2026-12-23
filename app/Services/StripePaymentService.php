<?php

namespace App\Services;

use App\DTOs\RecordPaymentDTO;
use App\Models\Enrollment;
use App\Models\EnrollmentInstallment;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;
use Stripe\Webhook;

class StripePaymentService
{
    public function __construct(
        protected PaymentService $paymentService
    ) {}

    /**
     * Create a Stripe Checkout Session for an enrollment or installment.
     */
    public function createCheckoutSession(
        User $user,
        Enrollment $enrollment,
        float $amount,
        string $currency = 'EUR',
        ?int $installmentId = null,
        string $description = 'Paiement scolarité',
        string $purpose = 'level_fee',
        float $serviceFeeAmount = 0.0
    ): array {
        $stripeSecret = config('services.stripe.secret');

        // Normalisation de la devise pour Stripe (minuscules, ex: eur, xof)
        $stripeCurrency = strtolower($currency);
        // Stripe attend les montants en centimes pour l'EUR (170 EUR = 17000)
        // Pour les devises zéro-décimale comme XOF, pas de multiplication par 100
        $isZeroDecimal = in_array($stripeCurrency, ['xof', 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xpf']);
        $toStripeUnit = fn (float $v): int => $isZeroDecimal ? (int) round($v) : (int) round($v * 100);

        $isCombined = $serviceFeeAmount > 0 && $amount > $serviceFeeAmount;
        $tuitionAmount = $isCombined ? round($amount - $serviceFeeAmount, 2) : $amount;

        $origin = request()?->headers->get('origin');
        $defaultFrontend = app()->environment('production') ? 'https://bresile.wasmer.app' : 'http://127.0.0.1:5173';
        $frontendUrl = rtrim($origin ?: env('FRONTEND_URL', $defaultFrontend), '/');
        $successUrl = "{$frontendUrl}/portail?payment=success&session_id={CHECKOUT_SESSION_ID}";
        $cancelUrl = "{$frontendUrl}/portail?payment=cancelled";

        if ($stripeSecret) {
            Stripe::setApiKey($stripeSecret);
            $siteName = SiteSettingsService::get()['site_name'] ?: 'École';

            $candidateDesc = "Candidat : {$user->email} • Réf : BE-2026-" . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
            $lineItems = $isCombined
                ? [
                    [
                        'price_data' => [
                            'currency'     => $stripeCurrency,
                            'unit_amount'  => $toStripeUnit($serviceFeeAmount),
                            'product_data' => [
                                'name'        => "{$siteName} — Frais de service et d’inscription",
                                'description' => $candidateDesc,
                            ],
                        ],
                        'quantity'   => 1,
                    ],
                    [
                        'price_data' => [
                            'currency'     => $stripeCurrency,
                            'unit_amount'  => $toStripeUnit($tuitionAmount),
                            'product_data' => [
                                'name'        => "{$siteName} — {$description}",
                                'description' => $candidateDesc,
                            ],
                        ],
                        'quantity'   => 1,
                    ],
                ]
                : [
                    [
                        'price_data' => [
                            'currency'     => $stripeCurrency,
                            'unit_amount'  => $toStripeUnit($amount),
                            'product_data' => [
                                'name'        => "{$siteName} — {$description}",
                                'description' => $candidateDesc,
                            ],
                        ],
                        'quantity'   => 1,
                    ],
                ];

            $session = StripeSession::create([
                'customer_email'       => $user->email,
                'line_items'           => $lineItems,
                'mode'                 => 'payment',
                'success_url'          => $successUrl,
                'cancel_url'           => $cancelUrl,
                'metadata'             => [
                    'user_id'            => (string) $user->id,
                    'enrollment_id'      => (string) $enrollment->id,
                    'installment_id'     => $installmentId ? (string) $installmentId : '',
                    'amount'             => (string) $amount,
                    'service_fee_amount' => $isCombined ? (string) $serviceFeeAmount : '0',
                    'currency'           => $currency,
                    'purpose'            => $isCombined ? 'combined_initial' : $purpose,
                ],
            ]);

            return [
                'mode'         => 'live',
                'checkout_url' => $session->url,
                'session_id'   => $session->id,
            ];
        }

        // Mode simulation / bac à sable si les clés Stripe ne sont pas encore renseignées dans le .env
        return [
            'mode'         => 'simulation',
            'checkout_url' => "{$frontendUrl}/portail?payment=simulation&amount={$amount}&currency={$currency}&installment_id={$installmentId}",
            'session_id'   => 'sim_' . bin2hex(random_bytes(8)),
            'message'      => 'Session de paiement prête.',
        ];
    }

    /**
     * Confirms payment from a completed checkout session.
     */
    public function handleSessionSuccess(string $sessionId): array
    {
        $stripeSecret = config('services.stripe.secret');

        if ($stripeSecret && !str_starts_with($sessionId, 'sim_')) {
            Stripe::setApiKey($stripeSecret);
            $session = StripeSession::retrieve($sessionId);

            if ($session->payment_status === 'paid') {
                $meta = $session->metadata;
                $userId = (int) ($meta->user_id ?? 0);
                $enrollmentId = (int) ($meta->enrollment_id ?? 0);
                $installmentId = !empty($meta->installment_id) ? (int) $meta->installment_id : null;
                $amount = (float) ($meta->amount ?? 0);
                $serviceFeeAmount = (float) ($meta->service_fee_amount ?? 0);
                $currency = $meta->currency ?? 'EUR';
                $purpose = $meta->purpose ?? 'level_fee';
                $gatewayRef = $session->payment_intent ?? $session->id;

                // Cas d'un paiement combiné (Frais de service + Scolarité en 1 seul règlement -> 2 factures/reçus distincts)
                if ($serviceFeeAmount > 0 && $amount > $serviceFeeAmount) {
                    $svcRef = $gatewayRef . '-SVC';
                    $tuiRef = $gatewayRef . '-TUI';
                    $tuitionAmount = round($amount - $serviceFeeAmount, 2);

                    $existingSvc = \App\Models\Payment::where('gateway_reference', $svcRef)->first();
                    $existingTui = \App\Models\Payment::where('gateway_reference', $tuiRef)->first();

                    if (! $existingSvc) {
                        $existingSvc = $this->paymentService->recordPayment(new RecordPaymentDTO(
                            userId: $userId,
                            enrollmentId: $enrollmentId,
                            installmentId: null,
                            amount: $serviceFeeAmount,
                            currency: $currency,
                            paymentMethod: 'card',
                            gatewayReference: $svcRef,
                            notes: "Facture Frais de service et d'inscription (règlement groupé {$session->id})",
                            purpose: 'service_fee'
                        ));
                    }

                    if (! $existingTui) {
                        $existingTui = $this->paymentService->recordPayment(new RecordPaymentDTO(
                            userId: $userId,
                            enrollmentId: $enrollmentId,
                            installmentId: $installmentId,
                            amount: $tuitionAmount,
                            currency: $currency,
                            paymentMethod: 'card',
                            gatewayReference: $tuiRef,
                            notes: "Facture Frais de scolarité (règlement groupé {$session->id})",
                            purpose: 'level_fee'
                        ));
                    }

                    return [
                        'success'  => true,
                        'payment'  => $existingTui,
                        'payments' => [$existingSvc, $existingTui],
                        'message'  => 'Paiement confirmé avec succès. Vos 2 factures (Frais de service et Scolarité) sont disponibles.',
                    ];
                }

                // Idempotence : éviter d'enregistrer deux fois le même paiement si l'utilisateur rafraîchit la page
                $existing = \App\Models\Payment::where('gateway_reference', $gatewayRef)->first();
                if ($existing) {
                    return [
                        'success' => true,
                        'payment' => $existing,
                        'message' => 'Paiement par carte confirmé avec succès.',
                    ];
                }

                $payment = $this->paymentService->recordPayment(new RecordPaymentDTO(
                    userId: $userId,
                    enrollmentId: $enrollmentId,
                    installmentId: $installmentId,
                    amount: $amount,
                    currency: $currency,
                    paymentMethod: 'card',
                    gatewayReference: $gatewayRef,
                    notes: "Paiement par carte bancaire validé en ligne (Session {$session->id})",
                    purpose: $purpose
                ));

                return [
                    'success' => true,
                    'payment' => $payment,
                    'message' => 'Paiement par carte confirmé avec succès.',
                ];
            }

            return [
                'success' => false,
                'message' => 'La session de paiement n\'a pas encore le statut payé.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Paiement par carte enregistré.',
        ];
    }
}
