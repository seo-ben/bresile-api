<?php

namespace App\Http\Resources;

use App\Models\LevelOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $translator = app(\App\Services\AutoTranslationService::class);
        $lang = $translator->resolveLocale($request);

        return [
            'id'               => $this->id,
            'email'            => $this->email,
            'role'             => $this->role,
            'status'           => $this->status,
            'preferred_locale' => $this->preferred_locale,
            'profile'          => [
                'first_name'   => $this->profile?->first_name,
                'last_name'    => $this->profile?->last_name,
                'birth_date'   => $this->profile?->birth_date,
                'phone'        => $this->profile?->phone,
                'country_code' => $this->profile?->country_code,
            ],
            'enrollments'      => $this->whenLoaded('enrollments', function () use ($translator, $lang) {
                return $this->enrollments->map(function ($enrollment) use ($translator, $lang) {
                    $offer = $enrollment->offer
                        ?? LevelOffer::with('paymentPlans')->where('level_id', $enrollment->level_id)->first()
                        ?? LevelOffer::with('paymentPlans')->first();

                    $selectedCourse = $enrollment->universityCourse
                        ?? ($enrollment->university_course_id
                            ? \App\Models\UniversityCourse::with('university')->find($enrollment->university_course_id)
                            : null);

                    $rhythm = ($enrollment->rhythm === 'evening') ? 'evening' : 'day';
                    $isEveningModulated = ! $selectedCourse
                        && $rhythm === 'evening'
                        && $offer
                        && (bool) $offer->evening_enabled
                        && (float) ($offer->evening_base_price ?? 0) > 0;

                    $rawDayPrice = $selectedCourse
                        ? (float) $selectedCourse->price
                        : (float) ($offer?->base_price ?? 500.00);
                    $rawEveningPrice = (! $selectedCourse && $offer && (bool) $offer->evening_enabled && (float) ($offer->evening_base_price ?? 0) > 0)
                        ? (float) $offer->evening_base_price
                        : null;

                    $basePrice = $isEveningModulated ? (float) $offer->evening_base_price : $rawDayPrice;
                    $rawServiceFee = (float) ($offer?->service_fee ?? 150.00);
                    $offerCurrency = $selectedCourse ? ($selectedCourse->currency ?: 'EUR') : ($offer?->currency ?? 'EUR');
                    $serviceCurrency = $offer?->currency ?? 'EUR';
                    $activeCurrency = \App\Services\CurrencyService::getActiveCurrency();
                    $currency = $activeCurrency ?: $offerCurrency;

                    // Vérifier si l'admin a défini des plans spécifiques sur l'offre
                    $cashPlan = (! $selectedCourse && ! $isEveningModulated) ? $offer?->paymentPlans?->firstWhere('installments_count', 1) : null;
                    $splitPlan = (! $selectedCourse && ! $isEveningModulated) ? $offer?->paymentPlans?->firstWhere('installments_count', '>', 1) : null;

                    $rawTotalPrice = $cashPlan && (float) $cashPlan->total_amount > 0
                        ? (float) $cashPlan->total_amount
                        : $basePrice;

                    $rawSplitTotal = $splitPlan && (float) $splitPlan->total_amount > 0
                        ? (float) $splitPlan->total_amount
                        : $basePrice;

                    $serviceFee = \App\Services\CurrencyService::convert($rawServiceFee, $serviceCurrency, $currency);
                    $totalPrice = \App\Services\CurrencyService::convert($rawTotalPrice, $offerCurrency, $currency);
                    $splitTotal = \App\Services\CurrencyService::convert($rawSplitTotal, $offerCurrency, $currency);
                    $dayPrice = \App\Services\CurrencyService::convert($rawDayPrice, $offerCurrency, $currency);
                    $eveningPrice = $rawEveningPrice !== null
                        ? \App\Services\CurrencyService::convert($rawEveningPrice, $offerCurrency, $currency)
                        : null;

                    // Paiements confirmés sur ce dossier (séparés : Frais de Service vs Frais de Scolarité)
                    $confirmedPayments = \App\Models\Payment::where('enrollment_id', $enrollment->id)
                        ->where('status', 'confirmed')
                        ->orderBy('confirmed_at')
                        ->get();

                    $serviceFeePaidAmount = 0.0;
                    $tuitionPaidAmount = 0.0;
                    $serviceFeePaidAt = null;
                    $lastTuitionPaidAt = null;

                    foreach ($confirmedPayments as $p) {
                        $conv = \App\Services\CurrencyService::convert(
                            (float) $p->amount,
                            $p->currency ?: 'EUR',
                            $currency
                        );
                        if ($p->purpose === 'service_fee') {
                            $serviceFeePaidAmount += $conv;
                            $serviceFeePaidAt = $p->confirmed_at?->format('d/m/Y');
                        } else {
                            $tuitionPaidAmount += $conv;
                            $lastTuitionPaidAt = $p->confirmed_at?->format('d/m/Y');
                        }
                    }

                    $serviceFeePaidAmount = round($serviceFeePaidAmount, 2);
                    $serviceFeePaid = $serviceFee <= 0 || $serviceFeePaidAmount >= ($serviceFee - 0.5);
                    $totalPaid = round($tuitionPaidAmount, 2);

                    // Si l'admin a créé des échéances personnalisées sur le dossier étudiant, on les utilise
                    if ($enrollment->installments && $enrollment->installments->count() > 0) {
                        $installments = $enrollment->installments->map(function ($inst) use ($currency) {
                            $instCurrency = $inst->currency ?? 'EUR';
                            $convertedAmount = \App\Services\CurrencyService::convert((float) $inst->amount, $instCurrency, $currency);
                            return [
                                'id'             => $inst->id,
                                'installment_no' => $inst->installment_no,
                                'due_date'       => $inst->due_date ? date('d/m/Y', strtotime($inst->due_date)) : null,
                                'amount'         => (float) $convertedAmount,
                                'currency'       => $currency,
                                'status'         => $inst->status,
                                'paid_at'        => $inst->paid_at ? date('d/m/Y', strtotime($inst->paid_at)) : null,
                            ];
                        })->values();
                        $splitTotal = round((float) $installments->sum('amount'), 2);
                    } else {
                        // Utiliser les 3 montants de tranches définis explicitement sur le cours choisi ou sur l'offre
                        $rawInst1 = $selectedCourse
                            ? ($selectedCourse->installment_1_amount ?? 0)
                            : ($isEveningModulated ? ($offer->evening_installment_1_amount ?? 0) : ($offer->installment_1_amount ?? 0));
                        $rawInst2 = $selectedCourse
                            ? ($selectedCourse->installment_2_amount ?? 0)
                            : ($isEveningModulated ? ($offer->evening_installment_2_amount ?? 0) : ($offer->installment_2_amount ?? 0));
                        $rawInst3 = $selectedCourse
                            ? ($selectedCourse->installment_3_amount ?? 0)
                            : ($isEveningModulated ? ($offer->evening_installment_3_amount ?? 0) : ($offer->installment_3_amount ?? 0));

                        $hasAdminInstallments = ($selectedCourse || $offer) && (
                            (float) $rawInst1 > 0 ||
                            (float) $rawInst2 > 0 ||
                            (float) $rawInst3 > 0
                        );

                        if ($hasAdminInstallments) {
                            $inst1 = \App\Services\CurrencyService::convert((float) $rawInst1, $offerCurrency, $currency);
                            $inst2 = \App\Services\CurrencyService::convert((float) $rawInst2, $offerCurrency, $currency);
                            $inst3 = \App\Services\CurrencyService::convert((float) $rawInst3, $offerCurrency, $currency);
                            $splitTotal = round($inst1 + $inst2 + $inst3, 2);
                        } else {
                            // Valeur de secours uniquement si l'admin n'a pas encore renseigné les 3 tranches
                            $inst2 = floor(($splitTotal / 3) / 5) * 5;
                            if ($inst2 <= 0) {
                                $inst2 = round($splitTotal / 3, 2);
                            }
                            $inst3 = $inst2;
                            $inst1 = round($splitTotal - $inst2 - $inst3, 2);
                        }

                        // Déterminer quelles tranches de scolarité sont déjà payées
                        $remainingPaidPool = $totalPaid;
                        $lastPaidDate = $lastTuitionPaidAt;
                        $instAmounts = [$inst1, $inst2, $inst3];
                        $installments = collect();
                        foreach ($instAmounts as $idx => $amt) {
                            $isInstPaid = $amt > 0 && $remainingPaidPool >= ($amt - 0.5);
                            if ($isInstPaid) {
                                $remainingPaidPool = max(0, $remainingPaidPool - $amt);
                            }
                            $installments->push([
                                'id'             => null,
                                'installment_no' => $idx + 1,
                                'due_date'       => null,
                                'amount'         => (float) $amt,
                                'currency'       => $currency,
                                'status'         => $isInstPaid ? 'paid' : 'pending',
                                'paid_at'        => $isInstPaid ? $lastPaidDate : null,
                            ]);
                        }
                    }

                    // Le solde restant est la somme exacte des tranches non encore payées (si échelonné) ou totalPrice - totalPaid
                    $pendingInstallmentsSum = round(
                        (float) $installments->where('status', '!=', 'paid')->sum('amount'),
                        2
                    );
                    $hasPaidInstallment = $installments->where('status', 'paid')->count() > 0;
                    $effectiveTargetTotal = $hasPaidInstallment ? $splitTotal : $totalPrice;
                    $remainingAmount = $hasPaidInstallment
                        ? $pendingInstallmentsSum
                        : max(0, round($effectiveTargetTotal - $totalPaid, 2));
                    $isFullyPaid = $remainingAmount <= 0.5 && $totalPaid > 0;

                    $paymentsList = $confirmedPayments->map(function ($p) use ($currency) {
                        return [
                            'id'                => $p->id,
                            'purpose'           => $p->purpose ?? 'level_fee',
                            'amount'            => \App\Services\CurrencyService::convert((float) $p->amount, $p->currency ?: 'EUR', $currency),
                            'currency'          => $currency,
                            'method'            => $p->method,
                            'status'            => $p->status,
                            'gateway_reference' => $p->gateway_reference,
                            'confirmed_at'      => $p->confirmed_at?->format('d/m/Y H:i'),
                        ];
                    })->values();

                    // Garantir un code d'attestation sécurisée dès qu'un paiement est confirmé
                    if (($totalPaid > 0 || $serviceFeePaidAmount > 0 || $enrollment->status === 'active') && ! $enrollment->certificate_code) {
                        $generatedCode = 'BE-CERT-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
                        $enrollment->update([
                            'certificate_code'      => $generatedCode,
                            'certificate_issued_at' => now(),
                        ]);
                        $enrollment->certificate_code = $generatedCode;
                        $enrollment->certificate_issued_at = now();
                    }

                    $isPedagogicalUnlocked = $totalPaid > 0 || $enrollment->status === 'active';

                    // Assiduité réelle depuis la table absences
                    $absencesRows = \App\Models\Absence::where('enrollment_id', $enrollment->id)
                        ->orderByDesc('absence_date')
                        ->get();
                    $totalAbsences = $absencesRows->count();
                    $unjustifiedAbsences = $absencesRows->where('is_justified', false)->count();
                    $unjustifiedMinutes = (int) $absencesRows->where('is_justified', false)->sum('minutes_absent');
                    // Base standard d'un niveau : 12 semaines x 20h = 240h = 14400 min
                    $attendanceRate = $unjustifiedMinutes > 0
                        ? max(0, round(100 - (($unjustifiedMinutes / 14400) * 100), 1))
                        : 100.0;

                    // Notes réelles depuis la table exam_results
                    $examRows = \App\Models\ExamResult::with('exam')
                        ->where('enrollment_id', $enrollment->id)
                        ->orderByDesc('id')
                        ->get();
                    $examsCount = $examRows->count();
                    $averageScore = $examsCount > 0 ? round((float) $examRows->avg('score'), 2) : null;

                    $rawCourseMaterials = ($selectedCourse && is_array($selectedCourse->materials)) ? $selectedCourse->materials : [];
                    $formattedMaterials = $isPedagogicalUnlocked
                        ? collect($rawCourseMaterials)->map(function ($m, $idx) {
                            $filePath = $m['file_path'] ?? null;
                            $extUrl = $m['external_url'] ?? null;
                            $url = $filePath ? asset('storage/' . ltrim((string) $filePath, '/')) : $extUrl;
                            return [
                                'id'    => $idx + 1,
                                'title' => $m['title'] ?? 'Support de cours',
                                'type'  => $m['type'] ?? 'pdf',
                                'url'   => $url,
                            ];
                        })->filter(fn ($m) => ! empty($m['url']))->values()->all()
                        : [];

                    $reservationExpiresAt = (! $isPedagogicalUnlocked && $selectedCourse && $enrollment->course_reservation_expires_at)
                        ? \Illuminate\Support\Carbon::parse($enrollment->course_reservation_expires_at)
                        : null;
                    $reservationRemainingSeconds = ($reservationExpiresAt && $reservationExpiresAt->isFuture())
                        ? (int) now()->diffInSeconds($reservationExpiresAt, false)
                        : null;

                    return [
                        'id'                              => $enrollment->id,
                        'level_id'                        => $enrollment->level_id,
                        'level_code'                      => $enrollment->level?->code ?? 'A1',
                        'level_name'                      => $translator->translate($enrollment->level?->name ?? 'Niveau A1', $lang),
                        'study_mode'                      => $enrollment->visa_type === 'visitor_visa' ? 'visitor_visa_brazil' : ($offer?->study_mode ?? 'in_person_brazil'),
                        'visa_type'                       => $enrollment->visa_type,
                        'study_purpose'                   => $enrollment->study_purpose,
                        'previous_level_certificate_url'   => $enrollment->previous_level_certificate_path ? asset('storage/' . $enrollment->previous_level_certificate_path) : null,
                        'previous_level_approval_status'   => $enrollment->previous_level_approval_status ?: 'none',
                        'previous_level_rejection_reason'  => $enrollment->previous_level_rejection_reason,
                        'certificate_code'                => $enrollment->certificate_code,
                        'certificate_issued_at'           => $enrollment->certificate_issued_at ? date('d/m/Y', strtotime((string) $enrollment->certificate_issued_at)) : null,
                        'service_fee'                     => $serviceFee,
                        'service_fee_paid'                => $serviceFeePaid,
                        'service_fee_paid_amount'         => $serviceFeePaidAmount,
                        'service_fee_paid_at'             => $serviceFeePaidAt,
                        'total_price'                     => $totalPrice,
                        'split_total_price'               => $splitTotal,
                        'total_paid'                      => $totalPaid,
                        'remaining_amount'                => $remainingAmount,
                        'is_fully_paid'                   => $isFullyPaid,
                        'currency'                        => $currency,
                        'target_university'               => $enrollment->target_university ?? 'Non spécifiée',
                        'target_university_name'          => (function () use ($enrollment) {
                            $raw = trim((string) ($enrollment->target_university ?? ''));
                            if ($raw === '' || str_contains(mb_strtolower($raw), 'non spécifi')) {
                                return null;
                            }
                            $uni = \App\Models\PartnerUniversity::where('sigle', $raw)
                                ->orWhere('name', $raw)
                                ->first();
                            return $uni?->name ?: $raw;
                        })(),
                        'has_selected_course'             => $selectedCourse !== null,
                        'course_reservation_expires_at'   => $reservationExpiresAt?->toIso8601String(),
                        'reservation_remaining_seconds'   => $reservationRemainingSeconds,
                        'selected_course'                 => $selectedCourse ? [
                            'id'               => $selectedCourse->id,
                            'title'            => $lang !== 'fr' ? $translator->translate($selectedCourse->title, $lang) : $selectedCourse->title,
                            'cover_image_url'  => $selectedCourse->cover_image_path ? asset('storage/' . ltrim((string) $selectedCourse->cover_image_path, '/')) : null,
                            'description'      => ($selectedCourse->description && $lang !== 'fr') ? $translator->translate($selectedCourse->description, $lang) : ($selectedCourse->description ?? ''),
                            'university_sigle' => $selectedCourse->university?->sigle ?? ($enrollment->target_university ?: (\App\Services\SiteSettingsService::get()['site_name'] ?: 'École')),
                            'university_name'  => $selectedCourse->university?->name ?? (\App\Services\SiteSettingsService::get()['site_name'] ?: 'École'),
                            'region'           => $selectedCourse->region ?: ($selectedCourse->university?->city ?? 'Brésil'),
                            'duration_label'   => ($selectedCourse->duration_label && $lang !== 'fr') ? $translator->translate($selectedCourse->duration_label, $lang) : ($selectedCourse->duration_label ?? ''),
                            'start_date'            => $selectedCourse->start_date ? $selectedCourse->start_date->format('d/m/Y') : null,
                            'max_seats'             => $selectedCourse->max_seats !== null ? (int) $selectedCourse->max_seats : null,
                            'pedagogical_unlocked'  => $isPedagogicalUnlocked,
                            'meeting_url'           => $isPedagogicalUnlocked ? ($selectedCourse->meeting_url ?: null) : null,
                            'room_label'            => $selectedCourse->room_label ?: null,
                            'schedule_days'         => $selectedCourse->schedule_days ?: null,
                            'schedule_sessions'     => is_array($selectedCourse->schedule_sessions) ? $selectedCourse->schedule_sessions : [],
                            'materials_count'       => count($rawCourseMaterials),
                            'materials'             => $formattedMaterials,
                            'price'                 => $totalPrice,
                            'currency'              => $currency,
                        ] : null,
                        'attendance'                      => [
                            'rate_percent'         => $attendanceRate,
                            'total_absences'       => $totalAbsences,
                            'unjustified_absences' => $unjustifiedAbsences,
                            'recent_absences'      => $absencesRows->take(5)->map(fn ($a) => [
                                'id'           => $a->id,
                                'date'         => $a->absence_date ? date('d/m/Y', strtotime((string) $a->absence_date)) : null,
                                'minutes'      => (int) $a->minutes_absent,
                                'is_justified' => (bool) $a->is_justified,
                                'note'         => $a->justification_note,
                            ])->values(),
                        ],
                        'grades'                          => [
                            'average_score' => $averageScore,
                            'exams_count'   => $examsCount,
                            'results'       => $examRows->map(fn ($r) => [
                                'id'         => $r->id,
                                'exam_title' => $r->exam?->title ?? 'Évaluation',
                                'score'      => (float) $r->score,
                                'comment'    => $r->comment,
                                'date'       => $r->created_at?->format('d/m/Y'),
                            ])->values(),
                        ],
                        'city_name'                       => $enrollment->city?->name ?? 'Brasília',
                        'city_state'                      => $enrollment->city?->state_code ?? 'DF',
                        'status'                          => $enrollment->status ?? 'pending_payment',
                        'status_reason'                   => $translator->translate($enrollment->status_reason ?? 'Inscription enregistrée', $lang),
                        'rhythm'                          => $rhythm,
                        'evening_enabled'                 => (bool) ($offer?->evening_enabled ?? false),
                        'day_schedule_label'              => $offer?->day_schedule_label ?: '09h00 – 13h00',
                        'evening_schedule_label'          => $offer?->evening_schedule_label ?: '18h30 – 21h30',
                        'day_price'                       => $dayPrice,
                        'evening_price'                   => $eveningPrice,
                        'enrolled_at'                     => $enrollment->enrolled_at ? ($enrollment->enrolled_at instanceof \DateTimeInterface ? $enrollment->enrolled_at->format('d/m/Y') : date('d/m/Y', strtotime($enrollment->enrolled_at))) : null,
                        'installments'                    => $installments,
                        'payments'                        => $paymentsList,
                        'pending_mobile_money_payments'   => \App\Models\Payment::where('enrollment_id', $enrollment->id)
                            ->where('method', 'mobile_money')
                            ->where('status', '!=', 'confirmed')
                            ->whereNotNull('gateway_reference')
                            ->orderByDesc('id')
                            ->limit(5)
                            ->get()
                            ->filter(function ($mp) use ($serviceFeePaid, $isFullyPaid) {
                                // Ne plus afficher les tentatives abandonnées dont le poste est déjà réglé
                                if ($mp->purpose === 'service_fee' && $serviceFeePaid) {
                                    return false;
                                }
                                if ($mp->purpose !== 'service_fee' && $isFullyPaid) {
                                    return false;
                                }
                                return true;
                            })
                            ->map(fn ($mp) => [
                                'id'               => $mp->id,
                                'reference'        => $mp->gateway_reference,
                                'purpose'          => $mp->purpose,
                                'amount'           => (float) $mp->amount,
                                'currency'         => $mp->currency ?: 'XOF',
                                'status'           => $mp->status,
                                'rejection_reason' => $mp->failure_reason,
                                'checkout_url'     => 'https://passerellepaiement.wasmer.app/pay/' . urlencode((string) $mp->gateway_reference),
                                'created_at'       => $mp->created_at?->format('d/m/Y H:i'),
                            ])
                            ->values(),
                    ];
                });
            }),
            'visa_applications' => $this->whenLoaded('visaApplications', function () {
                return $this->visaApplications->map(function ($visa) {
                    return [
                        'id'           => $visa->id,
                        'status'       => $visa->status ?? 'draft',
                        'visa_outcome' => $visa->visa_outcome ?? 'pending',
                    ];
                });
            }),
            'official_documents' => \App\Models\VisaDocument::with('file')
                ->whereHas('visaApplication', fn ($q) => $q->where('student_id', $this->id))
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->get()
                ->map(function ($doc) {
                    $path = $doc->file?->storage_path;
                    return [
                        'id'        => $doc->id,
                        'title'     => $doc->title,
                        'file_name' => $doc->file?->original_name,
                        'file_url'  => $path ? asset('storage/' . ltrim($path, '/')) : null,
                        'issued_at' => $doc->issued_at ? $doc->issued_at->format('d/m/Y') : null,
                    ];
                })->values(),
            'created_at'       => $this->created_at?->toIso8601String(),
        ];
    }
}
