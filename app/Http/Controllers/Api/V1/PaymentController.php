<?php

namespace App\Http\Controllers\Api\V1;

use App\DTOs\RecordPaymentDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RecordPaymentRequest;
use App\Http\Resources\ApiResponse;
use App\Models\BankAccount;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PaymentService $paymentService,
        protected \App\Services\StripePaymentService $stripeService,
        protected \App\Services\MobileMoneyGatewayService $mobileMoneyService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $payments = Payment::with(['installment'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return $this->successResponse(
            data: $payments,
            message: 'Historique des paiements récupéré.'
        );
    }

    public function getBankAccounts(Request $request): JsonResponse
    {
        $translator = app(\App\Services\AutoTranslationService::class);
        $lang = $translator->resolveLocale($request);

        $accounts = BankAccount::where('is_active', true)->get();

        if ($lang !== 'fr') {
            $accounts->each(function ($acc) use ($translator, $lang) {
                $acc->label        = $translator->translate($acc->label, $lang);
                $acc->instructions = $translator->translate($acc->instructions, $lang);
            });
        }

        return $this->successResponse(
            data: $accounts,
            message: 'Coordonnées bancaires de l\'école pour virement récupérées.'
        );
    }

    public function store(RecordPaymentRequest $request): JsonResponse
    {
        $dto = new RecordPaymentDTO(
            userId: (int) $request->user()->id,
            enrollmentId: (int) $request->input('enrollment_id'),
            installmentId: $request->input('installment_id') ? (int) $request->input('installment_id') : null,
            amount: (float) $request->input('amount'),
            currency: $request->input('currency'),
            paymentMethod: $request->input('payment_method'),
            gatewayReference: $request->input('gateway_reference'),
            proofFileId: $request->input('proof_file_id') ? (int) $request->input('proof_file_id') : null,
            notes: $request->input('notes')
        );

        $payment = $this->paymentService->recordPayment($dto);

        return $this->successResponse(
            data: $payment,
            message: 'Paiement enregistré avec succès. ' . ($payment->status === 'completed' ? 'Votre inscription est active.' : 'L\'école vérifie votre virement sous 72h.'),
            code: Response::HTTP_CREATED
        );
    }

    /**
     * Initialise une session de paiement Stripe Checkout.
     */
    public function createStripeCheckout(Request $request): JsonResponse
    {
        $request->validate([
            'enrollment_id'  => 'nullable|integer',
            'amount'         => 'required|numeric|min:1',
            'currency'       => 'nullable|string|max:3',
            'installment_id' => 'nullable|integer',
            'description'    => 'nullable|string|max:255',
            'purpose'        => 'nullable|string|in:service_fee,level_fee,final_settlement',
        ]);

        \App\Services\CourseReservationService::releaseExpiredReservations();

        $user = $request->user();
        $enrollment = null;

        if ($request->filled('enrollment_id')) {
            $enrollment = \App\Models\Enrollment::where('id', $request->input('enrollment_id'))
                ->where('student_id', $user->id)
                ->first();
        }

        if (! $enrollment) {
            $enrollment = \App\Models\Enrollment::where('student_id', $user->id)->latest('id')->first();
        }

        if (! $enrollment) {
            $enrollment = \App\Models\Enrollment::latest('id')->firstOrFail();
        }

        if (empty($enrollment->university_course_id)) {
            return $this->errorResponse(
                'Veuillez d’abord sélectionner un cours dans votre espace avant de procéder au paiement.',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        if ($enrollment->previous_level_approval_status === 'pending') {
            return $this->errorResponse(
                'Votre justificatif de niveau précédent est en cours de vérification par l’école. Vous pourrez procéder au paiement dès sa validation.',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        if ($enrollment->previous_level_approval_status === 'rejected') {
            return $this->errorResponse(
                'Votre justificatif de niveau précédent n’a pas été validé par l’école. Veuillez soumettre un nouveau document dans Mes Cours.',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $sessionData = $this->stripeService->createCheckoutSession(
            user: $user,
            enrollment: $enrollment,
            amount: (float) $request->input('amount'),
            currency: $request->input('currency', 'EUR'),
            installmentId: $request->input('installment_id') ? (int) $request->input('installment_id') : null,
            description: $request->input('description', 'Scolarité Niveau A1'),
            purpose: (string) $request->input('purpose', 'level_fee'),
            serviceFeeAmount: (float) $request->input('service_fee_amount', 0)
        );

        return $this->successResponse(
            data: $sessionData,
            message: 'Session de paiement par carte générée avec succès.'
        );
    }

    /**
     * Valide le paiement par carte au retour de l'étudiant.
     */
    public function verifyStripeSession(Request $request): JsonResponse
    {
        $request->validate([
            'session_id' => 'required|string',
        ]);

        $result = $this->stripeService->handleSessionSuccess($request->input('session_id'));

        return $this->successResponse(
            data: $result,
            message: $result['message'] ?? 'Statut du paiement vérifié.'
        );
    }

    /**
     * Crée une session de paiement Mobile Money (Moov Money / Mixx by Yas) via la passerelle externe.
     */
    public function createMobileMoneySession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enrollment_id'      => 'nullable|integer',
            'amount'             => 'required|numeric|min:0.5',
            'service_fee_amount' => 'nullable|numeric|min:0',
            'currency'           => 'nullable|string|max:3',
            'description'        => 'nullable|string|max:200',
            'purpose'            => 'nullable|string|in:service_fee,level_fee,final_settlement,combined_initial',
            'frontend_origin'    => 'nullable|string|max:255',
        ]);

        \App\Services\CourseReservationService::releaseExpiredReservations();

        $user = $request->user()->load('profile');
        $enrollment = null;

        if (! empty($validated['enrollment_id'])) {
            $enrollment = \App\Models\Enrollment::where('id', $validated['enrollment_id'])
                ->where('student_id', $user->id)
                ->first();
        }
        if (! $enrollment) {
            $enrollment = \App\Models\Enrollment::where('student_id', $user->id)->latest('id')->first();
        }
        if (! $enrollment) {
            return $this->errorResponse('Aucun dossier d’inscription trouvé pour cet étudiant.', Response::HTTP_NOT_FOUND);
        }

        if (empty($enrollment->university_course_id)) {
            return $this->errorResponse(
                'Veuillez d’abord sélectionner un cours dans votre espace avant de procéder au paiement.',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        if ($enrollment->previous_level_approval_status === 'pending') {
            return $this->errorResponse(
                'Votre justificatif de niveau précédent est en cours de vérification par l’école. Vous pourrez procéder au paiement dès sa validation.',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        if ($enrollment->previous_level_approval_status === 'rejected') {
            return $this->errorResponse(
                'Votre justificatif de niveau précédent n’a pas été validé par l’école. Veuillez soumettre un nouveau document dans Mes Cours.',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        try {
            $session = $this->mobileMoneyService->createSession(
                user: $user,
                enrollment: $enrollment,
                amount: (float) $validated['amount'],
                currency: (string) ($validated['currency'] ?? 'EUR'),
                title: (string) ($validated['description'] ?? 'Paiement Scolarité Brasil·É'),
                purpose: (string) ($validated['purpose'] ?? 'level_fee'),
                frontendOrigin: $validated['frontend_origin'] ?? null,
                serviceFeeAmount: (float) ($validated['service_fee_amount'] ?? 0)
            );

            return $this->successResponse(
                data: $session,
                message: 'Session de paiement Mobile Money créée avec succès.',
                code: Response::HTTP_CREATED
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                message: $e->getMessage(),
                code: Response::HTTP_BAD_GATEWAY
            );
        }
    }

    /**
     * Vérifie le statut réel d'une transaction Mobile Money auprès de la passerelle.
     */
    public function verifyMobileMoneyPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reference' => 'required|string|max:120',
        ]);

        $result = $this->mobileMoneyService->verifyReference($validated['reference']);

        return $this->successResponse(
            data: $result,
            message: $result['message'] ?? 'Statut du paiement vérifié.'
        );
    }

    /**
     * Endpoint Webhook public appelé par la passerelle (payment.success, payment.rejected).
     */
    public function mobileMoneyWebhook(Request $request): JsonResponse
    {
        $result = $this->mobileMoneyService->handleWebhook($request->all());

        return response()->json([
            'success' => true,
            'data'    => $result,
        ], Response::HTTP_OK);
    }
}
