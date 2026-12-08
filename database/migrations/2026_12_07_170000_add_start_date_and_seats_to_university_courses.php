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
                if (! Schema::hasColumn('university_courses', 'start_date')) {
                    $table->date('start_date')->nullable()->after('duration_label');
                }
                if (! Schema::hasColumn('university_courses', 'max_seats')) {
                    $table->unsignedInteger('max_seats')->nullable()->default(15)->after('start_date');
                }
            });

            DB::table('university_courses')
                ->whereNull('start_date')
                ->update([
                    'start_date' => '2027-01-15',
                    'max_seats'  => 15,
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('university_courses')) {
            Schema::table('university_courses', function (Blueprint $table) {
                if (Schema::hasColumn('university_courses', 'start_date')) {
                    $table->dropColumn('start_date');
                }
                if (Schema::hasColumn('university_courses', 'max_seats')) {
                    $table->dropColumn('max_seats');
                }
            });
        }
    }
};
