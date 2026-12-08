<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('university_courses')) {
            Schema::table('university_courses', function (Blueprint $table) {
                if (! Schema::hasColumn('university_courses', 'meeting_url')) {
                    $table->string('meeting_url', 255)->nullable()->after('max_seats');
                }
                if (! Schema::hasColumn('university_courses', 'room_label')) {
                    $table->string('room_label', 120)->nullable()->after('meeting_url');
                }
                if (! Schema::hasColumn('university_courses', 'schedule_days')) {
                    $table->string('schedule_days', 180)->nullable()->after('room_label');
                }
                if (! Schema::hasColumn('university_courses', 'schedule_sessions')) {
                    $table->json('schedule_sessions')->nullable()->after('schedule_days');
                }
                if (! Schema::hasColumn('university_courses', 'materials')) {
                    $table->json('materials')->nullable()->after('schedule_sessions');
                }
            });

            $defaultSessions = json_encode([
                ['day' => 'Lundi', 'time' => '09h00 – 13h00', 'shift' => 'day', 'location' => 'Campus / Visioconférence'],
                ['day' => 'Mercredi', 'time' => '09h00 – 13h00', 'shift' => 'day', 'location' => 'Campus / Visioconférence'],
                ['day' => 'Vendredi', 'time' => '09h00 – 13h00', 'shift' => 'day', 'location' => 'Campus / Visioconférence'],
                ['day' => 'Mardi & Jeudi', 'time' => '18h30 – 21h30', 'shift' => 'evening', 'location' => 'En Ligne (Cours du soir)'],
            ], JSON_UNESCAPED_UNICODE);

            DB::table('university_courses')
                ->whereNull('schedule_days')
                ->update([
                    'room_label'        => 'Campus Principal — Pavillon Langues',
                    'schedule_days'     => 'Lun / Mer / Ven (Jour) · Mar / Jeu (Soir)',
                    'schedule_sessions' => $defaultSessions,
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('university_courses')) {
            Schema::table('university_courses', function (Blueprint $table) {
                foreach (['meeting_url', 'room_label', 'schedule_days', 'schedule_sessions', 'materials'] as $col) {
                    if (Schema::hasColumn('university_courses', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
