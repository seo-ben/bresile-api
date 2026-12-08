<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Payment;

class CourseReservationService
{
    public const RESERVATION_HOURS = 12;

    /**
     * Libère automatiquement toutes les places réservées depuis plus de 12h sans paiement confirmé.
     */
    public static function releaseExpiredReservations(): int
    {
        $expired = Enrollment::whereNotNull('university_course_id')
            ->whereNotNull('course_reservation_expires_at')
            ->where('course_reservation_expires_at', '<=', now())
            ->where('status', 'pending_payment')
            ->get();

        $released = 0;

        foreach ($expired as $enrollment) {
            $hasConfirmedPayment = Payment::where('enrollment_id', $enrollment->id)
                ->where('status', 'confirmed')
                ->exists();

            if ($hasConfirmedPayment) {
                // La place est définitivement confirmée par le paiement : retirer l'expiration
                $enrollment->update([
                    'course_reservation_expires_at' => null,
                ]);
                continue;
            }

            // Libérer la place pour les autres étudiants
            $courseTitle = $enrollment->universityCourse?->title ?? 'votre cours';
            $enrollment->update([
                'university_course_id'          => null,
                'course_selected_at'            => null,
                'course_reservation_expires_at' => null,
            ]);
            $released++;

            try {
                $student = $enrollment->student?->load('profile');
                if ($student) {
                    StudentNotificationService::notify(
                        user: $student,
                        type: 'reservation_expired',
                        title: 'Réservation de place expirée (délai de 12h)',
                        body: "Le délai de 12 heures pour régler « {$courseTitle} » a expiré sans paiement confirmé. La place a été libérée pour les autres étudiants. Vous pouvez sélectionner à nouveau un cours disponible dans l’onglet Mes Cours.",
                        actionTab: 'courses',
                        tone: 'warning',
                        icon: 'fa-clock'
                    );
                }
            } catch (\Throwable) {
            }
        }

        return $released;
    }

    /**
     * Verrouille définitivement la place lorsque le paiement est confirmé.
     */
    public static function confirmSeatOnPayment(Enrollment $enrollment): void
    {
        if ($enrollment->course_reservation_expires_at !== null) {
            $enrollment->update([
                'course_reservation_expires_at' => null,
            ]);
        }
    }
}
