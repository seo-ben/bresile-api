<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Artisan::command('courses:release-expired-seats', function () {
    $count = \App\Services\CourseReservationService::releaseExpiredReservations();
    $this->info("Places libérées : {$count}");
})->purpose('Libère les places de cours réservées depuis plus de 12h sans paiement confirmé');
