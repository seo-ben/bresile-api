<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('university_courses')) {
            Schema::create('university_courses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('partner_university_id')
                    ->nullable()
                    ->constrained('partner_universities')
                    ->cascadeOnDelete();
                $table->foreignId('level_id')
                    ->nullable()
                    ->constrained('levels')
                    ->nullOnDelete();
                $table->string('title', 180);
                $table->text('description')->nullable();
                $table->string('region', 120)->nullable();
                $table->string('study_mode', 40)->default('all');
                $table->string('duration_label', 100)->nullable();
                $table->decimal('price', 10, 2)->default(500.00);
                $table->char('currency', 3)->default('EUR');
                $table->decimal('installment_1_amount', 10, 2)->nullable();
                $table->decimal('installment_2_amount', 10, 2)->nullable();
                $table->decimal('installment_3_amount', 10, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('position')->default(1);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('enrollments') && ! Schema::hasColumn('enrollments', 'university_course_id')) {
            Schema::table('enrollments', function (Blueprint $table) {
                $table->unsignedBigInteger('university_course_id')->nullable()->after('offer_id');
                $table->index('university_course_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('enrollments') && Schema::hasColumn('enrollments', 'university_course_id')) {
            Schema::table('enrollments', function (Blueprint $table) {
                $table->dropIndex(['university_course_id']);
                $table->dropColumn('university_course_id');
            });
        }
        Schema::dropIfExists('university_courses');
    }
};
