<?php

use App\Http\Controllers\Api\V1\AcademicController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\FormController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\StudentRequestController;
use App\Http\Controllers\Api\V1\VisaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ==========================================
    // 1. ENDPOINTS PUBLICS (Accessibles à tous)
    // ==========================================

    // Authentification
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    // Formulaire d'inscription dynamique (piloté par l'admin via CMS)
    Route::get('/forms/registration', [FormController::class, 'getRegistrationForm']);

    // Données de configuration académique & informationnelle
    Route::prefix('academic')->group(function () {
        Route::get('/levels', [AcademicController::class, 'getLevels']);
        Route::get('/cities', [AcademicController::class, 'getCities']);
        Route::get('/universities', [AcademicController::class, 'getUniversities']);
        Route::get('/university-courses', [AcademicController::class, 'getUniversityCourses']);
        Route::get('/refund-policies', [AcademicController::class, 'getRefundPolicies']);
        Route::get('/enrollment-steps', [AcademicController::class, 'getEnrollmentSteps']);
        Route::get('/cms/{key}', [AcademicController::class, 'getCmsContent']);
    });

    // Coordonnées pour virement bancaire
    Route::get('/payments/bank-accounts', [PaymentController::class, 'getBankAccounts']);

    // Capture des numéros WhatsApp depuis le bandeau du site pour l'école
    Route::post('/leads/whatsapp', [AcademicController::class, 'storeWhatsappLead']);

    // Identité du site (Logo, nom, slogan multilingue, email & téléphone)
    Route::get('/site/settings', [AcademicController::class, 'getSiteSettings']);

    // Vérification publique d'une attestation d'inscription sécurisée (QR Code / Code unique)
    Route::get('/certificates/verify/{code}', [AcademicController::class, 'verifyCertificate']);

    // Catalogue public des événements publiés
    Route::get('/events', [EventController::class, 'index']);

    // Webhook instantané de la passerelle Mobile Money (Moov Money / Mixx by Yas)
    Route::post('/payments/mobile-money/webhook', [PaymentController::class, 'mobileMoneyWebhook']);


    // ==========================================
    // 2. ENDPOINTS PROTÉGÉS (auth:sanctum)
    // ==========================================
    Route::middleware('auth:sanctum')->group(function () {

        // Session & Profil
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Soumission de formulaire dynamique
        Route::post('/forms/submit', [FormController::class, 'submit']);

        // Inscriptions académiques de l'étudiant
        Route::get('/enrollments', [EnrollmentController::class, 'index']);
        Route::get('/enrollments/{id}', [EnrollmentController::class, 'show']);
        Route::post('/enrollments', [EnrollmentController::class, 'store']);
        Route::post('/enrollments/select-course', [EnrollmentController::class, 'selectCourse']);

        // Paiements & Déclarations de virement
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::post('/payments', [PaymentController::class, 'store']);
        Route::post('/payments/stripe/checkout', [PaymentController::class, 'createStripeCheckout']);
        Route::post('/payments/stripe/verify', [PaymentController::class, 'verifyStripeSession']);
        Route::post('/payments/mobile-money/create', [PaymentController::class, 'createMobileMoneySession']);
        Route::post('/payments/mobile-money/verify', [PaymentController::class, 'verifyMobileMoneyPayment']);

        // Procédure de Visa & Remboursement
        Route::get('/visa/{enrollmentId}', [VisaController::class, 'show']);
        Route::post('/visa/initiate', [VisaController::class, 'initiate']);
        Route::post('/visa/declare-outcome', [VisaController::class, 'declareOutcome']);

        // Demandes étudiantes à l'école (avec pièces jointes et retours)
        Route::get('/student-requests', [StudentRequestController::class, 'index']);
        Route::post('/student-requests', [StudentRequestController::class, 'store']);

        // Notifications In-App de l'étudiant
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

        // Événements / Culture, participations, échanges & invitations
        Route::get('/my-events', [EventController::class, 'myEvents']);
        Route::post('/events/{id}/participate', [EventController::class, 'participate']);
        Route::post('/event-participations/{id}/messages', [EventController::class, 'sendMessage']);
        Route::post('/event-participations/{id}/verify-payment', [EventController::class, 'verifyParticipationPayment']);
        Route::post('/event-participations/{id}/card-checkout', [EventController::class, 'createCardCheckout']);
        Route::post('/event-participations/{id}/verify-card-checkout', [EventController::class, 'verifyCardCheckout']);
    });
});
