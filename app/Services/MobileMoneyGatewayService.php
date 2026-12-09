<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\EnrollmentInstallment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MobileMoneyGatewayService
{
    public const DEFAULT_BASE_URL = 'https://passerellepaiement.wasmer.app/api/v1';
    public const DEFAULT_PUBLIC_KEY = 'PAY_PK_A3D8BA20D5EC4423A9DE8C8D03D1983D';

    protected function getBaseUrl(): string
    {
        $settings = SiteSettingsService::get();
        $url = trim((string) ($settings['alt_payment_gateway_url'] ?? env('MOBILE_MONEY_GATEWAY_URL', self::DEFAULT_BASE_URL)));
        return rtrim($url ?: self::DEFAULT_BASE_URL, '/');
    }

    protected function getPublicKey(): string
    {
        $settings = SiteSettingsService::get();
        $key = trim((string) ($settings['alt_payment_public_key'] ?? env('MOBILE_MONEY_PUBLIC_KEY', self::DEFAULT_PUBLIC_KEY)));
        return $key ?: self::DEFAULT_PUBLIC_KEY;
    }

    /**
     * Crée une session Hosted Checkout sur la passerelle Mobile Money (XOF / FCFA).
     */
    public function createSession(
        User $user,
        Enrollment $enrollment,
        float $amount,
        string $currency,
        string $title,
        string $purpose = 'level_fee',
        ?string $frontendOrigin = null,
        float $serviceFeeAmount = 0.0
    ): array {
        // Conversion en entier FCFA (XOF), minimum 100 FCFA requis par la passerelle
        $convertedXof = CurrencyService::convert($amount, strtoupper($currency ?: 'EUR'), 'XOF');
        $amountFcfa = max(100, (int) round($convertedXof));
        $serviceFeeFcfa = $serviceFeeAmount > 0
            ? (int) round(CurrencyService::convert($serviceFeeAmount, strtoupper($currency ?: 'EUR'), 'XOF'))
            : 0;
        $isCombined = $serviceFeeFcfa > 0 && $amountFcfa > $serviceFeeFcfa;

        $origin = rtrim((string) ($frontendOrigin ?: config('app.frontend_url', 'https://bresile.wasmer.app')), '/');
        $returnUrl = $origin . '/portail?tab=payments&mm_return=1';
        $webhookUrl = rtrim((string) config('app.url', 'https://bresileapi.wasmer.app'), '/') . '/api/v1/payments/mobile-money/webhook';

        $customerName = trim(($user->profile?->first_name ?? '') . ' ' . ($user->profile?->last_name ?? '')) ?: $user->email;
        $customerPhone = $user->profile?->phone ? preg_replace('/\s+/', '', (string) $user->profile->phone) : null;

        $payload = array_filter([
            'amount'         => $amountFcfa,
            'title'          => mb_substr($title, 0, 180),
            'return_url'     => $returnUrl,
            'webhook_url'    => $webhookUrl,
            'customer_name'  => $customerName,
            'customer_email' => $user->email,
            'customer_phone' => $customerPhone,
        ], fn ($v) => $v !== null && $v !== '');

        $response = Http::withHeaders([
            'X-Public-Key' => $this->getPublicKey(),
            'Accept'       => 'application/json',
        ])
            ->timeout(20)
            ->post($this->getBaseUrl() . '/payments/create', $payload);

        $json = $response->json();

        if (! $response->successful() || empty($json['data']['reference']) || empty($json['data']['checkout_url'])) {
            Log::error('Erreur création session passerelle Mobile Money', [
                'status'   => $response->status(),
                'response' => $json ?: $response->body(),
            ]);

            throw new \RuntimeException(
                $json['message'] ?? 'Impossible de créer la session de paiement Mobile Money pour le moment.'
            );
        }

        $data = $json['data'];
        $reference = (string) $data['reference'];
        $checkoutUrl = (string) $data['checkout_url'];

        $payment = Payment::create([
            'student_id'        => $user->id,
            'enrollment_id'     => $enrollment->id,
            'purpose'           => in_array($purpose, ['service_fee', 'level_fee', 'final_settlement'], true) ? $purpose : 'level_fee',
            'method'            => 'mobile_money',
            'amount'            => $amountFcfa,
            'currency'          => 'XOF',
            'status'            => 'initiated',
            'gateway_name'      => 'passerelle_mobile_money',
            'gateway_reference' => $reference,
            'failure_reason'    => $isCombined ? "COMBINED_SVC_XOF:{$serviceFeeFcfa}" : null,
        ]);

        return [
            'payment_id'   => $payment->id,
            'reference'    => $reference,
            'checkout_url' => $checkoutUrl,
            'amount_xof'   => $amountFcfa,
            'currency'     => 'XOF',
            'status'       => $data['status'] ?? 'pending',
            'title'        => $data['title'] ?? $title,
        ];
    }

    /**
     * Interroge GET /api/v1/payments/{reference}/status et synchronise le paiement localement.
     */
    public function verifyReference(string $reference): array
    {
        $reference = trim($reference);

        $response = Http::withHeaders([
            'X-Public-Key' => $this->getPublicKey(),
            'Accept'       => 'application/json',
        ])
            ->timeout(20)
            ->get($this->getBaseUrl() . '/payments/' . urlencode($reference) . '/status');

        $json = $response->json();

        if (! $response->successful() || empty($json['data'])) {
            return [
                'found'            => false,
                'reference'        => $reference,
                'gateway_status'   => 'unknown',
                'rejection_reason' => null,
                'message'          => $json['message'] ?? 'Impossible de vérifier le statut pour cette référence.',
            ];
        }

        return $this->syncGatewayStatus($reference, $json['data']);
    }

    /**
     * Traite les notifications Webhook (payment.success, payment.rejected, etc.) de façon idempotente.
     */
    public function handleWebhook(array $payload): array
    {
        $reference = (string) ($payload['reference'] ?? ($payload['data']['reference'] ?? ''));
        if ($reference === '') {
            return ['synced' => false, 'message' => 'Référence absente du webhook.'];
        }

        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : $payload;

        if (empty($data['status']) && ! empty($payload['event'])) {
            $data['status'] = match ($payload['event']) {
                'payment.success'  => 'paid',
                'payment.rejected' => 'rejected',
                default            => 'pending',
            };
        }

        return $this->syncGatewayStatus($reference, $data);
    }

    /**
     * Synchronise l'état d'un paiement local avec le statut renvoyé par la passerelle.
     * Supporte la réévaluation rejected -> paid et reste strictement idempotent si déjà confirmed.
     */
    public function syncGatewayStatus(string $reference, array $gatewayData): array
    {
        $gatewayStatus = strtolower((string) ($gatewayData['status'] ?? 'pending'));
        $rejectionReason = $gatewayData['rejection_reason'] ?? null;
        $paymentMethod = $gatewayData['payment_method'] ?? null;
        $payerPhone = $gatewayData['payer_phone'] ?? null;
        $txnRef = $gatewayData['transaction_reference'] ?? $payerPhone;

        $payment = Payment::where('gateway_reference', $reference)->first();
        if (! $payment) {
            return [
                'found'            => false,
                'reference'        => $reference,
                'gateway_status'   => $gatewayStatus,
                'rejection_reason' => $rejectionReason,
                'checkout_url'     => 'https://passerellepaiement.wasmer.app/pay/' . urlencode($reference),
                'message'          => 'Transaction introuvable localement.',
            ];
        }

        if ($gatewayStatus === 'paid') {
            $alreadyConfirmed = $payment->status === 'confirmed';

            DB::transaction(function () use ($payment, $alreadyConfirmed, $paymentMethod, $txnRef, $gatewayData) {
                $confirmedAt = $payment->confirmed_at ?: (! empty($gatewayData['paid_at']) ? $gatewayData['paid_at'] : now());
                $gatewayName = $paymentMethod ? ('mobile_money_' . $paymentMethod) : ($payment->gateway_name ?: 'passerelle_mobile_money');

                // Vérifier si c'est un paiement combiné (Frais de service + Scolarité) -> scinder en 2 factures distinctes
                $combinedSvcXof = 0;
                if (! $alreadyConfirmed && is_string($payment->failure_reason) && str_starts_with($payment->failure_reason, 'COMBINED_SVC_XOF:')) {
                    $combinedSvcXof = (int) str_replace('COMBINED_SVC_XOF:', '', $payment->failure_reason);
                }

                if ($combinedSvcXof > 0 && (float) $payment->amount > $combinedSvcXof) {
                    $tuitionXof = round((float) $payment->amount - $combinedSvcXof, 2);

                    // 1) Facture Scolarité (sur la ligne existante)
                    $payment->update([
                        'purpose'                   => 'level_fee',
                        'amount'                    => $tuitionXof,
                        'status'                    => 'confirmed',
                        'confirmed_at'              => $confirmedAt,
                        'failure_reason'            => null,
                        'gateway_name'              => $gatewayName,
                        'student_payment_reference' => $txnRef ?: $payment->student_payment_reference,
                    ]);

                    // 2) Facture Frais de service (ligne séparée dédiée)
                    $svcRef = $payment->gateway_reference . '-SVC';
                    if (! Payment::where('gateway_reference', $svcRef)->exists()) {
                        Payment::create([
                            'student_id'                => $payment->student_id,
                            'enrollment_id'             => $payment->enrollment_id,
                            'purpose'                   => 'service_fee',
                            'method'                    => 'mobile_money',
                            'amount'                    => $combinedSvcXof,
                            'currency'                  => $payment->currency ?: 'XOF',
                            'status'                    => 'confirmed',
                            'confirmed_at'              => $confirmedAt,
                            'gateway_name'              => $gatewayName,
                            'gateway_reference'         => $svcRef,
                            'student_payment_reference' => $txnRef ?: $payment->student_payment_reference,
                        ]);
                    }
                } else {
                    $payment->update([
                        'status'                    => 'confirmed',
                        'confirmed_at'              => $confirmedAt,
                        'failure_reason'            => null,
                        'gateway_name'              => $gatewayName,
                        'student_payment_reference' => $txnRef ?: $payment->student_payment_reference,
                    ]);
                }

                if (! $alreadyConfirmed && $payment->enrollment_id) {
                    $enrollment = Enrollment::find($payment->enrollment_id);
                    if ($enrollment) {
                        // Marquer la prochaine tranche en attente comme payée si c'est un frais de scolarité
                        if ($payment->purpose !== 'service_fee') {
                            $installment = EnrollmentInstallment::where('enrollment_id', $enrollment->id)
                                ->where('status', 'pending')
                                ->orderBy('installment_no')
                                ->first();

                            if ($installment) {
                                $installment->update([
                                    'payment_id' => $payment->id,
                                    'status'     => 'paid',
                                    'paid_at'    => now(),
                                ]);
                            }
                        }

                        // Activer l'inscription si elle était en attente de paiement
                        if ($enrollment->status === 'pending_payment') {
                            $enrollment->update([
                                'status'        => 'active',
                                'status_reason' => 'Paiement Mobile Money confirmé (' . $payment->gateway_reference . ')',
                            ]);
                        }

                        // Confirmer définitivement la place réservée sur le cours
                        CourseReservationService::confirmSeatOnPayment($enrollment);

                        // Générer le code d'attestation sécurisée (QR Code) automatiquement
                        if (empty($enrollment->certificate_code)) {
                            $enrollment->update([
                                'certificate_code'      => 'BE-CERT-' . now()->format('Y') . '-' . strtoupper(Str::random(8)),
                                'certificate_issued_at' => now(),
                            ]);
                        }
                    }
                }
            });

            if (! $alreadyConfirmed) {
                try {
                    $student = User::with('profile')->find($payment->student_id);
                    if ($student) {
                        StudentNotificationService::notify(
                            user: $student,
                            type: 'payment_confirmed',
                            title: "Paiement {$reference} validé !",
                            body: "Votre paiement Mobile Money ({$reference}) de {$payment->amount} {$payment->currency} a été validé. Votre place est confirmée, votre attestation officielle (QR Code) est disponible et vos supports de cours sont débloqués.",
                            actionTab: 'payments',
                            tone: 'success',
                            icon: 'fa-circle-check'
                        );
                    }
                } catch (\Throwable) {
                }
            }

            return [
                'found'            => true,
                'reference'        => $reference,
                'gateway_status'   => 'paid',
                'local_status'     => 'confirmed',
                'payment_method'   => $paymentMethod,
                'rejection_reason' => null,
                'checkout_url'     => 'https://passerellepaiement.wasmer.app/pay/' . urlencode($reference),
                'message'          => 'Paiement validé avec succès ! Votre dossier a été mis à jour.',
            ];
        }

        if ($gatewayStatus === 'under_review') {
            if ($payment->status !== 'confirmed') {
                $payment->update([
                    'status'                    => 'awaiting_confirmation',
                    'failure_reason'            => null,
                    'gateway_name'              => $paymentMethod ? ('mobile_money_' . $paymentMethod) : ($payment->gateway_name ?: 'passerelle_mobile_money'),
                    'student_payment_reference' => $txnRef ?: $payment->student_payment_reference,
                ]);
            }

            return [
                'found'            => true,
                'reference'        => $reference,
                'gateway_status'   => 'under_review',
                'local_status'     => $payment->status,
                'payment_method'   => $paymentMethod,
                'rejection_reason' => null,
                'checkout_url'     => 'https://passerellepaiement.wasmer.app/pay/' . urlencode($reference),
                'message'          => 'Votre preuve de paiement est en cours de vérification par l’opérateur.',
            ];
        }

        if ($gatewayStatus === 'rejected') {
            $wasAlreadyFailed = $payment->status === 'failed';
            if ($payment->status !== 'confirmed') {
                $payment->update([
                    'status'         => 'failed',
                    'failure_reason' => $rejectionReason ? mb_substr((string) $rejectionReason, 0, 250) : 'Paiement refusé par la passerelle.',
                    'gateway_name'   => $paymentMethod ? ('mobile_money_' . $paymentMethod) : ($payment->gateway_name ?: 'passerelle_mobile_money'),
                ]);

                if (! $wasAlreadyFailed) {
                    try {
                        $student = User::with('profile')->find($payment->student_id);
                        if ($student) {
                            $reasonText = $rejectionReason ? " Motif : {$rejectionReason}." : '';
                            StudentNotificationService::notify(
                                user: $student,
                                type: 'payment_rejected',
                                title: "Paiement {$reference} non validé",
                                body: "Votre paiement Mobile Money ({$reference}) n’a pas été validé.{$reasonText} Vous pouvez consulter le motif et relancer le paiement depuis votre onglet Paiements.",
                                actionTab: 'payments',
                                tone: 'danger',
                                icon: 'fa-circle-xmark'
                            );
                        }
                    } catch (\Throwable) {
                    }
                }
            }

            return [
                'found'            => true,
                'reference'        => $reference,
                'gateway_status'   => 'rejected',
                'local_status'     => $payment->status,
                'payment_method'   => $paymentMethod,
                'rejection_reason' => $rejectionReason,
                'checkout_url'     => 'https://passerellepaiement.wasmer.app/pay/' . urlencode($reference),
                'message'          => $rejectionReason ?: 'Paiement non validé. Veuillez consulter le motif et relancer.',
            ];
        }

        return [
            'found'            => true,
            'reference'        => $reference,
            'gateway_status'   => $gatewayStatus,
            'local_status'     => $payment->status,
            'payment_method'   => $paymentMethod,
            'rejection_reason' => null,
            'checkout_url'     => 'https://passerellepaiement.wasmer.app/pay/' . urlencode($reference),
            'message'          => 'Paiement en attente de finalisation sur la passerelle.',
        ];
    }
}
