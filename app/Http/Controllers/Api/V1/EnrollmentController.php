<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\EnrollmentResource;
use App\Models\Enrollment;
use App\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnrollmentController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected EnrollmentService $enrollmentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $enrollments = Enrollment::with(['level', 'city', 'installments', 'levelResult'])
            ->where('student_id', $request->user()->id)
            ->latest()
            ->get();

        return $this->successResponse(
            data: EnrollmentResource::collection($enrollments),
            message: 'Inscriptions récupérées avec succès.'
        );
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $enrollment = Enrollment::with(['level.rules', 'city', 'installments', 'absences', 'examResults.exam', 'levelResult'])
            ->where('student_id', $request->user()->id)
            ->findOrFail($id);

        return $this->successResponse(
            data: new EnrollmentResource($enrollment),
            message: 'Détail de l\'inscription récupéré avec succès.'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'level_id'        => ['required', 'integer', 'exists:levels,id'],
            'study_mode'      => ['required', 'string', 'in:remote_home_country,in_person_brazil,visitor_visa_brazil'],
            'rhythm'          => ['required', 'string', 'in:day,evening'],
            'brazil_city_id'  => ['nullable', 'required_if:study_mode,in_person_brazil,visitor_visa_brazil', 'integer', 'exists:brazil_cities,id'],
            'payment_plan_id' => ['nullable', 'integer', 'exists:offer_payment_plans,id'],
        ]);

        $enrollment = $this->enrollmentService->createEnrollment(
            studentId: (int) $request->user()->id,
            levelId: (int) $validated['level_id'],
            studyMode: $validated['study_mode'],
            rhythm: $validated['rhythm'],
            brazilCityId: $validated['brazil_city_id'] ?? null,
            paymentPlanId: $validated['payment_plan_id'] ?? null
        );

        return $this->successResponse(
            data: new EnrollmentResource($enrollment),
            message: 'Dossier d\'inscription créé avec succès. Votre échéancier de paiement a été généré.',
            code: Response::HTTP_CREATED
        );
    }

    /**
     * Permet à l'étudiant de sélectionner son cours (de son université ou d'une autre université/région suggérée).
     * Met à jour le tarif du dossier et débloque le paiement.
     */
    public function selectCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id'                  => ['required', 'integer', 'exists:university_courses,id'],
            'enrollment_id'              => ['nullable', 'integer'],
            'previous_level_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'confirm_switch'             => ['nullable', 'boolean'],
        ]);

        // Libérer d'abord toutes les places réservées depuis plus de 12h sans paiement
        \App\Services\CourseReservationService::releaseExpiredReservations();

        $user = $request->user();
        $course = \App\Models\UniversityCourse::with(['university', 'level'])->where('is_active', true)->findOrFail($validated['course_id']);

        $enrollment = ! empty($validated['enrollment_id'])
            ? Enrollment::with('universityCourse')->where('id', $validated['enrollment_id'])->where('student_id', $user->id)->first()
            : Enrollment::with('universityCourse')->where('student_id', $user->id)->latest('id')->first();

        if (! $enrollment) {
            return $this->errorResponse('Aucun dossier d’inscription trouvé pour cet étudiant.', Response::HTTP_NOT_FOUND);
        }

        // Un étudiant ne peut pas suivre deux cours à la fois : confirmation obligatoire s'il change de cours
        $isSwitchingCourse = $enrollment->university_course_id !== null
            && (int) $enrollment->university_course_id !== (int) $course->id;
        $previousCourseTitle = $enrollment->universityCourse?->title;

        if ($isSwitchingCourse && ! $request->boolean('confirm_switch')) {
            return response()->json([
                'success'                      => false,
                'message'                      => 'Vous ne pouvez pas suivre deux cours à la fois. Veuillez confirmer que vous souhaitez abandonner votre cours actuel pour choisir celui-ci.',
                'requires_switch_confirmation' => true,
                'current_course_title'         => $previousCourseTitle,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Vérification obligatoire de la preuve du niveau précédent (A2 -> A1, B1 -> A2, B2 -> B1, C1 -> B2, CELPE -> B1)
        $courseLevelCode = strtoupper(trim((string) ($course->level?->code ?? '')));
        $requiredPreviousMap = [
            'A2'    => 'A1',
            'B1'    => 'A2',
            'B2'    => 'B1',
            'C1'    => 'B2',
            'CELPE' => 'B1',
        ];
        $levelRank = ['A1' => 1, 'A2' => 2, 'B1' => 3, 'B2' => 4, 'C1' => 5, 'CELPE' => 6];
        $requiredPrevCode = $requiredPreviousMap[$courseLevelCode] ?? null;

        $uploadedCertPath = null;
        if ($request->hasFile('previous_level_certificate')) {
            $uploadedCertPath = $request->file('previous_level_certificate')->store('level_certificates', 'public');
        }

        $needsAdminApproval = false;

        if ($requiredPrevCode !== null) {
            $requiredRank = $levelRank[$requiredPrevCode] ?? 1;

            // 1) Vérifier si l'étudiant a déjà validé ce niveau (ou supérieur) dans l'école Brasil·É
            $hasInternalValidation = Enrollment::with('level')
                ->where('student_id', $user->id)
                ->where(function ($q) {
                    $q->whereNotNull('certificate_code')
                        ->orWhere('status', 'completed');
                })
                ->get()
                ->contains(function (Enrollment $past) use ($levelRank, $requiredRank) {
                    $code = strtoupper(trim((string) ($past->level?->code ?? '')));
                    return ($levelRank[$code] ?? 0) >= $requiredRank;
                });

            // 2) Vérifier si une preuve officielle a été fournie (maintenant ou déjà sur le dossier)
            $hasProofDocument = $uploadedCertPath !== null || ! empty($enrollment->previous_level_certificate_path);

            if (! $hasInternalValidation && ! $hasProofDocument) {
                return response()->json([
                    'success'                       => false,
                    'message'                       => "Pour choisir un cours de niveau {$courseLevelCode}, vous devez obligatoirement fournir la preuve officielle de validation du niveau {$requiredPrevCode} (attestation ou certificat).",
                    'requires_previous_level_proof' => true,
                    'required_level'                => $requiredPrevCode,
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            // Si l'étudiant n'a pas validé le niveau en interne dans Brasil·É, l'admin doit vérifier et valider son justificatif avant de pouvoir poursuivre
            if (! $hasInternalValidation) {
                $alreadyApprovedSameCourse = (int) $enrollment->university_course_id === (int) $course->id
                    && $enrollment->previous_level_approval_status === 'approved'
                    && $uploadedCertPath === null;

                if (! $alreadyApprovedSameCourse) {
                    $needsAdminApproval = true;
                }
            }
        }

        $hasTuitionPaid = \App\Models\Payment::where('enrollment_id', $enrollment->id)
            ->where('status', 'confirmed')
            ->where('purpose', '!=', 'service_fee')
            ->exists();

        // Vérification atomique des places disponibles + blocage 12h pour cet étudiant (ou attente validation admin)
        $seatError = \Illuminate\Support\Facades\DB::transaction(function () use ($course, $enrollment, $hasTuitionPaid, $uploadedCertPath, $needsAdminApproval) {
            $lockedCourse = \App\Models\UniversityCourse::where('id', $course->id)->lockForUpdate()->first();
            $maxSeats = $lockedCourse?->max_seats !== null ? (int) $lockedCourse->max_seats : null;

            if ($maxSeats !== null && (int) $enrollment->university_course_id !== (int) $course->id) {
                $takenSeats = Enrollment::where('university_course_id', $course->id)
                    ->where('id', '!=', $enrollment->id)
                    ->count();

                if ($takenSeats >= $maxSeats) {
                    return 'Ce cours est actuellement complet. Si une réservation de 12h expire sans paiement, une place se libérera automatiquement.';
                }
            }

            $hasAnyConfirmedPayment = $hasTuitionPaid || \App\Models\Payment::where('enrollment_id', $enrollment->id)
                ->where('status', 'confirmed')
                ->exists();

            $updateData = [
                'university_course_id'          => $course->id,
                'course_selected_at'            => now(),
                'course_reservation_expires_at' => ($hasAnyConfirmedPayment || $needsAdminApproval)
                    ? null
                    : now()->addHours(\App\Services\CourseReservationService::RESERVATION_HOURS),
                'previous_level_approval_status'   => $needsAdminApproval ? 'pending' : 'none',
                'previous_level_reviewed_at'       => null,
                'previous_level_rejection_reason'  => null,
            ];
            if ($course->university?->sigle) {
                $updateData['target_university'] = $course->university->sigle;
            }
            if ($course->level_id) {
                $updateData['level_id'] = $course->level_id;
            }
            if ($uploadedCertPath !== null) {
                $updateData['previous_level_certificate_path'] = $uploadedCertPath;
            }

            $enrollment->update($updateData);

            return null;
        });

        if ($seatError !== null) {
            return $this->errorResponse($seatError, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $schoolFallback = \App\Services\SiteSettingsService::get()['site_name'] ?: 'Notre école';
            if ($needsAdminApproval) {
                $notifTitle = 'Justificatif envoyé — En attente de validation';
                $notifBody = "Votre justificatif de niveau précédent pour « {$course->title} » (" . ($course->university?->name ?? $schoolFallback) . ") a bien été transmis. L’école va vérifier votre document avant de débloquer la suite de votre inscription.";
                $notifTab = 'courses';
                $notifIcon = 'fa-file-shield';
            } elseif ($isSwitchingCourse) {
                $notifTitle = 'Changement de cours confirmé';
                $notifBody = "Vous avez laissé « " . ($previousCourseTitle ?? 'votre ancien cours') . " » pour rejoindre « {$course->title} » (" . ($course->university?->name ?? $schoolFallback) . ").";
                $notifTab = 'payments';
                $notifIcon = 'fa-right-left';
            } else {
                $notifTitle = 'Cours sélectionné — Place réservée pendant 12h';
                $notifBody = "Vous avez sélectionné « {$course->title} » (" . ($course->university?->name ?? $schoolFallback) . "). Votre place est réservée pendant 12 heures : finalisez votre paiement dans l’onglet Paiements pour confirmer définitivement votre place.";
                $notifTab = 'payments';
                $notifIcon = 'fa-hourglass-half';
            }

            \App\Services\StudentNotificationService::notify(
                user: $user->load('profile'),
                type: 'course_selected',
                title: $notifTitle,
                body: $notifBody,
                actionTab: $notifTab,
                tone: 'info',
                icon: $notifIcon
            );
        } catch (\Throwable) {
        }

        $freshUser = $user->fresh([
            'profile',
            'enrollments.level',
            'enrollments.city',
            'enrollments.offer.paymentPlans',
            'enrollments.universityCourse.university',
            'enrollments.installments',
            'visaApplications.documents.file',
        ]);

        return $this->successResponse(
            data: new \App\Http\Resources\UserResource($freshUser),
            message: 'Cours sélectionné avec succès ! Votre tarif a été mis à jour et le paiement est débloqué.'
        );
    }
}
