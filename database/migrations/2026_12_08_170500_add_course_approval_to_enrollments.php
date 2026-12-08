<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            if (! Schema::hasColumn('enrollments', 'previous_level_approval_status')) {
                $table->string('previous_level_approval_status', 20)->default('none')->after('previous_level_certificate_path');
            }
            if (! Schema::hasColumn('enrollments', 'previous_level_reviewed_at')) {
                $table->timestamp('previous_level_reviewed_at')->nullable()->after('previous_level_approval_status');
            }
            if (! Schema::hasColumn('enrollments', 'previous_level_rejection_reason')) {
                $table->text('previous_level_rejection_reason')->nullable()->after('previous_level_reviewed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            foreach (['previous_level_rejection_reason', 'previous_level_reviewed_at', 'previous_level_approval_status'] as $col) {
                if (Schema::hasColumn('enrollments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
