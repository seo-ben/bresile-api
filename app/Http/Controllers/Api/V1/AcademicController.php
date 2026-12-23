<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResponse;
use App\Models\BrazilCity;
use App\Models\CmsContent;
use App\Models\Level;
use App\Models\PartnerUniversity;
use App\Models\RefundPolicy;
use App\Models\WhatsappLead;
use App\Services\AutoTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AutoTranslationService $translator
    ) {}

    public function getLevels(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);

        $levels = Level::with(['rules', 'offers.paymentPlans'])
            ->where('is_active', true)
            ->orderBy('position')
            ->get();

        $activeCurrency = \App\Services\CurrencyService::getActiveCurrency();

        $levels->each(function ($level) use ($lang, $activeCurrency) {
            if ($lang !== 'fr') {
                $level->name = $this->translator->translate($level->name, $lang);
            }
            $level->offers?->each(function ($offer) use ($lang, $activeCurrency) {
                $sourceCurr = $offer->currency ?: 'EUR';
                $offer->service_fee = \App\Services\CurrencyService::convert((float) ($offer->service_fee ?? 150), $sourceCurr, $activeCurrency);
                $offer->base_price = \App\Services\CurrencyService::convert((float) $offer->base_price, $sourceCurr, $activeCurrency);
                if ($offer->evening_base_price !== null) {
                    $offer->evening_base_price = \App\Services\CurrencyService::convert((float) $offer->evening_base_price, $sourceCurr, $activeCurrency);
                }
                if ($offer->installment_1_amount !== null) {
                    $offer->installment_1_amount = \App\Services\CurrencyService::convert((float) $offer->installment_1_amount, $sourceCurr, $activeCurrency);
                }
                if ($offer->installment_2_amount !== null) {
                    $offer->installment_2_amount = \App\Services\CurrencyService::convert((float) $offer->installment_2_amount, $sourceCurr, $activeCurrency);
                }
                if ($offer->installment_3_amount !== null) {
                    $offer->installment_3_amount = \App\Services\CurrencyService::convert((float) $offer->installment_3_amount, $sourceCurr, $activeCurrency);
                }
                if ($offer->evening_installment_1_amount !== null) {
                    $offer->evening_installment_1_amount = \App\Services\CurrencyService::convert((float) $offer->evening_installment_1_amount, $sourceCurr, $activeCurrency);
                }
                if ($offer->evening_installment_2_amount !== null) {
                    $offer->evening_installment_2_amount = \App\Services\CurrencyService::convert((float) $offer->evening_installment_2_amount, $sourceCurr, $activeCurrency);
                }
                if ($offer->evening_installment_3_amount !== null) {
                    $offer->evening_installment_3_amount = \App\Services\CurrencyService::convert((float) $offer->evening_installment_3_amount, $sourceCurr, $activeCurrency);
                }
                $offer->currency = $activeCurrency;
                $offer->paymentPlans?->each(function ($plan) use ($lang, $sourceCurr, $activeCurrency) {
                    if ($lang !== 'fr') {
                        $plan->label = $this->translator->translate($plan->label, $lang);
                    }
                    $plan->total_amount = \App\Services\CurrencyService::convert((float) $plan->total_amount, $sourceCurr, $activeCurrency);
                });
            });
        });

        return $this->successResponse(
            data: $levels,
            message: 'Niveaux et règles académiques récupérés avec succès.'
        );
    }

    public function getCities(): JsonResponse
    {
        $cities = BrazilCity::where('is_available', true)
            ->orWhereNull('is_available')
            ->orderBy('position')
            ->get();

        return $this->successResponse(
            data: $cities,
            message: 'Villes disponibles au Brésil récupérées avec succès.'
        );
    }

    public function getUniversities(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);

        if (PartnerUniversity::count() === 0) {
            (new \Database\Seeders\PartnerUniversitySeeder())->run();
        }

        $universities = PartnerUniversity::where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        if ($lang !== 'fr') {
            $universities->each(function ($uni) use ($lang) {
                $uni->full_name  = $this->translator->translate($uni->full_name, $lang);
                $uni->rank_badge = $this->translator->translate($uni->rank_badge, $lang);
                $uni->highlight  = $this->translator->translate($uni->highlight, $lang);
            });
        }

        return $this->successResponse(
            data: $universities,
            message: 'Universités partenaires récupérées avec succès.'
        );
    }

    /**
     * Retourne les cours disponibles groupés entre :
     * 1) Les cours de l'université ciblée par l'étudiant (university_courses)
     * 2) Les cours suggérés d'autres universités ou régions disponibles (suggested_courses)
     */
    public function getUniversityCourses(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);
        $targetUni = trim((string) $request->query('university', ''));
        $targetCity = trim((string) $request->query('city', ''));

        if (\App\Models\UniversityCourse::count() === 0) {
            (new \Database\Seeders\UniversityCourseSeeder())->run();
        }

        // Libérer les places dont le délai de paiement de 12h a expiré
        \App\Services\CourseReservationService::releaseExpiredReservations();

        $activeCurrency = \App\Services\CurrencyService::getActiveCurrency();

        $allCourses = \App\Models\UniversityCourse::with(['university', 'level'])
            ->withCount('enrollments')
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(function ($course) use ($lang, $activeCurrency) {
                $srcCurr = $course->currency ?: 'EUR';
                $price = \App\Services\CurrencyService::convert((float) $course->price, $srcCurr, $activeCurrency);

                $i1 = $course->installment_1_amount !== null
                    ? \App\Services\CurrencyService::convert((float) $course->installment_1_amount, $srcCurr, $activeCurrency)
                    : null;
                $i2 = $course->installment_2_amount !== null
                    ? \App\Services\CurrencyService::convert((float) $course->installment_2_amount, $srcCurr, $activeCurrency)
                    : null;
                $i3 = $course->installment_3_amount !== null
                    ? \App\Services\CurrencyService::convert((float) $course->installment_3_amount, $srcCurr, $activeCurrency)
                    : null;

                $title = $lang !== 'fr' ? $this->translator->translate($course->title, $lang) : $course->title;
                $desc = ($course->description && $lang !== 'fr')
                    ? $this->translator->translate($course->description, $lang)
                    : ($course->description ?? '');
                $duration = ($course->duration_label && $lang !== 'fr')
                    ? $this->translator->translate($course->duration_label, $lang)
                    : ($course->duration_label ?? '');

                $maxSeats = $course->max_seats !== null ? (int) $course->max_seats : null;
                $remainingSeats = $maxSeats !== null ? max(0, $maxSeats - (int) ($course->enrollments_count ?? 0)) : null;

                return [
                    'id'                   => $course->id,
                    'title'                => $title,
                    'cover_image_url'      => $course->cover_image_path ? asset('storage/' . ltrim((string) $course->cover_image_path, '/')) : null,
                    'description'          => $desc,
                    'region'               => $course->region ?: ($course->university?->city ?? 'Brésil'),
                    'study_mode'           => $course->study_mode === 'remote_home_country' ? 'remote_home_country' : 'in_person_brazil',
                    'duration_label'       => $duration,
                    'start_date'           => $course->start_date ? $course->start_date->format('d/m/Y') : null,
                    'max_seats'            => $maxSeats,
                    'remaining_seats'      => $remainingSeats,
                    'price'                => round((float) $price, 2),
                    'currency'             => $activeCurrency,
                    'installment_1_amount' => $i1 !== null ? round((float) $i1, 2) : null,
                    'installment_2_amount' => $i2 !== null ? round((float) $i2, 2) : null,
                    'installment_3_amount' => $i3 !== null ? round((float) $i3, 2) : null,
                    'level_id'             => $course->level_id,
                    'level_code'           => $course->level?->code,
                    'level_name'           => $course->level?->name ? ($lang !== 'fr' ? $this->translator->translate($course->level->name, $lang) : $course->level->name) : null,
                    'university_id'        => $course->partner_university_id,
                    'university_sigle'     => $course->university?->sigle ?? (\App\Services\SiteSettingsService::get()['site_name'] ?: 'École'),
                    'university_name'      => $course->university?->name ?? (\App\Services\SiteSettingsService::get()['site_name'] ?: 'École'),
                    'university_city'      => $course->university?->city ?? '',
                    'university_state'     => $course->university?->state ?? '',
                ];
            });

        $normalizedTarget = mb_strtolower($targetUni);
        $normalizedCity = mb_strtolower($targetCity);
        $hasSpecificUni = $normalizedTarget !== ''
            && ! str_contains($normalizedTarget, 'non spécifi')
            && ! str_contains($normalizedTarget, 'autre');

        $universityCourses = [];
        $suggestedCourses = [];

        foreach ($allCourses as $c) {
            $sigle = mb_strtolower((string) $c['university_sigle']);
            $uName = mb_strtolower((string) $c['university_name']);
            $uCity = mb_strtolower((string) $c['university_city']);
            $cRegion = mb_strtolower((string) $c['region']);

            $matchesUni = $hasSpecificUni && (
                $sigle === $normalizedTarget
                || str_contains($normalizedTarget, $sigle)
                || str_contains($uName, $normalizedTarget)
            );
            $matchesCityFallback = ! $hasSpecificUni && $normalizedCity !== '' && (
                str_contains($uCity, $normalizedCity) || str_contains($cRegion, $normalizedCity)
            );

            if ($matchesUni || $matchesCityFallback) {
                $universityCourses[] = $c;
            } else {
                $suggestedCourses[] = $c;
            }
        }

        return $this->successResponse(
            data: [
                'target_university'  => $targetUni,
                'university_courses' => array_values($universityCourses),
                'suggested_courses'  => array_values($suggestedCourses),
                'all_courses'        => $allCourses->values(),
            ],
            message: 'Cours universitaires récupérés avec succès.'
        );
    }

    public function getRefundPolicies(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);
        $policies = RefundPolicy::all();

        if ($lang !== 'fr') {
            $policies->each(function ($policy) use ($lang) {
                $policy->description = $this->translator->translate($policy->description, $lang);
            });
        }

        return $this->successResponse(
            data: $policies,
            message: 'Politiques de remboursement officielles récupérées.'
        );
    }

    public function getCmsContent(string $key, Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);

        $content = CmsContent::where('content_key', $key)
            ->where('locale', $lang)
            ->where('is_published', true)
            ->first();

        // Si l'admin n'a saisi le contenu qu'en français, on le traduit automatiquement
        if (! $content && $lang !== 'fr') {
            $content = CmsContent::where('content_key', $key)
                ->where('locale', 'fr')
                ->where('is_published', true)
                ->first();

            if ($content) {
                $content->title = $this->translator->translate($content->title, $lang);
                $content->body  = $this->translator->translate($content->body, $lang);
                $content->locale = $lang;
            }
        }

        if (! $content) {
            return $this->errorResponse(
                message: "Contenu introuvable pour la clé '{$key}'.",
                code: 404
            );
        }

        return $this->successResponse(
            data: $content,
            message: 'Contenu récupéré avec succès.'
        );
    }

    public function storeWhatsappLead(Request $request): JsonResponse
    {
        $request->validate([
            'dial_code'    => 'required|string|max:12',
            'phone_number' => 'required|string|min:5|max:40',
            'country_name' => 'nullable|string|max:80',
            'locale'       => 'nullable|string|max:10',
        ]);

        WhatsappLead::ensureTableExists();

        $dialCode = trim((string) $request->input('dial_code', '+221'));
        $rawPhone = preg_replace('/[^0-9\s-]/', '', (string) $request->input('phone_number'));
        $phone = trim($rawPhone);

        if ($phone === '') {
            return $this->errorResponse(
                message: 'Veuillez saisir un numéro WhatsApp valide (chiffres uniquement).',
                code: 422
            );
        }

        $fullWhatsapp = trim("{$dialCode} {$phone}");

        $lead = WhatsappLead::create([
            'dial_code'     => $dialCode,
            'country_name'  => $request->input('country_name'),
            'phone_number'  => $phone,
            'full_whatsapp' => $fullWhatsapp,
            'locale'        => $this->translator->resolveLocale($request),
            'status'        => 'new',
        ]);

        return $this->successResponse(
            data: $lead,
            message: 'Numéro WhatsApp transmis à l\'administration avec succès.',
            code: 201
        );
    }

    public function getSiteSettings(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);

        return $this->successResponse(
            data: \App\Services\SiteSettingsService::toPublicArray($lang),
            message: 'Paramètres du site récupérés avec succès.'
        );
    }

    public function getEnrollmentSteps(Request $request): JsonResponse
    {
        $lang = $this->translator->resolveLocale($request);

        \App\Models\EnrollmentStep::ensureTableExists();
        if (\App\Models\EnrollmentStep::count() === 0) {
            (new \Database\Seeders\EnrollmentStepSeeder())->run();
        }

        $steps = \App\Models\EnrollmentStep::where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(function ($step) use ($lang) {
                $branches = is_array($step->branches_json) ? $step->branches_json : [];
                if ($lang !== 'fr') {
                    $branches = array_map(function ($b) use ($lang) {
                        return [
                            'label' => $this->translator->translate((string) ($b['label'] ?? ''), $lang),
                            'tone'  => $b['tone'] ?? 'emerald',
                        ];
                    }, $branches);
                }

                return [
                    'id'           => $step->id,
                    'position'     => (int) $step->position,
                    'title'        => $lang !== 'fr' ? $this->translator->translate($step->title, $lang) : $step->title,
                    'subtitle'     => $step->subtitle ? ($lang !== 'fr' ? $this->translator->translate($step->subtitle, $lang) : $step->subtitle) : '',
                    'icon'         => $step->icon ?: 'file-signature',
                    'accent_color' => $step->accent_color ?: 'emerald',
                    'branches'     => array_values($branches),
                ];
            })
            ->values();

        return $this->successResponse(
            data: $steps,
            message: 'Étapes du schéma d’inscription récupérées avec succès.'
        );
    }

    /**
     * Vérification publique d'authenticité d'une attestation d'inscription (via QR code ou code).
     */
    public function verifyCertificate(string $code): JsonResponse
    {
        $cleanCode = strtoupper(trim($code));

        $enrollment = \App\Models\Enrollment::with(['student.profile', 'level', 'city', 'offer'])
            ->where('certificate_code', $cleanCode)
            ->first();

        if (! $enrollment) {
            return $this->errorResponse(
                message: 'Aucune attestation officielle ne correspond à ce code de vérification.',
                code: 404
            );
        }

        $confirmedPaidCount = \App\Models\Payment::where('enrollment_id', $enrollment->id)
            ->where('status', 'confirmed')
            ->count();

        $profile = $enrollment->student?->profile;
        $studentName = $profile && ($profile->first_name || $profile->last_name)
            ? trim("{$profile->first_name} {$profile->last_name}")
            : ($enrollment->student?->email ?? 'Étudiant');

        return $this->successResponse(
            data: [
                'valid'            => true,
                'certificate_code' => $enrollment->certificate_code,
                'issued_at'        => $enrollment->certificate_issued_at
                    ? date('d/m/Y', strtotime((string) $enrollment->certificate_issued_at))
                    : $enrollment->created_at?->format('d/m/Y'),
                'student_name'     => $studentName,
                'student_ref'      => 'BE-' . date('Y') . '-' . str_pad((string) $enrollment->student_id, 4, '0', STR_PAD_LEFT),
                'birth_date'       => $profile?->birth_date ? date('d/m/Y', strtotime((string) $profile->birth_date)) : null,
                'level_name'       => $enrollment->level?->name ?? 'Portugais Brésilien',
                'study_mode'       => $enrollment->visa_type === 'visitor_visa'
                    ? 'Présentiel au Brésil (Visa Visiteur)'
                    : ($enrollment->offer?->study_mode === 'remote_home_country'
                        ? '100 % En Ligne'
                        : 'Présentiel au Brésil (Visa VITEM IV)'),
                'city'             => $enrollment->city ? "{$enrollment->city->name} ({$enrollment->city->state_code})" : 'Brasília (DF)',
                'status'           => $enrollment->status,
                'payment_verified' => $confirmedPaidCount > 0,
            ],
            message: 'Attestation officielle authentifiée avec succès.'
        );
    }
}
