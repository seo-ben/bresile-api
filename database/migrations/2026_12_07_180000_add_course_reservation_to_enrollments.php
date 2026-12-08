<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('enrollments')) {
            Schema::table('enrollments', function (Blueprint $table) {
                if (! Schema::hasColumn('enrollments', 'course_selected_at')) {
                    $table->timestamp('course_selected_at')->nullable()->after('university_course_id');
                }
                if (! Schema::hasColumn('enrollments', 'course_reservation_expires_at')) {
                    $table->timestamp('course_reservation_expires_at')->nullable()->after('course_selected_at');
                    $table->index('course_reservation_expires_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('enrollments')) {
            Schema::table('enrollments', function (Blueprint $table) {
                if (Schema::hasColumn('enrollments', 'course_reservation_expires_at')) {
                    $table->dropIndex(['course_reservation_expires_at']);
                    $table->dropColumn('course_reservation_expires_at');
                }
                if (Schema::hasColumn('enrollments', 'course_selected_at')) {
                    $table->dropColumn('course_selected_at');
                }
            });
        }
    }
};
